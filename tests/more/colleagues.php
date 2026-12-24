<?php
declare(strict_types=1);
// The manager's page on the assistant's side (src/Web/Colleagues.php, Welcome.php): the request written, confirmed by the sign-in
// code, and the access link that opens once. What the agent does of a request: tests/more/fleet.php.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Auth, Colleagues, JsonFile, Secrets, Settings, Welcome};

$d = test_dir('colleagues'); $pw = 'a-long-password-123';
$env = ['TALIXIO_DATA_DIR' => $d, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_COLLEAGUES' => '1', 'TALIXIO_THEME_ORG' => 'Cabinet M', 'TALIXIO_TRADE' => 'lawyer'];
$old = []; foreach ($env as $k => $v) { $old[$k] = getenv($k); putenv("$k=$v"); }
$app = App::fromEnv(); $app->cfg->notify = []; $c = new Colleagues($app);
$web = web_app($d, ['TALIXIO_WEB_PASSWORD' => $pw] + $env);
$port = (int)(new ReflectionFunction($web))->getStaticVariables()['port'];
$api = function (string $path, ?array $b = null) use ($web): array { $r = $web($path, $b); return [$r['_code'], $r]; };
$try = function (callable $f): string { try { $f(); return ''; } catch (\Throwable $e) { return $e->getMessage(); } };
$file = "$d/colleagues/requests.json";
$ann = ['do' => 'add', 'name' => ' Ann  Lee ', 'email' => 'Ann@Firm.example', 'lang' => 'fr'];
$people = [['id' => 'mia', 'name' => 'Mia', 'email' => 'mia@firm.example', 'manager' => true, 'suspended' => false, 'since' => 1, 'sent' => null], ['id' => 'noe', 'name' => 'Noé', 'email' => 'noe@firm.example', 'manager' => false, 'suspended' => false, 'since' => 1, 'sent' => null]];
$say = fn(array $done = []) => json_encode(['name' => 'Cabinet M', 'seats' => 3, 'mail' => true, 'people' => $people, 'done' => (object)$done]);

// ---- what the page writes ----
check('colleagues page: before the agent came, nothing to show', $c->page()['ready'] === false && $c->page()['people'] === []);
check('colleagues page: the agent\'s word is kept, anything else is not', $c->told($say()) && !$c->told('{"people":1,"done":[]}') && !$c->told('no') && $c->page()['ready'] && count($c->page()['people']) === 2 && $c->page()['seats'] === 3);
$bad = [[], ['do' => ['add']], ['do' => 'remove', 'who' => 'noe'], ['do' => 'suspend', 'who' => 'mia'], ['do' => 'suspend', 'who' => 'nora'], ['do' => 'access'], ['do' => 'access', 'who' => ['noe']], ['name' => 'http://x'] + $ann, ['email' => "a@b.example\nx"] + $ann, ['email' => 'nobody'] + $ann, ['name' => ['Ann']] + $ann, ['email' => ['a@b.example']] + $ann];
check('colleagues page: only the requests of the list, for a person of the list who is not a manager', !array_filter($bad, fn($b) => $try(fn() => $c->ask($b)) === '') && JsonFile::read($file) === [], json_encode(array_map(fn($b) => $try(fn() => $c->ask($b)), $bad)));
$c->ask($ann + ['seats' => 99, 'manager' => true, 'client' => 'other']); $c->ask($ann); $r = JsonFile::read($file);
check('colleagues page: a request holds what the agent needs and nothing else; asked twice, written once', count($r) === 1 && array_keys($r[0]) === ['id', 'at', 'do', 'lang', 'name', 'email'] && $r[0]['name'] === 'Ann Lee' && $r[0]['email'] === 'ann@firm.example' && preg_match('/^[0-9a-f]{16}$/', $r[0]['id']) === 1, json_encode($r));
check('colleagues page: it waits until the agent answers, then leaves the file and its answer shows', count($c->page()['waiting']) === 1 && $c->told($say([$r[0]['id'] => 'ok'])) && JsonFile::read($file) === [] && $c->page()['waiting'] === [] && $c->page()['last']['answer'] === 'ok' && $c->page()['last']['name'] === 'Ann Lee');
for ($i = 0; $i < 20; $i++) $c->ask(['email' => "p$i@firm.example"] + $ann);
check('colleagues page: not without end', str_contains($try(fn() => $c->ask(['email' => 'one@firm.example'] + $ann)), 'still waiting'));
unlink($file);

// ---- 1.257.0: what the manager decides for the firm ----
$hk = getenv('TALIXIO_SECRET_KEY'); putenv('TALIXIO_SECRET_KEY'); $noKey = getenv('TALIXIO_SECRET_KEY_FILE'); putenv("TALIXIO_SECRET_KEY_FILE=$d/none"); Secrets::reset();
$law = ['do' => 'law', 'value' => ['id' => 'piste-id', 'secret' => 'piste-secret-1']];
check('colleagues house: a server that cannot seal a secret writes none', str_contains($try(fn() => $c->ask($law)), 'cannot keep a key') && !str_contains((string)@file_get_contents($file), 'piste-secret-1'));
putenv('TALIXIO_SECRET_KEY=' . ($key = bin2hex(random_bytes(32)))); Secrets::reset();
$badHouse = [['do' => 'rules'], ['do' => 'rules', 'value' => ['root' => true]], ['do' => 'rules', 'value' => ['ai' => 'yes']], ['do' => 'law', 'value' => ['id' => 'x', 'secret' => '']], ['do' => 'law', 'value' => ['id' => "a\nb", 'secret' => 's']],
    ['do' => 'ai', 'value' => ['provider' => 'nobody', 'key' => 'k']], ['do' => 'ai', 'value' => ['provider' => 'mistral', 'key' => '']], ['do' => 'ai', 'value' => ['provider' => 'infomaniak', 'key' => 'k', 'url' => 'http://10.0.0.1/']]];
check('colleagues house: an unknown rule, a missing key, an address that is not https: refused, nothing written', !array_filter($badHouse, fn($b) => $try(fn() => $c->ask($b)) === '') && JsonFile::read($file) === []);
$c->ask(['do' => 'rules', 'value' => ['sharing' => true, 'connectors' => ['My CRM'], 'guests' => false], 'who' => 'noe']); $c->ask($law); [$r1, $r2] = JsonFile::read($file);
check('colleagues house: the rules as the server reads them', array_diff_key($r1, ['id' => 0, 'at' => 0]) === ['do' => 'rules', 'lang' => 'en', 'value' => ['connectors' => ['my_crm'], 'sharing' => true]], json_encode($r1));
check('colleagues house: a secret waits sealed, for the server alone, and never comes back to the page', !str_contains((string)file_get_contents($file), 'piste-secret-1') && Secrets::openWith($r2['value']['secret'], $key) === 'piste-secret-1'
    && Secrets::openWith($r2['value']['secret'], bin2hex(random_bytes(32))) !== 'piste-secret-1' && !str_contains(json_encode($c->page()), 'secret'), json_encode($c->page()));
unlink($file); putenv('TALIXIO_SECRET_KEY' . ($hk === false ? '' : "=$hk")); putenv('TALIXIO_SECRET_KEY_FILE' . ($noKey === false ? '' : "=$noKey")); Secrets::reset();

// ---- through the web: the sign-in code each time ----
check('colleagues api: not without a session', $api('/api/colleagues')[0] === 401 && $api('/api/colleagues', $ann)[0] === 401);
$api('/api/login', ['password' => $pw]);
$st = $api('/api/status')[1];
check('colleagues api: the status opens the page, the theme names it, and the profession has a word for it', $st['colleagues'] === true && $app->theme()->organisation() === 'Cabinet M' && ((array)$st['trade']['words'])['fr']['My organisation'] === 'Mon cabinet');
$r = $api('/api/colleagues', $ann);
check('colleagues api: without two-step sign-in nothing is asked', $r[0] === 403 && $api('/api/colleagues')[1]['code'] === '' && !file_exists($file), json_encode($r));
$secret = Auth::newSecret(); Settings::setTotp($d, $secret);
// the code of the step before leaves this step's for what follows; it dies when the step turns, so not in its last seconds
if (($left = 30 - time() % 30) < 5) sleep($left);
$api('/api/login', ['password' => $pw, 'code' => Auth::totp($secret, intdiv(time(), 30) - 1)]);
$codes = [$api('/api/colleagues', $ann)[0], $api('/api/colleagues', ['code' => '000000'] + $ann)[0], $api('/api/colleagues', ['do' => 'remove', 'who' => 'noe', 'code' => Auth::totp($secret, intdiv(time(), 30))])[0]];
check('colleagues api: no code, a wrong code, an unknown request: refused, nothing written', $codes === [403, 403, 400] && !file_exists($file), json_encode($codes));
$code = Auth::totp($secret, intdiv(time(), 30)); $r = $api('/api/colleagues', ['code' => $code] + $ann); $again = $api('/api/colleagues', ['do' => 'suspend', 'who' => 'noe', 'code' => $code]);
check('colleagues api: with the code it is written; the same code does not serve twice', $r[0] === 200 && count($r[1]['waiting']) === 1 && $again[0] === 403 && count(JsonFile::read($file)) === 1, json_encode([$r, $again]));
for ($i = 0; $i < 6; $i++) $api('/api/colleagues', ['do' => 'suspend', 'who' => 'noe', 'code' => '11111' . $i]);
check('colleagues api: guessing codes locks, as at sign-in', $api('/api/colleagues', ['do' => 'suspend', 'who' => 'noe', 'code' => '222222'])[0] === 429);

// ---- the access link ----
$page = function (string $path, ?array $form = null, array $headers = []) use ($port): array {
    $ch = curl_init("http://127.0.0.1:$port$path");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => ['Accept-Language: fr', ...$headers]] + ($form !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($form)] : []));
    $b = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); return [$code, $b];
};
$w = new Welcome($app); $tok = str_repeat('Ab-_x', 8) . 'Zzz'; $h = hash('sha256', $tok); $at = Welcome::PATH . $tok; $new = 'my-very-own-password'; $ok = ['password' => $new, 'again' => $new];
check('access link: a bad hash, an ended or endless one is not opened', !$w->open('x', time() + 60, true) && !$w->open($h, time() - 1, true) && !$w->open($h, time() + 30 * 86400, true) && $page($at)[0] === 404);
$seen = fn() => (int)$app->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn(); $n0 = $seen();
$w->open($h, time() + 3600, true); $n1 = $seen(); $w->open($h, time() + 3600, false); $n2 = $seen();
check('access link: someone already there is told that one was asked for', $n1 === $n0 && $n2 === $n0 + 1, "$n0 $n1 $n2");
[$g, $b] = $page($at); $page($at);
check('access link: opening it uses nothing and leaks nothing', $g === 200 && str_contains($b, 'Referrer-Policy: no-referrer') && str_contains($b, 'no-store') && str_contains($b, 'Choisissez votre mot de passe') && !str_contains((string)json_encode($app->store->q('SELECT * FROM kv')->fetchAll()), $tok));
$auth = new Auth($app);
$no = [$page($at, ['password' => 'short', 'again' => 'short'])[0], $page($at, ['password' => $new, 'again' => 'another-long-one'])[0], $page($at, ['password' => [$new], 'again' => [$new]])[0], $page($at, $ok, ['Sec-Fetch-Site: cross-site'])[0], $page(Welcome::PATH . strrev($tok), $ok)[0], $page(Welcome::PATH . '../api/status')[0], $page($at, $ok, ['X-HTTP-Method-Override: PUT'])[0] === 303 ? 0 : 1];
check('access link: too short, not the same, not a text, from another site, another link: refused', array_slice($no, 0, 5) === [400, 400, 400, 403, 404], json_encode($no));
$app2 = App::fromEnv();
check('access link: used once, it sets the password, keeps the sign-in code and signs the devices out', (new Auth($app2))->checkPassword($new) && (new Auth($app2))->totpEnabled() && $page($at, $ok)[0] === 404 && $page($at)[0] === 404 && $api('/api/status')[0] === 401);
$w->open($h, time() + 3600, true); $app->store->set('access_link', "$h|" . (time() - 1) . '|new');
check('access link: ended, it opens nothing', $page($at, $ok)[0] === 404);
$ch = curl_init("http://127.0.0.1:$port$at"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => 'DELETE']); curl_exec($ch);
check('access link: any other method is refused', curl_getinfo($ch, CURLINFO_HTTP_CODE) === 405);

// ---- the command line the agent uses, and an assistant that is not a manager's ----
$cli = function (string ...$a) use ($d): int { $p = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/bin/talixio', ...$a], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $x, null, ['TALIXIO_DATA_DIR' => $d] + getenv()); return proc_close($p); };
check('colleagues cli: the agent\'s two commands', $cli('colleagues', $say()) === 0 && $cli('colleagues', '{}') === 1 && $cli('access-link', $h, (string)(time() + 60), 'new') === 0 && $cli('access-link', 'x') === 1 && $page($at)[0] === 200);
putenv('TALIXIO_COLLEAGUES'); $d2 = test_dir('colleagues2');
$plain = web_app($d2, ['TALIXIO_WEB_PASSWORD' => $pw, 'TALIXIO_DATA_DIR' => $d2]); $plain('/api/login', ['password' => $pw]);
check('colleagues: any other assistant has no such page', $plain('/api/colleagues')['_code'] === 404 && $plain('/api/colleagues', $ann)['_code'] === 404 && $plain('/api/status')['colleagues'] === false);
foreach ($old as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
