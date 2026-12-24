<?php
declare(strict_types=1);
// What a small app may read (Apps::data), once approved: its folder and not the one beside, its script as approved, an answer
// kept instead of asked again. And the addresses followed for it (Http::resolveUrl, Http::safeGet).
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Http};

$dir = test_dir('appsdata');
$app = with_env(['TALIXIO_DATA_DIR' => $dir, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_SHELL' => 'ask'], fn() => App::fromEnv());
$apps = $app->apps();
$make = fn(array ...$sources): int => (int)$apps->save(['name' => 'Reader', 'html' => '<p></p>', 'script' => '', 'sources' => $sources], 'you')['id'];
$why = function (callable $f): string { try { $f(); return ''; } catch (\Throwable $e) { return $e->getMessage(); } };
$put = function (string $name, string $text, string $folder) use ($app): int {
    $t = tap_tmp($text);
    return $app->files()->save($t, $name, 'text/plain', $folder);
};

// ---- a folder, and what is below it
$csv = $put('sales.csv', "month;total\nJan;12\nFeb;15", '/Reports');
$json = $put('q.json', '{"a": 1}', '/Reports/2026');
$bad = $put('broken.json', 'not json', '/Reports');
$beside = $put('private.txt', 'beside', '/Reports-private');
$id = $make(['name' => 'f', 'type' => 'folder', 'folder' => '/Reports'], ['name' => 's', 'type' => 'search', 'folder' => '/Reports']);
$names = array_column($apps->data($id, 'f'), 'name'); sort($names);
check('app data: the files of its folder and below, not of the one beside', $names === ['broken.json', 'q.json', 'sales.csv'], implode(' ', $names));
check('app data: a CSV read by its extension', ($apps->data($id, 'f', ['file' => $csv])[1]['total'] ?? '') === '15');
check('app data: a JSON file of a folder below', $apps->data($id, 'f', ['file' => $json]) === ['a' => 1]);
check('app data: the format asked for wins', is_string($apps->data($id, 'f', ['file' => $csv, 'format' => 'text'])));
check('app data: a broken JSON file is told', str_contains($why(fn() => $apps->data($id, 'f', ['file' => $bad])), 'did not return JSON'));
check('app data: a file of another folder is refused, by its number too', str_contains($why(fn() => $apps->data($id, 'f', ['file' => $beside])), 'is not in /Reports'));
check('app data: a file that is not there', $why(fn() => $apps->data($id, 'f', ['file' => 9999])) !== '');
check('app data: a search without words finds nothing', $apps->data($id, 's') === []);
check('app data: a search stays in its folder', array_diff(array_column($apps->data($id, 's', ['q' => 'beside']), 'name'), $names) === []);

// ---- a folder that becomes Secret closes to an app of another space
$app->spaces()->save(['name' => 'Vault', 'folder' => '/Reports/2026', 'privacy' => 'secret']);
check('app data: a file of a Secret space leaves the list', !in_array('q.json', array_column($apps->data($id, 'f'), 'name'), true));
check('app data: ... and is not read by its number', $why(fn() => $apps->data($id, 'f', ['file' => $json])) !== '');

// ---- a script: the version you approved, with plain arguments
if (need('bwrap', 'app data: a script in the sandbox')) {
    $app->scripts()->save('hello', 'says hello', "import sys\nprint('hello ' + sys.argv[1])");
    $sid = $make(['name' => 'run', 'type' => 'script', 'script' => 'hello', 'args' => ['{who}']], ['name' => 'none', 'type' => 'script', 'script' => 'nothing']);
    check('app data: a script that is not there', str_contains($why(fn() => $apps->data($sid, 'none')), 'no script named'));
    check('app data: a script not approved does not run', str_contains($why(fn() => $apps->data($sid, 'run', ['who' => 'you'])), 'approved it'));
    $app->scripts()->approve('hello');
    check('app data: an argument cannot be an option', str_contains($why(fn() => $apps->data($sid, 'run', ['who' => '-rf'])), 'may not start with -'));
    check('app data: nor carry a line or a shell character', str_contains($why(fn() => $apps->data($sid, 'run', ['who' => "a\nb"])), 'parameter who') && str_contains($why(fn() => $apps->data($sid, 'run', ['who' => 'a;id'])), 'parameter who'));
    $said = $apps->data($sid, 'run', ['who' => 'you & me ($HOME)']);
    check('app data: an approved script runs, its argument whole', str_contains((string)$said, 'hello you & me ($HOME)'), (string)$said);
    $app->store->q("UPDATE app_cache SET body = 'kept'");
    check('app data: its answer is kept, not asked again', $apps->data($sid, 'run', ['who' => 'you & me ($HOME)']) === 'kept');
    $app->store->q('UPDATE app_cache SET ts = 1');
    check('app data: ... until it is old', str_contains((string)$apps->data($sid, 'run', ['who' => 'you & me ($HOME)']), 'hello'));
    $app->scripts()->save('hello', 'says hello', "print('changed')");
    $app->store->q('DELETE FROM app_cache');
    check('app data: changed since, it waits for you again', str_contains($why(fn() => $apps->data($sid, 'run', ['who' => 'you'])), 'approved it'));
}

// ---- addresses
$from = 'https://a.example:8443/dir/page?x=1';
foreach (['https://b.example/z' => 'https://b.example/z', '//b.example/z' => 'https://b.example/z', '/z' => 'https://a.example:8443/z', 'z' => 'https://a.example:8443/dir/z'] as $loc => $want)
    check("address: $loc followed from a page", Http::resolveUrl($from, $loc) === $want, Http::resolveUrl($from, $loc));
foreach (['file:///etc/passwd', 'gopher://a.example/', 'https://', 'http://127.0.0.1/', 'http://169.254.169.254/latest/', 'http://[::1]/', 'http://10.0.0.1/'] as $u)
    check("address: $u is never read for an app", $why(fn() => Http::safeGet($u)) !== '');
