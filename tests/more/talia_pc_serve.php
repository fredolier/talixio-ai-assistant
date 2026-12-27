<?php
declare(strict_types=1);
// 1.219.0: talia-pc.exe served by the assistant like the Android app (Fred could not find where to get Talia): taken
// from the pre-release « talia-pc » beside the app's build, checked (sha256, a Windows program), and why it is missing.
require_once __DIR__ . '/../helpers.php';
use Talixio\App;

$fake = test_dir('talia-pc-fake');
@mkdir("$fake/talia-pc");
$publish = function (string $exe, string $v, ?string $sha = null) use ($fake) {
    file_put_contents("$fake/talia-pc/talia-pc.exe", $exe);
    file_put_contents("$fake/talia-pc/talia-pc.json", json_encode(['version' => $v, 'sha256' => $sha ?? hash('sha256', $exe), 'exe' => 'talia-pc.exe']));
};
file_put_contents("$fake/router.php", <<<'PHP'
<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$f = __DIR__ . '/talia-pc/' . basename($p);
if (!str_contains($p, '/talia-pc/') || !is_file($f)) { http_response_code(404); return; }
header('Content-Type: application/octet-stream'); readfile($f);
PHP);
$fport = free_port();
$fp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$fport", "$fake/router.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
register_shutdown_function(function () use ($fp) { proc_terminate($fp); proc_close($fp); });
wait_port($fport);

$w = test_dir('talia-pc-serve');
$saved = ['TALIXIO_DATA_DIR' => getenv('TALIXIO_DATA_DIR'), 'TALIXIO_TALIA_BUILD' => getenv('TALIXIO_TALIA_BUILD')];
putenv("TALIXIO_DATA_DIR=$w"); putenv("TALIXIO_TALIA_BUILD=http://127.0.0.1:$fport/x/talia-build/talia-unsigned.json");
$app = App::fromEnv();
$tp = $app->taliaPc();
check('talia pc serve: looked for beside the app\'s build, in the release talia-pc', $tp->url() === "http://127.0.0.1:$fport/x/talia-pc/talia-pc.json", $tp->url());
$r = $tp->refresh();
check('talia pc serve: nothing published yet: why is said', $r['state'] === 'error' && str_contains($r['error'], '404'), json_encode($r));
$exe = 'MZ' . str_repeat("\x90", 500);
$publish($exe, '1.219.0');
$r = $tp->refresh(true);
check('talia pc serve: the program taken, checked and served', $r['state'] === 'updated' && $tp->info()['version'] === '1.219.0' && file_get_contents($tp->path()) === $exe, json_encode($r));
check('talia pc serve: the same version again is current', $tp->refresh(true)['state'] === 'current');
$publish('MZ' . str_repeat('x', 100), '1.220.0', str_repeat('0', 64));
check('talia pc serve: a file that does not match its sha256 is refused, the served one kept', $tp->refresh(true)['state'] === 'error' && file_get_contents($tp->path()) === $exe);
$publish('<html>not a program</html>', '1.220.0');
$r = $tp->refresh(true);
check('talia pc serve: anything but a Windows program is refused', $r['state'] === 'error' && str_contains($r['error'], 'Windows'), json_encode($r));
$app->mainCfg->taliaBuild = 'off';
check('talia pc serve: off, nothing is taken', $app->taliaPc()->refresh(true)['state'] === 'off');
foreach ($saved as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");

// over the web: offered with its version, downloaded signed in only
$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123', 'TALIXIO_TALIA_BUILD' => 'off']);
$web('/api/login', ['password' => 'a-long-password-123']);
$g = $web('/api/talia/pc');
check('talia pc serve: /api/talia/pc gives the version', ($g['available'] ?? false) === true && $g['version'] === '1.219.0', substr($g['_raw'], 0, 200));
$d = $web('/api/talia/pc.exe');
check('talia pc serve: talia-pc.exe downloads as an attachment', $d['_code'] === 200 && str_starts_with($d['_raw'], $exe) && str_contains($d['_headers']['content-disposition'] ?? '', 'talia-pc.exe'));
// 1.309.0: the program downloaded carries this assistant's address, so nothing is typed on the PC
$base = 'http://127.0.0.1:' . $web('/api/status')['_port'];
$d = $web('/api/talia/pc.exe');
check('talia pc serve: the program ends with this assistant\'s address, once', $d['_raw'] === $exe . "\nTALIXIO-ADDRESS $base\n" && $d['_raw'] === $web('/api/talia/pc.exe')['_raw'], substr($d['_raw'], -80));
$py = (string)file_get_contents(dirname(__DIR__, 2) . '/desktop/talia_pc.py');
check('talia pc serve: the program looks for the mark the server writes', str_contains($py, 'ADDRESS_MARK = b' . json_encode(Talixio\TaliaPc::MARK)));
with_env(['TALIXIO_DATA_DIR' => $w], function () use ($exe) {
    $a = App::fromEnv(); $a->store->set('public_url', 'https://moved.example.com'); $a->taliaPc()->download();
    check('talia pc serve: the assistant moved: the new address replaces the old one', file_get_contents($a->taliaPc()->path()) === $exe . "\nTALIXIO-ADDRESS https://moved.example.com\n" && $a->taliaPc()->info()['version'] === '1.219.0');
});
check('talia pc serve: not without signing in', $web('/api/talia/pc.exe', null, 'other')['_code'] === 401);
$a = $web('/api/talia/app');
check('talia pc serve: the Android app, missing, says why', ($a['available'] ?? true) === false && str_contains((string)($a['why'] ?? ''), 'does not fetch'), substr($a['_raw'], 0, 300));
