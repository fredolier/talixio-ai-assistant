<?php
declare(strict_types=1);
// 1.254.0: a client's own address on a server it shares (clients.<slug>.domain, docs/design/client-offers.md): its people are there
// and nowhere else, the others are not, and neither is the admin page. What the agent does with Docker: tests/more/fleet.php.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Auth, Fleet, FleetDeployment, Links};

$d = test_dir('fleet_address');
$state = ['settings' => ['domain' => 'team.example.com', 'collabora' => true], 'image' => ['current' => 'x'], 'sso_key' => 'k',
    'clients' => ['firm-a' => ['name' => 'Firm {A} `&` Co', 'seats' => 3, 'domain' => 'a.example.com'], 'firm-b' => ['name' => 'Firm B', 'seats' => 2, 'domain' => 'own-name.example'], 'firm-c' => ['name' => 'Firm C', 'seats' => 2]],
    'instances' => array_map(fn($i) => $i + ['email' => '', 'memory_mb' => 1024, 'cpus' => 1, 'created' => 1], ['ada' => ['name' => 'Ada', 'client' => 'firm-a', 'links' => ['zoe']], 'bob' => ['name' => 'Bob', 'client' => 'firm-b', 'suspended' => true],
        'cid' => ['name' => 'Cid', 'client' => 'firm-c'], 'zoe' => ['name' => 'Zoe', 'links' => ['ada']]])];
$fleet = function (array $s) use ($d): Fleet { static $n = 0; $dir = "$d/st" . ++$n; mkdir($dir); file_put_contents("$dir/fleet.json", json_encode($s)); return new Fleet($dir, "$d/no-docker"); };
$f = $fleet($state); $env = fn(Fleet $f, string $id): array => $f->spec($id, $f->state())['Env'];
/** The site of one host in the Caddyfile. */
$site = fn(string $caddy, string $host): string => preg_match('/^' . preg_quote($host, '/') . ' \{\n(.*?)^\}/ms', $caddy, $m) ? $m[1] : '';

check('address: each at their firm\'s, the others at the server\'s', [$f->url('ada'), $f->url('bob'), $f->url('cid'), $f->url('zoe')]
    === ['https://a.example.com/ada/', 'https://own-name.example/bob/', 'https://team.example.com/cid/', 'https://team.example.com/zoe/']);
$c = $f->caddyfile(); $main = $site($c, 'team.example.com'); $a = $site($c, 'a.example.com'); $b = $site($c, 'own-name.example');
check('address: a firm\'s host has its people, not the others nor the admin page', str_contains($a, 'handle @ada {') && !preg_match('/@bob|@cid|@zoe|admin/', $a) && str_contains($b, 'handle @bob {') && !preg_match('/@ada|admin/', $b), $c);
check('address: suspended there too', str_contains($b, 'This access is suspended') && !str_contains($b, 'talixio-bob:'));
check('address: at the server\'s own, they are no more; the admin page and the others stay', !preg_match('/handle @(ada|bob) /', $main) && str_contains($main, 'handle @cid {') && str_contains($main, 'handle @zoe {') && str_contains($main, 'talixio-admin'), $main);
check('address: only the files Collabora opens with their token still pass there', str_contains($main, "@ada-office path /ada/wopi/*\n") && !str_contains($a, 'office path') && str_contains($a, 'handle /collabora/*'));
check('address: its first page carries the firm\'s name, as a text Caddy cannot take for its own', str_contains($a, '<h1>Firm A &amp; Co</h1>') && substr_count($a, '`') === substr_count($main, '`') && !str_contains($main, 'Firm'), $a);
$own = $state; unset($own['instances']['zoe']); $mix = $own; unset($mix['instances']['cid']);
check('address: a server of one client carries its name on its first page, no other does', str_contains($site($fleet($own)->caddyfile(), 'team.example.com'), '<h1>Firm C</h1>') && str_contains($site($fleet($mix)->caddyfile(), 'team.example.com'), '<h1>Talixio</h1>') && str_contains($main, '<h1>Talixio</h1>'));
$e = $env($f, 'ada'); $links = json_decode(substr((string)current(preg_grep('/^TALIXIO_LINKS=/', $env($f, 'zoe'))), 14), true);
check('address: documents are opened from there, and read through the server\'s own name', in_array('TALIXIO_COLLABORA_URL=https://a.example.com/collabora', $e, true) && in_array('TALIXIO_COLLABORA_WOPI_URL=https://team.example.com/ada', $e, true)
    && in_array('TALIXIO_COLLABORA_URL=https://team.example.com/collabora', $env($f, 'cid'), true) && !preg_grep('/WOPI/', $env($f, 'cid')), json_encode($e));
check('address: a linked assistant finds them there', $links[0]['url'] === 'https://a.example.com/ada/', json_encode($links));
putenv('TALIXIO_BEHIND_PROXY=1'); $p = $f->caddyfile(); $e = $env($f, 'ada'); putenv('TALIXIO_BEHIND_PROXY');
check('address: behind another proxy, plain HTTP for that host alone', str_contains($site($p, 'http://a.example.com'), 'handle @ada {') && !preg_match('/handle @ada /', $site($p, ':80')) && in_array('TALIXIO_COLLABORA_WOPI_URL=http://team.example.com/ada', $e, true), $p);
$sub = $state; $sub['settings']['mode'] = 'subdomain'; $s = $fleet($sub); $c = $s->caddyfile();
check('address: beside one name per person, the firm keeps a path under its own', $s->url('zoe') === 'https://zoe.team.example.com/' && $s->url('ada') === 'https://a.example.com/ada/' && in_array('TALIXIO_BASE_PATH=ada', $env($s, 'ada'), true) && in_array('TALIXIO_BASE_PATH=', $env($s, 'zoe'), true)
    && !str_contains($c, '@ada host') && str_contains($site($c, 'a.example.com'), 'handle @ada {'), $c);

// ---- the file ----
$throws = function (callable $x): string { try { $x(); return ''; } catch (\InvalidArgumentException $e) { return $e->getMessage(); } };
$client = fn(array $c, string $id = 'eve') => ['clients' => ['firm-e' => $c + ['people' => [$id => ['email' => 'eve@firm.example']]]]];
$ok = FleetDeployment::check($client(['domain' => ' E.Example.com', 'welcome' => 'fr']));
check('address: read from the file, in lower case', $ok['clients']['firm-e']['domain'] === 'e.example.com' && $ok['people']['firm-e']['eve']['welcome'] === 'fr');
$bad = [['domain' => 'nodot'], ['domain' => "e.example.com\n"], ['domain' => 'e.example.com {'], ['domain' => 'https://e.example.com'], ['domain' => '*.example.com'], ['domain' => 'e.example.com/x'], ['domain' => ['e.example.com']], ['welcome' => 'de'], ['welcome' => true]];
check('address: anything but a host name, or a language, stops the file', !array_filter($bad, fn($b) => $throws(fn() => FleetDeployment::check($client($b))) === ''));
check('address: nobody is welcomed without an address to write to', str_contains($throws(fn() => FleetDeployment::check(['clients' => ['firm-e' => ['welcome' => 'fr', 'people' => ['eve' => []]]]])), 'eve.email'));
$try = fn(array $c, ?Fleet $on = null) => $throws(fn() => (new FleetDeployment($on ?? $f))->run($client($c), false, fn() => null));
check('address: not another client\'s, nor the server\'s', str_contains($try(['domain' => 'a.example.com']), 'client "firm-e"') && str_contains($try(['domain' => 'team.example.com']), 'the server itself')
    && str_contains($try(['domain' => 'x.team.example.com'], $s), 'its people') && $try(['domain' => 'x.team.example.com']) === '', $try(['domain' => 'a.example.com']));
// the admin page, or a tool, comes by Fleet itself: two sites of one name in the Caddyfile and Caddy never starts again
$before = $f->state(); $said = [$throws(fn() => $f->setSettings(['domain' => 'A.example.com'])), $throws(fn() => $f->setSettings(['domain' => 'example.com', 'mode' => 'subdomain'])), $throws(fn() => $f->setSettings([], ['firm-c' => ['domain' => 'own-name.example']]))];
check('address: the server\'s settings cannot take a firm\'s either, nor a firm another\'s, and nothing is written', str_contains($said[0], 'client "firm-a"') && str_contains($said[1], 'its people') && str_contains($said[2], 'client "firm-c"') && $f->state() === $before, json_encode($said));
$g = $fleet($state); $g->setSettings(['domain' => 'a.example.com'], ['firm-a' => ['domain' => 'team.example.com'] + $state['clients']['firm-a']]);
check('address: one file can exchange two of them', $g->url('ada') === 'https://team.example.com/ada/' && $g->url('zoe') === 'https://a.example.com/zoe/' && substr_count($g->caddyfile(), "\na.example.com {") === 1);
$r = (new FleetDeployment($f))->run($client(['domain' => 'e.example.com']), false, fn() => null);
check('address: a trial run says the address each would have', $r['created'][0]['url'] === 'https://e.example.com/eve/' && in_array('firm-e: domain "e.example.com"', $r['changes'], true), json_encode($r));

// ---- the name: in a firm the assistant is not called after the person ----
check('name: of the person for someone on their own, the account\'s only in a firm', in_array('TALIXIO_INSTANCE_NAME=Zoe', $env($f, 'zoe'), true) && in_array('TALIXIO_PERSON_NAME=Ada', $env($f, 'ada'), true) && !preg_grep('/^TALIXIO_INSTANCE_NAME/', $env($f, 'ada')));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PERSON_NAME=Ada'); putenv('TALIXIO_NOTIFY=none'); $app = \Talixio\App::fromEnv();
check('name: the account says who it is, the assistant keeps its own', (new Links($app))->current()['name'] === 'Ada' && $app->cfg->name === 'Talixio');
putenv('TALIXIO_PERSON_NAME'); putenv('TALIXIO_DATA_DIR'); putenv('TALIXIO_NOTIFY');

// ---- neighbours under one domain are the same site for a browser: neither its cookies nor its forms may cross ----
mkdir("$d/web"); $web = web_app("$d/web", ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$r = $web('/api/login', ['password' => 'a-long-password-123']); $set = implode("\n", (array)($r['_headers']['set-cookie'] ?? []));
check('neighbours: the sign-in cookie stays on its own host', $r['_code'] === 200 && $set !== '' && !preg_match('/domain=/i', $set) && preg_match('/samesite=(lax|strict)/i', $set) === 1, $set);
$_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-site'; $near = Auth::fromOtherSite(); $_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin'; $own = Auth::fromOtherSite(); unset($_SERVER['HTTP_SEC_FETCH_SITE']);
check('neighbours: a form sent by another firm\'s address is refused', $near && !$own);
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
