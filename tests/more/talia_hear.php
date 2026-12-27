<?php
declare(strict_types=1);
// 1.131.0 (Talia, faster): POST /api/talia/hear takes the sentence's audio with the request and answers its words, in one
// request, keeping nothing (dictation took two requests and a library file). Not audio, or no session: refused.
require_once __DIR__ . '/../helpers.php';

$fake = test_dir('talia-hear-fake');
file_put_contents("$fake/router.php", <<<'PHP'
<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
if (str_ends_with($p, '/audio/transcriptions')) { file_put_contents(__DIR__ . '/got.txt', ($_FILES['file']['name'] ?? '') . ' ' . ($_POST['model'] ?? '')); file_put_contents(__DIR__ . '/lang.txt', $_POST['language'] ?? 'none'); echo json_encode(['text' => ' Thalia, statut ? ']); return; }
http_response_code(404); echo '{}';
PHP);
$fport = free_port();
$fp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$fport", "$fake/router.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
register_shutdown_function(function () use ($fp) { proc_terminate($fp); proc_close($fp); });
wait_port($fport);

$w = test_dir('talia-hear');
$env = ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123', 'TALIXIO_TRANSCRIBE' => 'sovereign', 'TALIXIO_SOVEREIGN' => 'ovhcloud', 'TALIXIO_SOVEREIGN_URL' => "http://127.0.0.1:$fport/v1",
    'TALIXIO_SOVEREIGN_KEY' => 'k', 'TALIXIO_TRANSCRIBE_MODEL' => 'whisper-large-v3-turbo', 'TALIXIO_TRANSCRIBE_LEXICON' => 'Talia = Thalia'];
$web = web_app($w, $env);
$web('/api/login', ['password' => 'a-long-password-123']);
$audio = "$w/s.webm"; file_put_contents($audio, str_repeat("\x1a", 3000));
$hear = function (string $file, string $name, string $jar = 'a') use ($w, $web) {
    $port = (int)$web('/api/status', null, $jar)['_port'];
    $ch = curl_init("http://127.0.0.1:$port/api/talia/hear");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => "$w/ck-$jar", CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['X-Talixio: 1', 'X-Forwarded-For: 203.0.113.7'],
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => ['file' => new CURLFile($file, 'audio/webm', $name), 'space' => '0']]);
    $raw = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return (json_decode($raw, true) ?: []) + ['_code' => $code, '_raw' => $raw];
};
$files = glob("$w/files/*") ?: [];
$r = $hear($audio, 'talia-1.webm');
check('talia hear: one request, the words heard, names corrected', $r['_code'] === 200 && ($r['text'] ?? '') === 'Talia, statut ?', $r['_raw']);
check('talia hear: the short clip goes as it is, with the model chosen (turbo)', str_ends_with(trim((string)@file_get_contents("$fake/got.txt")), 'whisper-large-v3-turbo') && str_contains((string)@file_get_contents("$fake/got.txt"), '.webm'));
check('talia hear: nothing kept on the server', (glob("$w/files/*") ?: []) === $files && !glob(sys_get_temp_dir() . '/talixio-hear-*'));
// 1.309.1: « Allô » came back in Russian, its language guessed by the service: the person's is given
$given = fn() => (string)@file_get_contents("$fake/lang.txt");
$set = fn(array $c) => $web('/api/settings', ['changes' => $c]);
$set(['TALIXIO_LANG' => 'fr']); $hear($audio, 'talia-3.webm');
check('talia hear: the interface in French, the words are heard as French', $given() === 'fr', $given());
$set(['TALIXIO_LANG' => 'en']); $hear($audio, 'talia-4.webm');
check('talia hear: in another language, the service recognises it', $given() === 'none', $given());
$set(['TALIXIO_SPOKEN_LANG' => 'es']); $hear($audio, 'talia-5.webm');
check('talia hear: the language chosen in the settings wins', $given() === 'es', $given());
$set(['TALIXIO_LANG' => 'fr', 'TALIXIO_SPOKEN_LANG' => 'detect']); $hear($audio, 'talia-6.webm');
check('talia hear: or it is recognised each time', $given() === 'none', $given());
$txt = "$w/x.txt"; file_put_contents($txt, 'hello');
check('talia hear: not audio, refused', $hear($txt, 'x.txt')['_code'] === 400);
check('talia hear: without a session, refused', $hear($audio, 'talia-2.webm', 'nobody')['_code'] === 401);
