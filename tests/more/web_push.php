<?php
declare(strict_types=1);
// Notifications pushed to the phones and browsers (src/Channels/WebPush.php): who gets them, what the push service answers.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, WebPush};

$dir = test_dir('push');
$app = with_env(['TALIXIO_DATA_DIR' => $dir, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none'], fn() => App::fromEnv());
$push = $app->webPush();
$raw = WebPush::rawPublic(WebPush::newKey());
$key = WebPush::b64u($raw); $auth = WebPush::b64u(random_bytes(16));

// ---- subscribing: a public https address, a real key, a real secret
$refused = function (string $endpoint, string $k, string $a) use ($push): bool {
    try { $push->subscribe($endpoint, $k, $a, 'test'); return false; } catch (\Throwable) { return true; }
};
check('push: an address in clear is refused', $refused('http://93.184.216.34/p', $key, $auth));
check('push: an address of the server\'s own network is refused', $refused('https://127.0.0.1/p', $key, $auth) && $refused('https://10.0.0.5/p', $key, $auth));
check('push: a key that is not one is refused', $refused('https://93.184.216.34/p', 'AAAA', $auth));
check('push: a short secret is refused', $refused('https://93.184.216.34/p', $key, WebPush::b64u('short')));
check('push: nothing was kept', $push->count() === 0);
$push->subscribe('https://93.184.216.34/p', $key, $auth, 'phone');
$push->subscribe('https://93.184.216.34/p', $key, $auth, 'phone');
check('push: one device, however often it subscribes', $push->count() === 1);
$push->unsubscribe('https://93.184.216.34/p');
check('push: a device that leaves', $push->count() === 0);

// ---- a push service that answers with the number in its path, and keeps what it received
file_put_contents("$dir/service.php", '<?php file_put_contents(__DIR__ . "/got.jsonl", json_encode(["path" => $_SERVER["REQUEST_URI"], "auth" => $_SERVER["HTTP_AUTHORIZATION"] ?? "", '
    . '"enc" => $_SERVER["HTTP_CONTENT_ENCODING"] ?? "", "body" => base64_encode(file_get_contents("php://input"))]) . "\n", FILE_APPEND); http_response_code((int)substr($_SERVER["REQUEST_URI"], 1));');
$port = free_port();
$service = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$dir/service.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
wait_port($port);
foreach ([201, 404, 410, 500] as $answer) // straight in the table: subscribe() refuses this machine's own address, as it should
    $app->store->q('INSERT INTO push_subs(endpoint, p256dh, auth, ua, created) VALUES(?,?,?,?,?)', ["http://127.0.0.1:$port/$answer", $key, $auth, 'test', time()]);
$app->store->q('INSERT INTO push_subs(endpoint, p256dh, auth, ua, created) VALUES(?,?,?,?,?)', ["http://127.0.0.1:$port/200", 'AAAA', $auth, 'broken key', time()]);
$reached = $push->notify('A question', "**Approve** the _payment_ of 1200 euros?", '#approvals', 2);
proc_terminate($service); proc_close($service);
$got = array_map(fn($l) => json_decode($l, true), file("$dir/got.jsonl", FILE_IGNORE_NEW_LINES) ?: []);
$left = $app->store->q('SELECT endpoint FROM push_subs ORDER BY endpoint')->fetchAll(\PDO::FETCH_COLUMN);
check('push: the devices reached are counted, a broken one does not stop the others', $reached === 1 && count($got) === 4, "$reached reached, " . count($got) . ' calls');
check('push: a device the service no longer knows is forgotten, one in error is kept', array_map(fn($e) => substr(strrchr($e, '/'), 1), $left) === ['200', '201', '500'], implode(' ', $left));
check('push: signed by this server, encrypted for the device', str_starts_with($got[0]['auth'], 'vapid t=') && $got[0]['enc'] === 'aes128gcm' && !str_contains((string)base64_decode($got[0]['body']), 'payment'));
