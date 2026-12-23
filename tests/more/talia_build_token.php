<?php
declare(strict_types=1);
// 1.217.0: the repository may become private. With TALIXIO_TALIA_BUILD_TOKEN, the app's build (and the wake word beside
// it) is read through GitHub's API: the release by its tag, then the file by id, which the API redirects to its storage.
// The token goes to the API's address only: never to the storage the API redirects to, never without the setting.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Settings, TaliaApp};

check('talia build token: a release download address is read through the API', TaliaApp::apiFor('https://github.com/acme/app/releases/download/talia-build/talia-unsigned.json')
    === ['owner' => 'acme', 'repo' => 'app', 'tag' => 'talia-build', 'file' => 'talia-unsigned.json']);
check('talia build token: any other address is not', TaliaApp::apiFor('https://example.org/acme/app/releases/download/t/f.json') === null
    && TaliaApp::apiFor('https://github.com/acme/app/releases/download/../f.json') === null
    && TaliaApp::apiFor('https://github.com/acme/app/raw/main/f.json') === null);

$fake = test_dir('talia-build-api');
$z = new ZipArchive(); $z->open("$fake/talia-unsigned.apk", ZipArchive::CREATE | ZipArchive::OVERWRITE);
$z->addFromString('AndroidManifest.xml', 'manifest'); $z->addFromString('classes.dex', str_repeat('dex', 300)); $z->close();
file_put_contents("$fake/talia-unsigned.json", json_encode(['version' => '1.217.0', 'sha256' => hash_file('sha256', "$fake/talia-unsigned.apk"), 'apk' => 'talia-unsigned.apk']));
// the fake API on 127.0.0.1: the release by tag lists its files, a file by id redirects to « storage » on localhost (another
// host, as objects.githubusercontent.com is for GitHub); every request's host and Authorization header is written down
file_put_contents("$fake/router.php", <<<'PHP'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '-';
file_put_contents(__DIR__ . '/hits.txt', $_SERVER['HTTP_HOST'] . " $path $auth\n", FILE_APPEND);
$files = ['talia-unsigned.json' => 11, 'talia-unsigned.apk' => 12];
if (str_starts_with($_SERVER['HTTP_HOST'], '127.0.0.1')) {
    if ($auth !== 'Bearer tok-read-only') { http_response_code(404); return; } // a private repository, for GitHub, does not exist
    if ($path === '/repos/acme/app/releases/tags/talia-build') {
        header('Content-Type: application/json');
        echo json_encode(['tag_name' => 'talia-build', 'assets' => array_map(fn($n, $id) => ['id' => $id, 'name' => $n], array_keys($files), $files)]);
        return;
    }
    if (preg_match('#^/repos/acme/app/releases/assets/(\d+)$#', $path, $m) && ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/octet-stream') {
        $name = array_search((int)$m[1], $files, true);
        if ($name === false) { http_response_code(404); return; }
        header('Location: http://localhost:' . $_SERVER['SERVER_PORT'] . '/storage/' . $name . '?sig=x'); http_response_code(302); return;
    }
    http_response_code(404); return;
}
if (preg_match('#^/storage/([a-z.-]+)$#', $path, $m) && is_file(__DIR__ . '/' . $m[1])) { header('Content-Type: application/octet-stream'); readfile(__DIR__ . '/' . $m[1]); return; }
http_response_code(404);
PHP);
$fport = free_port();
$fp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$fport", "$fake/router.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
register_shutdown_function(function () use ($fp) { proc_terminate($fp); proc_close($fp); });
wait_port($fport);

$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_TALIA_BUILD', 'TALIXIO_TALIA_BUILD_TOKEN', 'TALIXIO_TALIA_GITHUB_API'];
$saved = array_combine($keys, array_map('getenv', $keys));
$w = test_dir('talia-build-token');
putenv("TALIXIO_DATA_DIR=$w");
putenv('TALIXIO_TALIA_BUILD=https://github.com/acme/app/releases/download/talia-build/talia-unsigned.json');
putenv("TALIXIO_TALIA_GITHUB_API=http://127.0.0.1:$fport");
putenv('TALIXIO_TALIA_BUILD_TOKEN=tok-read-only');
$ta = App::fromEnv()->taliaApp();
$r = $ta->refresh(true);
check('talia build token: the build of a private repository is taken through the API and served', $r['state'] === 'updated' && $ta->info()['version'] === '1.217.0', json_encode($r));
$hits = array_filter(explode("\n", (string)@file_get_contents("$fake/hits.txt")));
$storage = array_values(array_filter($hits, fn($h) => str_starts_with($h, 'localhost')));
$api = array_values(array_filter($hits, fn($h) => str_starts_with($h, '127.0.0.1')));
check('talia build token: the token goes to the API, every time', count($api) === 4 && array_filter($api, fn($h) => !str_ends_with($h, ' Bearer tok-read-only')) === [], implode("\n", $hits));
check('talia build token: the storage the API redirects to never sees it', count($storage) === 2 && array_filter($storage, fn($h) => !str_ends_with($h, ' -')) === [], implode("\n", $hits));

@unlink("$fake/hits.txt");
putenv('TALIXIO_TALIA_BUILD_TOKEN=');
putenv("TALIXIO_TALIA_BUILD=http://localhost:$fport/storage/talia-unsigned.json");
$r2 = App::fromEnv()->taliaApp()->refresh(true);
$hits2 = (string)@file_get_contents("$fake/hits.txt");
check('talia build token: without the setting, the address is read as it is, no API call, no token', $r2['state'] === 'current' && !str_contains($hits2, '127.0.0.1') && !str_contains($hits2, 'Bearer'), json_encode($r2) . $hits2);

putenv('TALIXIO_TALIA_BUILD=https://github.com/acme/app/releases/download/talia-build/talia-unsigned.json');
putenv('TALIXIO_TALIA_BUILD_TOKEN=a-wrong-token');
$r3 = App::fromEnv()->taliaApp()->refresh(true);
check('talia build token: a token that cannot read the repository says so, nothing replaced', $r3['state'] === 'error' && str_contains($r3['error'], 'HTTP 404') && $ta->info()['version'] === '1.217.0', json_encode($r3));

// 1.234.1: the token saved on the Settings page (settings.json, not the server's environment) is used too
putenv('TALIXIO_TALIA_BUILD_TOKEN'); putenv('TALIXIO_TALIA_BUILD=https://github.com/acme/app/releases/download/talia-build/talia-unsigned.json');
$w2 = test_dir('talia-build-saved'); putenv("TALIXIO_DATA_DIR=$w2");
Settings::save($w2, ['TALIXIO_TALIA_BUILD_TOKEN' => 'tok-read-only']);
$r4 = App::fromEnv()->taliaApp()->refresh(true);
check('talia build token: the one saved in Settings is the one used', $r4['state'] === 'updated', json_encode($r4));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
