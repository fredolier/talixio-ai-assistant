<?php
declare(strict_types=1);
// 1.234.1: a subscribed calendar that sends the reader to another address: that address goes through Http::check too (the
// level, the Europe lock, the journal). cURL followed it alone, so only the first one was seen.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Http};

$d = test_dir('cal-redirect');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv();
$day = gmdate('Ymd', time() + 86400);
file_put_contents("$d/router.php", '<?php $p = $_SERVER["REQUEST_URI"];
if ($p === "/moved.ics") { header("Location: /feed.ics", true, 302); return; }
if ($p === "/away.ics") { header("Location: http://localhost:" . $_SERVER["SERVER_PORT"] . "/feed.ics", true, 302); return; }
if ($p === "/loop.ics") { header("Location: /loop.ics", true, 302); return; }
echo "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:a\r\nSUMMARY:Standup\r\nDTSTART:' . $day . 'T093000Z\r\nDTEND:' . $day . 'T100000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";');
$port = free_port();
$p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$d/router.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
register_shutdown_function(function () use ($p) { proc_terminate($p); proc_close($p); });
wait_port($port);
$hookWas = Http::$hook; $seen = [];
Http::$hook = function (string $url, int $bytes) use (&$seen) { $seen[] = parse_url($url, PHP_URL_HOST); if (end($seen) === 'localhost') throw new RuntimeException('not allowed'); };
$titles = function (string $path) use ($app, $port): array {
    $app->cfg->calendarIcs = ["http://127.0.0.1:$port$path"];
    try { return array_column($app->calendar()->events(time(), time() + 3 * 86400), 'title'); } catch (\Throwable $e) { return [$e->getMessage()]; }
};
$t = $titles('/moved.ics');
check('calendar: a feed that moved is still read, each address checked', in_array('Standup', $t, true) && count($seen) === 2, json_encode([$t, $seen]));
$t = $titles('/away.ics');
check('calendar: sent to a host the rules refuse, it stops there', !in_array('Standup', $t, true) && in_array('localhost', $seen, true), json_encode([$t, $seen]));
$n = count($seen); $t = $titles('/loop.ics');
check('calendar: a feed that turns in circles ends', !in_array('Standup', $t, true) && count($seen) === $n + 6, json_encode([$t, count($seen) - $n]));
Http::$hook = $hookWas;
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
