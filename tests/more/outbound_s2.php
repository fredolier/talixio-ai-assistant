<?php
// The ROADMAP's outbound leftovers (S2). 1.71.0 left a remote connector (an MCP server at an address) out of the Europe
// lock: in enforce mode it still went to a host nobody had allowed. 1.68.3 journaled the browser's hosts once per action
// (a click that loads nothing new was a new "page"), not per real navigation. The transfer download (command line) is
// tested in tests/run.php (transfer section).
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, Browser, Privacy, PrivacyBlocked};

$root = dirname(__DIR__, 2);
$d = test_dir('outbound-s2');
$keep = [];
foreach (['TALIXIO_DATA_DIR' => "$d/data", 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_INSTANCE' => '',
    'TALIXIO_EU_LOCK_MODE' => '', 'TALIXIO_EU_LOCK_HOSTS' => '', 'TALIXIO_SOVEREIGN_ONLY' => ''] as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$app = App::fromEnv();
$c = $app->cfg; $pv = $app->privacy();
Privacy::trustAgain(); Privacy::$taint = 0; Privacy::begin(); $app->space = 0;
$rows = fn() => $app->store->q('SELECT * FROM egress ORDER BY id')->fetchAll();
$clear = fn() => $app->store->q('DELETE FROM egress');
$go = function (string $url, string $purpose) use ($pv): string {
    try { Privacy::as($purpose, fn() => $pv->outbound($url, 100)); return 'sent'; } catch (PrivacyBlocked $e) { return $e->getMessage(); }
};

// ---- 1. a remote connector's address is checked by the Europe lock like any other outside host
$app->mcp()->saveRaw(json_encode(['mcpServers' => [
    'far' => ['url' => 'https://mcp.unknown.example/mcp'],
    'listed' => ['url' => 'https://mcp.allowed.example/mcp'],
    'home' => ['url' => 'http://10.0.0.7:8080/mcp'],
]]));
$far = $app->mcp()->servers()['far'];
$call = function (array $srv, string $method = 'tools/list') use ($app): string {
    try { $app->mcp()->request($srv, $method, $method === 'tools/call' ? ['name' => 'x', 'arguments' => (object)[]] : new \stdClass(), 5); return 'sent'; }
    catch (\Throwable $e) { return get_class($e) . ': ' . $e->getMessage(); }
};
$c->sovereignOnly = true; $c->euLockMode = 'enforce'; $c->euLockHosts = ['allowed.example'];
$r = $call($far);
check('s2 lock: enforce refuses a remote connector on a host not in the list, before anything is sent', str_contains($r, 'PrivacyBlocked') && str_contains($r, 'blocked: only European providers may be used')
    && str_contains($r, 'mcp.unknown.example') && str_contains($r, 'not known to be in Europe'), $r);
$last = $rows()[count($rows()) - 1] ?? [];
check('s2 lock: ... and the journal counts it as blocked, with its host', ($last['service'] ?? '') === 'mcp:far' && ($last['purpose'] ?? '') === 'connector' && (int)($last['blocked'] ?? 0) === 1
    && ($last['host'] ?? '') === 'mcp.unknown.example' && (int)($last['eu_would'] ?? 0) === 1, json_encode($last));
$r = $call($far, 'tools/call');
check('s2 lock: enforce refuses a remote connector\'s tool call too', str_contains($r, 'blocked: only European providers may be used'), $r);
check('s2 lock: enforce lets a connector on a listed host, or on the private network, through', $go('https://mcp.allowed.example/mcp', 'connector') === 'sent' && $go('http://10.0.0.7:8080/mcp', 'connector') === 'sent');
$clear();
$c->euLockMode = 'observe';
check('s2 lock: observe lets the connector through, and notes it for the Privacy page', $go('https://mcp.unknown.example/mcp', 'connector') === 'sent'
    && (int)($rows()[0]['eu_would'] ?? 0) === 1 && (int)($rows()[0]['blocked'] ?? 1) === 0 && in_array('mcp.unknown.example', array_column($pv->euWould(), 'host'), true), json_encode($rows()));
$c->euLockMode = 'enforce';
// what the owner left outside the lock: the web pages the person asks for (fetch_url, the browser), and a site's own API
check('s2 lock: a web page the person asks for stays outside the lock, even on a connector\'s host', $go('https://example.org/', 'web') === 'sent' && $go('https://mcp.unknown.example/page', 'web') === 'sent');
check('s2 lock: a connector learned from a website (its own API) stays outside the lock, as its pages do', $go('https://shop.unknown.example/api/products', 'connector') === 'sent');
$c->sovereignOnly = false;
check('s2 lock: with the lock off, a remote connector goes out as before', $go('https://mcp.unknown.example/mcp', 'connector') === 'sent');
foreach (['English' => ['Privacy/Staying in Europe.md', 'remote connector', 'fetch_url'], 'Français' => ['Confidentialité/Rester en Europe.md', 'connecteur distant', 'fetch_url']] as $lang => [$page, $w1, $w2]) {
    $faq = (string)file_get_contents("$root/docs/faq/$lang/$page");
    check("s2 lock: the FAQ ($lang) says a remote connector is checked and a web page is not", str_contains($faq, $w1) && str_contains($faq, $w2));
}

// ---- 3. the browser journals real navigations (and redirects to another host), not each action
if (Browser::findBinary('') !== null) {
    $clear();
    $port = free_port();
    $site = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$root/tests/fakes/navsite.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
    wait_port($port);
    $c->browser = 'auto'; $c->browserAllowPrivate = true; // *.localhost is this machine: Chromium reaches it without DNS, and it is not "local" to the journal
    $b = Browser::get($app);
    $hosts = fn() => array_column(array_filter($rows(), fn($r) => $r['purpose'] === 'browser'), 'service');
    $ref = fn(string $page, string $what) => preg_match('/\[(\d+)\] ' . $what . '/', $page, $m) ? (int)$m[1] : 0;
    $p1 = $b->open("http://a.localhost:$port/one");
    $n1 = $hosts();
    $called = $b->click($ref($p1, 'button "Call"'));
    $n2 = $hosts();
    check('s2 browser: a page load is one line for its host', $n1 === ['a.localhost'], json_encode($n1));
    check('s2 browser: a click that does not navigate adds no line (the page calls its own site)', str_contains($called, 'called 1') && $n2 === ['a.localhost'], json_encode($n2) . ' ' . mb_substr($called, 0, 200));
    $p2 = $b->click($ref($called, 'link "Next page"'));
    check('s2 browser: a click that navigates is a new page load, one line', str_contains($p2, 'Second page') && $hosts() === ['a.localhost', 'a.localhost'], json_encode($hosts()));
    $p1 = $b->open("http://a.localhost:$port/one");
    $p3 = $b->click($ref($p1, 'link "Elsewhere"'));
    check('s2 browser: a redirect to another host is a line for that host too, in the same page load (its image from the first host adds none)', str_contains($p3, 'Third page') && $hosts() === ['a.localhost', 'a.localhost', 'a.localhost', 'a.localhost', 'b.localhost'], json_encode($hosts()));
    Browser::shutdown();
    proc_terminate($site); proc_close($site);
    $c->browserAllowPrivate = false;
} else { echo "SKIP s2 browser (no Chromium)\n"; $GLOBALS['skips']++; }
foreach (['English' => 'Privacy/Where my data goes.md', 'Français' => 'Confidentialité/Où vont mes données.md'] as $lang => $page) {
    $faq = (string)file_get_contents("$root/docs/faq/$lang/$page");
    check("s2: the FAQ ($lang) says the browser is journaled per page opened and the transfer download is journaled", (bool)preg_match('/navigation|page (opened|ouverte)/i', $faq) && (bool)preg_match('/transfer-pull/', $faq));
}

Privacy::begin();
foreach ($keep as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) tests_done();
