<?php
declare(strict_types=1);
// 1.72.6 (FrankenPHP step 1c, docs/design/frankenphp.md, "What can break"): what the web server itself must get right,
// run against the server TALIXIO_TEST_SERVER names (php, the default, or frankenphp). The same checks pass on both or
// the move waits. Over HTTP, never through the PHP code alone: routes and headers, sessions across a restart and between
// two assistants under one address, a stream that arrives as it is written, forwarded headers, the image's healthcheck,
// request noise in the logs, and no outside call from the server. The size and time limits run with TALIXIO_SLOW=1.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Fleet};

$root = dirname(__DIR__, 2);
$server = test_server();
$d = test_dir("servers-$server");
$start = function (string $dir, array $env = [], ?int $port = null) {
    @mkdir($dir, 0777, true);
    $port ??= free_port();
    [$cmd, $senv] = web_server_cmd($port, $dir, null, true); // production's limits
    $p = proc_open($cmd, [0 => ['file', '/dev/null', 'r'], 1 => ['file', "$dir/web.log", 'a'], 2 => ['file', "$dir/web.log", 'a']], $pp, null,
        $senv + $env + ['TALIXIO_DATA_DIR' => $dir, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none',
            'TALIXIO_WEB_PASSWORD' => 'pw', 'PATH' => getenv('PATH')]);
    wait_web($port);
    return ['p' => $p, 'port' => $port, 'dir' => $dir];
};
$stop = function (array $s): void {
    $st = proc_get_status($s['p']);
    if ($st['running']) { posix_kill($st['pid'], 15); exec('pkill -TERM -P ' . (int)$st['pid'] . ' 2>/dev/null'); }
    proc_close($s['p']);
    for ($i = 0; $i < 100 && @fsockopen('127.0.0.1', $s['port']); $i++) usleep(50000); // the port is free again
};
// one request: [code, headers (lowercase), body]; $jar is a cookie file, shared by every port of 127.0.0.1 as a browser would
$req = function (int $port, string $path, ?array $body = null, string $jar = '', array $headers = [], array $opt = []) {
    $ch = curl_init("http://127.0.0.1:$port$path");
    $hdr = [];
    curl_setopt_array($ch, $opt + [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_PATH_AS_IS => true,
        CURLOPT_HTTPHEADER => array_merge(['X-Talixio: 1'], $body !== null ? ['Content-Type: application/json'] : [], $headers),
        CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$hdr) { if (str_contains($h, ':')) { [$k, $v] = explode(':', $h, 2); $hdr[strtolower(trim($k))] = trim($v); } return strlen($h); }]
        + ($jar !== '' ? [CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar] : [])
        + ($body !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body)] : []));
    $raw = (string)curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, $hdr, $raw];
};

// ---------- the switch itself: a typo stops the run instead of testing php -S twice ----------
exec('TALIXIO_TEST_SERVER=phpp ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('require ' . var_export("$root/tests/helpers.php", true) . '; web_server_cmd(1, "/tmp"); echo "ran";') . ' 2>&1', $o, $rc);
check("servers ($server): an unknown TALIXIO_TEST_SERVER stops the PHP run", $rc === 2 && !in_array('ran', $o, true), "$rc " . implode(' ', $o));
$o = [];
exec('cd ' . escapeshellarg("$root/tests/browser") . ' && TALIXIO_TEST_SERVER=frankenphpp node -e ' . escapeshellarg('import("./server.mjs").then(() => console.log("ran"))') . ' 2>&1', $o, $rc);
check("servers ($server): and the browser run", $rc === 2 && !in_array('ran', $o, true), "$rc " . implode(' ', $o));

// ---------- routes and headers ----------
$a = $start("$d/a");
$pa = $a['port'];
[$c, $h, $b] = $req($pa, '/app.html');
check("servers ($server): app.html goes through Web::handle: its CSP and X-Frame-Options, never the raw file", $c === 200
    && str_contains($h['content-security-policy'] ?? '', "default-src") && isset($h['x-frame-options']) && $b !== file_get_contents("$root/web/public/app.html"), json_encode($h));
[$c, $h] = $req($pa, '/');
check("servers ($server): the page at / has its CSP too", $c === 200 && str_contains($h['content-security-policy'] ?? '', 'default-src'), json_encode($h));
[$c, $h, $b] = $req($pa, '/v/0123456789ab/app.js');
check("servers ($server): the versioned app.js: no-cache, JavaScript, the file", $c === 200 && ($h['cache-control'] ?? '') === 'no-cache'
    && str_contains($h['content-type'] ?? '', 'javascript') && $b === Talixio\AppScript::source(), json_encode($h));
foreach (['/app.js' => 'javascript', '/app.css' => 'text/css', '/icon.svg' => 'image/svg+xml', '/i18n/fr.js' => 'javascript'] as $f => $type) {
    [$c, $h, $b] = $req($pa, $f);
    check("servers ($server): $f is served as $type", $c === 200 && str_contains($h['content-type'] ?? '', $type) && $b === ($f === '/app.js' ? Talixio\AppScript::source() : file_get_contents("$root/web/public$f")), "$c " . json_encode($h));
}
[$c, $h, $b] = $req($pa, '/sw.js');
check("servers ($server): /sw.js (the service worker, from Web) is served", $c === 200 && str_contains($h['content-type'] ?? '', 'javascript') && $b !== '', "$c");
foreach (['/../src/Core/App.php', '/%2e%2e/src/Core/App.php', '/i18n/../../src/Core/App.php', '/../router.php', '/router.php', '/../../VERSION', '/.git/config'] as $bad) {
    [$c, , $b] = $req($pa, $bad);
    check("servers ($server): $bad gives nothing of the code", !str_contains($b, 'namespace Talixio') && !str_contains($b, 'Front controller') && !str_contains($b, '[core]')
        && !preg_match('/^\d+\.\d+\.\d+\s*$/', $b) && $c !== 500, "$c " . substr($b, 0, 80));
}
// the image's healthcheck, the command as the Dockerfile writes it
$hc = preg_match('/HEALTHCHECK [^\n]* CMD (curl [^\n|]*)/', (string)file_get_contents("$root/deploy/docker/base.Dockerfile"), $m) ? str_replace('127.0.0.1:8080', "127.0.0.1:$pa", trim($m[1])) : '';
exec("$hc 2>&1", $o, $rc);
check("servers ($server): the image's healthcheck passes", $hc !== '' && $rc === 0, "$hc: " . implode(' ', $o));

// ---------- sessions: across a restart, and two assistants under one address ----------
$jar = "$d/jar";
[$c] = $req($pa, '/api/login', ['password' => 'pw'], $jar);
[$c2] = $req($pa, '/api/settings', null, $jar);
check("servers ($server): signed in", $c === 200 && $c2 === 200, "$c $c2");
$stop($a);
$a = $start("$d/a", [], $pa);
[$c] = $req($pa, '/api/settings', null, $jar);
check("servers ($server): still signed in after the server restarts", $c === 200, "$c");
$bsrv = $start("$d/b", ['TALIXIO_INSTANCE' => 'other', 'TALIXIO_BASE_PATH' => 'other']);
[$c] = $req($bsrv['port'], '/api/settings', null, $jar);
check("servers ($server): the other assistant under the same address does not take that session", $c === 401, "$c");
[$c] = $req($pa, '/api/settings', null, $jar);
check("servers ($server): and the first one keeps it", $c === 200, "$c");
$stop($bsrv);

// ---------- a stream arrives as it is written ----------
$stop($a);
$a = $start("$d/a", ['TALIXIO_ECHO_DELAY_MS' => '120'], $pa);
$t0 = microtime(true); $first = null; $buf = '';
$ch = curl_init("http://127.0.0.1:$pa/api/chat");
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['text' => 'one two three', 'stream' => true]), CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 60,
    CURLOPT_HTTPHEADER => ['X-Talixio: 1', 'Content-Type: application/json'],
    CURLOPT_WRITEFUNCTION => function ($c, $chunk) use (&$first, &$buf, $t0) { $buf .= $chunk; if ($first === null && str_contains($buf, 'event: text')) $first = microtime(true) - $t0; return strlen($chunk); }]);
curl_exec($ch); $total = microtime(true) - $t0; curl_close($ch);
check("servers ($server): the stream ends with done", str_contains($buf, 'event: done'), substr($buf, -200));
check("servers ($server): the first words arrive long before the end (no buffering)", $first !== null && $total > 2 && $first < $total / 3, sprintf('first %.2fs, total %.2fs', $first ?? -1, $total));
$stop($a);

// ---------- forwarded headers ----------
$loginFails = function (string $dir) {
    $db = new \PDO("sqlite:$dir/talixio.db");
    return array_column($db->query("SELECT k FROM throttle WHERE k LIKE 'login:%' AND k != 'login:*'")->fetchAll(\PDO::FETCH_ASSOC), 'k');
};
$f = $start("$d/f");
$req($f['port'], '/api/login', ['password' => 'wrong'], '', ['X-Forwarded-For: 203.0.113.9']);
check("servers ($server): from a trusted proxy (this machine, by default), X-Forwarded-For names the visitor", $loginFails("$d/f") === ['login:203.0.113.9'], json_encode($loginFails("$d/f")));
// 1.72.19 (the assessor): Talixio's own lines reach the log the admin page shows on both servers, while Caddy's own is
// kept at WARN (a Log::info line: tests/more/agent_files.php)
for ($i = 0; $i < Talixio\Auth::MAX_FAILS; $i++) $req($f['port'], '/api/login', ['password' => 'wrong'], '', ['X-Forwarded-For: 203.0.113.7']);
$flog = (string)file_get_contents("$d/f/web.log");
check("servers ($server): a Log::warn line reaches the log", str_contains($flog, 'WARN web: sign-in locked for 203.0.113.7'), substr($flog, -400));
$stop($f);
$g = $start("$d/g", ['TALIXIO_TRUSTED_PROXIES' => '10.9.9.9']);
$req($g['port'], '/api/login', ['password' => 'wrong'], '', ['X-Forwarded-For: 203.0.113.9']);
check("servers ($server): from anyone else, a forged X-Forwarded-For is ignored: the address that connected counts", $loginFails("$d/g") === ['login:127.0.0.1'], json_encode($loginFails("$d/g")));
$stop($g);

// ---------- logs: no line per request; no outside call from the server ----------
$sink = stream_socket_server('tcp://127.0.0.1:0'); stream_set_blocking($sink, false);
$sinkUrl = 'http://' . stream_socket_get_name($sink, false);
$q = $start("$d/q", ['HTTP_PROXY' => $sinkUrl, 'HTTPS_PROXY' => $sinkUrl, 'http_proxy' => $sinkUrl, 'https_proxy' => $sinkUrl, 'ALL_PROXY' => $sinkUrl]);
$qj = "$d/qjar";
$req($q['port'], '/api/login', ['password' => 'pw'], $qj);
for ($i = 0; $i < 20; $i++) { $req($q['port'], '/api/settings', null, $qj); $req($q['port'], '/app.js'); }
[$c] = $req($q['port'], '/api/settings', null, $qj);
sleep(1);
$called = @stream_socket_accept($sink, 0);
check("servers ($server): it serves with every outside call sent to a dead end", $c === 200);
check("servers ($server): and it called nothing outside (no ACME, no update check)", $called === false);
putenv("TALIXIO_DATA_DIR=$d/q"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
check("servers ($server): the outside-request journal is empty", App::fromEnv()->privacy()->journalRows() === []);
$stop($q);
$log = array_filter(explode("\n", (string)file_get_contents("$d/q/web.log")), fn($l) => trim($l) !== '');
$left = Fleet::quiet($log);
check("servers ($server): 40 requests leave no request lines in the log the admin page shows", count($left) <= 3, count($log) . ' lines, kept: ' . implode(' | ', array_slice($left, 0, 5)));
check("servers ($server): and no PHP error", !preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/', implode("\n", $log)), implode("\n", array_slice($log, 0, 5)));

// ---------- size: a body over the limit, from someone not signed in (the attack: it ran the server out of memory) ----------
$l = $start("$d/l", ['TALIXIO_ECHO_DELAY_MS' => '8500']); // the echo reply has about 20 words: over 150 s
$lj = "$d/ljar";
$big = "$d/big.bin"; $fh = fopen($big, 'w'); ftruncate($fh, 600 * 1024 * 1024); fclose($fh);
foreach (['/api/files' => 'multipart', '/api/chat' => 'json', '/api/login' => 'json'] as $path => $kind) {
    $o = $kind === 'multipart' ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => ['file' => new \CURLFile($big)]]
        : [CURLOPT_UPLOAD => true, CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_INFILE => fopen($big, 'r'), CURLOPT_INFILESIZE => filesize($big)];
    [$c, , $b] = $req($l['port'], $path, null, '', $kind === 'multipart' ? [] : ['Content-Type: application/json'], $o + [CURLOPT_TIMEOUT => 120]);
    check("servers ($server): 600 MB posted to $path ($kind) is refused with 413", $c === 413, "$c " . substr($b, 0, 120));
}
// under the limit but far more than any JSON request: refused before it is read (it was read whole, then ran out of memory)
$fh = fopen($big, 'w'); ftruncate($fh, 300 * 1024 * 1024); fclose($fh);
clearstatcache(); // filesize() below must see 300 MB, not the 600 MB it saw before
foreach (['/api/login', '/api/chat', '/api/federation/push'] as $path) {
    [$c, , $b] = $req($l['port'], $path, null, '', ['Content-Type: application/json'],
        [CURLOPT_UPLOAD => true, CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_INFILE => fopen($big, 'r'), CURLOPT_INFILESIZE => filesize($big), CURLOPT_TIMEOUT => 120]);
    check("servers ($server): 300 MB of JSON posted to $path is refused with 413", $c === 413, "$c " . substr($b, 0, 120));
}
// 1.72.18: a warning PHP raises while it reads a request (here: more form fields than max_input_vars) went into the body on
// FrankenPHP, before the status: the answer turned into a 200 carrying the warning (CI, the agent file over the limit)
[$c, , $b] = $req($l['port'], '/api/login', null, '', ['Content-Type: application/x-www-form-urlencoded'],
    [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(array_fill_keys(array_map(fn($i) => "f$i", range(1, 1100)), 'x'))]);
check("servers ($server): a warning while PHP reads the request stays out of the answer, and the status stands", $c !== 200
    && is_array(json_decode($b, true)) && !preg_match('/Warning|<br/', $b), "$c " . substr($b, 0, 200));
unlink($big);
$req($l['port'], '/api/login', ['password' => 'pw'], $lj);
[$c2] = $req($l['port'], '/api/settings', null, $lj);
$llog = (string)@file_get_contents("$d/l/web.log");
check("servers ($server): and the server goes on, without running out of memory", $c2 === 200 && !str_contains($llog, 'Allowed memory size'), "$c2 " . substr($llog, -300));

// ---------- size and time (TALIXIO_SLOW=1) ----------
if (getenv('TALIXIO_SLOW') === '1') {
    $small = "$d/ok.bin"; $fh = fopen($small, 'w'); ftruncate($fh, 400 * 1024 * 1024); fclose($fh);
    [$c, , $b] = $req($l['port'], '/api/files', null, $lj, [], [CURLOPT_POST => true, CURLOPT_POSTFIELDS => ['file' => new \CURLFile($small, 'application/octet-stream', 'ok.bin')], CURLOPT_TIMEOUT => 300]);
    check("servers ($server): a 400 MB upload goes through", $c === 200 && str_contains($b, '"size":419430400'), "$c " . substr($b, 0, 200) . ' ' . substr((string)@file_get_contents("$d/l/web.log"), -400));
    $t0 = microtime(true);
    [$c, , $b] = $req($l['port'], '/api/chat', ['text' => 'one two three', 'stream' => true], $lj, [], [CURLOPT_TIMEOUT => 400]);
    check("servers ($server): a request that takes over 150 s still answers", $c === 200 && str_contains($b, 'event: done') && microtime(true) - $t0 > 150, sprintf('%d after %.0fs', $c, microtime(true) - $t0));
} else {
    echo "SKIP servers ($server): the 400 MB upload and the 150 s request (TALIXIO_SLOW=1)\n"; $GLOBALS['skips']++;
}
$stop($l);
