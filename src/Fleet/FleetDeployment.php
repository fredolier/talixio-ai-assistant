<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.246.0 (docs/design/client-offers.md): the assistants of this server as a file declares them, written by talixio-debian from a
 * client's configuration. Applying it again changes nothing; what it does not name is left alone:
 *
 *   (an offer may also carry "rules": { "sharing": true, "connectors": [] } and "ai_pack": "the-id", HouseRules and FleetAi)
 *   { "domain": "...", "mode": "path", "services": { "search": true, "transcription": "small", ... }, "europe_only": true,
 *     "ai": { "provider": "mistral", "url": "" },
 *     "defaults": { "trade": "lawyer", "without": ["pilotage", "team"], "memory_mb": 2048 },
 *     "clients": { "cabinet-durand": { "name": "Cabinet Durand", "seats": 5, "domain": "durand.example.com", "welcome": "fr",
 *       "people": { "durand": { "name": "Maître Durand", "email": "...", "manager": true } } } } }
 *
 * The rules that keep it safe to run by itself:
 * - every key is known and checked before anything is done: a mistyped feature stops it, it is never ignored;
 * - an assistant belongs to the client whose file made it: a file cannot take over another client's, nor one made by hand;
 * - the people a manager added from their own page (FleetColleagues) follow the offer, and are named in the answer so the file can take them;
 * - nobody is ever removed: a person who left the file is named in the answer, their removal stays a person's act;
 * - a client's "domain" is its own address on a server it shares (1.254.0): its people are there and nowhere else. Two clients never have the same;
 * - "welcome" (fr or en) has the agent send each new person their first access link, as soon as the server can write emails (FleetColleagues);
 * - no secret is in it: a key found there is refused as an unknown key.
 */
final class FleetDeployment
{
    private const TOP = ['enabled', 'domain', 'email', 'behind_proxy', 'mode', 'services', 'europe_only', 'ai', 'defaults', 'clients'];
    private const OFFER = ['trade', 'without', 'ai_monthly', 'memory_mb', 'cpus', 'sandbox', 'theme', 'signin', 'rules', 'ai_pack'];
    /** the word of the file => the service (FleetServices::LIST) */
    private const SERVICES = ['search' => 'ollama', 'transcription' => 'whisper', 'voice' => 'voice', 'documents' => 'collabora', 'forecasts' => 'models'];

    public function __construct(private Fleet $fleet) {}

    /** The file, checked and with its defaults spread: ['settings' => ..., 'services' => [id => model|bool], 'clients' => [client => name, seats, offer], 'people' => [client => [id => fields]]]. */
    public static function check(array $d): array
    {
        self::keys($d, self::TOP, 'the file');
        $settings = [];
        if (isset($d['domain'])) {
            $settings['domain'] = strtolower(self::text($d['domain'], 'domain', 200)); // as Fleet::setSettings keeps it
            if (!preg_match('/^[a-z0-9.-]{1,200}$/D', $settings['domain'])) throw new \InvalidArgumentException('domain: a host name such as assistant.example.com');
        }
        if (isset($d['mode'])) $settings['mode'] = in_array($d['mode'], ['path', 'subdomain'], true) ? $d['mode'] : throw new \InvalidArgumentException('mode: path or subdomain');
        if (isset($d['europe_only'])) $settings['eu_only'] = self::bool($d['europe_only'], 'europe_only');
        if (isset($d['ai'])) {
            self::keys(self::map($d['ai'], 'ai'), ['provider', 'url'], 'ai');
            if (isset($d['ai']['provider'])) {
                $settings['eu_provider'] = self::text($d['ai']['provider'], 'ai.provider', 40);
                if ($settings['eu_provider'] !== '' && !isset(Sovereign::SERVICES[$settings['eu_provider']])) throw new \InvalidArgumentException('ai.provider: one of ' . implode(', ', array_keys(Sovereign::SERVICES)));
            }
            if (isset($d['ai']['url'])) $settings['eu_url'] = rtrim(self::text($d['ai']['url'], 'ai.url', 300), '/');
        }
        $services = [];
        foreach (self::map($d['services'] ?? [], 'services') as $k => $v) {
            $id = self::SERVICES[$k] ?? throw new \InvalidArgumentException("services: unknown service \"$k\" (" . implode(', ', array_keys(self::SERVICES)) . ')');
            if ($id === 'whisper' && is_string($v)) {
                if (!isset(FleetServices::WHISPER_MODELS[$v])) throw new \InvalidArgumentException('services.transcription: false, or one of ' . implode(', ', array_keys(FleetServices::WHISPER_MODELS)));
                $services[$id] = $v;
            } else $services[$id] = self::bool($v, "services.$k") ? ($id === 'whisper' ? 'small' : true) : false;
        }
        $defaults = self::offer(self::map($d['defaults'] ?? [], 'defaults'), 'defaults');
        $people = []; $seen = []; $clients = []; $libraries = [];
        foreach (self::map($d['clients'] ?? [], 'clients') as $client => $c) {
            if (!preg_match('/^[a-z][a-z0-9-]{1,39}$/D', (string)$client)) throw new \InvalidArgumentException("clients: \"$client\" is not a client identifier (lower-case letters, digits, dashes)");
            self::keys(self::map($c, "clients.$client"), ['name', 'seats', 'domain', 'welcome', 'library', 'defaults', 'people'], "clients.$client");
            $own = self::offer(self::map($c['defaults'] ?? [], "clients.$client.defaults"), "clients.$client.defaults") + $defaults;
            $seats = $c['seats'] ?? 0;
            if (!is_int($seats) || $seats < 0 || $seats > 200) throw new \InvalidArgumentException("clients.$client.seats: how many people the offer allows, 200 at most");
            $clients[$client] = ['name' => self::firm($c['name'] ?? '', "clients.$client.name"), 'seats' => $seats, 'domain' => self::host($c['domain'] ?? '', "clients.$client.domain"), 'offer' => $own];
            $welcome = $c['welcome'] ?? '';
            if (!in_array($welcome, ['', 'fr', 'en'], true)) throw new \InvalidArgumentException("clients.$client.welcome: fr or en, the language of the email with the first access link");
            $people[$client] = [];
            foreach (self::map($c['people'] ?? [], "clients.$client.people") as $id => $p) {
                $at = "clients.$client.people.$id"; $p = self::map($p ?? [], $at);
                if (!Fleet::validId((string)$id)) throw new \InvalidArgumentException("$at: the identifier is 2 to 30 lower-case letters, digits or dashes, starting with a letter, and not a reserved name");
                if (isset($seen[$id])) throw new \InvalidArgumentException("$at: \"$id\" is already in the client {$seen[$id]}");
                $seen[$id] = $client;
                self::keys($p, ['name', 'email', 'manager', ...self::OFFER], $at);
                $manager = self::bool($p['manager'] ?? false, "$at.manager");
                if ($manager && $seats === 0) throw new \InvalidArgumentException("$at.manager: say how many people they may have, in clients.$client.seats");
                $people[$client][(string)$id] = ['manager' => $manager, 'welcome' => $welcome] + self::who($p, $at)
                    + self::offer(array_intersect_key($p, array_flip(self::OFFER)), $at) + $own;
            }
            if (self::bool($c['library'] ?? false, "clients.$client.library")) { // 1.259.0: someone has to open its folders to the others
                if (!array_filter($people[$client], fn($p) => $p['manager'])) throw new \InvalidArgumentException("clients.$client.library: a common library needs a manager among the people");
                $libraries[] = (string)$client;
            }
            if ($welcome !== '') foreach ($people[$client] as $id => $p) if (($p['email'] ?? '') === '') throw new \InvalidArgumentException("clients.$client.people.$id.email: \"welcome\" writes to each person, their address is missing");
            if ($seats > 0 && count($people[$client]) > $seats) throw new \InvalidArgumentException("clients.$client: " . count($people[$client]) . " people for $seats seats");
        }
        return ['settings' => $settings, 'services' => $services, 'clients' => $clients, 'people' => $people, 'libraries' => $libraries];
    }

    /** 1.249.1: a name or an address the file does not give is left as it is: an empty one used to erase what the admin page had. */
    private static function who(array $p, string $at): array
    {
        $out = [];
        foreach (['name' => 80, 'email' => 200] as $k => $max) if (isset($p[$k])) $out[$k] = self::text($p[$k], "$at.$k", $max);
        return $out;
    }

    /** @return array<string,mixed> the fields of fleet.json an offer gives */
    private static function offer(array $o, string $at): array
    {
        self::keys($o, self::OFFER, $at);
        $out = [];
        if (isset($o['trade'])) { $out['trade'] = self::text($o['trade'], "$at.trade", 40); if ($out['trade'] !== '' && Trade::known($out['trade']) === '') throw new \InvalidArgumentException("$at.trade: unknown profession \"{$out['trade']}\""); }
        if (isset($o['without'])) {
            if (!is_array($o['without']) || !array_is_list($o['without'])) throw new \InvalidArgumentException("$at.without: a list of features");
            try { $out['without'] = Trade::withholdable($o['without']); } catch (\InvalidArgumentException $e) { throw new \InvalidArgumentException("$at.without: {$e->getMessage()}"); }
        }
        $num = function (string $k, float $min, float $max) use ($o, $at) {
            if (!is_int($o[$k]) && !is_float($o[$k])) throw new \InvalidArgumentException("$at.$k: a number");
            if ($o[$k] < $min || $o[$k] > $max) throw new \InvalidArgumentException("$at.$k: between $min and $max");
            return round((float)$o[$k], 2);
        };
        if (isset($o['ai_monthly'])) $out['ai_monthly'] = $num('ai_monthly', 0, 100000);
        if (isset($o['memory_mb'])) $out['memory_mb'] = (int)$num('memory_mb', 256, 16384);
        if (isset($o['cpus'])) $out['cpus'] = $num('cpus', 0.25, 16);
        if (isset($o['theme'])) $out['theme'] = self::theme(self::map($o['theme'], "$at.theme"), "$at.theme");
        if (isset($o['signin'])) $out['signin'] = FleetSignin::rules(self::map($o['signin'], "$at.signin"), "$at.signin");
        if (isset($o['rules'])) $out['rules'] = HouseRules::check(self::map($o['rules'], "$at.rules"), "$at.rules");
        if (isset($o['ai_pack'])) $out['ai_pack'] = self::text($o['ai_pack'], "$at.ai_pack", 30); // whether this server has it: run()
        if (isset($o['sandbox'])) $out['sandbox'] = self::bool($o['sandbox'], "$at.sandbox");
        return $out;
    }

    /**
     * What differs from the server, in sentences, and with $do the change itself. $progress is that of a service being installed.
     * @return array{changes: string[], created: list<array{client:string,id:string,url:string,password?:string}>, left: string[], added: list<array{client:string,id:string,name:string,email:string}>, warnings?: string[], error?: string}
     */
    public function run(array $file, bool $do, callable $progress): array
    {
        $want = self::check($file); $state = $this->fleet->state(); $changes = []; $created = []; $left = []; $added = [];
        foreach ($want['people'] as $client => $people) foreach ($people as $id => $_) // refused before anything is touched
            if (isset($state['instances'][$id]) && ($state['instances'][$id]['client'] ?? '') !== $client)
                throw new \InvalidArgumentException("\"$id\" already exists on this server and does not come from the file of \"$client\": choose another identifier.");

        $then = ['settings' => $want['settings'] + $state['settings']] + $state;
        foreach ($want['people'] as $people) foreach ($people as $p) FleetAi::known($then, $p['ai_pack'] ?? '');
        foreach ($want['clients'] as $c) FleetAi::known($then, $c['offer']['ai_pack'] ?? '');
        Fleet::oneHostEach(['settings' => $want['settings'] + $state['settings'], 'clients' => $want['clients'] + ($state['clients'] ?? [])]);

        $set = array_filter($want['settings'], fn($v, $k) => ($state['settings'][$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH);
        foreach ($set as $k => $v) $changes[] = "setting $k: " . json_encode($v, JSON_UNESCAPED_SLASHES);
        foreach ($want['clients'] as $client => $c) {
            $was = $state['clients'][$client] ?? [];
            foreach (['name' => '', 'seats' => 0, 'domain' => ''] as $k => $none) if (($was[$k] ?? $none) !== $c[$k]) $changes[] = "$client: $k " . json_encode($c[$k], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        $moved = array_filter($want['clients'], fn($c, $client) => ($state['clients'][$client]['domain'] ?? '') !== $c['domain'], ARRAY_FILTER_USE_BOTH);
        if ($do && ($set || $want['clients'])) $this->fleet->setSettings($set, $want['clients']); // before the people: a manager's container reads the firm's name
        if ($do && ($set || $moved)) $this->fleet->reloadCaddy();
        if ($do && isset($set['domain'])) (new FleetServices($this->fleet))->domainChanged();

        if ($want['services']) {
            $services = new FleetServices($this->fleet); $rows = array_column($services->rows(), null, 'id');
            foreach ($want['services'] as $id => $v) {
                $now = $id === 'whisper' ? (($rows[$id]['model'] ?? '') ?: false) : (bool)$rows[$id]['on'];
                if ($now === $v) continue;
                $changes[] = "service $id: " . ($v === false ? 'off' : (is_string($v) ? $v : 'on'));
                if ($do) $services->set(['id' => $id, 'on' => $v !== false, 'model' => is_string($v) ? $v : ''], $progress);
            }
        }

        foreach ($want['libraries'] as $client) { // before the people: their assistants are told where it is
            try { if (FleetCommons::ensure($this->fleet, $client, $do)) $changes[] = "common library ($client)"; }
            catch (\Throwable $e) { return ['changes' => $changes, 'created' => $created, 'left' => $left, 'added' => $added, 'error' => $e->getMessage()]; }
        }
        foreach ($want['people'] as $client => $people) {
            $library = FleetCommons::of($state, (string)$client);
            if ($library !== '' && !in_array((string)$client, $want['libraries'], true)) $left[] = "$library ($client): the file no longer asks for a common library, it still runs with its documents. Remove it from the admin page.";
            foreach ($state['instances'] as $id => $i) if (($i['client'] ?? '') === $client && !empty($i['added']) && !isset($people[$id])) {
                $added[] = ['client' => $client, 'id' => $id, 'name' => $i['name'], 'email' => $i['email']];
                $people[$id] = $want['clients'][$client]['offer']; // their name and email stay as the manager gave them
            } elseif (!empty($i['added']) && isset($people[$id])) $people[$id]['added'] = false; // the file has them now
            foreach ($people as $id => $p) {
                $welcome = $p['welcome'] ?? ''; unset($p['welcome']); // of a new person only: nobody already there is written to
                if (!isset($state['instances'][$id])) {
                    $changes[] = "new assistant $id ($client)";
                    if (!$do) { $created[] = ['client' => $client, 'id' => $id, 'url' => $this->fleet->url($id, ['settings' => $want['settings'] + $state['settings'], 'clients' => $want['clients'], 'instances' => [$id => ['client' => $client]]])]; continue; }
                    // one that fails must not lose the first passwords of those already made: said in the answer instead
                    try { $r = $this->fleet->create($id, $p['name'] ?? '', $p['email'] ?? '', $p['memory_mb'] ?? null, $p['cpus'] ?? null, ['client' => $client, 'welcome' => $welcome] + $p); }
                    catch (\Throwable $e) { return ['changes' => $changes, 'created' => $created, 'left' => $left, 'added' => $added, 'error' => "$id: " . $e->getMessage()]; }
                    $created[] = ['client' => $client] + $r;
                    continue;
                }
                $was = $state['instances'][$id];
                foreach ($p as $k => $v) if (($was[$k] ?? (is_array($v) ? [] : (is_string($v) ? '' : 0))) != $v) $changes[] = "$id: $k " . mb_substr(json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 0, 200);
                if ($do) $this->fleet->declared($client, $id, $p);
            }
            foreach ($state['instances'] as $id => $i) if (($i['client'] ?? '') === $client && !isset($people[$id]) && !FleetCommons::is($i)) $left[] = "$id ($client) is no longer in the file: it still runs. Stop or remove it from the admin page.";
        }
        // the containers this makes different, and only those of the clients in the file: what waits on another assistant stays its own affair
        if ($do) $this->fleet->sync($set ? null : $this->fleet->peopleOf(array_map('strval', array_keys($want['clients']))));
        $now = $this->fleet->state(); // 1.249.0: a rule of the file that does not hold yet is said, never passed over
        $mine = array_map('strval', array_keys(array_filter($now['instances'], fn($i) => isset($want['people'][$i['client'] ?? '']) && !FleetCommons::is($i))));
        $warnings = array_values(array_filter(array_merge([], ...array_map(fn($id) => [FleetSignin::missing($now, $id), FleetRules::missing($now, $id)], $mine))));
        foreach ($now['instances'] as $id => $i) if (($i['welcome'] ?? '') !== '' && isset($want['people'][$i['client'] ?? '']) && !Fleet::mailOn($now['settings']['mail'])) $warnings[] = "$id: the first access link waits for the server's mail account.";
        foreach ($want['people'] as $people) foreach ($people as $id => $p) foreach (['rules' => '{}', 'ai_pack' => '""'] as $k => $none) // 1.257.0: a protection is not lifted by leaving it out
            if (!isset($p[$k]) && !empty($now['instances'][$id][$k])) $warnings[] = "$id: \"$k\" is not in the file and stays as it is. Write it empty ($none) to lift it.";
        return ['changes' => $changes, 'created' => $created, 'left' => $left, 'added' => $added, 'warnings' => $warnings];
    }

    private static function host(mixed $v, string $at): string
    {
        $h = strtolower(self::text($v, $at, 200));
        return $h === '' || Fleet::validHost($h) ? $h : throw new \InvalidArgumentException("$at: a host name such as durand.example.com");
    }

    /** How the client's assistant looks: a theme of the application, their colour, their logo as a data address (talixio-debian reads the file). */
    private static function theme(array $t, string $at): array
    {
        self::keys($t, ['name', 'color', 'logo', 'organisation'], $at);
        if (isset($t['name']) && (!is_string($t['name']) || !preg_match('/^[a-z][a-z0-9-]{1,29}$/D', $t['name']))) throw new \InvalidArgumentException("$at.name: the name of a theme"); // one this version does not know is left out by the assistant
        foreach (['color' => 'TALIXIO_THEME_COLOR', 'logo' => 'TALIXIO_THEME_LOGO', 'organisation' => 'TALIXIO_THEME_ORG'] as $k => $setting) {
            $wrong = isset($t[$k]) ? (is_string($t[$k]) ? Theme::error($setting, $t[$k]) : 'a text is expected') : '';
            if ($wrong !== '') throw new \InvalidArgumentException("$at.$k: $wrong");
            if (isset($t[$k])) $t[$k] = trim($t[$k]);
        }
        return $t;
    }

    /** The client's name is what their pages carry when the theme gives none: held to the same rule. */
    private static function firm(mixed $v, string $at): string
    {
        $wrong = is_string($v) ? Theme::error('TALIXIO_THEME_ORG', $v) : 'a text is expected';
        if ($wrong !== '') throw new \InvalidArgumentException("$at: $wrong");
        return trim($v);
    }

    private static function keys(array $a, array $known, string $at): void
    {
        foreach (array_diff(array_map('strval', array_keys($a)), $known) as $k) throw new \InvalidArgumentException("$at: unknown key \"" . mb_substr($k, 0, 60) . '" (' . implode(', ', $known) . ')');
    }

    private static function map(mixed $v, string $at): array
    {
        if (!is_array($v) || ($v && array_is_list($v))) throw new \InvalidArgumentException("$at: a list of names with their values is expected");
        return $v;
    }

    private static function text(mixed $v, string $at, int $max): string
    {
        if (!is_string($v) || mb_strlen($v) > $max || preg_match('/[\x00-\x1f\x7f]/', $v)) throw new \InvalidArgumentException("$at: a text of $max characters at most");
        return trim($v);
    }

    private static function bool(mixed $v, string $at): bool
    {
        return is_bool($v) ? $v : throw new \InvalidArgumentException("$at: true or false");
    }
}
