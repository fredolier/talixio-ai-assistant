<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.257.0 (docs/design/house-rules.md): what an organisation decides for the assistants of its people. One catalogue, read by the
 * server's admin page, by a client's file and by the manager's page; one place where each rule means something, here.
 *
 * - A rule that is not set leaves the choice to the person: without any, the assistant is as it always was.
 * - The rules come from the server's environment only (TALIXIO_RULES), never from what is saved in the app: the person cannot
 *   lift one. They are read again at each use, so a link or a connector made before a rule stops working with it, and works again
 *   the day the rule is lifted: nothing is deleted.
 * - Several voices (the server, the contract, the firm) add up: merged() only ever makes a rule stricter.
 */
final class HouseRules
{
    /** id => [name, what it changes, kind]: switch (on or not), names (of connectors) or sites (host names) */
    public const RULES = [
        'settings' => ['Settings kept by the organisation', 'Each person keeps their own settings: language, mailbox, notifications. The others are out of their sight and cannot be changed.', 'switch'],
        'ai' => ['AI chosen by the organisation', 'The models, the transcription and their keys are the organisation\'s: nobody can use another AI.', 'switch'],
        'connectors' => ['Only these connectors', 'The other connectors (MCP servers, learned sites) stop working, and none can be added or changed. With its site (crm@mcp.example.com), each person can add that one. Empty: none at all.', 'names'],
        'sharing' => ['No link to people outside', 'Nobody can share a file or a folder by a public link; the links already sent stop opening.', 'switch'],
        'guests' => ['No invited people', 'No account for people from outside, on any folder.', 'switch'],
        'approvals' => ['Always ask before acting', 'No action, site or web search can be allowed in advance: the assistant asks each time.', 'switch'],
        'neutral' => ['Notifications without content', 'A notification only says that there is something to read.', 'switch'],
        'masking' => ['Names masked before the AI', 'Names and personal data are always masked before a text reaches the AI. Each person can still say that a word is not one of them.', 'switch'],
        'sites' => ['Sites never opened', 'The assistant never opens these sites, whatever each person allows.', 'sites'],
        'simple' => ['Simple display', 'The technical details are out of sight for everyone.', 'switch'],
    ];

    /** The settings a rule gives a value to, which the person then cannot change. '' = the usual value. */
    private const VALUES = [
        'guests' => ['TALIXIO_GUESTS' => '0'],
        'approvals' => ['TALIXIO_AUTO_APPROVE' => '', 'TALIXIO_WEB_TRUSTED' => '', 'TALIXIO_WEB_SEARCH_TRUSTED' => '0'],
        'neutral' => ['TALIXIO_NOTIFY_NEUTRAL' => '1'],
    ];

    private const LIST_MAX = 100;

    // ---- the rules in force ----

    /** @return array<string,true|list<string>> the rules of this assistant */
    public static function active(): array { return self::parse((string)getenv('TALIXIO_RULES')); }

    public static function on(string $rule): bool { return isset(self::active()[$rule]); }

    /** @throws HouseRefused when this rule is set */
    public static function refuse(string $rule): void
    {
        if (self::on($rule)) throw new HouseRefused('Your organisation has decided this for everyone: ' . self::RULES[$rule][0] . '.');
    }

    /** Whether a connector may be used: any, unless the organisation gave a list. Named with its site there, it is that site's only. */
    public static function connector(string $name, string $url = ''): bool { return self::listed($name, $url, false); }

    /**
     * Before a connector is added, or what it reaches changed. A name says nothing of what answers behind it: with the rule, only
     * one the organisation named with its site passes, and at that site.
     * @throws HouseRefused
     */
    public static function checkConnector(string $name, string $url = ''): void { if (!self::listed($name, $url, true)) self::refuse('connectors'); }

    private static function listed(string $name, string $url, bool $withSite): bool
    {
        $allowed = self::active()['connectors'] ?? null;
        if ($allowed === null) return true;
        foreach ($allowed as $x) {
            [$n, $site] = array_pad(explode('@', $x, 2), 2, '');
            if ($n === self::name($name) && ($site === '' ? !$withSite : (bool)preg_match('#^https://(www\.)?' . preg_quote($site, '#') . '(:\d+)?([/?]|$)#iD', $url))) return true;
        }
        return false;
    }

    /** @return array<string,string> settings with the value the rules give them (Settings::apply) */
    public static function values(): array { return array_merge([], ...array_values(array_intersect_key(self::VALUES, self::active()))); }

    /** The settings the person cannot change because of the rules (Settings::locked). @return string[] */
    public static function locked(): array
    {
        $r = self::active();
        if (!$r) return [];
        return array_merge(array_keys(self::values()), isset($r['ai']) ? SettingsScope::of(SettingsScope::AI) : [],
            isset($r['settings']) ? SettingsScope::of(SettingsScope::HOUSE, SettingsScope::SERVER) : []);
    }

    /** What the page needs at its start: the rules set, and whose AI it is when the organisation chose it. */
    public static function status(Config $c): array
    {
        $r = self::active();
        return ['rules' => array_keys($r), 'ai' => isset($r['ai']) ? self::aiName($c) : ''];
    }

    /** The rules in force with their words, for the person who asks what was decided for them. */
    public static function page(): array
    {
        $out = [];
        foreach (self::active() as $id => $v) $out[] = ['id' => $id, 'name' => self::RULES[$id][0], 'about' => self::RULES[$id][1], 'list' => is_array($v) ? $v : null];
        return ['rules' => $out];
    }

    private static function aiName(Config $c): string
    {
        return match ($c->provider) {
            'sovereign' => Sovereign::info($c->sovereign)['name'], 'anthropic', 'claude-code' => 'Claude', 'gemini' => 'Gemini',
            'openai' => $c->openaiBaseUrl === Config::OPENAI_API ? 'OpenAI' : (string)parse_url($c->openaiBaseUrl, PHP_URL_HOST), default => $c->provider,
        };
    }

    // ---- written, read, added up ----

    /** Rules as the admin page, a client's file or a manager gives them, checked. A switch that is off is a rule not set. */
    public static function check(array $r, string $at = 'rules'): array
    {
        $out = [];
        foreach ($r as $id => $v) {
            $kind = self::RULES[$id][2] ?? throw new \InvalidArgumentException("$at: unknown rule \"" . mb_substr((string)$id, 0, 60) . '" (' . implode(', ', array_keys(self::RULES)) . ')');
            if ($v === false || $v === null) continue;
            if ($kind === 'switch') { if ($v !== true) throw new \InvalidArgumentException("$at.$id: true or false"); $out[$id] = true; continue; }
            if (!is_array($v) || !array_is_list($v) || count($v) > self::LIST_MAX) throw new \InvalidArgumentException("$at.$id: a list, " . self::LIST_MAX . ' at most');
            $list = [];
            foreach ($v as $x) $list[] = $kind === 'names' ? self::connectorName($x, "$at.$id") : self::site($x, "$at.$id");
            if ($kind === 'sites' && !$list) continue; // no site: no rule. No connector is one: none at all
            $out[$id] = array_values(array_unique($list));
        }
        return self::ordered($out);
    }

    /** Several sets of rules as one, never looser than any of them. */
    public static function merged(array ...$sets): array
    {
        $out = [];
        foreach ($sets as $set) foreach ($set as $id => $v) $out[$id] = match (true) {
            !isset($out[$id]) || !is_array($v) => $v,
            $id === 'connectors' => self::both($out[$id], $v),
            default => array_values(array_unique([...$out[$id], ...$v])),
        };
        return self::ordered($out);
    }

    /** The connectors two lists allow: the same name, at the site one of them gives. */
    private static function both(array $a, array $b): array
    {
        $out = [];
        foreach ($a as $x) foreach ($b as $y) {
            if ($x === $y || str_starts_with($x, "$y@")) $out[] = $x;
            elseif (str_starts_with($y, "$x@")) $out[] = $y;
        }
        return array_values(array_unique($out));
    }

    /** As TALIXIO_RULES carries them: « settings;connectors=agenda,crm;sites=example.com ». */
    public static function written(array $rules): string
    {
        return implode(';', array_map(fn($id, $v) => is_array($v) ? "$id=" . implode(',', $v) : $id, array_keys($rules), $rules));
    }

    /** What written() wrote. A rule this version does not know is left out. */
    private static function parse(string $s): array
    {
        $out = [];
        foreach (array_filter(array_map('trim', explode(';', $s)), 'strlen') as $part) {
            [$id, $list] = array_pad(explode('=', $part, 2), 2, '');
            $kind = self::RULES[$id = trim($id)][2] ?? null;
            if ($kind === null) continue;
            $out[$id] = $kind === 'switch' ? true : array_values(array_filter(array_map($kind === 'names' ? self::entry(...) : Config::siteOf(...), explode(',', $list)), 'strlen'));
        }
        return self::ordered($out);
    }

    private static function ordered(array $r): array { return array_replace(array_intersect_key(self::RULES, $r), $r); }

    /** A connector's name as Mcp reads it: « My CRM » and « my_crm » are the same. */
    private static function name(string $n): string { return trim((string)preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($n))), '_'); }

    /** A connector of the list: its name, or its name and its site (« crm@mcp.example.com »). '' when it is neither. */
    private static function entry(string $x): string
    {
        [$n, $site] = array_pad(explode('@', $x, 2), 2, null);
        if (($n = self::name($n)) === '' || strlen($n) > 60) return '';
        if ($site === null) return $n;
        $h = Config::siteOf(trim($site));
        return Fleet::validHost($h) ? "$n@$h" : '';
    }

    private static function connectorName(mixed $x, string $at): string
    {
        $n = is_string($x) ? self::entry($x) : '';
        return $n !== '' ? $n : throw new \InvalidArgumentException("$at: the names of connectors, in letters and digits, each with its site if you want (crm@mcp.example.com)");
    }

    private static function site(mixed $x, string $at): string
    {
        $h = is_string($x) ? Config::siteOf($x) : '';
        return Fleet::validHost($h) ? $h : throw new \InvalidArgumentException("$at: not a web site address: " . (is_string($x) ? mb_substr($x, 0, 60) : ''));
    }
}
