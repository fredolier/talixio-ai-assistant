<?php
declare(strict_types=1);
// 1.130.1: a transcriber that answers « busy » (429 rate limit, 5xx, unreachable) hands the recording to the next one set
// up (a Mistral account here); with none, it is asked once more after a short wait, then the user reads a sentence in their
// words, not the service's JSON, saying why (OVHcloud used without a key has low limits).
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Transcriber, TranscriptionBusy};

$fake = test_dir('transcribe-busy-fake');
file_put_contents("$fake/router.php", <<<'PHP'
<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
$log = __DIR__ . '/calls.txt';
file_put_contents($log, $p . "\n", FILE_APPEND);
if (str_starts_with($p, '/ovh/') && str_ends_with($p, '/audio/transcriptions')) { http_response_code(429); echo '{"message":"API rate limit exceeded","request_id":"x"}'; return; }
if (str_starts_with($p, '/denied/')) { http_response_code(403); echo '{"message":"Forbidden: authentication failed."}'; return; }
if (str_starts_with($p, '/mistral/') && str_ends_with($p, '/audio/transcriptions')) { echo json_encode(['text' => 'Bonjour Talia']); return; }
http_response_code(404); echo '{}';
PHP);
$fport = free_port();
$fp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$fport", "$fake/router.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
register_shutdown_function(function () use ($fp) { proc_terminate($fp); proc_close($fp); });
wait_port($fport);
$calls = fn() => array_values(array_filter(explode("\n", (string)@file_get_contents("$fake/calls.txt"))));

$w = test_dir('transcribe-busy');
$env = ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123', 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_TRANSCRIBE' => 'sovereign', 'TALIXIO_SOVEREIGN' => 'ovhcloud',
    'TALIXIO_SOVEREIGN_URL' => "http://127.0.0.1:$fport/ovh/v1", 'TALIXIO_SOVEREIGN_KEY' => '', 'TALIXIO_TRANSCRIBE_MODEL' => 'whisper-large-v3', 'GEMINI_API_KEY' => '', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_EMBEDDINGS' => 'off'];
$keys = array_keys($env + ['TALIXIO_DATA_DIR' => 1]);
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
foreach ($env + ['TALIXIO_DATA_DIR' => $w] as $k => $v) putenv("$k=$v");
$app = App::fromEnv(); $app->cfg->notify = [];
Transcriber::$retryWait = 10;
$audio = "$w/a.ogg"; file_put_contents($audio, str_repeat("\0", 2000));
$rec = function () use ($app, $audio) { $t = tempnam(sys_get_temp_dir(), 'tb'); copy($audio, $t); return $app->files()->get($app->files()->save($t, 'talia.ogg', 'audio/ogg')); };

check('transcribe busy: a 429, a 503, a network failure are « busy », a 400 is not', Transcriber::busy(new RuntimeException('X transcription failed (429): {"message":"API rate limit exceeded"}'))
    && Transcriber::busy(new RuntimeException('X transcription failed (503): down')) && Transcriber::busy(new RuntimeException('X transcription failed (0): '))
    && !Transcriber::busy(new RuntimeException('X transcription failed (400): bad audio')));

// no other transcriber: asked twice, then a sentence for the user
$err = null;
try { $app->transcriber()->transcribe($rec(), false); } catch (TranscriptionBusy $e) { $err = $e; }
check('transcribe busy: with no other transcriber, the same one is asked once more', $err !== null && count(array_filter($calls(), fn($c) => str_starts_with($c, '/ovh/'))) === 2, json_encode($calls()));
check('transcribe busy: the sentence says who is busy and that it runs without its key', $err && str_contains($err->say($app), 'OVHcloud AI Endpoints is busy') && str_contains($err->say($app), 'without a key') && !str_contains($err->say($app), 'request_id'));

// a Mistral account set up: it takes over
$app->accounts()->save(['name' => 'Mistral', 'kind' => 'sovereign', 'service' => 'mistral', 'url' => "http://127.0.0.1:$fport/mistral/v1", 'key' => 'mk']);
$app = App::fromEnv(); $app->cfg->notify = [];
$alts = $app->transcriber()->fallbacks();
check('transcribe busy: the Mistral account is a transcriber to fall back on, with Voxtral', count($alts) >= 1 && $alts[0]->sovereign === 'mistral' && $alts[0]->transcribe === 'sovereign');
@unlink("$fake/calls.txt");
$text = $app->transcriber()->transcribe($rec(), false);
check('transcribe busy: OVHcloud busy, Mistral transcribes', $text === 'Bonjour Talia' && ($calls()[0] ?? '') === '/ovh/v1/audio/transcriptions' && ($calls()[1] ?? '') === '/mistral/v1/audio/transcriptions', json_encode($calls()));

// through the web, without the fallback: a 503 and the sentence in French
$w2 = test_dir('transcribe-busy-web');
$web = web_app($w2, $env);
$web('/api/login', ['password' => 'a-long-password-123']);
putenv("TALIXIO_DATA_DIR=$w2"); $app2 = App::fromEnv();
$id = $app2->files()->save((function () use ($audio) { $t = tempnam(sys_get_temp_dir(), 'tb'); copy($audio, $t); return $t; })(), 'talia.ogg', 'audio/ogg');
$app2->store->set('ui_lang', 'fr');
$r = $web('/api/transcribe', ['id' => $id, 'space' => 0]);
check('transcribe busy: the screen gets a 503 and a sentence in French, not the JSON', ($r['_code'] ?? 0) === 503 && str_contains((string)($r['error'] ?? ''), 'saturé') && !str_contains((string)($r['error'] ?? ''), '{'), json_encode($r));
check('transcribe busy: the recording is not kept', $app2->files()->get($id) === null || !is_file((string)($app2->files()->get($id)['path'] ?? '')));

// a key refused (403): not asked again, the sentence says to check the key
putenv("TALIXIO_DATA_DIR=$w"); putenv("TALIXIO_SOVEREIGN_URL=http://127.0.0.1:$fport/denied/v1"); putenv('TALIXIO_SOVEREIGN_KEY=wrong');
$app3 = App::fromEnv(); $app3->cfg->notify = [];
$app3->accounts()->delete($app3->accounts()->all()[0]['id']);
@unlink("$fake/calls.txt");
$err = null;
try { $app3->transcriber()->transcribe($rec(), false); } catch (TranscriptionBusy $e) { $err = $e; }
check('transcribe refused: a refused key is not asked again, and the sentence says to check it', $err && $err->refused && count($calls()) === 1
    && str_contains($err->say($app3), 'refused the key') && !str_contains($err->say($app3), 'Forbidden'), json_encode($calls()));
Transcriber::$retryWait = 2000;
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
