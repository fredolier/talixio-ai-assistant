<?php
declare(strict_types=1);
// 1.221.0: a meeting started from Talia is transcribed as it goes: each standalone piece (about 30 s) is sent to be
// transcribed at once, with the end of the transcript so far (a voice keeps its label), its times moved to where it
// starts. GET …/live gives the text so far; at the end, when every piece is there, it is the file's text and nothing is
// transcribed twice; a missing piece: the whole file, as before. « What did we decide? » asked during the meeting gets it.
require_once __DIR__ . '/../helpers.php';

$fake = test_dir('meeting-live-fake');
file_put_contents("$fake/router.php", <<<'PHP'
<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
if (str_ends_with($p, ':generateContent')) { // the transcriber's Gemini: the pieces answered in turn, each prompt kept
    $b = json_decode((string)file_get_contents('php://input'), true);
    $prompt = (string)($b['contents'][0]['parts'][1]['text'] ?? '');
    file_put_contents(__DIR__ . '/calls.txt', str_replace("\n", ' ', $prompt) . "\n", FILE_APPEND);
    $n = count(file(__DIR__ . '/calls.txt'));
    $say = [1 => '[00:05] Speaker 1: On garde la salle de Lyon.', 2 => "[00:10] Speaker 2: Merci Paul, d'accord pour Lyon."][$n] ?? 'the whole meeting, transcribed again';
    echo json_encode(['candidates' => [['content' => ['parts' => [['text' => $say]]]]], 'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 10]]); return;
}
http_response_code(404); echo '{}';
PHP);
$fport = free_port();
$fp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$fport", "$fake/router.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
register_shutdown_function(function () use ($fp) { proc_terminate($fp); proc_close($fp); });
wait_port($fport);

$w = test_dir('meeting-live');
$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123', 'TALIXIO_TRANSCRIBE' => 'gemini', 'GEMINI_API_KEY' => 'k',
    'GEMINI_BASE_URL' => "http://127.0.0.1:$fport/v1beta", 'TALIXIO_TRANSCRIBE_MODEL' => 'gemini-2.5-flash']);
$web('/api/login', ['password' => 'a-long-password-123']);
$port = (int)$web('/api/status')['_port'];
$post = function (string $url, array $fields, string $jar = 'a') use ($w, $port) {
    $ch = curl_init("http://127.0.0.1:$port$url");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => "$w/ck-$jar", CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['X-Talixio: 1', 'X-Forwarded-For: 203.0.113.7'],
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields]);
    $raw = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return (json_decode($raw, true) ?: []) + ['_code' => $code, '_raw' => $raw];
};
$calls = fn() => array_values(array_filter(explode("\n", (string)@file_get_contents("$fake/calls.txt"))));
exec('ffmpeg -nostdin -loglevel error -y -f lavfi -i sine=frequency=440:duration=3 -c:a libopus -b:a 32k ' . escapeshellarg("$w/src.webm") . ' 2>&1', $o, $fc);
$audio = (string)@file_get_contents("$w/src.webm") ?: str_repeat("\x1a", 3000);
file_put_contents("$w/p0.webm", $audio); file_put_contents("$w/p1.webm", $audio);

$id = $web('/api/recordings', ['name' => 'meeting-x.webm', 'mime' => 'audio/webm', 'folder' => ''])['recording']['id'] ?? '';
$ch = curl_init("http://127.0.0.1:$port/api/recordings/$id/chunk?seq=0");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $audio, CURLOPT_COOKIEFILE => "$w/ck-a", CURLOPT_HTTPHEADER => ['X-Talixio: 1', 'Content-Type: application/octet-stream', 'X-Forwarded-For: 203.0.113.7']]);
curl_exec($ch); curl_close($ch);

$r0 = $post("/api/recordings/$id/live?seq=0", ['file' => new CURLFile("$w/p0.webm", 'audio/webm', 'live-0.webm'), 'space' => '0']);
check('meeting live: a piece is transcribed at once', $r0['_code'] === 200 && ($r0['text'] ?? '') === '[00:05] Speaker 1: On garde la salle de Lyon.', $r0['_raw']);
$r1 = $post("/api/recordings/$id/live?seq=1", ['file' => new CURLFile("$w/p1.webm", 'audio/webm', 'live-1.webm'), 'space' => '0']);
check('meeting live: the next one\'s times start where it starts (30 s later)', ($r1['text'] ?? '') === "[00:40] Speaker 2: Merci Paul, d'accord pour Lyon.", $r1['_raw']);
$c = $calls();
check('meeting live: the next piece is sent with the end of the transcript so far (a voice keeps its label)', count($c) === 2 && !str_contains($c[0], 'continues a meeting') && str_contains($c[1], 'continues a meeting') && str_contains($c[1], 'salle de Lyon'), json_encode($c));
$so = $web("/api/recordings/$id/live");
check('meeting live: the text so far, in order, nothing missing', $so['_code'] === 200 && ($so['n'] ?? 0) === 2 && ($so['missing'] ?? true) === false
    && str_starts_with((string)($so['text'] ?? ''), '[00:05]') && str_contains((string)$so['text'], '[00:40]'), $so['_raw']);
check('meeting live: an unknown recording is said so', $post('/api/recordings/0123456789abcdef/live?seq=0', ['file' => new CURLFile("$w/p0.webm", 'audio/webm', 'live-0.webm')])['_code'] === 404);
check('meeting live: signed out, nothing', $post("/api/recordings/$id/live?seq=2", ['file' => new CURLFile("$w/p0.webm", 'audio/webm', 'live-0.webm')], 'nobody')['_code'] === 401);
check('meeting live: not audio, refused', $post("/api/recordings/$id/live?seq=2", ['file' => new CURLFile("$w/src.webm", 'text/plain', 'x.txt')])['_code'] === 400);

// « what did we decide? » during the meeting: the transcript so far goes with the question (the echo model shows its context)
$asked = $web('/api/chat', ['text' => '🎤 Qu\'est-ce qu\'on a décidé ?', 'voice' => true, 'stream' => false, 'live' => $id, 'space' => 0]);
$plain = $web('/api/chat', ['text' => '🎤 Et maintenant ?', 'voice' => true, 'stream' => false, 'space' => 0]);
check('meeting live: a question during the meeting goes with the transcript so far (as data), another one without',
    $asked['_code'] === 200 && str_contains($asked['_raw'], 'meeting so far was given') && !str_contains($plain['_raw'], 'meeting so far was given'), substr($asked['_raw'], -300));

// the end: every piece is there, so the transcript is the file's text, and nothing is transcribed twice
$f = $web("/api/recordings/$id/finish", ['name' => 'meeting-x.webm', 'live' => 2]);
$fid = (int)($f['file']['id'] ?? 0);
$text = $web("/api/files/$fid/text");
check('meeting live: finished, the file\'s text is the transcript made as it went, no second transcription',
    $fid > 0 && str_contains((string)($text['text'] ?? $text['_raw']), 'Merci Paul') && count($calls()) === 2, json_encode([$f['_code'], substr($text['_raw'], 0, 200), count($calls())]));
check('meeting live: nothing left beside the recordings', !glob("$w/recordings/*.live.json"));

// a piece missing: the whole recording is transcribed, as before
$id2 = $web('/api/recordings', ['name' => 'meeting-y.webm', 'mime' => 'audio/webm', 'folder' => ''])['recording']['id'] ?? '';
$ch = curl_init("http://127.0.0.1:$port/api/recordings/$id2/chunk?seq=0");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $audio, CURLOPT_COOKIEFILE => "$w/ck-a", CURLOPT_HTTPHEADER => ['X-Talixio: 1', 'Content-Type: application/octet-stream', 'X-Forwarded-For: 203.0.113.7']]);
curl_exec($ch); curl_close($ch);
$post("/api/recordings/$id2/live?seq=1", ['file' => new CURLFile("$w/p1.webm", 'audio/webm', 'live-1.webm'), 'space' => '0']);
$f2 = $web("/api/recordings/$id2/finish", ['name' => 'meeting-y.webm', 'live' => 2]);
check('meeting live: a piece missing, the whole file waits to be transcribed, as before', ($f2['file']['status'] ?? '') === 'pending', substr($f2['_raw'], 0, 300));
