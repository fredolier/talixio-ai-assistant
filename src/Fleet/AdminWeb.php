<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The admin page of a multi-user server (assistant.example.com/admin/). It never touches Docker or
 * the people's data itself: every action goes to the agent (Fleet), which only knows fixed actions.
 * Sign-in: password and an authenticator code, both required; optional list of allowed addresses;
 * every action is written to an audit log.
 */
final class AdminWeb
{
    /** 1.72.22: the admin page's requests are small JSON (settings, a password): read up to 1 MB (Body::read) */
    public const MAX_BODY = 1 << 20;

    private string $file;

    public function __construct(private string $dir, private string $agentUrl, private string $agentToken)
    {
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        $this->file = "$dir/admin.json";
    }

    /**
     * admin.json, [] only when there is none yet. S3 (Q25): a file there that does not read (cut short, edited by hand,
     * not readable) used to give [] as well: no allowed addresses, and the first setup offered to anyone. It now stops
     * the page (AdminConfBroken) until the owner mends or removes it.
     */
    private function conf(): array
    {
        $raw = @file_get_contents($this->file); // missing: said by file_exists below, not as a PHP warning
        if ($raw === false && !file_exists($this->file)) return [];
        $c = $raw === false ? null : json_decode($raw, true);
        if (!is_array($c)) {
            Log::error("admin: $this->file does not read as JSON: the admin page stays closed until it is mended or removed (a removed file starts a new setup)");
            throw new AdminConfBroken('admin.json does not read');
        }
        return $c;
    }

    private function saveConf(array $c): void
    {
        JsonFile::write($this->file, $c, 0600, JSON_PRETTY_PRINT); // whole or not at all (audit Q12)
    }

    /** At start: the one-time code that lets the first visitor set the admin password (shown in the container logs). */
    public function boot(): void
    {
        try { $c = $this->conf(); }
        catch (AdminConfBroken) { fwrite(STDERR, "\n  Talixio admin: $this->file does not read as JSON. It is left as it is and the page stays closed: mend it, or remove it to set the admin up again.\n\n"); return; }
        if (!empty($c['password_hash'])) return;
        $c['setup_code'] ??= strtoupper(substr(bin2hex(random_bytes(8)), 0, 12));
        $this->saveConf($c);
        fwrite(STDERR, "\n  Talixio admin is not set up yet. Open /admin/ and use this setup code: {$c['setup_code']}\n\n");
    }

    public function audit(string $what, array $detail = []): void
    {
        $line = json_encode(['ts' => time(), 'ip' => Auth::clientIp(), 'what' => $what] + $detail, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        file_put_contents("$this->dir/audit.log", $line . "\n", FILE_APPEND | LOCK_EX);
    }

    private function json(mixed $d, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function fail(int $code, string $msg): never { throw new AdminError($msg, $code); }

    // ---------- security ----------

    /**
     * 1.69.5: the allowed entries that hold an address this request came through as a trusted proxy (Auth::proxyHops).
     * Since 1.68.3 the page looks past such a proxy to the visitor behind it, so such an entry no longer lets in everyone
     * who comes through it (1.69.4 flagged every private entry, a correct one included).
     */
    public static function proxyEntries(array $list, array $hops): array
    {
        return array_values(array_filter($list, function ($e) use ($hops) {
            foreach ($hops as $h) if (self::ipAllowed((string)$h, [(string)$e])) return true;
            return false;
        }));
    }

    /** Locked out by the allowed addresses: "php admin.php clear-allow-ips" on the server empties them, nothing else. */
    public function clearAllowIps(): void
    {
        $c = $this->conf();
        $old = $c['allow_ips'] ?? [];
        if (!$old) { echo "The list of allowed addresses is already empty: the page opens from any address.\n"; return; }
        $c['allow_ips'] = []; $this->saveConf($c);
        $this->audit('allowed addresses cleared from the server', ['list' => $old]);
        echo 'Allowed addresses removed: ' . implode(', ', $old) . ". The page opens from any address (password and code still needed).\n";
    }

    public static function ipAllowed(string $ip, array $list): bool
    {
        if (!$list) return true;
        foreach ($list as $cidr) {
            [$net, $bits] = array_pad(explode('/', trim($cidr), 2), 2, null);
            $a = @inet_pton($ip); $b = @inet_pton((string)$net);
            if ($a === false || $b === false || strlen($a) !== strlen($b)) continue;
            $bits = $bits === null ? strlen($a) * 8 : (int)$bits;
            $bytes = intdiv($bits, 8); $rest = $bits % 8;
            if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) continue;
            if ($rest === 0 || ((ord($a[$bytes]) ^ ord($b[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0) return true;
        }
        return false;
    }

    private function throttled(string $ip): int
    {
        $f = "$this->dir/throttle.json"; $t = json_decode((string)@file_get_contents($f), true) ?: [];
        $recent = array_filter($t[$ip] ?? [], fn($ts) => $ts > time() - 900);
        return count($recent) >= 5 ? 900 - (time() - min($recent)) : 0;
    }

    private function failed(string $ip): void
    {
        $f = "$this->dir/throttle.json"; $t = json_decode((string)@file_get_contents($f), true) ?: [];
        foreach ($t as $k => $v) { $t[$k] = array_values(array_filter($v, fn($ts) => $ts > time() - 86400)); if (!$t[$k]) unset($t[$k]); }
        $t[$ip][] = time();
        JsonFile::write($f, $t);
    }

    /** Authenticator code, each 30 s step usable once. */
    private function codeOk(string $secret, string $code): bool
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6 || $secret === '') return false;
        $c = $this->conf(); $now = intdiv(time(), 30);
        foreach ([0, -1, 1] as $d) {
            $step = $now + $d;
            if ($step <= (int)($c['totp_last'] ?? 0)) continue;
            if (hash_equals(Auth::totp($secret, $step), $code)) { $c['totp_last'] = $step; $this->saveConf($c); return true; }
        }
        return false;
    }

    private function startSession(): void
    {
        $dir = "$this->dir/sessions"; if (!is_dir($dir)) mkdir($dir, 0700);
        session_save_path($dir);
        session_name('talixio_admin');
        session_set_cookie_params(['lifetime' => 0, 'path' => Config::basePath() . '/', 'httponly' => true, 'samesite' => 'Strict',
            'secure' => Auth::https()]);
        ini_set('session.gc_maxlifetime', '43200');
        ini_set('session.use_strict_mode', '1'); // 1.68.3: an id this server did not make is replaced, never adopted
        session_start();
    }

    // ---------- agent ----------

    private function agent(string $method, string $path, ?array $body = null, int $timeout = 300): array
    {
        [$code, $out, $e] = Http::raw(rtrim($this->agentUrl, '/') . $path, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Agent-Token: ' . $this->agentToken]] + ($body !== null ? [CURLOPT_POSTFIELDS => json_encode($body)] : []));
        if ($code === 0) $this->fail(502, "The agent is not reachable: $e");
        $d = json_decode($out, true) ?: [];
        if ($code === 404 && ($d['error'] ?? '') === 'not found') $this->fail(502, 'The agent runs an older version than this page: run the update again from this page, or install-stack.sh on the server.');
        if ($code >= 400) $this->fail(in_array($code, [400, Fleet::KEPT_DATA], true) ? $code : 502, $d['error'] ?? "agent error $code");
        return $d;
    }

    // ---------- requests ----------

    public function handle(string $method, string $path): void
    {
        // 1.69.3: the container's own healthcheck, from inside it. REMOTE_ADDR itself (never a forwarded header), and no
        // forwarded header at all: Caddy is another container, so nothing from outside arrives from loopback. No data.
        $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        if ($path === '/health' && in_array($remote, ['127.0.0.1', '::1'], true) && !isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); echo 'ok'; return;
        }
        try { $c = $this->conf(); }
        catch (AdminConfBroken) { http_response_code(503); header('Content-Type: text/plain; charset=utf-8'); echo 'The admin settings do not read: see the container log.'; return; }
        if (!self::ipAllowed(Auth::clientIp(), $c['allow_ips'] ?? [])) { http_response_code(403); echo 'Not allowed from this address.'; return; }
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'");
        header('Referrer-Policy: same-origin');
        if (!str_starts_with($path, '/api/')) {
            $root = dirname(__DIR__, 2) . '/web';
            $file = str_replace('/v/' . Web::assetVersion() . '/', '/', $path); // the address of this version, kept by the browser (AppScript)
            if ($file === '/admin.js') { header('Content-Type: text/javascript; charset=utf-8'); header('Cache-Control: ' . AppScript::cacheControl($path)); echo AppScript::source(AppScript::ADMIN); return; }
            $static = ['/admin.css' => ['admin/admin.css', 'text/css'], '/qrcode.js' => ['public/vendor/qrcode.js', 'text/javascript'], '/icon.svg' => ['public/icon.svg', 'image/svg+xml'],
                '/i18n.js' => ['public/i18n.js', 'text/javascript'], '/i18n/fr.js' => ['public/i18n/fr.js', 'text/javascript'],
                '/app.css' => ['public/app.css', 'text/css'], '/icons.js' => ['public/icons.js', 'text/javascript']]; // the assistant's own look and icons
            foreach (['geist-latin-wght-normal', 'geist-mono-latin-wght-normal'] as $font) $static["/vendor/geist-5.3.0/$font.woff2"] = ["public/vendor/geist-5.3.0/$font.woff2", 'font/woff2'];
            if (isset($static[$file])) { header('Content-Type: ' . $static[$file][1] . '; charset=utf-8'); header('Cache-Control: ' . AppScript::cacheControl($path)); readfile("$root/" . $static[$file][0]); return; }
            header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-cache');
            $html = str_replace(['src="', 'stylesheet" href="'], ['src="v/' . Web::assetVersion() . '/', 'stylesheet" href="v/' . Web::assetVersion() . '/'], (string)file_get_contents("$root/admin/admin.html"));
            echo preg_replace('/<head>/', '<head><base href="' . htmlspecialchars(Config::basePath() . '/') . '">', $html, 1);
            return;
        }
        $this->startSession();
        try {
            if ($method === 'POST' && ($_SERVER['HTTP_X_TALIXIO'] ?? '') !== '1') $this->fail(403, 'missing request header');
            $b = json_decode(Body::read(self::MAX_BODY) ?? $this->fail(413, 'Request too large.'), true) ?: [];
            $ip = Auth::clientIp();
            $configured = !empty($c['password_hash']);
            // ----- first visit: setup -----
            if ($path === '/api/me') { $this->json(['configured' => $configured, 'signed_in' => !empty($_SESSION['admin']) && ($_SESSION['gen'] ?? '') === ($c['gen'] ?? '')]); return; }
            if ($path === '/api/setup' && $method === 'POST') {
                if ($configured) $this->fail(400, 'Already set up.');
                if (($w = $this->throttled($ip)) > 0) $this->fail(429, 'Too many attempts. Try again in ' . ceil($w / 60) . ' min.');
                $want = (string)($c['setup_code'] ?? ''); // S3: no code on file is no way in (hash_equals('', '') is true)
                if ($want === '' || !hash_equals($want, strtoupper(trim((string)($b['setup_code'] ?? ''))))) { $this->failed($ip); $this->fail(401, 'Wrong setup code (see: docker logs talixio-admin).'); }
                if (empty($b['password'])) { // step 1: the authenticator secret to scan
                    $_SESSION['pending_secret'] ??= Auth::newSecret();
                    $this->json(['secret' => $_SESSION['pending_secret'], 'uri' => 'otpauth://totp/' . rawurlencode('Talixio admin') . '?secret=' . $_SESSION['pending_secret'] . '&issuer=Talixio']);
                    return;
                }
                if (mb_strlen((string)$b['password']) < 12) $this->fail(400, 'The password needs at least 12 characters.');
                $secret = (string)($_SESSION['pending_secret'] ?? '');
                if (!$this->codeOk($secret, (string)($b['code'] ?? ''))) $this->fail(400, 'That code is not right: check the time on your phone and try the next one.');
                $c = $this->conf();
                $c = ['password_hash' => password_hash((string)$b['password'], PASSWORD_DEFAULT), 'totp_secret' => $secret, 'gen' => bin2hex(random_bytes(8)), 'allow_ips' => [], 'totp_last' => $c['totp_last'] ?? 0];
                $this->saveConf($c);
                unset($_SESSION['pending_secret']);
                session_regenerate_id(true); $_SESSION['admin'] = true; $_SESSION['gen'] = $c['gen'];
                $this->audit('admin set up');
                $this->json(['ok' => true]);
                return;
            }
            if ($path === '/api/login' && $method === 'POST') {
                if (!$configured) $this->fail(400, 'Not set up yet.');
                if (($w = $this->throttled($ip)) > 0) $this->fail(429, 'Too many attempts. Try again in ' . ceil($w / 60) . ' min.');
                if (!password_verify((string)($b['password'] ?? ''), $c['password_hash']) || !$this->codeOk($c['totp_secret'], (string)($b['code'] ?? ''))) {
                    $this->failed($ip); $this->audit('sign-in failed'); $this->fail(401, 'Wrong password or code.');
                }
                session_regenerate_id(true); $_SESSION['admin'] = true; $_SESSION['gen'] = $c['gen'];
                $this->audit('signed in');
                $this->json(['ok' => true]);
                return;
            }
            if (empty($_SESSION['admin']) || ($_SESSION['gen'] ?? '') !== ($c['gen'] ?? '')) $this->fail(401, 'Please sign in.');
            session_write_close();
            $this->route($method, $path, $b);
        } catch (AdminError $e) {
            $this->json(['error' => $e->getMessage()], $e->getCode() ?: 400);
        } catch (\Throwable $e) {
            error_log('admin: ' . $e->getMessage());
            $this->json(['error' => $e->getMessage()], 500);
        }
    }

    private function route(string $m, string $path, array $b): void
    {
        $mm = [];
        if ($path === '/api/logout' && $m === 'POST') { session_start(); session_destroy(); $this->json(['ok' => true]); return; }
        if ($path === '/api/state') {
            $inst = $this->agent('GET', '/instances');
            $this->json($inst + ['server' => $this->agent('GET', '/server'), 'job' => $this->agent('GET', '/job'), 'allow_ips' => $this->conf()['allow_ips'] ?? [], 'proxy_entries' => self::proxyEntries($this->conf()['allow_ips'] ?? [], Auth::proxyHops()), 'my_ip' => Auth::clientIp(), 'version' => Version::get()]);
            return;
        }
        if ($path === '/api/check-update') { $this->json($this->agent('GET', '/check-update?' . http_build_query(['branch' => (string)($_GET['branch'] ?? 'main')]), null, 120)); return; }
        if ($path === '/api/night') { $this->json($this->agent('GET', '/night')); return; }
        if ($path === '/api/job') { $this->json($this->agent('GET', '/job')); return; }
        if ($path === '/api/store') { $this->json($this->agent('GET', '/store', null, 300)); return; } // collects what assistants sent
        if ($path === '/api/store/decide' && $m === 'POST') {
            $r = $this->agent('POST', '/store/decide', array_intersect_key($b, array_flip(['id', 'approve', 'note'])), 60);
            $sub = (array)($r['submission'] ?? []);
            $this->audit(!empty($b['approve']) ? 'store item approved' : 'store item rejected', ['id' => (string)($b['id'] ?? ''), 'name' => $sub['name'] ?? '', 'from' => $sub['instance'] ?? '']);
            $this->json($r);
            return;
        }
        if ($path === '/api/store/add' && $m === 'POST') {
            $r = $this->agent('POST', '/store/add', ['kind' => (string)($b['kind'] ?? ''), 'data' => (array)($b['data'] ?? [])], 60);
            $this->audit('store item added', ['id' => $r['id'] ?? '', 'name' => mb_substr((string)($b['data']['name'] ?? ''), 0, 60)]);
            $this->json($r);
            return;
        }
        if ($path === '/api/store/add-faq' && $m === 'POST') {
            $r = $this->agent('POST', '/store/add-faq', [], 60);
            $this->audit('store connectors added from the FAQ', ['count' => (int)($r['added'] ?? 0)]);
            $this->json($r);
            return;
        }
        if ($path === '/api/store/remove' && $m === 'POST') {
            $r = $this->agent('POST', '/store/remove', ['id' => (string)($b['id'] ?? '')]);
            $this->audit('store item removed', ['id' => (string)($b['id'] ?? '')]);
            $this->json($r);
            return;
        }
        if ($path === '/api/audit') {
            $lines = array_slice(file("$this->dir/audit.log", FILE_IGNORE_NEW_LINES) ?: [], -200);
            $this->json(['entries' => array_reverse(array_map(fn($l) => json_decode($l, true), $lines))]);
            return;
        }
        if ($path === '/api/instances' && $m === 'POST') {
            $r = $this->agent('POST', '/instances', array_intersect_key($b, array_flip(['id', 'name', 'email', 'memory_mb', 'cpus', 'kept_data'])));
            $this->audit('instance created', ['id' => $r['id'] ?? ''] + (!empty($b['kept_data']) ? ['kept_data' => true] : []));
            $this->json($r);
            return;
        }
        if (preg_match('#^/api/instances/([a-z0-9-]+)/(' . Fleet::ACTIONS . ')$#', $path, $mm) && $m === 'POST') {
            [, $id, $act] = $mm;
            if ($act === 'remove' && ($b['confirm'] ?? '') !== $id) $this->fail(400, "Type the identifier ($id) to confirm.");
            $r = $this->agent('POST', "/instances/$id/$act", array_intersect_key($b, array_flip(['memory_mb', 'cpus', 'delete_data', 'all', 'links', 'name', 'email', 'on', 'server', 'trade', 'ai_monthly', 'without', 'signin', 'lang', 'new', 'rules', 'ai_pack'])), 1000);
            $this->audit("instance $act", ['id' => $id] + ($act === 'remove' ? ['delete_data' => !empty($b['delete_data'])] : []) + ($act === 'limits' ? array_intersect_key($b, array_flip(['memory_mb', 'cpus'])) : [])
                + ($act === 'rename' ? ['name' => mb_substr(trim((string)($b['name'] ?? '')), 0, 80)] : [])
                + ($act === 'links' ? ['links' => array_values(array_map('strval', (array)($b['links'] ?? [])))] : [])
                + ($act === 'sandbox' ? ['on' => !empty($b['on'])] : [])
                + ($act === 'offer' ? ['trade' => mb_substr((string)($b['trade'] ?? ''), 0, 40), 'ai_monthly' => (float)($b['ai_monthly'] ?? 0), 'without' => implode(',', array_map(fn($f) => mb_substr((string)$f, 0, 20), array_slice((array)($b['without'] ?? []), 0, 20)))] : [])
                + ($act === 'signin' ? ['rules' => mb_substr((string)json_encode($b['signin'] ?? []), 0, 200)] : [])
                + ($act === 'rules' ? ['rules' => mb_substr((string)json_encode($b['rules'] ?? []), 0, 400), 'ai_pack' => mb_substr((string)($b['ai_pack'] ?? ''), 0, 40)] : [])
                + ($act === 'web-server' ? ['server' => mb_substr((string)($b['server'] ?? ''), 0, 20)] : []));
            $this->json($r);
            return;
        }
        if (preg_match('#^/api/clients/([a-z0-9-]+)/add$#', $path, $mm) && $m === 'POST') { // someone more in a client, within its places: the agent checks (FleetColleagues)
            $r = $this->agent('POST', "/clients/$mm[1]/add", array_intersect_key($b, array_flip(['name', 'email', 'lang'])), 1000);
            $this->audit('person added to a client', ['id' => $mm[1], 'answer' => (string)($r['answer'] ?? '')]);
            $this->json($r);
            return;
        }
        if (preg_match('#^/api/clients/([a-z0-9-]+)/house$#', $path, $mm) && $m === 'POST') { // 1.257.0: what a firm decides for its people, set by the administrator
            $what = mb_substr((string)($b['what'] ?? ''), 0, 20);
            $r = $this->agent('POST', "/clients/$mm[1]/house", ['what' => $what, 'value' => (array)($b['value'] ?? [])], 1000);
            $this->audit('rules of a client changed', ['id' => $mm[1], 'what' => $what] + ($what === 'rules' ? ['rules' => mb_substr((string)json_encode($b['value'] ?? []), 0, 400)] : [])); // a key: never
            $this->json($r);
            return;
        }
        if (preg_match('#^/api/ai-packs/([a-z0-9-]+)$#', $path, $mm) && $m === 'POST') {
            $r = $this->agent('POST', "/ai-packs/$mm[1]", ['pack' => isset($b['pack']) ? (array)$b['pack'] : null], 1000);
            $this->audit(isset($b['pack']) ? 'AI pack changed' : 'AI pack removed', ['id' => $mm[1]]);
            $this->json($r);
            return;
        }
        if ($path === '/api/settings' && $m === 'POST') {
            $r = $this->agent('POST', '/settings', array_intersect_key($b, array_flip(['rules', 'law', 'domain', 'mode', 'memory_mb', 'cpus', 'ollama', 'ollama_model', 'google_client_id', 'google_client_secret', 'email_authserv', 'eu_provider', 'eu_key', 'eu_url', 'eu_only', 'eu_lock_mode', 'eu_lock_hosts', 'inventory_url', 'inventory_key', 'inventory_ip', 'auto_update', 'auto_update_tz', 'auto_update_tell', 'mail'])), 1000);
            $this->audit('settings changed', ['keys' => array_keys($b)]); // names only, never the values
            $this->json($r);
            return;
        }
        if ($path === '/api/allow-ips' && $m === 'POST') {
            $list = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string)($b['list'] ?? ''))), 'strlen'));
            foreach ($list as $x) if (@inet_pton(explode('/', $x)[0]) === false) $this->fail(400, "Not an address: $x");
            if ($list && !self::ipAllowed(Auth::clientIp(), $list)) $this->fail(400, 'Your current address (' . Auth::clientIp() . ') is not in the list: you would lock yourself out.');
            $c = $this->conf(); $c['allow_ips'] = $list; $this->saveConf($c);
            $this->audit('allowed addresses changed', ['list' => $list]);
            $this->json(['allow_ips' => $list, 'proxy_entries' => self::proxyEntries($list, Auth::proxyHops())]);
            return;
        }
        if ($path === '/api/password' && $m === 'POST') {
            $c = $this->conf();
            if (!password_verify((string)($b['current'] ?? ''), $c['password_hash']) || !$this->codeOk($c['totp_secret'], (string)($b['code'] ?? ''))) $this->fail(400, 'Wrong current password or code.');
            if (mb_strlen((string)($b['new'] ?? '')) < 12) $this->fail(400, 'The password needs at least 12 characters.');
            $c = $this->conf(); $c['password_hash'] = password_hash((string)$b['new'], PASSWORD_DEFAULT); $c['gen'] = bin2hex(random_bytes(8)); $this->saveConf($c);
            $this->audit('admin password changed');
            $this->json(['ok' => true]);
            return;
        }
        if ($path === '/api/transfer' && $m === 'POST') { // an assistant from another server (Transfer), new or over an existing one
            $this->agent('POST', '/transfer', ['id' => (string)($b['id'] ?? ''), 'name' => (string)($b['name'] ?? ''), 'source' => trim((string)($b['source'] ?? '')),
                'code' => trim((string)($b['code'] ?? '')), 'final' => !empty($b['final'])]);
            $this->audit('transfer in', ['id' => (string)($b['id'] ?? ''), 'source' => (string)($b['source'] ?? ''), 'final' => !empty($b['final'])]);
            $this->json(['ok' => true]);
            return;
        }
        if ($path === '/api/service' && $m === 'POST') { // one of the optional services on or off: the agent knows the list
            $ask = ['id' => (string)($b['id'] ?? ''), 'on' => !empty($b['on']), 'model' => (string)($b['model'] ?? ''), 'delete' => !empty($b['delete']), 'raise' => !empty($b['raise'])];
            $this->agent('POST', '/service', $ask);
            $this->audit($ask['on'] ? 'service turned on' : 'service turned off', array_filter($ask));
            $this->json(['ok' => true]);
            return;
        }
        foreach (['update', 'rollback', 'pull-model', 'clean'] as $long) {
            if ($path === "/api/$long" && $m === 'POST') {
                $arg = match ($long) { 'update' => ['branch' => (string)($b['branch'] ?? 'main')], 'pull-model' => ['model' => (string)($b['model'] ?? '')], default => [] };
                $this->agent('POST', "/$long", $arg);
                $this->audit($long, $arg);
                $this->json(['ok' => true]);
                return;
            }
        }
        $this->fail(404, 'not found');
    }
}
