<?php
declare(strict_types=1);
// 1.114.0 (Talia, J0-2): the voice trial. A recording is transcribed by the space's transcriber and by a second one,
// each timed, each through the space's rules: in a Confidential space the European provider still hears it, Gemini is
// refused, and the refusal shows as that service's error. The recording is not kept.
require_once __DIR__ . '/../helpers.php';
use Talixio\App;

if (trim((string)shell_exec('command -v ffmpeg 2>/dev/null')) === '') { echo "skip talia trial: no ffmpeg\n"; $GLOBALS['skips']++; return; }
$fake = test_dir('talia-trial-fake');
file_put_contents("$fake/router.php", <<<'PHP'
<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
if (str_ends_with($p, '/audio/transcriptions')) { echo json_encode(['text' => 'Thalia, statut ?']); return; }
http_response_code(404); echo '{}';
PHP);
$fport = free_port();
$fp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$fport", "$fake/router.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
register_shutdown_function(function () use ($fp) { proc_terminate($fp); proc_close($fp); });
wait_port($fport);

$w = test_dir('talia-trial');
$env = ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123', 'TALIXIO_TRANSCRIBE' => 'sovereign', 'TALIXIO_SOVEREIGN' => 'scaleway',
    'TALIXIO_SOVEREIGN_URL' => "http://127.0.0.1:$fport/eu/v1", 'TALIXIO_SOVEREIGN_KEY' => 'k', 'TALIXIO_TRANSCRIBE_MODEL' => 'whisper-large-v3',
    'GEMINI_API_KEY' => 'g', 'GEMINI_BASE_URL' => 'http://gemini.invalid/v1beta', 'TALIXIO_TRANSCRIBE_LEXICON' => 'Talia = Thalia'];
$web = web_app($w, $env);
$web('/api/login', ['password' => 'a-long-password-123']);
$keys = array_keys($env + ['TALIXIO_DATA_DIR' => 1]);
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
foreach ($env + ['TALIXIO_DATA_DIR' => $w] as $k => $v) putenv("$k=$v");
$app = App::fromEnv(); $app->cfg->notify = [];
$wav = "$w/hello.wav";
exec('ffmpeg -nostdin -loglevel error -y -f lavfi -i sine=frequency=440:duration=1 ' . escapeshellarg($wav) . ' 2>&1');
$rec = fn() => $app->files()->save((function () use ($wav) { $t = tempnam(sys_get_temp_dir(), 'tt'); copy($wav, $t); return $t; })(), 'talia.wav', 'audio/wav');

$id = $rec();
$r = $web('/api/talia/trial', ['id' => $id, 'space' => 0]);
$res = $r['results'] ?? [];
// Gemini sits at an address that answers nothing: outside the server, so the space's rules apply to it (a fake on this
// server would count as local and pass any level); in an Internal space it is tried and fails to connect
check('talia trial: two transcribers, each with its text or its error, and its time', $r['_code'] === 200 && count($res) === 2 && $res[0]['service'] === 'sovereign'
    && $res[0]['text'] === 'Talia, statut ?' && $res[0]['error'] === '' && $res[1]['service'] === 'gemini' && $res[1]['error'] !== '' && !str_contains($res[1]['error'], 'blocked')
    && is_int($res[0]['ms']) && is_int($res[1]['ms']), $r['_raw']);
check('talia trial: the recording is not kept', $app->files()->get($id) === null);

$conf = (int)$app->spaces()->save(['name' => 'Clients', 'privacy' => 'confidential'])['id'];
$id = $rec();
$r = $web('/api/talia/trial', ['id' => $id, 'space' => $conf]);
$res = $r['results'] ?? [];
check('talia trial: in a Confidential space the European provider hears it, Gemini is refused by the outside-request control',
    $r['_code'] === 200 && ($r['level'] ?? '') === 'confidential' && $res[0]['text'] === 'Talia, statut ?' && $res[1]['text'] === ''
    && str_contains($res[1]['error'], "blocked by the space's confidentiality level"), $r['_raw']);
check('talia trial: something that is not a recording is refused', $web('/api/talia/trial', ['id' => 999999, 'space' => 0])['_code'] === 404);

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
