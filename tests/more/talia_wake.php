<?php
declare(strict_types=1);
// 1.151.0 (J6-1): the wake word's models (openWakeWord's two and « Talia »), served to the Android app. Taken from the
// pre-release « talia-wake » beside the app's build, each file checked against its description; put by hand otherwise.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, TaliaWake};

$fake = test_dir('talia-wake-fake');
@mkdir("$fake/talia-wake");
$onnx = fn(string $tag) => "\x08\x07" . str_pad($tag, 200, '.');
$publish = function (array $files, float $th = 0.6, ?array $shas = null) use ($fake) {
    foreach ($files as $n => $b) file_put_contents("$fake/talia-wake/$n", $b);
    file_put_contents("$fake/talia-wake/talia-wake.json", json_encode(['model' => 'talia-v1', 'threshold' => $th, 'patience' => 2, 'files' => $shas ?? array_map(fn($b) => hash('sha256', $b), $files)]));
};
$v1 = ['melspectrogram.onnx' => $onnx('mel'), 'embedding_model.onnx' => $onnx('emb'), 'talia.onnx' => $onnx('talia-1')];
$publish($v1);
file_put_contents("$fake/router.php", <<<'PHP'
<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
file_put_contents(__DIR__ . '/hits.txt', basename($p) . "\n", FILE_APPEND);
$f = __DIR__ . '/talia-wake/' . basename($p);
if (!str_contains($p, '/talia-wake/') || !is_file($f)) { http_response_code(404); return; }
header('Content-Type: application/octet-stream'); readfile($f);
PHP);
$fport = free_port();
$fp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$fport", "$fake/router.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
register_shutdown_function(function () use ($fp) { proc_terminate($fp); proc_close($fp); });
wait_port($fport);

$w = test_dir('talia-wake');
$saved = ['TALIXIO_DATA_DIR' => getenv('TALIXIO_DATA_DIR'), 'TALIXIO_TALIA_BUILD' => getenv('TALIXIO_TALIA_BUILD')];
putenv("TALIXIO_DATA_DIR=$w"); putenv("TALIXIO_TALIA_BUILD=http://127.0.0.1:$fport/x/talia-build/talia-unsigned.json");
$app = App::fromEnv();
$tw = $app->taliaWake();
check('talia wake: none at first', $tw->info()['available'] === false);
check('talia wake: looked for beside the app\'s build, in the release talia-wake', $tw->url() === "http://127.0.0.1:$fport/x/talia-wake/talia-wake.json", $tw->url());
$r = $tw->refresh();
$i = $tw->info();
check('talia wake: the three models taken, checked and served, with the threshold', $r['state'] === 'updated' && $i['available'] && $i['threshold'] === 0.6 && $i['patience'] === 2 && $i['model'] === 'talia-v1'
    && $i['files']['talia.onnx']['sha256'] === hash('sha256', $v1['talia.onnx']) && file_get_contents($tw->path('talia.onnx')) === $v1['talia.onnx'], json_encode($r));
check('talia wake: looked at again later, not at once; the same models are current', $tw->refresh()['state'] === 'later' && $tw->refresh(true)['state'] === 'current');
@unlink("$fake/hits.txt");
$v2 = ['talia.onnx' => $onnx('talia-2')] + $v1;
$publish($v2);
$r = $tw->refresh(true);
$hits = array_filter(explode("\n", (string)@file_get_contents("$fake/hits.txt")));
check('talia wake: a model trained again is taken, and only what changed is downloaded', $r['state'] === 'updated' && file_get_contents($tw->path('talia.onnx')) === $v2['talia.onnx']
    && in_array('talia.onnx', $hits, true) && !in_array('melspectrogram.onnx', $hits, true), implode(',', $hits));
$publish(['talia.onnx' => $onnx('talia-3')] + $v1, 0.6, ['talia.onnx' => str_repeat('0', 64)] + array_map(fn($b) => hash('sha256', $b), $v1));
$r = $tw->refresh(true);
check('talia wake: a file that does not match its description is not served (the last good one stays)', $r['state'] === 'error' && str_contains($r['error'], 'sha256')
    && file_get_contents($tw->path('talia.onnx')) === $v2['talia.onnx'], json_encode($r));
$page = '<html>' . str_repeat('x', 100);
$publish(['talia.onnx' => $page] + $v1);
$r = $tw->refresh(true);
check('talia wake: a file that is no ONNX model is refused', $r['state'] === 'error' && str_contains($r['error'], 'not an ONNX model') && file_get_contents($tw->path('talia.onnx')) === $v2['talia.onnx']);
check('talia wake: only the three names are served', $tw->path('../wake.json') === null && $tw->path('wake.json') === null && $tw->path('talia.onnx') !== null);

$hand = test_dir('talia-wake-hand');
foreach (['melspectrogram.onnx' => $onnx('m'), 'embedding_model.onnx' => $onnx('e'), 'talia.onnx' => $onnx('mine')] as $n => $b) file_put_contents("$hand/$n", $b);
$i = $tw->install($hand, '0.7', '9');
check('talia wake: put by hand, with its threshold (patience kept within 1 to 5), and then not replaced by the build', $i['threshold'] === 0.7 && $i['patience'] === 5 && $tw->refresh(true)['state'] === 'owner' && file_get_contents($tw->path('talia.onnx')) === $onnx('mine'));
unlink("$hand/talia.onnx");
check('talia wake: by hand, a missing file is refused', (function () use ($tw, $hand) { try { $tw->install($hand); return false; } catch (\InvalidArgumentException) { return true; } })());

// the routes, for the app (signed in like the browser)
$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123', 'TALIXIO_TALIA_BUILD' => 'off']);
check('talia wake: signed out, nothing', $web('/api/talia/wake')['_code'] === 401 && $web('/api/talia/wake/talia.onnx')['_code'] === 401);
$web('/api/login', ['password' => 'a-long-password-123']);
$d = $web('/api/talia/wake');
check('talia wake: signed in: the description', $d['available'] === true && $d['threshold'] === 0.7 && isset($d['files']['embedding_model.onnx']['sha256']), $d['_raw']);
$f = $web('/api/talia/wake/talia.onnx');
check('talia wake: the model file', $f['_code'] === 200 && $f['_raw'] === $onnx('mine'));
check('talia wake: no other file', $web('/api/talia/wake/wake.onnx')['_code'] === 404 && $web('/api/talia/wake/..%2Fwake.json')['_code'] === 404);

foreach ($saved as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
