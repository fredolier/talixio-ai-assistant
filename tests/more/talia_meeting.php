<?php
declare(strict_types=1);
// 1.295.0: a meeting recorded in Talia's app: its sound is AAC in one stream, cut anywhere between two frames; and the phone
// reads whether the summary it asked for is ready (GET /api/talia/meeting/<file>).
require_once __DIR__ . '/../helpers.php';
use Talixio\App;

$d = test_dir('talia-meeting');
$web = web_app($d, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
check('talia meeting: signed out, nothing', $web('/api/talia/meeting/1')['_code'] === 401);
$web('/api/login', ['password' => 'a-long-password-123']);
$port = (int)$web('/api/status')['_port'];
$none = $web('/api/talia/meeting/999');
check('talia meeting: no summary asked', $none['_code'] === 200 && $none['state'] === 'none', $none['_raw']);

$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv();
$job = $app->store->addJob('Meeting', 'x', 'fast', 1.0, 'meeting', 5);
$other = $app->store->addJob('Read it', 'x', 'fast', 1.0, 'agent', 5);
$app->store->updateJob($other, ['status' => 'done', 'result' => 'not a summary']);
$app->store->updateJob($job, ['status' => 'running', 'result' => 'Transcribing…']);
check('talia meeting: in progress, its progress is not taken for the summary', $app->taliaMeeting()->of(5) === ['state' => 'working', 'text' => '']);
$app->store->updateJob($job, ['status' => 'done', 'result' => "**Summary**\nLyon."]);
$r = $web('/api/talia/meeting/5');
check('talia meeting: ready, the summary and nothing of another job on the file', $r['state'] === 'done' && $r['text'] === "**Summary**\nLyon.", $r['_raw']);
$app->store->updateJob($job, ['status' => 'failed', 'result' => 'Error: a server path']);
check('talia meeting: failed, said without the server\'s words', $app->taliaMeeting()->of(5) === ['state' => 'failed', 'text' => '']);

// a piece of the phone's sound is taken as audio (here transcription is off: it is what is said, not « not an audio recording »)
$id = $web('/api/recordings', ['name' => 'meeting.aac', 'mime' => 'audio/aac', 'folder' => ''])['recording']['id'];
file_put_contents("$d/p.aac", str_repeat("\xff\xf1\x60\x40\x01\x7f\xfc\x00\x00\x00\x00", 200));
$ch = curl_init("http://127.0.0.1:$port/api/recordings/$id/live?seq=0");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => "$d/ck-a", CURLOPT_HTTPHEADER => ['X-Talixio: 1', 'X-Forwarded-For: 203.0.113.7'],
    CURLOPT_POST => true, CURLOPT_POSTFIELDS => ['file' => new CURLFile("$d/p.aac", 'audio/aac', 'live-0.aac')]]);
$said = (string)curl_exec($ch); curl_close($ch);
check('talia meeting: the phone\'s sound is taken as audio', str_contains($said, 'Transcription'), $said);
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
