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
        'pilotage' => ['Pilotage', 'Coding agents and their objectives.', ['pilotage'], [], ['agents_', 'agent_', 'goal_', 'direct', 'directive_', 'conductor_', 'ask_director', 'role_']],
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

    /**
     * name, about; off: the features out of sight; start: settings used while nobody chose otherwise; level: what a new space
     * starts at, when the current model may read it; simple: what only concerns whoever runs the server is out of sight
     * (web/app/498-simple.js, Settings::SIMPLE); words: the interface's own texts said another way, per language, keyed by the
     * English text; ideas: what an empty conversation proposes; prompt: what the assistant is told.
     */
    public const TRADES = [
        'lawyer' => [
            'name' => 'Lawyer', 'about' => 'A law firm in France: one space per matter, legal research with its sources, professional secrecy first.',
            'off' => ['apps', 'pilotage', 'team', 'business', 'dolibarr', 'infra', 'spotify', 'assistants', 'prediction', 'technical'],
            'start' => ['TALIXIO_SOVEREIGN_ONLY' => '1', 'TALIXIO_NOTIFY_NEUTRAL' => '1', 'TALIXIO_GUESTS' => '1', 'TALIXIO_THEME' => 'cabinet'],
            'simple' => true,
            'level' => 'confidential',
            'words' => [
                'en' => [
                    'Space' => 'Matter', 'Spaces' => 'Matters', 'New space' => 'New matter', 'New space here' => 'New matter here', 'Switch space' => 'Switch matter', 'Open space' => 'Open matter',
                    'Edit this space…' => 'Edit this matter…', 'Import a space…' => 'Import a matter…', 'Space restored.' => 'Matter restored.', 'Space saved.' => 'Matter saved.', 'This space is archived' => 'This matter is archived',
                    'Space archived: its conversation is kept.' => 'Matter archived: its conversation is kept.', 'Space deleted. Its documents are still in the library.' => 'Matter deleted. Its documents are still in the library.',
                    'Instructions for this space' => 'Instructions for this matter',
                    'A separate conversation for one subject, with its own documents folder, instructions and notes. It doesn\'t see your other spaces unless you ask.' => 'A separate conversation for one matter, with its own documents folder, instructions and notes. It doesn\'t see your other matters unless you ask.',
                    'People' => 'Clients and contacts',
                    'My organisation' => 'My firm', 'Name of your organisation' => 'Name of the firm',
                    'Every 15 minutes: to answer / to do / to read / low priority (Mail page, morning briefing). Learns from your corrections; the fast model only when unsure.' => 'To answer, to do, to read, or can wait: on the Mail page and in the morning briefing. It learns when you move an email.',
                    'Google Calendar or Outlook: follow the steps, fill in your app\'s ID and secret in the fields below, save, then press "Connect". Other calendars: iCal links to read, CalDAV to add events. Events are always added after your approval.' => 'Your appointments and hearings, read by the assistant; it adds one only after your approval.',
                    'At this time (e.g. 09:00), a notification lists what newly hangs: objectives without news, emails to answer, tasks past their date, your gestures, requests, the agent team\'s open missions. Said once, again after a week. Empty = off. No model call.' => 'At this time (e.g. 09:00), a notification lists what is left hanging: emails to answer, tasks past their date, requests. Empty = off.',
                    'What waits for you, in every space: approvals, agents’ questions, mail to deal with and unread notifications. Each one opens where it comes from.' => 'What waits for you, in every matter: approvals, emails to deal with and unread notifications.',
                    'Your own mailbox (e.g. first.last@example.com): reads without marking as read, writes drafts, sends only after your approval.' => 'The assistant sorts your emails and prepares your replies. Nothing leaves without your approval.',
                    'Model' => 'AI',
                    'Model and budget' => 'Your AI',
                    'The assistant\'s brain, and how much it may spend.' => 'The AI that reads your questions and documents. Choose one hosted in Europe.',
                    'Channels' => 'Notifications',
                    'Where the assistant reaches you, and where you can write to it.' => 'How the assistant lets you know.',
                    'The services the assistant uses for you: your mailbox, calendar, music and other tools.' => 'Your mailbox, your calendar and the legal databases.',
                    'I run on your server around the clock, remember what matters to you, and can message you first. Try one of these:' => 'I know your matters, your documents and your deadlines, and I look up the law with its sources. Where shall we start?',
                    'Watch and draft' => 'Legal watch',
                    'Follows topics for you (a newsletter, a market, a technology…) and writes the draft of the next issue in your library.' => 'Follows your areas of law (case law, statutes, reforms) and writes a note with its sources in your library.',
                    'AI news that matters for small businesses: new models, tools, regulation…' => 'Commercial leases: rulings of the Cour de cassation, reforms, notable appeal decisions…',
                    'Business owners, not technical' => 'The firm\'s partners and associates',
                    'A title, a 2-line intro, 5 items with a short comment and the link' => 'For each ruling: court, date, number, what it changes, and the link',
                    'Home, Client Alice, Health…' => 'Martin v. Durand, SCI des Lilas (lease)…',
                    '/Home (optional)' => '/Martin v. Durand (optional)',
                    'Turn on a template above, or just ask in the chat: « remind me tomorrow at 9 to call the bank », « every Friday at 5 pm, list my pending quotes ».' => 'Turn on a template above, or just ask in the chat: « remind me two weeks before the hearing », « every Friday at 5 pm, list the deadlines of the coming week ».',
                    'When a request takes time (comparing offers, reading many documents, searching the web), the assistant hands it to a job and brings the report back to the chat. Try: « compare the five most used invoicing tools for small businesses ».' => 'When a request takes time (reading a whole file, looking up case law), the assistant works on it in the background and brings the report back to the chat. Try: « find the rulings of the last three years on hidden defects in used cars ».',
                ],
                'fr' => [
                    'Space' => 'Affaire', 'Spaces' => 'Affaires', 'New space' => 'Nouvelle affaire', 'New space here' => 'Nouvelle affaire ici', 'Switch space' => 'Changer d’affaire', 'Open space' => 'Ouvrir l’affaire',
                    'Edit this space…' => 'Modifier cette affaire…', 'Import a space…' => 'Importer une affaire…', 'Space restored.' => 'Affaire restaurée.', 'Space saved.' => 'Affaire enregistrée.', 'This space is archived' => 'Cette affaire est archivée',
                    'Space archived: its conversation is kept.' => 'Affaire archivée : sa conversation est conservée.', 'Space deleted. Its documents are still in the library.' => 'Affaire supprimée. Ses documents sont toujours dans la bibliothèque.',
                    'Instructions for this space' => 'Consignes pour cette affaire',
                    'A separate conversation for one subject, with its own documents folder, instructions and notes. It doesn\'t see your other spaces unless you ask.' => 'Une conversation à part pour une affaire, avec son dossier de documents, ses consignes et ses notes. Elle ne voit pas vos autres affaires, sauf si vous le demandez.',
                    'People' => 'Clients et contacts',
                    'My organisation' => 'Mon cabinet', 'Name of your organisation' => 'Nom du cabinet',
                    'Every 15 minutes: to answer / to do / to read / low priority (Mail page, morning briefing). Learns from your corrections; the fast model only when unsure.' => 'À répondre, à faire, à lire, ou peut attendre : dans la page Mails et le briefing du matin. Il apprend quand vous déplacez un mail.',
                    'Google Calendar or Outlook: follow the steps, fill in your app\'s ID and secret in the fields below, save, then press "Connect". Other calendars: iCal links to read, CalDAV to add events. Events are always added after your approval.' => 'Vos rendez-vous et vos audiences, lus par l’assistant ; il n’en ajoute un qu’avec votre accord.',
                    'At this time (e.g. 09:00), a notification lists what newly hangs: objectives without news, emails to answer, tasks past their date, your gestures, requests, the agent team\'s open missions. Said once, again after a week. Empty = off. No model call.' => 'À cette heure (par ex. 09:00), une notification liste ce qui traîne : mails à répondre, tâches en retard, demandes. Vide = désactivé.',
                    'What waits for you, in every space: approvals, agents’ questions, mail to deal with and unread notifications. Each one opens where it comes from.' => 'Ce qui vous attend, dans toutes vos affaires : validations, mails à traiter et notifications non lues.',
                    'Your own mailbox (e.g. first.last@example.com): reads without marking as read, writes drafts, sends only after your approval.' => 'L’assistant trie vos mails et prépare vos réponses. Rien ne part sans votre accord.',
                    'Model' => 'IA',
                    'Model and budget' => 'Votre IA',
                    'The assistant\'s brain, and how much it may spend.' => 'L’IA qui lit vos questions et vos documents. Choisissez-la hébergée en Europe.',
                    'Channels' => 'Notifications',
                    'Where the assistant reaches you, and where you can write to it.' => 'Comment l’assistant vous prévient.',
                    'The services the assistant uses for you: your mailbox, calendar, music and other tools.' => 'Votre boîte mail, votre agenda et les bases de droit.',
                    'I run on your server around the clock, remember what matters to you, and can message you first. Try one of these:' => 'Je connais vos affaires, vos documents et vos échéances, et je cherche le droit avec ses sources. Par où commençons-nous ?',
                    'Watch and draft' => 'Veille juridique',
                    'Follows topics for you (a newsletter, a market, a technology…) and writes the draft of the next issue in your library.' => 'Suit vos domaines (jurisprudence, textes, réformes) et rédige une note avec ses sources dans votre bibliothèque.',
                    'AI news that matters for small businesses: new models, tools, regulation…' => 'Baux commerciaux : arrêts de la Cour de cassation, réformes, décisions d’appel marquantes…',
                    'Business owners, not technical' => 'Les associés et collaborateurs du cabinet',
                    'A title, a 2-line intro, 5 items with a short comment and the link' => 'Pour chaque arrêt : juridiction, date, numéro, ce qu’il change, et le lien',
                    'Home, Client Alice, Health…' => 'Martin c. Durand, SCI des Lilas (bail)…',
                    '/Home (optional)' => '/Martin c. Durand (facultatif)',
                    'Turn on a template above, or just ask in the chat: « remind me tomorrow at 9 to call the bank », « every Friday at 5 pm, list my pending quotes ».' => 'Activez un modèle ci-dessus, ou demandez simplement dans la discussion : « rappelle-moi l’audience deux semaines avant », « chaque vendredi à 17 h, liste les échéances de la semaine à venir ».',
                    'When a request takes time (comparing offers, reading many documents, searching the web), the assistant hands it to a job and brings the report back to the chat. Try: « compare the five most used invoicing tools for small businesses ».' => 'Quand une demande prend du temps (lire tout un dossier, chercher la jurisprudence), l’assistant y travaille en arrière-plan et rapporte le compte rendu dans la discussion. Essayez : « trouve les arrêts des trois dernières années sur le vice caché d’une voiture d’occasion ».',
                ],
            ],
            'ideas' => ['What can you do for my firm?', 'Find the case law on abusive termination of commercial relations, with links', 'Summarise the documents of this matter: facts, dates, claims', 'Remind me two weeks before each deadline of this matter'],
            'prompt' => "The user is a lawyer practising in France. They call a space « une affaire » (a matter); say it that way too. "
                . "Their files are covered by professional secrecy: put nothing from a matter (a name, a fact, a figure) in a web search or a form, and nothing from one matter in another.\n"
                . "Law: look it up with the law tools (Légifrance, JudiLibre, EUR-Lex) rather than from memory. Give for each text or decision its exact reference and its link, and the date you read it. "
                . "Never give a reference you did not find: say what you could not verify. Separate what the texts say from your own analysis.\n"
                . "Drafts (letters, submissions, notes) are proposals the lawyer reviews and signs. A procedural time limit you work out is to be checked: show the rule, the starting point and the calculation.",
        ],
    ];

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

    private function id(): string { return $this->app->cfg->trade; }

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
        return ['id' => $this->id(), 'withheld' => self::withheld(), 'off' => $off, 'views' => $of(2), 'groups' => $of(3), 'words' => (object)($t['words'] ?? []), 'ideas' => $t['ideas'] ?? [], 'simple' => $t['simple'] ?? false,
            'level' => $t && $this->app->privacy()->modelBlocked($t['level']) === null ? $t['level'] : 'internal'];
    }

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
        if ($this->id() !== 'lawyer') return [];
        $c = $this->app->cfg;
        $steps = [
            ['label' => 'Choose an AI hosted in Europe, or on your own server', 'href' => '#settings/model', 'done' => $c->provider === 'sovereign' || $c->localModels()],
            ['label' => 'Mask names and personal data before they reach the AI', 'href' => '#privacy/masked', 'done' => $this->app->pii()->enabled()],
            ['label' => 'Connect your mailbox', 'href' => '#settings/accounts', 'done' => $c->mailboxImapHost !== ''],
            ['label' => 'Open your first matter', 'href' => '#new-space', 'done' => count($this->app->spaces()->all(true)) > 1],
            ['label' => 'Connect French law (a free PISTE account)', 'href' => '#settings/accounts', 'done' => $c->pisteClientId !== '' && $c->pisteClientSecret !== ''],
            ['label' => 'Turn on two-step sign-in', 'href' => '#settings/security', 'done' => (Settings::load($c->dataDir)['TALIXIO_TOTP_SECRET'] ?? '') !== ''],
        ];
        return array_values(array_filter($steps, fn($s) => !in_array(['Connect your mailbox' => 'mail', 'Connect French law (a free PISTE account)' => 'law'][$s['label']] ?? '', $c->featuresOff, true))); // not what is out of sight
    }

    /** Saves the choice. $off: the features put out of sight (null: the profession's own list). @return array errors by key */
    public function save(string $trade, ?array $off): array
    {
        $own = self::TRADES[$trade]['off'] ?? [];
        $off = $off === null ? $own : array_values(array_intersect(array_keys(self::FEATURES), array_map('strval', $off)));
        $not = self::withheld(); // not the person's choice: not written with it, so that it comes back as it was when the offer includes it
        $off = array_values(array_unique(array_merge(array_diff($off, $not), array_intersect($own, $not))));
        $same = !array_diff($off, $own) && !array_diff($own, $off);
        $errors = Settings::save($this->app->cfg->dataDir, ['TALIXIO_TRADE' => $trade] + ($same ? [] : ['TALIXIO_FEATURES_OFF' => $off]), $same ? ['TALIXIO_FEATURES_OFF'] : []);
        if (!$errors) Settings::apply($this->app->cfg->dataDir);
        return $errors;
    }
}
