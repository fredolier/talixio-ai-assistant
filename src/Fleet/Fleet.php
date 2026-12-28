<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Several people on one server: one Talixio container per person, run by this "agent", the only
 * part that talks to Docker. It only knows a closed list of actions (create, start, stop, remove an
 * instance, reset its password, update the image, reload Caddy) and builds every container from the
 * locked template below: whoever drives it (the admin page) can't pass Docker options of their own.
 *
 * Networks: each instance has its own network shared only with Caddy (instances can't reach each
 * other); Caddy, the admin page and this agent share "talixio-control"; Ollama is only reachable
 * through Caddy, which lets instances compute embeddings and nothing else.
 */
final class Fleet
{
    public const IMAGE = 'talixio';
    public const BASE_IMAGE = 'talixio-base'; // the dependencies (deploy/docker/base.Dockerfile), tagged with that file's SHA-1
    public const WHISPER = 'talixio-whisper';  // whisper.cpp models, shared read-only by everyone (install-stack.sh or the admin page's Services fill it)
    public const STORE = 'talixio-store';      // the store's catalog: written by the agent, read-only for everyone
    public const PREFIX = 'talixio-';          // containers, volumes and networks of instances: talixio-<id>
    public const CADDY = 'talixio-caddy';
    /** The ports inside the stack's networks (nothing there is published but Caddy), as the images listen on them. */
    public const WEB_PORT = 8080;              // an assistant, and the admin page
    public const OLLAMA_PORT = 11434;
    public const MODELS_PORT = 8765;           // the forecast service
    public const COLLABORA_PORT = 9980;
    private const DOCKER_API = 'v1.44';        // Docker 25 and later
    /** What the admin page can ask for one assistant (AdminWeb, deploy/docker/agent.php): this list and nothing else. */
    public const ACTIONS = 'start|stop|suspend|resume|restart|recreate|access-link|reset-password|reset-totp|doctor|logs|backup|limits|links|offer|rules|signin|rename|remove|sandbox|web-server';
    public const RESERVED = ['admin', 'api', 'cal', 'share', 'static', 'assets', 'www', 'mail', 'caddy', 'agent', 'ollama', 'control', 'current', 'previous', 'whisper', 'store', 'collabora', 'models', 'piper', 'setup'];

    /** The code of the refusal the admin page turns into a question: the data is there, whose is it? */
    public const KEPT_DATA = 409;

    private string $socket;
    private string $stateFile;

    public function __construct(private string $stateDir, ?string $socket = null)
    {
        $this->socket = $socket ?? (getenv('DOCKER_SOCKET') ?: '/var/run/docker.sock');
        $this->stateFile = $stateDir . '/fleet.json';
        if (!is_dir($stateDir) && !@mkdir($stateDir, 0700, true) && !is_dir($stateDir)) throw new \RuntimeException("cannot create $stateDir"); // two processes may make it at once
    }

    // ---------- state ----------

    public function state(): array
    {
        return self::defaults(JsonFile::read($this->stateFile));
    }

    private static function defaults(array $s): array
    {
        // 1.70.0: the global "apparmor_unconfined" is folded into each assistant's "sandbox". An assistant made before keeps
        // what the global setting gave it (on by default); one made from now on starts with it off.
        $legacy = (bool)($s['settings']['apparmor_unconfined'] ?? true);
        foreach ($s['instances'] ?? [] as $id => $i) if (is_array($i) && !array_key_exists('sandbox', $i)) $s['instances'][$id]['sandbox'] = $legacy;
        unset($s['settings']['apparmor_unconfined']);
        $s['settings'] = ($s['settings'] ?? []) + FleetInventory::DEFAULTS + ['domain' => getenv('TALIXIO_DOMAIN') ?: 'localhost', 'mode' => 'path', 'memory_mb' => 1024, 'cpus' => 1.5,
            'ollama' => true, 'ollama_model' => 'qwen3-embedding:0.6b', 'google_client_id' => '', 'google_client_secret' => '', 'email_authserv' => '',
            'eu_provider' => '', 'eu_key' => '', 'eu_url' => '', 'eu_only' => false, 'eu_lock_mode' => 'enforce', 'eu_lock_hosts' => '',
            // the optional services (FleetServices). null: not chosen in the admin page, install-stack.sh's options decide
            'models' => null, 'collabora' => null, 'whisper' => null, 'voice' => false,
            'mail' => [], // the account the server writes from (mailSettings)
            'auto_update' => false, 'auto_update_tz' => '', 'auto_update_tell' => '']; // updates installed at night (FleetNight); eu_lock_mode, own-d: enforce by default (owner's decision)
        $s['instances'] = $s['instances'] ?? [];
        $s['image'] = $s['image'] ?? ['current' => self::IMAGE . ':current', 'previous' => null];
        return $s;
    }

    /**
     * A change to fleet.json under its lock: $fn(array &$s) changes the state, read inside the lock, and what it returns is
     * returned; the new state is written whole (audit Q12). Two changes at once (the admin page, the agent, an update) no
     * longer write over each other (audit 4.2). Docker calls stay outside: they take seconds, the lock is for the file only.
     * An exception in $fn writes nothing.
     */
    private function mutate(callable $fn): mixed
    {
        return JsonFile::update($this->stateFile, function (array $raw) use ($fn) {
            $s = self::defaults($raw);
            $ret = $fn($s);
            return [$s, $ret];
        }, 0600, JSON_PRETTY_PRINT);
    }

    private static function has(array $s, string $id): void
    {
        if (!isset($s['instances'][$id])) throw new \InvalidArgumentException("no instance $id");
    }

    /**
     * The long action the admin page follows (job.json). One whose process is gone (the agent was restarted or
     * replaced, e.g. by install-stack.sh, while it ran) is marked as interrupted, so it no longer blocks the page.
     */
    public function job(): array
    {
        $file = "$this->stateDir/job.json";
        $job = json_decode((string)@file_get_contents($file), true) ?: ['state' => 'none'];
        if (($job['state'] ?? '') !== 'running') return $job;
        $pid = (int)($job['pid'] ?? 0);
        if ($pid > 0 && ($job['host'] ?? '') === gethostname() && str_contains((string)@file_get_contents("/proc/$pid/cmdline"), 'fleet-job.php')) return $job;
        if ($pid === 0 && time() - (int)($job['updated'] ?? 0) < 120) return $job; // just started: its process has not written yet
        $msg = 'Interrupted: the process running it stopped (the agent restarted, or an update was made from the command line). Check the version in service, and start it again if needed.';
        $job = ['state' => 'failed', 'phase' => 'interrupted', 'message' => $msg, 'log' => array_merge(array_slice((array)($job['log'] ?? []), -39), [date('H:i:s') . ' ' . $msg]), 'updated' => time()] + $job;
        try { JsonFile::write($file, $job); } catch (\Throwable $e) { Log::warn("fleet job state: {$e->getMessage()}"); }
        return $job;
    }

    /** After install-stack.sh built talixio:current itself: what runs is recorded, as an update from the admin page would. */
    public function installed(string $branch): void
    {
        $tag = date('Ymd-His');
        $this->tag(self::IMAGE . ':current', self::IMAGE, $tag);
        $this->mutate(function (array &$s) use ($tag, $branch) {
            $s['image'] = ['current' => self::IMAGE . ':current', 'previous' => $s['image']['previous'] ?? null, 'built' => self::IMAGE . ":$tag", 'built_at' => time(),
                'branch' => preg_match('/^[A-Za-z0-9._\/-]{1,100}$/', $branch) ? $branch : ($s['image']['branch'] ?? '')];
        });
        $this->pruneImages(self::IMAGE . ":$tag");
        $this->pruneCache(false);
        $this->job(); // a job the restart cut short
    }

    /** What the admin page's Services tab chose (FleetServices, install-stack.sh): these four and nothing else. */
    public function choose(array $d): void
    {
        $this->mutate(function (array &$s) use ($d) {
            foreach (['models', 'collabora', 'voice'] as $k) if (array_key_exists($k, $d)) $s['settings'][$k] = $d[$k] === null ? null : (bool)$d[$k];
            if (isset($d['whisper'])) {
                if (!preg_match('/^[A-Za-z0-9._-]{0,60}$/', (string)$d['whisper'])) throw new \InvalidArgumentException('Unexpected model name.');
                $s['settings']['whisper'] = (string)$d['whisper'];
            }
        });
    }

    /** Domain, path or subdomains, default limits, shared services; with a file's clients ($clients, FleetDeployment), in one go: an address may pass from one to the other. */
    public function setSettings(array $d, array $clients = []): array
    {
        return $this->mutate(function (array &$s) use ($d, $clients) {
        $set = $s['settings'];
        if (isset($d['domain'])) {
            $dom = strtolower(trim((string)$d['domain']));
            if ($dom !== 'localhost' && !self::validHost($dom)) throw new \InvalidArgumentException('Give a domain name like assistant.example.com.');
            $set['domain'] = $dom;
        }
        if (isset($d['mode'])) { if (!in_array($d['mode'], ['path', 'subdomain'], true)) throw new \InvalidArgumentException('mode: path or subdomain'); $set['mode'] = $d['mode']; }
        if (isset($d['memory_mb'])) $set['memory_mb'] = max(256, min(16384, (int)$d['memory_mb']));
        if (isset($d['cpus'])) $set['cpus'] = max(0.25, min(16.0, round((float)$d['cpus'], 2)));
        if (isset($d['ollama'])) $set['ollama'] = (bool)$d['ollama'];
        if (isset($d['ollama_model'])) { $m = trim((string)$d['ollama_model']); if (!preg_match('/^[a-z0-9][a-z0-9._:\/-]{0,80}$/i', $m)) throw new \InvalidArgumentException('Unexpected model name.'); $set['ollama_model'] = $m; }
        foreach (['google_client_id', 'google_client_secret'] as $k) if (isset($d[$k])) $set[$k] = mb_substr(trim((string)$d[$k]), 0, 300);
        if (isset($d['email_authserv'])) { $a = strtolower(trim((string)$d['email_authserv'])); if ($a !== '' && !preg_match('/^[a-z0-9][a-z0-9.-]{0,200}$/', $a)) throw new \InvalidArgumentException('The mail server\'s name looks like mx.example.com.'); $set['email_authserv'] = $a; }
        if (isset($d['eu_provider'])) { if ($d['eu_provider'] !== '' && !isset(Sovereign::SERVICES[$d['eu_provider']])) throw new \InvalidArgumentException('Unknown European provider.'); $set['eu_provider'] = (string)$d['eu_provider']; }
        if (isset($d['eu_key'])) $set['eu_key'] = mb_substr(trim((string)$d['eu_key']), 0, 300);
        if (isset($d['eu_url'])) { $u = rtrim(trim((string)$d['eu_url']), '/'); if ($u !== '' && !preg_match('#^https://\S{4,300}$#', $u)) throw new \InvalidArgumentException('The European provider\'s address starts with https://.'); $set['eu_url'] = $u; }
        $set = FleetInventory::change($set, $d);
        if (isset($d['mail'])) $set['mail'] = self::mailSettings((array)$d['mail'], $set['mail']);
        if (isset($d['auto_update'])) $set['auto_update'] = (bool)$d['auto_update'];
        if (isset($d['auto_update_tz'])) { if (!in_array($d['auto_update_tz'], \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) throw new \InvalidArgumentException('Unknown time zone.'); $set['auto_update_tz'] = $d['auto_update_tz']; }
        if (isset($d['auto_update_tell'])) { if ($d['auto_update_tell'] !== '') self::has($s, (string)$d['auto_update_tell']); $set['auto_update_tell'] = (string)$d['auto_update_tell']; }
        if (isset($d['eu_only'])) $set['eu_only'] = (bool)$d['eu_only'];
        if (isset($d['eu_lock_mode'])) { if (!in_array($d['eu_lock_mode'], ['observe', 'enforce'], true)) throw new \InvalidArgumentException('The Europe lock\'s mode is observe or enforce.'); $set['eu_lock_mode'] = $d['eu_lock_mode']; }
        if (isset($d['eu_lock_hosts'])) { // addresses the lock lets through, as Settings' sites (1.72.0)
            $hosts = [];
            foreach (preg_split('/[\s,;]+/', (string)$d['eu_lock_hosts'], -1, PREG_SPLIT_NO_EMPTY) as $x) {
                $h = Config::siteOf($x);
                if (!preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]+$/', $h)) throw new \InvalidArgumentException('not a host name: ' . mb_substr($x, 0, 60));
                $hosts[$h] = true;
            }
            $set['eu_lock_hosts'] = implode(',', array_keys($hosts));
        }
        if (isset($d['rules'])) $set['rules'] = HouseRules::check((array)$d['rules']); // 1.257.0: for everyone here
        if (isset($d['law'])) $set['law'] = FleetRules::checkLaw((array)$d['law'], $set['law'] ?? []);
        foreach ($clients as $id => $c) $clients[$id] = $c + ($s['clients'][$id] ?? []); // what the firm itself decided (its rules, its AI) stays
        $next = ['settings' => $set, 'clients' => $clients + ($s['clients'] ?? [])];
        if ($clients || isset($d['domain']) || isset($d['mode'])) self::oneHostEach($next);
        $s = $next + $s;
        return $set;
        });
    }

    /** The settings as the admin page sees them: secrets only say whether they are set. */
    public static function publicSettings(array $set): array
    {
        foreach (['google_client_secret', 'eu_key', 'inventory_key'] as $k) $set[$k] = ($set[$k] ?? '') !== '';
        if (!empty($set['ai_packs'])) $set['ai_packs'] = array_map(FleetAi::shown(...), $set['ai_packs']);
        if (!empty($set['law'])) $set['law']['secret'] = true;
        if (!empty($set['mail'])) $set['mail']['password'] = ($set['mail']['password'] ?? '') !== '';
        return $set;
    }

    /** A public host name, in lower case: assistant.example.com. */
    public static function validHost(string $h): bool { return (bool)preg_match('/^(?=.{1,200}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/D', $h); }

    public static function validId(string $id): bool
    {
        return (bool)preg_match('/^[a-z][a-z0-9-]{1,29}$/', $id) && !str_ends_with($id, '-') && !in_array($id, self::RESERVED, true);
    }

    private function need(string $id): array
    {
        $i = $this->state()['instances'][$id] ?? null;
        if (!$i) throw new \InvalidArgumentException("no instance $id");
        return $i;
    }

    /** Where the person opens their assistant. $s: a state other than this server's present one. */
    public function url(string $id, ?array $s = null): string
    {
        $s ??= $this->state();
        return self::byPath($s, $id) ? 'https://' . self::hostOf($s, $id) . "/$id/" : "https://$id.{$s['settings']['domain']}/";
    }

    /** 1.254.0: the host this person's assistant is on: their firm's own (clients.<slug>.domain), else the server's. */
    private static function hostOf(array $s, string $id): string { return self::firmHost($s, $id) ?: $s['settings']['domain']; }

    private static function firmHost(array $s, string $id): string { return (string)($s['clients'][$s['instances'][$id]['client'] ?? '']['domain'] ?? ''); }

    /** Its address is a path under that host; a firm with a host of its own always has it so. */
    private static function byPath(array $s, string $id): bool { return $s['settings']['mode'] === 'path' || self::firmHost($s, $id) !== ''; }

    /** The hosts of the clients that have one of their own. @return array<string,string> host => client */
    private static function firmHosts(array $s): array
    {
        $out = [];
        foreach ($s['clients'] ?? [] as $client => $c) if (($c['domain'] ?? '') !== '') $out[$c['domain']] = (string)$client;
        return $out;
    }

    /** One host, one client, and never the server's own: two sites of one name, and Caddy starts no more, for anyone. @throws \InvalidArgumentException */
    public static function oneHostEach(array $s): void
    {
        $set = $s['settings']; $seen = [$set['domain'] => 'the server itself'];
        foreach ($s['clients'] ?? [] as $client => $c) {
            $h = (string)($c['domain'] ?? '');
            if ($h === '') continue;
            if (isset($seen[$h])) throw new \InvalidArgumentException("\"$h\" would be the address of both {$seen[$h]} and the client \"$client\"");
            if ($set['mode'] === 'subdomain' && str_ends_with($h, '.' . $set['domain'])) throw new \InvalidArgumentException("\"$h\" is the address of the client \"$client\": on this server, the names under {$set['domain']} are its people's");
            $seen[$h] = "the client \"$client\"";
        }
    }

    // ---------- the locked template ----------

    /** What an assistant's container is told: its person, their offer, the services of the server. @return string[] */
    private function assistantEnv(string $id, array $s): array
    {
        $i = $s['instances'][$id]; $set = $s['settings'];
        $env = ['TALIXIO_BASE_PATH=' . (self::byPath($s, $id) ? $id : ''), 'TALIXIO_INSTANCE=' . $id, 'TZ=' . ($i['timezone'] ?? 'Europe/Paris'), 'TALIXIO_TIMEZONE=' . ($i['timezone'] ?? 'Europe/Paris'), 'TALIXIO_TRUSTED_PROXIES=private']; // only Caddy reaches it, on the private network
        if (!empty($i['password_hash'])) $env[] = 'TALIXIO_INIT_PASSWORD_HASH=' . $i['password_hash']; // written once into the volume, then the person's own
        if (!empty($i['reset'])) $env[] = 'TALIXIO_RESET=' . $i['reset'];                                // a new password or 2-step reset, applied once
        if ($set['ollama']) array_push($env, ...self::ollamaEnv($set));
        if (self::modelsOn($set)) $env[] = 'TALIXIO_FORECAST_URL=http://' . self::CADDY . ':' . self::MODELS_PORT; // the TimesFM service (admin page → Services, or install-stack.sh --with-models), through Caddy
        if (self::collaboraOn($set)) array_push($env, 'TALIXIO_COLLABORA_URL=' . (self::hostOf($s, $id) === 'localhost' ? 'http' : 'https') . '://' . self::hostOf($s, $id) . '/collabora', // 1.96.0: Collabora (--with-collabora), for the browser
            'TALIXIO_COLLABORA_INTERNAL_URL=http://' . self::CADDY . ':' . self::COLLABORA_PORT . '/collabora'); // … and its discovery, from the assistant, through Caddy
        // 1.102.5: behind another proxy the public address may not answer from this server: Collabora reads and saves the
        // files on Caddy's plain-HTTP site, the domain being Caddy's name on their network (compose.yml). Subdomains: not yet
        if (!empty($set['voice'])) array_push($env, 'TALIXIO_PIPER=' . FleetServices::PIPER_DIR . '/piper/piper', 'TALIXIO_SHARED_VOICES=' . FleetServices::PIPER_DIR . '/voices'); // Talia's voice, made on this server
        if (self::collaboraOn($set) && self::behindProxy() && self::byPath($s, $id)) $env[] = 'TALIXIO_COLLABORA_WOPI_URL=http://' . $set['domain'] . '/' . $id;
        elseif (self::collaboraOn($set) && self::firmHost($s, $id) !== '') $env[] = 'TALIXIO_COLLABORA_WOPI_URL=https://' . $set['domain'] . '/' . $id; // Collabora only opens files from the server's own domain
        if (($set['email_authserv'] ?? '') !== '') $env[] = 'TALIXIO_EMAIL_AUTHSERV_ID=' . $set['email_authserv']; // everyone's, unless a person sets their own in Settings
        if ($set['google_client_id'] !== '') array_push($env, 'TALIXIO_GOOGLE_CLIENT_ID=' . $set['google_client_id'], 'TALIXIO_GOOGLE_CLIENT_SECRET=' . $set['google_client_secret']);
        // the person's name is their assistant's, but in a firm: there it says who the account is, and the assistant keeps a name of its own (1.254.0)
        $env[] = (($i['client'] ?? '') === '' ? 'TALIXIO_INSTANCE_NAME=' : 'TALIXIO_PERSON_NAME=') . ($i['name'] ?? '');
        $env[] = 'TALIXIO_STORE=/store';
        if (!empty($s['secret_root'])) $env[] = 'TALIXIO_SECRET_KEY=' . self::secretKey($s, $id); // its secrets encrypted at rest; the key is not in its volume (audit S22)
        if (!empty($i['links']) && !empty($s['sso_key'])) { // the person's other assistants: one sign-in opens them all (Links)
            $links = [];
            foreach (self::group($s, $id) as $to)
                $links[] = ['id' => $to, 'name' => $s['instances'][$to]['name'] ?: $to, 'url' => $this->url($to, $s), 'key' => self::ssoKey($s, $to)];
            if ($links) array_push($env, 'TALIXIO_SSO_KEY=' . self::ssoKey($s, $id), 'TALIXIO_LINKS=' . json_encode($links, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
        array_push($env, ...FleetAi::env($s, $id));
        $locked = []; // the settings the person cannot change (Settings::locked)
        if (!empty($set['eu_only'])) { // 1.72.0: the admin's Europe lock, with or without a provider; the person cannot undo it (Settings::locked)
            array_push($env, 'TALIXIO_EU_LOCK_MODE=' . ($set['eu_lock_mode'] ?? 'enforce'), 'TALIXIO_EU_LOCK_HOSTS=' . ($set['eu_lock_hosts'] ?? ''));
            array_push($locked, 'TALIXIO_SOVEREIGN_ONLY', 'TALIXIO_EU_LOCK_MODE', 'TALIXIO_EU_LOCK_HOSTS');
        }
        if (($i['ai_monthly'] ?? 0) > 0) { // 1.244.0: the AI given with this assistant, up to an allowance the person cannot raise, nor stretch with prices of their own
            $env[] = 'TALIXIO_BUDGET_MONTHLY_USD=' . $i['ai_monthly'];
            array_push($locked, 'TALIXIO_BUDGET_MONTHLY_USD', 'TALIXIO_PRICES');
        }
        [$inventory, $fixed] = FleetInventory::env($set); array_push($env, ...$inventory); array_push($locked, ...$fixed); // 1.320.0
        [$signin, $fixed] = FleetSignin::env($s, $id); array_push($env, ...$signin); array_push($locked, ...$fixed); // 1.249.0: how long a sign-in lasts, the code by email
        [$rules, $fixed] = FleetRules::env($s, $id); array_push($env, ...$rules); array_push($locked, ...$fixed); // 1.257.0: what the server, the contract and the firm decided
        if ($locked) $env[] = 'TALIXIO_ADMIN_LOCKED=' . implode(',', $locked);
        if (!empty($i['without'])) $env[] = 'TALIXIO_FEATURES_WITHHELD=' . implode(',', $i['without']); // 1.246.0: what the offer leaves out, refused by the assistant itself
        foreach (['name' => 'TALIXIO_THEME', 'color' => 'TALIXIO_THEME_COLOR', 'logo' => 'TALIXIO_THEME_LOGO'] as $k => $v) if (($i['theme'][$k] ?? '') !== '') $env[] = "$v={$i['theme'][$k]}"; // the client's look (FleetDeployment)
        $firm = $s['clients'][$i['client'] ?? ''] ?? null;
        if (!empty($i['manager']) && $firm) $env[] = 'TALIXIO_COLLEAGUES=1'; // 1.248.0: this person manages their firm's people (FleetColleagues)
        $org = ($i['theme']['organisation'] ?? '') ?: ($firm['name'] ?? '');
        if ($org !== '') $env[] = "TALIXIO_THEME_ORG=$org"; // the firm's name on the assistant's pages
        if (($i['trade'] ?? '') !== '') $env[] = 'TALIXIO_TRADE=' . $i['trade']; // where the person starts from; theirs to change
        array_push($env, ...FleetCommons::env($s, $id)); // 1.259.0: the common library of their firm
        return $env;
    }

    /** What the container of a firm's common library is told (FleetCommons): no provider, no sign-in, no key of anybody's. @return string[] */
    private function commonsEnv(string $id, array $s): array
    {
        $set = $s['settings'];
        $env = ['TALIXIO_BASE_PATH=', 'TALIXIO_INSTANCE=' . $id, 'TZ=Europe/Paris', 'TALIXIO_TIMEZONE=Europe/Paris', 'TALIXIO_TRUSTED_PROXIES=private'];
        if ($set['ollama']) array_push($env, ...self::ollamaEnv($set));
        if (!empty($set['eu_only'])) array_push($env, 'TALIXIO_SOVEREIGN_ONLY=1', 'TALIXIO_EU_LOCK_MODE=' . ($set['eu_lock_mode'] ?? 'enforce'), 'TALIXIO_EU_LOCK_HOSTS=' . ($set['eu_lock_hosts'] ?? ''));
        if (!empty($s['secret_root'])) $env[] = 'TALIXIO_SECRET_KEY=' . self::secretKey($s, $id);
        return [...$env, ...FleetCommons::env($s, $id)];
    }

    /** @return string[] */
    private static function ollamaEnv(array $set): array { return ['TALIXIO_EMBEDDINGS=ollama', 'TALIXIO_EMBEDDINGS_MODEL=' . $set['ollama_model'], 'TALIXIO_OLLAMA_URL=http://' . self::CADDY . ':' . self::OLLAMA_PORT]; }

    /** The only container shape this agent ever creates. */
    public function spec(string $id, array $s, ?string $image = null): array
    {
        $i = $s['instances'][$id]; $set = $s['settings'];
        $env = FleetCommons::is($i) ? $this->commonsEnv($id, $s) : $this->assistantEnv($id, $s);
        // The sandbox (bubblewrap, for the shell and local connectors) needs a weaker kernel boundary: a seccomp profile that
        // allows user namespaces and mounts, no AppArmor profile (Ubuntu's forbids the mounts), and its own /proc. Only an
        // assistant whose sandbox the admin turned on gets them; the others keep Docker's defaults (1.70.0, W3).
        $sandbox = !empty($i['sandbox']);
        $secOpt = ['no-new-privileges'];
        if ($sandbox) array_push($secOpt, 'seccomp=' . (string)file_get_contents(dirname(__DIR__, 2) . '/deploy/docker/seccomp-sandbox.json'), 'apparmor=unconfined');
        else $env[] = 'TALIXIO_SANDBOX=off'; // the shell and local connectors say to ask the admin, instead of failing
        // The web server (1.72.9, FrankenPHP step 1): php -S unless the admin moved this assistant to FrankenPHP. php adds
        // nothing, so an assistant on php keeps the container it had (same spec, no rebuild on upgrade).
        if (self::webServer($i) === 'frankenphp') $env[] = 'TALIXIO_WEB_SERVER=frankenphp';
        $spec = [
            'Image' => $image ?? $s['image']['current'],
            'Hostname' => $id,
            'Env' => $env,
            'Labels' => ['talixio.instance' => $id, 'talixio.managed' => '1'],
            'Healthcheck' => ['Test' => ['CMD', 'curl', '-fsS', '-o', '/dev/null', 'http://127.0.0.1:' . self::WEB_PORT . '/sw.js'], 'Interval' => 30_000_000_000, 'Timeout' => 5_000_000_000, 'StartPeriod' => 20_000_000_000],
            'HostConfig' => [
                'Mounts' => [['Type' => 'volume', 'Source' => self::PREFIX . $id, 'Target' => '/data'],
                    ['Type' => 'volume', 'Source' => self::WHISPER, 'Target' => '/opt/whisper.cpp/models', 'ReadOnly' => true], // shared transcription models
                    ['Type' => 'volume', 'Source' => self::STORE, 'Target' => '/store', 'ReadOnly' => true]], // the store: what the admin approved
                'Memory' => (int)$i['memory_mb'] * 1048576,
                'MemoryReservation' => (int)min(512, (int)$i['memory_mb'] / 2) * 1048576,
                'NanoCpus' => (int)round((float)$i['cpus'] * 1e9),
                'PidsLimit' => 512,
                'ReadonlyRootfs' => true,
                'Tmpfs' => ['/tmp' => 'rw,nosuid,nodev,size=512m'],
                'CapDrop' => ['ALL'],
                'SecurityOpt' => $secOpt,
                'MaskedPaths' => [], 'ReadonlyPaths' => [], // = systempaths=unconfined: bubblewrap mounts its own /proc (removed below without the sandbox)
                'Privileged' => false,
                'RestartPolicy' => ['Name' => 'unless-stopped'],
                'LogConfig' => ['Type' => 'json-file', 'Config' => ['max-size' => '10m', 'max-file' => '3']],
                'NetworkMode' => self::PREFIX . 'i-' . $id,
            ],
        ];
        if (($set['whisper'] ?? null) === '') unset($spec['HostConfig']['Mounts'][1]); // transcription turned off in the admin page
        if (!empty($set['voice'])) $spec['HostConfig']['Mounts'][] = ['Type' => 'volume', 'Source' => FleetServices::PIPER, 'Target' => FleetServices::PIPER_DIR, 'ReadOnly' => true];
        $spec['HostConfig']['Mounts'] = array_values($spec['HostConfig']['Mounts']);
        if (!FleetCommons::is($i) && ($hosts = FleetInventory::hosts($set))) $spec['HostConfig']['ExtraHosts'] = $hosts;
        if (!$sandbox) unset($spec['HostConfig']['MaskedPaths'], $spec['HostConfig']['ReadonlyPaths']); // Docker's own lists
        $spec['Labels']['talixio.spec'] = substr(sha1(json_encode($spec, JSON_UNESCAPED_SLASHES)), 0, 16); // sync() remakes a container made from another spec
        return $spec;
    }

    /**
     * Remake every container made from another spec than this code's: an update moves the instances while the previous
     * agent's code still runs, so what the new code puts in a container (its linked assistants, say) appears only now.
     * @return string[] the instances made again
     */
    public function sync(?array $only = null): array
    {
        return $this->exclusive(function () use ($only) { // the agent's start and an update may both run it
        $s = $this->state(); $done = [];
        if (empty($s['secret_root']) && $s['instances']) $s = $this->mutate(function (array &$s) { $s['secret_root'] ??= bin2hex(random_bytes(32)); return $s; }); // once: each assistant gets its key (audit S22)
        foreach (array_keys($s['instances']) as $id) {
            if ($only !== null && !in_array($id, $only, true)) continue;
            [$code, $c] = $this->docker('GET', '/containers/' . $this->containerName($id) . '/json');
            if ($code !== 200 || !is_array($c)) continue; // not made yet, or Docker answers later: nothing to compare
            if (!$this->differs($id, $s, $c)) continue;
            $this->recreate($id); $done[] = $id;
        }
        return $done;
        });
    }

    /** Was this container made from another spec than the settings now give: a change waits for it to be made again. */
    private function differs(string $id, array $s, array $c): bool { return ($c['Config']['Labels']['talixio.spec'] ?? '') !== $this->spec($id, $s)['Labels']['talixio.spec']; }

    /** @var resource|null */
    private $lock = null;
    private int $lockDepth = 0;

    /**
     * Run $f alone among the processes that remake containers (the agent's start, an update, install-stack.sh):
     * two of them removing the same container at once fail ("removal ... already in progress"). Re-entrant.
     */
    private function exclusive(callable $f): mixed
    {
        if ($this->lockDepth === 0) {
            $this->lock = fopen("{$this->stateDir}/sync.lock", 'c') ?: null;
            if ($this->lock) flock($this->lock, LOCK_EX);
        }
        $this->lockDepth++;
        try { return $f(); } finally {
            if (--$this->lockDepth === 0 && $this->lock) { flock($this->lock, LOCK_UN); fclose($this->lock); $this->lock = null; }
        }
    }

    // ---------- Docker Engine API (unix socket) ----------

    /** @return array{0:int,1:mixed} status, decoded body (or raw string) */
    public function docker(string $method, string $path, ?array $body = null, array $query = [], int $timeout = 60, ?string $raw = null, array $headers = []): array
    {
        $ch = curl_init('http://docker/' . self::DOCKER_API . $path . ($query ? '?' . http_build_query($query) : '')); // raw: the Docker socket on this machine, not a request to anyone
        curl_setopt_array($ch, [CURLOPT_UNIX_SOCKET_PATH => $this->socket, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers)]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES));
        elseif ($raw !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $raw);
        $out = curl_exec($ch);
        if ($out === false) { $e = curl_error($ch); curl_close($ch); throw new \RuntimeException("Docker is not reachable: $e"); }
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $d = json_decode((string)$out, true);
        return [$code, $d ?? $out];
    }

    /** The decoded answer, or an exception saying what failed. */
    public function ok(array $r, string $what, array $okCodes = [200, 201, 204, 304]): mixed
    {
        [$code, $d] = $r;
        if (!in_array($code, $okCodes, true)) throw new \RuntimeException("$what: " . (is_array($d) ? ($d['message'] ?? json_encode($d)) : mb_substr((string)$d, 0, 300)) . " (HTTP $code)");
        return $d;
    }

    /** Run a command in a container; returns [exit code, output]. Only used with the fixed commands below. */
    public function exec(string $container, array $cmd, int $timeout = 300): array
    {
        $e = $this->ok($this->docker('POST', "/containers/$container/exec", ['Cmd' => $cmd, 'AttachStdout' => true, 'AttachStderr' => true]), 'exec');
        [, $raw] = $this->docker('POST', "/exec/{$e['Id']}/start", ['Detach' => false, 'Tty' => false], [], $timeout);
        $raw = is_string($raw) ? $raw : json_encode($raw);
        $out = ''; // multiplexed stream: 8-byte headers
        for ($p = 0; $p + 8 <= strlen($raw);) { $len = unpack('N', substr($raw, $p + 4, 4))[1]; $out .= substr($raw, $p + 8, $len); $p += 8 + $len; }
        $info = $this->ok($this->docker('GET', "/exec/{$e['Id']}/json"), 'exec');
        return [(int)($info['ExitCode'] ?? -1), $out];
    }

    /** The assistant's own command line, run in its container. @return array{0:int,1:string} */
    public function command(string $id, array $args, int $timeout = 30): array
    {
        return $this->exec($this->containerName($id), ['php', '/opt/talixio/bin/talixio', ...$args], $timeout);
    }

    /**
     * The sandbox check, run in an assistant's container (sandboxWorks; tests/fleet-smoke.sh runs the same in CI). 1.72.26: the
     * assistant's own check (Shell::probe), the real sandbox's command line, not a list of its own: the earlier one lacked the
     * /lib64 link, so /bin/true was not found and every assistant read "cannot start".
     */
    public const SANDBOX_PROBE = ['php', '/opt/talixio/bin/talixio', 'sandbox-check'];

    private function containerName(string $id): string { return self::PREFIX . $id; }

    private function ensureNetwork(string $name): void
    {
        [$code] = $this->docker('GET', "/networks/$name");
        if ($code === 404) $this->ok($this->docker('POST', '/networks/create', ['Name' => $name, 'Driver' => 'bridge', 'Labels' => ['talixio.managed' => '1']]), "network $name");
    }

    private function connect(string $network, string $container): void
    {
        [$code, $d] = $this->docker('POST', "/networks/$network/connect", ['Container' => $container]);
        if ($code >= 400 && !str_contains(is_array($d) ? ($d['message'] ?? '') : (string)$d, 'already exists')) throw new \RuntimeException("connect $container to $network: " . (is_array($d) ? ($d['message'] ?? '') : $d));
    }

    /** The assistants of these clients, and those linked to them: a link carries the names on both sides. @return string[] */
    public function peopleOf(array $clients): array
    {
        $s = $this->state(); $out = [];
        foreach ($s['instances'] as $id => $i) if (in_array($i['client'] ?? '', $clients, true)) array_push($out, (string)$id, ...self::group($s, (string)$id));
        return array_values(array_unique($out));
    }

    /** A volume under this identifier: someone's data. An answer that is neither yes nor no stops, rather than hand it over. */
    public function hasData(string $id): bool
    {
        $r = $this->docker('GET', '/volumes/' . self::PREFIX . $id);
        if ($r[0] === 404) return false;
        $this->ok($r, 'read the volumes');
        return true;
    }

    private function createAndStart(string $id, array $s, ?string $image = null): void
    {
        $name = $this->containerName($id);
        $this->ensureNetwork(self::PREFIX . 'i-' . $id);
        [$code] = $this->docker('GET', '/volumes/' . self::PREFIX . $id);
        if ($code === 404) $this->ok($this->docker('POST', '/volumes/create', ['Name' => self::PREFIX . $id, 'Labels' => ['talixio.instance' => $id]]), 'volume');
        [$code] = $this->docker('GET', '/volumes/' . self::STORE);
        if ($code === 404) $this->ok($this->docker('POST', '/volumes/create', ['Name' => self::STORE]), 'volume');
        $this->ok($this->docker('POST', '/containers/create', $this->spec($id, $s, $image), ['name' => $name]), "create $name");
        if (empty($s['instances'][$id]['suspended'])) $this->ok($this->docker('POST', "/containers/$name/start"), "start $name"); // suspended: made again by an update, still stopped
        $this->connect(self::PREFIX . 'i-' . $id, self::CADDY); // Caddy is the only other member of this network
    }

    private function removeContainer(string $id): void
    {
        $name = $this->containerName($id);
        $this->docker('POST', "/containers/$name/stop", null, ['t' => 15], 30);
        [$code, $d] = $this->docker('DELETE', "/containers/$name", null, ['force' => 'true']);
        if ($code === 409 && str_contains(is_array($d) ? (string)($d['message'] ?? '') : (string)$d, 'already in progress')) {
            // someone else (an older agent, a Docker restart) is removing it: wait until it is gone
            for ($t = 0; $t < 60; $t++) { if ($this->docker('GET', "/containers/$name/json")[0] === 404) return; usleep(500000); }
        }
        if ($code >= 400 && $code !== 404) throw new \RuntimeException("remove $name: " . (is_array($d) ? ($d['message'] ?? '') : $d));
    }

    // ---------- actions ----------

    /** A new person. Returns the first password (shown once). $given: what a client's file adds (FleetClient, checked there). */
    public function create(string $id, string $name = '', string $email = '', ?int $memoryMb = null, ?float $cpus = null, array $given = [], bool $keptData = false): array
    {
        if (!self::validId($id)) throw new \InvalidArgumentException('The identifier is 2 to 30 lower-case letters, digits or dashes, starting with a letter (not ' . implode(', ', array_slice(self::RESERVED, 0, 6)) . '…).');
        if (str_starts_with($id, FleetCommons::PREFIX) && !FleetCommons::is($given)) throw new \InvalidArgumentException('An identifier that starts with "' . FleetCommons::PREFIX . '" is that of a common library: choose another one.');
        $password = self::password();
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $old = $this->hasData($id);
        $s = $this->mutate(function (array &$s) use ($id, $name, $email, $memoryMb, $cpus, $hash, $given, $old, $keptData) {
            if (isset($s['instances'][$id])) throw new \InvalidArgumentException("\"$id\" already exists.");
            if ($old && !$keptData && !FleetKept::theirs($s, $id, $email, (string)($given['client'] ?? '')))
                throw new \InvalidArgumentException("The server still holds the data of a former \"$id\". Choose another identifier, or say that this is the same person.", self::KEPT_DATA);
            $s['secret_root'] ??= bin2hex(random_bytes(32));
            $s['instances'][$id] = $given + ['name' => mb_substr(trim($name), 0, 80), 'email' => mb_substr(trim($email), 0, 200), 'memory_mb' => $memoryMb ?? $s['settings']['memory_mb'],
                'cpus' => $cpus ?? $s['settings']['cpus'], 'created' => time(), 'password_hash' => $hash,
                'reset' => $old ? self::passwordReset($hash) : '', // data found again holds an older password: this one takes its place
                'timezone' => 'Europe/Paris', 'sandbox' => false, 'web_server' => 'php'];
            FleetKept::forget($s, $id);
            return $s;
        });
        try { $this->createAndStart($id, $s); }
        catch (\Throwable $e) {
            $this->mutate(function (array &$s) use ($id, $old) { if ($old) FleetKept::remember($s, $id); unset($s['instances'][$id]); });
            try { $this->removeContainer($id); if (!$old) $this->docker('DELETE', '/volumes/' . self::PREFIX . $id); } catch (\Throwable) {} // the reason told is the first one
            throw $e;
        }
        $this->reloadCaddy();
        return ['id' => $id, 'password' => $password, 'url' => $this->url($id)];
    }

    /** An existing install moved into an instance (its volume already holds the data). */
    public function adopt(string $id, string $name = ''): array
    {
        if (!self::validId($id)) throw new \InvalidArgumentException('invalid identifier');
        $s = $this->mutate(function (array &$s) use ($id, $name) {
            $s['secret_root'] ??= bin2hex(random_bytes(32));
            $s['instances'][$id] = ($s['instances'][$id] ?? []) + ['name' => $name, 'email' => '', 'memory_mb' => $s['settings']['memory_mb'], 'cpus' => $s['settings']['cpus'],
                'created' => time(), 'password_hash' => '', 'reset' => '', 'timezone' => 'Europe/Paris', 'sandbox' => false, 'web_server' => 'php'];
            return $s;
        });
        $this->removeContainer($id);
        $this->createAndStart($id, $s);
        $this->reloadCaddy();
        return ['id' => $id, 'url' => $this->url($id)];
    }

    /**
     * Bring an assistant from another server (Transfer): a new person, or a fresh copy over an existing one.
     * Its container is stopped, a one-off container of the same image pulls the copy into its volume, then it
     * starts again. The data brings its own password and settings.
     */
    public function transferIn(string $id, string $name, string $source, string $code, bool $final, callable $progress): void
    {
        if (!self::validId($id)) throw new \InvalidArgumentException('The identifier is 2 to 30 lower-case letters, digits or dashes, starting with a letter.');
        $s = $this->mutate(function (array &$s) use ($id, $name) {
            $s['secret_root'] ??= bin2hex(random_bytes(32));
            $s['instances'][$id] = ($s['instances'][$id] ?? []) + ['name' => mb_substr(trim($name), 0, 80), 'email' => '', 'memory_mb' => $s['settings']['memory_mb'], 'cpus' => $s['settings']['cpus'],
                'created' => time(), 'password_hash' => '', 'reset' => '', 'timezone' => 'Europe/Paris', 'sandbox' => false, 'web_server' => 'php'];
            return $s;
        });
        $progress('stopping', "Stopping {$id}…");
        $this->removeContainer($id);
        $this->ensureNetwork(self::PREFIX . 'i-' . $id);
        [$code0] = $this->docker('GET', '/volumes/' . self::PREFIX . $id);
        if ($code0 === 404) $this->ok($this->docker('POST', '/volumes/create', ['Name' => self::PREFIX . $id, 'Labels' => ['talixio.instance' => $id]]), 'volume');
        $job = self::PREFIX . 'transfer-' . $id;
        $this->docker('DELETE', "/containers/$job", null, ['force' => 'true']);
        $cmd = ['transfer-pull', $source, $code, '--url', rtrim($this->url($id), '/')];
        if ($final) $cmd[] = '--final';
        $this->ok($this->docker('POST', '/containers/create', ['Image' => $s['image']['current'], 'Cmd' => $cmd, 'Labels' => ['talixio.managed' => '1'],
            'HostConfig' => ['Mounts' => [['Type' => 'volume', 'Source' => self::PREFIX . $id, 'Target' => '/data']], 'NetworkMode' => self::PREFIX . 'i-' . $id,
                'ReadonlyRootfs' => true, 'Tmpfs' => ['/tmp' => 'rw,nosuid,nodev,size=256m'], 'CapDrop' => ['ALL'], 'SecurityOpt' => ['no-new-privileges'],
                'Memory' => 512 * 1048576, 'PidsLimit' => 64]], ['name' => $job]), 'create the transfer');
        $this->ok($this->docker('POST', "/containers/$job/start"), 'start the transfer');
        $progress('copying', "Copying from {$source}…");
        $log = ''; $exit = null; $shown = '';
        for ($t = 0; $t < 6 * 3600; $t += 5) {
            [, $c] = $this->docker('GET', "/containers/$job/json");
            [, $raw] = $this->docker('GET', "/containers/$job/logs", null, ['stdout' => 1, 'stderr' => 1]);
            $log = self::demux(is_string($raw) ? $raw : '');
            $lines = array_values(array_filter(array_map('trim', explode("\n", $log))));
            if ($lines && end($lines) !== $shown) $progress('copying', $shown = end($lines));
            if (($c['State']['Status'] ?? '') === 'exited') { $exit = (int)$c['State']['ExitCode']; break; }
            sleep(5);
        }
        $this->docker('DELETE', "/containers/$job", null, ['force' => 'true']);
        $lines = array_values(array_filter(array_map('trim', explode("\n", $log))));
        $last = $lines ? end($lines) : '';
        if ($exit !== 0) {
            $this->createAndStart($id, $this->state()); // what was there before starts again (unchanged when the copy failed)
            throw new \RuntimeException($exit === null ? 'The copy took more than 6 hours: stopped.' : 'The copy failed: ' . $last);
        }
        $progress('starting', "Starting {$id}…");
        $this->createAndStart($id, $this->state());
        $this->reloadCaddy();
        if (!$this->waitHealthy($id, 120)) throw new \RuntimeException("$id does not start after the copy: see its logs (docker logs talixio-$id). The data before the copy is in its volume, in .previous-*.");
        $progress('done', $last . ' Address: ' . $this->url($id));
    }

    /** Docker's multiplexed log stream (8-byte headers) as text. */
    public static function demux(string $raw): string
    {
        $out = '';
        for ($p = 0; $p + 8 <= strlen($raw);) { $len = unpack('N', substr($raw, $p + 4, 4))[1]; $out .= substr($raw, $p + 8, $len); $p += 8 + $len; }
        return $out;
    }

    public function start(string $id): void { if (!empty($this->need($id)['suspended'])) { $this->suspend($id, false); return; } $this->ok($this->docker('POST', '/containers/' . $this->containerName($id) . '/start'), 'start'); }
    public function stop(string $id): void { $this->need($id); $this->ok($this->docker('POST', '/containers/' . $this->containerName($id) . '/stop', null, ['t' => 15], 30), 'stop'); }
    public function restart(string $id): void
    {
        if (!empty($this->need($id)['suspended'])) throw new \RuntimeException('This access is suspended: reopen it first.'); // Docker would start its container again
        $this->ok($this->docker('POST', '/containers/' . $this->containerName($id) . '/restart', null, ['t' => 15], 40), 'restart');
    }

    /**
     * 1.248.0: an access closed, or open again, with nothing deleted: its container is stopped and stays so through the updates
     * (createAndStart), and its address says so instead of failing (caddyfile).
     */
    public function suspend(string $id, bool $on): void
    {
        $this->mutate(function (array &$s) use ($id, $on) { self::has($s, $id); $s['instances'][$id]['suspended'] = $on; });
        $this->tellCommons();
        $c = '/containers/' . $this->containerName($id);
        if ($on) $this->ok($this->docker('POST', "$c/stop", null, ['t' => 15], 30), 'stop'); else $this->ok($this->docker('POST', "$c/start"), 'start');
        $this->reloadCaddy();
    }

    /** The firm's common library told at once that someone left or came back; one that does not hear is told at the next turn of the clock. */
    private function tellCommons(): void { (new FleetCommons($this, $this->stateDir))->tick(); }

    /** One assistant's own fields in fleet.json, when they change nothing of its container. */
    public function note(string $id, array $fields): void
    {
        $this->mutate(function (array &$s) use ($id, $fields) { self::has($s, $id); $s['instances'][$id] = $fields + $s['instances'][$id]; });
    }

    /** The clients as the admin page shows them: their name, their places, what their contract gives each person (never the logo's bytes). */
    public static function publicClients(array $s): array
    {
        return array_map(fn(array $c) => ['name' => $c['name'] ?? '', 'seats' => (int)($c['seats'] ?? 0), 'offer' => array_intersect_key($c['offer'] ?? [], array_flip(['trade', 'ai_monthly', 'without', 'rules', 'ai_pack'])),
            'rules' => (object)($c['rules'] ?? []), 'ai' => isset($c['ai']) ? FleetAi::label($c['ai']) : '', 'law' => !empty($c['law'])], $s['clients'] ?? []);
    }

    /** An email of the server itself (the access links of FleetColleagues). Its settings: talixio-assistant mail, or fleetctl.php mail. */
    public function mail(string $to, string $subject, string $markdown, string $html): void
    {
        $m = $this->state()['settings']['mail'];
        if (!self::mailOn($m)) throw new \RuntimeException('The server has no mail account.');
        (new Smtp($m['host'], (int)$m['port'], $m['security'], $m['user'], $m['password']))->send($m['from'], $to, $subject, $markdown, [], [], $html);
    }

    public static function mailOn(array $m): bool { return ($m['host'] ?? '') !== '' && ($m['from'] ?? '') !== ''; }

    /** The mail account, checked. An empty password keeps the one there, on the same server only: it is not sent to another. */
    private static function mailSettings(array $d, array $was): array
    {
        $m = ['host' => strtolower(trim((string)($d['host'] ?? ''))), 'port' => (int)($d['port'] ?? 465), 'security' => (string)($d['security'] ?? 'auto'),
            'user' => trim((string)($d['user'] ?? '')), 'password' => (string)($d['password'] ?? ''), 'from' => trim((string)($d['from'] ?? ''))];
        if ($m['host'] === '') return [];
        if (!preg_match('/^[a-z0-9]([a-z0-9.-]{0,198}[a-z0-9])?$/D', $m['host'])) throw new \InvalidArgumentException('The mail server looks like smtp.example.com.');
        if ($m['port'] < 1 || $m['port'] > 65535) throw new \InvalidArgumentException('The mail server\'s port is a number such as 465 or 587.');
        if (!in_array($m['security'], ['auto', 'tls', 'starttls'], true)) throw new \InvalidArgumentException('The mail server\'s security is auto, tls or starttls.');
        if (!filter_var(Smtp::address($m['from']), FILTER_VALIDATE_EMAIL) || preg_match('/[\x00-\x1f\x7f]/', $m['from'] . $m['user'] . $m['password'])) throw new \InvalidArgumentException('Give the address the server writes from.');
        if ($m['password'] === '' && $m['host'] === ($was['host'] ?? '') && $m['user'] === ($was['user'] ?? '')) $m['password'] = (string)($was['password'] ?? '');
        return $m;
    }

    /** Same data, container made again (new image, new limits, new settings). */
    public function recreate(string $id, ?string $image = null): void
    {
        $this->exclusive(function () use ($id, $image) {
            $this->need($id);
            $this->removeContainer($id);
            $this->createAndStart($id, $this->state(), $image);
        });
    }

    public function setLimits(string $id, int $memoryMb, float $cpus): void
    {
        $this->mutate(function (array &$s) use ($id, $memoryMb, $cpus) {
            self::has($s, $id);
            $s['instances'][$id]['memory_mb'] = max(256, min(16384, $memoryMb));
            $s['instances'][$id]['cpus'] = max(0.25, min(16.0, round($cpus, 2)));
        });
        $this->recreate($id);
    }

    /**
     * The sandbox of one assistant on or off (1.70.0). Stored only: it applies when its container is made again (Rebuild the
     * container, or the next update), so a running assistant is not cut off by a click.
     */
    public function setSandbox(string $id, bool $on): void
    {
        $this->mutate(function (array &$s) use ($id, $on) { self::has($s, $id); $s['instances'][$id]['sandbox'] = $on; });
    }

    /**
     * The web server of one assistant: php (php -S) or frankenphp (1.72.9). Stored only, like the sandbox: it applies when
     * its container is made again. The assistant itself cannot change it (it is in the container's environment).
     */
    public function setWebServer(string $id, string $server): void
    {
        if (!in_array($server, ['php', 'frankenphp'], true)) throw new \RuntimeException('The web server is php or frankenphp.');
        $this->mutate(function (array &$s) use ($id, $server) { self::has($s, $id); $s['instances'][$id]['web_server'] = $server; });
    }

    /**
     * What this assistant is given (1.244.0): the profession it starts with (Trade, '' = none) and the AI allowance in dollars a
     * month (0 = none: the person brings their own AI, or spends without a limit of yours). Stored only, like the web server.
     * $without: the features their offer leaves out (1.246.0, Trade::withheld); null leaves the list as it is.
     */
    public function setOffer(string $id, string $trade, float $aiMonthly, ?array $without = null): void
    {
        if ($without !== null) $without = Trade::withholdable($without);
        if ($trade !== '' && Trade::known($trade) === '') throw new \RuntimeException('Unknown profession.');
        if (!is_finite($aiMonthly) || $aiMonthly < 0 || $aiMonthly > 100000) throw new \RuntimeException('The allowance is an amount in dollars a month (0 = none).');
        $this->mutate(function (array &$s) use ($id, $trade, $aiMonthly, $without) {
            self::has($s, $id);
            $s['instances'][$id]['trade'] = $trade;
            $s['instances'][$id]['ai_monthly'] = round($aiMonthly, 2);
            if ($without !== null) $s['instances'][$id]['without'] = $without;
        });
    }

    /** 1.257.0: what is decided for this person, and the AI they are given (FleetRules, FleetAi). At once, as every rule. */
    public function setRules(string $id, array $rules, string $pack): void
    {
        $rules = HouseRules::check($rules);
        $this->mutate(function (array &$s) use ($id, $rules, $pack) {
            self::has($s, $id);
            $s['instances'][$id]['ai_pack'] = FleetAi::known($s, $pack);
            $s['instances'][$id]['rules'] = $rules;
        });
        $this->recreate($id);
    }

    /** What a firm decides for its people (its manager, or the administrator): 'rules', 'ai' or 'law', checked; an empty one is none. */
    public function setHouse(string $client, string $what, array $value): void
    {
        $this->mutate(function (array &$s) use ($client, $what, $value) {
            $c = $s['clients'][$client] ?? throw new \InvalidArgumentException("no client $client");
            $new = match ($what) {
                'rules' => HouseRules::check($value),
                'ai' => $value ? FleetAi::check($value, $c['ai'] ?? []) : [],
                'law' => FleetRules::checkLaw($value, $c['law'] ?? []),
                default => throw new \InvalidArgumentException('rules, ai or law'),
            };
            if ($what === 'ai' && $new) FleetAi::allowed($s, $new);
            if ($new) $s['clients'][$client][$what] = $new; else unset($s['clients'][$client][$what]);
        });
        $this->sync($this->peopleOf([$client]));
    }

    /** One of the AI packs of this server, made, changed, or removed ($pack null). Those who have it are made again. */
    public function setAiPack(string $id, ?array $pack): void
    {
        $this->mutate(function (array &$s) use ($id, $pack) { $s['settings']['ai_packs'] = FleetAi::withPack($s, $id, $pack); });
        $this->sync(array_map('strval', array_keys(array_filter($this->state()['instances'], fn($i) => ($i['ai_pack'] ?? '') === $id))));
    }

    /** How this person signs in (1.249.0, FleetSignin::rules). It applies at once: a security rule does not wait for the next update. */
    public function setSignin(string $id, array $rules): void
    {
        $rules = FleetSignin::rules($rules);
        $this->mutate(function (array &$s) use ($id, $rules) { self::has($s, $id); $s['instances'][$id]['signin'] = $rules; });
        $this->recreate($id);
    }

    /**
     * 1.246.0: what a client's file declares for one person (FleetClient, which checked it), written in one go. sync() then makes
     * the containers again. The person must be of this client: a file never takes over someone else's assistant.
     * @return string[] the fields that changed
     */
    public function declared(string $client, string $id, array $fields): array
    {
        return $this->mutate(function (array &$s) use ($client, $id, $fields) {
            self::has($s, $id);
            if (($s['instances'][$id]['client'] ?? '') !== $client) throw new \InvalidArgumentException("\"$id\" already exists and does not come from the file of \"$client\": choose another identifier.");
            $changed = [];
            foreach ($fields as $k => $v) if (($s['instances'][$id][$k] ?? (is_array($v) ? [] : (is_string($v) ? '' : 0))) != $v) { $s['instances'][$id][$k] = $v; $changed[] = $k; }
            return $changed;
        });
    }

    /** What fleet.json says, read safely: anything but frankenphp (missing, old, unknown) is php. */
    private static function webServer(array $i): string
    {
        return ($i['web_server'] ?? 'php') === 'frankenphp' ? 'frankenphp' : 'php';
    }

    /** A new name or email; its container and its linked assistants' are made again (they carry the name). */
    public function rename(string $id, string $name, string $email): void
    {
        $name = mb_substr(trim($name), 0, 80); $email = mb_substr(trim($email), 0, 200);
        [$i, $s] = $this->mutate(function (array &$s) use ($id, $name, $email) {
            self::has($s, $id);
            $i = $s['instances'][$id];
            $s['instances'][$id]['name'] = $name; $s['instances'][$id]['email'] = $email;
            return [$i, $s];
        });
        if (($i['name'] ?? '') === $name) { if (($i['email'] ?? '') !== $email && !empty($i['signin']['email_code'])) $this->recreate($id); return; } // the email is for the admin page, and the sign-in codes
        foreach ([$id, ...self::group($s, $id)] as $x) $this->recreate($x);
    }

    /** What the assistant applies once at its next start (Cli, boot). */
    private static function passwordReset(string $hash): string { return bin2hex(random_bytes(6)) . ':password:' . $hash; }

    /** Forgotten password: a new one (shown once); every device signs in again. */
    public function resetPassword(string $id): string
    {
        $password = self::password();
        $reset = self::passwordReset(password_hash($password, PASSWORD_DEFAULT));
        $this->mutate(function (array &$s) use ($id, $reset) { self::has($s, $id); $s['instances'][$id] = ['reset' => $reset, 'welcome' => ''] + $s['instances'][$id]; }); // given by hand: no first link after that
        $this->recreate($id);
        return $password;
    }

    /** Lost phone: two-step sign-in off (the person turns it on again). */
    public function resetTotp(string $id): void
    {
        $reset = bin2hex(random_bytes(6)) . ':totp';
        $this->mutate(function (array &$s) use ($id, $reset) { self::has($s, $id); $s['instances'][$id]['reset'] = $reset; });
        $this->recreate($id);
    }

    /** The key an instance checks its sign-in links with; a new generation (a link removed) makes the old links useless. */
    /** The key that seals an assistant's secrets: its own, made from the agent's secret_root (keep fleet.json in the backups). */
    public static function secretKey(array $s, string $id): string
    {
        return hash_hmac('sha256', "secrets:$id", (string)$s['secret_root']);
    }

    public static function ssoKey(array $s, string $id): string
    {
        return hash_hmac('sha256', "sso:$id:" . (int)($s['instances'][$id]['sso_gen'] ?? 0), (string)$s['sso_key']);
    }

    /** The assistants $id opens: those linked to it, and the ones linked to them (a person's work, private… assistants, linked in any order). */
    public static function group(array $s, string $id): array
    {
        $seen = [$id => true]; $todo = [$id];
        while ($todo) foreach ($s['instances'][array_shift($todo)]['links'] ?? [] as $to)
            if (!isset($seen[$to]) && isset($s['instances'][$to])) { $seen[$to] = true; $todo[] = $to; }
        unset($seen[$id]);
        return array_map('strval', array_keys($seen));
    }

    /**
     * The other assistants this one opens without signing in again (the same person's work and private assistants, say).
     * Links go both ways, and through the others (group): A–B and B–C let A open C. Every assistant whose group changes is
     * made again so it reads it; one that loses a link gets a new key, so a link made before cannot open it any more.
     */
    public function setLinks(string $id, array $ids): array
    {
        $ids = array_values(array_unique(array_map('strval', $ids)));
        $redo = $this->mutate(function (array &$s) use ($id, $ids) {
        self::has($s, $id);
        foreach ($ids as $to) {
            if ($to === $id) throw new \InvalidArgumentException('an assistant cannot link to itself');
            if (!isset($s['instances'][$to]) || FleetCommons::is($s['instances'][$to])) throw new \InvalidArgumentException("no instance $to");
        }
        $s['sso_key'] ??= bin2hex(random_bytes(32));
        $before = $s['instances'][$id]['links'] ?? [];
        $added = array_values(array_diff($ids, $before)); $removed = array_values(array_diff($before, $ids));
        if (!$added && !$removed) return [];
        $old = $s;
        $s['instances'][$id]['links'] = $ids;
        foreach ($added as $to) $s['instances'][$to]['links'] = array_values(array_unique([...($s['instances'][$to]['links'] ?? []), $id]));
        foreach ($removed as $to) $s['instances'][$to]['links'] = array_values(array_diff($s['instances'][$to]['links'] ?? [], [$id]));
        $redo = [];
        foreach ([$id, ...$added, ...$removed] as $x) array_push($redo, $x, ...self::group($old, $x), ...self::group($s, $x));
        if ($removed) foreach ([$id, ...$removed] as $x) $s['instances'][$x]['sso_gen'] = (int)($s['instances'][$x]['sso_gen'] ?? 0) + 1; // both sides get a new key
        return $redo;
        });
        foreach (array_unique($redo) as $x) $this->recreate($x);
        return $ids;
    }

    /** $deleteData: also the volume (the person's database, library, memory) — not reversible. */
    public function remove(string $id, bool $deleteData = false): void
    {
        $this->need($id);
        $this->removeContainer($id);
        $net = self::PREFIX . 'i-' . $id;
        $this->docker('POST', "/networks/$net/disconnect", ['Container' => self::CADDY, 'Force' => true]);
        $this->docker('DELETE', "/networks/$net");
        if ($deleteData) $this->docker('DELETE', '/volumes/' . self::PREFIX . $id);
        $this->mutate(function (array &$s) use ($id, $deleteData) {
            if ($deleteData) FleetKept::forget($s, $id); else FleetKept::remember($s, $id);
            unset($s['instances'][$id]);
            foreach ($s['instances'] as $x => $i) if (in_array($id, $i['links'] ?? [], true)) $s['instances'][$x]['links'] = array_values(array_diff($i['links'], [$id])); // recreated when next changed
        });
        $this->tellCommons();
        $this->reloadCaddy();
    }

    /** The end of an instance's log (errors, warnings, what it logs), without the request noise of php -S unless $all. */
    public function logs(string $id, bool $all = false): string
    {
        $this->need($id);
        [$code, $raw] = $this->docker('GET', '/containers/' . $this->containerName($id) . '/logs', null, ['stdout' => 'true', 'stderr' => 'true', 'tail' => $all ? '500' : '5000', 'timestamps' => 'true'], 20);
        if ($code !== 200 || !is_string($raw)) throw new \RuntimeException("logs: HTTP $code");
        $lines = explode("\n", rtrim(self::demux($raw)));
        if (!$all) $lines = self::quiet($lines);
        $lines = array_map(fn($l) => preg_replace('/^(\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d)\.\d+Z/', '$1Z', $l), array_slice(array_values($lines), -300));
        return implode("\n", $lines);
    }

    /** The log without the web server's request noise. php -S writes Accepted/Closing and one line per request: only failed
     *  requests are kept. FrankenPHP writes no line per request (deploy/frankenphp/Caddyfile: no access log, warnings and up),
     *  so its lines are all kept. */
    public static function quiet(array $lines): array
    {
        return array_values(array_filter($lines, fn($l) => !preg_match('/\]\s\S+:\d+ (Accepted|Closing)$|\]\s\S+:\d+ \[[23]\d\d\]: /', $l)));
    }

    public function doctor(string $id): string { $this->need($id); return $this->command($id, ['doctor'], 120)[1]; }
    public function backup(string $id): string { $this->need($id); [$code, $out] = $this->command($id, ['backup'], 900); if ($code) throw new \RuntimeException(trim($out)); return trim($out); }

    /** What the admin page shows: the people's assistants, and apart the common libraries of the clients, which are nobody's. */
    public function shown(): array
    {
        $all = $this->list();
        return ['instances' => array_values(array_filter($all, fn($r) => !$r['library'])), 'libraries' => array_values(array_filter($all, fn($r) => $r['library']))];
    }

    /** Every instance with its container state, memory and last activity (the last line it logged). */
    public function list(): array
    {
        $s = $this->state(); $out = [];
        foreach ($s['instances'] as $id => $i) {
            $row = ['id' => $id, 'name' => $i['name'], 'email' => $i['email'], 'memory_mb' => $i['memory_mb'], 'cpus' => $i['cpus'], 'created' => $i['created'], 'library' => FleetCommons::is($i), 'url' => FleetCommons::is($i) ? '' : $this->url($id, $s), 'links' => $i['links'] ?? [], 'sandbox' => !empty($i['sandbox']), 'sandbox_running' => null, 'sandbox_works' => null, 'sandbox_error' => null, 'sandbox_apparmor' => false,
                'web_server' => self::webServer($i), 'web_server_running' => null, 'trade' => $i['trade'] ?? '', 'ai_monthly' => (float)($i['ai_monthly'] ?? 0), 'without' => $i['without'] ?? [], 'client' => $i['client'] ?? '',
                'signin' => (object)($i['signin'] ?? []), 'signin_missing' => FleetSignin::missing($s, $id), 'rules' => (object)($i['rules'] ?? []), 'rules_missing' => FleetRules::missing($s, $id), 'ai_pack' => $i['ai_pack'] ?? '', 'manager' => !empty($i['manager']), 'suspended' => !empty($i['suspended']), 'added' => !empty($i['added']), 'waiting' => false, 'state' => 'missing', 'health' => '', 'image' => '', 'mem_used_mb' => null, 'last_activity' => null, 'version' => null];
            [$code, $c] = $this->docker('GET', '/containers/' . $this->containerName($id) . '/json');
            if ($code === 200) {
                $row['state'] = $c['State']['Status'] ?? '?';
                $row['health'] = $c['State']['Health']['Status'] ?? '';
                $row['image'] = $c['Config']['Image'] ?? '';
                $row['waiting'] = $this->differs($id, $s, $c);
                $row['sandbox_running'] = in_array('apparmor=unconfined', (array)($c['HostConfig']['SecurityOpt'] ?? []), true); // what the container has now
                $row['web_server_running'] = in_array('TALIXIO_WEB_SERVER=frankenphp', (array)($c['Config']['Env'] ?? []), true) ? 'frankenphp' : 'php';
                $row['started'] = $c['State']['StartedAt'] ?? null;
                $row += self::healthOf($c);
                if ($row['state'] === 'running' && $row['sandbox_running']) {
                    [$row['sandbox_works'], $row['sandbox_error']] = $this->sandboxWorks($id, (string)($c['State']['StartedAt'] ?? ''));
                    $row['sandbox_apparmor'] = $row['sandbox_works'] === false && self::hostRestrictsUserNs(); // only then is install-stack.sh the fix
                }
                if ($row['state'] === 'running') {
                    [, $st] = $this->docker('GET', '/containers/' . $this->containerName($id) . '/stats', null, ['stream' => 'false', 'one-shot' => 'true'], 10);
                    if (is_array($st) && isset($st['memory_stats']['usage'])) $row['mem_used_mb'] = (int)round(($st['memory_stats']['usage'] - ($st['memory_stats']['stats']['inactive_file'] ?? 0)) / 1048576);
                    $row['last_activity'] = $this->lastVisit($id);
                }
            }
            $out[] = $row;
        }
        return $out;
    }

    /**
     * Whether bubblewrap can make its sandbox in this assistant's container (1.72.23): a host that restricts unprivileged user
     * namespaces (Ubuntu 24.04 and later) refuses it without the AppArmor profile install-stack.sh installs. Tried once per
     * start of the container (the answer is kept with its start time); null when it cannot be told (no bubblewrap in the image,
     * Docker not answering). With it, bubblewrap's own message when it fails (1.72.25).
     */
    private function sandboxWorks(string $id, string $started): array
    {
        $file = "$this->stateDir/sandbox-probe.json";
        $seen = json_decode((string)@file_get_contents($file), true) ?: [];
        if ($started !== '' && ($seen[$id]['started'] ?? null) === $started && array_key_exists('error', $seen[$id])) return [$seen[$id]['works'], $seen[$id]['error']];
        try {
            [$code, $out] = $this->exec($this->containerName($id), self::SANDBOX_PROBE, 20);
        } catch (\Throwable) { return [null, null]; }
        $works = match ($code) { 0 => true, 1 => false, default => null }; // 3: cannot be told; 126/127: an image without the check
        $error = $works === false ? (mb_substr(trim((string)$out), 0, 300) ?: "exit $code") : null; // bubblewrap's own words, for the admin
        $seen[$id] = ['started' => $started, 'works' => $works, 'error' => $error];
        try { JsonFile::write($file, $seen); } catch (\Throwable) {} // only a cache: tried again next time
        return [$works, $error];
    }

    /** The kernel setting Ubuntu 24.04 and later use to refuse user namespaces to programs without an AppArmor profile. */
    public static string $userNsRestrictFile = '/proc/sys/kernel/apparmor_restrict_unprivileged_userns';

    /** Whether this host restricts user namespaces (the setting is the kernel's, so a container reads the host's). */
    private static function hostRestrictsUserNs(): bool { return trim((string)@file_get_contents(self::$userNsRestrictFile)) === '1'; }

    /** When the person last used their assistant: the last request that came through Caddy (not the health checks). */
    private function lastVisit(string $id): ?int
    {
        [, $log] = $this->docker('GET', '/containers/' . $this->containerName($id) . '/logs', null, ['stdout' => 'true', 'stderr' => 'true', 'tail' => '3000', 'timestamps' => 'true'], 10); // health checks fill the log: about 12 hours
        if (!is_string($log)) return null;
        $last = null;
        foreach (explode("\n", $log) as $line) {
            if (preg_match('/(\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d)\S*\s.*\]\s(\S+):\d+ Accepted/', $line, $m) && !str_starts_with($m[2], '127.')) $last = strtotime($m[1] . 'Z');
        }
        return $last;
    }

    /** Server memory and disk, for the overview. */
    public function server(): array
    {
        $mem = [];
        foreach (@file('/proc/meminfo') ?: [] as $l) if (preg_match('/^(MemTotal|MemAvailable|SwapTotal|SwapFree):\s+(\d+)/', $l, $m)) $mem[$m[1]] = (int)round($m[2] / 1024);
        [, $df] = $this->docker('GET', '/system/df', null, [], 60);
        $vol = []; $volTotal = 0;
        foreach ((is_array($df) ? ($df['Volumes'] ?? []) : []) as $v) {
            $mb = (int)round(max(0, $v['UsageData']['Size'] ?? 0) / 1048576);
            $volTotal += $mb;
            if (str_starts_with($v['Name'], self::PREFIX)) $vol[substr($v['Name'], strlen(self::PREFIX))] = $mb;
        }
        $cache = 0; foreach ((is_array($df) ? ($df['BuildCache'] ?? []) : []) as $b) $cache += (int)($b['Size'] ?? 0);
        $disk = @disk_total_space('/') ? ['total_gb' => round(disk_total_space('/') / 1e9, 1), 'free_gb' => round(disk_free_space('/') / 1e9, 1),
            'images_gb' => round((int)(is_array($df) ? ($df['LayersSize'] ?? 0) : 0) / 1e9, 1), 'volumes_gb' => round($volTotal / 1000, 1), 'cache_gb' => round($cache / 1e9, 1),
            'cleanable_gb' => round($this->cleanable(is_array($df) ? $df : []) / 1e9, 1), 'low' => self::diskFree() < self::DISK_LOW] : null;
        [, $info] = $this->docker('GET', '/info');
        $model = ''; foreach (@file('/proc/cpuinfo') ?: [] as $l) if (preg_match('/^model name\s*:\s*(.+)$/', $l, $m)) { $model = trim($m[1]); break; }
        $load = array_map('floatval', array_slice(explode(' ', (string)@file_get_contents('/proc/loadavg')), 0, 3));
        $cpu = ['cores' => (int)(is_array($info) ? ($info['NCPU'] ?? 0) : 0) ?: (int)trim((string)shell_exec('nproc')), 'model' => $model, 'load' => $load, 'busy_pct' => self::cpuBusy()];
        $host = ['os' => is_array($info) ? (string)($info['OperatingSystem'] ?? '') : '', 'kernel' => is_array($info) ? (string)($info['KernelVersion'] ?? '') : '',
            'docker' => is_array($info) ? (string)($info['ServerVersion'] ?? '') : '', 'uptime_s' => (int)(float)@file_get_contents('/proc/uptime')];
        $out = ['memory_mb' => $mem, 'volumes_mb' => $vol, 'disk' => $disk, 'cpu' => $cpu, 'host' => $host, 'image' => $this->state()['image'], 'ollama_models' => $this->ollamaModels(), 'git_branch' => getenv('TALIXIO_GIT_BRANCH') ?: 'main', 'services' => $this->services(), 'optional' => (new FleetServices($this))->rows()];
        $out['sizing'] = self::sizing($out, $this->state());
        return $out;
    }

    /** Restarts, out-of-memory stops and the last health checks of a container (from its inspect data). */
    public static function healthOf(array $c): array
    {
        $log = $c['State']['Health']['Log'] ?? [];
        $last = $log ? end($log) : null;
        $at = fn(string $ts) => preg_match('/^(.+?)(?:\.(\d+))?(Z|[+-]\d\d:\d\d)$/', $ts, $m) ? strtotime($m[1] . $m[3]) + (float)('0.' . ($m[2] ?: '0')) : null; // Docker: nanoseconds
        $ms = fn(?array $l) => $l && !empty($l['Start']) && !empty($l['End']) && ($a = $at($l['Start'])) !== null && ($b = $at($l['End'])) !== null ? (int)round(($b - $a) * 1000) : null;
        $times = array_values(array_filter(array_map($ms, $log), fn($v) => $v !== null));
        return ['restarts' => (int)($c['RestartCount'] ?? 0), 'oom' => !empty($c['State']['OOMKilled']), 'failing' => (int)($c['State']['Health']['FailingStreak'] ?? 0),
            'check_ms' => $times ? (int)round(array_sum($times) / count($times)) : null,
            'check_error' => $last && (int)($last['ExitCode'] ?? 0) !== 0 ? mb_substr(trim((string)($last['Output'] ?? '')), 0, 200) : ''];
    }

    /** The shared containers: running, healthy, answering (and in how long), restarts, memory. */
    public function services(): array
    {
        $probe = function (string $url): array {
            $t = microtime(true); [$code, , $err] = Http::raw($url, [CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3]);
            return ['answers' => $code > 0 && $code < 500, 'http' => $code, 'ms' => (int)round((microtime(true) - $t) * 1000), 'error' => $code ? '' : $err];
        };
        $list = [
            'caddy' => ['role' => 'HTTPS and addresses', 'probe' => 'http://' . self::CADDY . ':80/'],
            'ollama' => ['role' => 'Search by meaning (shared)', 'probe' => 'http://' . self::CADDY . ':' . self::OLLAMA_PORT . '/api/version'],
            ...(self::collaboraOn($set = $this->state()['settings']) ? ['collabora' => ['role' => 'Documents edited in the browser', 'probe' => 'http://' . self::CADDY . ':' . self::COLLABORA_PORT . '/collabora/hosting/discovery']] : []),
            ...(self::modelsOn($set) ? ['models' => ['role' => 'Forecasts', 'probe' => 'http://' . self::CADDY . ':' . self::MODELS_PORT . '/health']] : []),
            'agent' => ['role' => 'Runs the admin page\'s actions', 'probe' => null],
            'admin' => ['role' => 'This admin page', 'probe' => 'http://talixio-admin:' . self::WEB_PORT . '/icon.svg'],
        ];
        $out = [];
        foreach ($list as $name => $d) {
            [$code, $c] = $this->docker('GET', "/containers/talixio-$name/json", null, [], 10);
            $row = ['name' => $name, 'role' => $d['role'], 'state' => $code === 200 ? ($c['State']['Status'] ?? '?') : 'missing', 'health' => $code === 200 ? ($c['State']['Health']['Status'] ?? '') : '',
                'mem_used_mb' => null, 'mem_limit_mb' => $code === 200 ? (int)round(($c['HostConfig']['Memory'] ?? 0) / 1048576) : 0];
            if ($code === 200) {
                $row += self::healthOf($c);
                if ($row['state'] === 'running') {
                    [, $st] = $this->docker('GET', "/containers/talixio-$name/stats", null, ['stream' => 'false', 'one-shot' => 'true'], 10);
                    if (is_array($st) && isset($st['memory_stats']['usage'])) $row['mem_used_mb'] = (int)round(($st['memory_stats']['usage'] - ($st['memory_stats']['stats']['inactive_file'] ?? 0)) / 1048576);
                }
            }
            if ($name === 'ollama' && empty($this->state()['settings']['ollama'])) $row['disabled'] = true; // turned off on purpose
            if ($name === 'agent') $row += ['answers' => true, 'ms' => 0, 'http' => 200]; // it is answering this very request
            elseif ($d['probe'] && $row['state'] === 'running') $row += $probe($d['probe']);
            $out[] = $row;
        }
        return $out;
    }

    /** Share of the processors in use over a short moment (whole machine), 0-100. */
    private static function cpuBusy(): ?int
    {
        $read = function () { $f = explode(' ', preg_replace('/\s+/', ' ', trim(strtok((string)@file_get_contents('/proc/stat'), "\n")))); array_shift($f); $f = array_map('intval', $f); return [array_sum($f), ($f[3] ?? 0) + ($f[4] ?? 0)]; };
        [$t1, $i1] = $read(); usleep(300_000); [$t2, $i2] = $read();
        return $t2 > $t1 ? (int)round(100 * (1 - ($i2 - $i1) / ($t2 - $t1))) : null;
    }

    /** Is the server big enough? What the limits promise against what the machine has, and what it shows now. */
    public static function sizing(array $srv, array $state): array
    {
        $people = $state['instances'] ?? []; $set = $state['settings'] ?? [];
        $stack = 256 + 128 + 256 + (!empty($set['ollama']) ? 1536 : 0) + (self::collaboraOn($set) ? 2048 : 0) + (self::modelsOn($set) ? 2048 : 0); // agent, admin, Caddy, Ollama, Collabora, forecasts (their limits in compose.yml)
        $os = 1024;                                                        // the system and Docker itself
        $promised = array_sum(array_map(fn($i) => (int)$i['memory_mb'], $people)) + $stack;
        $total = (int)($srv['memory_mb']['MemTotal'] ?? 0); $avail = (int)($srv['memory_mb']['MemAvailable'] ?? 0);
        $cores = (int)($srv['cpu']['cores'] ?? 0); $load = (float)($srv['cpu']['load'][1] ?? 0);
        $cpus = array_sum(array_map(fn($i) => (float)$i['cpus'], $people));
        $checks = [];
        if ($total > 0) {
            $r = ($promised + $os) / $total;
            $checks[] = ['what' => 'memory', 'level' => $r <= 1 ? 'ok' : ($r <= 1.5 ? 'warn' : 'bad'), 'promised_mb' => $promised + $os, 'total_mb' => $total,
                'text' => $r <= 1 ? 'Every assistant can use its full memory limit at the same time.'
                    : ($r <= 1.5 ? 'The limits add up to more than the memory: fine while not everyone is busy at once (transcriptions, big documents).'
                    : 'The limits add up to far more than the memory: assistants may be stopped for lack of memory. Add memory or lower the limits.')];
            if ($avail > 0 && $avail < $total * 0.1) $checks[] = ['what' => 'memory_now', 'level' => 'bad', 'text' => 'Less than 10% of the memory is free right now.'];
        }
        $swapT = (int)($srv['memory_mb']['SwapTotal'] ?? 0); $swapF = (int)($srv['memory_mb']['SwapFree'] ?? 0);
        if ($swapT > 0 && $swapT - $swapF > $swapT * 0.25) $checks[] = ['what' => 'swap', 'level' => 'warn', 'text' => 'The machine uses its swap: it lacks memory at times, and everything slows down.'];
        if ($cores > 0) {
            $checks[] = ['what' => 'cpu', 'level' => $load > $cores ? 'bad' : ($load > $cores * 0.7 ? 'warn' : 'ok'),
                'text' => $load > $cores ? 'The processors were saturated over the last 5 minutes.' : ($load > $cores * 0.7 ? 'The processors are busy (over 70% over 5 minutes).' : 'The processors have room.')];
            if ($cpus > $cores * 2) $checks[] = ['what' => 'cpu_limits', 'level' => 'warn', 'text' => 'The CPU limits add up to more than twice the processors: transcriptions will be slow when several run at once.'];
        }
        if (!empty($srv['disk'])) {
            $free = (float)$srv['disk']['free_gb']; $tot = max(0.1, (float)$srv['disk']['total_gb']);
            $checks[] = ['what' => 'disk', 'level' => $free < 5 || $free < $tot * 0.1 ? 'bad' : ($free < 15 || $free < $tot * 0.2 ? 'warn' : 'ok'),
                'text' => $free < 5 || $free < $tot * 0.1 ? 'The disk is nearly full: updates (a new image is about 2.5 GB) and backups will fail.'
                    : ($free < 15 || $free < $tot * 0.2 ? 'Little free disk left: an update needs about 5 GB, and a transfer copies an assistant\'s data twice.' : 'Enough free disk.')];
            if (($srv['disk']['cache_gb'] ?? 0) >= 2) $checks[] = ['what' => 'build_cache', 'level' => 'info', 'text' => 'Build cache: {gb} GB (Free up space removes it).', 'vars' => ['gb' => $srv['disk']['cache_gb']]];
        }
        $each = (int)($set['memory_mb'] ?? 1024);
        $room = $total > 0 ? max(0, intdiv($total - $os - $promised, max(256, $each))) : null;
        $levels = array_column($checks, 'level');
        return ['level' => in_array('bad', $levels, true) ? 'bad' : (in_array('warn', $levels, true) ? 'warn' : 'ok'), 'checks' => $checks,
            'promised_mb' => $promised + $os, 'cpus_promised' => $cpus, 'room_for' => $room, 'per_person_mb' => $each];
    }

    // ---------- Caddy ----------

    /** The whole Caddy configuration, from the instances and settings. */
    /** A WebDAV answer for the server's root: an empty folder (what's inside is each assistant's, with its own password). */
    public const DAV_ROOT = '<?xml version="1.0" encoding="utf-8"?><d:multistatus xmlns:d="DAV:"><d:response><d:href>/</d:href><d:propstat><d:prop><d:resourcetype><d:collection/></d:resourcetype></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response></d:multistatus>';

    /**
     * 1.100.0: the root of the server, a portal: the assistants this device opened (each writes itself in the browser's
     * talixio.visited when signed in), the last one first. Read from the browser only, written as text, and only addresses
     * of this site: in path mode the assistants share its origin; elsewhere the list is empty and the page says what it
     * said before. No {word} and no backtick: Caddy would read them as a placeholder or the end of the text.
     */
    public static function portal(string $firm = ''): string
    {
        $title = htmlspecialchars(str_replace(['{', '}', '`'], '', $firm)) ?: 'Talixio';
        return '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . $title . '</title>'
            . '<style>body{ font:16px system-ui,sans-serif;margin:3em auto;max-width:30em;padding:0 1em;color:#0f172a }'
            . '#l a{ display:block;padding:12px 16px;margin:8px 0;border:1px solid #cbd5e1;border-radius:10px;color:#0f766e;text-decoration:none;font-weight:600 }'
            . '#l small{ color:#64748b;font-weight:400 }</style>'
            . '<h1>' . $title . '</h1><p id="m">Open the address you were given.</p><div id="l"></div>'
            . '<script>(function () { var fr = /^fr/i.test(navigator.language || ""), v = [];'
            . ' try { var o = JSON.parse(localStorage.getItem("talixio.visited") || "[]"); if (Array.isArray(o)) v = o; } catch (e) { }'
            . ' v = v.filter(function (a) { return a && typeof a.name === "string" && typeof a.url === "string" && a.url.indexOf(location.origin + "/") === 0; });'
            . ' v.sort(function (a, b) { return (b.at || 0) - (a.at || 0); });'
            . ' var m = document.getElementById("m"), l = document.getElementById("l");'
            . ' if (fr) { document.documentElement.lang = "fr"; m.textContent = "Ouvrez l\u2019adresse qu\u2019on vous a donn\u00e9e."; }'
            . ' if (!v.length) return;'
            . ' m.textContent = fr ? "Vos assistants sur cet appareil :" : "Your assistants on this device:";'
            . ' v.forEach(function (a) { var e = document.createElement("a"), s = document.createElement("small"); e.href = a.url; e.textContent = a.name + " ";'
            . ' s.textContent = String(a.id || ""); e.appendChild(s); l.appendChild(e); }); })();</script>';
    }

    public function caddyfile(?array $s = null): string
    {
        $s ??= $this->state(); $set = $s['settings']; $dom = $set['domain'];
        $ids = array_keys(array_filter($s['instances'], fn($i) => !FleetCommons::is($i))); sort($ids); // a common library has no address of its own
        $to = fn(string $id): string => empty($s['instances'][$id]['suspended']) ? "reverse_proxy {$this->containerName($id)}:" . self::WEB_PORT
            : "header Content-Type \"text/plain; charset=utf-8\"\n\t\trespond \"This access is suspended. / Cet accès est suspendu.\" 503";
        $common = "\tencode zstd gzip\n\theader {\n\t\t-Server\n\t\tStrict-Transport-Security \"max-age=31536000\"\n\t\tX-Content-Type-Options nosniff\n\t\tReferrer-Policy same-origin\n\t}\n";
        $admin = "\tredir /admin /admin/\n\thandle_path /admin/* {\n\t\treverse_proxy talixio-admin:" . self::WEB_PORT . "\n\t}\n";
        // Windows' drive client (WebDAV) asks the server's root before an assistant's /<id>/dav/: a 404 there and it gives up
        $davRoot = "\t@davopt {\n\t\tmethod OPTIONS\n\t\tpath /\n\t}\n\thandle @davopt {\n\t\theader DAV \"1, 2\"\n\t\theader MS-Author-Via DAV\n\t\theader Allow \"OPTIONS, GET, HEAD\"\n\t\trespond 200\n\t}\n"
            . "\t@davfind {\n\t\tmethod PROPFIND\n\t\tpath /\n\t}\n\thandle @davfind {\n\t\theader Content-Type \"application/xml; charset=utf-8\"\n\t\trespond `" . self::DAV_ROOT . "` 207\n\t}\n";
        $home = fn(string $firm = ''): string => $davRoot . "\thandle {\n\t\theader Content-Type \"text/html; charset=utf-8\"\n\t\theader Cache-Control no-store\n\t\trespond `" . self::portal($firm) . "` 200\n\t}\n";
        // /<id> without its slash: a browser is sent to /<id>/, a network drive (PROPFIND, OPTIONS) reaches the assistant
        $under = fn(string $id): string => "\t@$id-bare {\n\t\tpath /$id\n\t\tmethod GET HEAD\n\t}\n\tredir @$id-bare /$id/\n\t@$id path /$id /$id/*\n\thandle @$id {\n\t\turi strip_prefix /$id\n\t\t" . $to($id) . "\n\t}\n";
        $firms = self::firmHosts($s); $away = array_filter($ids, fn($id) => self::firmHost($s, (string)$id) !== ''); $ids = array_diff($ids, $away);
        $proxied = self::behindProxy();
        $out = "# managed by the Talixio agent: changes here are overwritten\n{\n" . ($proxied
                // another proxy in front does HTTPS: plain HTTP here, and the visitor's address from its headers
                ? "\tauto_https off\n\tservers {\n\t\ttrusted_proxies static private_ranges\n\t}\n"
                : "\temail " . (getenv('ACME_EMAIL') ?: 'admin@' . $dom) . "\n" . ($set['mode'] === 'subdomain' ? "\ton_demand_tls {\n\t\task http://talixio-agent:8090/ask\n\t}\n" : '')) . "}\n\n";
        $site = ($proxied ? ':80' : ($dom === 'localhost' ? 'http://localhost' : $dom)) . " {\n$common$admin";
        $office = self::collaboraOn($set) ? "\thandle /collabora/* {\n\t\treverse_proxy talixio-collabora:" . self::COLLABORA_PORT . "\n\t}\n" : ''; // 1.96.0: Collabora Online (its service root), for the browsers
        $site .= $office;
        // 1.254.0: the people of a firm with an address of its own are there and nowhere else; here, only the files Collabora reads and saves (their token opens them)
        if ($office !== '') foreach ($away as $id) $site .= "\t@$id-office path /$id/wopi/*\n\thandle @$id-office {\n\t\turi strip_prefix /$id\n\t\t" . $to($id) . "\n\t}\n";
        if ($set['mode'] === 'path') {
            foreach ($ids as $id) $site .= $under($id);
        } elseif ($proxied) { // subdomains: the proxy in front sends *.domain here
            foreach ($ids as $id) $site .= "\t@$id host $id.$dom\n\thandle @$id {\n\t\t" . $to($id) . "\n\t}\n";
        }
        $theirs = array_unique(array_map(fn($id) => (string)($s['instances'][$id]['client'] ?? ''), $ids)); // a server of one client: its first page is theirs too
        $out .= $site . $home(count($theirs) === 1 ? (string)($s['clients'][reset($theirs)]['name'] ?? '') : '') . "}\n\n";
        foreach ($firms as $host => $client) { // no admin page there, and none of the other clients' people
            $out .= ($proxied ? "http://$host" : $host) . " {\n$common$office";
            foreach ($away as $id) if (($s['instances'][$id]['client'] ?? '') === $client) $out .= $under($id);
            $out .= $home((string)($s['clients'][$client]['name'] ?? '')) . "}\n\n";
        }
        if ($set['mode'] === 'subdomain' && $dom !== 'localhost' && !$proxied) {
            $out .= "*.$dom {\n\ttls {\n\t\ton_demand\n\t}\n$common";
            foreach ($ids as $id) $out .= "\t@$id host $id.$dom\n\thandle @$id {\n\t\t" . $to($id) . "\n\t}\n";
            $out .= $home() . "}\n\n";
        }
        // Ollama for the instances: embeddings only (it has no password: nothing else gets through)
        $out .= "http://:" . self::OLLAMA_PORT . " {\n\t@embed path /api/embed /api/embeddings /api/tags /api/version\n\thandle @embed {\n\t\treverse_proxy talixio-ollama:" . self::OLLAMA_PORT . "\n\t}\n\trespond 403\n}\n";
        if (self::modelsOn($set)) // the TimesFM service for the instances: forecasts only (it has no password, so nothing else gets through)
            $out .= "http://:" . self::MODELS_PORT . " {\n\t@fc path /forecast /health\n\thandle @fc {\n\t\treverse_proxy talixio-models:" . self::MODELS_PORT . "\n\t}\n\trespond 403\n}\n";
        if (self::mailOn($set['mail'] ?? [])) // the sign-in codes of the instances: this one address of the agent, which asks for the instance's own key
            $out .= "http://:" . FleetSignin::PORT . " {\n\t@code {\n\t\tpath " . FleetSignin::PATH . "\n\t\tmethod POST\n\t}\n\thandle @code {\n\t\treverse_proxy talixio-agent:8090\n\t}\n\trespond 403\n}\n";
        $out .= FleetCommons::door($s, $to); // the common libraries, for the assistants of their firms
        if (self::collaboraOn($set)) // Collabora for the instances: its discovery only (the browser opens the rest on the main address)
            $out .= "http://:" . self::COLLABORA_PORT . " {\n\t@disc path /collabora/hosting/discovery\n\thandle @disc {\n\t\treverse_proxy talixio-collabora:" . self::COLLABORA_PORT . "\n\t}\n\trespond 403\n}\n";
        return $out;
    }

    /** The optional Collabora Online is part of this stack: the admin page's choice, else install-stack.sh --with-collabora (TALIXIO_COLLABORA=1). */
    public static function collaboraOn(array $set = []): bool { return $set['collabora'] ?? getenv('TALIXIO_COLLABORA') === '1'; }
    /** The optional forecasting service is part of this stack: the admin page's choice, else install-stack.sh --with-models (TALIXIO_MODELS=1). */
    public static function modelsOn(array $set = []): bool { return $set['models'] ?? getenv('TALIXIO_MODELS') === '1'; }

    /** Another reverse proxy (on another machine) does HTTPS in front of the stack: install-stack.sh --behind-proxy. */
    public static function behindProxy(): bool { return getenv('TALIXIO_BEHIND_PROXY') === '1'; }

    /** May Caddy get a certificate for this host? (subdomain mode: only for existing instances) */
    public function ask(string $host): bool
    {
        $s = $this->state(); $dom = $s['settings']['domain'];
        if ($s['settings']['mode'] !== 'subdomain' || !str_ends_with($host, ".$dom")) return false;
        $i = $s['instances'][substr($host, 0, -strlen(".$dom"))] ?? null;
        return $i !== null && !FleetCommons::is($i);
    }

    public function reloadCaddy(): void
    {
        $file = getenv('CADDY_CONFIG_DIR') ?: '/caddy-config';
        if (!is_dir($file)) return; // no Caddy managed here (tests)
        file_put_contents("$file/Caddyfile.new", $this->caddyfile());
        rename("$file/Caddyfile.new", "$file/Caddyfile");
        [$code, $out] = $this->exec(self::CADDY, ['caddy', 'reload', '--config', '/etc/caddy/Caddyfile', '--adapter', 'caddyfile'], 60);
        if ($code !== 0) throw new \RuntimeException('Caddy refused the configuration: ' . trim($out));
    }

    // ---------- updates ----------

    /** Build a new image from the git repository (TALIXIO_GIT_URL, a branch), then move every instance to it, one by one. */
    public function update(string $branch, callable $progress): void
    {
        $url = getenv('TALIXIO_GIT_URL') ?: '';
        if ($url === '') throw new \RuntimeException('This server is updated by its package (apt upgrade), not from here. For updates from this page, set GIT_URL in the stack\'s .env.');
        if (!preg_match('/^[A-Za-z0-9._\/-]{1,100}$/', $branch)) throw new \InvalidArgumentException('bad branch name');
        $tag = self::IMAGE . ':' . date('Ymd-His');
        $progress('building', "Fetching {$branch}…");
        $src = $this->checkout($url, $branch);
        try {
            $ctx = "$src.tar";
            [$code, $out] = self::run(['tar', '-C', $src, '--exclude=./.git', '--exclude=./data', '--exclude=./research', '-cf', $ctx, '.']);
            if ($code !== 0) throw new \RuntimeException("tar: $out");
            // the dependencies: an image named after base.Dockerfile, built only when that file changed
            $base = self::BASE_IMAGE . ':' . substr(sha1((string)file_get_contents("$src/deploy/docker/base.Dockerfile")), 0, 12);
            if ($this->docker('GET', '/images/' . rawurlencode($base) . '/json')[0] !== 200) {
                $this->makeRoom(self::DISK_BASE, $progress);
                $progress('building', "The dependencies changed: building $base (several minutes)…");
                $this->build($ctx, ['t' => $base, 'dockerfile' => 'deploy/docker/base.Dockerfile'], $progress);
            }
            $this->tag($base, self::BASE_IMAGE, 'current');
            $this->makeRoom(self::DISK_BUILD, $progress);
            $git = fn(string ...$a) => trim(self::run(['git', '-C', $src, ...$a])[1]);
            $progress('building', "Building {$tag} from {$branch}…");
            $this->build($ctx, ['t' => $tag, 'buildargs' => json_encode(['BASE_IMAGE' => $base, 'VERSION_SHA' => $git('rev-parse', 'HEAD'),
                'VERSION_DATE' => $git('log', '-1', '--format=%cI'), 'VERSION_SUBJECT' => $git('log', '-1', '--format=%s')])], $progress);
        } finally {
            self::run(['rm', '-rf', $src, "$src.tar"]);
        }
        $old = $this->state()['image']['current'];
        [, $oldImg] = $this->docker('GET', '/images/' . rawurlencode($old) . '/json');
        $this->tag($tag, self::IMAGE, 'current');
        if (is_array($oldImg) && isset($oldImg['Id'])) $this->tag($oldImg['Id'], self::IMAGE, 'previous');
        $s = $this->mutate(function (array &$s) use ($oldImg, $tag, $branch) {
            $s['image'] = ['current' => self::IMAGE . ':current', 'previous' => isset($oldImg['Id']) ? self::IMAGE . ':previous' : null, 'built' => $tag, 'built_at' => time(), 'branch' => $branch];
            return $s;
        });
        foreach (array_keys($s['instances']) as $id) {
            $progress('rolling', "Moving $id to the new version…");
            $this->recreate($id);
            if (!$this->waitHealthy($id, 90)) {
                $progress('failed', "$id did not start correctly on the new version: it is back on the previous one, and the update stopped.");
                if ($s['image']['previous']) { $this->tag(self::IMAGE . ':previous', self::IMAGE, 'current'); $this->recreate($id); }
                throw new \RuntimeException("$id did not start on the new version (back on the previous one).");
            }
        }
        try { $this->reloadCaddy(); } catch (\Throwable $e) { error_log('caddy reload: ' . $e->getMessage()); }
        $this->pruneImages($tag);
        $progress('rolling', 'Removing the build cache not used for a week…');
        $this->pruneCache(false);
        $this->refreshStack($progress, 'Every instance runs the new version.');
    }

    /** After an update or an install: remove the older dated builds (talixio:20260101-120000) and the older dependency
     *  images, keeping this build, current, previous and the dependencies current is built on (an update looks for them by
     *  name, and would rebuild them otherwise). Removing a name that still shares its image with current or previous only
     *  takes the name away; an image a container still uses is refused by Docker and stays. Never fails the update. */
    private function pruneImages(string $keep): void
    {
        try {
            [$code, $list] = $this->docker('GET', '/images/json');
            if ($code !== 200 || !is_array($list)) return;
            $baseNow = array_column(array_filter($list, fn($i) => in_array(self::BASE_IMAGE . ':current', (array)($i['RepoTags'] ?? []), true)), 'Id');
            foreach ($list as $img) foreach ((array)($img['RepoTags'] ?? []) as $name) {
                $dated = preg_match('#^' . preg_quote(self::IMAGE, '#') . ':\d{8}-\d{6}$#', $name) && $name !== $keep;
                $oldBase = preg_match('#^' . preg_quote(self::BASE_IMAGE, '#') . ':[0-9a-f]{12}$#', $name) && !in_array($img['Id'] ?? '', $baseNow, true);
                if ($dated || $oldBase) $this->docker('DELETE', '/images/' . rawurlencode($name));
            }
        } catch (\Throwable $e) { error_log('image cleanup: ' . $e->getMessage()); }
    }

    // ---------- disk space (1.234.0) ----------

    private const DISK_LOW = 7e9;    // below: the admin page warns. An update that changes the dependencies takes about 5 GB, a service up to 6.5
    private const DISK_BASE = 5e9;   // free disk needed to build the dependencies
    private const DISK_BUILD = 1.5e9; // … and the application on top of them

    /** Tests: the free disk in bytes, instead of the machine's. */
    public static ?\Closure $diskFreeFake = null;

    /** Free bytes on the server's disk (the agent's own system lies on it). Not readable: no reason to warn or refuse. */
    private static function diskFree(): float
    {
        return self::$diskFreeFake ? (float)(self::$diskFreeFake)() : (float)(@disk_free_space('/') ?: INF);
    }

    /**
     * What Docker keeps and nothing uses: the build cache, the images without a name that no container uses, and the
     * older versions of the assistant (not the previous one: it is the way back). Three fixed requests; a volume or a
     * container is never touched, so neither are the data, the models and the voices.
     */
    public function clean(callable $progress): void
    {
        $before = self::diskFree();
        $progress('cleaning', 'Removing the older versions…');
        $this->pruneImages((string)($this->state()['image']['built'] ?? ''));
        $progress('cleaning', 'Removing the unnamed images nothing uses…');
        $failed = $this->pruneNameless();
        $progress('cleaning', 'Removing the build cache (a few minutes on a slow disk)…');
        $failed = $this->pruneCache(true) || $failed;
        $free = self::diskFree();
        if ($failed) throw new \RuntimeException('Docker could not remove everything: try again in a few minutes.');
        $progress('done', '{gb} GB freed: {free} GB free now.', ['gb' => round(max(0, $free - $before) / 1e9, 1), 'free' => round($free / 1e9, 1)]);
    }

    /** Images without a name and without a container. True when Docker refused. */
    private function pruneNameless(): bool
    {
        return $this->prune('/images/prune', ['filters' => '{"dangling":["true"]}']);
    }

    /** The build cache: all of it, or only what no build used for a week (after an update). True when Docker refused. */
    private function pruneCache(bool $all): bool
    {
        return $this->prune('/build/prune', ['all' => 'true'] + ($all ? [] : ['filters' => '{"until":["168h"]}']));
    }

    /** Never fails what called it: a cleaning is a help, not a step. */
    private function prune(string $path, array $query): bool
    {
        try { [$code, $r] = $this->docker('POST', $path, null, $query, 1800); }
        catch (\Throwable $e) { [$code, $r] = [0, ['message' => $e->getMessage()]]; }
        if ($code !== 200) error_log("disk cleanup $path: " . (is_array($r) ? ($r['message'] ?? $code) : $code));
        return $code !== 200;
    }

    /** Enough free disk for what comes, cleaning first when there is not; refused before anything changed otherwise. */
    public function makeRoom(float $need, callable $progress): void
    {
        if (self::diskFree() >= $need) return;
        $progress('cleaning', 'The disk is short: removing what nothing uses first…');
        $this->pruneImages((string)($this->state()['image']['built'] ?? ''));
        $this->pruneNameless();
        $this->pruneCache(true);
        if (($f = self::diskFree()) < $need) throw new FleetError('Not enough disk: {need} GB needed, {free} GB free, after removing what nothing uses.', ['need' => round($need / 1e9, 1), 'free' => round($f / 1e9, 1)]);
    }

    /** Bytes clean() would free, from Docker's own account (/system/df). Layers shared with an image in use are not counted. */
    private function cleanable(array $df): int
    {
        $sum = 0;
        foreach ((array)($df['BuildCache'] ?? []) as $b) if (empty($b['InUse']) && empty($b['Shared'])) $sum += max(0, (int)($b['Size'] ?? 0));
        foreach ((array)($df['Images'] ?? []) as $i) {
            $names = array_diff((array)($i['RepoTags'] ?? []), ['<none>:<none>']);
            if (!$names && (int)($i['Containers'] ?? 0) <= 0) $sum += max(0, (int)($i['Size'] ?? 0) - max(0, (int)($i['SharedSize'] ?? 0)));
        }
        return $sum;
    }

    /** Back to the image before the last update. */
    public function rollback(callable $progress): void
    {
        [$code, $img] = $this->docker('GET', '/images/' . rawurlencode(self::IMAGE . ':previous') . '/json');
        if ($code !== 200) throw new \RuntimeException('No previous version to go back to.');
        [, $cur] = $this->docker('GET', '/images/' . rawurlencode(self::IMAGE . ':current') . '/json');
        $this->tag($img['Id'], self::IMAGE, 'current');
        if (is_array($cur) && isset($cur['Id'])) $this->tag($cur['Id'], self::IMAGE, 'previous');
        foreach (array_keys($this->state()['instances']) as $id) { $progress('rolling', "Moving $id back…"); $this->recreate($id); }
        $this->refreshStack($progress, 'Back on the previous version.');
    }

    /**
     * The admin page and the agent run talixio:current too: move them to it last, so the admin page shows the new
     * version. The agent replaces itself: the new one starts under its name, then the old one (running this job) is
     * removed; if the new one does not answer, the old one stays.
     */
    private function refreshStack(callable $progress, string $done): void
    {
        [, $img] = $this->docker('GET', '/images/' . rawurlencode(self::IMAGE . ':current') . '/json');
        $want = is_array($img) ? ($img['Id'] ?? '') : '';
        $admin = self::PREFIX . 'admin';
        [$code, $c] = $this->docker('GET', "/containers/$admin/json");
        if ($code === 200 && $want !== '' && $c['Image'] !== $want) {
            $progress('rolling', 'Moving the admin page to the new version…');
            $c = self::adminHealthcheck($c);
            $this->docker('POST', "/containers/$admin/stop", null, ['t' => 10], 30);
            $this->ok($this->docker('DELETE', "/containers/$admin", null, ['force' => 'true']), "remove $admin");
            try { $this->respawn($c, $admin, self::IMAGE . ':current'); } catch (\Throwable $e) { $this->respawn($c, $admin, $c['Image']); throw $e; }
        }
        $agent = self::PREFIX . 'agent';
        [$code, $c] = $this->docker('GET', "/containers/$agent/json");
        if ($code !== 200 || $want === '' || $c['Image'] === $want) { $progress('done', $done); return; }
        $progress('done', "$done The admin page and its agent restart on it: reload the page in a few seconds.");
        $this->replaceAgent($c, self::IMAGE . ':current', fn($e) => $progress('done', "$done The agent stayed on the previous version ({$e->getMessage()}); run install-stack.sh to move it."));
    }

    /**
     * The agent replaces itself with one made from $c on $image (and the store's volume): the new one starts under its
     * name, then the old one, running this code, is removed, which ends this process. If the new one does not answer,
     * the old one stays and $failed hears why (without it, this throws).
     */
    private function replaceAgent(array $c, string $image, ?callable $failed = null): void
    {
        $agent = self::PREFIX . 'agent';
        $this->docker('DELETE', "/containers/$agent-old", null, ['force' => 'true']); // left by an earlier try
        $this->ok($this->docker('POST', "/containers/$agent/rename", null, ['name' => "$agent-old"]), 'rename the agent');
        try {
            $this->respawn(self::withStore($c), $agent, $image);
            for ($t = 0; $t < 45; $t++) {
                sleep(2);
                $ok = Http::raw("http://$agent:8090/health", [CURLOPT_TIMEOUT => 3])[0] === 200;
                if ($ok) {
                    // the routes (Caddyfile) of the new version, written by its own code
                    try { $this->exec($agent, ['php', '/opt/talixio/deploy/docker/fleetctl.php', 'reload'], 60); } catch (\Throwable $e) { error_log('caddy reload: ' . $e->getMessage()); }
                    try { $this->exec($agent, ['php', '/opt/talixio/deploy/docker/fleetctl.php', 'sync'], 900); } catch (\Throwable $e) { error_log('sync: ' . $e->getMessage()); } // what the new code puts in each container
                    $this->docker('DELETE', "/containers/$agent-old", null, ['force' => 'true']);
                    return; // ends this process too
                }
            }
            throw new \RuntimeException('the new agent did not answer');
        } catch (\Throwable $e) {
            $this->docker('DELETE', "/containers/$agent", null, ['force' => 'true']);
            $this->docker('POST', "/containers/$agent-old/rename", null, ['name' => $agent]);
            if (!$failed) throw $e;
            $failed($e);
        }
    }

    /**
     * Run in the background at each agent start, with the code just installed: an agent made by an older update has
     * no store volume, so it makes itself again with it; otherwise the containers the old code made are made again
     * as this code would (an update run by the previous version made them with its own settings).
     */
    public function heal(): array
    {
        if ((string)getenv('TALIXIO_STORE_DIR') === '') {
            [$code, $c] = $this->docker('GET', '/containers/' . self::PREFIX . 'agent/json');
            if ($code === 200 && is_array($c) && self::withStore($c) !== $c) { $this->replaceAgent($c, $c['Image']); return []; }
        }
        try { $this->catalog()?->addFaq(self::faqList(), true); } catch (\Throwable $e) { error_log('store: ' . $e->getMessage()); } // new FAQ connectors, once each
        try { $this->healAdmin(); } catch (\Throwable $e) { error_log('admin healthcheck: ' . $e->getMessage()); }
        return $this->sync();
    }

    /** 1.69.3: the admin page's old healthcheck (/icon.svg) is refused once allowed addresses are set; /health answers
     *  loopback before them. Only the exact check compose.yml used to set is moved; any other is left as it is. */
    private static function adminHealthcheck(array $c): array
    {
        if (($c['Config']['Healthcheck']['Test'] ?? null) === ['CMD', 'curl', '-fsS', '-o', '/dev/null', 'http://127.0.0.1:' . self::WEB_PORT . '/icon.svg'])
            $c['Config']['Healthcheck']['Test'][5] = 'http://127.0.0.1:' . self::WEB_PORT . '/health';
        return $c;
    }

    /** The update that brings 1.69.3 is run by the code before it, which keeps the admin page's old check: the new
     *  agent's start makes the admin page again with the new one, on the image it runs. */
    private function healAdmin(): void
    {
        $admin = self::PREFIX . 'admin';
        [$code, $c] = $this->docker('GET', "/containers/$admin/json");
        if ($code !== 200 || !is_array($c) || self::adminHealthcheck($c) === $c) return;
        $this->exclusive(function () use ($admin, $c) {
            $this->docker('POST', "/containers/$admin/stop", null, ['t' => 10], 30);
            $this->ok($this->docker('DELETE', "/containers/$admin", null, ['force' => 'true']), "remove $admin");
            try { $this->respawn(self::adminHealthcheck($c), $admin, $c['Image']); } catch (\Throwable $e) { $this->respawn($c, $admin, $c['Image']); throw $e; }
        });
    }

    /** The agent as inspected, with the store's volume (an agent installed before the store had none). */
    public static function withStore(array $c): array
    {
        foreach ($c['HostConfig']['Mounts'] ?? [] as $m) if (($m['Target'] ?? '') === '/store') return $c;
        // compose.yml's "store:/store" shows up under Binds ("source:target[:options]"), not Mounts
        foreach ($c['HostConfig']['Binds'] ?? [] as $bnd) if ((explode(':', (string)$bnd)[1] ?? '') === '/store') return $c;
        $c['HostConfig']['Mounts'][] = ['Type' => 'volume', 'Source' => self::STORE, 'Target' => '/store'];
        $c['Config']['Env'] = array_values(array_filter($c['Config']['Env'] ?? [], fn($e) => !str_starts_with($e, 'TALIXIO_STORE_DIR=')));
        $c['Config']['Env'][] = 'TALIXIO_STORE_DIR=/store';
        return $c;
    }

    // ---------- the store ----------

    /** The store as the agent keeps it, or null where the agent has no store volume yet. */
    public function catalog(): ?Catalog
    {
        $dir = rtrim((string)getenv('TALIXIO_STORE_DIR'), '/');
        return $dir !== '' && is_dir($dir) ? new Catalog($dir, $this->stateDir) : null;
    }

    private function needCatalog(): Catalog
    {
        $c = $this->catalog() ?? throw new \InvalidArgumentException('The store needs the update that brings it (or install-stack.sh).');
        if (!is_writable(rtrim((string)getenv('TALIXIO_STORE_DIR'), '/'))) throw new \InvalidArgumentException('The store volume is not writable by the agent: run install-stack.sh once.');
        return $c;
    }

    /** What the admin sees: the catalog, and what each running assistant sent for review (collected now). */
    public function storeState(): array
    {
        $cat = $this->catalog();
        if (!$cat) return ['available' => false, 'catalog' => ['apps' => [], 'connectors' => []], 'submissions' => []];
        $s = $this->state();
        foreach ($s['instances'] as $id => $i) {
            if (FleetCommons::is($i)) continue; // nobody there to send anything
            [$code, $c] = $this->docker('GET', '/containers/' . $this->containerName($id) . '/json');
            if ($code !== 200 || ($c['State']['Status'] ?? '') !== 'running') continue;
            try {
                [$code, $out] = $this->command($id, ['store-outbox']);
                $items = $code === 0 ? json_decode($out, true) : null;
                if (is_array($items) && is_writable(rtrim((string)getenv('TALIXIO_STORE_DIR'), '/'))) $cat->collect($id, (string)($i['name'] ?? '') ?: $id, $items);
            } catch (\Throwable $e) { error_log("store-outbox $id: " . $e->getMessage()); }
        }
        return ['available' => true, 'writable' => is_writable(rtrim((string)getenv('TALIXIO_STORE_DIR'), '/')), 'catalog' => $cat->read(), 'submissions' => $cat->submissions()];
    }

    public function storeDecide(string $id, bool $approve, string $note = ''): array
    {
        $sub = $this->needCatalog()->decide($id, $approve, $note);
        try { // the person sees the decision next to what they sent
            $this->command($sub['instance'], ['store-outbox', 'done', $sub['key'], $sub['hash'], $sub['status'], $sub['reason']]);
        } catch (\Throwable $e) { error_log("store-outbox done: " . $e->getMessage()); }
        return $sub;
    }

    public function storeAdd(string $kind, array $data): string
    {
        if (!in_array($kind, ['app', 'connector'], true)) throw new \InvalidArgumentException('kind: app or connector');
        return $this->needCatalog()->add($kind, $data);
    }

    /** The connectors listed in the FAQ, added to the store (those it does not have yet). */
    public function storeAddFaq(): int
    {
        return $this->needCatalog()->addFaq(self::faqList());
    }

    private static function faqList(): string { return (string)@file_get_contents(dirname(__DIR__, 2) . '/docs/faq/English/Connectors/Connector list.md'); }

    public function storeRemove(string $id): void { $this->needCatalog()->remove($id); }

    /** A container like the inspected one $c (same settings, networks and aliases), from $image. */
    private function respawn(array $c, string $name, string $image): void
    {
        $cfg = $c['Config'];
        unset($cfg['Hostname']);
        $cfg['Image'] = $image;
        $cfg['HostConfig'] = $c['HostConfig'];
        $short = substr($c['Id'], 0, 12);
        $eps = [];
        foreach ($c['NetworkSettings']['Networks'] ?? [] as $net => $n)
            $eps[$net] = ['Aliases' => array_values(array_filter($n['Aliases'] ?? [], fn($a) => $a !== $short && $a !== ltrim($c['Name'] ?? '', '/')))];
        $cfg['NetworkingConfig'] = ['EndpointsConfig' => $eps];
        $this->ok($this->docker('POST', '/containers/create', self::objects($cfg), ['name' => $name]), "create $name");
        $this->ok($this->docker('POST', "/containers/$name/start"), "start $name");
    }

    /**
     * An inspected container's settings, ready to send back: decoded as arrays, Docker's empty objects
     * ({"80/tcp": {}}, "Labels": {}) would go out as [] and be refused.
     */
    public static function objects(mixed $v, string $key = ''): mixed
    {
        if (!is_array($v)) return $v;
        $maps = ['Labels', 'ExposedPorts', 'Volumes', 'Config', 'Sysctls', 'StorageOpt', 'Tmpfs', 'DriverOpts', 'Options',
            'PortBindings', 'EndpointsConfig', 'Annotations', 'NetworkingConfig'];
        if ($v === []) return in_array($key, $maps, true) ? new \stdClass() : [];
        $out = [];
        foreach ($v as $k => $x) $out[$k] = in_array($key, ['ExposedPorts', 'Volumes'], true) && $x === [] ? new \stdClass() : self::objects($x, (string)$k);
        return $out;
    }

    private function tag(string $image, string $repo, string $tag): void
    {
        $this->ok($this->docker('POST', '/images/' . rawurlencode($image) . '/tag', null, ['repo' => $repo, 'tag' => $tag]), 'tag', [200, 201]);
    }

    /** The branch, without its history, in a temporary folder. $light: no file contents until read (git show). */
    private function checkout(string $url, string $branch, bool $light = false): string
    {
        $dir = sys_get_temp_dir() . '/talixio-src-' . bin2hex(random_bytes(4));
        $token = getenv('TALIXIO_GIT_TOKEN') ?: '';
        [$code, $out] = self::run(['git', 'clone', '-q', '--depth', '1', ...($light ? ['--filter=blob:none', '--no-checkout'] : []), '--branch', $branch, '--', $url, $dir], self::gitEnv());
        if ($code !== 0) {
            self::run(['rm', '-rf', $dir]);
            $out = mb_substr(str_replace(array_filter([$url, $token]), ['<repository>', '<token>'], $out), 0, 300);
            if ($token === '' && preg_match('/could not read Username|Authentication failed|terminal prompts disabled/i', $out))
                $out = 'the repository is private and the stack has no credentials for it. Put a read-only token in '
                    . 'GIT_TOKEN in deploy/docker/.env on the server, then run sudo deploy/docker/install-stack.sh once. (' . trim($out) . ')';
            throw new \RuntimeException('Could not fetch the code: ' . $out);
        }
        return $dir;
    }

    private static function gitEnv(): array
    {
        $env = ['GIT_TERMINAL_PROMPT' => '0'];
        $token = getenv('TALIXIO_GIT_TOKEN') ?: '';
        if ($token !== '') // a private repository: the credentials as a header, out of the address and the command line
            $env += ['GIT_CONFIG_COUNT' => '1', 'GIT_CONFIG_KEY_0' => 'http.extraHeader',
                'GIT_CONFIG_VALUE_0' => 'Authorization: Basic ' . base64_encode((getenv('TALIXIO_GIT_USER') ?: 'x-access-token') . ":$token")];
        return $env;
    }

    /**
     * What runs (read in a running assistant) and the latest commit of the branch, with the changelog entries in
     * between. The branch's files are fetched again only when its last commit changed.
     */
    public function checkUpdate(string $branch): array
    {
        $url = getenv('TALIXIO_GIT_URL') ?: '';
        if ($url === '') throw new \RuntimeException('This server is updated by its package (apt upgrade), not from here. For updates from this page, set GIT_URL in the stack\'s .env.');
        if (!preg_match('/^[A-Za-z0-9._\/-]{1,100}$/', $branch)) throw new \InvalidArgumentException('bad branch name');
        $current = $this->running();
        [$code, $out] = self::run(['git', 'ls-remote', '--', $url, "refs/heads/$branch"], self::gitEnv());
        if ($code !== 0) $this->checkout($url, $branch, true); // throws with the explanation (private repository…)
        $sha = (string)strtok($out, "\t");
        if (!preg_match('/^[0-9a-f]{40}$/', $sha)) throw new \RuntimeException("No branch $branch in the repository.");
        $cache = "$this->stateDir/latest.json";
        $latest = json_decode((string)@file_get_contents($cache), true) ?: [];
        if (($latest['sha'] ?? '') !== $sha) {
            $src = $this->checkout($url, $branch, true);
            try {
                $git = fn(string ...$a) => self::run(['git', '-C', $src, ...$a], self::gitEnv())[1];
                $latest = ['sha' => $sha, 'number' => trim($git('show', 'HEAD:VERSION')), 'date' => trim($git('log', '-1', '--format=%cI')),
                    'subject' => trim($git('log', '-1', '--format=%s')), 'changelog' => $git('show', 'HEAD:CHANGELOG.md')];
            } finally {
                self::run(['rm', '-rf', $src]);
            }
            try { JsonFile::write($cache, $latest, 0600, JSON_INVALID_UTF8_SUBSTITUTE); } catch (\Throwable $e) { Log::warn("update check cache: {$e->getMessage()}"); }
        }
        // the changelog's entries newer than what runs
        $changes = [];
        foreach (preg_split('/^(?=## )/m', (string)($latest['changelog'] ?? '')) as $sec) {
            if (!preg_match('/^## (\d+\.\d+\.\d+)/', $sec, $m)) continue;
            if ($current && $current['number'] !== '' && version_compare($m[1], $current['number'], '<=')) break;
            $changes[] = trim($sec);
            if (count($changes) >= 15) break;
        }
        unset($latest['changelog']);
        return ['branch' => $branch, 'current' => $current, 'latest' => $latest, 'checked_at' => time(),
            'new' => $current === null || $current['sha'] !== $sha, 'changes' => mb_substr(implode("\n\n", $changes), 0, 12000)];
    }

    /** The version that runs, read in the first running assistant; null when none runs. */
    public function running(): ?array
    {
        foreach ($this->list() as $i) {
            if ($i['state'] !== 'running') continue;
            [$c1, $v] = $this->exec($this->containerName($i['id']), ['cat', '/opt/talixio/VERSION.json'], 20);
            [$c2, $n] = $this->exec($this->containerName($i['id']), ['cat', '/opt/talixio/VERSION'], 20);
            $v = $c1 === 0 ? (json_decode($v, true) ?: []) : [];
            return ['sha' => (string)($v['sha'] ?? ''), 'date' => (string)($v['date'] ?? ''), 'subject' => (string)($v['subject'] ?? ''), 'number' => $c2 === 0 ? trim($n) : ''];
        }
        return null;
    }

    /** [exit code, output] of a fixed command. */
    private static function run(array $cmd, array $env = []): array
    {
        $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, $env ? $env + getenv() : null);
        if (!is_resource($p)) return [127, 'cannot start ' . $cmd[0]];
        $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
        return [proc_close($p), (string)$out];
    }

    /** Build an image from a tar of the sources (the classic builder of the Docker API: its cache is kept between updates). */
    private function build(string $context, array $query, callable $progress): void
    {
        $this->stream('/build', $query + ['rm' => '1', 'forcerm' => '1'], $context, 'The build failed: ', function (array $line) use ($progress) {
            if (isset($line['stream']) && preg_match('/^Step \d+\/\d+/', $line['stream'])) $progress('building', trim($line['stream']));
        });
    }

    /** An optional service's image, built from files of the code this agent runs (FleetServices). */
    public function buildFromApp(string $dockerfile, array $paths, string $tag, callable $progress): void
    {
        $ctx = sys_get_temp_dir() . '/talixio-ctx-' . bin2hex(random_bytes(4)) . '.tar';
        try {
            [$code, $out] = self::run(['tar', '-C', dirname(__DIR__, 2), '-cf', $ctx, ...$paths]);
            if ($code !== 0) throw new \RuntimeException("tar: $out");
            $this->build($ctx, ['t' => $tag, 'dockerfile' => $dockerfile], $progress);
        } finally { @unlink($ctx); }
    }

    /** An optional service's published image, downloaded (FleetServices names it). */
    public function pullImage(string $image, callable $progress): void
    {
        $seen = $done = []; $shown = '';
        $this->stream('/images/create', ['fromImage' => $image], null, 'The download failed: ', function (array $line) use ($progress, &$seen, &$done, &$shown) {
            if (!isset($line['id'], $line['status'])) return;
            if ($line['status'] === 'Pulling fs layer') $seen[$line['id']] = 1;
            if (in_array($line['status'], ['Pull complete', 'Already exists'], true)) $seen[$line['id']] = $done[$line['id']] = 1;
            if ($seen && $shown !== $now = count($done) . '/' . count($seen)) { $shown = $now; $progress('service', 'Downloading: {done} of {total} parts', ['done' => count($done), 'total' => count($seen)]); }
        });
    }

    /** A Docker answer that comes as one JSON object per line while the work goes on; its error is thrown. */
    private function stream(string $path, array $query, ?string $file, string $failed, callable $onLine): void
    {
        $ch = curl_init('http://docker/' . self::DOCKER_API . $path . '?' . http_build_query($query)); // raw: the Docker socket on this machine
        $buf = ''; $err = null;
        $fh = $file !== null ? fopen($file, 'rb') : null;
        curl_setopt_array($ch, [CURLOPT_UNIX_SOCKET_PATH => $this->socket, CURLOPT_POST => true, CURLOPT_TIMEOUT => 3600]
            + ($fh ? [CURLOPT_UPLOAD => true, CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_INFILE => $fh, CURLOPT_INFILESIZE => filesize($file), CURLOPT_HTTPHEADER => ['Content-Type: application/x-tar', 'Expect:']] : [CURLOPT_POSTFIELDS => '']) + [
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$buf, &$err, $onLine) {
                $buf .= $chunk;
                while (($p = strpos($buf, "\n")) !== false) {
                    $line = json_decode(substr($buf, 0, $p), true); $buf = substr($buf, $p + 1);
                    if (!is_array($line)) continue;
                    if (isset($line['error'])) $err = $line['error'];
                    else $onLine($line);
                }
                return strlen($chunk);
            }]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch); if ($fh) fclose($fh);
        if ($code >= 400) $err ??= json_decode($buf, true)['message'] ?? null;
        if ($err || $code >= 400 || $code === 0) throw new \RuntimeException($failed . ($err ?? "HTTP $code"));
    }

    public function waitHealthy(string $id, int $seconds): bool
    {
        if (!empty($this->need($id)['suspended'])) return true; // stopped on purpose: an update passes it
        for ($t = 0; $t < $seconds; $t += 3) {
            [, $c] = $this->docker('GET', '/containers/' . $this->containerName($id) . '/json');
            $h = $c['State']['Health']['Status'] ?? '';
            if ($h === 'healthy') return true;
            if (($c['State']['Status'] ?? '') === 'exited') return false;
            sleep(3);
        }
        return false;
    }

    /** Ollama: the model the instances use for embeddings (downloaded once, shared), or another one people chose in their Settings. */
    public function pullModel(?string $model = null): string
    {
        $m = $model ?: $this->state()['settings']['ollama_model'];
        if (!preg_match('/^[a-z0-9][a-z0-9._:\/-]{0,100}$/i', $m)) throw new \InvalidArgumentException('Unexpected model name.');
        if ($this->ollamaState() !== 'running') throw new \RuntimeException('The shared Ollama is stopped: turn it on first (Services → Memory search).');
        [$code, $out] = $this->exec('talixio-ollama', ['ollama', 'pull', $m], 1800);
        if ($code !== 0) { // its progress bar is drawn with terminal codes: only the last words are for a reader
            $said = trim((string)preg_replace('/\x1b\[[0-9;?]*[A-Za-z]/', '', $out));
            throw new \RuntimeException("ollama pull $m: " . mb_substr(trim((string)strrchr("\n$said", "\n")), -300));
        }
        return "$m ready";
    }

    /** The shared Ollama: turned off in the admin page = stopped, its memory and processors go to the assistants. */
    public function setOllama(bool $on): void
    {
        if ($this->ollamaState() === 'missing') { // installed with --without-search: nothing to stop, and only the script makes it
            if ($on) throw new \RuntimeException('Memory search was left out when this server was installed. Run install-stack.sh --with-search (or services.search: true in the client\'s file) once.');
            return;
        }
        $this->ok($this->docker('POST', '/containers/talixio-ollama/' . ($on ? 'start' : 'stop'), null, [], 60), ($on ? 'start' : 'stop') . ' Ollama', [204, 304]);
    }

    public function ollamaState(): string
    {
        [$code, $c] = $this->docker('GET', '/containers/talixio-ollama/json', null, [], 10);
        return $code === 200 ? (string)($c['State']['Status'] ?? '?') : 'missing';
    }

    /** Models downloaded in the shared Ollama (when it runs). */
    public function ollamaModels(): array
    {
        if ($this->ollamaState() !== 'running') return [];
        try {
            [$code, $out] = $this->exec('talixio-ollama', ['ollama', 'list'], 20);
        } catch (\Throwable) { return []; }
        if ($code !== 0) return [];
        $rows = array_slice(array_filter(explode("\n", trim($out))), 1); // NAME  ID  SIZE  MODIFIED
        return array_values(array_map(fn($l) => ['name' => preg_split('/\s+/', trim($l))[0], 'size' => preg_match('/\s(\d+(?:\.\d+)?\s?[KMG]B)\s/', $l, $m) ? $m[1] : ''], $rows));
    }

    public static function password(): string { return substr(strtr(base64_encode(random_bytes(18)), '+/=', 'xyz'), 0, 20); }
}
