<?php
declare(strict_types=1);
// 1.258.0: on a Docker server Talia could never be downloaded (the builds were fetched on a server set up by install.sh
// only). The page offers the button from the start; the first press takes the file, signs the Android app and serves it.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, TaliaApp, TaliaGet};

$at = fn(array $env) => with_env($env, fn() => App::fromEnv()->taliaApp()->buildUrl());
$d = test_dir('talia-get-url');
check('talia get: a Docker server fetches the project\'s builds by itself', $at(['TALIXIO_DATA_DIR' => $d, 'TALIXIO_MANAGED' => '1', 'TALIXIO_TALIA_BUILD' => '']) === TaliaApp::BUILD);
check('talia get: « off » still stops it there', $at(['TALIXIO_DATA_DIR' => $d, 'TALIXIO_MANAGED' => '1', 'TALIXIO_TALIA_BUILD' => 'off']) === '');

$fake = test_dir('talia-get-fake');
$z = new ZipArchive(); $z->open("$fake/talia-unsigned.apk", ZipArchive::CREATE); $z->addFromString('AndroidManifest.xml', 'm'); $z->addFromString('classes.dex', 'dex'); $z->close();
file_put_contents("$fake/talia-pc.exe", 'MZ program');
$publish = function (string $v) use ($fake) {
    file_put_contents("$fake/talia-unsigned.json", json_encode(['version' => $v, 'sha256' => hash_file('sha256', "$fake/talia-unsigned.apk"), 'apk' => 'talia-unsigned.apk']));
    file_put_contents("$fake/talia-pc.json", json_encode(['version' => $v, 'sha256' => hash_file('sha256', "$fake/talia-pc.exe"), 'exe' => 'talia-pc.exe']));
};
file_put_contents("$fake/router.php", <<<'PHP'
<?php
$f = __DIR__ . '/' . basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
file_put_contents(__DIR__ . '/hits.txt', basename($f) . "\n", FILE_APPEND);
if (!is_file($f)) { http_response_code(404); return; }
readfile($f);
PHP);
$fport = free_port();
$fp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$fport", "$fake/router.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
register_shutdown_function(function () use ($fp) { proc_terminate($fp); proc_close($fp); });
wait_port($fport);
$hits = fn(): string => (string)@file_get_contents("$fake/hits.txt");

$w = test_dir('talia-get');
$env = ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123', 'TALIXIO_MANAGED' => '1', 'TALIXIO_TALIA_BUILD' => "http://127.0.0.1:$fport/x/talia-build/talia-unsigned.json"];
$web = web_app($w, $env);
check('talia get: nothing is offered or taken without signing in', $web('/api/talia/app', null, 'other')['_code'] === 401 && $web('/api/talia/app', [], 'other')['_code'] === 401);
$web('/api/login', ['password' => 'a-long-password-123']);
$g = $web('/api/talia/app');
check('talia get: looking at the page takes nothing, and says it can be', $g['available'] === false && $g['can'] === true && !isset($g['why']) && $hits() === '', $g['_raw']);
$r = $web('/api/talia/app', []);
check('talia get: a build that is not there is told, and nothing is served', $r['_code'] === 502 && str_contains((string)$r['error'], '404') && $web('/api/talia/app.apk')['_code'] === 404, $r['_raw']);
$publish('1.258.0');
$r = $web('/api/talia/app', []);
$apk = $web('/api/talia/app.apk');
file_put_contents("$w/got.apk", $apk['_raw']); $z = new ZipArchive(); $z->open("$w/got.apk");
check('talia get: the first press takes the Android app, signed, at once after a failure', $r['_code'] === 200 && $r['version'] === '1.258.0' && $z->locateName('META-INF/TALIA.RSA') !== false
    && $apk['_headers']['content-type'] === 'application/vnd.android.package-archive', $r['_raw']);
$z->close();
$n = $hits();
check('talia get: pressed again, the file served is given, nothing fetched', $web('/api/talia/app', [])['version'] === '1.258.0' && $hits() === $n);
check('talia get: the PC\'s program the same way', $web('/api/talia/pc')['can'] === true && $web('/api/talia/pc', [])['version'] === '1.258.0' && str_starts_with($web('/api/talia/pc.exe')['_raw'], "MZ program\nTALIXIO-ADDRESS http"));

// the worker: on a shared server, only what was downloaded once
$other = test_dir('talia-get-worker');
$follow = fn(array $e) => with_env($env + $e, function () { $a = App::fromEnv(); $a->taliaGet()->follow(); return [$a->taliaApp()->info()['version'], $a->taliaPc()->info()['version']]; });
file_put_contents("$fake/hits.txt", '');
check('talia get: an assistant that never asked for Talia fetches nothing in the background', $follow(['TALIXIO_DATA_DIR' => $other]) === [null, null] && $hits() === '', $hits());
$publish('1.259.0');
with_env($env + ['TALIXIO_DATA_DIR' => $w], function () { $s = App::fromEnv()->store; $s->set('talia.build.checked', '0'); $s->set('talia.pc.checked', '0'); });
check('talia get: one that did follows the new versions', $follow(['TALIXIO_DATA_DIR' => $w]) === ['1.259.0', '1.259.0']);
check('talia get: a server of one person has them ready beforehand', with_env(['TALIXIO_MANAGED' => '', 'TALIXIO_DATA_DIR' => $other] + $env, function () { $a = App::fromEnv(); $a->taliaGet()->follow(); return $a->taliaApp()->info()['version']; }) === '1.259.0');
$off = with_env(['TALIXIO_TALIA_BUILD' => 'off', 'TALIXIO_DATA_DIR' => $d] + $env, function () { $t = App::fromEnv()->taliaGet(); try { $t->take('pc'); } catch (RuntimeException $e) { return [$t->offer('pc'), $e->getMessage()]; } return null; });
check('talia get: off, no button, and why', $off !== null && $off[0]['can'] === false && str_contains($off[0]['why'], 'does not fetch') && $off[1] === $off[0]['why'], json_encode($off));
$bad = null; try { with_env(['TALIXIO_DATA_DIR' => $d], fn() => App::fromEnv()->taliaGet()->offer('wake')); } catch (InvalidArgumentException $e) { $bad = $e->getMessage(); }
check('talia get: nothing else is offered', $bad === 'unknown download');
