<?php
declare(strict_types=1);
// 1.133.0: the owner has no key to make. The repository's CI puts the app unsigned on the pre-release « talia-build »;
// the assistant's server takes it, checks it against its description, signs it with its own key (made once, kept in the
// data folder) and serves it; the next version is signed with the same key, so Android installs it over the first. An APK
// put in place with the owner's own key is never replaced.
require_once __DIR__ . '/../helpers.php';
use Talixio\{ApkSigner, App, TaliaApp};

$fake = test_dir('talia-build-fake');
$mk = function (string $dir, string $v) {
    $z = new ZipArchive(); $z->open("$dir/talia-unsigned.apk", ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('AndroidManifest.xml', "manifest $v"); $z->addFromString('classes.dex', str_repeat('dex', 500)); $z->addFromString('resources.arsc', str_repeat('r', 900));
    $z->setCompressionName('resources.arsc', ZipArchive::CM_STORE); $z->close();
    file_put_contents("$dir/talia-unsigned.json", json_encode(['version' => $v, 'sha256' => hash_file('sha256', "$dir/talia-unsigned.apk"), 'apk' => 'talia-unsigned.apk']));
};
$mk($fake, '1.133.0');
file_put_contents("$fake/router.php", <<<'PHP'
<?php
$p = basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
file_put_contents(__DIR__ . '/hits.txt', "$p\n", FILE_APPEND);
if ($p === 'moved.json') { header('Location: /dl/talia-unsigned.json'); http_response_code(302); return; }
$f = __DIR__ . '/' . $p;
if (!is_file($f)) { http_response_code(404); return; }
header('Content-Type: application/octet-stream'); readfile($f);
PHP);
$fport = free_port();
$fp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$fport", "$fake/router.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
register_shutdown_function(function () use ($fp) { proc_terminate($fp); proc_close($fp); });
wait_port($fport);

$w = test_dir('talia-apk-server');
$saved = ['TALIXIO_DATA_DIR' => getenv('TALIXIO_DATA_DIR'), 'TALIXIO_TALIA_BUILD' => getenv('TALIXIO_TALIA_BUILD')];
putenv("TALIXIO_DATA_DIR=$w"); putenv("TALIXIO_TALIA_BUILD=http://127.0.0.1:$fport/dl/moved.json");
$app = App::fromEnv();
$ta = $app->taliaApp();
$r = $ta->refresh();
$i = $ta->info();
check('talia apk server: the build is taken (a redirect followed), signed here and served', $r['state'] === 'updated' && $i['available'] && $i['version'] === '1.133.0', json_encode($r));
$z = new ZipArchive(); $z->open($ta->path());
check('talia apk server: the signature is in the APK, first, and resources.arsc stays stored', $z->getNameIndex(0) === 'META-INF/MANIFEST.MF' && $z->locateName('META-INF/TALIA.RSA') !== false
    && $z->statName('resources.arsc')['comp_method'] === ZipArchive::CM_STORE);
$z->close();
$key = "$w/android/talia-key.pem";
check('talia apk server: the key was made here, readable by this server only', is_file($key) && (fileperms($key) & 0077) === 0);
$fp1 = $ta->signer()->fingerprint();
if (trim((string)shell_exec('command -v jarsigner 2>/dev/null')) !== '') {
    exec('jarsigner -verify ' . escapeshellarg($ta->path()) . ' 2>&1', $o, $code);
    check('talia apk server: a JAR verifier accepts the signature', $code === 0 && str_contains(implode("\n", $o), 'jar verified'), implode("\n", array_slice($o, -5)));
} else { echo "skip jarsigner: not installed\n"; $GLOBALS['skips']++; }

// 1.265.0: the app carries this assistant's address, so nothing is typed on the phone; signed again when it changes
$in = function () use ($ta): array { $z = new ZipArchive(); $z->open($ta->path()); $r = [$z->getFromName(ApkSigner::ADDRESS), $z->getFromName('META-INF/MANIFEST.MF')]; $z->close(); return $r; };
check('talia apk server: no address known yet: none in the app, and it is served as it is', $in()[0] === false && $ta->download() === $ta->path() && $in()[0] === false);
$app->store->set('public_url', 'http://192.0.2.1'); $ta->download();
check('talia apk server: an address without https, which the app refuses, is not written', $in()[0] === false);
foreach (['https://assistant.example.com/me', 'https://moved.example.com'] as $address) {
    $app->store->set('public_url', $address); $ta->download(); [$got, $mf] = $in();
    check("talia apk server: downloaded from $address, the app carries it, signed", $got === $address && str_contains($mf, "Name: assets/assistant.txt\r\nSHA-256-Digest: " . base64_encode(hash('sha256', $address, true)))
        && $ta->info()['sha256'] === hash_file('sha256', $ta->path()) && $ta->signer()->fingerprint() === $fp1);
}
$was = $ta->info()['sha256']; $ta->download();
check('talia apk server: the same address: not signed again', $ta->info()['sha256'] === $was);
if (trim((string)shell_exec('command -v jarsigner 2>/dev/null')) !== '') {
    exec('jarsigner -verify ' . escapeshellarg($ta->path()) . ' 2>&1', $o2, $code);
    check('talia apk server: with the address, a JAR verifier still accepts it', $code === 0 && str_contains(implode("\n", $o2), 'jar verified'), implode("\n", array_slice($o2, -5)));
}

check('talia apk server: looked at again later, not at once', $ta->refresh()['state'] === 'later');
check('talia apk server: the same version is current', $ta->refresh(true)['state'] === 'current');
$mk($fake, '1.134.0');
$r2 = $ta->refresh(true);
check('talia apk server: the next version, signed with the same key', $r2['state'] === 'updated' && $ta->info()['version'] === '1.134.0' && $ta->signer()->fingerprint() === $fp1);
file_put_contents("$fake/talia-unsigned.json", json_encode(['version' => '1.135.0', 'sha256' => str_repeat('0', 64), 'apk' => 'talia-unsigned.apk']));
$r3 = $ta->refresh(true);
check('talia apk server: an APK that does not match its description is not served', $r3['state'] === 'error' && str_contains($r3['error'], 'sha256') && $ta->info()['version'] === '1.134.0');
file_put_contents("$fake/talia-unsigned.json", json_encode(['version' => '1.135.0', 'sha256' => hash_file('sha256', "$fake/talia-unsigned.apk"), 'apk' => '../../etc/passwd']));
$r4 = $ta->refresh(true);
check('talia apk server: the APK\'s name cannot leave the build\'s folder', $r4['state'] === 'error' && !str_contains((string)@file_get_contents("$fake/hits.txt"), 'passwd'));

// an APK the owner signed with their own key: never replaced
$own = sys_get_temp_dir() . '/talia-own-' . getmypid() . '.apk';
$z = new ZipArchive(); $z->open($own, ZipArchive::CREATE); $z->addFromString('AndroidManifest.xml', 'own'); $z->close();
$ta->install($own, '1.140.0'); @unlink($own);
$mk($fake, '1.150.0');
$kept = $ta->info()['sha256']; $ta->download(); check('talia apk server: the owner\'s own APK is never signed again', $ta->info()['sha256'] === $kept);
check('talia apk server: the owner\'s own APK is kept', $ta->refresh(true)['state'] === 'owner' && $ta->info()['version'] === '1.140.0');
$app->mainCfg->taliaBuild = 'off';
check('talia apk server: « off » stops it', $ta->refresh(true)['state'] === 'off');
$app->mainCfg->taliaBuild = 'ftp://example.org/x.json';
$app->store->set('talia.build.checked', '0'); @unlink("$w/android/talia.json"); @unlink($ta->path());
check('talia apk server: only https (or this machine)', $ta->refresh(true)['state'] === 'error');
check('talia apk server: not on a server without install.sh nor Docker unless asked', (function () { putenv('TALIXIO_TALIA_BUILD'); return (App::fromEnv())->taliaApp()->refresh(true)['state'] === 'off'; })());

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
