<?php
declare(strict_types=1);
// Shared by tests/run.php and the files in tests/more/ (each of those also runs alone: php tests/more/<file>.php).
require_once __DIR__ . '/../src/autoload.php';
require_once __DIR__ . '/fakes/FakeClaudeCli.php'; // a test fake, kept out of src (1.68.1)

/** Runs $fn with these environment variables, then puts back the ones that were there (a test file never leaks its settings into the next). */
function with_env(array $env, callable $fn): mixed
{
    $was = [];
    foreach ($env as $k => $v) { $was[$k] = getenv($k); putenv("$k=$v"); }
    try { return $fn(); } finally { foreach ($was as $k => $v) putenv($v === false ? $k : "$k=$v"); }
}

$GLOBALS['fails'] ??= 0;
$GLOBALS['skips'] ??= 0;
// a PHP warning or notice in the code under test is a failure, not noise in the output (audit Q26); @-silenced ones are on purpose
if (empty($GLOBALS['strictWarnings'])) {
    $GLOBALS['strictWarnings'] = true;
    set_error_handler(function (int $no, string $msg, string $file, int $line): bool {
        if (!(error_reporting() & $no)) return false;
        echo "FAIL php warning: $msg  -> $file:$line\n";
        $GLOBALS['fails']++;
        return true;
    });
}
/** Checks that need a program: false, with a SKIP line counted in the summary, when it is not on the PATH (1.68.1). */
function need(string $bin, string $what): bool
{
    if (trim((string)shell_exec('command -v ' . escapeshellarg($bin) . ' 2>/dev/null')) !== '') return true;
    echo "SKIP $what (no $bin)\n";
    $GLOBALS['skips']++;
    return false;
}
function tap_tmp(string $content): string { $t = tempnam(sys_get_temp_dir(), 'tt'); file_put_contents($t, $content); return $t; }
function check(string $name, bool $ok, string $detail = ''): void {
    echo ($ok ? "ok   " : "FAIL ") . $name . ($ok || $detail === '' ? '' : "  -> $detail") . "\n";
    if (!$ok) $GLOBALS['fails']++;
}
/** Every PHP file of src/, its sub-folders included: what the checks that read the code go through. */
function src_files(): array
{
    $out = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . '/src', FilesystemIterator::SKIP_DOTS)) as $f) if ($f->getExtension() === 'php') $out[] = $f->getPathname();
    sort($out);
    return $out;
}
// A file of tests/more/ run on its own (php tests/more/x.php) ends with the summary and its exit code, even when it does not
// call tests_done() itself: a failed check must never exit 0. The exit comes last, after the servers and folders are cleaned.
if (PHP_SAPI === 'cli' && dirname((string)realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? ''))) === __DIR__ . '/more' && empty($GLOBALS['alone'])) {
    $GLOBALS['alone'] = getmypid();
    register_shutdown_function(function (): void {
        $fatal = in_array(error_get_last()['type'] ?? 0, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true); // PHP's own exit code (255) stands
        if ($GLOBALS['alone'] === getmypid() && empty($GLOBALS['done']) && !$fatal) register_shutdown_function('tests_done');
    });
}
/** Ends a test file run on its own: prints the summary and sets the exit code. */
function tests_done(): void
{
    $GLOBALS['done'] = true;
    $me = (string)realpath((string)$_SERVER['SCRIPT_FILENAME']); $by = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['file'] ?? $me; // no file: called at the end of the script
    if (is_file($me)) check('every file of the suite ran: only the one started ends it', $by === $me, basename($by) . ' stopped the others'); // not for php -r
    $sk = $GLOBALS['skips'] ? " ({$GLOBALS['skips']} skipped)" : '';
    echo $GLOBALS['fails'] ? "\n{$GLOBALS['fails']} FAILED$sk\n" : "\nall passed$sk\n";
    exit($GLOBALS['fails'] ? 1 : 0);
}
function free_port(): int // asks the OS for a free port instead of guessing
{
    $sock = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int)substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
    fclose($sock);
    return $port;
}
function wait_port(int $port): void { for ($i = 0; $i < 50; $i++) { $c = @fsockopen('127.0.0.1', $port); if ($c) { fclose($c); return; } usleep(50000); } }
/** A fresh temp data directory, removed when the process ends. */
function test_dir(string $name): string
{
    $d = sys_get_temp_dir() . "/talixio-$name-" . getmypid() . '-' . bin2hex(random_bytes(3));
    @mkdir($d, 0777, true);
    register_shutdown_function(fn() => exec('rm -rf ' . escapeshellarg($d)));
    return $d;
}
/**
 * 1.72.6: the server the web app runs on in the tests, from TALIXIO_TEST_SERVER: php (php -S, the default) or frankenphp
 * (FrankenPHP with deploy/frankenphp/Caddyfile, started by deploy/talixio-web.sh as in production; the binary from
 * TALIXIO_FRANKENPHP or the PATH). Anything else stops the run: a typo must not quietly test php -S twice.
 */
function test_server(): string
{
    $s = getenv('TALIXIO_TEST_SERVER') ?: 'php';
    if (!in_array($s, ['php', 'frankenphp'], true)) { fwrite(STDERR, "TALIXIO_TEST_SERVER must be php or frankenphp, not '$s'\n"); exit(2); }
    return $s;
}
/**
 * [command, extra environment] that start the web app on 127.0.0.1:$port with the test server. $dataDir holds Caddy's
 * folders. $production: with the php.ini limits production uses (deploy/talixio-web.sh's -d flags, the Caddyfile as it
 * is). Without it, the limits are PHP's own defaults on both servers (2 MB per file, 8 MB per request), which the
 * upload and share tests rely on: FrankenPHP then gets a copy of the Caddyfile with those two values changed.
 */
function web_server_cmd(int $port, string $dataDir, ?string $router = null, bool $production = false): array
{
    $root = dirname(__DIR__);
    if (test_server() === 'php') {
        // a coverage run (tests/coverage.php) swaps the router for one that records, and its ini must reach the server too
        $router = getenv('TALIXIO_TEST_ROUTER') ?: $router;
        $ini = getenv('PHP_INI_SCAN_DIR') !== false ? ['PHP_INI_SCAN_DIR' => getenv('PHP_INI_SCAN_DIR')] : [];
        preg_match_all('/-d (\S+)/', $production ? (string)file_get_contents("$root/deploy/talixio-web.sh") : '', $m);
        return [array_merge([PHP_BINARY], ...array_map(fn($v) => ['-d', $v], $m[1]), ...[['-S', "127.0.0.1:$port", '-t', "$root/web/public", $router ?? "$root/web/router.php"]]), $ini];
    }
    if ($router !== null && $router !== "$root/web/router.php") { fwrite(STDERR, "a custom router ($router) only runs on php -S\n"); exit(2); }
    $env = ['TALIXIO_WEB_SERVER' => 'frankenphp', 'TALIXIO_WEB_BIND' => "127.0.0.1:$port", 'TALIXIO_ROOT' => $root,
        'XDG_CONFIG_HOME' => "$dataDir/.caddy", 'XDG_DATA_HOME' => "$dataDir/.caddy"];
    if (!$production) {
        @mkdir("$dataDir/.caddy", 0700, true);
        $c = (string)file_get_contents("$root/deploy/frankenphp/Caddyfile");
        $c = str_replace(['php_ini upload_max_filesize 500M', 'php_ini post_max_size 510M'], ['php_ini upload_max_filesize 2M', 'php_ini post_max_size 8M'], $c, $n);
        if ($n !== 2) { fwrite(STDERR, "the Caddyfile's upload limits changed: update web_server_cmd()\n"); exit(2); }
        file_put_contents("$dataDir/.caddy/Caddyfile", $c);
        $env['TALIXIO_CADDYFILE'] = "$dataDir/.caddy/Caddyfile";
    }
    if (getenv('TALIXIO_FRANKENPHP')) $env['TALIXIO_FRANKENPHP'] = getenv('TALIXIO_FRANKENPHP');
    return [['sh', "$root/deploy/talixio-web.sh"], $env];
}
/** Waits until something listens on the port: php -S starts in milliseconds, FrankenPHP in about a second. */
function wait_web(int $port): void { for ($i = 0; $i < 200; $i++) { $c = @fsockopen('127.0.0.1', $port); if ($c) { fclose($c); return; } usleep(50000); } }

/**
 * Starts the web app on a free port with this environment; stopped when the process ends.
 * Returns a JSON client: $call(path, body|null, jar, method, headers) -> decoded body + _code (+ _raw, _headers, _port).
 */
function web_app(string $dataDir, array $env = [], string $router = 'web/router.php'): \Closure
{
    $port = free_port();
    $root = dirname(__DIR__);
    [$cmd, $senv] = web_server_cmd($port, $dataDir, "$root/$router");
    $p = proc_open($cmd,
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', "$dataDir/web.log", 'w'], 2 => ['file', "$dataDir/web.log", 'a']], $pp, null,
        $env + $senv + ['TALIXIO_DATA_DIR' => $dataDir, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'PATH' => getenv('PATH')]);
    register_shutdown_function(function () use ($p) { proc_terminate($p); proc_close($p); });
    wait_web($port);
    return function (string $path, ?array $body = null, string $jar = 'a', string $method = '', array $headers = []) use ($port, $dataDir) {
        $ch = curl_init("http://127.0.0.1:$port$path");
        $hdr = [];
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => "$dataDir/ck-$jar", CURLOPT_COOKIEFILE => "$dataDir/ck-$jar", CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => array_merge(['X-Talixio: 1', 'Content-Type: application/json'], preg_grep('/^X-Forwarded-For:/i', $headers) ? [] : ['X-Forwarded-For: 203.0.113.7'], $headers),
            CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$hdr) { if (str_contains($h, ':')) { [$k, $v] = explode(':', $h, 2); $hdr[strtolower(trim($k))] = trim($v); } return strlen($h); }]
            + ($body !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body)] : [])
            + ($method !== '' ? [CURLOPT_CUSTOMREQUEST => $method] : []));
        $raw = (string)curl_exec($ch);
        $out = json_decode($raw, true);
        $out = is_array($out) ? $out : [];
        $out['_code'] = curl_getinfo($ch, CURLINFO_HTTP_CODE); $out['_raw'] = $raw; $out['_headers'] = $hdr; $out['_port'] = $port; // php -S echoes a Host header, FrankenPHP does not
        curl_close($ch);
        return $out;
    };
}

/**
 * A fake master of my agent team (tests/fakes/team_master.php), with a certificate made here as the master makes its own;
 * stopped when the process ends. @return array{0:int, 1:string, 2:string} its port, its certificate's fingerprint, its log
 */
function team_master(string $d): array
{
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'talixio-master'], $key, ['digest_alg' => 'sha256']), null, $key, 2, ['digest_alg' => 'sha256']);
    openssl_x509_export($cert, $certPem); openssl_pkey_export($key, $keyPem);
    file_put_contents("$d/master.pem", $certPem . $keyPem);
    $port = free_port(); $log = "$d/requests.log"; touch($log);
    $p = proc_open([PHP_BINARY, __DIR__ . '/fakes/team_master.php', (string)$port, "$d/master.pem", $log], [1 => ['file', '/dev/null', 'w'], 2 => ['file', "$d/err", 'w']], $pipes);
    register_shutdown_function(function () use ($p) { proc_terminate($p); proc_close($p); });
    wait_port($port);
    return [$port, hash('sha256', base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $certPem))), $log];
}

/** A GitHub workflow without its comment lines, '' when it is not there. */
function workflow_code(string $name): string
{
    return (string)preg_replace('/^\s*#.*$/m', '', (string)@file_get_contents(dirname(__DIR__) . "/.github/workflows/$name.yml"));
}

/** The actions of a workflow that are not pinned by their full commit with the version beside it; ['none'] when it uses none. */
function workflow_loose_actions(string $code): array
{
    preg_match_all('/uses:\s*(\S+)(.*)$/m', $code, $u, PREG_SET_ORDER);
    $loose = array_filter($u, fn($x) => !preg_match('#^[\w.-]+/[\w.-]+@[0-9a-f]{40}$#', $x[1]) || !preg_match('/#\s*v\d/', $x[2]));
    return $u === [] ? ['none'] : array_values(array_column($loose, 1));
}

/** A scriptable model: $fake->script = fn($last, $tools, $onUsage, $context, $messages, $onEvent) => 'reply'. */
final class FakeModel implements \Talixio\Provider {
    public array $calls = [];
    /** @var callable */ public $script;
    public function complete(string $system, string $context, array $messages, \Talixio\Tools $tools, callable $onUsage, ?callable $onEvent = null): string {
        $this->calls[] = compact('system', 'context', 'messages') + ['tools' => $tools->names()];
        return ($this->script)(\Talixio\Content::text(end($messages)["content"]), $tools, $onUsage, $context, $messages, $onEvent);
    }
}
