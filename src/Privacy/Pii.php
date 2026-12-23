<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Pseudonymisation (1.65.0, docs/design/pseudonymisation.md): personal data is replaced by placeholders such as
 * <PERSON_12> in what Talixio stores of the library and in everything sent to a model, and restored for the user.
 * One placeholder per value for the whole database (pii_entities), with variants for the forms of one value
 * (pii_forms: "Jean Dupont" <PERSON_12>, "Dupont" <PERSON_12a>), so restoring gives back the exact text.
 * restore(mask($t)) === $t for any text: placeholder look-alikes already in a text are escaped (a word joiner after "<").
 */
final class Pii
{
    public const TYPES = ['PERSON', 'ORG', 'EMAIL', 'PHONE', 'IBAN', 'CARD', 'NIR', 'SIRET', 'ADDRESS', 'PROJECT', 'OTHER'];
    public const POLICIES = ['default', 'send', 'mask', 'ignore'];
    /** Values matched by their known forms anywhere (the structured ones are found again by their own rule). */
    private const BY_FORM = ['PERSON', 'ORG', 'ADDRESS', 'PROJECT', 'OTHER'];
    /** Tools that hand their arguments to a web site or a search engine: a masked value is refused, never restored. */
    public const WEB_TOOLS = ['web_search', 'fetch_url', 'browser_open', 'browser_read', 'browser_click', 'browser_type', 'browser_select', 'browser_back',
        'browser_screenshot', 'legifrance_search', 'eurlex_search', 'judilibre_search'];
    /** Never masked unless the user adds them by hand: product names that look like a first name and a surname. */
    public const NEVER_DEFAULT = ['Claude Code', 'Claude Desktop', 'Claude Pro', 'Claude Max', 'Claude Opus', 'Claude Sonnet', 'Claude Haiku', 'Talixio', 'Mistral Large', 'Mistral Medium', 'Mistral Small'];
    public const PASS = 40;
    private const J = "\u{2060}"; // word joiner: escapes a "<" that would start a placeholder
    private const T = 'PERSON|ORG|EMAIL|PHONE|IBAN|CARD|NIR|SIRET|ADDRESS|PROJECT|OTHER';
    public const MARKER_TYPES = self::T; // Store: the texts older code left masked at pii 0 (1.89.1)

    /** Common first names (French and European): a first name followed by a capitalised word is a person. */
    private const FIRST = 'Adam|Adèle|Adrien|Agathe|Agnès|Aimé|Alain|Albert|Alexandre|Alexandra|Alexis|Alice|Aline|Alix|Amandine|Amélie|Anaïs|André|Andrée|Andrea|Angélique|Anne|Annie|Antoine|Antoinette|Apolline|Arnaud|Arthur|Audrey|Augustin|Aurélie|Aurélien|Axel|Baptiste|Barbara|Bastien|Béatrice|Benjamin|Benoît|Benoit|Bernadette|Bernard|Bertrand|Brigitte|Bruno|Camille|Carine|Carole|Caroline|Catherine|Cécile|Céline|Charles|Charlotte|Chantal|Christelle|Christian|Christine|Christophe|Claire|Clara|Claude|Claudine|Clément|Clémence|Colette|Corinne|Cyril|Damien|Daniel|Danielle|David|Delphine|Denis|Denise|Didier|Dominique|Dorothée|Édouard|Edouard|Élise|Elise|Élodie|Elodie|Emma|Emmanuel|Emmanuelle|Éric|Eric|Estelle|Étienne|Etienne|Eva|Fabien|Fabienne|Fabrice|Florence|Florent|Florian|Francis|Franck|François|Françoise|Frédéric|Frederic|Frédérique|Gabriel|Gabrielle|Gaëlle|Gaël|Gaspard|Geneviève|Georges|Gérard|Gilbert|Gilles|Ginette|Grégoire|Grégory|Guillaume|Guy|Hélène|Helene|Henri|Hervé|Herve|Hugo|Hugues|Inès|Irène|Isabelle|Jacqueline|Jacques|Jean|Jeanne|Jérémy|Jérôme|Jerome|Joël|Joëlle|Jonathan|Joseph|Josiane|Jules|Julia|Julie|Julien|Juliette|Justine|Karine|Kevin|Laetitia|Laëtitia|Laura|Laure|Laurence|Laurent|Léa|Léon|Léo|Liliane|Louis|Louise|Luc|Lucas|Lucie|Lucien|Ludovic|Lydie|Madeleine|Manon|Marc|Marcel|Margaux|Marguerite|Maria|Marianne|Marie|Marine|Marion|Martine|Mathieu|Matthieu|Mathilde|Maurice|Maxime|Mélanie|Michel|Michèle|Micheline|Mickaël|Monique|Morgane|Muriel|Nadia|Nadine|Natacha|Nathalie|Nicolas|Nicole|Noémie|Océane|Olivier|Pascal|Pascale|Patricia|Patrick|Paul|Pauline|Philippe|Pierre|Quentin|Raphaël|Raymond|Régis|Rémi|Rémy|Renaud|René|Richard|Robert|Roger|Romain|Sabine|Samuel|Sandrine|Sarah|Sébastien|Sebastien|Serge|Simon|Simone|Solène|Sophie|Stéphane|Stephane|Stéphanie|Suzanne|Sylvain|Sylvie|Théo|Thierry|Thomas|Thibault|Thibaut|Tristan|Valentin|Valérie|Valerie|Véronique|Victor|Vincent|Virginie|Xavier|Yann|Yannick|Yves|Yvette|Yvonne|Zoé|'
        . 'Alessandro|Andreas|Anna|Carlos|Elena|Francesca|Giovanni|Giuseppe|Hans|Javier|John|Jose|José|Juan|Klaus|Lars|Luca|Lukas|Marco|Maria|Markus|Martin|Matteo|Michael|Miguel|Pablo|Peter|Sara|Stefan|Thomas|Wolfgang|James|Robert|William|David|Mary|Elizabeth|Jennifer|Susan|Linda|Emily|Olivia|Sophia|Mark|Steven|Andrew|Brian|Daniel|George|Edward|Jack|Harry|Oliver';
    /** Capitalised words that follow a civility or a first name without being a surname. */
    private const NOT_NAMES = ['le', 'la', 'les', 'l', 'de', 'du', 'des', 'et', 'ou', 'un', 'une', 'maire', 'président', 'presidente', 'présidente', 'president', 'directeur', 'directrice',
        'ministre', 'préfet', 'prefet', 'juge', 'bâtonnier', 'batonnier', 'conseiller', 'conseillère', 'député', 'sénateur', 'docteur', 'professeur', 'maître', 'maitre', 'madame', 'monsieur',
        'the', 'and', 'or', 'of', 'to', 'in', 'on', 'for', 'with', 'from', 'by', 'at', 'is', 'was', 'a', 'an', 'il', 'elle', 'nous', 'vous', 'ils', 'elles', 'je', 'tu', 'on', 'ce', 'cet', 'cette',
        'mon', 'ma', 'mes', 'ton', 'ta', 'son', 'sa', 'ses', 'notre', 'votre', 'leur', 'dit', 'dite', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche',
        'janvier', 'février', 'fevrier', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'aout', 'septembre', 'octobre', 'novembre', 'décembre', 'decembre', 'paris', 'france'];
    /** First words of company names that are common words: never a short form of the company on their own. */
    private const GENERIC = ['banque', 'groupe', 'credit', 'societe', 'compagnie', 'caisse', 'mutuelle', 'cabinet', 'agence', 'institut', 'centre', 'maison', 'laboratoires', 'laboratoire',
        'transports', 'assurances', 'assurance', 'services', 'france', 'europe', 'international', 'consulting', 'conseil', 'conseils', 'immobilier', 'garage', 'pharmacie', 'boulangerie',
        'hotel', 'restaurant', 'atelier', 'entreprise', 'association', 'fondation', 'office', 'bureau', 'studio', 'clinique', 'ecole', 'universite', 'the', 'new', 'global', 'digital', 'general', 'generale'];
    /** Capitalised words that start a sentence before a company name ("Selon Acme SAS"). */
    private const LEADERS = ['le', 'la', 'les', 'l', 'selon', 'chez', 'avec', 'pour', 'par', 'dans', 'hier', 'aujourd', 'la société', 'société', 'notre', 'votre', 'leur', 'sa', 'son', 'the', 'our', 'with', 'for', 'by', 'from',
        'contrat', 'facture', 'client', 'fournisseur', 'et', 'de', 'du', 'des', 'à', 'a', 'au', 'aux', 'en', 'entre', 'vers', 'sur', 'sous', 'cher', 'chère', 'bonjour', 'merci'];
    /**
     * Everyday words (folded) that are never a name on their own (1.67.2): "Marie Avec" in a title-case heading made
     * "Avec" a surname, and every "avec" was masked. With NOT_NAMES and LEADERS.
     */
    private const COMMON = ['avec', 'sans', 'pour', 'dans', 'chez', 'sur', 'sous', 'entre', 'vers', 'mais', 'donc', 'car', 'puis', 'alors', 'aussi', 'tres', 'plus', 'moins',
        'bien', 'tout', 'tous', 'toute', 'toutes', 'comme', 'quand', 'lors', 'depuis', 'pendant', 'avant', 'apres', 'contre', 'selon', 'voici', 'voila', 'cela', 'ceci', 'celui',
        'celle', 'ceux', 'qui', 'que', 'quoi', 'dont', 'oui', 'non', 'nos', 'vos', 'leurs', 'ces', 'aux', 'par', 'est', 'sont', 'etre', 'avoir', 'fait', 'faire', 'peut',
        'nouveau', 'nouvelle', 'projet', 'reunion', 'rapport', 'objet', 'suite', 'partenariat', 'rencontre', 'equipe', 'equipes', 'point', 'points', 'note', 'notes',
        'compte', 'rendu', 'annexe', 'page', 'total', 'date', 'version', 'bonjour', 'merci', 'cordialement', 'madame', 'monsieur',
        'about', 'after', 'before', 'with', 'without', 'into', 'over', 'under', 'between', 'this', 'that', 'these', 'those', 'here', 'there', 'and', 'the', 'for', 'from',
        'meeting', 'report', 'project', 'team', 'summary', 'update', 'new', 'all', 'some', 'more', 'most', 'other', 'such', 'only', 'same', 'also', 'very', 'just',
        'then', 'than', 'when', 'where', 'which', 'who', 'what', 'how', 'why', 'because', 'while', 'during', 'until', 'against', 'among', 'through', 'dear', 'thanks', 'regards',
        'open', 'close', 'connect', 'login', 'share', 'send', 'save', 'edit', 'view', 'file', 'files', 'data', 'app', 'apps', 'web', 'online', 'free', 'premium', 'beta']; // 1.67.3: interface words

    /** @var array<string,array{entity:int,variant:string,type:string,policy:string}>|null form => its value */
    private ?array $forms = null;
    /** @var array<int,array>|null entity id => row */
    private ?array $entities = null;
    /** @var array<string,string> "12a" => form */
    private array $byPlaceholder = [];
    private ?array $formRegexes = null;
    private ?array $never = null;
    private bool $schemaDone = false;
    /** @var array<string,string> outbound results of this process (the system prompt is the same at every step) */
    private array $memo = [];
    /** @var array<string,true> look-alikes (`<PERSON_12>`) a real text held, given back as written in this process: the web answer's safety net leaves them */
    private array $asWritten = [];

    public function __construct(private App $app) {}

    // ---- the switch ----

    /** On by default. TALIXIO_PII=0/1 in the server's environment overrides the setting of the Privacy page. */
    public function enabled(): bool
    {
        $env = getenv('TALIXIO_PII');
        if ($env !== false && $env !== '') return $env === '1';
        return $this->app->store->get('pii_on', '1') === '1';
    }

    public function forced(): bool { $env = getenv('TALIXIO_PII'); return $env !== false && $env !== ''; }

    public function setEnabled(bool $on): void
    {
        $this->app->store->set('pii_on', $on ? '1' : '0');
        $this->memo = [];
    }

    // ---- storage ----

    public function schema(): void
    {
        if ($this->schemaDone) return;
        $db = $this->app->store->db;
        $db->exec("CREATE TABLE IF NOT EXISTS pii_entities(id INTEGER PRIMARY KEY, type TEXT NOT NULL, key TEXT NOT NULL, label TEXT NOT NULL,
                policy TEXT NOT NULL DEFAULT 'default', source TEXT NOT NULL DEFAULT 'rule', created INTEGER NOT NULL, UNIQUE(type, key));
            CREATE TABLE IF NOT EXISTS pii_forms(id INTEGER PRIMARY KEY, entity INTEGER NOT NULL, form TEXT NOT NULL UNIQUE, variant TEXT NOT NULL, UNIQUE(entity, variant));
            CREATE TABLE IF NOT EXISTS pii_doc_forms(file INTEGER NOT NULL, form TEXT NOT NULL, entity INTEGER NOT NULL, PRIMARY KEY(file, form));");
        $cols = array_column($this->app->store->q('PRAGMA table_info(files)')->fetchAll(), 'name');
        if ($cols && !in_array('pii', $cols, true)) $db->exec('ALTER TABLE files ADD COLUMN pii INTEGER NOT NULL DEFAULT 0');
        if ($cols && !in_array('pii_deep', $cols, true)) $db->exec('ALTER TABLE files ADD COLUMN pii_deep INTEGER NOT NULL DEFAULT 0'); // read by the detection model (phase 4)
        $this->schemaDone = true;
    }

    private function load(): void
    {
        if ($this->forms !== null) return;
        $this->schema();
        $this->entities = [];
        foreach ($this->app->store->q('SELECT * FROM pii_entities')->fetchAll() as $e) $this->entities[(int)$e['id']] = $e;
        $this->forms = []; $this->byPlaceholder = [];
        foreach ($this->app->store->q('SELECT entity, form, variant FROM pii_forms')->fetchAll() as $f) {
            $e = $this->entities[(int)$f['entity']] ?? null;
            if (!$e) continue;
            $this->forms[$f['form']] = ['entity' => (int)$f['entity'], 'variant' => $f['variant'], 'type' => $e['type'], 'policy' => $e['policy']];
            $this->byPlaceholder[$f['entity'] . $f['variant']] = $f['form'];
        }
        $this->formRegexes = null;
    }

    /** Forget what this process has loaded (another process may have added values). */
    public function reload(): void { $this->forms = null; $this->entities = null; $this->formRegexes = null; $this->never = null; $this->memo = []; }

    public static function fold(string $s): string { return Graph::norm($s); }

    private static function key(string $type, string $form): string
    {
        return match ($type) {
            'EMAIL' => strtolower(trim($form)),
            'PHONE' => self::phoneKey($form),
            'IBAN', 'CARD', 'NIR', 'SIRET' => strtoupper((string)preg_replace('/[^0-9A-Za-z]/', '', $form)),
            'ORG' => self::fold((string)preg_replace('/\s+' . self::LEGAL . '$/u', '', trim($form))),
            default => self::fold($form),
        };
    }

    private static function phoneKey(string $p): string
    {
        $d = (string)preg_replace('/\D/', '', $p);
        if (str_starts_with($p, '+') || str_starts_with($d, '00')) {
            $d = ltrim(str_starts_with($d, '00') ? substr($d, 2) : $d, '');
            if (str_starts_with($d, '33')) { $r = substr($d, 2); return '0' . ltrim($r, '0'); }
            return '+' . $d;
        }
        return $d;
    }

    private static function variantName(int $n): string
    {
        if ($n === 0) return '';
        $s = '';
        while ($n > 0) { $n--; $s = chr(97 + $n % 26) . $s; $n = intdiv($n, 26); }
        return $s;
    }

    /** The value a form belongs to, created if new. $entity: attach the form to this value (a surname of a known person). */
    private function formFor(string $type, string $form, string $source, ?int $entity = null): array
    {
        $this->load();
        if (isset($this->forms[$form])) return $this->forms[$form];
        $s = $this->app->store;
        if ($entity === null || !isset($this->entities[$entity])) {
            $key = self::key($type, $form);
            if ($key === '') $key = self::fold($form);
            $s->q('INSERT OR IGNORE INTO pii_entities(type, key, label, source, created) VALUES(?,?,?,?,?)', [$type, $key, $form, $source, time()]);
            $row = $s->q('SELECT * FROM pii_entities WHERE type = ? AND key = ?', [$type, $key])->fetch();
            $entity = (int)$row['id'];
            $this->entities[$entity] = $row;
        }
        for ($try = 0; $try < 50; $try++) {
            $existing = $s->q('SELECT entity, variant FROM pii_forms WHERE form = ?', [$form])->fetch();
            if ($existing) { $entity = (int)$existing['entity']; $variant = (string)$existing['variant']; break; }
            $n = (int)$s->q('SELECT COUNT(*) FROM pii_forms WHERE entity = ?', [$entity])->fetchColumn() + $try;
            $variant = self::variantName($n);
            try { $s->q('INSERT INTO pii_forms(entity, form, variant) VALUES(?,?,?)', [$entity, $form, $variant]); break; }
            catch (\PDOException) { continue; } // another process took this variant (or this form) meanwhile
        }
        if (!isset($this->entities[$entity])) $this->entities[$entity] = $s->q('SELECT * FROM pii_entities WHERE id = ?', [$entity])->fetch();
        $e = $this->entities[$entity];
        $this->forms[$form] = ['entity' => $entity, 'variant' => $variant ?? '', 'type' => $e['type'], 'policy' => $e['policy']];
        $this->byPlaceholder[$entity . ($variant ?? '')] = $form;
        $this->formRegexes = null;
        return $this->forms[$form];
    }

    public static function placeholder(array $v): string { return '<' . $v['type'] . '_' . $v['entity'] . $v['variant'] . '>'; }

    // ---- masking and restoring ----

    private static function escape(string $t): string
    {
        return str_contains($t, '<') ? (string)preg_replace('/<(?=' . self::J . '*(?:' . self::T . ')_\d)/u', '<' . self::J, $t) : $t;
    }

    private static function unescape(string $t): string
    {
        return str_contains($t, '<' . self::J) ? (string)preg_replace('/<' . self::J . '(?=' . self::J . '*(?:' . self::T . ')_\d)/u', '<', $t) : $t;
    }

    /** unescape(), noting the look-alikes it gives back as written (a real text held them), for restoreDeep(). */
    private function unescapeNoting(string $t): string
    {
        if (!str_contains($t, '<' . self::J)) return $t;
        if (preg_match_all('/<' . self::J . '((?:' . self::T . ')_\d+[a-z]{0,3}>)/u', $t, $mm)) {
            if (count($this->asWritten) > 2000) $this->asWritten = [];
            foreach ($mm[1] as $x) $this->asWritten['<' . $x] = true;
        }
        return self::unescape($t);
    }

    /**
     * A real text shown on a screen as it is (a note's source, a memory file, a rendered page): its look-alikes escaped,
     * so the web answer's safety net (restoreDeep) shows them as written instead of the value of the marker they look like.
     * restoreDeep takes the escape off. Only for a web answer.
     */
    public function asWritten(string|array $real): string|array
    {
        if (is_string($real)) return str_contains($real, '<') ? self::escape($real) : $real;
        array_walk_recursive($real, function (&$v) { if (is_string($v) && str_contains($v, '<')) $v = self::escape($v); });
        return $real;
    }

    /**
     * The text with every personal value replaced by its placeholder. $file: also the forms masked "only in this document".
     * $deep: the local detection model looks too (phase 4: the worker's pass over the library only, PiiModel).
     */
    public function mask(string $text, int $file = 0, bool $deep = false): string
    {
        if (trim($text) === '' || !mb_check_encoding($text, 'UTF-8')) return $text;
        $text = self::escape($text);
        $found = $deep ? $this->app->piiModel()->find($text) : []; // before detect(): the model call reloads the values (ShieldedProvider)
        $spans = $this->detect($text, $file, $found);
        if (!$spans) return $text;
        $out = ''; $at = 0;
        foreach ($spans as [$start, $end, $type, $source, $entity]) {
            $form = substr($text, $start, $end - $start);
            $v = $this->formFor($type, $form, $source, $entity);
            $out .= substr($text, $at, $start - $at) . self::placeholder($v);
            $at = $end;
        }
        return $out . substr($text, $at);
    }

    /**
     * Placeholders back to their forms. $keep(array $value): true leaves that placeholder (the model may not see the value).
     * $lenient: also the shapes models write (PERSON_12, [PERSON_12], <PERSON 12>).
     */
    public function restore(string $text, ?callable $keep = null, bool $lenient = false, bool $unescape = true, array $asIs = []): string
    {
        if ($text === '' || !preg_match('/(?:' . self::T . ')[_ ]\d/', $text)) return $unescape ? $this->unescapeNoting($text) : $text;
        $this->load();
        if (preg_match_all('/<(?:' . self::T . ')_(\d+[a-z]{0,3})>/u', $text, $all)) // a marker another process made since this one loaded (the worker runs for hours)
            foreach ($all[1] as $k) if (!isset($this->byPlaceholder[$k])) { $this->reload(); $this->load(); break; }
        $re = $lenient ? '/(?<![\p{L}\d_\x{2060}])(?:<|\[)?(' . self::T . ')[_ ](\d+)([a-z]{0,3})(?:>|\])?(?![\p{L}\d_])/u' : '/<(' . self::T . ')_(\d+)([a-z]{0,3})>/u';
        $text = (string)preg_replace_callback($re, function ($m) use ($keep, $asIs) {
            if (isset($asIs[$m[0]])) return $m[0]; // a look-alike a real text held, given back as written earlier in this answer
            $form = $this->byPlaceholder[$m[2] . $m[3]] ?? null;
            if ($form === null && $m[3] !== '' && ($this->byPlaceholder[$m[2]] ?? null) !== null && isset($this->entities[(int)$m[2]])) $form = null; // unknown variant: shown as is
            if ($form === null) return $m[0];
            $v = $this->forms[$form];
            if ($v['type'] !== $m[1]) return $m[0];
            if ($keep && $keep($v)) return self::placeholder($v);
            return $form;
        }, $text);
        return $unescape ? $this->unescapeNoting($text) : $text;
    }

    /** Masked text of a library file: always from the real text, so masking twice changes nothing. */
    public function maskStored(string $text, int $file, bool $deep = false): string { return $this->mask($this->restore($text), $file, $deep); }

    /** Would this value reach the model as is at this level? */
    public function sends(array $v, string $level): bool
    {
        $p = isset($this->entities[$v['entity']]) ? (string)$this->entities[$v['entity']]['policy'] : $v['policy'];
        if ($p === 'send' || $p === 'ignore') return true;
        if ($p === 'mask') return false;
        if ($level === 'secret') return true; // only local models read a Secret space
        return $v['type'] === 'ORG' && $level === 'internal';
    }

    /** What a model may read of this text: masked, then the values the policy lets through put back. Local model: all real. */
    public function forModel(string $text, string $level, bool $local): string
    {
        if (!$this->enabled() || $local) return $this->restore($text);
        if (trim($text) === '') return $text;
        $k = $level . "\0" . md5($text);
        if (isset($this->memo[$k])) return $this->memo[$k];
        $out = $this->restore($this->mask($this->restore($text)), fn($v) => !$this->sends($v, $level), false, false); // look-alikes stay escaped for the model
        if (count($this->memo) > 200) $this->memo = [];
        return $this->memo[$k] = $out;
    }

    /** The values of a masked text: [placeholder, form, type, entity, policy, sent] for the viewer's highlights. */
    public function marks(string $masked, string $level): array
    {
        $this->load();
        if (!preg_match_all('/<(' . self::T . ')_(\d+)([a-z]{0,3})>/u', $masked, $mm, PREG_SET_ORDER)) return [];
        $out = [];
        foreach ($mm as $m) {
            $form = $this->byPlaceholder[$m[2] . $m[3]] ?? null;
            if ($form === null || isset($out[$form])) continue;
            $v = $this->forms[$form];
            $e = $this->entities[$v['entity']] ?? [];
            $out[$form] = ['form' => $form, 'placeholder' => $m[0], 'type' => $v['type'], 'entity' => $v['entity'], 'label' => (string)($e['label'] ?? $form),
                'policy' => (string)($e['policy'] ?? 'default'), 'sent' => $this->sends($v, $level)];
        }
        return array_values($out);
    }

    // ---- detection ----

    private const LEGAL = '(?:SAS|SASU|SARL|SARLU|EURL|SA|SCI|SNC|SCOP|SCA|SCP|SELARL|SELAS|GIE|GmbH|AG|BV|NV|SRL|S\.r\.l\.|SpA|S\.p\.A\.|Ltd\.?|Limited|LLC|LLP|Inc\.?|PLC|plc|Sàrl|ASBL|Oy|AB)';

    /**
     * Spans [start, end, type, source, entity|null] (byte offsets), sorted, never overlapping.
     * $found: [form, type] a detection model found in this text (PiiModel): the least certain, checked like the rules' names.
     */
    public function detect(string $text, int $file = 0, array $found = []): array
    {
        $this->load();
        $firstNames = $this->app->piiDict()->firstNames(); // phase 2: INSEE's first names, when the owner downloaded them
        $c = []; // [start, end, type, source, entity, priority]
        $add = function (int $s, int $e, string $type, string $src, int $prio, ?int $entity = null) use (&$c, $text) {
            while ($e > $s && strpos(" \t\n\r.,;:", $text[$e - 1]) !== false) $e--; // trailing punctuation is not part of the value
            if ($e - $s >= 2) $c[] = [$s, $e, $type, $src, $entity, $prio];
        };
        $all = function (string $re, callable $fn) use ($text) {
            if (preg_match_all($re, $text, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) foreach ($mm as $m) $fn($m);
        };

        // emails, and the name written before an address ("Jean Dupont <jd@x.fr>")
        $all('/(?<![\w.%+-])[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}(?![\w-])/u', fn($m) => $add($m[0][1], $m[0][1] + strlen($m[0][0]), 'EMAIL', 'rule', 9));
        $all('/(?<![\p{L}])(\p{Lu}[\p{L}\'’.-]*(?:\s\p{Lu}[\p{L}\'’.-]*){1,3})\s*<[^<>\s@]+@[^<>\s]+>/u', fn($m) => self::namesOk($m[1][0]) && $add($m[1][1], $m[1][1] + strlen($m[1][0]), 'PERSON', 'rule', 6));
        // phones: French numbers, and international ones written with + or 00
        $all('/(?<![\d+\w])(?:(?:\+|00)33\s?(?:\(0\)\s?)?|0)[1-9](?:[\s.-]?\d{2}){4}(?![\d])/u', fn($m) => $add($m[0][1], $m[0][1] + strlen($m[0][0]), 'PHONE', 'rule', 8));
        $all('/(?<![\d+\w])(?:\+|00)(?!33)[1-9]\d{0,2}(?:[\s.-]?\(?\d\)?){6,12}(?![\d])/u', fn($m) => $add($m[0][1], $m[0][1] + strlen($m[0][0]), 'PHONE', 'rule', 7));
        // IBAN (mod 97), card numbers (Luhn), NIR (key), SIREN/SIRET (Luhn, with a word that says so or the SIRET layout)
        $all('/(?<![A-Z0-9])[A-Z]{2}\d{2}(?:\s?[A-Z0-9]{4}){2,7}(?:\s?[A-Z0-9]{1,4})?(?![A-Z0-9])/u', function ($m) use ($add) { if (self::ibanOk($m[0][0])) $add($m[0][1], $m[0][1] + strlen($m[0][0]), 'IBAN', 'rule', 9); });
        $all('/(?<![\d\w])(?:\d{4}[ -]?){3}\d{3,4}(?![\d])/u', function ($m) use ($add) {
            $d = preg_replace('/\D/', '', $m[0][0]);
            if (strlen($d) >= 15 && strlen($d) <= 16 && self::luhn($d) && count(array_unique(str_split($d))) > 2) $add($m[0][1], $m[0][1] + strlen($m[0][0]), 'CARD', 'rule', 8);
        });
        $all('/(?<![\d\w])[12]\s?\d{2}\s?\d{2}\s?(?:\d{2}|2[AB])\s?\d{3}\s?\d{3}\s?\d{2}(?![\d])/u', function ($m) use ($add) { if (self::nirOk($m[0][0])) $add($m[0][1], $m[0][1] + strlen($m[0][0]), 'NIR', 'rule', 9); });
        $all('/(?<![\d\w])\d{3}\s?\d{3}\s?\d{3}(?:\s?\d{5})?(?![\d])/u', function ($m) use ($add, $text) {
            $d = preg_replace('/\D/', '', $m[0][0]);
            if (!self::luhn($d)) return;
            $before = substr($text, max(0, $m[0][1] - 40), min(40, $m[0][1]));
            $said = (bool)preg_match('/(?:SIREN|SIRET|RCS|immatricul|n°\s*(?:d\')?entreprise)/iu', $before);
            if ($said || (strlen($d) === 14 && preg_match('/^\d{3} \d{3} \d{3} \d{5}$/', $m[0][0]))) $add($m[0][1], $m[0][1] + strlen($m[0][0]), 'SIRET', 'rule', 9);
        });
        // French street addresses: number, street type, name, optional postcode and city
        $w = '[\p{Lu}\d][\p{L}\d\'’.-]*';
        $small = '(?:de|du|des|la|le|les|l\'|l’|d\'|d’|à|au|aux|et|sur|en|sous)';
        $all('/(?<![\p{L}\d])\d{1,4}(?:\s?(?:bis|ter|quater|[A-D]))?,?\s(?i:rue|avenue|av\.|boulevard|bd|place|allée|allee|chemin|impasse|quai|route|cours|square|passage|faubourg|rond-point|voie|esplanade|promenade|sentier|lieu-dit|résidence|residence|parvis|cité|cite|hameau)\s(?:' . $small . '\s?)*' . $w . '(?:[ -](?:' . $small . '\s?)*' . $w . '){0,6}(?:,?\s(?:\d{5}|BP\s?\d+)\s\p{Lu}[\p{L}\'’-]*(?:[ -]\p{Lu}[\p{L}\'’-]*){0,4}(?:\sCEDEX(?:\s?\d{1,2})?)?)?/u',
            fn($m) => $add($m[0][1], $m[0][1] + strlen($m[0][0]), 'ADDRESS', 'rule', 7));
        // persons: a civility and a name ("M. Dupont", "Mme Sophie Martin"); the civility stays out of the placeholder
        $sur = '(?:(?:de|du|d\'|d’|van|von|da|di|le|la)\s?)?(?:\p{Lu}{2,}[\p{Lu}\'’-]*|\p{Lu}[\p{Ll}\'’]+(?:-\p{Lu}[\p{Ll}\'’]+)?)';
        $given = '(?:\p{Lu}[\p{Ll}\'’]+(?:-\p{Lu}[\p{Ll}\'’]+)?\s){0,2}(?:\p{Lu}\.\s?)?';
        $all('/(?<![\p{L}])(?:M\.|MM\.|Mme|Mmes|Mlle|Mlles|Me|Maître|Maitre|Dr\.?|Docteur|Pr\.?|Professeur|Madame|Monsieur|Mademoiselle|Mr\.?|Mrs\.?|Ms\.?)\s(' . $given . $sur . ')(?![\p{L}\d_-])/u', function ($m) use ($add) {
            if (!self::namesOk($m[1][0])) return;
            $add($m[1][1], $m[1][1] + strlen($m[1][0]), 'PERSON', 'rule', 6);
        });
        // persons: a known first name and a surname ("Sophie Martin", "Jean-Marc DUPONT")
        $all('/(?<![\p{L}\d_-])(?:' . self::FIRST . ')(?:-(?:' . self::FIRST . '))?(?:\s\p{Lu}\.)?\s(' . $sur . ')(?![\p{L}\d_-])/u', function ($m) use ($add) {
            if (!self::namesOk($m[1][0])) return;
            $add($m[0][1], $m[0][1] + strlen($m[0][0]), 'PERSON', 'rule', 5);
        });
        // persons: a first name of the downloaded dictionary and a surname ("Maëlys Durand"), the same way
        if ($firstNames) $all('/(?<![\p{L}\d_-])(\p{Lu}\p{Ll}+(?:-\p{Lu}\p{Ll}+)?)(?:\s\p{Lu}\.)?\s(' . $sur . ')(?![\p{L}\d_-])/u', function ($m) use ($add, $firstNames) {
            if (!self::firstName($m[1][0], $firstNames) || !self::namesOk($m[2][0])) return;
            $add($m[0][1], $m[0][1] + strlen($m[0][0]), 'PERSON', 'dictionary', 5);
        });
        // what the local detection model found (phase 4), wherever it is written as found
        foreach ($found as [$form, $type]) {
            if (!in_array($type, PiiModel::TYPES, true) || self::common($form) || ($type === 'PERSON' && !self::namesOk($form))) continue;
            if (preg_match_all('/(?<![\p{L}\d_-])' . preg_quote((string)$form, '/') . '(?![\p{L}\d_-])/u', $text, $mm, PREG_OFFSET_CAPTURE))
                foreach ($mm[0] as [$f, $o]) $add($o, $o + strlen($f), $type, 'model', 2);
        }
        // companies: capitalised words and a legal form ("Acme Industrie SAS"), or "société Acme"
        $all('/(?<![\p{L}\d&])((?:[\p{Lu}\d][\p{L}\d&\'’.-]*)(?:\s(?:(?:de|du|des|et|&|la|le|les)\s)?[\p{Lu}\d][\p{L}\d&\'’.-]*){0,4})\s' . self::LEGAL . '(?![\p{L}\d])/u', function ($m) use ($add) {
            $name = $m[1][0]; $start = $m[1][1];
            while (preg_match('/^(\S+)\s+/u', $name, $lead) && in_array(self::fold(trim($lead[1], '\'’')), self::LEADERS, true)) { $start += strlen($lead[0]); $name = substr($name, strlen($lead[0])); }
            if (mb_strlen($name) < 2 || in_array(self::fold($name), self::LEADERS, true)) return;
            $add($start, $m[0][1] + strlen($m[0][0]), 'ORG', 'rule', 6);
        });
        $all('/(?<![\p{L}])(?i:société|societe|entreprise|cabinet)\s((?:[\p{Lu}][\p{L}\d&\'’.-]*)(?:\s(?:(?:de|du|des|et|&)\s)?[\p{Lu}\d][\p{L}\d&\'’.-]*){0,3})(?![\p{L}\d])/u', function ($m) use ($add) {
            if (in_array(self::fold($m[1][0]), self::LEADERS, true) || !self::namesOk($m[1][0])) return;
            $add($m[1][1], $m[1][1] + strlen($m[1][0]), 'ORG', 'rule', 4);
        });
        // forms already known (all documents), the names in the contacts, and the forms masked by hand in this document
        foreach ($this->formRegexes() as [$re, $map]) {
            if (preg_match_all($re, $text, $mm, PREG_OFFSET_CAPTURE)) foreach ($mm[0] as [$f, $o]) {
                $known = $map[self::fold($f)] ?? null;
                if ($known === null) continue;
                [$type, $entity, $src] = $known;
                $add($o, $o + strlen($f), $type, $src, $src === 'manual' ? 10 : 4, $entity);
            }
        }
        if ($file > 0) {
            foreach ($this->app->store->q('SELECT form, entity FROM pii_doc_forms WHERE file = ?', [$file])->fetchAll() as $d) {
                $type = $this->entities[(int)$d['entity']]['type'] ?? 'OTHER';
                $re = '/(?<![\p{L}\d_-])' . preg_quote((string)$d['form'], '/') . '(?![\p{L}\d_-])/u';
                if (preg_match_all($re, $text, $mm, PREG_OFFSET_CAPTURE)) foreach ($mm[0] as [$f, $o]) $add($o, $o + strlen($f), $type, 'manual', 11, (int)$d['entity']);
            }
        }
        if (!$c) return [];
        // nothing inside a web address (the model must be able to open it), nothing in the "never" list
        $urls = [];
        if (preg_match_all('#\b(?:https?://|www\.)[^\s<>"\')\]]+#u', $text, $mm, PREG_OFFSET_CAPTURE)) foreach ($mm[0] as [$u, $o]) $urls[] = [$o, $o + strlen($u)];
        $never = $this->never();
        $c = array_filter($c, function ($x) use ($urls, $never, $text) {
            foreach ($urls as [$a, $b]) if ($x[0] < $b && $x[1] > $a && $x[2] !== 'EMAIL') return false;
            if ($x[5] >= 10) return true; // masked by hand wins
            $f = self::fold(substr($text, $x[0], $x[1] - $x[0]));
            foreach ($never as $n) if ($f === $n || str_starts_with($f, $n . ' ') || str_ends_with($f, ' ' . $n) || str_contains($f, ' ' . $n . ' ')) return false;
            return true;
        });
        // a known company inside a new, longer company match ending at the same place: the extra words are not its name
        // ("Facturer Acme Industrie SAS" is a verb and Acme Industrie SAS, not a new company)
        $c = array_filter($c, function ($x) use ($c) {
            if ($x[2] !== 'ORG' || $x[4] !== null) return true;
            foreach ($c as $k) if ($k[2] === 'ORG' && $k[4] !== null && $k[1] === $x[1] && $k[0] > $x[0]) return false;
            return true;
        });
        // masked by hand first, then the longest, then the most certain; then a surname found with its first name becomes a form of that person
        usort($c, fn($a, $b) => [$b[5] >= 10, $b[1] - $b[0], $b[5]] <=> [$a[5] >= 10, $a[1] - $a[0], $a[5]]);
        $taken = $urls; $kept = [];
        foreach ($c as $x) {
            foreach ($taken as [$a, $b]) if ($x[0] < $b && $x[1] > $a) continue 2;
            $taken[] = [$x[0], $x[1]]; $kept[] = $x;
        }
        $kept = $this->propagate($text, $kept, $taken, $firstNames);
        usort($kept, fn($a, $b) => $a[0] <=> $b[0]);
        return array_map(fn($x) => [$x[0], $x[1], $x[2], $x[3], $x[4]], $kept);
    }

    /**
     * A value found in full stands for its shorter forms in the same text: "Sophie Martin" → "Martin" and "Sophie"
     * alone; "Acme Industrie SAS" → "Acme Industrie". They become variants of the same value.
     */
    private function propagate(string $text, array $kept, array $taken, array $firstNames = []): array
    {
        $extra = []; // short form => [type, full form, entity|null, source of a new value]
        $firsts = '/^(?:' . self::FIRST . ')(?:-(?:' . self::FIRST . '))?$/u';
        foreach ($kept as $x) {
            $name = substr($text, $x[0], $x[1] - $x[0]);
            $src = in_array($x[3], ['dictionary', 'model'], true) ? $x[3] : 'rule'; // the table says where a value comes from
            if ($x[2] === 'PERSON') {
                if (preg_match('/\s((?:(?:de|du|d\'|van|von|le|la)\s?)?\p{Lu}[\p{L}\'’-]{2,})$/u', $name, $m) && !self::common($m[1])) $extra[$m[1]] ??= ['PERSON', $name, $x[4], $src];
                if (preg_match('/^(\S+)\s\S/u', $name, $m) && (preg_match($firsts, $m[1]) || self::firstName($m[1], $firstNames))) $extra[$m[1]] ??= ['PERSON', $name, $x[4], $src];
            } elseif ($x[2] === 'ORG' && preg_match('/^(.{3,}?)\s' . self::LEGAL . '$/u', $name, $m) && !in_array(self::fold($m[1]), self::LEADERS, true)) {
                $extra[$m[1]] ??= ['ORG', $name, $x[4], $src];
                if (preg_match('/^(\p{Lu}[\p{L}\d&]{2,})\s/u', $m[1], $w) && !self::common($w[1]) && !in_array(self::fold($w[1]), self::GENERIC, true)) $extra[$w[1]] ??= ['ORG', $name, $x[4], $src];
            }
        }
        foreach ($extra as $short => [$type, $full, $entity, $src]) {
            if ($short === $full || (self::oneWord($short) && self::common($short))) continue;
            $v = $entity !== null ? ['entity' => $entity] : $this->formFor($type, $full, $src);
            if (!preg_match_all('/(?<![\p{L}\d_-])' . preg_quote((string)$short, '/') . '(?![\p{L}\d_-])/u', $text, $mm, PREG_OFFSET_CAPTURE)) continue;
            foreach ($mm[0] as [$f, $o]) {
                foreach ($taken as [$a, $b]) if ($o < $b && $o + strlen($f) > $a) continue 2;
                $taken[] = [$o, $o + strlen($f)];
                $kept[] = [$o, $o + strlen($f), $type, 'rule', $v['entity'], 3];
            }
        }
        return $kept;
    }

    /** @return list<array{0:string,1:array<string,array{0:string,1:?int,2:string}>}> regexes of the known forms, by chunks */
    private function formRegexes(): array
    {
        if ($this->formRegexes !== null) return $this->formRegexes;
        $words = []; // fold => [type, entity|null, source]
        foreach ($this->forms as $form => $v) {
            if (!in_array($v['type'], self::BY_FORM, true) || $v['policy'] === 'ignore' || mb_strlen($form) < 3) continue;
            $src = (string)($this->entities[$v['entity']]['source'] ?? 'rule');
            if ($src === 'document') continue; // masked by hand in one document only (pii_doc_forms)
            if ($src !== 'manual' && self::oneWord($form) && self::common($form)) continue; // "avec" found as a "surname" (1.67.2)
            $words[$form] = [$v['type'], $v['entity'], $src];
        }
        try {
            foreach ($this->app->store->q("SELECT name FROM contacts WHERE name != ''")->fetchAll(\PDO::FETCH_COLUMN) as $n) {
                $n = trim((string)$n);
                if (mb_strlen($n) >= 4 && str_contains($n, ' ') && !isset($words[$n])) $words[$n] = ['PERSON', null, 'contacts'];
            }
        } catch (\Throwable $e) { // no contacts table yet is normal; anything else is logged (1.67.4)
            if (!str_contains($e->getMessage(), 'no such table')) Log::warn('pii: contacts not read for masking: ' . $e->getMessage());
        }
        uksort($words, fn($a, $b) => strlen($b) <=> strlen($a));
        // 1.67.2: a found one-word form is matched with its case (and in capitals): "Martin" is not "martin", "Avec" not "avec";
        // several words, or a value masked by hand, whatever the case
        $exact = $any = [];
        foreach ($words as $f => $v) {
            if ($v[2] !== 'manual' && self::oneWord((string)$f)) { $exact[(string)$f] = $v; $exact[mb_strtoupper((string)$f)] ??= $v; }
            else $any[(string)$f] = $v;
        }
        $out = [];
        foreach ([[$any, 'iu'], [$exact, 'u']] as [$set, $flags]) foreach (array_chunk($set, 150, true) as $chunk) {
            $map = [];
            foreach ($chunk as $f => $v) $map[self::fold((string)$f)] ??= $v;
            $alt = implode('|', array_map(fn($f) => preg_quote((string)$f, '/'), array_keys($chunk)));
            $out[] = ['/(?<![\p{L}\d_-])(?:' . $alt . ')(?![\p{L}\d_-])/' . $flags, $map];
        }
        return $this->formRegexes = $out;
    }

    /** Folded words never masked: the defaults, the user's list, and the values marked as not personal. */
    private function never(): array
    {
        if ($this->never !== null) return $this->never;
        $list = array_merge(self::NEVER_DEFAULT, $this->neverList());
        foreach ($this->forms as $f => $v) if ($v['policy'] === 'ignore') $list[] = $f;
        return $this->never = array_values(array_unique(array_filter(array_map([self::class, 'fold'], $list))));
    }

    public function neverList(): array { return array_values(array_filter((array)json_decode($this->app->store->get('pii_never', '[]'), true), 'is_string')); }

    private static function namesOk(string $name): bool
    {
        foreach (preg_split('/[\s\'’-]+/u', $name) as $w) {
            if ($w === '' || mb_strlen($w) === 1 || preg_match('/^\p{Lu}\.$/u', $w)) continue;
            if (self::common($w) && !in_array(self::fold($w), ['de', 'du', 'le', 'la'], true)) return false;
        }
        $last = preg_split('/\s+/u', trim($name));
        return !self::common((string)end($last));
    }

    /** A word that is never a name or a short form on its own (an article, a preposition, a common noun of headings). */
    private static function common(string $w): bool
    {
        static $set = null;
        $set ??= array_flip(array_map([self::class, 'fold'], array_merge(self::NOT_NAMES, self::LEADERS, self::COMMON)));
        return isset($set[self::fold(trim($w, " \t'’.,;:-"))]);
    }

    /** An everyday word (folded or not): never a name on its own (PiiDict leaves them out of the first names). */
    public static function everyday(string $w): bool { return self::common($w); }

    /** A first name of the downloaded dictionary ("Maëlys", "Jean-Baptiste": each part), never an everyday word. */
    private static function firstName(string $w, array $set): bool
    {
        if (!$set || self::common($w)) return false;
        if (isset($set[self::fold($w)])) return true;
        $parts = explode('-', $w);
        if (count($parts) < 2) return false;
        foreach ($parts as $p) if (!isset($set[self::fold($p)])) return false;
        return true;
    }

    /** One word, no space (a short form: matched with its case, and never a common word). */
    private static function oneWord(string $f): bool { return !preg_match('/\s/u', trim($f)); }

    public static function luhn(string $d): bool
    {
        if ($d === '' || !ctype_digit($d)) return false;
        $sum = 0; $alt = false;
        for ($i = strlen($d) - 1; $i >= 0; $i--) {
            $n = (int)$d[$i];
            if ($alt) { $n *= 2; if ($n > 9) $n -= 9; }
            $sum += $n; $alt = !$alt;
        }
        return $sum % 10 === 0;
    }

    public static function ibanOk(string $s): bool
    {
        $s = strtoupper((string)preg_replace('/\s/', '', $s));
        if (strlen($s) < 15 || strlen($s) > 34) return false;
        $r = substr($s, 4) . substr($s, 0, 4);
        $num = '';
        foreach (str_split($r) as $ch) $num .= ctype_alpha($ch) ? (string)(ord($ch) - 55) : $ch;
        $mod = 0;
        foreach (str_split($num, 7) as $part) $mod = (int)(($mod . $part)) % 97;
        return $mod === 1;
    }

    public static function nirOk(string $s): bool
    {
        $s = strtoupper((string)preg_replace('/\s/', '', $s));
        if (strlen($s) !== 15) return false;
        $body = substr($s, 0, 13);
        $body = str_replace(['2A', '2B'], ['19', '18'], $body);
        if (!ctype_digit($body)) return false;
        return 97 - ((int)$body % 97) === (int)substr($s, 13);
    }

    // ---- the reversible pass (worker) ----

    /** Masks (switch on) or restores (switch off) a batch of library files. Returns how many were done. */
    public function tick(int $max = self::PASS): int
    {
        $this->schema();
        $this->cleanCommon();
        $s = $this->app->store;
        $on = $this->enabled();
        $rows = $s->q("SELECT id, text, pii FROM files WHERE pii IN (?, 2) AND status = 'ready' AND text IS NOT NULL AND text != '' ORDER BY id LIMIT $max", [$on ? 0 : 1])->fetchAll();
        if (!$rows) { // then the conversation and the activity log (short rows: more at a time), then the detection model's pass
            $n = $this->tickRows($max * 5);
            return $n > 0 || !$on ? $n : $this->tickDeep();
        }
        $this->reload();
        $files = $this->app->files();
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $text = (string)$r['text'];
            $new = !$on || self::unread($text) ? $this->restore($text) : ((int)$r['pii'] === 2 ? $this->maskStored($text, $id) : $this->mask($text, $id)); // 0: real (a look-alike stays as written), 2: masked, to redo
            $s->q('UPDATE files SET text = ?, pii = ? WHERE id = ?', [$new, $on ? 1 : 0, $id]);
            if ($new !== $text) { try { $files->index($id); } catch (\Throwable $e) { Log::warn("pii: index #$id: {$e->getMessage()}"); } }
        }
        return count($rows);
    }

    /**
     * 1.67.2, once: the everyday words found as a name ("avec" as the surname of "Marie Avec") are not detected any more
     * (formRegexes); the texts that hold their markers are redone, so the pass puts the word back. Each such form is
     * forgotten once no text holds its marker any more, and its value with it when it has no form left.
     * Values masked by hand are kept as they are.
     */
    public function cleanCommon(): array
    {
        $s = $this->app->store;
        $out = ['redone' => 0, 'dropped' => 0];
        $ver = substr(md5(implode(',', self::COMMON)), 0, 8); // 1.67.3: again whenever the list of everyday words changes
        if ($s->get('pii_common', '') !== $ver) {
            $drop = array_values(array_filter((array)json_decode($s->get('pii_drop', '[]'), true), 'is_string')); // still waiting from a previous run
            foreach ($s->q("SELECT f.form, f.entity, f.variant, e.type FROM pii_forms f JOIN pii_entities e ON e.id = f.entity WHERE e.source NOT IN ('manual', 'document')")->fetchAll() as $f)
                if (in_array($f['type'], self::BY_FORM, true) && self::oneWord((string)$f['form']) && self::common((string)$f['form'])) $drop[] = (string)$f['form'];
            $drop = array_values(array_unique($drop));
            $s->set('pii_drop', json_encode($drop, JSON_UNESCAPED_UNICODE));
            $s->set('pii_common', $ver);
            if ($drop && $this->enabled()) {
                $this->reload();
                foreach ($drop as $f) {
                    $ph = '%' . addcslashes((string)$this->placeholderOf($f), '%_\\') . '%';
                    $out['redone'] += $s->q("UPDATE files SET pii = 2 WHERE pii = 1 AND text LIKE ? ESCAPE '\\'", [$ph])->rowCount();
                    foreach (['messages' => "content || ' ' || COALESCE(meta, '')", 'tool_log' => 'result', 'summaries' => 'text'] as $t => $c) $s->q("UPDATE $t SET pii = 2 WHERE pii = 1 AND $c LIKE ? ESCAPE '\\'", [$ph]);
                }
            }
        }
        $drop = array_values(array_filter((array)json_decode($s->get('pii_drop', '[]'), true), 'is_string'));
        if (!$drop) return $out;
        $p = $this->progress();
        if ($p['left'] + $p['rows_left'] > 0) return $out; // the pass is not done: some texts may still hold the markers
        $this->reload();
        $keep = [];
        foreach ($drop as $f) {
            $ph = $this->placeholderOf($f);
            if ($ph !== null) {
                $like = ['%' . addcslashes($ph, '%_\\') . '%'];
                $held = $s->q("SELECT 1 FROM files WHERE text LIKE ? ESCAPE '\\' LIMIT 1", $like)->fetchColumn()
                    || $s->q("SELECT 1 FROM messages WHERE content LIKE ? ESCAPE '\\' OR meta LIKE ? ESCAPE '\\' LIMIT 1", [$like[0], $like[0]])->fetchColumn()
                    || $s->q("SELECT 1 FROM summaries WHERE text LIKE ? ESCAPE '\\' LIMIT 1", $like)->fetchColumn()
                    || $s->q("SELECT 1 FROM tool_log WHERE result LIKE ? ESCAPE '\\' OR args LIKE ? ESCAPE '\\' LIMIT 1", [$like[0], $like[0]])->fetchColumn();
                if ($held) { $keep[] = $f; continue; } // masking is off and the text kept it, or a model wrote it: restorable still
                $entity = $this->forms[$f]['entity'];
                $s->q('DELETE FROM pii_forms WHERE form = ?', [$f]);
                if (!$s->q('SELECT 1 FROM pii_forms WHERE entity = ?', [$entity])->fetchColumn()) {
                    $s->q('DELETE FROM pii_doc_forms WHERE entity = ?', [$entity]);
                    $s->q('DELETE FROM pii_entities WHERE id = ?', [$entity]);
                }
                $out['dropped']++;
            }
        }
        $s->set('pii_drop', json_encode($keep, JSON_UNESCAPED_UNICODE));
        $this->reload();
        return $out;
    }

    /** Where the pass is: files done, files left, and what it does. */
    public function progress(): array
    {
        $this->schema();
        $s = $this->app->store;
        $on = $this->enabled();
        $total = (int)$s->q("SELECT COUNT(*) FROM files WHERE status = 'ready' AND text IS NOT NULL AND text != ''")->fetchColumn();
        $left = (int)$s->q("SELECT COUNT(*) FROM files WHERE pii IN (?, 2) AND status = 'ready' AND text IS NOT NULL AND text != ''", [$on ? 0 : 1])->fetchColumn();
        $rows = (int)$s->q('SELECT (SELECT COUNT(*) FROM messages WHERE pii IN (?, 2)) + (SELECT COUNT(*) FROM tool_log WHERE pii IN (?, 2)) + (SELECT COUNT(*) FROM summaries WHERE pii IN (?, 2))',
            [$on ? 0 : 1, $on ? 0 : 1, $on ? 0 : 1])->fetchColumn();
        return ['on' => $on, 'forced' => $this->forced(), 'total' => $total, 'left' => $left, 'rows_left' => $rows, 'doing' => $left + $rows === 0 ? '' : ($on ? 'masking' : 'restoring')];
    }

    /** A library file read for the model or the worker: masked if the switch is on and the pass hasn't reached it yet. */
    public function storeText(int $file, string $text): array
    {
        $this->schema();
        if (!$this->enabled() || $text === '' || self::unread($text)) return [$text, 0];
        $this->reload(); // values added or changed by another process (the web app while the worker runs)
        return [$this->mask($text, $file), 1]; // just read from the file: real, so a look-alike marker in it stays as written
    }

    /**
     * 1.67.0: a chat message or a tool result as Talixio keeps it: masked when the switch is on. Returns [text, 1 masked | 0 real].
     * From the real text (a tool result can quote the masked library), so masking twice changes nothing.
     */
    public function storeRow(string $text, bool $fresh = true, bool $real = false): array
    {
        $this->schema();
        if (!$this->enabled()) return [$text, 0];
        if (trim($text) === '') return [$text, 1];
        if ($fresh) $this->reload(); // values added or changed by another process (the web app while the worker runs)
        return [$this->mask($real ? $text : $this->restore($text)), 1]; // $real (a chat message, a summary): a look-alike marker in it stays as written
    }

    /** A message's meta as kept (JSON): its strings masked one by one, like tool arguments. */
    public function storeMeta(?array $meta): ?string
    {
        if (!$meta) return null;
        if ($this->enabled()) { $this->schema(); array_walk_recursive($meta, function (&$v) { if (is_string($v) && trim($v) !== '') $v = $this->mask($v); }); }
        return json_encode($meta);
    }

    /** The string values of tool arguments as kept (1.67.0), masked one by one so the JSON stays valid. */
    public function storeArgs(array $args): array
    {
        if (!$this->enabled()) return [$args, 0];
        $this->reload();
        array_walk_recursive($args, function (&$v) { if (is_string($v)) $v = $this->storeRow($v, false)[0]; });
        return [$args, 1];
    }

    /** Tool arguments kept as JSON, with their real values (a value masked by hand can hold a quote: restored after decoding). */
    public function realArgs(string $json): string
    {
        if (!preg_match('/(?:' . self::T . ')_\d/', $json)) return $json;
        $a = json_decode($json, true);
        if (!is_array($a)) return $this->restore($json);
        array_walk_recursive($a, function (&$v) { if (is_string($v)) $v = $this->restore($v); });
        return (string)json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Masks (switch on) or restores (switch off) a batch of chat messages and tool results (1.67.0). */
    private function tickRows(int $max): int
    {
        $s = $this->app->store; $on = $this->enabled(); $want = $on ? 0 : 1; $n = 0;
        $this->reload();
        // pii 0: real (masked as is: a look-alike marker in it stays as written), 1: masked, 2: masked, to redo (a value added)
        $real = fn(array $r, string $t) => $on && (int)$r['pii'] === 0 ? $t : $this->restore($t);
        foreach ($s->q("SELECT id, role, channel, content, meta, ts, space, pii FROM messages WHERE pii IN (?, 2) ORDER BY id LIMIT $max", [$want])->fetchAll() as $m) {
            $text = $real($m, (string)$m['content']);
            $new = $on ? $this->mask($text) : $text;
            $meta = $m['meta'] !== null && $m['meta'] !== '' ? json_decode($on && (int)$m['pii'] === 0 ? (string)$m['meta'] : $this->realArgs((string)$m['meta']), true) : null; // the meta (documents read, labels) too
            if (is_array($meta) && $on) array_walk_recursive($meta, function (&$v) { if (is_string($v) && trim($v) !== '') $v = $this->mask($v); });
            $s->q('UPDATE messages SET content = ?, meta = ?, pii = ? WHERE id = ?', [$new, is_array($meta) ? json_encode($meta) : $m['meta'], $on ? 1 : 0, (int)$m['id']]);
            if ($new !== $m['content']) { $s->deleteDocs(['message'], (int)$m['id']); $s->indexMessage((int)$m['id'], (string)$m['role'], (string)$m['channel'], $new, (int)$m['ts'], (int)$m['space']); }
            $n++;
        }
        if ($n >= $max) return $n;
        foreach ($s->q('SELECT id, text, ts_from, ts_to, level, space, pii FROM summaries WHERE pii IN (?, 2) ORDER BY id LIMIT ' . ($max - $n), [$want])->fetchAll() as $r) { // the conversation's summaries
            $text = $real($r, (string)$r['text']);
            $new = $on ? $this->mask($text) : $text;
            $s->q('UPDATE summaries SET text = ?, pii = ? WHERE id = ?', [$new, $on ? 1 : 0, (int)$r['id']]);
            if ($new !== $r['text']) { $s->deleteDocs(['summary'], (int)$r['id']); $s->indexSummary((int)$r['id'], $new, (int)$r['ts_from'], (int)$r['ts_to'], (int)$r['level'], (int)$r['space']); }
            $n++;
        }
        if ($n >= $max) return $n;
        foreach ($s->q('SELECT id, args, result FROM tool_log WHERE pii IN (?, 2) ORDER BY id LIMIT ' . ($max - $n), [$want])->fetchAll() as $t) { // always from the restored text: a result can quote the masked library
            $args = json_decode($this->realArgs((string)$t['args']), true);
            $result = $this->restore((string)$t['result']);
            if ($on) { $result = $this->mask($result); if (is_array($args)) array_walk_recursive($args, function (&$v) { if (is_string($v)) $v = $this->mask($v); }); }
            $s->q('UPDATE tool_log SET args = ?, result = ?, pii = ? WHERE id = ?',
                [is_array($args) ? json_encode($args, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $t['args'], $result, $on ? 1 : 0, (int)$t['id']]);
            $n++;
        }
        return $n;
    }

    /**
     * Phase 4: once every text is masked, the local detection model (PiiModel, when the owner named one) reads the
     * library's documents one by one, at storage time only; what it finds is masked, then matched everywhere by its forms.
     * Another model named in Settings reads them all again. A failure (Ollama down) waits 30 minutes.
     */
    private function tickDeep(int $max = 2): int
    {
        $model = $this->app->piiModel();
        if (!$model->enabled()) return 0;
        $s = $this->app->store;
        if ($s->get('pii_deep_model', '') !== $model->model()) { $s->q('UPDATE files SET pii_deep = 0'); $s->set('pii_deep_model', $model->model()); }
        if ((int)$s->get('pii_deep_wait', '0') > time()) return 0;
        $n = 0;
        foreach ($s->q("SELECT id, text FROM files WHERE pii = 1 AND pii_deep = 0 AND status = 'ready' AND text IS NOT NULL AND text != '' ORDER BY id LIMIT $max")->fetchAll() as $r) {
            $id = (int)$r['id']; $text = (string)$r['text'];
            $new = self::unread($text) ? $text : $this->maskStored($text, $id, true);
            if ($model->why !== '') { $s->set('pii_deep_wait', (string)(time() + 1800)); break; } // not read: tried again later
            $s->q('UPDATE files SET text = ?, pii_deep = 1 WHERE id = ? AND pii = 1', [$new, $id]);
            if ($new !== $text) { try { $this->app->files()->index($id); } catch (\Throwable $e) { Log::warn("pii: index #$id: {$e->getMessage()}"); } }
            $n++;
        }
        return $n;
    }

    private static function unread(string $t): bool { return str_starts_with($t, '(could not read') || str_starts_with($t, '(No text found'); }

    /** Files containing this form, to be masked again (a value added, a value marked not personal). */
    private function redo(array $forms): int
    {
        $this->schema();
        if (!$this->enabled()) return 0; // switched off, the pass restores everything: a row marked to redo would be skipped and stay masked
        $n = 0;
        foreach ($forms as $f) {
            if ($f === '') continue;
            $n += $this->app->store->q("UPDATE files SET pii = 2 WHERE pii = 1 AND (text LIKE ? ESCAPE '\\' OR text LIKE ? ESCAPE '\\')",
                ['%' . addcslashes($f, '%_\\') . '%', '%' . addcslashes($this->placeholderOf($f) ?? "\0", '%_\\') . '%'])->rowCount();
            foreach (['messages' => "content || ' ' || COALESCE(meta, '')", 'tool_log' => 'result', 'summaries' => 'text'] as $t => $c) // 1.67.0: the conversation and the activity log too (not counted: the count is of documents); then the meta and the summaries
                $this->app->store->q("UPDATE $t SET pii = 2 WHERE pii = 1 AND ($c LIKE ? ESCAPE '\\' OR $c LIKE ? ESCAPE '\\')",
                    ['%' . addcslashes($f, '%_\\') . '%', '%' . addcslashes($this->placeholderOf($f) ?? "\0", '%_\\') . '%']);
        }
        return $n;
    }

    private function placeholderOf(string $form): ?string { $this->load(); return isset($this->forms[$form]) ? self::placeholder($this->forms[$form]) : null; }

    // ---- what the user changes ----

    /** Masks a value by hand: everywhere (a known form) or only in one file. Returns the value. */
    public function add(string $form, string $type, int $file = 0): array
    {
        $form = trim($form);
        if (mb_strlen($form) < 2 || mb_strlen($form) > 200) throw new \InvalidArgumentException('Select between 2 and 200 characters.');
        if (preg_match('/[\r\n]/', $form)) throw new \InvalidArgumentException('Select text on one line.');
        if (!in_array($type, self::TYPES, true)) throw new \InvalidArgumentException('unknown type');
        $this->schema();
        $this->load();
        if (isset($this->forms[$form])) {
            $v = $this->forms[$form];
            if ($v['policy'] === 'ignore') $this->setPolicy($v['entity'], 'mask');
        } else {
            $v = $this->formFor($type, $form, 'manual');
        }
        $this->app->store->q("UPDATE pii_entities SET source = 'manual' WHERE id = ? AND source = 'rule'", [$v['entity']]);
        if ($file > 0) {
            $this->app->store->q('INSERT OR REPLACE INTO pii_doc_forms(file, form, entity) VALUES(?,?,?)', [$file, $form, $v['entity']]);
            $this->app->store->q('UPDATE files SET pii = 2 WHERE id = ? AND pii = 1', [$file]); // masked, to redo (0: real, masked as is by the pass)
            // only this document: the form must not be matched everywhere
            if (!$this->app->store->q('SELECT 1 FROM pii_doc_forms WHERE form = ? AND file != ?', [$form, $file])->fetchColumn()
                && (string)$this->entities[$v['entity']]['source'] === 'manual' && $this->onlyHere($v['entity'])) {
                $this->app->store->q("UPDATE pii_entities SET source = 'document' WHERE id = ?", [$v['entity']]);
            }
        } else {
            $this->redo([$form]);
        }
        $this->reload();
        $this->tickFile($file);
        return $this->entity($v['entity']);
    }

    private function onlyHere(int $entity): bool { return (int)$this->app->store->q('SELECT COUNT(*) FROM pii_forms WHERE entity = ?', [$entity])->fetchColumn() <= 1; }

    /** Masks one file now (the viewer shows the result at once). */
    private function tickFile(int $file): void
    {
        if ($file <= 0 || !$this->enabled()) return;
        $r = $this->app->store->q("SELECT text, pii FROM files WHERE id = ? AND status = 'ready'", [$file])->fetch();
        if (!$r || $r['text'] === null) return;
        $new = (int)$r['pii'] === 0 ? $this->mask((string)$r['text'], $file) : $this->maskStored((string)$r['text'], $file); // 0: real
        $this->app->store->q('UPDATE files SET text = ?, pii = 1 WHERE id = ?', [$new, $file]);
        if ($new !== $r['text']) $this->app->files()->index($file);
    }

    public function setPolicy(int $entity, string $policy): array
    {
        if (!in_array($policy, self::POLICIES, true)) throw new \InvalidArgumentException('unknown policy');
        $this->schema();
        $before = $this->app->store->q('SELECT policy FROM pii_entities WHERE id = ?', [$entity])->fetchColumn();
        if ($before === false) throw new \InvalidArgumentException('no such value');
        $this->app->store->q('UPDATE pii_entities SET policy = ? WHERE id = ?', [$policy, $entity]);
        if (($before === 'ignore') !== ($policy === 'ignore')) { // detected again or not any more: the files that hold it are redone
            $forms = $this->app->store->q('SELECT form FROM pii_forms WHERE entity = ?', [$entity])->fetchAll(\PDO::FETCH_COLUMN);
            $this->reload();
            $this->redo(array_map('strval', $forms));
        }
        $this->reload();
        return $this->entity($entity);
    }

    /** Where Talixio keeps masked text (table => columns): a merge rewrites the markers there. */
    public const MASKED_COLUMNS = ['files' => ['text'], 'messages' => ['content', 'meta'], 'tool_log' => ['args', 'result'], 'summaries' => ['text']];

    /**
     * Phase 2: two values that are one (two markers for the same person) become one. The forms of $from become variants
     * of $into, with its type and its choice for the models; every stored text that holds a marker of $from gets the new
     * marker in the same transaction (so it is restored as before), then its search entries are rebuilt. Returns $into.
     */
    public function merge(int $from, int $into): array
    {
        if ($from === $into) throw new \InvalidArgumentException('Choose another value to merge with.');
        $this->schema();
        $s = $this->app->store;
        $a = $s->q('SELECT * FROM pii_entities WHERE id = ?', [$from])->fetch();
        $b = $s->q('SELECT * FROM pii_entities WHERE id = ?', [$into])->fetch();
        if (!$a || !$b) throw new \InvalidArgumentException('no such value');
        $taken = array_flip(array_map('strval', $s->q('SELECT variant FROM pii_forms WHERE entity = ?', [$into])->fetchAll(\PDO::FETCH_COLUMN)));
        $map = []; $moves = []; $n = 0;
        foreach ($s->q('SELECT form, variant FROM pii_forms WHERE entity = ? ORDER BY id', [$from])->fetchAll() as $f) {
            do { $v = self::variantName($n++); } while (isset($taken[$v]));
            $taken[$v] = true;
            $map[(string)$f['variant']] = '<' . $b['type'] . '_' . $into . $v . '>';
            $moves[] = [(string)$f['form'], $v];
        }
        $re = '/<' . preg_quote((string)$a['type'], '/') . '_' . $from . '([a-z]{0,3})>/u';
        $like = '%<' . addcslashes($a['type'] . '_' . $from, '%_\\') . '%';
        $changed = [];
        $s->db->beginTransaction();
        try {
            foreach (self::MASKED_COLUMNS as $t => $cols) {
                $where = implode(' OR ', array_map(fn($c) => "$c LIKE ? ESCAPE '\\'", $cols));
                foreach ($s->q("SELECT id, " . implode(', ', $cols) . " FROM $t WHERE $where", array_fill(0, count($cols), $like))->fetchAll() as $r) {
                    $set = [];
                    foreach ($cols as $c) {
                        $new = preg_replace_callback($re, fn($m) => $map[$m[1]] ?? $m[0], (string)$r[$c]);
                        if ($new !== (string)$r[$c]) $set[$c] = $new;
                    }
                    if (!$set) continue;
                    $s->q("UPDATE $t SET " . implode(', ', array_map(fn($c) => "$c = ?", array_keys($set))) . ' WHERE id = ?', [...array_values($set), (int)$r['id']]);
                    $changed[$t][] = (int)$r['id'];
                }
            }
            foreach ($moves as [$form, $v]) $s->q('UPDATE pii_forms SET entity = ?, variant = ? WHERE form = ?', [$into, $v, $form]);
            $s->q('UPDATE OR REPLACE pii_doc_forms SET entity = ? WHERE entity = ?', [$into, $from]);
            // masked by hand wins (matched whatever the case); "this document only" stays only if both were
            $src = in_array('manual', [$a['source'], $b['source']], true) ? 'manual' : ($b['source'] === 'document' && $a['source'] !== 'document' ? (string)$a['source'] : (string)$b['source']);
            $s->q('UPDATE pii_entities SET source = ? WHERE id = ?', [$src, $into]);
            $s->q('DELETE FROM pii_entities WHERE id = ?', [$from]);
            $s->db->commit();
        } catch (\Throwable $e) { $s->db->rollBack(); throw $e; }
        $this->reload();
        foreach ($changed['files'] ?? [] as $id) { try { $this->app->files()->index($id); } catch (\Throwable $e) { Log::warn("pii: index #$id: {$e->getMessage()}"); } }
        foreach ($changed['summaries'] ?? [] as $id) {
            $r = $s->q('SELECT * FROM summaries WHERE id = ?', [$id])->fetch();
            if ($r) { $s->deleteDocs(['summary'], $id); $s->indexSummary($id, (string)$r['text'], (int)$r['ts_from'], (int)$r['ts_to'], (int)($r['level'] ?? 1), (int)($r['space'] ?? 0)); }
        }
        foreach ($changed['messages'] ?? [] as $id) {
            $m = $s->q('SELECT id, role, channel, content, ts, space FROM messages WHERE id = ?', [$id])->fetch();
            if ($m) { $s->deleteDocs(['message'], $id); $s->indexMessage($id, (string)$m['role'], (string)$m['channel'], (string)$m['content'], (int)$m['ts'], (int)$m['space']); }
        }
        return $this->entity($into);
    }

    public function setNever(array $words): array
    {
        $words = array_values(array_unique(array_filter(array_map(fn($w) => trim(mb_substr((string)$w, 0, 100)), $words), fn($w) => mb_strlen($w) >= 2)));
        $words = array_slice($words, 0, 500);
        $before = $this->neverList();
        $this->app->store->set('pii_never', json_encode($words, JSON_UNESCAPED_UNICODE));
        $this->reload();
        $this->redo(array_merge(array_diff($words, $before), array_diff($before, $words)));
        return $words;
    }

    public function entity(int $id): array
    {
        $this->schema();
        $e = $this->app->store->q('SELECT * FROM pii_entities WHERE id = ?', [$id])->fetch();
        if (!$e) throw new \InvalidArgumentException('no such value');
        return $this->row($e);
    }

    private function row(array $e): array
    {
        $forms = $this->app->store->q('SELECT form, variant FROM pii_forms WHERE entity = ? ORDER BY id', [$e['id']])->fetchAll();
        $first = $forms[0]['form'] ?? $e['label'];
        $docs = 0;
        $ph = '<' . $e['type'] . '_' . $e['id'];
        $docs = (int)$this->app->store->q("SELECT COUNT(*) FROM files WHERE deleted_at IS NULL AND (text LIKE ? ESCAPE '\\')", ['%' . addcslashes($ph, '%_\\') . '%'])->fetchColumn();
        return ['id' => (int)$e['id'], 'type' => $e['type'], 'label' => $first, 'placeholder' => substr($ph, 1), 'forms' => array_values(array_slice(array_column($forms, 'form'), 1)),
            'policy' => $e['policy'], 'source' => $e['source'], 'created' => (int)$e['created'], 'docs' => $docs];
    }

    /**
     * The table of the Privacy page, a page at a time (1.67.3): $letter keeps the values whose text starts with it
     * (A-Z, '#' for the rest), $sort is 'recent' or 'alpha'. 'letters' counts the values per letter for the search and type.
     */
    public function list(string $q = '', string $type = '', int $limit = 50, int $offset = 0, string $letter = '', string $sort = 'recent'): array
    {
        $this->schema();
        $where = []; $args = [];
        if ($type !== '' && in_array($type, self::TYPES, true)) { $where[] = 'e.type = ?'; $args[] = $type; }
        if (trim($q) !== '') { $where[] = 'EXISTS (SELECT 1 FROM pii_forms f WHERE f.entity = e.id AND f.form LIKE ? ESCAPE \'\\\')'; $args[] = '%' . addcslashes(trim($q), '%_\\') . '%'; }
        $all = $this->app->store->q('SELECT e.*, (SELECT form FROM pii_forms f WHERE f.entity = e.id ORDER BY f.id LIMIT 1) AS first FROM pii_entities e'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY e.id DESC', $args)->fetchAll();
        $letters = [];
        foreach ($all as &$e) {
            $e['fold'] = self::fold((string)($e['first'] ?? $e['label']));
            $c = substr($e['fold'], 0, 1);
            $e['letter'] = $c !== '' && ctype_alpha($c) ? strtoupper($c) : '#';
            $letters[$e['letter']] = ($letters[$e['letter']] ?? 0) + 1;
        }
        unset($e);
        ksort($letters);
        $letter = strtoupper(trim($letter));
        if ($letter !== '') $all = array_values(array_filter($all, fn($e) => $e['letter'] === $letter));
        if ($sort === 'alpha') usort($all, fn($a, $b) => [$a['fold'], (int)$a['id']] <=> [$b['fold'], (int)$b['id']]);
        $limit = max(1, min(5000, $limit)); $offset = max(0, $offset);
        $rows = array_map(function ($e) { unset($e['first'], $e['fold'], $e['letter']); return $this->row($e); }, array_slice($all, $offset, $limit));
        $counts = [];
        foreach ($this->app->store->q('SELECT type, COUNT(*) n FROM pii_entities GROUP BY type')->fetchAll() as $c) $counts[$c['type']] = (int)$c['n'];
        $sent = (int)$this->app->store->q("SELECT COUNT(*) FROM pii_entities WHERE policy IN ('send', 'ignore')")->fetchColumn();
        return ['items' => $rows, 'matched' => count($all), 'offset' => $offset, 'limit' => $limit, 'letters' => $letters, 'counts' => $counts, 'total' => array_sum($counts),
            'sent' => $sent, 'never' => $this->neverList(), 'progress' => $this->progress()];
    }

    /** Empties the tables: only once every file holds its real text again (the switch is off and the pass is done). */
    public function forget(): int
    {
        if ($this->enabled() || ($p = $this->progress())['left'] + $p['rows_left'] > 0) throw new \InvalidArgumentException('Turn masking off and wait until every document and message is restored.');
        $n = (int)$this->app->store->q('SELECT COUNT(*) FROM pii_entities')->fetchColumn();
        $this->app->store->db->exec('DELETE FROM pii_forms; DELETE FROM pii_entities; DELETE FROM pii_doc_forms;');
        $this->reload();
        return $n;
    }

    /**
     * A search in the masked library: the known values of the query as FTS phrases of their placeholders
     * ("person 12", "person 12a": the tokenizer splits at "_"), and the query with them masked (for embeddings).
     * Only values already known: a search creates none.
     * @return array{0:list<string>,1:string}
     */
    public function searchTerms(string $query): array
    {
        if (!$this->hasAny()) return [[], $query];
        $phrases = []; $masked = $query;
        foreach ($this->formRegexes() as [$re, $map]) {
            if (!preg_match_all($re, $query, $mm)) continue;
            foreach (array_unique($mm[0]) as $f) {
                $known = $map[self::fold($f)] ?? null;
                if ($known === null || $known[1] === null) continue;
                $e = $known[1];
                foreach ($this->byPlaceholder as $ph => $form) if (($this->forms[$form]['entity'] ?? 0) === $e)
                    $phrases[] = strtolower($this->forms[$form]['type']) . ' ' . $ph;
                $masked = str_replace($f, '<' . $known[0] . '_' . $e . '>', $masked);
            }
        }
        foreach ($this->forms as $form => $v) { // structured values written exactly (an email, a phone)
            if (in_array($v['type'], self::BY_FORM, true) || !str_contains($query, $form)) continue;
            $phrases[] = strtolower($v['type']) . ' ' . $v['entity'] . $v['variant'];
            $masked = str_replace($form, self::placeholder($v), $masked);
        }
        return [array_values(array_unique(array_slice($phrases, 0, 40))), $masked];
    }

    // ---- the library viewer ----

    /** The level a file is read at: its folder's, or the current space's if stricter. */
    private function levelOf(array $f): string
    {
        $pv = $this->app->privacy();
        return Privacy::LEVELS[max(Privacy::rank($pv->folderLevel((string)$f['folder'])), Privacy::rank($pv->effective()))];
    }

    /** 1.67.0: the values masked in a stored chat message, for its highlights (placeholders without < >: the web answer would restore them). */
    public function rowMarks(string $masked, int $space): array
    {
        if (!$this->hasAny()) return [];
        return array_map(fn($m) => ['form' => $m['form'], 'type' => $m['type'], 'placeholder' => trim($m['placeholder'], '<>'), 'sent' => $m['sent']],
            $this->marks($masked, $this->app->privacy()->spaceLevel($space)));
    }

    /** The values masked in a file, for the highlights and the "Masked data" panel of the viewer. */
    public function fileMarks(array $f): array
    {
        $on = $this->enabled();
        $text = (string)($f['text'] ?? '');
        if (!$this->hasAny() || $text === '') return ['on' => $on, 'marks' => []];
        $marks = array_map(fn($m) => ['placeholder' => trim($m['placeholder'], '<>')] + $m, $this->marks($text, $this->levelOf($f)));
        return ['on' => $on, 'level' => $this->levelOf($f), 'marks' => $marks];
    }

    /** The text of a file as the model reads it. Placeholders in ‹ › (the web answer restores those in < >). */
    public function modelView(array $f): string
    {
        $text = mb_substr($this->restore((string)($f['text'] ?? '')), 0, 200000);
        $out = $this->forModel($text, $this->levelOf($f), false);
        return (string)preg_replace('/<((?:' . self::T . ')_\d+[a-z]{0,3})>/u', '‹$1›', $out);
    }

    /** The values masked in a rendered page, marked: yellow masked for the model, blue sent as is (app.css, page CSS here). */
    public function highlight(string $html, array $f): string
    {
        $marks = $this->fileMarks($f)['marks'] ?? [];
        if (!$marks || !($body = stripos($html, '<body'))) return $html;
        usort($marks, fn($a, $b) => strlen($b['form']) <=> strlen($a['form']));
        $by = [];
        foreach ($marks as $m) { $by[htmlspecialchars($m['form'], ENT_QUOTES | ENT_HTML5)] ??= $m; $by[htmlspecialchars($m['form'], ENT_NOQUOTES)] ??= $m; $by[$m['form']] ??= $m; }
        uksort($by, fn($a, $b) => strlen((string)$b) <=> strlen((string)$a));
        $re = '/(?<![\p{L}\d_-])(?:' . implode('|', array_map(fn($k) => preg_quote((string)$k, '/'), array_keys($by))) . ')(?![\p{L}\d_-])/u';
        $types = ['PERSON' => 'Person', 'ORG' => 'Company', 'EMAIL' => 'Email', 'PHONE' => 'Phone', 'IBAN' => 'IBAN', 'CARD' => 'Card number', 'NIR' => 'Social security number',
            'SIRET' => 'SIREN / SIRET', 'ADDRESS' => 'Address', 'PROJECT' => 'Project', 'OTHER' => 'Other value'];
        $head = substr($html, 0, $body); $rest = substr($html, $body);
        $parts = preg_split('/(<[^>]*>)/', $rest, -1, PREG_SPLIT_DELIM_CAPTURE);
        $skip = 0;
        foreach ($parts as $i => &$p) {
            if ($i % 2 === 1) { if (preg_match('#^<(script|style|textarea|title)\b#i', $p)) $skip++; elseif (preg_match('#^</(script|style|textarea|title)>#i', $p)) $skip = max(0, $skip - 1); continue; }
            if ($skip || trim($p) === '') continue;
            $p = (string)preg_replace_callback($re, function ($x) use ($by, $types) {
                $m = $by[$x[0]] ?? null;
                if (!$m) return $x[0];
                $title = I18n::t($this->app, $types[$m['type']] ?? 'Other value') . ' · ' . $m['placeholder'] . ' · '
                    . I18n::t($this->app, $m['sent'] ? 'sent to the model as is' : 'masked for the model');
                return '<mark class="pii' . ($m['sent'] ? ' sent' : '') . '" title="' . htmlspecialchars($title, ENT_QUOTES) . '">' . $x[0] . '</mark>';
            }, $p);
        }
        unset($p);
        $css = '<style>mark.pii{background:#f6e7b4;border-bottom:2px solid #c99a1e;border-radius:3px;padding:0 1px;color:inherit}'
            . 'mark.pii.sent{background:#e3eefb;border-bottom:2px dotted #5b8fd1}'
            . '@media (prefers-color-scheme:dark){mark.pii{background:#5a4a14;border-color:#d9b04a}mark.pii.sent{background:#1f3550;border-color:#7aa7e0}}</style>';
        $head = stripos($head, '</head>') !== false ? substr_replace($head, $css . '</head>', (int)stripos($head, '</head>'), 7) : $head . $css;
        return $head . implode('', $parts);
    }

    // ---- tools ----

    /**
     * A tool's arguments, restored before it runs. A tool that hands them to a web site or a search engine gets the
     * values the model may see, and a masked value makes it refuse (a page could ask the model to send one out).
     * @return array|string the arguments, or the refusal to give the model
     */
    public function toolArgs(string $tool, array $args, string $level, bool $local): array|string
    {
        if (!$this->enabled() || $local) return $this->restoreArgs($args, null);
        $web = in_array($tool, self::WEB_TOOLS, true);
        $blocked = [];
        $keep = $web ? function ($v) use ($level, &$blocked) { if ($this->sends($v, $level)) return false; $blocked[] = self::placeholder($v); return true; } : null;
        $out = $this->restoreArgs($args, $keep);
        if ($blocked) return 'error: ' . implode(', ', array_unique($blocked)) . ' ' . (count(array_unique($blocked)) > 1 ? 'are' : 'is')
            . ' personal data masked for you: it is not sent to a web site or a search engine. Search without it, or ask the user.';
        return $out;
    }

    private function restoreArgs(array $args, ?callable $keep): array
    {
        array_walk_recursive($args, function (&$v) use ($keep) { if (is_string($v)) $v = $this->restore($v, $keep, true); });
        return $args;
    }

    /** Every string of a web answer, restored (no screen shows a placeholder). */
    public function restoreDeep(array $data): array
    {
        $any = $this->hasAny();
        $asIs = $this->asWritten; // look-alikes of real texts restored for this answer (a message, a document): shown as written, not restored again
        array_walk_recursive($data, function (&$v) use ($any, $asIs) {
            if (!is_string($v)) return;
            if ($any && str_contains($v, '_')) $v = $this->restore($v, null, false, true, $asIs);
            elseif (str_contains($v, '<' . self::J)) $v = self::unescape($v); // asWritten()
        });
        return $data;
    }

    private function hasAny(): bool
    {
        try { $this->schema(); $this->load(); } catch (\Throwable) { return false; }
        return $this->forms !== [];
    }
}
