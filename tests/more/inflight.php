<?php
declare(strict_types=1);
// 1.72.24 (the assessor's lead on the pii browser flow): when a request waits on the browser side, how many requests are in
// PHP on the server at that moment? With TALIXIO_TEST_INFLIGHT naming a folder (the browser harness only), each request
// writes a file there while it runs (method, address, start) and removes it when it ends. Unset, nothing is written.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$d = test_dir('inflight');
check('inflight: the register exists', class_exists(\Talixio\InFlight::class));
if (!class_exists(\Talixio\InFlight::class)) return;
$child = 'require ' . var_export("$root/src/autoload.php", true) . '; $_SERVER["REQUEST_METHOD"] = "GET"; $_SERVER["REQUEST_URI"] = "/api/files/7/preview?x=1";'
    . ' Talixio\InFlight::enter(); usleep(800000);';
$run = function (?string $dir) use ($child, $d): array {
    $env = ['PATH' => getenv('PATH')] + ($dir === null ? [] : ['TALIXIO_TEST_INFLIGHT' => $dir]);
    $p = proc_open([PHP_BINARY, '-r', $child], [0 => ['file', '/dev/null', 'r'], 1 => ['file', "$d/out", 'a'], 2 => ['file', "$d/out", 'a']], $pp, null, $env);
    usleep(400000);
    $during = $dir === null ? [] : array_map(fn($f) => (string)file_get_contents("$dir/$f"), array_values(array_diff((array)scandir($dir), ['.', '..'])));
    proc_close($p);
    $after = $dir === null ? [] : array_values(array_diff((array)scandir($dir), ['.', '..']));
    return [$during, $after];
};
$dir = "$d/reg"; mkdir($dir);
[$during, $after] = $run($dir);
check('inflight: a request in PHP is listed while it runs, with its method and address', count($during) === 1 && str_starts_with($during[0], 'GET /api/files/7/preview?x=1 '), json_encode($during));
check('inflight: and removed when it ends', $after === [], json_encode($after));
$before = array_diff((array)scandir($d), ['.', '..']);
[$during] = $run(null);
check('inflight: nothing is written without TALIXIO_TEST_INFLIGHT (production)', array_diff((array)scandir($d), ['.', '..']) == $before && $during === []);
check('inflight: the router registers every request, before the static files', (bool)preg_match('/^\$path = .*\n.*InFlight::enter\(\)/m', (string)file_get_contents("$root/web/router.php")));
$flows = (string)file_get_contents("$root/tests/browser/flows.mjs");
check('inflight: the pii flow\'s timeout lists the requests in PHP', str_contains($flows, 'TALIXIO_TEST_INFLIGHT') && str_contains($flows, 'in PHP'));
