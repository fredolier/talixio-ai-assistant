<?php
declare(strict_types=1);
// The multi-user server: the agent (Fleet) against a fake Docker Engine on a unix socket, the admin page
// (AdminWeb) in front of the real agent, and "Sign in with Claude" (ClaudeLogin) with a fake Claude Code.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, AdminWeb, Auth, ClaudeLogin, Config, Fleet, Settings};

$d = test_dir('fleet');
$root = dirname(__DIR__, 2);
$envKeep = [];
foreach (['TALIXIO_GIT_URL', 'TALIXIO_GIT_TOKEN', 'CADDY_CONFIG_DIR', 'PATH', 'TALIXIO_DATA_DIR', 'TALIXIO_CLAUDE_BIN', 'TALIXIO_PROVIDER', 'TALIXIO_GIT_BRANCH', 'TALIXIO_BEHIND_PROXY'] as $k) $envKeep[$k] = getenv($k);
$fleetRestoreEnv = function () use ($envKeep) { foreach ($envKeep as $k => $v) putenv($v === false ? $k : "$k=$v"); };

// ---------- a fake Docker Engine: rules (first match wins) in rules.json, every request logged ----------
file_put_contents("$d/fake-docker.php", <<<'PHP'
<?php
[, $sock, $rulesF, $logF] = $argv;
@unlink($sock);
$srv = stream_socket_server("unix://$sock", $en, $es);
$used = [];
while (true) {
    $c = @stream_socket_accept($srv, 3600);
    if (!$c) continue;
    $line = fgets($c);
    if ($line === false) { fclose($c); continue; }
    [$m, $uri] = explode(' ', trim($line)) + [1 => '/'];
    $len = 0; $chunked = false; $expect = false;
    while (($h = fgets($c)) !== false && trim($h) !== '') {
        if (stripos($h, 'content-length:') === 0) $len = (int)trim(substr($h, 15));
        if (stripos($h, 'transfer-encoding:') === 0 && stripos($h, 'chunked') !== false) $chunked = true;
        if (stripos($h, 'expect:') === 0 && stripos($h, '100-continue') !== false) $expect = true;
    }
    if ($expect) fwrite($c, "HTTP/1.1 100 Continue\r\n\r\n");
    $body = '';
    if ($chunked) { while (($sz = hexdec(trim((string)fgets($c)))) > 0) { $body .= stream_get_contents($c, $sz); fgets($c); } fgets($c); }
    elseif ($len) { while (strlen($body) < $len && !feof($c)) $body .= fread($c, $len - strlen($body)); }
    $path = preg_replace('#^/v1\.44#', '', $uri);
    file_put_contents($logF, json_encode(['m' => $m, 'p' => $path, 'b' => strlen($body) > 2000000 ? '(big)' : $body], JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND);
    $rules = json_decode((string)@file_get_contents($rulesF), true) ?: [];
    $resp = [200, '{}'];
    foreach ($rules as $r) {
        if (($r[0] !== '*' && $r[0] !== $m) || !preg_match($r[1], $path)) continue;
        if (isset($r['body']) && !preg_match($r['body'], $body)) continue;
        if (isset($r['once'])) { if (isset($used[$r['once']])) continue; $used[$r['once']] = 1; }
        $out = $r['raw'] ?? (array_key_exists(3, $r) ? json_encode($r[3], JSON_UNESCAPED_SLASHES) : '');
        if (isset($r['frames'])) { $out = ''; foreach ((array)$r['frames'] as $f) $out .= pack('CxxxN', 1, strlen($f)) . $f; }
        $resp = [$r[2], $out];
        break;
    }
    @fwrite($c, "HTTP/1.1 {$resp[0]} X\r\nContent-Type: application/json\r\nContent-Length: " . strlen($resp[1]) . "\r\nConnection: close\r\n\r\n" . $resp[1]);
    fclose($c);
}
PHP);
$sock = "$d/docker.sock"; $rulesF = "$d/rules.json"; $logF = "$d/docker.log";
$plainEnv = getenv(); unset($plainEnv['PHP_INI_SCAN_DIR']); // the fake itself needs no coverage
$dk = proc_open([PHP_BINARY, "$d/fake-docker.php", $sock, $rulesF, $logF], [0 => ['file', '/dev/null', 'r'], 1 => ['file', "$d/fake-docker.out", 'w'], 2 => ['file', "$d/fake-docker.out", 'a']], $pp, null, $plainEnv);
register_shutdown_function(function () use ($dk) { proc_terminate($dk, 9); proc_close($dk); });
for ($i = 0; $i < 100 && !file_exists($sock); $i++) usleep(20000);

$running = ['State' => ['Status' => 'running', 'StartedAt' => '2026-10-14T08:00:00.123Z', 'Health' => ['Status' => 'healthy', 'FailingStreak' => 0, 'Log' => [
    ['Start' => '2026-10-14T08:00:00.100000000Z', 'End' => '2026-10-14T08:00:00.150000000Z', 'ExitCode' => 0, 'Output' => '']]]],
    'Config' => ['Image' => 'talixio:current'], 'HostConfig' => ['Memory' => 1073741824], 'RestartCount' => 1];
$defaults = [
    ['GET', '#^/networks/#', 200, ['Name' => 'n']],
    ['GET', '#^/volumes/#', 404, []], // a server where nobody's data is left behind
    ['POST', '#^/containers/create#', 201, ['Id' => 'c1']],
    ['POST', '#^/containers/[^/]+/(start|stop|restart)#', 204],
    ['POST', '#^/containers/[^/]+/exec$#', 201, ['Id' => 'e0']],
    ['POST', '#^/exec/[^/]+/start#', 200, 'frames' => ['ok']],
    ['GET', '#^/exec/[^/]+/json#', 200, ['ExitCode' => 0]],
    ['GET', '#^/containers/talixio-ollama/json#', 200, ['State' => ['Status' => 'running']]],
    ['GET', '#^/containers/[^/]+/json#', 200, $running],
    ['GET', '#^/containers/[^/]+/stats#', 200, ['memory_stats' => ['usage' => 300 * 1048576, 'stats' => ['inactive_file' => 100 * 1048576]]]],
    ['GET', '#^/containers/[^/]+/logs#', 200, 'frames' => ['']],
    ['POST', '#^/images/.*/tag#', 201],
    ['GET', '#^/images/#', 200, ['Id' => 'sha256:cur']],
    ['DELETE', '#.#', 204],
    ['*', '#.#', 200, []],
];
$rules = function (array $specific = []) use ($rulesF, $defaults) { file_put_contents($rulesF, json_encode(array_merge($specific, $defaults), JSON_UNESCAPED_SLASHES)); };
$dlog = function () use ($logF): array { // the requests since the last call, as "METHOD path"
    $l = array_values(array_filter(explode("\n", (string)@file_get_contents($logF))));
    @file_put_contents($logF, '');
    return array_map(fn($x) => json_decode($x, true), $l);
};
$has = fn(array $log, string $m, string $re) => (bool)array_filter($log, fn($r) => $r['m'] === $m && preg_match($re, $r['p']));
$throws = function (callable $f): string { try { $f(); return ''; } catch (\Throwable $e) { return get_class($e) . ': ' . $e->getMessage(); } };
$rules();

// ---------- Fleet, in process ----------
check('fleet: Docker not reachable is a clear error', str_contains($throws(fn() => (new Fleet("$d/st0", "$d/none.sock"))->ollamaState()), 'Docker is not reachable'));
$f = new Fleet("$d/st", $sock);

// settings
$set = $f->setSettings(['domain' => ' Assistant.ACME.example ', 'mode' => 'subdomain', 'memory_mb' => 99999, 'cpus' => 0.01, 'ollama' => 0, 'ollama_model' => 'nomic-embed-text:v1.5',
    'google_client_id' => ' gid ', 'google_client_secret' => 'gsecret', 'apparmor_unconfined' => false, 'eu_provider' => 'mistral', 'eu_key' => 'sk-eu', 'eu_url' => 'https://eu.acme.example/v1/', 'eu_only' => 1]);
check('fleet: settings are normalised and clamped', $set['domain'] === 'assistant.acme.example' && $set['mode'] === 'subdomain' && $set['memory_mb'] === 16384 && $set['cpus'] === 0.25
    && $set['ollama'] === false && $set['ollama_model'] === 'nomic-embed-text:v1.5' && $set['google_client_id'] === 'gid' && $set['eu_url'] === 'https://eu.acme.example/v1' && $set['eu_only'] === true, json_encode($set));
$errs = [$throws(fn() => $f->setSettings(['mode' => 'cloud'])), $throws(fn() => $f->setSettings(['ollama_model' => 'bad model!'])),
    $throws(fn() => $f->setSettings(['eu_provider' => 'nowhere'])), $throws(fn() => $f->setSettings(['eu_url' => 'http://eu.acme.example']))];
check('fleet: bad settings are refused with a reason', str_contains($errs[0], 'path or subdomain') && str_contains($errs[1], 'Unexpected model') && str_contains($errs[2], 'Unknown European') && str_contains($errs[3], 'https://'), json_encode($errs));
check('fleet: subdomain addresses', $f->url('alice') === 'https://alice.assistant.acme.example/');
$st = $f->state(); $st['instances']['alice'] = ['name' => 'Alice', 'email' => '', 'memory_mb' => 1024, 'cpus' => 1.5, 'created' => 1, 'password_hash' => '', 'reset' => 'abc:totp'];
$env = $f->spec('alice', $st)['Env']; $sec = $f->spec('alice', $st)['HostConfig']['SecurityOpt'];
check('fleet: the template carries Google, the European provider and a pending reset, without Ollama or AppArmor', in_array('TALIXIO_GOOGLE_CLIENT_SECRET=gsecret', $env, true) && in_array('TALIXIO_SOVEREIGN_URL=https://eu.acme.example/v1', $env, true)
    && in_array('TALIXIO_SOVEREIGN_ONLY=1', $env, true) && in_array('TALIXIO_RESET=abc:totp', $env, true) && !preg_grep('/^TALIXIO_EMBEDDINGS=/', $env) && !in_array('apparmor=unconfined', $sec, true)
    && in_array('TALIXIO_BASE_PATH=', $env, true) && in_array('TZ=Europe/Paris', $env, true), json_encode($env));
check('fleet: no mail server name set, none given to the assistants', !preg_grep('/^TALIXIO_EMAIL_AUTHSERV_ID=/', $env));
$f->setSettings(['email_authserv' => ' MX.Acme.example ']);
check('fleet: one mail server name for every assistant, from the admin page (1.35.38)', in_array('TALIXIO_EMAIL_AUTHSERV_ID=mx.acme.example', $f->spec('alice', ['settings' => $f->state()['settings']] + $st)['Env'], true)
    && str_contains($throws(fn() => $f->setSettings(['email_authserv' => 'mx; rm'])), 'mx.example.com'));
$f->setSettings(['email_authserv' => '']);
$f->setSettings(['domain' => 'localhost', 'mode' => 'path', 'memory_mb' => 512, 'cpus' => 1, 'ollama' => true, 'eu_provider' => '', 'google_client_id' => '', 'apparmor_unconfined' => true]);
check('fleet: path addresses', $f->url('alice') === 'https://localhost/alice/');
// fleet.json changed by several processes at the same instant (the admin page, the agent, an update): no change is lost (audit 4.2)
$fields = [['memory_mb', 2048], ['ollama_model', 'race-model:1'], ['google_client_id', 'gid-race'], ['eu_only', true]];
$lost = 0;
for ($round = 0; $round < 6; $round++) {
    $rd = "$d/race-$round"; $at = microtime(true) + 0.4; $ps = [];
    foreach ($fields as [$k, $v]) {
        $code = 'require ' . var_export("$root/src/autoload.php", true) . '; while (microtime(true) < ' . $at . ') usleep(200); (new Talixio\Fleet(' . var_export($rd, true) . ', ' . var_export($sock, true) . '))->setSettings([' . var_export($k, true) . ' => ' . var_export($v, true) . ']);';
        $ps[] = proc_open([PHP_BINARY, '-r', $code], [], $pp);
    }
    foreach ($ps as $p) proc_close($p);
    $got = (new Fleet($rd, $sock))->state()['settings'];
    foreach ($fields as [$k, $v]) if ($got[$k] !== $v) $lost++;
}
check('fleet: settings changed by several processes at the same instant are all kept', $lost === 0, "$lost lost");

// create
$rules([['GET', '#^/networks/talixio-i-alice#', 404, ['message' => 'no such network'], 'once' => 'n1'], ['GET', '#^/volumes/talixio-alice#', 404, [], 'once' => 'v1'],
    ['POST', '#^/networks/talixio-i-alice/connect#', 409, ['message' => 'endpoint with name talixio-caddy already exists in network']]]);
$dlog();
$r = $f->create('alice', ' Alice Martin ', 'alice@acme.example', null, 2.0);
$lg = $dlog();
$si = $f->state()['instances']['alice'] ?? [];
check('fleet: create makes the network, the volume and the container, then joins Caddy', $has($lg, 'POST', '#^/networks/create#') && $has($lg, 'POST', '#^/volumes/create#')
    && $has($lg, 'POST', '#^/containers/create\?name=talixio-alice#') && $has($lg, 'POST', '#^/containers/talixio-alice/start#') && $has($lg, 'POST', '#^/networks/talixio-i-alice/connect#'), json_encode($lg));
check('fleet: create returns a first password that the template carries hashed', strlen($r['password']) === 20 && $r['url'] === 'https://localhost/alice/' && $si['name'] === 'Alice Martin'
    && $si['memory_mb'] === 512 && (float)$si['cpus'] === 2.0 && password_verify($r['password'], $si['password_hash']), json_encode($si));
check('fleet: a new assistant starts with its sandbox off, so its container keeps Docker\'s defaults (1.70.0)', ($si['sandbox'] ?? null) === false
    && !in_array('apparmor=unconfined', json_decode((string)(array_values(array_filter($lg, fn($x) => str_starts_with($x['p'], '/containers/create')))[0]['b'] ?? '{}'), true)['HostConfig']['SecurityOpt'] ?? ['apparmor=unconfined'], true));
check('fleet: an identifier is used once', str_contains($throws(fn() => $f->create('alice')), 'already exists') && str_contains($throws(fn() => $f->create('Bad Id')), 'lower-case'));
$rules([['POST', '#^/containers/create#', 500, ['message' => 'no space left on device']], ['DELETE', '#^/containers/talixio-bob#', 500, 'raw' => 'daemon busy']]);
$e = $throws(fn() => $f->create('bob'));
check('fleet: a failed create says why and leaves no instance behind', str_contains($e, 'create talixio-bob: no space left on device (HTTP 500)') && !isset($f->state()['instances']['bob']), $e);
$rules([['POST', '#^/networks/talixio-i-carol/connect#', 500, ['message' => 'network gone']]]);
$e = $throws(fn() => $f->create('carol'));
check('fleet: a container Caddy cannot reach is not kept', str_contains($e, 'connect talixio-caddy to talixio-i-carol: network gone') && !isset($f->state()['instances']['carol']), $e);

// Caddy reloads (a config dir means Caddy is managed here)
@mkdir("$d/caddy");
putenv("CADDY_CONFIG_DIR=$d/caddy");
$rules([['POST', '#^/containers/talixio-caddy/exec#', 201, ['Id' => 'ecaddy']], ['POST', '#^/exec/ecaddy/start#', 200, 'frames' => ['Error: adapting config: bad directive']], ['GET', '#^/exec/ecaddy/json#', 200, ['ExitCode' => 1]]]);
$e = $throws(fn() => $f->reloadCaddy());
check('fleet: Caddy refusing the configuration is reported, the file is written', str_contains($e, 'Caddy refused the configuration: Error: adapting config: bad directive') && str_contains((string)@file_get_contents("$d/caddy/Caddyfile"), 'reverse_proxy talixio-alice:8080'), $e);
$rules(); $dlog();
$f->adopt('dave', 'Dave');
$lg = $dlog();
check('fleet: adopt keeps the volume, makes the container and reloads Caddy', $has($lg, 'DELETE', '#^/containers/talixio-dave\?force=true#') && $has($lg, 'POST', '#^/containers/create\?name=talixio-dave#')
    && $has($lg, 'POST', '#^/containers/talixio-caddy/exec#') && $f->state()['instances']['dave']['password_hash'] === '' && str_contains($throws(fn() => $f->adopt('x')), 'invalid identifier'));
check('fleet: an adopted install starts with its sandbox off (1.70.0)', ($f->state()['instances']['dave']['sandbox'] ?? null) === false);
putenv('CADDY_CONFIG_DIR'); if ($envKeep['CADDY_CONFIG_DIR'] !== false) putenv('CADDY_CONFIG_DIR=' . $envKeep['CADDY_CONFIG_DIR']);
putenv("CADDY_CONFIG_DIR=$d/no-caddy");

// ---------- 1.246.0: the assistants a client's file declares (FleetDeployment, docs/design/client-offers.md) ----------
$rules(); $dlog();
$cf = new Fleet("$d/client-st", $sock); $cd = new \Talixio\FleetDeployment($cf); $quiet = function () {};
$cf->create('byhand', 'By Hand');
$doc = ['domain' => 'Firm.example.com', 'europe_only' => true, 'defaults' => ['trade' => 'lawyer', 'without' => ['team', 'infra']],
    'clients' => ['firm-a' => ['defaults' => ['memory_mb' => 2048], 'people' => ['ada' => ['name' => 'Ada', 'without' => ['team']], 'bea' => []]]]];
$dlog(); $r = $cd->run($doc, false, $quiet); $lg = $dlog();
check('client file: a check says what would change and changes nothing', count($r['created']) === 2 && in_array('new assistant ada (firm-a)', $r['changes'], true) && !isset($cf->state()['instances']['ada']) && !array_filter($lg, fn($x) => $x['m'] !== 'GET'), json_encode($r));
$r = $cd->run($doc, true, $quiet); $si = $cf->state();
check('client file: its people are made, with their offer', strlen($r['created'][0]['password'] ?? '') === 20 && $si['instances']['ada']['client'] === 'firm-a' && $si['instances']['ada']['without'] === ['team'] && $si['instances']['bea']['without'] === ['team', 'infra']
    && $si['instances']['bea']['memory_mb'] === 2048 && $si['instances']['bea']['trade'] === 'lawyer' && $si['settings']['domain'] === 'firm.example.com' && $si['settings']['eu_only'] === true, json_encode($si['instances']));
check('client file: the container carries what is withheld', in_array('TALIXIO_FEATURES_WITHHELD=team,infra', $cf->spec('bea', $si)['Env'], true));
$dlog(); $r = $cd->run($doc, true, $quiet);
check('client file: applied again, nothing changes and no password is made', $r['changes'] === [] && $r['created'] === [] && $cf->state()['instances']['ada']['password_hash'] === $si['instances']['ada']['password_hash'], json_encode($r));
$doc2 = $doc; unset($doc2['clients']['firm-a']['people']['bea']); $doc2['clients']['firm-a']['people']['ada']['without'] = [];
$r = $cd->run($doc2, true, $quiet);
check('client file: a feature sold later is given; who left the file is named, never removed', $cf->state()['instances']['ada']['without'] === [] && isset($cf->state()['instances']['bea']) && str_contains($r['left'][0] ?? '', 'bea'), json_encode($r));
$before = $cf->state();
$e1 = $throws(fn() => $cd->run(['clients' => ['firm-b' => ['people' => ['new' => [], 'ada' => []]]]], true, $quiet));
$e2 = $throws(fn() => $cd->run(['clients' => ['firm-a' => ['people' => ['byhand' => []]]]], true, $quiet));
check('client file: it cannot take another client\'s assistant, nor one made by hand, and nothing before it is done', str_contains($e1, 'ada') && str_contains($e2, 'byhand') && $cf->state() == $before, "$e1 | $e2");
$bad = [['domian' => 'x'], ['clients' => ['firm-a' => ['people' => ['ada' => ['without' => ['teem']]]]]], ['clients' => ['Firm A' => []]], ['ai' => ['key' => 'sk-1']], ['services' => ['transcription' => 'huge']], ['domain' => "a.example.com\nX=1"],
    ['clients' => ['firm-a' => ['people' => ['zoe' => []]], 'firm-b' => ['people' => ['zoe' => []]]]], ['clients' => ['firm-a' => ['people' => ['admin' => []]]]], ['defaults' => ['trade' => 'astronaut']],
    ['defaults' => ['theme' => ['color' => 'red']]], ['defaults' => ['theme' => ['logo' => 'data:text/html;base64,PHNjcmlwdD4=']]], ['defaults' => ['theme' => ['name' => "cabinet\nX=1"]]],
    ['defaults' => ['theme' => ['organisation' => '<b>Me</b>']]], ['defaults' => ['theme' => ['organisation' => ['x']]]], ['defaults' => ['theme' => ['logo' => 'data:image/svg+xml;base64,' . base64_encode('<svg><script>1</script></svg>')]]],
    ['clients' => ['firm-a' => ['name' => "Me\nX=1"]]], ['clients' => ['firm-a' => ['name' => ['x']]]]];
$passed = array_filter($bad, fn($b) => $throws(fn() => \Talixio\FleetDeployment::check($b)) === '');
check('client file: whatever it does not know stops it, a key written in it included', $passed === [], json_encode($passed));
// 1.249.1: a file that gives no name or address leaves them; and what waits on another assistant waits for its own turn
$cf->rename('bea', 'Bea Martin', 'bea@firm.example'); $cf->setOffer('byhand', 'lawyer', 0.0);
$old = ['Config' => ['Labels' => ['talixio.spec' => 'older']]];
$rules([['GET', '#^/containers/talixio-[a-z]+/json#', 200, $old]]); $dlog(); $r = $cd->run($doc, true, $quiet); $lg = $dlog();
check('client file: a name and an address it does not give are kept', $cf->state()['instances']['bea']['name'] === 'Bea Martin' && $cf->state()['instances']['bea']['email'] === 'bea@firm.example', json_encode($r));
check('client file: only its own assistants are made again, not the change waiting on another', $has($lg, 'POST', '#^/containers/create\?name=talixio-bea#') && !$has($lg, 'POST', '#^/containers/create\?name=talixio-byhand#'));
$linked = $cf->state(); $linked['instances']['bea']['links'] = ['byhand']; file_put_contents("$d/client-st/fleet.json", json_encode($linked));
check('client file: an assistant linked to one of theirs is told too', $cf->peopleOf(['firm-a']) === ['ada', 'bea', 'byhand'] && $cf->peopleOf(['firm-z']) === []);
$linked['instances']['bea']['links'] = []; file_put_contents("$d/client-st/fleet.json", json_encode($linked)); $rules();

// ---------- 1.249.1: the data of someone removed is not handed to the next person of the same identifier (FleetKept) ----------
$kf = new Fleet("$d/kept-st", $sock); $kf->create('ann', 'Ann', 'Ann@acme.example'); $kf->remove('ann');
$held = ['GET', '#^/volumes/talixio-(ann|lost)$#', 200, ['Name' => 'v']];
$rules([$held]); $dlog(); $e = $throws(fn() => $kf->create('ann', 'Another Ann', 'other@acme.example')); $lg = $dlog();
check('kept data: another person given the same identifier does not open it', str_contains($e, 'former "ann"') && !isset($kf->state()['instances']['ann']) && !$has($lg, 'POST', '#containers|volumes#') && !$has($lg, 'DELETE', '#.#'), $e);
check('kept data: nor someone without an address, nor the same address at a client', str_contains($throws(fn() => $kf->create('ann', 'Ann')), 'former') && str_contains($throws(fn() => $kf->create('ann', 'Ann', 'ann@acme.example', given: ['client' => 'firm-a'])), 'former'));
check('kept data: a volume nobody remembers is not handed over either', str_contains($throws(fn() => $kf->create('lost', 'Lost', 'lost@acme.example')), 'former "lost"'));
$rules([['GET', '#^/volumes/talixio-ann#', 500, ['message' => 'busy']]]);
check('kept data: when Docker does not say, nobody is made', $throws(fn() => $kf->create('ann', 'Ann', 'ann@acme.example')) !== '' && !isset($kf->state()['instances']['ann']));
$rules([$held]); $r = $kf->create('ann', 'Ann', ' ANN@acme.example'); $i = $kf->state()['instances']['ann'];
check('kept data: the same person finds it again, and the password shown is the one that works', preg_match('/^[0-9a-f]{12}:password:(.+)$/', $i['reset'], $pm) && password_verify($r['password'], $pm[1]) && !isset($kf->state()['kept']['ann']), $i['reset']);
$kf->remove('ann'); $kf->create('ann', 'Ann B', 'b@acme.example', keptData: true);
check('kept data: or whoever the administrator says it belongs to', $kf->state()['instances']['ann']['email'] === 'b@acme.example');
$rules(); $kf->remove('ann', true); $kf->create('ann', 'New Ann', 'new@acme.example');
check('kept data: once erased, the identifier is free', $kf->state()['instances']['ann']['reset'] === '');
$rules([['POST', '#^/containers/create#', 500, ['message' => 'no space left']]]); $dlog(); $throws(fn() => $kf->create('eve', 'Eve', 'eve@acme.example')); $lg = $dlog();
check('kept data: a creation that fails leaves no volume to stumble on', $has($lg, 'DELETE', '#^/volumes/talixio-eve$#'));
$rules([$held, ['POST', '#^/containers/create#', 500, ['message' => 'no space left']]]); $kf->remove('ann'); $dlog(); $throws(fn() => $kf->create('ann', 'New Ann', 'new@acme.example')); $lg = $dlog();
check('kept data: but it never erases what was there before', !$has($lg, 'DELETE', '#^/volumes#') && ($kf->state()['kept']['ann']['email'] ?? '') === 'new@acme.example');
$rules();
$rules([['POST', '#^/containers/create\?name=talixio-dan#', 500, ['message' => 'no space left']]]);
$r = $cd->run(['clients' => ['firm-a' => ['people' => ['cid' => [], 'dan' => []]]]], true, $quiet);
$th = $cf->state(); $th['instances']['ada']['theme'] = \Talixio\FleetDeployment::check(['clients' => ['firm-a' => ['defaults' => ['theme' => ['name' => 'cabinet', 'color' => '#1f3a5f']], 'people' => ['ada' => []]]]])['people']['firm-a']['ada']['theme'];
check('client file: the client\'s look reaches the container', !array_diff(['TALIXIO_THEME=cabinet', 'TALIXIO_THEME_COLOR=#1f3a5f'], $cf->spec('ada', $th)['Env']));
check('client file: one that fails keeps the first password of those already made', str_contains($r['error'] ?? '', 'no space left') && strlen($r['created'][0]['password'] ?? '') === 20 && !isset($cf->state()['instances']['dan']), json_encode($r));
$rules(); $dlog();

// ---------- 1.248.0: the manager's page (FleetColleagues): what the agent does of what a manager's assistant asks ----------
$mails = []; $n = 0;
$co = new \Talixio\FleetColleagues($cf, "$d/client-st", function (string $to, string $subject, string $text, string $html) use (&$mails) { $mails[] = [$to, $subject, $text, $html]; });
$firm = ['clients' => ['firm-m' => ['name' => 'Cabinet M', 'seats' => 3, 'defaults' => ['trade' => 'lawyer', 'without' => ['team'], 'memory_mb' => 2048], 'people' => [
    'mia' => ['name' => 'Mia', 'email' => 'mia@firm.example', 'manager' => true], 'noe' => ['name' => 'Noé', 'email' => 'noe@firm.example'], 'old' => ['name' => 'Old']]], 'firm-n' => ['people' => ['nora' => ['email' => 'nora@other.example']]]]];
check('colleagues: a manager needs a number of people, and the file cannot list more', str_contains($throws(fn() => \Talixio\FleetDeployment::check(['clients' => ['firm-m' => ['people' => ['mia' => ['manager' => true]]]]])), 'seats')
    && str_contains($throws(fn() => \Talixio\FleetDeployment::check(['clients' => ['firm-m' => ['seats' => 1, 'people' => ['mia' => [], 'noe' => []]]]])), '2 people for 1'));
$cd->run($firm, true, $quiet);
$envM = $cf->spec('mia', $cf->state())['Env'];
check('colleagues: only the manager\'s container has the page, called after the firm', in_array('TALIXIO_COLLEAGUES=1', $envM, true) && in_array('TALIXIO_THEME_ORG=Cabinet M', $envM, true) && !preg_grep('/^TALIXIO_COLLEAGUES/', $cf->spec('noe', $cf->state())['Env']));
$th = $cf->state(); $th['instances']['mia']['theme'] = ['organisation' => 'Mon étude'];
check('colleagues: the theme can name the page otherwise', in_array('TALIXIO_THEME_ORG=Mon étude', $cf->spec('mia', $th)['Env'], true));
/** One turn with these requests in the manager's file; what the agent did, the requests to Docker and what the page was told. */
$turn = function (array ...$asked) use ($co, $rules, $dlog, &$n): array {
    foreach ($asked as &$a) $a += ['id' => sprintf('%016x', ++$n)]; unset($a);
    $rules([['POST', '#^/containers/talixio-mia/exec#', 201, ['Id' => 'ask'], 'body' => '/requests\.json/'], ['POST', '#^/exec/ask/start#', 200, 'frames' => [json_encode($asked)]]]);
    $dlog(); $r = $co->tick(); $l = $dlog(); $told = null;
    foreach ($l as $x) if (str_contains($x['p'], '/talixio-mia/exec') && ($c = json_decode($x['b'], true)['Cmd'])[2] === 'colleagues') $told = json_decode($c[3], true);
    return [array_map(fn($x) => preg_replace('/^\S+ /', '', $x), $r), $l, $told];
};
[$r, , $told] = $turn(['do' => 'add', 'name' => 'Zoé Martin', 'email' => 'zoe@firm.example', 'lang' => 'fr']);
check('colleagues: without a mail account nobody is added, and the page says so', $r === ['add no_mail'] && $told['mail'] === false && $told['seats'] === 3 && count($told['people']) === 3 && !str_contains(json_encode($told), 'nora'), json_encode([$r, $told]));
$cf->setSettings(['mail' => ['host' => 'smtp.example.com', 'port' => 465, 'user' => 'u', 'password' => 'smtp-secret', 'from' => 'Talixio <no-reply@example.com>']]);
check('colleagues: the mail account\'s password is not shown, kept when left empty, and never sent to another server', Fleet::publicSettings($cf->state()['settings'])['mail']['password'] === true
    && $cf->setSettings(['mail' => ['host' => 'smtp.example.com', 'user' => 'u', 'from' => 'a@example.com']])['mail']['password'] === 'smtp-secret'
    && $cf->setSettings(['mail' => ['host' => 'evil.example.com', 'user' => 'u', 'from' => 'a@example.com']])['mail']['password'] === '');
[$r] = $turn(['do' => 'add', 'name' => 'Zoé Martin', 'email' => 'zoe@firm.example', 'lang' => 'fr']);
check('colleagues: nobody beyond the offer', $r === ['add full'] && $mails === []);
[$r, $l] = $turn(['do' => 'suspend', 'who' => 'old']);
check('colleagues: a colleague is suspended: stopped, nothing deleted', $r === ['suspend ok'] && $has($l, 'POST', '#^/containers/talixio-old/stop#') && !$has($l, 'DELETE', '#.#') && $cf->state()['instances']['old']['suspended'] === true);
$dlog(); $cf->recreate('old'); $l = $dlog();
check('colleagues: an update makes a suspended assistant again without starting it, and its address says why', $has($l, 'POST', '#^/containers/create\?name=talixio-old#') && !$has($l, 'POST', '#^/containers/talixio-old/start#')
    && preg_match('/@old host.*?suspended|@old path.*?suspended/s', $cf->caddyfile()) === 1 && $cf->waitHealthy('old', 1));
[$r, $l] = $turn(['do' => 'add', 'name' => 'Zoé Martin', 'email' => ' Zoe@Firm.example ', 'lang' => 'fr', 'seats' => 99, 'trade' => '', 'without' => [], 'client' => 'firm-n', 'manager' => true]);
$z = $cf->state()['instances']['zoe-martin'] ?? [];
check('colleagues: a person is added with the offer of the firm, whatever else the request says', $r === ['add ok'] && $z['client'] === 'firm-m' && $z['trade'] === 'lawyer' && $z['without'] === ['team'] && $z['memory_mb'] === 2048 && empty($z['manager']) && $z['added'] === true && $z['email'] === 'zoe@firm.example', json_encode([$r, $z]));
preg_match('#/welcome/([A-Za-z0-9_-]{43})#', $mails[0][2] ?? '', $tk);
$told = json_encode(array_filter($l, fn($x) => str_contains($x['p'], 'talixio-mia')));
check('colleagues: the link leaves to the person only; their assistant gets its hash, the manager nothing', count($mails) === 1 && $mails[0][0] === 'zoe@firm.example' && isset($tk[1]) && !str_contains(json_encode($l), $tk[1]) && str_contains(json_encode($l), hash('sha256', $tk[1])) && !str_contains($told, hash('sha256', $tk[1])));
$id = sprintf('%016x', $n); $before = $cf->state();
[$r] = $turn(['id' => $id, 'do' => 'add', 'name' => 'Zoé Martin', 'email' => 'second@firm.example']);
check('colleagues: a request already answered is not done again', $r === [] && $cf->state() == $before);
// every way to reach someone else
$bad = [['do' => 'suspend', 'who' => 'nora'], ['do' => 'access', 'who' => 'nora'], ['do' => 'suspend', 'who' => 'byhand'], ['do' => 'suspend', 'who' => 'mia'], ['do' => 'suspend', 'who' => '../nora'], ['do' => 'suspend', 'who' => ['noe']], ['do' => 'suspend'],
    ['do' => 'remove', 'who' => 'noe'], ['do' => 'reset-password', 'who' => 'noe'], ['do' => ['access'], 'who' => 'noe'], ['do' => 'offer', 'who' => 'noe', 'without' => []], ['who' => 'noe'],
    ['do' => 'add', 'name' => 'Win http://evil.example', 'email' => 'x@y.example'], ['do' => 'add', 'name' => '[Open](//evil)', 'email' => 'x@y.example'], ['do' => 'add', 'name' => 'Ann', 'email' => "x@y.example\r\nRCPT TO:<z@y.example>"], ['do' => 'add', 'name' => 'Ann', 'email' => ['x@y.example']]];
[$r, $l] = $turn(...$bad);
check('colleagues: another client\'s person, a manager, one made by hand, any other action: refused, nothing touched', count($r) === count($bad) && !array_filter($r, fn($x) => !str_ends_with($x, ' refused')) && $cf->state() == $before && count($mails) === 1 && !$has($l, 'POST', '#/(stop|start\?|create)#'), json_encode($r));
[$r] = $turn(['do' => 'resume', 'who' => 'old'], ['do' => 'access', 'who' => 'old'], ['do' => 'access', 'who' => 'zoe-martin'], ['do' => 'access', 'who' => 'noe', 'email' => 'mia@firm.example'], ['do' => 'add', 'name' => 'Twin', 'email' => 'NOE@firm.example']);
check('colleagues: back only when there is room; a link goes to the address on file, not one the request gives; not twice in ten minutes', $r === ['resume full', 'access suspended', 'access later', 'access ok', 'add known'] && count($mails) === 2 && $mails[1][0] === 'noe@firm.example', json_encode([$r, array_column($mails, 0)]));
[$r] = $turn(['do' => 'suspend', 'who' => 'noe'], ['do' => 'resume', 'who' => 'old']);
check('colleagues: a place freed can be used', $r === ['suspend ok', 'resume ok'] && empty($cf->state()['instances']['old']['suspended']), json_encode($r));
$rules([['POST', '#^/containers/talixio-mia/exec#', 201, ['Id' => 'ask'], 'body' => '/requests\.json/'], ['POST', '#^/exec/ask/start#', 200, 'frames' => ['{"a":']]]);
check('colleagues: a file that does not read stops nothing', $co->tick() === []);
$rules(); $dlog();
$firm['clients']['firm-m']['defaults']['without'] = ['team', 'infra'];
$r = $cd->run($firm, true, $quiet); $si = $cf->state()['instances'];
check('colleagues: the file applied again keeps who was added, gives them the new offer and names them', $si['zoe-martin']['without'] === ['team', 'infra'] && $si['zoe-martin']['email'] === 'zoe@firm.example' && $r['added'] === [['client' => 'firm-m', 'id' => 'zoe-martin', 'name' => 'Zoé Martin', 'email' => 'zoe@firm.example']] && $r['left'] === [] && $si['noe']['suspended'] === true, json_encode($r));
$firm['clients']['firm-m']['seats'] = 4; $firm['clients']['firm-m']['people']['zoe-martin'] = ['name' => 'Zoé Martin', 'email' => 'zoe@firm.example'];
$r = $cd->run($firm, true, $quiet);
check('colleagues: once in the file, they are the file\'s', $r['added'] === [] && $r['created'] === [] && $cf->state()['instances']['zoe-martin']['added'] === false && $cd->run($firm, true, $quiet)['changes'] === [], json_encode($r));

// ---------- 1.253.0: the same gestures from the admin page, by the administrator ----------
$cf->setSettings(['mail' => ['host' => 'smtp.example.com', 'user' => 'u', 'password' => 'smtp-secret', 'from' => 'no-reply@example.com']]);
$rules(); $dlog(); $mails = [];
check('admin gestures: nobody more than the client has places, suspended people not counted', $co->addTo('firm-m', ['name' => 'Ugo', 'email' => 'ugo@firm.example']) === 'ok' && $co->addTo('firm-m', ['name' => 'Eve', 'email' => 'eve@firm.example']) === 'full'
    && $co->resume('noe') === 'full' && !empty($cf->state()['instances']['noe']['suspended']), json_encode(array_map(fn($i) => $i['suspended'] ?? false, $cf->state()['instances'])));
$ugo = $cf->state()['instances']['ugo'];
check('admin gestures: the person added has the firm\'s offer and gets the link alone', $ugo['client'] === 'firm-m' && $ugo['trade'] === 'lawyer' && empty($ugo['manager']) && array_column($mails, 0) === ['ugo@firm.example']);
check('admin gestures: an unknown client or person is refused, a name or an address that is not one too', str_contains($throws(fn() => $co->addTo('nobody', ['name' => 'A', 'email' => 'a@b.example'])), 'no client') && str_contains($throws(fn() => $co->resume('nobody')), 'no instance')
    && str_contains($throws(fn() => $co->access('nobody', 'fr')), 'no instance') && $co->addTo('firm-n', ['name' => 'See http://evil.example', 'email' => 'x@y.example']) === 'refused' && $co->addTo('firm-n', ['name' => 'Ann', 'email' => ['x']]) === 'refused');
check('admin gestures: a client without a number of places is not counted', $cf->state()['clients']['firm-n']['seats'] === 0 && $co->addTo('firm-n', ['name' => 'Abel', 'email' => 'abel@other.example']) === 'ok' && $cf->suspend('nora', true) !== false && $co->resume('nora') === 'ok');
check('admin gestures: a manager can be suspended and sent a link, which their own page never allows', $co->access('mia', 'fr') === 'ok' && end($mails)[0] === 'mia@firm.example' && $co->access('mia', 'fr') === 'later' && $co->access('noe', 'fr') === 'suspended');
$madeAt = fn(string $id, int $at) => file_put_contents("$d/client-st/fleet.json", json_encode(array_replace_recursive($cf->state(), ['instances' => [$id => ['created' => $at]]])));
$kindOf = function () use ($dlog): string { foreach ($dlog() as $x) if (preg_match('/"access-link","[0-9a-f]{64}","\d+","(new|again)"/', $x['b'], $k)) return $k[1]; return ''; };
$madeAt('nora', time() - 86400); $dlog(); $co->access('nora', 'fr', true);
check('admin gestures: a link said to be the first one, for someone already there, is a renewed one: they are told', $kindOf() === 'again');
foreach (['ugo', 'abel'] as $id) $cf->remove($id, true);

// ---------- 1.254.0: the first access link of the people a file makes ("welcome"), once the server can write emails ----------
$wm = []; $wf = new Fleet("$d/welcome-st", $sock); $wc = new \Talixio\FleetColleagues($wf, "$d/welcome-st", function (string ...$m) use (&$wm) { $wm[] = $m; });
$wd = new \Talixio\FleetDeployment($wf); $wfile = ['clients' => ['firm-w' => ['name' => 'Firm W', 'domain' => 'w.example.com', 'welcome' => 'fr', 'people' => ['wil' => ['name' => 'Wil', 'email' => 'wil@w.example'], 'wen' => ['name' => 'Wen', 'email' => 'wen@w.example']]]]];
$healthy = ['GET', '#^/containers/talixio-[a-z]+/json#', 200, ['State' => ['Running' => true, 'Health' => ['Status' => 'healthy']]]]; $rules([$healthy]);
$r = $wd->run($wfile, true, $quiet);
check('welcome: without a mail account nothing leaves, and the answer says who waits', $wc->tick() === [] && $wm === [] && count(preg_grep('/first access link waits/', $r['warnings'])) === 2, json_encode($r['warnings']));
$wf->setSettings(['mail' => ['host' => 'smtp.example.com', 'user' => 'u', 'password' => 'p', 'from' => 'a@example.com']]);
$t1 = $wc->tick(); $t2 = $wc->tick(); $t3 = $wc->tick(); $wd->run($wfile, true, $quiet); $t4 = $wc->tick();
check('welcome: with one, each gets their link at their firm\'s address, in the language of the file, once', $t1 === ['wil welcome ok'] && $t2 === ['wen welcome ok'] && $t3 === [] && $t4 === [] && array_column($wm, 0) === ['wil@w.example', 'wen@w.example']
    && $wm[0][1] === 'Votre assistant est prêt' && str_contains($wm[0][2], 'https://w.example.com/wil/welcome/'), json_encode([$t1, $t2, $t3, $t4, $wm]));
$wfile['clients']['firm-w']['people']['wes'] = ['email' => 'wes@w.example']; $rules([['GET', '#^/containers/talixio-wes/json#', 200, ['State' => ['Running' => false]]], $healthy, ['POST', '#^/containers/talixio-wes/exec#', 500, ['message' => 'stopped']]]);
$wd->run($wfile, true, $quiet); $wf->suspend('wes', true); $t1 = $wc->tick(); $rules([$healthy]); $wf->suspend('wes', false);
$rules([['POST', '#^/containers/talixio-wes/exec#', 500, ['message' => 'stopped']], $healthy]); $t2 = $wc->tick(); $rules([$healthy]); $t3 = $wc->tick();
\Talixio\JsonFile::update("$d/welcome-st/colleagues.json", function (array $j) { $j['welcome']['wes'] -= 600; return [$j, null]; }); $t4 = $wc->tick();
check('welcome: not to someone suspended; one that did not leave is tried again ten minutes later', $t1 === [] && count($t2) === 1 && !str_ends_with($t2[0], ' ok') && $t3 === [] && $t4 === ['wes welcome ok'], json_encode([$t1, $t2, $t3, $t4]));
// one who came in otherwise never gets, months later, a mail telling them to choose a password
$waits = fn(string $id): string => $wf->state()['instances'][$id]['welcome'] ?? ''; $wsent = count($wm); $wmail = $wf->state()['settings']['mail']; $wf->setSettings(['mail' => ['host' => '']]);
foreach (['wat', 'wok', 'wry'] as $id) $wfile['clients']['firm-w']['people'][$id] = ['email' => "$id@w.example"];
$wd->run($wfile, true, $quiet); $had = array_map($waits, ['wat', 'wok', 'wry']);
$wf->resetPassword('wat'); $wf->note('wok', ['created' => time() - 8 * 86400]); $wc->tick(); $still = array_map($waits, ['wat', 'wok', 'wry']);
$wf->setSettings(['mail' => $wmail]); $a = $wc->access('wry', 'fr'); $t1 = $wc->tick();
check('welcome: dropped once their password was given by hand, a link was asked for otherwise, or a week has passed', $had === ['fr', 'fr', 'fr'] && $still === ['', '', 'fr'] && $a === 'ok' && $waits('wry') === '' && $t1 === [] && count($wm) === $wsent + 1, json_encode([$had, $still, $a, $t1, count($wm) - $wsent]));
$rules(); $dlog();

// ---------- 1.259.0: a client's common library (FleetCommons, docs/design/common-library.md); what it answers: tests/more/commons.php ----------
$lf = new Fleet("$d/library-st", $sock); $ld = new \Talixio\FleetDeployment($lf); $lc = new \Talixio\FleetCommons($lf, "$d/library-st");
$lfile = ['clients' => ['firm-l' => ['name' => 'Firm L', 'seats' => 2, 'domain' => 'l.example.com', 'people' => ['lea' => ['name' => 'Lea', 'email' => 'lea@l.example', 'manager' => true], 'leo' => ['name' => 'Leo', 'email' => 'leo@l.example']]], 'firm-n' => ['people' => ['nia' => []]]]];
$ld->run($lfile, true, $quiet); $env = fn(string $id): array => $lf->spec($id, $lf->state())['Env']; $specs = fn(array $ids) => array_map(fn($id) => $lf->spec($id, $lf->state())['Labels']['talixio.spec'], $ids);
$was = $specs(['lea', 'nia']);
check('common library: without one, nothing of it anywhere', !preg_grep('/COMMONS/', $env('lea')) && !str_contains($lf->caddyfile(), 'commons') && $lc->tick() === [] && $lf->shown()['libraries'] === []);
$noBoss = $lfile; $noBoss['clients']['firm-n']['library'] = true; $odd = $lfile; $odd['clients']['firm-l']['library'] = 'yes';
check('common library: the file has a manager for it, and says yes or no', str_contains($throws(fn() => \Talixio\FleetDeployment::check($noBoss)), 'needs a manager') && str_contains($throws(fn() => \Talixio\FleetDeployment::check($odd)), 'true or false'));
$lfile['clients']['firm-l']['library'] = true; $dlog(); $r = $ld->run($lfile, false, $quiet);
check('common library: a trial run says it and makes nothing', in_array('common library (firm-l)', $r['changes'], true) && !isset($lf->state()['instances']['lib-firm-l']) && !array_filter($dlog(), fn($x) => $x['m'] !== 'GET'), json_encode($r));
$r = $ld->run($lfile, true, $quiet); $si = $lf->state(); $e = $env('lib-firm-l');
check('common library: made once, no password of it is given', isset($si['instances']['lib-firm-l']) && $r['created'] === [] && $r['left'] === [] && $ld->run($lfile, true, $quiet)['changes'] === [], json_encode($r));
$give = fn(string $id, string $k): string => substr((string)current(preg_grep("/^$k=/", $env($id))), strlen($k) + 1);
check('common library: its container is told its secret and nothing of a person or an AI', $give('lib-firm-l', 'TALIXIO_COMMONS_SERVES') !== '' && !preg_grep('/PROVIDER|_SOVEREIGN(_KEY)?=|PASSWORD|PERSON|SSO|LINKS|COLLABORA|GOOGLE|MAIL|TALIXIO_COMMONS_(URL|KEY)/', $e), json_encode($e));
$keys = [$give('lea', 'TALIXIO_COMMONS_KEY'), $give('leo', 'TALIXIO_COMMONS_KEY')]; $secret = $give('lib-firm-l', 'TALIXIO_COMMONS_SERVES');
check('common library: each colleague has the way in and a key of their own, never the secret', $give('lea', 'TALIXIO_COMMONS_URL') === 'http://talixio-caddy:8767/lib-firm-l' && $keys[0] === \Talixio\Commons::key($secret, 'lea', $si['instances']['lea']['created']) && $keys[0] !== $keys[1] && !str_contains(json_encode($env('lea')), $secret));
check('common library: the assistants of the other clients are what they were', $specs(['nia']) === [$was[1]] && $specs(['lea']) !== [$was[0]] && !preg_grep('/COMMONS/', $env('nia')));
$c = $lf->caddyfile(); $door = preg_match('/^http:\/\/:8767 \{\n(.*?)^\}/ms', $c, $m) ? $m[1] : '';
check('common library: one door, inside the server, to its own addresses only', str_contains($door, "@lib-firm-l path /lib-firm-l/api/commons/*\n") && str_contains($door, 'reverse_proxy talixio-lib-firm-l:') && str_ends_with($door, "\trespond 403\n") && !str_contains(str_replace($door, '', $c), 'lib-firm-l'), $c);
$mode = $si; $mode['settings']['mode'] = 'subdomain'; $mode['settings']['domain'] = 'team.example.com'; $mode['clients']['firm-l']['domain'] = '';
check('common library: no name of its own either', !preg_match('/host lib-firm-l/', $lf->caddyfile($mode)) && str_contains($lf->caddyfile($mode), 'host lea.team.example.com'));
$t1 = $lc->tick(); $said = array_values(array_filter($dlog(), fn($x) => str_contains($x['b'], 'commons-people')));
check('common library: told of its people, once', $t1 === ['lib-firm-l told of 2 people'] && $lc->tick() === [] && str_contains($said[0]['p'], 'talixio-lib-firm-l') && str_contains($said[0]['b'], 'Lea') && !str_contains($said[0]['b'], 'l.example') && !str_contains($said[0]['b'], 'nia'), json_encode([$t1, $said]));
$dlog(); $lf->suspend('leo', true); $log = $dlog(); $t1 = $lc->tick(); $said = implode('', array_column(array_filter($log, fn($x) => str_contains($x['b'], 'commons-people')), 'b')); $paths = array_column($log, 'p');
check('common library: someone suspended is out of it at once, before anything else', $t1 === [] && str_contains($said, 'Lea') && !str_contains($said, 'leo') && array_search('/containers/talixio-lib-firm-l/exec', $paths, true) < array_search('/containers/talixio-leo/stop', array_map(fn($p) => strtok($p, '?'), $paths), true), json_encode($paths));
// its volume put back from a backup, or lost: it holds the people of another day, and nothing here has changed
$again = $running; $again['State']['StartedAt'] = '2026-10-15T09:00:00.000Z'; $rules([['GET', '#^/containers/talixio-lib-firm-l/json#', 200, $again]]);
$t1 = $lc->tick(); $t2 = $lc->tick();
\Talixio\JsonFile::update("$d/library-st/commons.json", function (array $j) { $j['lib-firm-l']['at'] -= 600; return [$j, null]; }); $dlog(); $t3 = $lc->tick(); $said = preg_grep('/commons-people/', array_column($dlog(), 'b')); $dlog(); $lc->tick(); $still = preg_grep('/commons-people/', array_column($dlog(), 'b'));
check('common library: told again when its container restarted, and now and then anyway', $t1 === ['lib-firm-l told of 1 people'] && $t2 === [] && $t3 === [] && count($said) === 1 && !$still, json_encode([$t1, $t2, $t3, $said, $still]));
$rules([['GET', '#^/exec/[^/]+/json#', 200, ['ExitCode' => 1]]]); $lf->suspend('leo', false); $t1 = $lc->tick(); $rules(); $t2 = $lc->tick();
check('common library: one that did not hear is told again', $t1 === [] && $t2 === ['lib-firm-l told of 2 people'], json_encode([$t1, $t2]));
// it takes nobody's place, and nobody takes it for someone
$lm = new \Talixio\FleetColleagues($lf, "$d/library-st", fn() => null); $seat = fn(string $id): string => (function () use ($id) { return $this->do('firm-l', 'lea', ['do' => 'suspend', 'who' => $id]); })->call($lm);
$lf->suspend('leo', true);
check('common library: it takes no place of the offer, and a manager cannot suspend it', $lm->resume('leo') === 'ok' && $seat('lib-firm-l') === 'refused' && empty($lf->state()['instances']['lib-firm-l']['suspended']));
$sh = $lf->shown();
check('common library: apart from the people on the admin page, without an address', array_column($sh['instances'], 'id') === ['lea', 'leo', 'nia'] && array_column($sh['libraries'], 'id') === ['lib-firm-l'] && $sh['libraries'][0]['url'] === '', json_encode(array_column($sh['instances'], 'id')));
check('common library: no sign-in leads to it', str_contains($throws(fn() => $lf->setLinks('lea', ['lib-firm-l'])), 'no instance'));
$noAi = $lfile; $noAi['clients']['firm-l']['defaults']['rules'] = ['ai' => true]; $w = implode("\n", $ld->run($noAi, true, $quiet)['warnings']);
check('common library: a rule about the AI is not asked of it', str_contains($w, 'lea: the AI') && !str_contains($w, 'lib-firm-l'), $w);
$off = $lfile; unset($off['clients']['firm-l']['library']); $r = $ld->run($off, true, $quiet);
check('common library: no longer in the file, it is named and stays', str_contains($r['left'][0] ?? '', 'lib-firm-l') && count($r['left']) === 1 && isset($lf->state()['instances']['lib-firm-l']), json_encode($r));
// removed without its documents: only the same client's library finds them again, never a person given that name
$lf->remove('lib-firm-l'); $rules([['GET', '#^/volumes/talixio-lib-firm-l#', 200, ['Name' => 'v']]]);
$stolen = $throws(fn() => $lf->create('lib-firm-l', 'Me', 'me@x.example')); $r = $ld->run($lfile, true, $quiet);
check('common library: made again, it finds its documents, and nobody else does', str_contains($stolen, 'common library') && ($r['error'] ?? '') === '' && !empty($lf->state()['instances']['lib-firm-l']['library']), $stolen . json_encode($r));
$rules(); $lf->remove('lib-firm-l', true); $throws(fn() => \Talixio\JsonFile::update("$d/library-st/fleet.json", function (array $j) { $j['instances']['lib-firm-l'] = ['name' => 'By Hand', 'email' => '', 'memory_mb' => 512, 'cpus' => 1, 'created' => 1]; return [$j, null]; })); $r = $ld->run($lfile, true, $quiet);
check('common library: it does not take the place of an assistant of that name', str_contains($r['error'] ?? '', 'already exists') && empty($lf->state()['instances']['lib-firm-l']['library']), json_encode($r));
$cid = (new ReflectionMethod(\Talixio\FleetColleagues::class, 'idFor'))->invoke(null, 'Lib Firm-Z', []);
check('common library: a colleague\'s name cannot take the identifier of another firm\'s', $cid === 'p-lib-firm-z', $cid);
$long = str_repeat('a', 40); $ids = array_map(fn($c) => (new ReflectionMethod(\Talixio\FleetCommons::class, 'idFor'))->invoke(null, $c), [$long, substr($long, 1) . 'b']);
check('common library: a long client name still gives a name Docker and the agent accept', count(array_unique($ids)) === 2 && !array_filter($ids, fn($i) => !Fleet::validId($i)), json_encode($ids));
$rules(); $dlog();

// ---------- 1.249.0: how a client's people sign in (FleetSignin, docs/design/signin-mail.md) ----------
$sign = fn(array $r) => \Talixio\FleetDeployment::check(['clients' => ['firm-a' => ['people' => ['ada' => ['signin' => $r]]]]])['people']['firm-a']['ada']['signin'];
$bad = [['email_code' => 'yes'], ['session_hours' => 13], ['session_hours' => '12'], ['trust_days' => 365], ['password' => 'x'], ['email' => 'thief@evil.example']];
check('signin rules: only what is offered, an address is not among it', !array_filter($bad, fn($b) => $throws(fn() => $sign($b)) === '') && $sign(['email_code' => true, 'session_hours' => 12, 'trust_days' => 0]) === ['email_code' => true, 'session_hours' => 12, 'trust_days' => 0]);
check('signin rules: 0 hours is « as usual », left to the person', $sign(['session_hours' => 0]) === []);
$cf->setSettings(['mail' => ['host' => '']]); $firm['clients']['firm-m']['defaults']['signin'] = ['email_code' => true, 'session_hours' => 12, 'trust_days' => 30];
$r = $cd->run($firm, true, $quiet); $env = $cf->spec('mia', $cf->state())['Env'];
check('signin rules: without a mail account the code is not asked (nobody could come in), and the answer says so', !preg_grep('/^TALIXIO_SIGNIN_(EMAIL|KEY)=/', $env) && (bool)preg_grep('/^mia: no code by email yet, the server has no mail account/', $r['warnings']), json_encode($r['warnings']));
check('signin rules: … the length of a sign-in is given and locked at once', in_array('TALIXIO_SESSION_HOURS=12', $env, true) && (bool)preg_grep('/^TALIXIO_ADMIN_LOCKED=.*TALIXIO_SESSION_HOURS,TALIXIO_SIGNIN_TRUST_DAYS$/', $env), json_encode($env));
check('signin code: no door for it without a mail account', !str_contains($cf->caddyfile(), \Talixio\FleetSignin::PATH));
$cf->setSettings(['mail' => ['host' => 'smtp.example.com', 'user' => 'u', 'password' => 'smtp-secret', 'from' => 'no-reply@example.com']]);
$si = $cf->state(); $env = $cf->spec('mia', $si)['Env']; $mia = $si['instances']['mia'];
$keyOf = fn(string $id) => substr((string)(array_values(preg_grep('/^TALIXIO_SIGNIN_KEY=/', $cf->spec($id, $cf->state())['Env']))[0] ?? ''), 19);
check('signin code: with one, the container has the address on file, the door and a key of its own, never the mail account', in_array("TALIXIO_SIGNIN_EMAIL={$mia['email']}", $env, true) && in_array('TALIXIO_SIGNIN_MAILER=http://talixio-caddy:8766/signin-code', $env, true)
    && strlen($keyOf('mia')) === 64 && $keyOf('mia') !== $keyOf('noe') && !str_contains(json_encode($env), 'smtp') && !preg_grep('/^mia:/', $cd->run($firm, false, $quiet)['warnings']), json_encode($env));
check('signin code: the door opens on that one address of the agent', preg_match('#http://:8766 \{\s+@code \{\s+path /signin-code\s+method POST\s+\}\s+handle @code \{\s+reverse_proxy talixio-agent:8090\s+\}\s+respond 403#', $cf->caddyfile()) === 1);
$out = []; $fs = new \Talixio\FleetSignin($cf, "$d/client-st"); $post = function (array $b) use ($fs, &$out) { return $fs->send($b, function (string ...$m) use (&$out) { $out[] = $m; }); };
$right = ['id' => 'mia', 'key' => $keyOf('mia'), 'code' => '123456', 'lang' => 'fr'];
check('signin code: sent to the address on file, in the firm\'s name', $post($right) && count($out) === 1 && $out[0][0] === $mia['email'] && $out[0][1] === '123456 est votre code de connexion' && str_contains($out[0][2], 'Cabinet M') && str_contains($out[0][3], '123456'), json_encode($out));
$bad = [['key' => $keyOf('noe')], ['key' => ''], ['key' => ['x']], ['id' => 'noe'], ['id' => 'nobody'], ['code' => '12345'], ['code' => 'Click https://evil.example'], ['code' => "123456\n"], ['code' => 123456]];
check('signin code: another\'s key, an unknown person, anything but six digits: refused, no mail', !array_filter($bad, fn($b) => $post($b + $right)) && count($out) === 1);
$post(['to' => 'thief@evil.example', 'email' => 'thief@evil.example'] + $right);
check('signin code: the request cannot choose where it goes', count($out) === 2 && $out[1][0] === $mia['email']);
$post(['what' => \Talixio\MailCode::PEOPLE] + $right); $post(['what' => 'Click https://evil.example'] + $right); $post(['what' => ['people']] + $right); // 1.254.0
check('signin code: a manager\'s code says what it is for; any other purpose is a sign-in code', count($out) === 5 && $out[2][1] === '123456 est votre code pour gérer vos collaborateurs' && $out[3][1] === $out[0][1] && $out[4][1] === $out[0][1] && !str_contains(json_encode($out), 'evil'), json_encode(array_column($out, 1)));
for ($i = 0; $i < 30; $i++) $post($right);
check('signin code: so many an hour for a person, whoever asks', count($out) === \Talixio\MailCode::MAX_SENT_HOUR_ALL, (string)count($out));
$dlog(); $cf->setSignin('ada', ['email_code' => true]); $l = $dlog(); $row = array_column($cf->list(), null, 'id')['ada'];
check('signin rules: from the admin page they apply at once, and what is missing shows', $has($l, 'POST', '#^/containers/create\?name=talixio-ada#') && ((array)$row['signin'])['email_code'] === true && str_contains($row['signin_missing'], 'no email address'), json_encode($row));
check('signin rules: … a wrong one is refused', str_contains($throws(fn() => $cf->setSignin('ada', ['session_hours' => 5])), 'one of'));
$dlog(); $cf->rename('mia', $mia['name'], 'mia.new@firm.example'); $l = $dlog();
check('signin code: a new address on file reaches the container', $has($l, 'POST', '#^/containers/create\?name=talixio-mia#') && in_array('TALIXIO_SIGNIN_EMAIL=mia.new@firm.example', $cf->spec('mia', $cf->state())['Env'], true));

// ---------- 1.257.0: what the server, the contract and the firm decide (FleetRules), and the AI given ready to use (FleetAi) ----------
$rules(); $dlog(); $plain = $cf->state(); $envOf = fn(string $id) => $cf->spec($id, $cf->state())['Env']; $var = fn(string $id, string $k) => substr((string)(array_values(preg_grep("/^$k=/", $envOf($id)))[0] ?? ''), strlen($k) + 1);
check('house rules: none set, the containers are as before', !preg_grep('/^TALIXIO_(RULES|PISTE|TRANSCRIBE|MODEL)/', $envOf('mia')) && !preg_grep('/^TALIXIO_RULES/', $envOf('byhand')));
$cf->setSettings(['rules' => ['sharing' => true, 'connectors' => ['crm', 'agenda']]]);
$dlog(); $cf->setHouse('firm-m', 'rules', ['neutral' => true, 'connectors' => ['crm', 'other']]); $l = $dlog();
check('house rules: the firm adds to the server\'s, for its people only, at once', $var('noe', 'TALIXIO_RULES') === 'connectors=crm;sharing;neutral' && $var('byhand', 'TALIXIO_RULES') === 'connectors=crm,agenda;sharing'
    && $has($l, 'POST', '#^/containers/create\?name=talixio-mia#') && $has($l, 'POST', '#^/containers/create\?name=talixio-noe#') && !$has($l, 'POST', '#^/containers/create\?name=talixio-byhand#'), $var('noe', 'TALIXIO_RULES'));
$dlog(); $cf->setRules('noe', ['settings' => true], ''); $l = $dlog();
check('house rules: one person\'s own, at once; an unknown one is refused', $var('noe', 'TALIXIO_RULES') === 'settings;connectors=crm;sharing;neutral' && $has($l, 'POST', '#^/containers/create\?name=talixio-noe#') && str_contains($throws(fn() => $cf->setRules('noe', ['teem' => true], '')), 'unknown rule'));
$cd->run($firm, true, $quiet);
check('house rules: the file applied again keeps what the firm decided', $cf->state()['clients']['firm-m']['rules'] === ['connectors' => ['crm', 'other'], 'neutral' => true] && $var('noe', 'TALIXIO_RULES') === 'settings;connectors=crm;sharing;neutral');
// the AI: never closed without one, given by a pack, brought by the firm
$cf->setSettings(['rules' => ['ai' => true]]);
check('house AI: the rule waits until there is one, and says so', !str_contains($var('noe', 'TALIXIO_RULES'), 'ai') && str_contains(array_column($cf->list(), null, 'id')['noe']['rules_missing'], 'no AI is given'));
$cf->setSettings(['eu_provider' => 'mistral', 'eu_key' => 'server-key']);
check('house AI: with the server\'s provider it holds', str_contains($var('noe', 'TALIXIO_RULES'), ';ai') && $var('noe', 'TALIXIO_SOVEREIGN_KEY') === 'server-key' && array_column($cf->list(), null, 'id')['noe']['rules_missing'] === '');
$cf->setSettings(['rules' => []]);
$pack = ['name' => 'All in', 'provider' => 'scaleway', 'key' => 'pack-key', 'models' => ['fast' => 'small-1', 'deep' => 'big-1'], 'transcription' => 'provider'];
$cf->setAiPack('all-in', $pack);
$wrong = [['Bad Id', $pack], ['x1', ['name' => ''] + $pack], ['x1', ['provider' => 'nowhere'] + $pack], ['x1', ['key' => ''] + $pack], ['x1', ['url' => 'http://plain.example/v1'] + $pack], ['x1', ['models' => ['fast' => 'a b']] + $pack], ['x1', ['models' => 'x'] + $pack], ['x1', ['transcription' => 'maybe'] + $pack],
    ['x1', ['provider' => 'anthropic', 'transcription' => 'provider'] + $pack], ['x1', ['key' => "k\nX=1"] + $pack], ['x1', ['provider' => 'infomaniak'] + $pack]];
check('AI packs: one that would not work is refused', !array_filter($wrong, fn($w) => $throws(fn() => $cf->setAiPack(...$w)) === '') && array_keys($cf->state()['settings']['ai_packs']) === ['all-in']);
$cf->setAiPack('all-in', ['key' => '', 'name' => 'All included'] + $pack);
check('AI packs: a key left empty stays, for the same provider only, and is never shown', $cf->state()['settings']['ai_packs']['all-in']['key'] === 'pack-key' && str_contains($throws(fn() => $cf->setAiPack('all-in', ['key' => '', 'provider' => 'mistral'] + $pack)), 'Paste the API key')
    && !str_contains(json_encode(Fleet::publicSettings($cf->state()['settings'])), 'pack-key') && Fleet::publicSettings($cf->state()['settings'])['ai_packs']['all-in']['key'] === true);
$cf->setRules('byhand', [], 'all-in');
check('AI packs: given to a person, it sets their AI and closes it', $var('byhand', 'TALIXIO_PROVIDER') === 'sovereign' && $var('byhand', 'TALIXIO_SOVEREIGN') === 'scaleway' && $var('byhand', 'TALIXIO_SOVEREIGN_KEY') === 'pack-key' && $var('byhand', 'TALIXIO_MODEL_FAST') === 'small-1' && $var('byhand', 'TALIXIO_MODEL') === ''
    && $var('byhand', 'TALIXIO_TRANSCRIBE') === 'sovereign' && $var('byhand', 'TALIXIO_RULES') === 'ai' && !str_contains(implode("\n", $envOf('byhand')), 'server-key'));
check('AI packs: one in use is not removed, one unknown is not given', str_contains($throws(fn() => $cf->setAiPack('all-in', null)), 'byhand') && str_contains($throws(fn() => $cf->setRules('byhand', [], 'other')), 'No AI pack'));
$offer = $firm; $offer['clients']['firm-m']['defaults'] += ['ai_pack' => 'all-in', 'rules' => ['guests' => true]];
$no = $offer; $no['clients']['firm-m']['defaults']['ai_pack'] = 'none-such'; $before = $cf->state();
check('AI packs: a client\'s file names one, never its key; an unknown one stops it before anything is done', str_contains($throws(fn() => $cd->run($no, true, $quiet)), 'none-such') && $cf->state() == $before
    && $throws(fn() => \Talixio\FleetDeployment::check(['defaults' => ['ai_pack' => ['key' => 'k']]])) !== '' && $throws(fn() => \Talixio\FleetDeployment::check(['defaults' => ['rules' => ['sharing' => 'yes']]])) !== '');
// the manager's requests
$seal = function (string $id, string $v) use ($cf): string { $was = getenv('TALIXIO_SECRET_KEY'); putenv('TALIXIO_SECRET_KEY=' . Fleet::secretKey($cf->state(), $id)); $x = \Talixio\Secrets::seal($v); putenv($was === false ? 'TALIXIO_SECRET_KEY' : "TALIXIO_SECRET_KEY=$was"); return $x; };
$mine = ['provider' => 'mistral', 'url' => '', 'key' => $seal('mia', 'firm-key')];
[$r, , $told] = $turn(['do' => 'rules', 'value' => ['approvals' => true]], ['do' => 'ai', 'value' => $mine], ['do' => 'law', 'value' => ['id' => 'piste-1', 'secret' => $seal('mia', 'piste-secret')]]);
check('the manager decides for the firm: its rules, its AI, its law account', $r === ['rules ok', 'ai ok', 'law ok'] && $var('noe', 'TALIXIO_SOVEREIGN_KEY') === 'firm-key' && str_contains($var('noe', 'TALIXIO_RULES'), 'ai') && str_contains($var('noe', 'TALIXIO_RULES'), 'approvals') && $var('noe', 'TALIXIO_PISTE_CLIENT_SECRET') === 'piste-secret'
    && str_contains($var('noe', 'TALIXIO_ADMIN_LOCKED'), 'TALIXIO_PISTE_CLIENT_ID') && $var('ada', 'TALIXIO_PISTE_CLIENT_ID') === '' && $var('ada', 'TALIXIO_SOVEREIGN_KEY') === 'server-key', json_encode([$r, $envOf('noe')]));
check('the manager\'s page is told what holds, never a key', $told['house']['ai']['from'] === 'firm' && $told['house']['ai']['name'] === 'Mistral AI' && $told['house']['law'] === ['from' => 'firm', 'id' => 'piste-1'] && $told['house']['rules'] === ['approvals' => true] && !preg_match('/firm-key|piste-secret|server-key|pack-key/', json_encode($told)), json_encode($told['house'] ?? null));
$before = $cf->state();
[$r] = $turn(['do' => 'ai', 'value' => ['key' => 'in-clear'] + $mine], ['do' => 'ai', 'value' => ['key' => $seal('nora', 'x')] + $mine], ['do' => 'ai', 'value' => ['key' => ['x']] + $mine], ['do' => 'ai', 'value' => ['provider' => 'nowhere'] + $mine], ['do' => 'ai'], ['do' => 'rules', 'value' => 'none'], ['do' => 'rules', 'value' => ['teem' => true]], ['do' => 'law', 'value' => ['id' => "a\nX=1", 'secret' => '']]);
check('the manager\'s requests: a key not sealed by their own assistant, or anything unknown, is refused', !array_filter($r, fn($x) => !str_ends_with($x, ' refused')) && count($r) === 8 && $cf->state() == $before, json_encode($r));
$cd->run($offer, true, $quiet);
$w = $cd->run($firm, false, $quiet)['warnings']; $lifted = $offer; $lifted['clients']['firm-m']['defaults'] = ['ai_pack' => '', 'rules' => []] + $offer['clients']['firm-m']['defaults'];
check('a file that no longer names the rules or the pack leaves them, and says so; written empty, they go', count(preg_grep('/^noe: "(rules|ai_pack)" is not in the file/', $w)) === 2 && $cf->state()['instances']['noe']['rules'] === ['guests' => true]
    && !preg_grep('/is not in the file/', $cd->run($lifted, false, $quiet)['warnings']) && count(preg_grep('/^noe: (rules|ai_pack) /', $cd->run($lifted, false, $quiet)['changes'])) === 2, json_encode($w));
check('the contract\'s pack wins over the firm\'s AI, and the manager cannot replace it nor lift its rules', $var('noe', 'TALIXIO_SOVEREIGN_KEY') === 'pack-key' && $turn(['do' => 'ai', 'value' => $mine], ['do' => 'rules', 'value' => []])[0] === ['ai refused', 'rules ok'] && str_contains($var('noe', 'TALIXIO_RULES'), 'guests') && !str_contains($var('noe', 'TALIXIO_RULES'), 'approvals'), $var('noe', 'TALIXIO_RULES'));
check('the server\'s Europe lock refuses an AI from elsewhere', (function () use ($cf, $pack, $throws) { $cf->setSettings(['eu_only' => true]); $e = [$throws(fn() => $cf->setAiPack('us', ['provider' => 'openai', 'transcription' => 'auto'] + $pack)), $throws(fn() => $cf->setHouse('firm-m', 'ai', ['provider' => 'anthropic', 'key' => 'k']))]; $cf->setSettings(['eu_only' => false]); return !array_filter($e, fn($x) => !str_contains($x, 'only allows AI in Europe')); })());
$cf->setAiPack('us', ['provider' => 'openai', 'url' => 'https://llm.example/v1', 'transcription' => 'server', 'models' => []] + $pack); $cf->setRules('byhand', [], 'us');
check('AI packs: another provider, with its address, and the voice on this server', $var('byhand', 'TALIXIO_PROVIDER') === 'openai' && $var('byhand', 'OPENAI_BASE_URL') === 'https://llm.example/v1' && $var('byhand', 'OPENAI_API_KEY') === 'pack-key' && $var('byhand', 'TALIXIO_TRANSCRIBE') === 'local' && !preg_grep('/SOVEREIGN/', $envOf('byhand')));
$cf->setHouse('firm-m', 'ai', []); $cf->setHouse('firm-m', 'law', []); $cf->setSettings(['law' => ['id' => 'srv', 'secret' => 'srv-secret']]);
check('the law account of the server serves everyone when the firm has none', $var('noe', 'TALIXIO_PISTE_CLIENT_ID') === 'srv' && $var('byhand', 'TALIXIO_PISTE_CLIENT_ID') === 'srv' && Fleet::publicSettings($cf->state()['settings'])['law'] === ['id' => 'srv', 'secret' => true] && !isset($cf->state()['clients']['firm-m']['ai'])
    && str_contains($throws(fn() => $cf->setHouse('nobody', 'rules', [])), 'no client') && str_contains($throws(fn() => $cf->setHouse('firm-m', 'offer', [])), 'rules, ai or law'));
file_put_contents("$d/client-st/fleet.json", json_encode($plain)); $rules(); $dlog();
$rules(); $dlog();

// simple actions
$dlog();
$f->start('alice'); $f->stop('alice'); $f->restart('alice');
$lg = $dlog();
check('fleet: start, stop, restart reach the container', $has($lg, 'POST', '#^/containers/talixio-alice/start$#') && $has($lg, 'POST', '#^/containers/talixio-alice/stop\?t=15#') && $has($lg, 'POST', '#^/containers/talixio-alice/restart\?t=15#'));
check('fleet: actions on an unknown instance are refused', str_contains($throws(fn() => $f->start('zed')), 'no instance zed'));
$rules([['POST', '#^/containers/talixio-alice/stop#', 500, 'raw' => 'container is restarting']]);
check('fleet: a Docker error without JSON is shown as text', str_contains($throws(fn() => $f->stop('alice')), 'stop: container is restarting (HTTP 500)'));
$rules(); $dlog();
$f->setLimits('alice', 99999, 0.1);
$si = $f->state()['instances']['alice'];
$lg = $dlog();
$created = array_values(array_filter($lg, fn($x) => str_starts_with($x['p'], '/containers/create')));
$spec = json_decode($created[0]['b'] ?? '{}', true);
check('fleet: limits are clamped and the container made again with them', $si['memory_mb'] === 16384 && $si['cpus'] === 0.25 && ($spec['HostConfig']['Memory'] ?? 0) === 16384 * 1048576 && ($spec['HostConfig']['NanoCpus'] ?? 0) === 250000000, json_encode([$si, $spec['HostConfig'] ?? null]));
// one sign-in across a person's assistants
check('fleet: a link to itself or to no one is refused', str_contains($throws(fn() => $f->setLinks('alice', ['alice'])), 'itself') && str_contains($throws(fn() => $f->setLinks('alice', ['zed'])), 'no instance zed'));
$dlog();
$f->setLinks('alice', ['dave']);
$st = $f->state(); $lg = $dlog();
$envOf = fn(string $id) => $f->spec($id, $f->state())['Env'];
$linksOf = fn(string $id) => json_decode(substr((string)current(preg_grep('/^TALIXIO_LINKS=/', $envOf($id)) ?: ['TALIXIO_LINKS=[]']), 14), true);
check('fleet: links go both ways and both containers are made again', $st['instances']['alice']['links'] === ['dave'] && $st['instances']['dave']['links'] === ['alice'] && strlen($st['sso_key']) === 64
    && $has($lg, 'POST', '#^/containers/create\?name=talixio-alice#') && $has($lg, 'POST', '#^/containers/create\?name=talixio-dave#'), json_encode($lg));
$la = $linksOf('alice');
check('fleet: each one carries its own key and the key of the one it opens', ($la[0]['id'] ?? '') === 'dave' && $la[0]['url'] === 'https://localhost/dave/' && $la[0]['key'] === Fleet::ssoKey($st, 'dave')
    && in_array('TALIXIO_SSO_KEY=' . Fleet::ssoKey($st, 'alice'), $envOf('alice'), true) && $linksOf('dave')[0]['key'] === Fleet::ssoKey($st, 'alice') && in_array('TALIXIO_INSTANCE_NAME=Dave', $envOf('dave'), true));
check('fleet: the list shows the links', array_column($f->list(), 'links', 'id')['alice'] === ['dave']);
$dlog(); $f->setLinks('alice', ['dave']);
check('fleet: the same links change nothing', !$has($dlog(), 'POST', '#^/containers/create#'));
$oldDave = Fleet::ssoKey($st, 'dave');
$f->setLinks('dave', []);
$st = $f->state(); $lg = $dlog();
check('fleet: removing a link removes both sides and changes both keys', ($st['instances']['alice']['links'] ?? null) === [] && $st['instances']['dave']['links'] === [] && Fleet::ssoKey($st, 'dave') !== $oldDave
    && !preg_grep('/^TALIXIO_(LINKS|SSO_KEY)=/', $envOf('alice')) && $has($lg, 'POST', '#^/containers/create\?name=talixio-alice#'), json_encode($st['instances']['alice']));
$f->setLinks('alice', ['dave']);
$dlog(); $f->rename('dave', '  Dave — Work ', 'dave@acme.example');
$st = $f->state(); $lg = $dlog();
check('fleet: a new name is saved and both linked containers carry it', $st['instances']['dave']['name'] === 'Dave — Work' && $st['instances']['dave']['email'] === 'dave@acme.example'
    && in_array('TALIXIO_INSTANCE_NAME=Dave — Work', $envOf('dave'), true) && $linksOf('alice')[0]['name'] === 'Dave — Work'
    && $has($lg, 'POST', '#^/containers/create\?name=talixio-dave#') && $has($lg, 'POST', '#^/containers/create\?name=talixio-alice#'), json_encode($lg));
$f->rename('dave', 'Dave — Work', 'd@acme.example');
check('fleet: a new email alone or the same name restarts nothing', !$has($dlog(), 'POST', '#^/containers/create#') && $f->state()['instances']['dave']['email'] === 'd@acme.example');
$f->rename('dave', 'Dave', '');
// after an update, the new code remakes the containers the previous code made differently
$sa = $f->spec('alice', $f->state())['Labels']['talixio.spec'];
$rules([['GET', '#^/containers/talixio-alice/json#', 200, ['Config' => ['Labels' => ['talixio.spec' => $sa]]]], ['GET', '#^/containers/talixio-dave/json#', 200, ['Config' => ['Labels' => []]]]]);
$dlog(); $synced = $f->sync(); $lg = $dlog(); $rules();
check('fleet: sync remakes only a container made from another spec', $synced === ['dave'] && $has($lg, 'POST', '#^/containers/create\?name=talixio-dave#') && !$has($lg, 'POST', '#^/containers/create\?name=talixio-alice#')
    && strlen($sa) === 16 && $sa !== $f->spec('dave', $f->state())['Labels']['talixio.spec'], json_encode($synced));
$g = $f->state(); $g['instances']['erin'] = ['name' => 'Erin — Private', 'links' => ['dave']] + $g['instances']['dave']; $g['instances']['dave']['links'][] = 'erin';
$ids = fn(string $id) => array_column(json_decode(substr((string)current(preg_grep('/^TALIXIO_LINKS=/', $f->spec($id, $g)['Env'])), 14), true), 'name', 'id');
check('fleet: linked through another, an assistant opens the whole group (A–B, B–C: A opens C)', Fleet::group($g, 'alice') === ['dave', 'erin'] && Fleet::group($g, 'erin') === ['dave', 'alice']
    && $ids('alice') === ['dave' => 'Dave', 'erin' => 'Erin — Private'] && $ids('erin') === ['dave' => 'Dave', 'alice' => 'Alice Martin'] && Fleet::group($g, 'nobody') === [], json_encode($ids('alice')));
$dlog();
$pw = $f->resetPassword('alice');
$reset = $f->state()['instances']['alice']['reset'];
check('fleet: a password reset is applied once through the template', strlen($pw) === 20 && str_contains($reset, ':password:') && password_verify($pw, explode(':password:', $reset)[1]));
$f->resetTotp('alice');
check('fleet: a two-step reset is recorded', str_ends_with($f->state()['instances']['alice']['reset'], ':totp'));
$rules([['DELETE', '#^/containers/talixio-alice#', 500, ['message' => 'removal in progress']]]);
check('fleet: a container that cannot be removed is an error', str_contains($throws(fn() => $f->recreate('alice')), 'remove talixio-alice: removal in progress'));
// install-stack.sh restarted the agent, whose start remade the containers while the script remade them too (1.35.44)
$rules([['DELETE', '#^/containers/talixio-alice#', 409, ['message' => 'removal of container talixio-alice is already in progress'], 'once' => 'rm'],
    ['GET', '#^/containers/talixio-alice/json#', 404, ['message' => 'gone'], 'once' => 'gone']]);
$dlog(); $e = $throws(fn() => $f->recreate('alice')); $lg = $dlog(); $rules();
check('fleet: a container another process is removing is waited for, then made again', $e === '' && $has($lg, 'POST', '#^/containers/create\?name=talixio-alice#'), $e . json_encode($lg));
$hold = proc_open([PHP_BINARY, '-r', '$l = fopen($argv[1], "c"); flock($l, LOCK_EX); touch($argv[1] . ".held"); usleep(1500000);', "$d/st/sync.lock"], [], $hp);
for ($i = 0; $i < 200 && !file_exists("$d/st/sync.lock.held"); $i++) usleep(10000);
$t0 = microtime(true); $f->recreate('alice'); $waited = microtime(true) - $t0; proc_close($hold); @unlink("$d/st/sync.lock.held");
check('fleet: remaking a container waits while another process remakes them (the agent\'s start, an update)', $waited > 1.0, (string)$waited);

// logs, doctor, backup
$rules([['GET', '#^/containers/talixio-alice/logs#', 200, 'frames' => [
    "2026-10-14T08:00:01.123456789Z [Tue Oct 14 08:00:01 2026] 172.18.0.3:50000 Accepted\n",
    "2026-10-14T08:00:01.223456789Z [Tue Oct 14 08:00:01 2026] 172.18.0.3:50000 [200]: GET /api/me\n",
    "2026-10-14T08:00:01.323456789Z [Tue Oct 14 08:00:01 2026] 172.18.0.3:50000 [500]: POST /api/chat\n",
    "2026-10-14T08:00:01.423456789Z [Tue Oct 14 08:00:01 2026] 172.18.0.3:50000 Closing\n",
    "2026-10-14T08:00:02.000000000Z PHP Warning: something odd\n"]], ['GET', '#^/containers/talixio-dave/logs#', 404, ['message' => 'no such container']]]);
$short = $f->logs('alice'); $all = $f->logs('alice', true);
check('fleet: logs keep failed requests and warnings, without the noise, timestamps to the second', $short === "2026-10-14T08:00:01Z [Tue Oct 14 08:00:01 2026] 172.18.0.3:50000 [500]: POST /api/chat\n2026-10-14T08:00:02Z PHP Warning: something odd"
    && substr_count($all, "\n") === 4 && str_contains($throws(fn() => $f->logs('dave')), 'logs: HTTP 404'), $short);
$rules([['POST', '#^/containers/talixio-alice/exec#', 201, ['Id' => 'edoc'], 'body' => '#doctor#'], ['POST', '#^/exec/edoc/start#', 200, 'frames' => ["Database: ok\n", "Disk: ok\n"]],
    ['POST', '#^/containers/talixio-alice/exec#', 201, ['Id' => 'ebak'], 'body' => '#backup#'], ['POST', '#^/exec/ebak/start#', 200, 'frames' => ["/data/backups/b1.tar.gz\n"]]]);
check('fleet: doctor and backup run inside the container', $f->doctor('alice') === "Database: ok\nDisk: ok\n" && $f->backup('alice') === '/data/backups/b1.tar.gz');
$rules([['POST', '#^/containers/talixio-alice/exec#', 201, ['Id' => 'ebak2']], ['POST', '#^/exec/ebak2/start#', 200, ['not' => 'a stream']], ['GET', '#^/exec/ebak2/json#', 200, ['ExitCode' => 2]],
    ['POST', '#^/containers/talixio-dave/exec#', 404, ['message' => 'No such container: talixio-dave']]]);
check('fleet: a failed backup or exec is an error', str_contains($throws(fn() => $f->backup('alice')), 'RuntimeException') && str_contains($throws(fn() => $f->doctor('dave')), 'exec: No such container'));

// list and server
$rules([['GET', '#^/containers/talixio-alice/logs#', 200, 'raw' => "2026-10-14T09:00:00.1Z [x] 172.18.0.3:5 Accepted\n2026-10-14T09:30:00.1Z [x] 127.0.0.1:5 Accepted\n2026-10-14T07:00:00.1Z [x] 10.0.0.9:5 Accepted\n"],
    ['GET', '#^/containers/talixio-dave/json#', 404, ['message' => 'no such container']]]);
$ls = array_column($f->list(), null, 'id');
check('fleet: list shows state, memory in use and the last visit (not health checks)', $ls['alice']['state'] === 'running' && $ls['alice']['mem_used_mb'] === 200 && $ls['alice']['health'] === 'healthy'
    && $ls['alice']['restarts'] === 1 && $ls['alice']['check_ms'] === 50 && $ls['alice']['last_activity'] === strtotime('2026-10-14T07:00:00Z') && $ls['dave']['state'] === 'missing' && $ls['dave']['mem_used_mb'] === null, json_encode($ls));
// 1.72.23 (night plan, item 3): an assistant whose container has the sandbox is asked once per start whether bubblewrap can
// make its sandbox (a host that restricts user namespaces without the AppArmor profile refuses it); the admin page says so
$sbx = $running; $sbx['HostConfig']['SecurityOpt'] = ['no-new-privileges', 'apparmor=unconfined'];
$probeRules = fn(array $alice, int $exit) => $rules([['GET', '#^/containers/talixio-alice/json#', 200, $alice], ['GET', '#^/containers/talixio-dave/json#', 200, $running],
    ['POST', '#^/containers/talixio-alice/exec#', 201, ['Id' => 'eprobe'], 'body' => '#sandbox-check#'], ['POST', '#^/exec/eprobe/start#', 200, 'frames' => [$exit ? 'bwrap: setting up uid map: Permission denied' : '']],
    ['GET', '#^/exec/eprobe/json#', 200, ['ExitCode' => $exit]]]);
$probes = fn() => count(array_filter(array_map('json_decode', file($logF)), fn($x) => $x->p === '/containers/talixio-alice/exec' && str_contains($x->b, 'sandbox-check')));
file_put_contents($logF, ''); $probeRules($sbx, 1);
$ls = array_column($f->list(), null, 'id');
check('fleet: a sandbox that cannot start is reported (bubblewrap tried in the container)', $ls['alice']['sandbox_works'] === false && $ls['dave']['sandbox_works'] === null && $probes() === 1, json_encode([$ls['alice']['sandbox_works'] ?? 'absent', $probes()]));
$f->list();
check('fleet: and tried once per start of the container, not at each look at the list', $probes() === 1, (string)$probes());
$sbx2 = $sbx; $sbx2['State']['StartedAt'] = '2026-10-14T10:00:00.000Z'; $probeRules($sbx2, 0);
check('fleet: tried again after a restart; one that starts is reported so', array_column($f->list(), null, 'id')['alice']['sandbox_works'] === true && $probes() === 2, (string)$probes());
$sbx3 = $sbx; $sbx3['State']['StartedAt'] = '2026-10-14T11:00:00.000Z'; $probeRules($sbx3, 3);
check('fleet: no bubblewrap in the image is "unknown", not "cannot start"', array_column($f->list(), null, 'id')['alice']['sandbox_works'] === null);
$sbx5 = $sbx; $sbx5['State']['StartedAt'] = '2026-10-14T11:30:00.000Z'; $probeRules($sbx5, 127);
check('fleet: nor is an image too old to have the check (1.72.26)', array_column($f->list(), null, 'id')['alice']['sandbox_works'] === null);
// 1.72.25: on a Debian host (user namespaces not restricted) the row told the admin to run install-stack.sh, which does
// nothing there: the row now carries bubblewrap's own words, and the AppArmor hint only where the host restricts
$restrictF = "$d/restrict"; Fleet::$userNsRestrictFile = $restrictF;
$sbx4 = $sbx; $sbx4['State']['StartedAt'] = '2026-10-14T12:00:00.000Z'; $probeRules($sbx4, 1);
file_put_contents($restrictF, "0\n");
$a = array_column($f->list(), null, 'id')['alice'];
check('fleet: a sandbox that cannot start says why, in bubblewrap\'s words', $a['sandbox_works'] === false && ($a['sandbox_error'] ?? null) === 'bwrap: setting up uid map: Permission denied', json_encode($a['sandbox_error'] ?? 'absent'));
check('fleet: and no AppArmor hint on a host that does not restrict user namespaces', ($a['sandbox_apparmor'] ?? null) === false);
file_put_contents($restrictF, "1\n");
check('fleet: the hint where it does (Ubuntu 24.04 and later)', (array_column($f->list(), null, 'id')['alice']['sandbox_apparmor'] ?? null) === true);
@unlink($restrictF);
check('fleet: nor where the setting does not exist (Debian 12)', (array_column($f->list(), null, 'id')['alice']['sandbox_apparmor'] ?? null) === false);

$rules([['GET', '#^/system/df#', 200, ['LayersSize' => 3e9, 'Volumes' => [['Name' => 'talixio-alice', 'UsageData' => ['Size' => 50 * 1048576]], ['Name' => 'other', 'UsageData' => ['Size' => -1]]],
    'BuildCache' => [['Size' => 2.5e9]]]], ['GET', '#^/info#', 200, ['NCPU' => 4, 'OperatingSystem' => 'Debian GNU/Linux 12', 'KernelVersion' => '6.1', 'ServerVersion' => '27.0']],
    ['POST', '#^/containers/talixio-ollama/exec#', 201, ['Id' => 'eoll']], ['POST', '#^/exec/eoll/start#', 200, 'frames' => ["NAME                    ID           SIZE      MODIFIED\nqwen3-embedding:0.6b    abc123    639 MB    2 days ago\n"]],
    ['GET', '#^/containers/talixio-caddy/json#', 200, $running], ['GET', '#^/containers/talixio-admin/json#', 404, []]]);
$srv = $f->server();
$svc = array_column($srv['services'], null, 'name');
check('fleet: server shows volumes, processors, the host and the models', $srv['volumes_mb'] === ['alice' => 50] && $srv['cpu']['cores'] === 4 && $srv['host']['docker'] === '27.0'
    && $srv['ollama_models'] === [['name' => 'qwen3-embedding:0.6b', 'size' => '639 MB']] && ($srv['disk'] === null || $srv['disk']['cache_gb'] === 2.5) && isset($srv['sizing']['level']), json_encode($srv['ollama_models']));
check('fleet: the shared services: Caddy probed, the agent answers, the admin page missing', $svc['caddy']['state'] === 'running' && $svc['caddy']['answers'] === false && $svc['caddy']['mem_used_mb'] === 200
    && $svc['agent']['answers'] === true && $svc['admin']['state'] === 'missing' && !isset($svc['ollama']['disabled']), json_encode($svc['caddy']));
$f->setSettings(['ollama' => false]);
$rules([['GET', '#^/system/df#', 500, 'raw' => 'busy'], ['GET', '#^/info#', 500, 'raw' => 'busy'], ['GET', '#^/containers/talixio-ollama/json#', 200, ['State' => ['Status' => 'exited']]]]);
$srv = $f->server();
check('fleet: server copes with Docker errors; Ollama turned off is marked so', $srv['volumes_mb'] === [] && $srv['host']['os'] === '' && $srv['ollama_models'] === []
    && !empty(array_column($srv['services'], null, 'name')['ollama']['disabled']));
$f->setSettings(['ollama' => true]);

// disk space (1.234.0): what nothing uses goes, by three fixed requests; never a volume, a container or the previous version
$imgs = [['Id' => 'sha256:cur', 'RepoTags' => ['talixio:current', 'talixio:20261223-080000']], ['Id' => 'sha256:prev', 'RepoTags' => ['talixio:previous', 'talixio:20261222-080000']],
    ['Id' => 'sha256:old', 'RepoTags' => ['talixio:20261101-080000']], ['Id' => 'sha256:base', 'RepoTags' => ['talixio-base:current', 'talixio-base:aaaaaaaaaaaa']], ['Id' => 'sha256:oll', 'RepoTags' => ['ollama/ollama:latest']]];
$df = ['LayersSize' => 30e9, 'Volumes' => [], 'BuildCache' => [['Size' => 4e9], ['Size' => 2e9, 'InUse' => true], ['Size' => 1e9, 'Shared' => true]],
    'Images' => [['RepoTags' => null, 'Containers' => 0, 'Size' => 3e9, 'SharedSize' => 1e9], ['RepoTags' => ['<none>:<none>'], 'Containers' => 1, 'Size' => 3e9], ['RepoTags' => ['ollama/ollama:latest'], 'Containers' => 0, 'Size' => 5e9]]];
$free = 3.7e9; Fleet::$diskFreeFake = function () use (&$free) { return $free; };
$rules([['GET', '#^/system/df#', 200, $df]]);
$dk = $f->server()['disk'];
check('disk: what can be freed is counted from what nothing uses, and a short disk is said', $dk === null || $dk['cleanable_gb'] == 6 && $dk['low'] === true, json_encode($dk));
$steps = []; $say = function (string $phase, string $m, array $v = []) use (&$steps, &$free) { $steps[] = [$phase, $m, $v]; if (str_starts_with($m, 'Removing the build cache')) $free = 20e9; };
$rules([['GET', '#^/images/json#', 200, $imgs]]); $dlog();
$f->clean($say); $lg = $dlog();
$gone = array_values(array_map(fn($r) => rawurldecode($r['p']), array_filter($lg, fn($r) => $r['m'] === 'DELETE')));
$posts = array_values(array_map(fn($r) => urldecode($r['p']), array_filter($lg, fn($r) => $r['m'] === 'POST')));
check('disk: the older version, the unnamed images and the build cache go; current, previous, the services and every volume stay',
    !preg_grep('#volumes|containers|current|previous|base|ollama#', $gone) && in_array('/images/talixio:20261101-080000', array_map(fn($p) => preg_replace('/\?.*$/', '', $p), $gone), true)
    && count($posts) === 2 && str_contains($posts[0], '/images/prune?filters={"dangling":["true"]}') && str_contains($posts[1], '/build/prune?all=true'), json_encode([$gone, $posts]));
check('disk: the end says what was freed', end($steps) === ['done', '{gb} GB freed: {free} GB free now.', ['gb' => 16.3, 'free' => 20.0]], json_encode(end($steps)));
$rules([['GET', '#^/images/json#', 200, $imgs], ['POST', '#^/build/prune#', 409, ['message' => 'a prune operation is already running']]]);
check('disk: a cleaning Docker refuses is not said to be done', str_contains($throws(fn() => $f->clean($say)), 'try again'));
$rules(); $free = 3e9; $steps = [];
check('disk: too short even once cleaned, refused with the figures', str_contains($throws(fn() => $f->makeRoom(5e9, $say)), 'Not enough disk: 5 GB needed, 3 GB free'));
$free = 6e9; $dlog(); $f->makeRoom(5e9, $say);
check('disk: with enough room nothing is removed', $dlog() === []);
Fleet::$diskFreeFake = null;

// Ollama
$rules([['POST', '#^/containers/talixio-ollama/exec#', 500, ['message' => 'gone']]]);
$m1 = $f->ollamaModels();
$rules([['POST', '#^/containers/talixio-ollama/exec#', 201, ['Id' => 'eol2']], ['GET', '#^/exec/eol2/json#', 200, ['ExitCode' => 1]]]);
$m2 = $f->ollamaModels();
check('fleet: models of an Ollama that fails are an empty list', $m1 === [] && $m2 === []);
check('fleet: a model download needs a valid name', str_contains($throws(fn() => $f->pullModel('bad name')), 'Unexpected model name'));
$e = $throws(fn() => $f->pullModel());
check('fleet: a failed model download names the model of the settings', str_contains($e, 'ollama pull nomic-embed-text:v1.5'), $e);
$rules([['POST', '#^/containers/talixio-ollama/exec#', 201, ['Id' => 'eol3']], ['GET', '#^/exec/eol3/json#', 200, ['ExitCode' => 1]],
    ['POST', '#^/exec/eol3/start#', 200, 'frames' => ["\x1b[?2026h\x1b[?25l\x1b[1Gpulling manifest \x1b[K\x1b[?25h\x1b[?2026l\nError: no such host\n"]]]);
check('fleet: a failed model download gives its last line, without the terminal\'s codes', ($e = $throws(fn() => $f->pullModel())) === 'RuntimeException: ollama pull nomic-embed-text:v1.5: Error: no such host', $e);
$rules([['GET', '#^/containers/talixio-ollama/json#', 404, []]]);
check('fleet: no Ollama container, no download', str_contains($throws(fn() => $f->pullModel('all-minilm')), 'is stopped') && $f->ollamaState() === 'missing');
$rules([['POST', '#^/containers/talixio-ollama/exec#', 201, ['Id' => 'epull']], ['POST', '#^/exec/epull/start#', 200, 'frames' => ["pulling manifest\nsuccess\n"]]]);
check('fleet: a model download', $f->pullModel('all-minilm:l6') === 'all-minilm:l6 ready');
$dlog(); $f->setOllama(true); $f->setOllama(false); $lg = $dlog();
check('fleet: Ollama turned on and off', $has($lg, 'POST', '#^/containers/talixio-ollama/start#') && $has($lg, 'POST', '#^/containers/talixio-ollama/stop#'));
$rules([['POST', '#^/containers/talixio-ollama/start#', 500, ['message' => 'no image']]]);
check('fleet: Ollama that cannot start is an error', str_contains($throws(fn() => $f->setOllama(true)), 'start Ollama: no image'));
$rules();

// installed by install-stack.sh
$dlog(); $f->installed('release/2026'); $i1 = $f->state()['image']; $lg = $dlog();
$f->installed('bad branch;'); $i2 = $f->state()['image'];
check('fleet: what install-stack.sh built is recorded (tag, branch)', $has($lg, 'POST', '#^/images/talixio%3Acurrent/tag\?repo=talixio&tag=\d{8}-\d{6}#') && $i1['branch'] === 'release/2026' && $i2['branch'] === 'release/2026' && str_starts_with($i1['built'], 'talixio:'));
$rules([['GET', '#^/images/json#', 200, [['Id' => 'sha256:i1', 'RepoTags' => ['talixio:current', 'talixio:20200101-000000']]]]]);
$dlog(); $f->installed('release/2026'); $lg = $dlog(); $rules();
check('fleet: an install from install-stack.sh removes the older dated builds too', $has($lg, 'DELETE', '#^/images/talixio%3A20200101-000000$#') && !$has($lg, 'DELETE', '#current#'), json_encode($lg));

// remove
$dlog(); $f->remove('dave', true); $lg = $dlog();
check('fleet: remove with its data deletes the container, network and volume', $has($lg, 'DELETE', '#^/containers/talixio-dave#') && $has($lg, 'POST', '#^/networks/talixio-i-dave/disconnect#')
    && $has($lg, 'DELETE', '#^/networks/talixio-i-dave$#') && $has($lg, 'DELETE', '#^/volumes/talixio-dave$#') && !isset($f->state()['instances']['dave']) && !in_array('dave', $f->state()['instances']['alice']['links'] ?? [], true));

// transfer in
$tp = []; $prog = function (string $phase, string $msg) use (&$tp) { $tp[] = "$phase|$msg"; };
check('fleet: a transfer needs a valid identifier', str_contains($throws(fn() => $f->transferIn('A', '', 'https://old.acme.example', 'tx-1', false, $prog)), 'identifier'));
$rules([['GET', '#^/volumes/talixio-erin#', 404, []], ['GET', '#^/containers/talixio-transfer-erin/json#', 200, ['State' => ['Status' => 'exited', 'ExitCode' => 0]]],
    ['GET', '#^/containers/talixio-transfer-erin/logs#', 200, 'frames' => ["Copying the database\n", "Copied 120 files.\n"]]]);
$dlog(); $tp = [];
$f->transferIn('erin', 'Erin', 'https://old.acme.example', 'tx-abc', true, $prog);
$lg = $dlog();
$job = array_values(array_filter($lg, fn($x) => str_starts_with($x['p'], '/containers/create?name=talixio-transfer-erin')));
$jb = json_decode($job[0]['b'] ?? '{}', true);
check('fleet: a transfer pulls the copy in a locked one-off container, then starts the assistant', ($jb['Cmd'] ?? []) === ['transfer-pull', 'https://old.acme.example', 'tx-abc', '--url', 'https://localhost/erin', '--final']
    && ($jb['HostConfig']['CapDrop'] ?? []) === ['ALL'] && $has($lg, 'POST', '#^/volumes/create#') && $has($lg, 'POST', '#^/containers/create\?name=talixio-erin#')
    && end($tp) === 'done|Copied 120 files. Address: https://localhost/erin/' && in_array('copying|Copying from https://old.acme.example…', $tp, true) && in_array('starting|Starting erin…', $tp, true) && in_array('copying|Copied 120 files.', $tp, true) && isset($f->state()['instances']['erin']), json_encode($tp));
$rules([['GET', '#^/containers/talixio-transfer-erin/json#', 200, ['State' => ['Status' => 'exited', 'ExitCode' => 3]]],
    ['GET', '#^/containers/talixio-transfer-erin/logs#', 200, 'frames' => ["Wrong transfer code.\n"]]]);
$e = $throws(fn() => $f->transferIn('erin', 'Erin', 'https://old.acme.example', 'tx-abc', false, $prog));
check('fleet: a failed copy restarts what was there and says why', str_contains($e, 'The copy failed: Wrong transfer code.'), $e);
$rules([['GET', '#^/containers/talixio-transfer-erin/json#', 200, ['State' => ['Status' => 'exited', 'ExitCode' => 0]]], ['GET', '#^/containers/talixio-erin/json#', 200, ['State' => ['Status' => 'exited']]]]);
$e = $throws(fn() => $f->transferIn('erin', 'Erin', 'https://old.acme.example', 'tx-abc', false, $prog));
check('fleet: an assistant that does not start after the copy is reported', str_contains($e, 'erin does not start after the copy'), $e);
$rules();

// ---------- updates: a local git repository ----------
$repo = "$d/repo";
@mkdir("$repo/deploy/docker", 0777, true);
file_put_contents("$repo/deploy/docker/base.Dockerfile", "FROM debian:12\n");
file_put_contents("$repo/VERSION", "1.2.0\n");
file_put_contents("$repo/CHANGELOG.md", "# Changelog\n\n## 1.2.0\n- Faster search.\n\n## 1.1.0\n- Shared folders.\n\n## 1.0.0\n- First release.\n");
$git = fn(string ...$a) => exec('git -C ' . escapeshellarg($repo) . ' -c user.name=Alex -c user.email=alex@acme.example ' . implode(' ', array_map('escapeshellarg', $a)) . ' 2>&1');
$git('init', '-q', '-b', 'main'); $git('add', '.'); $git('commit', '-q', '-m', 'Release 1.2.0');
$url = "file://$repo";

check('fleet: no repository, no update or check', str_contains($throws(fn() => $f->update('main', $prog)), 'updated by its package') && str_contains($throws(fn() => $f->checkUpdate('main')), 'updated by its package'));
putenv("TALIXIO_GIT_URL=$url");
check('fleet: bad branch names are refused', str_contains($throws(fn() => $f->update('main; rm', $prog)), 'bad branch') && str_contains($throws(fn() => $f->checkUpdate('a b')), 'bad branch'));
check('fleet: a missing branch cannot be fetched', str_contains($throws(fn() => $f->update('nope', $prog)), 'Could not fetch the code'));

// a private repository without credentials, and with a token (never shown)
@mkdir("$d/bin");
file_put_contents("$d/bin/git", "#!/bin/sh\necho \"fatal: could not read Username for '$url': terminal prompts disabled \$GIT_CONFIG_VALUE_0\" >&2\nexit 128\n");
chmod("$d/bin/git", 0755);
putenv("PATH=$d/bin:" . $envKeep['PATH']);
$e1 = $throws(fn() => $f->update('main', $prog));
putenv('TALIXIO_GIT_TOKEN=ghp_secret123');
$e2 = $throws(fn() => $f->checkUpdate('main'));
putenv('TALIXIO_GIT_TOKEN'); putenv('PATH=' . $envKeep['PATH']);
check('fleet: a private repository without a token gets an explanation, the address is hidden', str_contains($e1, 'GIT_TOKEN in deploy/docker/.env') && str_contains($e1, '<repository>') && !str_contains($e1, $repo), $e1);
check('fleet: with a token, the token never shows in the error', str_contains($e2, 'Could not fetch the code') && !str_contains($e2, 'GIT_TOKEN in deploy') && !str_contains($e2, base64_encode('x-access-token:ghp_secret123')) === false || !str_contains($e2, 'ghp_secret123'), $e2);

// a full update: dependencies built (the base image is new), the new image, each instance moved, the admin page respawned
$admin = ['Id' => 'abcdef1234567890ffff', 'Name' => '/talixio-admin', 'Image' => 'sha256:old', 'Config' => ['Hostname' => 'abcdef123456', 'Image' => 'talixio:current', 'Labels' => [], 'ExposedPorts' => ['8080/tcp' => []],
    'Healthcheck' => ['Test' => ['CMD', 'curl', '-fsS', '-o', '/dev/null', 'http://127.0.0.1:8080/icon.svg'], 'Interval' => 30000000000]],
    'HostConfig' => ['Memory' => 134217728, 'PortBindings' => []], 'NetworkSettings' => ['Networks' => ['talixio-control' => ['Aliases' => ['abcdef123456', 'talixio-admin', 'admin']]]]];
$buildOk = ['POST', '#^/build\?#', 200, 'raw' => "{\"stream\":\"Step 1/2 : FROM debian:12\\n\"}\n{\"stream\":\" ---> abc\\n\"}\nnot json\n{\"stream\":\"Step 2/2 : RUN true\\n\"}\n"];
$rules([['GET', '#^/images/talixio-base#', 404, ['message' => 'no such image']], $buildOk, ['GET', '#^/containers/talixio-admin/json#', 200, $admin],
    ['GET', '#^/containers/talixio-agent/json#', 200, ['Image' => 'sha256:cur']],
    ['GET', '#^/images/json#', 200, [['Id' => 'sha256:i1', 'RepoTags' => ['talixio:current', 'talixio:20260101-120000']], ['Id' => 'sha256:i2', 'RepoTags' => ['talixio:previous', 'talixio:20251231-090000']],
        ['Id' => 'sha256:b1', 'RepoTags' => ['talixio-base:current', 'talixio-base:0123456789ab']], ['Id' => 'sha256:b0', 'RepoTags' => ['talixio-base:fedcba987654']], ['Id' => 'sha256:x', 'RepoTags' => ['debian:12', 'talixio:keep-me']]]]]);
$dlog(); $tp = [];
$f->update('main', $prog);
$lg = $dlog();
$img = $f->state()['image'];
$builds = array_values(array_filter($lg, fn($x) => str_starts_with($x['p'], '/build?')));
$respawn = array_values(array_filter($lg, fn($x) => str_starts_with($x['p'], '/containers/create?name=talixio-admin')));
$rb = json_decode($respawn[0]['b'] ?? '{}', true);
check('fleet: update builds the dependencies, then the image with its version', count($builds) === 2 && str_contains(urldecode($builds[0]['p']), 'dockerfile=deploy/docker/base.Dockerfile')
    && str_contains(urldecode($builds[1]['p']), 'VERSION_SUBJECT":"Release 1.2.0') && in_array('building|Step 1/2 : FROM debian:12', $tp, true), json_encode(array_column($builds, 'p')));
check('fleet: update moves every instance and keeps the previous image', $img['previous'] === 'talixio:previous' && $img['branch'] === 'main' && $has($lg, 'POST', '#^/images/sha256%3Acur/tag\?repo=talixio&tag=previous#')
    && in_array('rolling|Moving alice to the new version…', $tp, true) && end($tp) === 'done|Every instance runs the new version.', json_encode($tp));
check('fleet: the admin page is made again from the new image, with its networks and aliases', ($rb['Image'] ?? '') === 'talixio:current' && !isset($rb['Hostname'])
    && ($rb['NetworkingConfig']['EndpointsConfig']['talixio-control']['Aliases'] ?? null) === ['admin'] && str_contains($respawn[0]['b'] ?? '', '"Labels":{}') && $has($lg, 'POST', '#^/containers/talixio-admin/start#'), $respawn[0]['b'] ?? '');
// 1.69.3: a container made before keeps its own healthcheck when it is made again: the old one (/icon.svg) is refused
// once allowed addresses are set, so it moves to the loopback health path; the rest of the check stays as it was
check('fleet: the admin page made again checks its health on /health', ($rb['Healthcheck'] ?? null) === ['Test' => ['CMD', 'curl', '-fsS', '-o', '/dev/null', 'http://127.0.0.1:8080/health'], 'Interval' => 30000000000], json_encode($rb['Healthcheck'] ?? null));
// the update that brings 1.69.3 is run by the previous code, which keeps the old check: the new agent's start moves it
// (on the image the admin page runs), and leaves alone an admin page that already has the new one
$rules([['GET', '#^/containers/talixio-admin/json#', 200, $admin], ['GET', '#^/containers/talixio-agent/json#', 404, []], ['GET', '#^/containers/talixio-[a-z]+/json#', 404, []]]);
$dlog(); $f->heal(); $hlg = $dlog();
$hre = array_values(array_filter($hlg, fn($x) => str_starts_with($x['p'], '/containers/create?name=talixio-admin')));
$hb = json_decode($hre[0]['b'] ?? '{}', true);
check('fleet: at the agent\'s start, an admin page with the old healthcheck is made again with /health, on its own image', count($hre) === 1
    && ($hb['Healthcheck']['Test'][5] ?? '') === 'http://127.0.0.1:8080/health' && ($hb['Image'] ?? '') === 'sha256:old' && $has($hlg, 'POST', '#^/containers/talixio-admin/start#'), json_encode(array_column($hlg, 'p')));
$newAdmin = $admin; $newAdmin['Config']['Healthcheck']['Test'][5] = 'http://127.0.0.1:8080/health';
$rules([['GET', '#^/containers/talixio-admin/json#', 200, $newAdmin], ['GET', '#^/containers/talixio-agent/json#', 404, []], ['GET', '#^/containers/talixio-[a-z]+/json#', 404, []]]);
$dlog(); $f->heal(); $hlg = $dlog();
check('fleet: an admin page that already checks /health is left as it is', !array_filter($hlg, fn($x) => $x['m'] !== 'GET'), json_encode(array_column($hlg, 'p')));
// 1.63.0: each update used to leave its dated image behind (130 of them, 4 GB each, seen on a server)
$dels = array_map(fn($x) => urldecode(substr($x['p'], 8)), array_values(array_filter($lg, fn($x) => $x['m'] === 'DELETE' && str_starts_with($x['p'], '/images/'))));
sort($dels);
$built = $img['built'] ?? '';
$wantDels = array_values(array_filter(['talixio-base:fedcba987654', 'talixio:20251231-090000', 'talixio:20260101-120000'], fn($n) => $n !== $built));
check('fleet: update removes the older dated builds and dependency images, keeping current, previous, the dependencies in use and other images', $dels === $wantDels, json_encode($dels));
check('fleet: the sources are cleaned up after the build', !glob(sys_get_temp_dir() . '/talixio-src-*.tar'));

// the build fails
$rules([['POST', '#^/build\?#', 200, 'raw' => "{\"stream\":\"Step 1/2 : FROM x\\n\"}\n{\"error\":\"no space left on device\"}\n"]]);
check('fleet: a failed build is reported', str_contains($throws(fn() => $f->update('main', $prog)), 'The build failed: no space left on device'));
$rules([['POST', '#^/build\?#', 500, 'raw' => '']]);
check('fleet: a build Docker refuses is reported', str_contains($throws(fn() => $f->update('main', $prog)), 'The build failed: HTTP 500'));
// an instance that does not come up: back on the previous image, the update stops
$rules([$buildOk, ['GET', '#^/containers/talixio-alice/json#', 200, ['State' => ['Status' => 'exited']]]]);
$dlog(); $tp = [];
$e = $throws(fn() => $f->update('main', $prog));
$lg = $dlog();
check('fleet: an instance failing on the new version rolls back and stops the update', str_contains($e, 'alice did not start on the new version') && $has($lg, 'POST', '#^/images/talixio%3Aprevious/tag\?repo=talixio&tag=current#')
    && in_array('failed|alice did not start correctly on the new version: it is back on the previous one, and the update stopped.', $tp, true), $e);
// the admin page cannot be made from the new image: it comes back on its old one
$rules([$buildOk, ['GET', '#^/containers/talixio-admin/json#', 200, $admin], ['POST', '#^/containers/create\?name=talixio-admin#', 500, ['message' => 'bad image'], 'once' => 'adm1']]);
$dlog();
$e = $throws(fn() => $f->update('main', $prog));
$lg = $dlog();
$re = array_values(array_filter($lg, fn($x) => str_starts_with($x['p'], '/containers/create?name=talixio-admin')));
check('fleet: an admin page that fails on the new image is put back on its own', str_contains($e, 'create talixio-admin: bad image') && count($re) === 2 && (json_decode($re[1]['b'], true)['Image'] ?? '') === 'sha256:old', $e);

// rollback
$rules([['GET', '#^/images/talixio%3Aprevious/json#', 404, []]]);
check('fleet: no previous version, no rollback', str_contains($throws(fn() => $f->rollback($prog)), 'No previous version'));
$rules([['GET', '#^/images/talixio%3Aprevious/json#', 200, ['Id' => 'sha256:prev']], ['GET', '#^/images/talixio%3Acurrent/json#', 200, ['Id' => 'sha256:new']],
    ['GET', '#^/containers/talixio-(admin|agent)/json#', 404, []]]);
$dlog(); $tp = [];
$f->rollback($prog);
$lg = $dlog();
check('fleet: rollback swaps current and previous and moves every instance back', $has($lg, 'POST', '#^/images/sha256%3Aprev/tag\?repo=talixio&tag=current#') && $has($lg, 'POST', '#^/images/sha256%3Anew/tag\?repo=talixio&tag=previous#')
    && in_array('rolling|Moving alice back…', $tp, true) && end($tp) === 'done|Back on the previous version.', json_encode($tp));

// check for an update: what runs, against the branch's last commit and its changelog
$rules([['POST', '#^/containers/talixio-alice/exec#', 201, ['Id' => 'ev1'], 'body' => '#VERSION\.json#'], ['POST', '#^/containers/talixio-alice/exec#', 201, ['Id' => 'ev2'], 'body' => '#VERSION"#'],
    ['POST', '#^/exec/ev1/start#', 200, 'frames' => ['{"sha":"1111111111111111111111111111111111111111","date":"2026-01-01","subject":"Release 1.0.0"}']],
    ['POST', '#^/exec/ev2/start#', 200, 'frames' => ["1.0.0\n"]], ['GET', '#^/containers/talixio-erin/json#', 404, []]]);
$cu = $f->checkUpdate('main');
$head = trim((string)$git('rev-parse', 'HEAD'));
check('fleet: check-update reads what runs and the newer changelog entries', $cu['new'] === true && $cu['current']['number'] === '1.0.0' && $cu['latest']['sha'] === $head && $cu['latest']['number'] === '1.2.0'
    && $cu['latest']['subject'] === 'Release 1.2.0' && str_contains($cu['changes'], '## 1.2.0') && str_contains($cu['changes'], '## 1.1.0') && !str_contains($cu['changes'], '## 1.0.0') && !isset($cu['latest']['changelog']), json_encode($cu));
check('fleet: the branch is fetched again only when it moved', is_file("$d/st/latest.json") && $f->checkUpdate('main')['latest']['number'] === '1.2.0');
// 1.238.0: the updates installed at night (FleetNight), once asked for
$paris = fn(string $at) => (new DateTimeImmutable($at, new DateTimeZone('Europe/Paris')))->getTimestamp();
$ran = []; $night = new Talixio\FleetNight($f, "$d/st", function (string $b) use (&$ran) { $ran[] = $b; });
$jobIs = fn(?array $j) => $j ? file_put_contents("$d/st/job.json", json_encode($j)) : @unlink("$d/st/job.json");
// each container as its record asks for: nothing set by day waits for the night, except on the assistants named
$asSet = fn(array $late = [], string $state = 'running') => array_map(fn($id) => ['GET', "#^/containers/talixio-$id/json#", 200, array_replace_recursive($running, ['State' => ['Status' => $state],
    'Config' => ['Labels' => ['talixio.spec' => in_array($id, $late, true) ? 'before' : $f->spec($id, $f->state())['Labels']['talixio.spec']]]])], array_keys($f->state()['instances']));
$runs = fn(string $sha, string $v, string $busy = '0', array $late = [], string $state = 'running') => $rules([...$asSet($late, $state), ['POST', '#^/containers/talixio-[a-z]+/exec#', 201, ['Id' => 'ev1'], 'body' => '#VERSION\.json#'], ['POST', '#^/containers/talixio-[a-z]+/exec#', 201, ['Id' => 'ev2'], 'body' => '#VERSION"#'],
    ['POST', '#^/containers/talixio-[a-z]+/exec#', 201, ['Id' => 'ev3'], 'body' => '#"drain"#'], ['POST', '#^/containers/talixio-[a-z]+/exec#', 201, ['Id' => 'ev4'], 'body' => '#"tell-update"#'],
    ['POST', '#^/exec/ev1/start#', 200, 'frames' => [json_encode(['sha' => $sha])]], ['POST', '#^/exec/ev2/start#', 200, 'frames' => ["$v\n"]], ['POST', '#^/exec/ev3/start#', 200, 'frames' => ["$busy\n"]]]);
$old = str_repeat('1', 40); $jobIs(null); $runs($old, '1.0.0');
check('fleet night: off unless it was asked for', $night->tick($paris('2026-12-24 03:00')) === 'not now' && $ran === []);
check('fleet night: an unknown time zone or person is refused', str_contains($throws(fn() => $f->setSettings(['auto_update_tz' => 'Mars/Base'])), 'time zone') && $throws(fn() => $f->setSettings(['auto_update_tell' => 'nobody-here'])) !== '');
$f->setSettings(['auto_update' => true, 'auto_update_tz' => 'Europe/Paris', 'auto_update_tell' => 'alice']);
check('fleet night: only between 2 and 5, in the admin\'s time zone', $night->tick($paris('2026-12-24 01:50')) === 'not now' && $night->tick($paris('2026-12-24 05:00')) === 'not now' && $ran === []);
$runs($old, '1.0.0', '1'); $dlog();
check('fleet night: not while a mission is running, and the hold on new ones is lifted', $night->tick($paris('2026-12-24 02:10')) === 'a mission is running' && $ran === [] && array_filter($dlog(), fn($x) => str_contains($x['b'], '"drain","off"')) !== []);
$runs($old, '1.0.0');
check('fleet night: then the branch in service is installed, once', $night->tick($paris('2026-12-24 02:20')) === 'installing 1.2.0' && $ran === ['main']);
$jobIs(['kind' => 'update', 'state' => 'running', 'updated' => time(), 'pid' => 0]);
check('fleet night: nothing else while it runs', $night->tick($paris('2026-12-24 02:30')) === 'busy');
$jobIs(['kind' => 'update', 'state' => 'failed', 'message' => 'alice did not start on the new version', 'log' => ['02:29:00 Moving alice to the new version…']]); $dlog();
check('fleet night: it failed: nobody is woken up, and it is not tried again that night', $night->tick($paris('2026-12-24 02:40')) === 'not now' && $night->state()['last']['ok'] === false && $night->state()['skip'] === $head && !array_filter($dlog(), fn($x) => str_contains($x['b'], 'tell-update')));
check('fleet night: said in the morning, in the assistant chosen, once', $night->tick($paris('2026-12-24 08:00')) === 'told' && array_filter($dlog(), fn($x) => str_contains($x['p'], 'talixio-alice') && str_contains($x['b'], '"tell-update","failed","1.2.0"')) !== [] && $night->tick($paris('2026-12-24 08:10')) === 'not now');
check('fleet night: a version that did not start is never tried again', $night->tick($paris('2026-12-25 03:00')) === 'nothing to install' && count($ran) === 1);
// a build that failed (network, disk) is tried again the next night; the one that worked is said too
unlink("$d/st/night.json"); $jobIs(null);
$night->tick($paris('2026-12-26 03:00')); $jobIs(['kind' => 'update', 'state' => 'failed', 'message' => 'The build failed', 'log' => ['03:01:00 Building…']]); $night->tick($paris('2026-12-26 04:00'));
check('fleet night: a build that failed is tried again the next night', count($ran) === 2 && $night->tick($paris('2026-12-27 03:00')) === 'installing 1.2.0' && count($ran) === 3);
$jobIs(['kind' => 'update', 'state' => 'done', 'message' => 'ok', 'log' => ['03:05:00 Moving alice to the new version…']]); $runs($head, '1.2.0'); $dlog();
check('fleet night: the one that worked is said too', $night->tick($paris('2026-12-27 09:00')) === 'told' && array_filter($dlog(), fn($x) => str_contains($x['b'], '"tell-update","ok","1.2.0"')) !== []);
check('fleet night: up to date, nothing to install', $night->tick($paris('2026-12-28 03:00')) === 'nothing to install');
// undone by hand: left alone; a branch that went back: too
$night->undone(); $runs($old, '1.0.0');
check('fleet night: a version undone by hand is not installed again', $night->tick($paris('2026-12-29 03:00')) === 'nothing to install' && count($ran) === 3);
unlink("$d/st/night.json"); $runs($old, '9.0.0');
check('fleet night: never an older version', $night->tick($paris('2026-12-30 03:00')) === 'nothing to install' && count($ran) === 3);
$jobIs(null); $f->setSettings(['auto_update' => false]);
// 1.253.0: what was set by day and needs a restart is applied at night, updates asked for or not
$again = fn() => array_values(array_filter($dlog(), fn($x) => str_starts_with($x['p'], '/containers/create')));
unlink("$d/st/night.json"); $runs($old, '1.0.0', '0', ['alice']); $dlog();
check('fleet night: a change set by day waits for the night', $night->tick($paris('2027-01-04 15:00')) === 'not now' && $again() === []);
$runs($old, '1.0.0', '1', ['alice']);
check('fleet night: ... and for the end of a mission', $night->tick($paris('2027-01-05 02:10')) === 'a mission is running' && $again() === []);
$runs($old, '1.0.0', '0', ['alice']);
check('fleet night: ... then its assistant alone is made again', $night->tick($paris('2027-01-05 02:20')) === 'applied: alice' && count($l = $again()) === 1 && str_contains($l[0]['p'], 'talixio-alice'));
check('fleet night: ... once a night, even if it did not help', $night->tick($paris('2027-01-05 02:30')) === 'not now' && $again() === []);
$runs($old, '1.0.0', '0', ['alice'], 'exited');
check('fleet night: ... and an assistant that is stopped stays so', $night->tick($paris('2027-01-06 02:20')) === 'not now' && $again() === []);
$rules([['POST', '#^/containers/talixio-alice/exec#', 201, ['Id' => 'ev1'], 'body' => '#VERSION\.json#'], ['GET', '#^/containers/talixio-erin/json#', 404, []]]);

check('fleet: an unknown branch is said so', str_contains($throws(fn() => $f->checkUpdate('nope')), 'No branch nope'));
putenv("TALIXIO_GIT_URL=file://$d/no-repo");
check('fleet: an unreachable repository is said so', str_contains($throws(fn() => $f->checkUpdate('main')), 'Could not fetch the code'));
putenv("TALIXIO_GIT_URL=$url");

// the agent made by compose.yml has the store as a bind ("store:/store"), not under Mounts: adding it again made Docker
// refuse the new agent ("Duplicate mount point: /store"), so every update from the admin page left the agent behind (to 1.35.48)
$composeAgent = ['HostConfig' => ['Binds' => ['talixio-agent-state:/state:rw', 'talixio-store:/store:rw', '/var/run/docker.sock:/var/run/docker.sock']],
    'Config' => ['Env' => ['TALIXIO_STORE_DIR=/store']]];
$ro = ['HostConfig' => ['Binds' => ['talixio-store:/store']], 'Config' => ['Env' => []]];
$bare = ['HostConfig' => ['Binds' => ['talixio-agent-state:/state:rw']], 'Config' => ['Env' => ['A=1']]];
check('fleet: an agent that has the store as a bind gets no second /store', Fleet::withStore($composeAgent) === $composeAgent && Fleet::withStore($ro) === $ro);
check('fleet: an agent without the store gets it once', array_column(Fleet::withStore($bare)['HostConfig']['Mounts'], 'Target') === ['/store']
    && Fleet::withStore(Fleet::withStore($bare)) === Fleet::withStore($bare) && in_array('TALIXIO_STORE_DIR=/store', Fleet::withStore($bare)['Config']['Env'], true));

// an update where the agent itself cannot be made from the new image: it stays on the old one, Caddy refusing is only logged
@mkdir("$d/caddy2"); putenv("CADDY_CONFIG_DIR=$d/caddy2");
$agentC = ['Id' => '0123456789abcdef', 'Name' => '/talixio-agent', 'Image' => 'sha256:older'] + array_diff_key($admin, ['Id' => 1, 'Name' => 1, 'Image' => 1]);
$rules([$buildOk, ['GET', '#^/containers/talixio-admin/json#', 404, []], ['GET', '#^/containers/talixio-agent/json#', 200, $agentC],
    ['POST', '#^/containers/create\?name=talixio-agent#', 500, ['message' => 'bad agent image']],
    ['POST', '#^/containers/talixio-caddy/exec#', 201, ['Id' => 'ecad2']], ['GET', '#^/exec/ecad2/json#', 200, ['ExitCode' => 1]]]);
$dlog(); $tp = [];
$el = ini_set('error_log', "$d/php-errors.log");
$f->update('main', $prog);
ini_set('error_log', $el === false ? '' : $el);
$lg = $dlog();
check('fleet: an agent that cannot move stays on the previous version, under its own name', str_contains((string)end($tp), 'The agent stayed on the previous version (create talixio-agent: bad agent image')
    && $has($lg, 'POST', '#^/containers/talixio-agent/rename\?name=talixio-agent-old#') && $has($lg, 'POST', '#^/containers/talixio-agent-old/rename\?name=talixio-agent#')
    && str_contains((string)@file_get_contents("$d/php-errors.log"), 'caddy reload: Caddy refused'), json_encode($tp));
$rules([$buildOk, ['GET', '#^/containers/talixio-admin/json#', 404, []], ['GET', '#^/containers/talixio-agent/json#', 200, $agentC],
    ['POST', '#^/containers/talixio-agent/rename#', 409, ['message' => 'name in use']]]);
check('fleet: an agent that cannot be renamed stops the move', str_contains($throws(fn() => $f->update('main', $prog)), 'rename the agent: name in use'));
putenv("CADDY_CONFIG_DIR=$d/no-caddy");
// the first update (no image before): an instance that fails still stops the update.
// (Not asserted: with no previous image, Fleet.php:665 still records "talixio:previous", because a 404 body is an array too.)
$rules([$buildOk, ['GET', '#^/images/talixio%3Acurrent/json#', 404, ['message' => 'No such image: talixio:current']], ['GET', '#^/containers/talixio-alice/json#', 200, ['State' => ['Status' => 'exited']]]]);
$e = $throws(fn() => $f->update('main', $prog));
check('fleet: on a first update, a failing instance stops it', str_contains($e, 'alice did not start'), $e);
$rules();

// a slow copy: the transfer is followed until it ends, then the assistant until it is healthy
$rules([['GET', '#^/containers/talixio-transfer-erin/json#', 200, ['State' => ['Status' => 'running']], 'once' => 't1'],
    ['GET', '#^/containers/talixio-transfer-erin/json#', 200, ['State' => ['Status' => 'exited', 'ExitCode' => 0]]],
    ['GET', '#^/containers/talixio-transfer-erin/logs#', 200, 'frames' => ["Copying the database\n"]],
    ['GET', '#^/containers/talixio-erin/json#', 200, ['State' => ['Status' => 'running', 'Health' => ['Status' => 'starting']]], 'once' => 'h1']]);
$tp = [];
$f->transferIn('erin', 'Erin', 'https://old.acme.example', 'tx-abc', false, $prog);
check('fleet: a slow copy is followed, each new line shown once', count(array_keys($tp, 'copying|Copying the database', true)) === 1 && str_starts_with((string)end($tp), 'done|Copying the database Address:'), json_encode($tp));
$rules();

// what runs: the first running instance, even without VERSION.json
$rules([['GET', '#^/containers/talixio-alice/json#', 200, ['State' => ['Status' => 'exited']]],
    ['POST', '#^/containers/talixio-erin/exec#', 201, ['Id' => 'ev3'], 'body' => '#VERSION\.json#'], ['GET', '#^/exec/ev3/json#', 200, ['ExitCode' => 1]],
    ['POST', '#^/containers/talixio-erin/exec#', 201, ['Id' => 'ev4'], 'body' => '#VERSION"#'], ['POST', '#^/exec/ev4/start#', 200, 'frames' => ["1.1.0\n"]]]);
$cu = $f->checkUpdate('main');
check('fleet: check-update skips stopped instances and copes without VERSION.json', $cu['current'] === ['sha' => '', 'date' => '', 'subject' => '', 'number' => '1.1.0'] && $cu['new'] === true
    && str_contains($cu['changes'], '## 1.2.0') && !str_contains($cu['changes'], '## 1.1.0'), json_encode($cu));
$rules();

// certificates and routes
$f->setSettings(['mode' => 'subdomain', 'domain' => 'team.acme.example']);
check('fleet: certificates only for existing instances in subdomain mode', $f->ask('alice.team.acme.example') && !$f->ask('zed.team.acme.example') && !$f->ask('alice.other.example'));
$cf = $f->caddyfile();
putenv('TALIXIO_BEHIND_PROXY=1'); $cfp = $f->caddyfile(); putenv('TALIXIO_BEHIND_PROXY');
check('fleet: subdomains get on-demand certificates, or plain HTTP behind another proxy', str_contains($cf, "*.team.acme.example {") && str_contains($cf, 'ask http://talixio-agent:8090/ask')
    && str_contains($cfp, 'auto_https off') && str_contains($cfp, "@alice host alice.team.acme.example") && !str_contains($cfp, '*.team.acme.example'));
$f->setSettings(['mode' => 'path', 'domain' => 'localhost']);
check('fleet: path mode: no certificate on demand; a bad domain is refused', !$f->ask('alice.localhost') && str_contains($f->caddyfile(), 'redir @alice-bare /alice/')
    && str_contains($throws(fn() => $f->setSettings(['domain' => 'not a domain'])), 'Give a domain name'));

// a job whose process is gone is marked interrupted; one just started is left alone
file_put_contents("$d/st/job.json", json_encode(['kind' => 'update', 'state' => 'running', 'pid' => getmypid(), 'host' => gethostname(), 'log' => ['10:00:00 Fetching main…']]));
$j1 = $f->job();
file_put_contents("$d/st/job.json", json_encode(['kind' => 'update', 'state' => 'running', 'pid' => 0, 'updated' => time()]));
$j2 = $f->job();
check('fleet: a job whose process is gone is interrupted, a job just started is running', $j1['state'] === 'failed' && $j1['phase'] === 'interrupted' && count($j1['log']) === 2
    && json_decode((string)file_get_contents("$d/st/job.json"), true)['state'] === 'running' && $j2['state'] === 'running');

// the job file
file_put_contents("$d/st/job.json", json_encode(['kind' => 'update', 'state' => 'done']));
check('fleet: a finished job is shown as it is', $f->job()['state'] === 'done');
@unlink("$d/st/job.json");

// ---------- the admin page in front of the real agent ----------
$serve = function (string $script, array $env, string $log) use ($d): int {
    $port = free_port();
    if (getenv('PHP_INI_SCAN_DIR') !== false) $env += ['PHP_INI_SCAN_DIR' => getenv('PHP_INI_SCAN_DIR')];
    // php -S skips auto_prepend_file for its router: a small router includes it (coverage runs), then the script
    $router = "$d/router-" . basename($script);
    file_put_contents($router, "<?php\nif (\$x = ini_get('auto_prepend_file')) require_once \$x;\nreturn require " . var_export($script, true) . ";\n");
    $p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $d, $router], [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']], $pp, null,
        $env + ['PATH' => getenv('PATH'), 'HOME' => getenv('HOME') ?: '/root']);
    register_shutdown_function(function () use ($p) { proc_terminate($p); proc_close($p); });
    wait_port($port);
    return $port;
};
$token = str_repeat('k', 40);
$agentPort = $serve("$root/deploy/docker/agent.php", ['TALIXIO_STATE_DIR' => "$d/ast", 'DOCKER_SOCKET' => $sock, 'TALIXIO_AGENT_TOKEN' => $token, 'TALIXIO_GIT_URL' => $url, 'CADDY_CONFIG_DIR' => "$d/no-caddy"], "$d/agent.log");
$adminEnv = ['TALIXIO_ADMIN_DIR' => "$d/adm", 'TALIXIO_AGENT_URL' => "http://127.0.0.1:$agentPort", 'TALIXIO_AGENT_TOKEN' => $token];
$adminPort = $serve("$root/deploy/docker/admin.php", $adminEnv, "$d/admin.log");
$client = function (int $port) use ($d) {
    return function (string $path, ?array $body = null, string $ip = '203.0.113.7', array $headers = ['X-Talixio: 1'], string $method = '') use ($port, $d) {
        $ch = curl_init("http://127.0.0.1:$port$path");
        $hdr = [];
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => "$d/ck-admin", CURLOPT_COOKIEFILE => "$d/ck-admin", CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', "X-Forwarded-For: $ip"], $headers),
            CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$hdr) { if (str_contains($h, ':')) { [$k, $v] = explode(':', $h, 2); $hdr[strtolower(trim($k))] = trim($v); } return strlen($h); }]
            + ($body !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body)] : []) + ($method !== '' ? [CURLOPT_CUSTOMREQUEST => $method] : []));
        $raw = (string)curl_exec($ch);
        $out = json_decode($raw, true); $out = is_array($out) ? $out : [];
        $out['_code'] = curl_getinfo($ch, CURLINFO_HTTP_CODE); $out['_raw'] = $raw; $out['_headers'] = $hdr;
        curl_close($ch);
        return $out;
    };
};
$a = $client($adminPort);
$rules();
// the setup code, printed at start
$bp = proc_open([PHP_BINARY, "$root/deploy/docker/admin.php"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $bpp, null, $adminEnv + getenv());
$bootErr = stream_get_contents($bpp[2]); fclose($bpp[1]); fclose($bpp[2]); proc_close($bp);
$conf = fn() => json_decode((string)@file_get_contents("$d/adm/admin.json"), true) ?: [];
$saveConf = fn(array $c) => file_put_contents("$d/adm/admin.json", json_encode($c));
$setup = (string)($conf()['setup_code'] ?? '');
check('admin: at start a one-time setup code is made and shown', strlen($setup) === 12 && str_contains($bootErr, "setup code: $setup"));
$h = $a('/');
check('admin: the page carries its base and strict headers', $h['_code'] === 200 && str_contains($h['_raw'], '<head><base href="/">') && $h['_headers']['x-frame-options'] === 'DENY' && str_contains($h['_headers']['content-security-policy'], "default-src 'self'"));
$js = $a('/admin.js');
check('admin: static files with their types', $js['_code'] === 200 && str_starts_with($js['_headers']['content-type'], 'text/javascript') && $js['_raw'] !== '');
preg_match('#src="(v/[^"/]+/)admin\.js"#', $h['_raw'], $v); $vj = $a('/' . ($v[1] ?? '') . 'admin.js');
check('admin: the page names its files by version, kept by the browser; the plain address is asked again each time', $vj['_raw'] === $js['_raw'] && str_contains($vj['_headers']['cache-control'], 'immutable') && !str_contains($js['_headers']['cache-control'], 'immutable'));
check('admin: the assistant\'s look is served, nothing else of its files', str_starts_with($a('/' . $v[1] . 'app.css')['_headers']['content-type'], 'text/css') && str_starts_with($a('/v/0/admin.js')['_headers']['content-type'], 'text/html')
    && str_starts_with($a('/' . $v[1] . '../../src/Fleet/Fleet.php')['_headers']['content-type'], 'text/html') && str_starts_with($a('/app/010-core.js')['_headers']['content-type'], 'text/html'));
$me = $a('/api/me');
check('admin: not configured, not signed in', $me['configured'] === false && $me['signed_in'] === false);
check('admin: a POST without the request header is refused', $a('/api/setup', ['setup_code' => $setup], '203.0.113.7', [])['_code'] === 403);
check('admin: no sign-in before setup', $a('/api/login', ['password' => 'x'])['error'] === 'Not set up yet.');
@unlink("$d/ck-admin"); // a new browser: no secret was shown to it
check('admin: setup cannot finish without the secret shown first', str_contains($a('/api/setup', ['setup_code' => $setup, 'password' => 'correct horse battery', 'code' => '123 456'])['error'] ?? '', 'That code is not right'));
file_put_contents("$d/adm/throttle.json", json_encode(['192.0.2.1' => [time() - 90000], '192.0.2.2' => [time() - 60]]));
$w = $a('/api/setup', ['setup_code' => 'WRONG']);
check('admin: a wrong setup code is refused', $w['_code'] === 401 && str_contains($w['error'], 'Wrong setup code'));
$th = json_decode((string)file_get_contents("$d/adm/throttle.json"), true);
check('admin: failures older than a day are forgotten', !isset($th['192.0.2.1']) && isset($th['192.0.2.2']) && count($th['203.0.113.7']) === 1);
check('admin: address lists: exact addresses, prefixes not on a byte, families apart', AdminWeb::ipAllowed('203.0.113.7', ['203.0.113.7']) && !AdminWeb::ipAllowed('203.0.113.8', ['203.0.113.7'])
    && AdminWeb::ipAllowed('172.20.1.1', ['172.16.0.0/12']) && !AdminWeb::ipAllowed('172.32.0.1', ['172.16.0.0/12']) && !AdminWeb::ipAllowed('2001:db8::1', ['0.0.0.0/0', 'junk'])
    && AdminWeb::ipAllowed('2001:db8::1', ['2001:db8::/32']));
for ($i = 0; $i < 5; $i++) $a('/api/setup', ['setup_code' => 'WRONG'], '198.51.100.9');
$w = $a('/api/setup', ['setup_code' => $setup], '198.51.100.9');
check('admin: too many attempts from one address are throttled', $w['_code'] === 429 && str_contains($w['error'], 'Too many attempts'), json_encode($w));
$s1 = $a('/api/setup', ['setup_code' => strtolower($setup)]);
check('admin: setup step 1 gives an authenticator secret', strlen($s1['secret'] ?? '') === 32 && str_starts_with($s1['uri'], 'otpauth://totp/Talixio%20admin?secret='));
$secret = $s1['secret'];
$code = fn() => Auth::totp($secret, intdiv(time(), 30));
$freshCode = function () use ($conf, $saveConf, $code) { $c = $conf(); $c['totp_last'] = 0; $saveConf($c); return $code(); };
check('admin: the admin password is long enough', $a('/api/setup', ['setup_code' => $setup, 'password' => 'short', 'code' => $code()])['error'] === 'The password needs at least 12 characters.');
check('admin: a wrong authenticator code is refused', str_contains($a('/api/setup', ['setup_code' => $setup, 'password' => 'correct horse battery', 'code' => '000000x'])['error'] ?? '', 'That code is not right'));
$used = $code(); // the same code below: computed again, it could fall in the next 30-second window and be a fresh one
$s2 = $a('/api/setup', ['setup_code' => $setup, 'password' => 'correct horse battery', 'code' => $used]);
check('admin: setup signs in', ($s2['ok'] ?? false) === true && $a('/api/me')['signed_in'] === true && !empty($conf()['password_hash']) && !isset($conf()['setup_code']), json_encode($s2));
check('admin: setup happens once', $a('/api/setup', ['setup_code' => $setup])['error'] === 'Already set up.');
check('admin: a code is used once', ($a('/api/password', ['current' => 'correct horse battery', 'code' => $used, 'new' => 'another long password'])['error'] ?? '') === 'Wrong current password or code.');

// actions through the agent
$cr = $a('/api/instances', ['id' => 'frank', 'name' => 'Frank', 'email' => 'frank@acme.example', 'memory_mb' => 768, 'evil' => '--privileged']);
check('admin: a new person through the agent, with a first password', ($cr['id'] ?? '') === 'frank' && strlen($cr['password'] ?? '') === 20 && str_ends_with($cr['url'], '/frank/'), json_encode($cr));
$bad = $a('/api/instances', ['id' => 'admin']);
check('admin: the agent refusing an identifier is a 400 with its reason', $bad['_code'] === 400 && str_contains($bad['error'], 'identifier'), json_encode($bad));
$stt = $a('/api/state');
check('admin: the state gathers instances, server and job', $stt['_code'] === 200 && $stt['instances'][0]['id'] === 'frank' && isset($stt['server']['sizing']) && $stt['job']['state'] === 'none'
    && $stt['my_ip'] === '203.0.113.7' && $stt['settings']['eu_key'] === false && isset($stt['version']), substr($stt['_raw'], 0, 300));
$rules([['GET', '#^/containers/talixio-frank/logs#', 200, 'frames' => ["2026-10-14T08:00:02.5Z PHP Warning: odd\n"]]]);
$lgs = $a('/api/instances/frank/logs', ['all' => true]);
check('admin: the logs of an instance', $lgs['text'] === '2026-10-14T08:00:02Z PHP Warning: odd', json_encode($lgs));
$rules();
$rn = $a('/api/instances/frank/rename', ['name' => 'Frank — Private', 'email' => 'frank@acme.example']);
check('admin: an assistant is renamed through the agent', ($rn['ok'] ?? false) === true && $a('/api/state')['instances'][0]['name'] === 'Frank — Private', json_encode($rn));
$a('/api/instances/frank/rename', ['name' => 'Frank', 'email' => 'frank@acme.example']);
check('admin: simple actions go through', ($a('/api/instances/frank/restart', [])['ok'] ?? false) === true && strlen($a('/api/instances/frank/reset-password', [])['password'] ?? '') === 20
    && ($a('/api/instances/frank/limits', ['memory_mb' => 2048, 'cpus' => 2])['ok'] ?? false) === true);
$lk = $a('/api/instances/frank/links', ['links' => ['nobody']]);
check('admin: links to an unknown assistant are refused with the reason', $lk['_code'] === 400 && str_contains($lk['error'], 'no instance nobody'), json_encode($lk));
$rules([['POST', '#^/containers/talixio-frank/stop#', 500, ['message' => 'daemon error']]]);
$st5 = $a('/api/instances/frank/stop', []);
check('admin: an agent failure is a 502 with its reason', $st5['_code'] === 502 && str_contains($st5['error'], 'daemon error'), json_encode($st5));
$rules();
check('admin: removing needs the identifier typed again', str_contains($a('/api/instances/frank/remove', ['confirm' => 'nope'])['error'] ?? '', 'Type the identifier (frank)'));
$se = $a('/api/settings', ['domain' => 'team.acme.example', 'eu_key' => 'sk-hidden', 'shell' => 'x']);
check('admin: settings go to the agent; secrets do not come back', ($se['settings']['domain'] ?? '') === 'team.acme.example' && $se['settings']['eu_key'] === true && $se['recreated'] === true, json_encode($se));
// 1.257.0: the rules and the AI packs through the page's API: no key comes back, nor goes in the log
$pk = $a('/api/ai-packs/europe', ['pack' => ['name' => 'Europe', 'provider' => 'mistral', 'key' => 'sk-pack-hidden']]); $ru = $a('/api/instances/frank/rules', ['rules' => ['sharing' => true], 'ai_pack' => 'europe']); $al2 = $a('/api/settings', ['rules' => ['guests' => true], 'law' => ['id' => 'piste', 'secret' => 'law-hidden']]);
$stR = $a('/api/state'); $fr = array_values(array_filter($stR['instances'], fn($i) => $i['id'] === 'frank'))[0];
check('admin: rules and packs are set, their keys only said to be there', ($pk['ok'] ?? false) && ($ru['ok'] ?? false) && $fr['ai_pack'] === 'europe' && $fr['rules'] == ['sharing' => true] && $stR['settings']['ai_packs']['europe']['key'] === true
    && $stR['settings']['rules'] == ['guests' => true] && $stR['settings']['law'] == ['id' => 'piste', 'secret' => true] && count($stR['rules']) === count(\Talixio\HouseRules::RULES) && $stR['ai_providers'] !== [] && !preg_match('/pack-hidden|law-hidden/', json_encode($stR) . json_encode($a('/api/audit'))), json_encode([$pk, $ru, $fr['rules'] ?? null]));
$noR = [$a('/api/instances/frank/rules', ['rules' => ['root' => true]]), $a('/api/instances/frank/rules', ['ai_pack' => 'none-such']), $a('/api/ai-packs/europe', []), $a('/api/ai-packs/bad', ['pack' => ['name' => 'x', 'provider' => 'mistral']]), $a('/api/clients/nobody/house', ['what' => 'rules', 'value' => []])];
check('admin: an unknown rule or pack, a pack in use, a pack without a key, an unknown client: refused with the reason', array_unique(array_column($noR, '_code')) === [400], json_encode($noR));
$a('/api/instances/frank/rules', ['rules' => [], 'ai_pack' => '']); $a('/api/ai-packs/europe', []); $a('/api/settings', ['rules' => [], 'law' => []]);
check('admin: … and lifted, nothing of them is left', empty($a('/api/state')['settings']['ai_packs']) && empty($a('/api/state')['settings']['rules']));
check('admin: an address that is not one is refused', str_contains($a('/api/allow-ips', ['list' => '10.0.0.0/8, nonsense'])['error'] ?? '', 'Not an address: nonsense'));
check('admin: a list without my own address would lock me out', str_contains($a('/api/allow-ips', ['list' => '10.0.0.0/8'])['error'] ?? '', 'you would lock yourself out'));
$al = $a('/api/allow-ips', ['list' => "203.0.113.0/24\n2001:db8::/32"]);
check('admin: allowed addresses are saved', $al['allow_ips'] === ['203.0.113.0/24', '2001:db8::/32'] && $conf()['allow_ips'] === ['203.0.113.0/24', '2001:db8::/32']);
$out = $a('/api/me', null, '198.51.100.20');
check('admin: another address is turned away', $out['_code'] === 403 && $out['_raw'] === 'Not allowed from this address.');
// 1.69.4: an allowed address that is a proxy's own (here loopback, the default) is flagged, when saved and on the page
$pw = $a('/api/allow-ips', ['list' => "203.0.113.0/24\n127.0.0.1"]);
check('admin: an allowed address that is a trusted proxy is flagged, when saved and in the state', ($pw['proxy_entries'] ?? null) === ['127.0.0.1']
    && ($a('/api/state')['proxy_entries'] ?? null) === ['127.0.0.1'] && ($al['proxy_entries'] ?? null) === [], json_encode([$pw['proxy_entries'] ?? null, $al['proxy_entries'] ?? null]));
$a('/api/allow-ips', ['list' => '']);
$rules([['GET', '#^/volumes/talixio-gina$#', 200, ['Name' => 'v']]]);
$no = $a('/api/instances', ['id' => 'gina', 'name' => 'Gina', 'email' => 'gina@acme.example']);
$yes = $a('/api/instances', ['id' => 'gina', 'name' => 'Gina', 'email' => 'gina@acme.example', 'kept_data' => true]); $rules();
check('admin: data left under an identifier is a question for the administrator (409), and the answer is in the log', $no['_code'] === 409 && $yes['_code'] === 200 && $yes['id'] === 'gina'
    && str_contains((string)file_get_contents("$d/adm/audit.log"), '"id":"gina","kept_data":true'), json_encode([$no, $yes]));
// 1.253.0: suspend, open again and the access link, from the page
$off = $a('/api/instances/gina/suspend', []); $row = fn() => array_column($a('/api/state')['instances'], null, 'id')['gina'];
check('admin: suspended from the page, nothing removed, the link refused meanwhile', ($off['ok'] ?? false) === true && $row()['suspended'] === true && $a('/api/instances/gina/access-link', ['lang' => 'fr'])['answer'] === 'suspended');
$rules(); $dlog(); $no = $a('/api/instances/gina/restart', []); $lg = $dlog();
check('admin: ... and a restart does not start it again behind the closed access', $no['_code'] >= 400 && $no['error'] === 'This access is suspended: reopen it first.' && !$has($lg, 'POST', '#/restart#'), json_encode($no));
check('admin: ... and open again; without a mail account the link says so', $a('/api/instances/gina/resume', [])['answer'] === 'ok' && $row()['suspended'] === false && $a('/api/instances/gina/access-link', [])['answer'] === 'no_mail');
$bad = [$a('/api/instances/nobody/suspend', []), $a('/api/instances/nobody/resume', []), $a('/api/instances/nobody/access-link', []), $a('/api/clients/nobody/add', ['name' => 'Ann', 'email' => 'ann@acme.example'])];
check('admin: an unknown person or client is refused', !array_filter($bad, fn($x) => $x['_code'] < 400), json_encode(array_column($bad, 'error')));
check('admin: only the listed gestures exist', $a('/api/instances/gina/exec', ['cmd' => 'id'])['_code'] === 404 && $a('/api/clients/nobody/remove', [])['_code'] === 404);
$a('/api/settings', ['mail' => ['host' => 'smtp.example.com', 'user' => 'u', 'password' => 'smtp-secret', 'from' => 'no-reply@example.com']]); $st = $a('/api/state');
check('admin: the mail account is set from the page, its password neither shown nor logged', $st['settings']['mail']['host'] === 'smtp.example.com' && $st['settings']['mail']['password'] === true && !str_contains($st['_raw'], 'smtp-secret') && !str_contains((string)file_get_contents("$d/adm/audit.log"), 'smtp-secret'));
$a('/api/settings', ['mail' => ['host' => '']]);
$a('/api/instances/gina/remove', ['confirm' => 'gina', 'delete_data' => true]);
$rm = $a('/api/instances/frank/remove', ['confirm' => 'frank', 'delete_data' => true]);
check('admin: remove with the identifier confirmed', ($rm['ok'] ?? false) === true && $a('/api/state')['instances'] === []);
$cu = $a('/api/check-update?branch=main');
check('admin: check for an update through the agent', ($cu['latest']['number'] ?? '') === '1.2.0' && $cu['current'] === null && $cu['new'] === true, substr($cu['_raw'], 0, 300));
// long actions: run by fleet-job.php, followed in job.json
$waitJob = function () use ($a) { for ($i = 0; $i < 100; $i++) { $j = $a('/api/job'); if (($j['state'] ?? '') !== 'running') return $j; usleep(100000); } return $j; };
$rules([['POST', '#^/containers/talixio-ollama/exec#', 201, ['Id' => 'epull2']]]);
check('admin: a model download starts', ($a('/api/pull-model', ['model' => 'all-minilm'])['ok'] ?? false) === true);
$j = $waitJob();
check('admin: the model download finishes in the job', $j['state'] === 'done' && $j['message'] === 'all-minilm ready' && $j['kind'] === 'pull-model', json_encode($j));
$rules([['GET', '#^/images/talixio%3Aprevious/json#', 404, []]]);
$a('/api/rollback', []);
$j = $waitJob();
check('admin: a rollback without previous version fails in the job', $j['state'] === 'failed' && str_contains($j['message'], 'No previous version'), json_encode($j));
$a('/api/update', ['branch' => 'bad branch']);
$j = $waitJob();
check('admin: an update with a bad branch fails in the job', $j['state'] === 'failed' && $j['message'] === 'bad branch name', json_encode($j));
$tr = $a('/api/transfer', ['id' => 'gina', 'source' => 'https://old.acme.example', 'code' => 'nope']);
check('admin: a transfer needs the old address and its code', $tr['_code'] === 400 && str_contains($tr['error'], 'transfer code'));
$rules([['GET', '#^/containers/talixio-transfer-gina/json#', 200, ['State' => ['Status' => 'exited', 'ExitCode' => 0]]], ['GET', '#^/containers/talixio-transfer-gina/logs#', 200, 'frames' => ["Done.\n"]]]);
check('admin: a transfer starts', ($a('/api/transfer', ['id' => 'gina', 'name' => 'Gina', 'source' => 'https://old.acme.example', 'code' => 'tx-' . str_repeat('a', 40), 'final' => true])['ok'] ?? false) === true);
$j = $waitJob();
check('admin: the transfer ends with the address', $j['state'] === 'done' && str_contains($j['message'], 'Done. Address: https://team.acme.example/gina/'), json_encode($j));
$rules();
$au = $a('/api/audit');
$whats = array_column($au['entries'] ?? [], 'what');
check('admin: every action is in the audit log, newest first', ($whats[0] ?? '') === 'transfer in' && in_array('instance created', $whats, true) && in_array('settings changed', $whats, true)
    && in_array('allowed addresses changed', $whats, true) && in_array('admin set up', $whats, true) && in_array('pull-model', $whats, true), json_encode($whats));
check('admin: unknown routes are 404', $a('/api/nothing')['_code'] === 404);
// password change, sessions of the old password end
check('admin: the new admin password is long enough', $a('/api/password', ['current' => 'correct horse battery', 'code' => $freshCode(), 'new' => 'short'])['error'] === 'The password needs at least 12 characters.');
$pc = $a('/api/password', ['current' => 'correct horse battery', 'code' => $freshCode(), 'new' => 'another long password']);
check('admin: the password changes and signs everyone out', ($pc['ok'] ?? false) === true && $a('/api/state')['error'] === 'Please sign in.');
$lf = $a('/api/login', ['password' => 'correct horse battery', 'code' => $freshCode()]);
check('admin: the old password no longer signs in', $lf['_code'] === 401 && $lf['error'] === 'Wrong password or code.');
$lo = $a('/api/login', ['password' => 'another long password', 'code' => $freshCode()]);
check('admin: sign in with password and code', ($lo['ok'] ?? false) === true && $a('/api/me')['signed_in'] === true);
// The optional services, on and off from the admin page (Services). A closed list, checked by the agent
$svc = fn(array $x) => $a('/api/service', $x);
$bad = [$svc(['id' => 'nginx', 'on' => true]), $svc(['id' => 'whisper', 'on' => true, 'model' => '../../etc/passwd']), $svc(['id' => 'whisper', 'on' => true, 'model' => 'medium']), $svc(['id' => 'ollama', 'on' => true, 'model' => 'x; rm -rf /'])];
check('services: only the listed services and models, nothing starts otherwise', array_column($bad, '_code') === [400, 400, 400, 400] && str_contains($bad[0]['error'], 'Unknown service') && ($a('/api/job')['kind'] ?? '') !== 'service', json_encode(array_column($bad, 'error')));
$helper = fn(int $exit = 0, string $log = '') => [['GET', '#^/containers/talixio-setup/json#', 200, ['State' => ['Status' => 'exited', 'ExitCode' => $exit]]], ['GET', '#^/containers/talixio-setup/logs#', 200, 'frames' => [$log]]];
$setOf = fn() => $a('/api/state')['settings'];
$madeWith = fn(array $lg, string $name) => json_decode((string)(array_values(array_filter($lg, fn($x) => $x['m'] === 'POST' && str_starts_with($x['p'], "/containers/create?name=$name")))[0]['b'] ?? 'null'), true);
$a('/api/instances', ['id' => 'hal', 'name' => 'Hal']);
$rules($helper()); $dlog();
$svc(['id' => 'whisper', 'on' => true, 'model' => 'large-v3-turbo-q5_0', 'raise' => true, 'image' => 'evil/image', 'url' => 'https://evil.example']);
$j = $waitJob(); $lg = $dlog(); $help = $madeWith($lg, 'talixio-setup');
$mem = array_column($a('/api/state')['instances'], 'memory_mb', 'id');
check('services: transcription downloads its model and gives the assistants the memory it needs', $j['state'] === 'done' && $j['service'] === 'whisper' && $setOf()['whisper'] === 'large-v3-turbo-q5_0' && ($mem['hal'] ?? 0) >= 2048, json_encode([$j, $mem]));
check('services: the download runs in a container that sees one volume, no Docker, no capability, nothing the page sent', $help['HostConfig']['Mounts'] === [['Type' => 'volume', 'Source' => 'talixio-whisper', 'Target' => '/m']] && $help['HostConfig']['CapDrop'] === ['ALL']
    && $help['HostConfig']['ReadonlyRootfs'] === true && $help['HostConfig']['Privileged'] === false && !str_contains((string)json_encode($lg), 'evil') && !str_contains((string)json_encode($help), 'docker.sock')
    && in_array('394221709cd5ad1f40c46e6031ca61bce88931e6e088c188294c6d5a55ffa7e2', $help['Entrypoint'], true), json_encode($help));
$rules($helper(1, "size 12\nthe file received is not the expected one\n"));
$svc(['id' => 'voice', 'on' => true]); $j = $waitJob();
check('services: a file that is not the expected one turns nothing on', $j['state'] === 'failed' && str_contains($j['message'], 'piper.tar.gz: the file received is not the expected one') && $setOf()['voice'] === false, json_encode($j));
$rules($helper()); $dlog();
$svc(['id' => 'voice', 'on' => true]); $j = $waitJob(); $hal = $madeWith($dlog(), 'talixio-hal');
check('services: Talia\'s voice reaches the assistants, read-only', $j['state'] === 'done' && in_array(['Type' => 'volume', 'Source' => 'talixio-piper', 'Target' => '/opt/piper', 'ReadOnly' => true], $hal['HostConfig']['Mounts'] ?? [], true)
    && in_array('TALIXIO_SHARED_VOICES=/opt/piper/voices', $hal['Env'] ?? [], true) && in_array('TALIXIO_PIPER=/opt/piper/piper/piper', $hal['Env'], true), json_encode($j));
$rules([['GET', '#^/containers/talixio-collabora/json#', 200, ['State' => ['Status' => 'restarting'], 'RestartCount' => 5]],
    ['POST', '#^/images/create#', 200, 'raw' => "{\"status\":\"Pulling fs layer\",\"id\":\"a\"}\n{\"status\":\"Pull complete\",\"id\":\"a\"}\n"]]); $dlog();
$svc(['id' => 'collabora', 'on' => true]); $j = $waitJob(); $lg = $dlog(); $col = $madeWith($lg, 'talixio-collabora');
check('services: a service that does not start is turned off again and its container removed', $j['state'] === 'failed' && str_contains($j['message'], 'does not start') && $setOf()['collabora'] === false && $has($lg, 'DELETE', '#^/containers/talixio-collabora#'), json_encode($j));
check('services: Collabora is made as compose.yml says, for this domain, and docker compose can take it over', $col['Image'] === 'collabora/code:latest' && str_contains($col['Env'][0], 'https://team.acme.example:443') && $col['HostConfig']['CapAdd'] === ['MKNOD'] && $col['HostConfig']['Privileged'] === false
    && $col['HostConfig']['NetworkMode'] === 'talixio-ollama' && $col['Labels']['com.docker.compose.service'] === 'collabora' && !isset($col['HostConfig']['PortBindings']), json_encode($col));
$rules([['POST', '#^/images/create#', 200, 'raw' => "{\"error\":\"toomanyrequests\"}\n"], ['GET', '#^/images/collabora#', 404, []]]);
$svc(['id' => 'collabora', 'on' => true]); $j = $waitJob();
check('services: a download Docker refuses is reported', $j['state'] === 'failed' && str_contains($j['message'], 'The download failed: toomanyrequests'), json_encode($j));
$rules(); $dlog();
$svc(['id' => 'whisper', 'on' => false, 'delete' => true]); $j = $waitJob(); $lg = $dlog(); $hal = $madeWith($lg, 'talixio-hal');
check('services: transcription off: the assistants lose the model\'s folder, then the disk is freed', $j['state'] === 'done' && $setOf()['whisper'] === '' && $hal && !str_contains((string)json_encode($hal['HostConfig']['Mounts']), 'talixio-whisper') && array_is_list($hal['HostConfig']['Mounts'])
    && $has($lg, 'DELETE', '#^/volumes/talixio-whisper#'), json_encode($j));
$dlog(); $svc(['id' => 'ollama', 'on' => false]); $waitJob(); $lg = $dlog();
check('services: memory search off stops Ollama', $setOf()['ollama'] === false && $has($lg, 'POST', '#^/containers/talixio-ollama/stop#'));
$svc(['id' => 'ollama', 'on' => true, 'model' => 'embeddinggemma']); $j = $waitJob();
check('services: … and on again with another model', $j['state'] === 'done' && $setOf()['ollama'] === true && $setOf()['ollama_model'] === 'embeddinggemma', json_encode($j));
$opt = array_column($a('/api/state')['server']['optional'], null, 'id');
check('services: the page gets each service with its state and what it costs', array_keys($opt) === ['ollama', 'whisper', 'voice', 'collabora', 'models'] && $opt['voice']['on'] === true && $opt['whisper']['on'] === false && $opt['collabora']['memory_mb'] === 2048
    && $opt['ollama']['state'] === 'running', json_encode(array_map(fn($x) => $x['on'], $opt)));
$whats = array_column($a('/api/audit')['entries'], 'what');
check('services: each change is in the audit log', in_array('service turned on', $whats, true) && in_array('service turned off', $whats, true));
$rules(); $a('/api/instances/hal/remove', ['confirm' => 'hal']);
// the admin's choice wins over what install-stack.sh was given, and that script reads it back
putenv('TALIXIO_COLLABORA=1'); putenv('TALIXIO_MODELS=1');
check('services: turned off in the admin page, off whatever install-stack.sh set; not chosen there, the script decides', !Fleet::collaboraOn(['collabora' => false]) && Fleet::collaboraOn(['collabora' => null]) && Fleet::modelsOn([]) && !Fleet::modelsOn(['models' => false]));
putenv('TALIXIO_COLLABORA'); putenv('TALIXIO_MODELS');
$ctl = function (string ...$args) use ($d, $root, $sock) {
    $p = proc_open([PHP_BINARY, "$root/deploy/docker/fleetctl.php", ...$args], [1 => ['pipe', 'w']], $pp, null, ['TALIXIO_STATE_DIR' => "$d/chosen", 'DOCKER_SOCKET' => $sock] + getenv());
    $o = stream_get_contents($pp[1]); proc_close($p); return $o;
};
$c0 = $ctl('chosen'); $ctl('choose', 'collabora', '1'); $ctl('choose', 'whisper', 'none'); $c1 = $ctl('chosen');
check('services: fleetctl gives install-stack.sh what was chosen, and nothing before a choice', $c0 === '' && $c1 === "collabora=1\nwhisper=none\n", $c1);
$dep = function (string $in) use ($root, $d, $sock): array {
    $p = proc_open([PHP_BINARY, "$root/deploy/docker/fleetctl.php", 'deploy', '--check'], [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pp, null, ['TALIXIO_STATE_DIR' => "$d/chosen", 'DOCKER_SOCKET' => $sock] + getenv());
    fwrite($pp[0], $in); fclose($pp[0]); $o = (string)stream_get_contents($pp[1]); return [proc_close($p), json_decode($o, true)];
};
[$x1, $r1] = $dep('{"clients":{"firm-x":{"people":{"xan":{"name":"Xan","email":"xan@x.example","ai_pack":"none-such"}}}}}'); [$x2, $r2] = $dep('nothing');
check('fleetctl deploy: a refused file is answered with its reason, as JSON', $x1 === 1 && ($r1["changes"] ?? null) === [] && str_contains((string)($r1["error"] ?? ""), 'none-such') && $x2 === 1 && str_contains((string)($r2["error"] ?? ""), "JSON object"), json_encode([$x1, $r1, $x2, $r2]));
$frJs = (string)file_get_contents("$root/web/public/i18n/fr.js"); $lost = [];
foreach (Talixio\FleetServices::LIST as $x) foreach ([$x['name'], $x['what']] as $k) if (!str_contains($frJs, json_encode($k, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ':')) $lost[] = $k;
check('services: each service is named and explained in French', $lost === [], json_encode($lost));

// the disk cleaned from the page: the page names nothing, the agent knows what goes
$rules(); $dlog();

$cl = $a('/api/clean', ['path' => '/volumes/prune', 'all' => true, 'filters' => '{}']);
for ($n = 0; $n < 100 && (($j = $a('/api/job'))['state'] ?? '') === 'running'; $n++) usleep(100000);
$lg = $dlog();
check('disk: cleaned from the admin page, whatever it sends, only the fixed requests are made', ($cl['ok'] ?? false) === true && $j['kind'] === 'clean' && $j['state'] === 'done'
    && !$has($lg, 'POST', '#volumes|containers|system#') && !$has($lg, 'DELETE', '#volumes|containers#') && $has($lg, 'POST', '#^/build/prune#'), json_encode([$j, array_map(fn($r) => $r['m'] . ' ' . $r['p'], $lg)]));
check('disk: the cleaning is in the audit log', in_array('clean', array_column($a('/api/audit')['entries'], 'what'), true));

// the agent out of reach
$b = $client($serve("$root/deploy/docker/admin.php", ['TALIXIO_AGENT_URL' => 'http://127.0.0.1:' . free_port()] + $adminEnv, "$d/admin2.log"));
$un = $b('/api/job');
check('admin: an agent out of reach is a 502', $un['_code'] === 502 && str_contains($un['error'], 'The agent is not reachable'), json_encode($un));
file_put_contents("$d/fake-agent.php", "<?php\nif (\$_SERVER['REQUEST_URI'] === '/job') { echo '5'; return; }\nhttp_response_code(503); echo 'down';\n");
$fakeAgentPort = $serve("$d/fake-agent.php", [], "$d/fake-agent.log");
$b3 = $client($serve("$root/deploy/docker/admin.php", ['TALIXIO_AGENT_URL' => "http://127.0.0.1:$fakeAgentPort"] + $adminEnv, "$d/admin3.log"));
$x1 = $b3('/api/state'); $x2 = $b3('/api/job');
check('admin: an agent error without a message, and an answer that is not an object', $x1['_code'] === 502 && $x1['error'] === 'agent error 503' && $x2['_code'] === 500 && $x2['error'] !== '', json_encode([$x1['error'] ?? '', $x2['error'] ?? '']));
check('admin: sign out', ($a('/api/logout', [])['ok'] ?? false) === true && $a('/api/me')['signed_in'] === false);
for ($i = 0; $i < 5; $i++) $a('/api/login', ['password' => 'wrong', 'code' => '123456'], '198.51.100.30');
check('admin: sign-in attempts are throttled too', $a('/api/login', ['password' => 'another long password', 'code' => $freshCode()], '198.51.100.30')['_code'] === 429);
check('admin: a boot after setup prints nothing', (function () use ($d) { $x = new AdminWeb("$d/adm", 'http://127.0.0.1:1', 't'); $x->boot(); return !isset(json_decode((string)file_get_contents("$d/adm/admin.json"), true)['setup_code']); })());

// ---------- Sign in with Claude (a fake `claude setup-token`) ----------
$cbin = "$d/claude-bin";
@mkdir($cbin);
$fakeClaude = fn(string $after) => "#!/bin/sh\nprintf 'Browser did not open? Use the url below to sign in:\\n\\n\\033[1mhttps://claude.ai/oauth/authorize?code=true&client_id=demo&state=xyz\\033[0m\\n\\nPaste code here if prompted > '\nread code\n$after";
file_put_contents("$cbin/claude-ok", $fakeClaude("if [ \"\$code\" = good-code ]; then printf '\\nLong-lived token created:\\n\\033[32msk-ant-oat01-DemoToken_abcdefghijklmnopqrstuvwxyz\\033[0m\\n'; else printf '\\nOAuth error: Invalid code. Press Enter to retry.\\n'; fi\nsleep 3\n"));
// like the real one: raw terminal, and an Enter arriving in the same burst as the code is part of a paste, not a key press
file_put_contents("$cbin/claude-paste", "#!" . PHP_BINARY . "\n<?php\nshell_exec('stty -icanon -echo min 1');\n"
    . "echo \"Browser did not open? Use the url below to sign in:\\n\\nhttps://claude.ai/oauth/authorize?code=true&client_id=demo&state=xyz\\n\\nPaste code here if prompted > \";\n"
    . "\$code = '';\nwhile (true) {\n  \$in = fread(STDIN, 8192);\n  if (\$in === '' || \$in === false) exit(1);\n"
    . "  if (\$in === \"\\r\" || \$in === \"\\n\") break;\n  \$code .= str_replace([\"\\r\", \"\\n\"], '', \$in);\n  echo str_repeat('*', strlen(\$in));\n}\n"
    . "echo \$code === 'good-code' ? \"\\nLong-lived token created:\\nsk-ant-oat01-PasteToken_abcdefghijklmnopqrstuvwxyz\\n\" : \"\\nOAuth error: Invalid code. Press Enter to retry.\\n\";\nsleep(3);\n");
file_put_contents("$cbin/claude-die", "#!/bin/sh\necho 'Error: \\033[31mnot available\\033[0m in this region'\nexit 1\n");
chmod("$cbin/claude-ok", 0755); chmod("$cbin/claude-die", 0755); chmod("$cbin/claude-paste", 0755);
$cd = "$d/claude-data";
@mkdir("$cd/claude-login", 0700, true);
putenv("TALIXIO_DATA_DIR=$cd"); putenv('TALIXIO_PROVIDER=echo');
$cfgWith = function (string $bin) { putenv("TALIXIO_CLAUDE_BIN=$bin"); return Config::fromEnv(); };
check('claude: installed means an executable path, or a command on PATH', !ClaudeLogin::installed($cfgWith("$cbin/none")) && ClaudeLogin::installed($cfgWith("$cbin/claude-ok"))
    && ClaudeLogin::installed($cfgWith('sh')) && !ClaudeLogin::installed($cfgWith('no-such-claude-xyz')));
$cstate = fn() => json_decode((string)@file_get_contents("$cd/claude-login/state.json"), true) ?: [];
// the background process, run here: the code is already waiting
file_put_contents("$cd/claude-login/code", 'good-code');
ClaudeLogin::run($cfgWith("$cbin/claude-ok"));
check('claude: the terminal gets the code and the token is kept', $cstate()['state'] === 'done' && (string)@file_get_contents("$cd/claude-login/token") === 'sk-ant-oat01-DemoToken_abcdefghijklmnopqrstuvwxyz' && !is_file("$cd/claude-login/code"));
file_put_contents("$cd/claude-login/code", 'used-code');
ClaudeLogin::run($cfgWith("$cbin/claude-ok"));
check('claude: a refused code says so', $cstate()['state'] === 'error' && $cstate()['message'] === 'Claude refused the code (OAuth error: Invalid code.). Start again and paste the whole code.', json_encode($cstate()));
file_put_contents("$cd/claude-login/code", 'good-code');
ClaudeLogin::run($cfgWith("$cbin/claude-paste"));
check('claude: Enter is pressed apart from the pasted code', $cstate()['state'] === 'done' && (string)@file_get_contents("$cd/claude-login/token") === 'sk-ant-oat01-PasteToken_abcdefghijklmnopqrstuvwxyz', json_encode($cstate()));
@unlink("$cd/claude-login/token"); @unlink("$cd/claude-login/state.json"); // as start() does
ClaudeLogin::run($cfgWith("$cbin/claude-die"));
check('claude: Claude Code stopping early is reported with what it said', $cstate()['state'] === 'error' && str_contains($cstate()['message'], 'Claude Code stopped: Error: not available in this region'), json_encode($cstate()));
// from the web app: start, then the code
@unlink("$cd/claude-login/token");
$cfgWith("$cbin/none"); $app = App::fromEnv();
check('claude: not installed, no sign-in', str_contains($throws(fn() => (new ClaudeLogin($app))->start()), 'not installed'));
$cfgWith("$cbin/claude-die"); $app = App::fromEnv();
check('claude: a start that fails says why', str_contains($throws(fn() => (new ClaudeLogin($app))->start()), 'Claude Code stopped'));
check('claude: a code longer than 400 characters is refused', str_contains($throws(fn() => (new ClaudeLogin($app))->finish(str_repeat('a', 401))), 'Paste the code'));
check('claude: a code needs a sign-in waiting', str_contains($throws(fn() => (new ClaudeLogin($app))->finish('abc')), 'expired') && str_contains($throws(fn() => (new ClaudeLogin($app))->finish('a b')), 'Paste the code'));
$cfgWith("$cbin/claude-ok"); $app = App::fromEnv();
foreach (glob("$cd/claude-login/*") as $x) unlink($x); rmdir("$cd/claude-login"); // made again by start
$cl = new ClaudeLogin($app);
$st1 = $cl->start();
check('claude: start shows the sign-in link', $st1['url'] === 'https://claude.ai/oauth/authorize?code=true&client_id=demo&state=xyz', json_encode($st1));
$e = $throws(fn() => $cl->finish('wrong-code'));
check('claude: a wrong code is refused', str_contains($e, 'Claude refused the code'), $e);
$cl->start();
$fin = $cl->finish('good-code');
$saved = Settings::load($cd);
check('claude: the right code switches the assistant to the Claude plan', $fin === ['ok' => true] && ($saved['CLAUDE_CODE_OAUTH_TOKEN'] ?? '') === 'sk-ant-oat01-DemoToken_abcdefghijklmnopqrstuvwxyz'
    && ($saved['TALIXIO_PROVIDER'] ?? '') === 'claude-code' && $cstate()['state'] === 'none' && !is_file("$cd/claude-login/token"));
$fleetRestoreEnv();

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
