<?php
declare(strict_types=1);
// 1.72.22 (the assessor's night plan, item 2): every request body read whole is read up to a limit, as Web::jsonBody
// does since 1.72.6 (refused with 413 when its announced length is over, never read past the limit). Each route is sent
// a body one byte over its limit, announced (Content-Length) and not announced (chunked), and must answer 413; a body
// under it still goes through. The streaming routes (uploads, agent files, WebDAV PUT) are not concerned.
require_once __DIR__ . '/../helpers.php';
use Talixio\{AdminWeb, App, Body, Dav, Web};

$root = dirname(__DIR__, 2);
$d = test_dir('bodycap');

// one request: [status, body]; $chunked sends the body without a Content-Length
$send = function (string $url, string $method, string $body, array $headers = [], bool $chunked = false, array $opt = []): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, $opt + [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
        CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => array_merge(['X-Talixio: 1', 'Expect:'], $chunked ? ['Transfer-Encoding: chunked'] : [], $headers)]);
    $out = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$code, $out];
};
$over = fn(int $max) => str_repeat('a', $max + 1);

check('body caps: one shared reader, the limits stated', class_exists(Body::class) && defined(AdminWeb::class . '::MAX_BODY') && defined(Dav::class . '::MAX_XML')
    && defined(Web::class . '::MAX_RECORDING_PIECE') && defined(Web::class . '::MAX_AGENT_EVENT') && defined(Web::class . '::MAX_AGENT_REPORT'));
if (!class_exists(Body::class) || !defined(AdminWeb::class . '::MAX_BODY')) return;

// ---- the admin page: before signing in ----
$port = free_port();
$env = ['TALIXIO_ADMIN_DIR' => "$d/adm", 'TALIXIO_BASE_PATH' => 'admin', 'PATH' => getenv('PATH')];
if (getenv('PHP_INI_SCAN_DIR') !== false) $env['PHP_INI_SCAN_DIR'] = getenv('PHP_INI_SCAN_DIR');
$router = "$d/admin-router.php";
file_put_contents($router, "<?php\nif (\$x = ini_get('auto_prepend_file')) require_once \$x;\nreturn require " . var_export("$root/deploy/docker/admin.php", true) . ";\n");
$ap = proc_open([PHP_BINARY, '-d', 'post_max_size=64M', '-S', "127.0.0.1:$port", '-t', $d, $router], [0 => ['file', '/dev/null', 'r'], 1 => ['file', "$d/admin.log", 'w'], 2 => ['file', "$d/admin.log", 'a']], $app_, null, $env);
wait_port($port);
foreach ([false, true] as $chunked) {
    [$c, $b] = $send("http://127.0.0.1:$port/api/me", 'POST', $over(AdminWeb::MAX_BODY), ['Content-Type: application/json'], $chunked);
    check('body caps: the admin page refuses a body over ' . (AdminWeb::MAX_BODY >> 20) . ' MB, before signing in' . ($chunked ? ' (not announced)' : ''), $c === 413, "$c " . substr($b, 0, 120));
}
[$c] = $send("http://127.0.0.1:$port/api/me", 'POST', json_encode(['x' => str_repeat('a', 1000)]), ['Content-Type: application/json']);
check('body caps: and answers one under it as before', $c === 200, (string)$c);
proc_terminate($ap); proc_close($ap);

// ---- the app: WebDAV, a recording piece, the agent routes ----
$dw = "$d/w"; @mkdir($dw, 0777, true);
$web = web_app($dw, ['TALIXIO_WEB_PASSWORD' => 'pw']);
$wport = (int)(new ReflectionFunction($web))->getStaticVariables()['port'];
$base = "http://127.0.0.1:$wport";
$jar = "$d/jar";
$sess = [CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar];
$send("$base/api/login", 'POST', json_encode(['password' => 'pw']), ['Content-Type: application/json'], false, $sess);
[, $dp] = $send("$base/api/dav/password", 'POST', json_encode(['current' => 'pw']), ['Content-Type: application/json'], false, $sess);
$dpw = (string)(json_decode($dp, true)['password'] ?? '');
$send("$base/api/dav", 'POST', json_encode(['mode' => 'write']), ['Content-Type: application/json'], false, $sess);
$xml = '<?xml version="1.0"?><d:propertyupdate xmlns:d="DAV:"><d:set><d:prop><d:x>' . str_repeat('a', Dav::MAX_XML) . '</d:x></d:prop></d:set></d:propertyupdate>';
foreach ([false, true] as $chunked) {
    [$c, $b] = $send("$base/dav/", 'PROPPATCH', $xml, ['Content-Type: application/xml'], $chunked, [CURLOPT_USERPWD => "talixio:$dpw"]);
    check('body caps: WebDAV refuses an XML body over ' . (Dav::MAX_XML >> 20) . ' MB' . ($chunked ? ' (not announced)' : ''), $c === 413, "$c " . substr($b, 0, 120));
}
[$c] = $send("$base/dav/", 'PROPPATCH', '<?xml version="1.0"?><d:propertyupdate xmlns:d="DAV:"><d:set><d:prop><d:x>y</d:x></d:prop></d:set></d:propertyupdate>', ['Content-Type: application/xml'], false, [CURLOPT_USERPWD => "talixio:$dpw"]);
check('body caps: and answers one under it as before', $c === 207, (string)$c);

// 1.234.1: before anyone is known, a JSON body is read up to a much lower limit
foreach (['/api/login', '/api/federation/pair'] as $u) foreach ([false, true] as $chunked) {
    [$c, $b] = $send("$base$u", 'POST', $over(Web::MAX_JSON_PUBLIC), ['Content-Type: application/json'], $chunked);
    check("body caps: signed out, $u over " . (Web::MAX_JSON_PUBLIC >> 20) . ' MB is refused' . ($chunked ? ' (not announced)' : ''), $c === 413, "$c " . substr($b, 0, 120));
}
[$c] = $send("$base/api/recordings", 'POST', json_encode(['x' => str_repeat('a', 2 << 20)]), ['Content-Type: application/json'], false, $sess);
check('body caps: signed in, a longer one goes through, as before', $c === 200, (string)$c);

[, $rb] = $send("$base/api/recordings", 'POST', json_encode([]), ['Content-Type: application/json'], false, $sess);
$rid = (string)(json_decode($rb, true)['recording']['id'] ?? '');
foreach ([false, true] as $chunked) {
    [$c, $b] = $send("$base/api/recordings/$rid/chunk?seq=0", 'POST', $over(Web::MAX_RECORDING_PIECE), ['Content-Type: application/octet-stream'], $chunked, $sess);
    check('body caps: a recording piece over ' . (Web::MAX_RECORDING_PIECE >> 20) . ' MB is refused' . ($chunked ? ' (not announced)' : ''), $c === 413, "$c " . substr($b, 0, 120));
}
[$c, $b] = $send("$base/api/recordings/$rid/chunk?seq=0", 'POST', str_repeat('a', 20000), ['Content-Type: application/octet-stream'], false, $sess);
check('body caps: and one under it is kept, as before', $c === 200 && (json_decode($b, true)['next'] ?? null) === 1, "$c $b");

putenv("TALIXIO_DATA_DIR=$dw"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$tok = App::fromEnv()->agentHub()->issue('laptop');
$agent = ["Authorization: Bearer $tok", 'X-Talixio-Machine: laptop'];
foreach ([false, true] as $chunked) {
    [$c, $b] = $send("$base/api/agents/hook?agent=claude-code", 'POST', $over(Web::MAX_AGENT_EVENT), array_merge($agent, ['Content-Type: application/json']), $chunked);
    check('body caps: an agent event over ' . (Web::MAX_AGENT_EVENT >> 20) . ' MB is refused' . ($chunked ? ' (not announced)' : ''), $c === 413, "$c " . substr($b, 0, 120));
    [$c, $b] = $send("$base/api/agents/job?id=1&state=started", 'POST', $over(Web::MAX_AGENT_REPORT), $agent, $chunked);
    check('body caps: a job report over ' . (Web::MAX_AGENT_REPORT >> 20) . ' MB is refused' . ($chunked ? ' (not announced)' : ''), $c === 413, "$c " . substr($b, 0, 120));
}
[$c] = $send("$base/api/agents/hook?agent=claude-code", 'POST', json_encode(['session_id' => 'cap1', 'hook_event_name' => 'SessionStart', 'cwd' => '/work/cap']), array_merge($agent, ['Content-Type: application/json']));
check('body caps: an agent event under it goes through, as before', $c === 200, (string)$c);
// a check's output: the board keeps its first 40,000 characters, so only the start is read and the report is not refused
[$c, $b] = $send("$base/api/agents/check?id=999", 'POST', $over(Web::MAX_AGENT_REPORT), $agent);
check('body caps: a check report over the limit is read only up to it, not refused (the board keeps its start)', $c === 404 && str_contains($b, 'objective'), "$c " . substr($b, 0, 160));

$log = (string)@file_get_contents("$dw/web.log");
check('body caps: no memory error in the server log', !str_contains($log, 'Allowed memory size'), substr($log, -300));
