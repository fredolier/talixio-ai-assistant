<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The profession the assistant is set up for (docs/design/trades.md): which features show, the settings it starts from, the words
 * it uses. One entry of TRADES per profession; adding one needs no other code, only its French in web/public/i18n/fr.js.
 *
 * - Nothing chosen (the default): every feature, the usual settings and words, as before professions existed.
 * - A feature out of sight is only out of sight: its page still opens by its address, its routines and jobs still run, its data
 *   stays. The assistant is not offered its tools in a conversation.
 * - A feature the offer does not include (withheld()) is another matter: the server refuses it (docs/design/client-offers.md).
 * - A starting setting is a default (Settings::apply): it is never written, and never wins over a value the person or the server
 *   set. Leaving the profession puts everything back.
 */
final class Trade
{
    /**
     * The features one can put out of sight: label, what it is, its pages (web/app VIEWS), its groups on the Settings page, its
     * tools (a name, or the start of names when it ends with _).
     */
    public const FEATURES = [
        'mail' => ['Mail', 'New emails sorted, drafts prepared.', ['mail'], ['mailbox'], ['mail_']],
        'people' => ['People', 'Your contacts and what was agreed with them.', ['people'], [], ['contact_']],
        'automations' => ['Automations', 'Routines, reminders and background work.', ['tasks', 'jobs'], [], []],
        'talia' => ['Talia', 'The assistant by voice.', ['talia'], [], []],
        'law' => ['French & EU law', 'Légifrance, JudiLibre and EUR-Lex, with their sources.', [], ['legifrance'], ['legifrance_', 'judilibre_', 'eurlex_']],
        'apps' => ['Apps', 'Small apps and dashboards made on request.', ['apps'], [], ['app_']],
        'pilotage' => ['Agents', 'Coding agents and their objectives.', ['agents', 'rules'], [], ['agents_', 'agent_', 'goal_', 'direct', 'directive_', 'conductor_', 'ask_director', 'role_']],
        'team' => ['My agent team', 'Long missions given to a team of agents (Talixio Fleet).', [], ['team'], ['team_']],
        'business' => ['Business figures', 'Visibility, spending budget, prospects, administrative deadlines.', [], ['business'], ['visibility', 'money_', 'prospect_', 'prospects', 'deadlines']],
        'dolibarr' => ['Dolibarr', 'Invoices, quotes and customers from Dolibarr.', [], ['dolibarr'], ['dolibarr']],
        'infra' => ['Infrastructure', 'The state of your machines.', [], ['infra'], ['infra_']],
        'spotify' => ['Spotify', 'Music from the chat.', [], ['spotify'], ['spotify_']],
        'assistants' => ['Other assistants', 'Exchanges with other people’s assistants.', [], [], ['peer_']],
        'prediction' => ['Forecast and decisions', 'Specialised models for figures and choices.', [], ['prediction'], ['forecast', 'decide']],
        'technical' => ['Technical tools', 'The sandboxed shell, connectors to install, program paths.', [], ['shell', 'advanced'], ['shell_', 'script_', 'connector_', 'site_api_']],
    ];

    /**
     * 1.246.0: the API of each feature, for what the offer leaves out (withheld()): refused() closes the areas below. 'automations'
     * is not there: reminders and background work are part of every assistant.
     */
    public const AREAS = [
        'mail' => ['mail'], 'people' => ['contacts'], 'talia' => ['talia'], 'law' => ['legifrance'], 'apps' => ['apps'],
        'pilotage' => ['agents', 'pilot', 'conductor', 'directives', 'roles'], 'team' => ['team'], 'business' => [], 'dolibarr' => [], 'infra' => ['infra'],
        'spotify' => ['spotify'], 'assistants' => ['federation'], 'prediction' => [], 'technical' => ['shell', 'connectors', 'site-apis', 'mcp', 'store', 'scripts'],
    ];

    /** A small firm that keeps its clients' papers: what is out of its sight, and what it starts from. */
    private const OFFICE_OFF = ['apps', 'pilotage', 'team', 'business', 'dolibarr', 'infra', 'spotify', 'assistants', 'prediction', 'technical'];
    private const OFFICE_START = ['TALIXIO_SOVEREIGN_ONLY' => '1', 'TALIXIO_NOTIFY_NEUTRAL' => '1', 'TALIXIO_GUESTS' => '1'];
    /** Told to every profession that cites the law. */
    private const LAW = "Law: look it up with the law tools (Légifrance, JudiLibre, EUR-Lex) rather than from memory. "
        . "Give for each text or decision its exact reference and its link, and the date you read it. "
        . "Never give a reference you did not find: say what you could not verify. Separate what the texts say from your own analysis.";
    /** Told to those whose spaces are client files (ClientWords). */
    private const CLIENT_FILES = "They call a space « un dossier client » (a client file); say it that way too. "
        . "What a client file holds is confidential: put nothing from it (a name, a fact, a figure) in a web search or a form, and nothing from one client file in another.";

    /**
     * name, about; off: the features out of sight; start: settings used while nobody chose otherwise; level: what a new space
     * starts at, when the current model may read it; first: the step that opens the first one; simple: what only concerns whoever runs the server is out of sight
     * (web/app/498-simple.js, Settings::SIMPLE); words: the interface's own texts and the server's, said another way (TradeWords); ideas: what an empty conversation proposes; prompt: what the assistant is told.
     */
    public const TRADES = [
        'lawyer' => [
            'name' => 'Lawyer', 'about' => 'A law firm in France: every matter in its place, legal research with its sources, professional secrecy first.',
            'off' => self::OFFICE_OFF,
            'start' => self::OFFICE_START + ['TALIXIO_THEME' => 'cabinet'],
            'simple' => true,
            'level' => 'confidential',
            'first' => 'Open your first matter',
            'words' => TradeWords::LAWYER,
            'ideas' => ['What can you do for my firm?', 'Find the case law on abusive termination of commercial relations, with links', 'Summarise the documents of this matter: facts, dates, claims', 'Remind me two weeks before each deadline of this matter'],
            'prompt' => "The user is a lawyer practising in France. They call a space « une affaire » (a matter); say it that way too. "
                . "Their files are covered by professional secrecy: put nothing from a matter (a name, a fact, a figure) in a web search or a form, and nothing from one matter in another.\n"
                . self::LAW . "\n"
                . "Drafts (letters, submissions, notes) are proposals the lawyer reviews and signs. A procedural time limit you work out is to be checked: show the rule, the starting point and the calculation.",
        ],
        'wealth' => [
            'name' => 'Wealth adviser', 'about' => 'Wealth management in France: every client in their place, meetings written up, tax rules with their sources.',
            'off' => self::OFFICE_OFF,
            'start' => self::OFFICE_START + ['TALIXIO_THEME' => 'conseil'],
            'simple' => true,
            'level' => 'confidential',
            'first' => 'Open your first client file',
            'words' => ClientWords::WEALTH,
            'ideas' => ['What can you do for my firm?', 'Prepare my next client meeting: situation, goals, open questions', 'Write up this meeting: facts, goals, decisions, documents to ask for', 'Compare what this client told me with what we propose: is there a contradiction?'],
            'prompt' => "The user is a wealth adviser practising in France (conseiller en gestion de patrimoine). " . self::CLIENT_FILES . "\n"
                . self::LAW . "\n"
                . "Never choose an investment for a client, never promise a return: set out the options with their risks and costs, the adviser decides. "
                . "When something is proposed, compare it with what the client said (goals, horizon, need for cash, attitude to risk, capacity for loss) and point out every contradiction.\n"
                . "A tax figure you work out is an estimate to be checked: show the rule, its date and the calculation.\n"
                . "Drafts (minutes, letters, reports, suitability statements) are proposals the adviser reviews and signs. Never say that a document meets the regulations: list what remains to be checked.",
        ],
        'accountant' => [
            'name' => 'Accountant', 'about' => 'An accounting firm in France: every client in their place, documents to ask for, reminders ready to send, professional secrecy first.',
            'off' => self::OFFICE_OFF,
            'start' => self::OFFICE_START + ['TALIXIO_THEME' => 'etude'],
            'simple' => true,
            'level' => 'confidential',
            'first' => 'Open your first client file',
            'words' => ClientWords::ACCOUNTANT,
            'ideas' => ['What can you do for my firm?', 'List the documents still missing in this client file', 'Prepare a reminder to this client for the missing documents', 'Read these accounts and list what needs an explanation'],
            'prompt' => "The user is a chartered accountant practising in France (expert-comptable), bound by professional secrecy. " . self::CLIENT_FILES . "\n"
                . self::LAW . "\n"
                . "The books are kept in the firm's own accounting software, which you do not reach: never say that you entered, filed or declared anything. "
                . "Never make up an amount, a date or a document: quote the one you read, and say what is missing.\n"
                . "Documents to ask for: keep the list per client, with what was received and when. A reminder is a draft: it leaves only once the user agreed.\n"
                . "A filing date or a tax figure you work out is to be checked: show the rule, the starting point and the calculation. Drafts (letters, notes, summaries) are proposals the accountant reviews and signs.",
        ],
    ];

    /** What a text is called in this profession, null when it keeps the usual words. */
    public static function word(string $id, string $lang, string $text): ?string { return self::TRADES[$id]['words'][$text][TradeWords::LANGS[$lang] ?? 0] ?? null; }

    public static function known(string $id): string { return isset(self::TRADES[$id]) ? $id : ''; }

    /** @return array<string,string> what the Settings page and TALIXIO_TRADE accept */
    public static function choices(): array { return ['' => 'None (everything shows)'] + array_map(fn($t) => $t['name'], self::TRADES); }

    /** @return array<string,string> id => label, for TALIXIO_FEATURES_OFF */
    public static function featureNames(): array { return array_map(fn($f) => $f[0], self::FEATURES); }

    /** The features out of sight: the list saved ('none' when every one was put back), else the profession's. @return string[] */
    public static function off(string $trade, string $saved): array
    {
        $list = $saved === '' ? (self::TRADES[$trade]['off'] ?? []) : array_map('trim', explode(',', $saved));
        return array_values(array_intersect(array_keys(self::FEATURES), $list));
    }

    /**
     * The features the offer does not include (TALIXIO_FEATURES_WITHHELD, written by the server for one assistant: the admin page or
     * the client's file). Unlike « out of sight » this is a limit: the tools do not exist, the API refuses, the settings are locked.
     * Read from the server's environment only, never from what is saved in the app. @return string[]
     */
    public static function withheld(): array
    {
        return array_values(array_intersect(array_keys(self::AREAS), array_map('trim', explode(',', (string)getenv('TALIXIO_FEATURES_WITHHELD')))));
    }

    /** The list as the admin or a client's file gives it, checked. @return string[] */
    public static function withholdable(array $list): array
    {
        $list = array_values(array_unique(array_map('strval', $list)));
        foreach ($list as $f) if (!isset(self::AREAS[$f])) throw new \InvalidArgumentException("Unknown feature, or one every assistant has: \"$f\" (" . implode(', ', array_keys(self::AREAS)) . ').');
        return array_values(array_intersect(array_keys(self::AREAS), $list));
    }

    /** The settings of the features withheld: the person cannot fill them in (Settings::locked). @return string[] */
    public static function withheldSettings(): array
    {
        $keys = []; $schema = null;
        foreach (self::withheld() as $f) foreach (self::FEATURES[$f][3] as $g) foreach (($schema ??= Settings::schema())[$g][2] ?? [] as $field) $keys[] = $field[0];
        return $keys;
    }

    /**
     * Whether the API refuses this request because its feature is withheld. Reading what is already there stays possible (other
     * pages read it too, and data is never held back); the doors open without a session (a coding agent's hook, the team's reading
     * of the library, another person's assistant, a mini-app received) are closed whatever the method.
     */
    public static function refused(string $method, string $path): bool
    {
        $withheld = self::withheld();
        if (!$withheld || !str_starts_with($path, '/api/')) return false;
        $area = explode('/', $path)[2] ?? '';
        foreach ($withheld as $f) if (in_array($area, self::AREAS[$f], true))
            return $method !== 'GET' || (bool)preg_match('#^/api/(agents/(install|hook|wait|next|job|file|check|usage|gesture)|team/library|federation/(pair|push|pull|bye|ask|queries)|apps/receive|infra/alert)$#', $path);
        return false;
    }

    /**
     * The settings a profession starts from. The Europe lock only goes with a European provider: with another one it would leave
     * the assistant without a model, so it is a step to do instead (steps()).
     * @return array<string,string>
     */
    public static function start(string $trade, string $provider): array
    {
        $s = self::TRADES[$trade]['start'] ?? [];
        if ($provider !== 'sovereign') unset($s['TALIXIO_SOVEREIGN_ONLY']);
        return $s;
    }

    public function __construct(private App $app) {}

    public function id(): string { return $this->app->cfg->trade; }

    /** Whether a tool belongs to a feature out of sight. */
    public static function hides(array $off, string $tool): bool
    {
        foreach ($off as $f) foreach (self::FEATURES[$f][4] ?? [] as $p) if (str_ends_with($p, '_') ? str_starts_with($tool, $p) : $tool === $p) return true;
        return false;
    }

    /** What the page needs at its start: small, sent with every api/status. */
    public function status(): array
    {
        $t = self::TRADES[$this->id()] ?? null; $off = $this->app->cfg->featuresOff;
        $of = fn(int $i) => array_values(array_merge([], ...array_map(fn($f) => self::FEATURES[$f][$i], $off)));
        return ['id' => $this->id(), 'withheld' => self::withheld(), 'off' => $off, 'views' => $of(2), 'groups' => $of(3), 'words' => (object)($t ? array_map(fn($l) => TradeWords::in($l, $t['words']), array_combine(I18n::LANGS, I18n::LANGS)) : []), 'ideas' => $t['ideas'] ?? [], 'simple' => ($t['simple'] ?? false) || HouseRules::on('simple'),
            'level' => $t && $this->app->privacy()->modelBlocked($t['level']) === null ? $t['level'] : 'internal'];
    }

    /** Someone without a model is sent to a European provider: the lock refuses the others, or the profession expects one. */
    public function european(): bool { return $this->app->cfg->sovereignOnly || !empty(self::TRADES[$this->id()]['simple']); }

    /** What the assistant is told in a conversation: the profession, and what is out of sight. '' without either. */
    public function prompt(): string
    {
        $t = self::TRADES[$this->id()] ?? null; $not = self::withheld(); $off = array_diff($this->app->cfg->featuresOff, $not);
        $names = fn(array $l) => implode(', ', array_map(fn($f) => self::FEATURES[$f][0], $l));
        return ($t ? "\n\n## The user's profession\n" . $t['prompt'] : '')
            . ($not ? "\n\n## Not part of this assistant\n" . $names($not) . '. Do not propose them. If the user asks for one, say their offer does not include it and that whoever provides this assistant can add it.' : '')
            . ($off ? "\n\n## Features the user does not see\n" . $names($off)
                . '. Do not propose them. If the user asks for one, say it can be shown again in Settings → Essentials → Your profession.' : '');
    }

    /** The Settings card: every profession with what choosing it would change here, the features, and what is left to do. */
    public function page(): array
    {
        $c = $this->app->cfg; $fields = Settings::fields();
        $trades = [];
        foreach (['' => ['name' => self::choices()[''], 'about' => 'Every feature, the usual words and settings.', 'off' => []]] + self::TRADES as $id => $t) {
            $changes = [];
            $now = Settings::startValues($c->dataDir, $this->id()); $then = Settings::startValues($c->dataDir, $id);
            foreach ($now + $then as $k => $_) if (($now[$k] ?? null) !== ($then[$k] ?? null)) $changes[] = ['key' => $k, 'label' => $fields[$k]['label'], 'value' => self::said($fields[$k], $then[$k] ?? Settings::DEFAULTS[$k] ?? '')];
            $trades[] = ['id' => $id, 'name' => $t['name'], 'about' => $t['about'], 'off' => $t['off'], 'settings' => $changes];
        }
        $features = [];
        foreach (self::FEATURES as $id => [$name, $about]) $features[] = ['id' => $id, 'name' => $name, 'about' => $about, 'on' => !in_array($id, $c->featuresOff, true), 'included' => !in_array($id, self::withheld(), true)];
        return ['trade' => $this->id(), 'trades' => $trades, 'features' => $features, 'steps' => $this->steps(), 'locked' => in_array('TALIXIO_TRADE', Settings::locked(), true)];
    }

    /** A starting value as the card says it: on, off, or the choice's name. */
    private static function said(array $field, string $v): string { return $field['type'] === 'select' ? (string)($field['options'][$v] ?? $v) : ($v === '1' ? 'on' : 'off'); }

    /** What only the person can do, with whether it is done. */
    private function steps(): array
    {
        $t = self::TRADES[$this->id()] ?? null;
        if (!$t) return [];
        $c = $this->app->cfg;
        $steps = [
            ['label' => 'Choose an AI hosted in Europe, or on your own server', 'href' => '#settings/model', 'done' => $c->provider === 'sovereign' || $c->localModels()],
            ['label' => 'Mask names and personal data before they reach the AI', 'href' => '#privacy/masked', 'done' => $this->app->pii()->enabled()],
            ['label' => 'Connect your mailbox', 'href' => '#settings/accounts', 'done' => $c->mailboxImapHost !== ''],
            ['label' => $t['first'], 'href' => '#new-space', 'done' => count($this->app->spaces()->listed(true)) > 1],
            ['label' => 'Connect French law (a free PISTE account)', 'href' => '#settings/accounts', 'done' => $c->pisteClientId !== '' && $c->pisteClientSecret !== ''],
            ['label' => 'Turn on two-step sign-in', 'href' => '#settings/security', 'done' => (new Auth($this->app))->twoSteps()],
        ];
        return array_values(array_filter($steps, fn($s) => !in_array(['Connect your mailbox' => 'mail', 'Connect French law (a free PISTE account)' => 'law'][$s['label']] ?? '', $c->featuresOff, true))); // not what is out of sight
    }

    /** Saves the choice. $off: the features put out of sight (null: the profession's own list). @return array errors by key */
    public function save(string $trade, ?array $off): array
    {
        $own = self::TRADES[$trade]['off'] ?? [];
        $off = $off === null ? $own : array_values(array_intersect(array_keys(self::FEATURES), array_map('strval', $off)));
        $fixed = in_array('TALIXIO_TRADE', Settings::locked(), true); // 1.257.0: the organisation's; what is out of sight stays theirs
        if ($fixed && $trade !== $this->id()) return ['TALIXIO_TRADE' => 'set on the admin page'];
        $not = self::withheld(); // not the person's choice: not written with it, so that it comes back as it was when the offer includes it
        $off = array_values(array_unique(array_merge(array_diff($off, $not), array_intersect($own, $not))));
        $same = !array_diff($off, $own) && !array_diff($own, $off);
        $errors = Settings::save($this->app->cfg->dataDir, ($fixed ? [] : ['TALIXIO_TRADE' => $trade]) + ($same ? [] : ['TALIXIO_FEATURES_OFF' => $off]), $same ? ['TALIXIO_FEATURES_OFF'] : []);
        if (!$errors) Settings::apply($this->app->cfg->dataDir);
        return $errors;
    }
}
