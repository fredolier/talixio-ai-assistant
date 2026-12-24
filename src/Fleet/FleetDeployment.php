<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.246.0 (docs/design/client-offers.md): the assistants of this server as a file declares them, written by talixio-debian from a
 * client's configuration. Applying it again changes nothing; what it does not name is left alone:
 *
 *   { "domain": "...", "mode": "path", "services": { "search": true, "transcription": "small", ... }, "europe_only": true,
 *     "ai": { "provider": "mistral", "url": "" },
 *     "defaults": { "trade": "lawyer", "without": ["pilotage", "team"], "memory_mb": 2048 },
 *     "clients": { "cabinet-durand": { "people": { "durand": { "name": "Maître Durand", "email": "..." } } } } }
 *
 * The rules that keep it safe to run by itself:
 * - every key is known and checked before anything is done: a mistyped feature stops it, it is never ignored;
 * - an assistant belongs to the client whose file made it: a file cannot take over another client's, nor one made by hand;
 * - nobody is ever removed: a person who left the file is named in the answer, their removal stays a person's act;
 * - no secret is in it: a key found there is refused as an unknown key.
 */
final class FleetDeployment
{
    private const TOP = ['enabled', 'domain', 'email', 'behind_proxy', 'mode', 'services', 'europe_only', 'ai', 'defaults', 'clients'];
    private const OFFER = ['trade', 'without', 'ai_monthly', 'memory_mb', 'cpus', 'sandbox', 'theme'];
    /** the word of the file => the service (FleetServices::LIST) */
    private const SERVICES = ['search' => 'ollama', 'transcription' => 'whisper', 'voice' => 'voice', 'documents' => 'collabora', 'forecasts' => 'models'];

    public function __construct(private Fleet $fleet) {}

    /** The file, checked and with its defaults spread: ['settings' => ..., 'services' => [id => model|bool], 'people' => [client => [id => fields]]]. */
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
        $people = []; $seen = [];
        foreach (self::map($d['clients'] ?? [], 'clients') as $client => $c) {
            if (!preg_match('/^[a-z][a-z0-9-]{1,39}$/D', (string)$client)) throw new \InvalidArgumentException("clients: \"$client\" is not a client identifier (lower-case letters, digits, dashes)");
            self::keys(self::map($c, "clients.$client"), ['defaults', 'people'], "clients.$client");
            $own = self::offer(self::map($c['defaults'] ?? [], "clients.$client.defaults"), "clients.$client.defaults") + $defaults;
            $people[$client] = [];
            foreach (self::map($c['people'] ?? [], "clients.$client.people") as $id => $p) {
                $at = "clients.$client.people.$id"; $p = self::map($p ?? [], $at);
                if (!Fleet::validId((string)$id)) throw new \InvalidArgumentException("$at: the identifier is 2 to 30 lower-case letters, digits or dashes, starting with a letter, and not a reserved name");
                if (isset($seen[$id])) throw new \InvalidArgumentException("$at: \"$id\" is already in the client {$seen[$id]}");
                $seen[$id] = $client;
                self::keys($p, ['name', 'email', ...self::OFFER], $at);
                $people[$client][(string)$id] = ['name' => self::text($p['name'] ?? '', "$at.name", 80), 'email' => self::text($p['email'] ?? '', "$at.email", 200)]
                    + self::offer(array_intersect_key($p, array_flip(self::OFFER)), $at) + $own;
            }
        }
        return ['settings' => $settings, 'services' => $services, 'people' => $people];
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
        if (isset($o['sandbox'])) $out['sandbox'] = self::bool($o['sandbox'], "$at.sandbox");
        return $out;
    }

    /**
     * What differs from the server, in sentences, and with $do the change itself. $progress is that of a service being installed.
     * @return array{changes: string[], created: list<array{client:string,id:string,url:string,password?:string}>, left: string[], error?: string}
     */
    public function run(array $file, bool $do, callable $progress): array
    {
        $want = self::check($file); $state = $this->fleet->state(); $changes = []; $created = []; $left = [];
        foreach ($want['people'] as $client => $people) foreach ($people as $id => $_) // refused before anything is touched
            if (isset($state['instances'][$id]) && ($state['instances'][$id]['client'] ?? '') !== $client)
                throw new \InvalidArgumentException("\"$id\" already exists on this server and does not come from the file of \"$client\": choose another identifier.");

        $set = array_filter($want['settings'], fn($v, $k) => ($state['settings'][$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH);
        foreach ($set as $k => $v) $changes[] = "setting $k: " . json_encode($v, JSON_UNESCAPED_SLASHES);
        if ($do && $set) { $this->fleet->setSettings($set); $this->fleet->reloadCaddy(); if (isset($set['domain'])) (new FleetServices($this->fleet))->domainChanged(); }

        if ($want['services']) {
            $services = new FleetServices($this->fleet); $rows = array_column($services->rows(), null, 'id');
            foreach ($want['services'] as $id => $v) {
                $now = $id === 'whisper' ? (($rows[$id]['model'] ?? '') ?: false) : (bool)$rows[$id]['on'];
                if ($now === $v) continue;
                $changes[] = "service $id: " . ($v === false ? 'off' : (is_string($v) ? $v : 'on'));
                if ($do) $services->set(['id' => $id, 'on' => $v !== false, 'model' => is_string($v) ? $v : ''], $progress);
            }
        }

        foreach ($want['people'] as $client => $people) {
            foreach ($people as $id => $p) {
                if (!isset($state['instances'][$id])) {
                    $changes[] = "new assistant $id ($client)";
                    if (!$do) { $created[] = ['client' => $client, 'id' => $id, 'url' => $this->fleet->url($id, $want['settings'] + $state['settings'])]; continue; }
                    // one that fails must not lose the first passwords of those already made: said in the answer instead
                    try { $r = $this->fleet->create($id, $p['name'], $p['email'], $p['memory_mb'] ?? null, $p['cpus'] ?? null, ['client' => $client] + $p); }
                    catch (\Throwable $e) { return ['changes' => $changes, 'created' => $created, 'left' => $left, 'error' => "$id: " . $e->getMessage()]; }
                    $created[] = ['client' => $client] + $r;
                    continue;
                }
                $was = $state['instances'][$id];
                foreach ($p as $k => $v) if (($was[$k] ?? (is_array($v) ? [] : (is_string($v) ? '' : 0))) != $v) $changes[] = "$id: $k " . mb_substr(json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 0, 200);
                if ($do) $this->fleet->declared($client, $id, $p);
            }
            foreach ($state['instances'] as $id => $i) if (($i['client'] ?? '') === $client && !isset($people[$id])) $left[] = "$id ($client) is no longer in the file: it still runs. Stop or remove it from the admin page.";
        }
        if ($do) $this->fleet->sync(); // the containers this makes different, and only those
        return ['changes' => $changes, 'created' => $created, 'left' => $left];
    }

    /** How the client's assistant looks: a theme of the application, their colour, their logo as a data address (talixio-debian reads the file). */
    private static function theme(array $t, string $at): array
    {
        self::keys($t, ['name', 'color', 'logo'], $at);
        foreach (['name' => ['/^[a-z][a-z0-9-]{1,29}$/D', 'the name of a theme'], 'color' => ['/^#[0-9a-fA-F]{6}$/D', 'a colour such as #1f3a5f'],
            'logo' => ['#^data:image/(png|svg\+xml);base64,[A-Za-z0-9+/]+={0,2}$#D', 'an image as data:image/png or data:image/svg+xml, in base64']] as $k => [$re, $what])
            if (isset($t[$k]) && (!is_string($t[$k]) || strlen($t[$k]) > 87500 || !preg_match($re, $t[$k]))) throw new \InvalidArgumentException("$at.$k: $what" . ($k === 'logo' ? ', 64 KB at most' : ''));
        return $t;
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
