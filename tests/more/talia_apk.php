<?php
declare(strict_types=1);
// 1.125.0 (Talia, J6-3; PRD R297): the signed Android APK served by the assistant. « talixio talia-apk <file> <version> »
// puts it in place (an APK only, a version x.y.z); signed in, the phone gets its version (GET /api/talia/app) and the file
// (GET /api/talia/app.apk); signed out, nothing.
require_once __DIR__ . '/../helpers.php';
use Talixio\App;

$w = test_dir('talia-apk');
$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
putenv("TALIXIO_DATA_DIR=$w"); $app = App::fromEnv();
$ta = $app->taliaApp();
check('talia apk: none at first', $ta->info() === ['available' => false, 'version' => null, 'size' => 0, 'sha256' => null]);
check('talia apk: signed out, the version is not given', $web('/api/talia/app')['_code'] === 401);
$web('/api/login', ['password' => 'a-long-password-123']);
check('talia apk: signed in, none yet: available false, and the file is a 404', $web('/api/talia/app')['available'] === false && $web('/api/talia/app.apk')['_code'] === 404);

$tmp = sys_get_temp_dir() . '/talia-apk-' . getmypid();
@mkdir($tmp);
file_put_contents("$tmp/plain.apk", 'not a zip');
$z = new ZipArchive(); $z->open("$tmp/other.zip", ZipArchive::CREATE); $z->addFromString('readme.txt', 'x'); $z->close();
$z = new ZipArchive(); $z->open("$tmp/talia.apk", ZipArchive::CREATE); $z->addFromString('AndroidManifest.xml', 'binary manifest'); $z->addFromString('classes.dex', 'dex'); $z->close();
$refused = function (string $f, string $v) use ($ta): bool { try { $ta->install($f, $v); return false; } catch (\InvalidArgumentException) { return true; } };
check('talia apk: a file that is no APK is refused', $refused("$tmp/plain.apk", '1.0.0') && $refused("$tmp/other.zip", '1.0.0'));
check('talia apk: a bad version is refused', $refused("$tmp/talia.apk", 'v1') && $refused("$tmp/talia.apk", '1.0'));
$i = $ta->install("$tmp/talia.apk", '1.125.0');
check('talia apk: installed, its version, size and checksum', $i['available'] && $i['version'] === '1.125.0' && $i['size'] === filesize("$tmp/talia.apk") && $i['sha256'] === hash_file('sha256', "$tmp/talia.apk"), json_encode($i));
$r = $web('/api/talia/app');
check('talia apk: the page reads its version', $r['available'] === true && $r['version'] === '1.125.0', $r['_raw']);
$f = $web('/api/talia/app.apk');
$h = $f['_headers'];
check('talia apk: the file is served as an APK attachment', $f['_code'] === 200 && $f['_raw'] === file_get_contents("$tmp/talia.apk")
    && ($h['content-type'] ?? '') === 'application/vnd.android.package-archive' && str_starts_with((string)($h['content-disposition'] ?? ''), 'attachment; filename="talia-1.125.0.apk"'), json_encode($h));
$out = []; exec('TALIXIO_DATA_DIR=' . escapeshellarg($w) . ' php ' . escapeshellarg(dirname(__DIR__, 2) . '/bin/talixio') . ' talia-apk ' . escapeshellarg("$tmp/plain.apk") . ' 1.2.3 2>&1', $out, $code);
check('talia apk: the command refuses a wrong file, with a message', $code === 1 && str_contains(implode("\n", $out), 'not an APK'), implode("\n", $out));
array_map('unlink', glob("$tmp/*")); @rmdir($tmp);
