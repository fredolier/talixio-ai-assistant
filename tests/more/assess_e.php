<?php
declare(strict_types=1);
// 1.68.3: the assessor's batch E: the outside-request journal sees every way out (mail, Signal, Claude Code, the
// sandbox with internet, local connectors, the browser), no raw curl outside Http, the visitor's address behind
// several proxies, no session for anonymous requests, and folder shares that do not ignore case.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Auth, Browser, ClaudeCodeProvider, Http, Imap, Library, Shell, ShellClaudeCli, Smtp, Tier};

$root = dirname(__DIR__, 2);
$d = test_dir('assess-e');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_TRUSTED_PROXIES', 'TALIXIO_SIGNAL_CLI', 'TALIXIO_FAKE_CLAUDE_ARGS', 'TALIXIO_FAKE_SIGNAL_SENT'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d/a"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
@mkdir("$d/a", 0777, true);
$app = App::fromEnv(); $app->cfg->notify = [];
$rows = fn(string $svc = '%') => $app->store->q("SELECT service, purpose, bytes, space, level FROM egress WHERE service LIKE ? ORDER BY id", [$svc])->fetchAll();
$clear = fn() => $app->store->q('DELETE FROM egress');

// ---- P5: one journal line per connection or start, for the ways out that do not go through Http
$clear();
try { (fn() => $this->connect())->call(new Smtp('smtp.example.invalid', 587, 'starttls', 'u', 'p')); } catch (\Throwable) {}
try { (fn() => $this->connect())->call(new Imap('imap.example.invalid', 993, 'u', 'p', 'INBOX', 'tls')); } catch (\Throwable) {}
$r = $rows();
check('assess P5: a connection to the mail servers is in the journal, with its purpose, space and level', count($r) === 2
    && $r[0]['service'] === 'mail:smtp.example.invalid' && $r[1]['service'] === 'mail:imap.example.invalid' && $r[0]['purpose'] === 'email'
    && (int)$r[0]['space'] === $app->space && $r[0]['level'] === 'internal', json_encode($r));
$clear();
try { (fn() => $this->connect())->call(new Smtp('127.0.0.1', 1, 'none', 'u', 'p')); } catch (\Throwable) {}
check('assess P5: a mail relay on this machine is not a request to the outside', $rows() === [], json_encode($rows()));

$clear();
putenv("TALIXIO_FAKE_SIGNAL_SENT=$d/sent.log"); $app->cfg->signalCli = "$root/tests/fakes/signal-cli"; $app->cfg->signalNumber = '+33600000000'; $app->cfg->signalAllowed = ['+33611111111'];
try { $app->signal()->send('+33611111111', 'hello'); } catch (\Throwable) {}
try { $app->signal()->poll(); $app->signal()->poll(); } catch (\Throwable) {}
$r = $rows('signal');
check('assess P5: Signal: each message sent is a line, its polling a line now and then, not every 5 s', count($r) === 2
    && $r[0]['purpose'] === 'chat' && (int)$r[0]['bytes'] === 5, json_encode($r));

$clear();
putenv("TALIXIO_FAKE_CLAUDE_ARGS=$d/claude-args.txt");
$cc = new ClaudeCodeProvider("$root/tests/fakes/claude", new Tier('standard', 'sonnet', 5), false, "$root/bin/talixio");
try { $cc->complete('sys', 'ctx', [['role' => 'user', 'content' => 'hi']], $app->tools->only('chat'), fn($u) => null); } catch (\Throwable) {}
(new ShellClaudeCli('/bin/true', "$d/logs"))->start('do it', new Tier('standard', 'sonnet', 5), "$d/work");
$r = $rows('anthropic');
check('assess P5: each start of Claude Code (an answer, a code session) is a line, for Anthropic', count($r) === 2
    && $r[0]['purpose'] === 'model' && $r[1]['purpose'] === 'code' && (int)$r[1]['bytes'] === 5, json_encode($r));

$clear();
$fake = "$d/bwrap"; file_put_contents($fake, "#!/bin/sh\necho ran\n"); chmod($fake, 0755);
Shell::$binaryOverride = $fake; $app->cfg->shell = 'auto';
$app->cfg->shellNetwork = false; $app->shell()->run('ls');
$none = $rows();
$app->cfg->shellNetwork = true; $app->shell()->run('curl example.com');
$r = $rows();
Shell::$binaryOverride = null; $app->cfg->shellNetwork = false;
check('assess P5: a command run with internet in the sandbox is a line; without internet, none', $none === [] && count($r) === 1
    && $r[0]['service'] === 'sandbox' && $r[0]['purpose'] === 'shell', json_encode([$none, $r]));

$clear();
$app->mcp()->saveRaw(json_encode(['mcpServers' => ['Local Fake' => ['command' => PHP_BINARY, 'args' => ["$root/tests/fakes/mcp-fake.php"], 'env' => ['FAKE_TOKEN' => 'tok-1']]]]));
$srv = $app->mcp()->servers()['local_fake'];
try { $app->mcp()->request($srv, 'tools/list', new \stdClass()); } catch (\Throwable) {}
$r = $rows();
check('assess P5: starting a local connector is a line, for that connector', count($r) === 1 && $r[0]['service'] === 'mcp:local_fake' && $r[0]['purpose'] === 'connector', json_encode($r));

$clear();
$b = (new \ReflectionClass(Browser::class))->newInstanceWithoutConstructor();
(fn() => $this->app = $app)->call($b);
$saw = fn(string $u) => (fn() => $this->saw($u))->call($b);
$page = fn() => (fn() => $this->newPage())->call($b);
if (method_exists(Browser::class, 'saw')) {
$page(); foreach (['https://news.example.org/', 'https://cdn.example.net/a.js', 'https://cdn.example.net/b.css', 'data:text/plain,x', 'http://127.0.0.1/x'] as $u) $saw($u);
$page(); $saw('https://cdn.example.net/c.js');
$r = array_column($rows(), 'service');
check('assess P5: the browser: one line per host and page load, not per request, local and data: addresses left out', $r === ['news.example.org', 'cdn.example.net', 'cdn.example.net']
    && array_unique(array_column($rows(), 'purpose')) === ['browser'], json_encode($rows()));
} else check('assess P5: the browser: one line per host and page load, not per request, local and data: addresses left out', false, 'no Browser::saw');
check('assess P5: the journal names the new services, and never holds what was sent', (function () use ($app) {
    if (!method_exists(\Talixio\Privacy::class, 'note')) return false;
    \Talixio\Privacy::note('sandbox', 'shell', 3);
    $n = array_column($app->privacy()->journal()['today'], 'name', 'service');
    return ($n['sandbox'] ?? '') === 'Sandbox with internet' && str_contains(file_get_contents(dirname(__DIR__, 2) . '/src/Core/Store.php'), 'egress(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, service TEXT NOT NULL, purpose TEXT NOT NULL, bytes INTEGER NOT NULL');
})());
$fr = (string)file_get_contents("$root/web/public/app.js");
check('assess P5: the privacy page has a word for the new purposes', (bool)preg_match('/const PURPOSE = \{[^}]*email:[^}]*code:[^}]*shell:[^}]*browser:/s', $fr));

// ---- P6: no raw curl outside Http, except the Docker socket
$raw = [];
foreach (src_files() as $f) foreach (file($f) as $i => $line) {
    if (!str_contains($line, 'curl_init(') || basename($f) === 'Http.php') continue;
    if (basename($f) === 'Fleet.php' && str_contains($line, "curl_init('http://docker/")) continue; // the Docker socket: never leaves the machine
    $raw[] = basename($f) . ':' . ($i + 1);
}
check('assess P6: curl_init only in Http.php (and Fleet\'s Docker socket calls)', $raw === [], implode(' ', $raw));
check('assess P6: each Docker socket call says why it stays raw', (function () use ($root) {
    foreach (file("$root/src/Fleet/Fleet.php") as $i => $l) if (str_contains($l, "curl_init('http://docker/") && !str_contains($l, '// raw:')) return false;
    return true;
})());
$seen = [];
$old = Http::$hook; Http::$hook = function (string $u, int $n) use (&$seen) { $seen[] = [$u, $n]; };
try { Http::raw('http://127.0.0.1:1/x', [CURLOPT_TIMEOUT => 2, CURLOPT_POSTFIELDS => 'abcd']); } catch (\Throwable) {}
Http::$hook = $old;
check('assess P6: Http::raw takes curl options and is checked like any request', $seen === [['http://127.0.0.1:1/x', 4]], json_encode($seen));

// ---- W2: behind front proxy → Caddy → the app, the visitor is the first address no proxy of ours added
$srv0 = $_SERVER;
$ip = function (string $remote, string $fwd, string $trusted) {
    putenv($trusted === '' ? 'TALIXIO_TRUSTED_PROXIES' : "TALIXIO_TRUSTED_PROXIES=$trusted");
    $_SERVER['REMOTE_ADDR'] = $remote; $_SERVER['HTTP_X_FORWARDED_FOR'] = $fwd;
    return Auth::clientIp();
};
check('assess W2: the front proxy is skipped when trusted: the visitor\'s address, not the proxy\'s', $ip('127.0.0.1', '198.51.100.9, 203.0.113.5, 10.0.0.2', 'loopback,10.0.0.0/8') === '203.0.113.5');
check('assess W2: an address the client wrote before it is not believed', $ip('127.0.0.1', '6.6.6.6, 203.0.113.5', 'loopback') === '203.0.113.5');
check('assess W2: with one proxy, as before', $ip('127.0.0.1', '203.0.113.7', '') === '203.0.113.7' && $ip('198.51.100.1', '1.2.3.4', '') === '198.51.100.1');
check('assess W2: a broken entry stops the walk at the last trusted proxy', $ip('127.0.0.1', '203.0.113.5, junk, 10.0.0.2', 'loopback,10.0.0.0/8') === '10.0.0.2');
$_SERVER = $srv0;

// ---- W5: no session file for an anonymous request, and no session id chosen by the client
$dw = "$d/w"; @mkdir($dw, 0777, true);
$web = web_app($dw, ['TALIXIO_WEB_PASSWORD' => 'pw']);
$sess = fn() => count(glob("$dw/sessions/sess_*") ?: []);
$web('/api/login', ['password' => 'pw'], 'u');
$n0 = $sess();
$r1 = $web('/api/spaces', null, 'anon1'); $r2 = $web('/api/notes', null, 'anon2');
check('assess W5: an anonymous request is refused and leaves no session file', $r1['_code'] === 401 && $r2['_code'] === 401 && $sess() === $n0, "$n0 " . $sess());
$r3 = $web('/api/spaces', null, 'anon3', '', ['Cookie: talixio=chosen0123456789abcdef']);
check('assess W5: a session id the client made up is not taken (strict mode), and leaves no file', $r3['_code'] === 401 && !is_file("$dw/sessions/sess_chosen0123456789abcdef") && $sess() === $n0, (string)$sess());
check('assess W5: signing in still works', ($web('/api/spaces', null, 'u')['_code'] ?? 0) === 200);

// ---- W7: a folder share does not take the same folder in another case
$sql = Library::within('/Clients/Acme');
$got = $app->store->q("SELECT folder FROM (SELECT '/Clients/Acme' AS folder UNION ALL SELECT '/Clients/Acme/Q1' UNION ALL SELECT '/clients/acme/secret' UNION ALL SELECT '/CLIENTS/ACME' UNION ALL SELECT '/Clients/Acme2') WHERE {$sql[0]} ORDER BY folder", $sql[1])->fetchAll(\PDO::FETCH_COLUMN);
check('assess W7: within() is case-sensitive: /Clients/Acme does not take /clients/acme', $got === ['/Clients/Acme', '/Clients/Acme/Q1'], json_encode($got));
$sql = Library::within('/Données/É_t%');
$got = $app->store->q("SELECT folder FROM (SELECT '/Données/É_t%/a' AS folder UNION ALL SELECT '/Données/Éxtz/a') WHERE {$sql[0]}", $sql[1])->fetchAll(\PDO::FETCH_COLUMN);
check('assess W7: and takes accents, _ and % literally', $got === ['/Données/É_t%/a'], json_encode($got));
$like = [];
foreach (['Library/Library.php', 'Core/App.php', 'Library/Filing.php'] as $f) foreach (file("$root/src/$f") as $i => $line) if (preg_match('/\b(folder|path)\s+(NOT\s+)?LIKE\b/i', $line)) $like[] = "$f:" . ($i + 1);
check('assess W7: no LIKE left on a folder or a path', $like === [], implode(' ', $like));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
