<?php
declare(strict_types=1);
namespace Talixio;

/** Wires the pieces together. */
final class App
{
    public Store $store;
    public Workspace $ws;
    public Tools $tools;
    public Embeddings $embeddings;
    /** True inside the long-running worker (it must not block waiting for approvals). */
    public static bool $inWorker = false;
    /** The space the current conversation turn belongs to (0 = General). */
    public int $space = 0;
    /** 1.105.0: the file open in the editor beside the chat for this request (its reference tells the model to change it), 0: none */
    public int $editingFile = 0;
    /** The user drives (Talia's mode trajet, 1.116.0): answers said aloud show nothing. */
    public bool $driving = false;
    /** Said to a phone behind its lock screen (1.299.0): answered, but nothing is decided or changed. It only ever restricts. */
    public bool $locked = false;
    /** The device the person speaks from (Devices), '' when not known: « on my PC » is that one, when it is a PC. */
    public string $device = '';
    /** Told to the tools' own process: this turn is not the person's (alone()). */
    public bool $background = false;
    /** What is open on Talia's screen while the person speaks (1.321.0), as « kind:id » of the list of what waits; '' for nothing. It is only read. */
    public string $about = '';
    /** The channel of the conversation being answered: approvals it raises are answered by a bare "yes" there only. */
    public string $channel = '';
    public int $routine = 0; // the routine being run (Agent::runTask): what it may do without asking after reading the web (Routines::allows)
    /** 1.221.0: the transcript so far of the meeting being recorded, when the user asks Talia about it during the meeting. */
    public string $meetingLive = '';
    /** Told to the model with the next tool result (e.g. a background job nearing its cost cap). */
    public string $notice = '';
    /** The background job this process is running (its tool steps are kept so it can be continued). */
    public ?int $jobId = null;
    private ?Board $board = null;
    private ?AgentHub $agentHub = null;
    private ?AgentNetwork $team = null;
    private ?Knowledge $knowledge = null;
    private ?Privacy $privacy = null;
    private ?Pii $pii = null;
    private ?Guests $guests = null;
    private ?PiiDict $piiDict = null;
    private ?PiiModel $piiModel = null;
    /** Set in tests to replace the configured model. */
    public ?Provider $providerOverride = null;
    /** Set in tests to replace the Claude Code CLI the conductor drives (tests/fakes/FakeClaudeCli.php). */
    public ?ClaudeCli $claudeCliOverride = null;

    /** The main settings; $cfg is the current space's AI account when it has one (setSpace). */
    public Config $mainCfg;
    /** @var array<string,Config> */ private array $accountCfg = [];

    public function __construct(public Config $cfg)
    {
        $this->mainCfg = $cfg;
        Secrets::$dataDir = $cfg->dataDir; // where a transfer leaves the old server's key (audit S22)
        $this->store = new Store($cfg->dbPath());
        $this->store->pii = fn() => $this->pii(); // 1.67.0: the conversation and the activity log are stored masked
        if ($this->store->get('data_dir', '') !== $cfg->dataDir) $this->relocate(); // the data was moved (Docker, another server)
        if ($cfg->provider === 'gemini') GeminiModels::apply($cfg, $this->store);
        if ($cfg->provider === 'sovereign') Sovereign::apply($cfg, $this->store);
        $this->modelUpdates()->apply($cfg);
        $this->ws = new Workspace($cfg->workspaceDir());
        $this->embeddings = new Embeddings($this->embedCfg());
        $this->embeddings->mask = $this->embedMask();
        $this->tools = new Tools($this);
        Content::$imageLoader = fn(int $id) => $this->files()->imagePart($id);
        Http::$hook = fn(string $url, int $bytes) => $this->privacy()->outbound($url, $bytes); // every request to the outside is checked and logged
        Privacy::$noteHook = fn(string $service, string $purpose, int $bytes) => $this->privacy()->record($service, $purpose, $bytes); // and the other ways out (1.68.3)
    }

    /**
     * The files are recorded with their full path; when the data folder moves (install.sh → Docker, a transfer to
     * another server), point them at where they are now. Once per data folder.
     */
    private function relocate(): void
    {
        $st = $this->store; $dir = $this->cfg->filesDir(); $n = 0;
        foreach ($this->fileRepository()->storedOutside($dir) as $f) {
            if (!preg_match('#/files/(\d{4}/\d{2}/[^/]+)$#', (string)$f['path'], $m) || !is_file("$dir/{$m[1]}")) continue;
            $this->fileRepository()->set((int)$f['id'], ['path' => "$dir/{$m[1]}"]);
            $n++;
        }
        if ($n) Log::info("data folder moved to {$this->cfg->dataDir}: $n file path(s) updated");
        $st->set('data_dir', $this->cfg->dataDir);
    }

    /** Work within a space: its tools, its confidentiality level and its AI account. */
    public function setSpace(int $space): void
    {
        $this->space = $space;
        $this->cfg = $this->configFor($space);
    }

    /** The configuration a space's model calls use: the main settings, or its AI account's. */
    public function configFor(int $space): Config
    {
        return $this->accountConfig($this->spaces()->accountOf($space)) ?? $this->mainCfg;
    }

    /** The Config an AI account runs on (built once from the main settings, then cached); null when it no longer exists. */
    public function accountConfig(string $id): ?Config
    {
        if ($id === '') return $this->mainCfg;
        if (isset($this->accountCfg[$id])) return $this->accountCfg[$id];
        $a = $this->accounts()->get($id, true);
        if (!$a) return null; // deleted meanwhile
        $c = $this->mainCfg->forAccount($a);
        if ($c->provider === 'gemini') GeminiModels::apply($c, $this->store, "gemini_models_$id");
        if ($c->provider === 'sovereign') Sovereign::apply($c, $this->store, "sovereign_models_$id");
        $this->modelUpdates()->apply($c);
        return $this->accountCfg[$id] = $c;
    }

    /**
     * The config and tier a usage runs on in the current space, honouring the routing map (Routing): a per-space
     * override, then — when the space has no AI account of its own — the global default, else today's path (the
     * space's config). An unset or unresolvable binding falls back, so an empty map behaves exactly as before.
     * @return array{0:Config,1:Tier}
     */
    public function tierFor(string $usage): array
    {
        $name = in_array($usage, Tier::NAMES, true) ? $usage : ($usage === 'vision' ? 'fast' : 'standard'); // vision falls back to the fast tier
        $b = $this->binding($usage === 'vision' ? 'vision' : $name);
        if ($b !== null && ($c = $this->accountConfig($b['account'])) !== null) {
            $tier = $c->tier($name);
            if ($b['model'] !== '') { $tier = clone $tier; $tier->model = $this->modelUpdates()->currentFor($c, $b['model']); $tier->asked = ''; }
            return [$c, $tier];
        }
        return [$this->cfg, $this->cfg->tier($name)];
    }

    /**
     * The binding a usage runs on in the current space: a per-space override, else — when the space has no AI account
     * of its own — the global default; null when nothing is set. Embeddings are global only.
     */
    public function binding(string $usage): ?array
    {
        $map = $this->routing()->all();
        if ($usage === 'embedding') return $map['global'][$usage] ?? null;
        $b = $map['spaces'][(string)$this->space][$usage] ?? null;
        if ($b === null && $this->spaces()->accountOf($this->space) === '') $b = $map['global'][$usage] ?? null;
        return $b;
    }

    /**
     * The config transcription runs on: the voice binding's account and model when one is set (whisper.cpp on this
     * server, or a European, OpenAI or Gemini account), else the main settings. A binding on a provider that cannot
     * transcribe (Claude, a speech-synthesis service) is ignored, so the main settings keep working.
     */
    public function voiceCfg(): Config
    {
        $b = $this->binding('voice');
        $a = $b === null ? null : $this->accountConfig($b['account']);
        if ($b === null || $a === null) return $this->mainCfg;
        $mode = ($b['via'] ?? '') === 'local' || preg_match('/^whisper\.cpp|\(local\)/i', $b['model']) ? 'local'
            : match ($a->provider) { 'sovereign' => 'sovereign', 'openai' => 'openai', 'gemini' => 'gemini', default => null };
        if ($mode === null) return $this->mainCfg;
        $c = clone $a;
        $c->transcribe = $mode;
        $c->transcribeModel = $mode === 'local' ? ($this->mainCfg->transcribe === 'local' ? $this->mainCfg->transcribeModel : '') : $this->modelUpdates()->currentFor($a, $b['model']); // keep the whisper model chosen for the main settings
        if ($mode === 'gemini' && $b['account'] !== '') $c->geminiKey = $a->openaiKey; // an AI account keeps the Gemini key as its OpenAI-compatible one
        return $c;
    }

    /**
     * The config search by meaning runs on: the embedding binding when one is set, else the main settings. The vector
     * size and the Ollama and Voyage settings always come from the main settings.
     */
    public function embedCfg(): Config
    {
        try {
            $b = $this->binding('embedding');
            $a = $b === null ? null : $this->accountConfig($b['account']);
        } catch (\Throwable) { return $this->mainCfg; }
        if ($b === null || $a === null) return $this->mainCfg;
        $via = ($b['via'] ?? '') ?: match ($a->provider) { 'sovereign' => 'sovereign', 'openai' => 'openai', 'gemini' => 'gemini', default => '' };
        if ($via === 'local') $via = 'ollama';
        if (!in_array($via, ['ollama', 'openai', 'gemini', 'sovereign'], true)) return $this->mainCfg;
        $c = clone ($via === 'ollama' ? $this->mainCfg : $a);
        $c->embeddings = $via;
        $c->embeddingsModel = $b['model'] !== '' ? $b['model'] : match ($via) {
            'sovereign' => Sovereign::info($c->sovereign)['embed'], 'openai', 'gemini' => Config::EMBED_MODELS[$via], default => $this->mainCfg->embeddingsModel };
        $c->embeddingsDims = $this->mainCfg->embeddingsDims; $c->ollamaUrl = $this->mainCfg->ollamaUrl; $c->voyageKey = $this->mainCfg->voyageKey;
        if ($via === 'gemini' && $b['account'] !== '') $c->geminiKey = $a->openaiKey;
        return $c;
    }

    /** 1.91.0: texts for a search-by-meaning service outside this server, pseudonymised as for the model (off: as written). */
    private function embedMask(): \Closure
    {
        return function (string $t): string {
            $pii = $this->pii();
            return $pii->enabled() ? $pii->forModel($t, $this->privacy()->effective(), false) : $t;
        };
    }

    /** The routing map changed: search by meaning may now run on another model (its index is rebuilt in the background). */
    public function routingChanged(): void
    {
        $fake = $this->embeddings->fake;
        $this->embeddings = new Embeddings($this->embedCfg());
        $this->embeddings->fake = $fake;
        $this->embeddings->mask = $this->embedMask();
    }

    /** A model was replaced, or put back (ModelUpdates). */
    public function modelsChanged(): void { $this->modelUpdates()->apply($this->mainCfg); $this->accountsChanged(); }

    /** Forget the account configurations built so far (an account was changed). */
    public function accountsChanged(): void { $this->accountCfg = []; $this->cfg = $this->configFor($this->space); $this->routingChanged(); }

    public static function fromEnv(): self { return new self(Config::fromEnv()); }

    public function provider(Tier $tier, ?Config $cfg = null): Provider
    {
        $c = $cfg ?? $this->cfg;
        $p = $this->providerOverride ?? $this->rawProvider($tier, $c);
        // pseudonymisation (1.65.0): masked for the model, restored for the user; a model on this server reads real values
        return new ShieldedProvider($p, $this, $c->provider !== 'echo' && $this->privacy()->modelService($c) === 'local');
    }

    public function pii(): Pii { return $this->pii ??= new Pii($this); }
    public function piiDict(): PiiDict { return $this->piiDict ??= new PiiDict($this); }
    public function piiModel(): PiiModel { return $this->piiModel ??= new PiiModel($this); }

    private function rawProvider(Tier $tier, Config $c): Provider
    {
        return match ($c->provider) {
            'anthropic' => new AnthropicProvider($c->anthropicKey, $tier, $c->search === 'builtin' && $this->privacy()->effective() === 'internal', $c->anthropicBaseUrl), // the model's own search can't be checked here
            'openai', 'gemini' => new OpenAIProvider($c->openaiKey, $tier, $c->openaiBaseUrl),
            'sovereign' => new OpenAIProvider($c->openaiKey, $tier, $c->openaiBaseUrl, $c->sovereign === 'mistral'), // Mistral refuses stream_options
            'claude-code' => new ClaudeCodeProvider($c->claudeBin, $tier, $c->search === 'builtin' && $this->privacy()->effective() === 'internal', dirname(__DIR__, 2) . '/bin/talixio', $c->claudeToken),
            'echo' => new EchoProvider(),
            default => throw new \InvalidArgumentException("unknown TALIXIO_PROVIDER {$c->provider}"),
        };
    }

    public function agent(): Agent { return new Agent($this); }
    public function jobs(): Jobs { return new Jobs($this); }
    public function recall(): Recall { return new Recall($this->store, $this->embeddings, $this); }
    public function budget(): Budget
    {
        // 1.244.0: an allowance given by the server is counted from the list prices alone: a bill typed in, or a billing key of the
        // person's own, corrects their estimates and must not stretch what they were given
        if (AiGauge::included()) return new Budget($this->store, $this->cfg->budgetDaily, $this->cfg->budgetMonthly);
        $b = $this->billing();
        return new Budget($this->store, $this->cfg->budgetDaily, $this->cfg->budgetMonthly, $this->calibration()->factor(), fn(int $from, int $to) => $b->adjust($from, $to));
    }
    public function billing(): Billing { return new Billing($this); }
    public function calibration(): Calibration { return new Calibration($this); }
    public function pricing(): Pricing { return $this->pricingFor($this->cfg); }
    public function pricingFor(Config $c): Pricing { return new Pricing($c->prices, $c->localModels() || $c->provider === 'echo', fn(string $m) => $this->modelUpdates()->price(ModelCatalog::providerOf($c), $m)); }
    public function notifier(): Notifier { return new Notifier($this); }
    public function email(): Email { return new Email($this); }
    public function files(): Files { return new Files($this); }
    public function fileRepository(): FileRepository { return new FileRepository($this->store); }
    public function recordings(): Recordings { return new Recordings($this); }
    public function library(): Library { return new Library($this); }
    public function annotations(): Annotations { return new Annotations($this); }
    public function collabora(): Collabora { return new Collabora($this); }
    public function docEdit(): DocEdit { return new DocEdit($this); }
    public function presence(): Presence { return new Presence($this); }
    public function documents(): Documents { return new Documents($this); }
    public function legifrance(): Legifrance { return new Legifrance($this); }
    public function eurlex(): Eurlex { return new Eurlex($this); }
    public function lawCheck(): LawCheck { return new LawCheck($this); }
    public function approvals(): Approvals { return new Approvals($this); }
    public function voiceRules(): VoiceRules { return new VoiceRules($this); }
    public function taliaQuestions(): TaliaQuestions { return new TaliaQuestions($this); }
    public function plainAsk(): PlainAsk { return new PlainAsk($this); }
    public function taliaApp(): TaliaApp { return new TaliaApp($this); }
    public function taliaWake(): TaliaWake { return new TaliaWake($this); }
    public function taliaVoice(): TaliaVoice { return new TaliaVoice($this); }
    public function taliaPc(): TaliaPc { return new TaliaPc($this); }
    /** Does the assistant work by itself in this turn: a job, a routine, or the report of one, that nobody has just asked for? */
    public function alone(): bool { return $this->background || $this->jobId !== null || $this->routine !== 0 || in_array($this->channel, Gaps::UNATTENDED, true); }
    public function pcOrders(): PcOrders { return new PcOrders($this->store); }
    public function allAlone(): AllAlone { return new AllAlone($this); } // 1.315.0: every agent told at once to go on alone
    public function missions(): Missions { return new Missions($this); } // 1.279.0: the Projects page
    public function heldNotices(): HeldNotices { return $this->heldNotices ??= new HeldNotices($this); } // 1.289.0: what waits to be grouped, or for the morning
    private ?HeldNotices $heldNotices = null;
    public function morningPoint(): MorningPoint { return new MorningPoint($this); } // 1.302.0: once a morning, what waits and what was done alone
    public function gaps(): Gaps { return new Gaps($this); } // 1.305.0: what was asked and could not be done, and its improvement
    public function missionNews(): MissionNews { return new MissionNews($this); } // 1.285.0: its conversation speaks first
    public function taliaGoals(): TaliaGoals { return new TaliaGoals($this); }
    public function taliaMeeting(): TaliaMeeting { return new TaliaMeeting($this); }
    public function taliaGet(): TaliaGet { return new TaliaGet($this); }
    public function gestures(): Gestures { return new Gestures($this); }
    public function quotas(): Quotas { return new Quotas($this); }
    public function watchers(): Watchers { return new Watchers($this); }
    public function looseEnds(): LooseEnds { return new LooseEnds($this); }
    public function indicators(): Indicators { return new Indicators($this); }
    public function dolibarr(): Dolibarr { return new Dolibarr($this); }
    public function visibility(): Visibility { return new Visibility($this); }
    public function business(): Business { return new Business($this); }
    public function money(): Money { return new Money($this); }
    public function infraTeam(): InfraTeam { return new InfraTeam($this); }
    public function skills(): Skills { return new Skills($this); }
    public function assessor(): Assessor { return new Assessor($this); }
    public function director(): Director { return new Director($this); }
    public function relay(): Relay { return new Relay($this); }
    public function claudeCli(): ClaudeCli { return $this->claudeCliOverride ?? new ShellClaudeCli($this->cfg->claudeBin, $this->cfg->dataDir . '/conductor/logs', $this->cfg->claudeToken); }
    public function conductor(): Conductor { return new Conductor($this, $this->claudeCli()); }
    public function pilot(): Pilot { return new Pilot($this); }
    public function mergeAsks(): MergeAsks { return new MergeAsks($this); } // 1.323.0: one merge, accepted by a touch
    public function merges(): Merges { return new Merges($this); } // 1.286.0: agents that merge their own pull requests
    public function agentRules(): AgentRules { return new AgentRules($this); } // 1.284.0: every rule imposed on the agents, in one list
    public function mind(): Mind { return new Mind($this); }
    public function graph(): Graph { return new Graph($this); }
    public function shares(): Shares { return new Shares($this); }
    public function theme(): Theme { return new Theme($this->cfg); }
    public function trade(): Trade { return new Trade($this); }
    public function demoMatter(): DemoMatter { return new DemoMatter($this); }
    public function aiGauge(): AiGauge { return new AiGauge($this); }
    public function guests(): Guests { return $this->guests ??= new Guests($this); }
    public function commons(): Commons { return new Commons($this); } // the container that holds a firm's common library
    public function commonsClient(): CommonsClient { return new CommonsClient($this); } // … and a colleague's assistant, which asks it
    public function privacy(): Privacy { return $this->privacy ??= new Privacy($this); }
    public function backup(): Backup { return new Backup($this); }
    public function updater(): Updater { return new Updater($this); }
    public function calendar(): Calendar { return new Calendar($this); }
    public function mailbox(): Mailbox { return new Mailbox($this); }
    public function contacts(): Contacts { return new Contacts($this); }
    public function triage(): Triage { return new Triage($this); }
    public function accounts(): Accounts { return new Accounts($this); }
    public function spaces(): Spaces { return new Spaces($this); }
    public function routing(): Routing { return new Routing($this); }
    public function modelUpdates(): ModelUpdates { return new ModelUpdates($this); }
    public function catalogue(): ModelCatalog { return new ModelCatalog($this); }
    public function links(): Links { return new Links($this); }
    public function federation(): Federation { return new Federation($this); }
    public function automations(): Automations { return new Automations($this); } // 1.280.0: the Automations page
    public function routines(): Routines { return new Routines($this); }
    public function board(): Board { return $this->board ??= new Board($this); }
    public function agentFiles(): AgentFiles { return new AgentFiles($this); }
    public function agentHub(): AgentHub { return $this->agentHub ??= new AgentHub($this); }
    /** My agent team: the master of a Talixio Agent Network (1.138.0, S-11). */
    public function team(): AgentNetwork { return $this->team ??= new AgentNetwork($this); }
    public function teamLibrary(): TeamLibrary { return new TeamLibrary($this); }
    public function teamDev(): TeamDev { return new TeamDev($this); }
    public function codeRepositories(): CodeRepositories { return new CodeRepositories($this); } // 1.273.0: the repositories they may be opened on
    public function codeTokens(): CodeTokens { return new CodeTokens($this); } // 1.277.0: the git tokens of the team, given and never read back
    public function codeSignIns(): CodeSignIns { return new CodeSignIns($this); } // 1.303.0: the Google and Claude accounts its sessions run on
    public function codeSessions(): CodeSessions { return new CodeSessions($this); } // 1.271.0: the Claude Code sessions the team keeps open
    public function teamFiles(): TeamFiles { return new TeamFiles($this); }
    public function projectPoint(): ProjectPoint { return new ProjectPoint($this); } // 1.319.0: « fais le point de ce qui reste à coder dans X »
    public function teamMissions(): TeamMissions { return new TeamMissions($this); }
    public function objectives(): Objectives { return new Objectives($this); } // 1.243.0: point, decisions and wake of an objective
    public function teamVisibility(): TeamVisibility { return new TeamVisibility($this); }
    public function lessons(): Lessons { return new Lessons($this); }
    public function knowledge(): Knowledge { return $this->knowledge ??= new Knowledge($this); }
    public function google(): Google { return new Google($this); }
    public function microsoft(string $purpose = ''): Microsoft { return new Microsoft($this, $purpose); }
    public function spotify(): Spotify { return new Spotify($this); }
    public function shell(): Shell { return new Shell($this); }
    public function scripts(): Scripts { return new Scripts($this); }
    public function apps(): Apps { return new Apps($this); }
    public function figures(): Figures { return new Figures($this); }
    public function infra(): InfraTools { return new InfraTools($this->tools, $this); }
    public function backupProtect(): BackupProtect { return new BackupProtect($this); }
    public function backupWatch(): BackupWatch { return new BackupWatch($this); }
    public function dashboard(): Dashboard { return new Dashboard($this); }
    public function mcp(): Mcp { return new Mcp($this); }
    public function siteApis(): SiteApis { return new SiteApis($this); }
    public function mcpOAuth(): McpOAuth { return new McpOAuth($this); }
    public function browserAvailable(): bool { return $this->cfg->browser !== 'off' && Browser::findBinary($this->cfg->chromeBin) !== null; }
    public function transcriber(): Transcriber { return new Transcriber($this); }
    public function webPush(): WebPush { return new WebPush($this); }
    public function signal(): Signal { return new Signal($this); }

    /**
     * « For you » (1.224.0, lot 4): everything that waits for you, in one list, the oldest first: requests to approve (as
     * Talia's decision cards), agent sessions that need you (question or permission), gestures only you make. Read only.
     */
    public function taliaTodo(): array
    {
        $items = [];
        foreach ($this->approvals()->pending() as $a) if ($c = $this->approvals()->card((int)$a['id'])) $items[] = ['kind' => 'approval', 'at' => (int)$a['created'], 'approval' => $c];
        $q = $this->taliaQuestions();
        foreach ($q->pending() as $s) {
            $c = $q->card($s);
            $items[] = ['kind' => 'question', 'at' => (int)$s['updated'], 'question' => ['id' => $c['id'], 'kind' => $c['kind'], 'project' => $c['project'], 'ask' => $c['ask'], 'say' => $c['say'],
                'options' => $c['options'], 'recommended' => $c['recommended'], 'seq' => $c['seq'], 'form' => $c['form'], 'points' => $c['points'], 'see' => $c['see'], 'context' => $c['context']]];
        }
        foreach ($this->gestures()->waiting(true) as $g) $items[] = ['kind' => 'gesture', 'at' => (int)($g['created'] ?? $g['due'] ?? 0), 'gesture' => $g];
        usort($items, fn($x, $y) => $x['at'] <=> $y['at']);
        return $items;
    }
}
