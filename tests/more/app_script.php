<?php
declare(strict_types=1);
// 1.234.4: app.js is written as one file per subject (web/app/) and sent as one script. The cut stays readable: files
// numbered, that say what they hold, none that grows back into the old one; and the start stays the last thing that runs.
require_once __DIR__ . '/../helpers.php';

use Talixio\AppScript;

$root = dirname(__DIR__, 2);
$files = AppScript::files(); $names = array_map('basename', $files);
check('app.js: made of the files of web/app, no app.js left beside app.html', count($files) > 40 && !is_file("$root/web/public/app.js"));
$bad = preg_grep('/^\d{3}-[a-z]+(-[a-z]+)*\.js$/', $names, PREG_GREP_INVERT);
$numbers = array_map(fn($n) => substr($n, 0, 3), $names);
check('app.js: each file has a number of its own and a subject', $bad === [] && count(array_unique($numbers)) === count($names), implode(' ', $bad));
check('app.js: the core runs first, the start last', $names[0] === '010-core.js' && end($names) === '590-boot.js');
$long = array_filter($files, fn($f) => count(file($f)) > 500);
check('app.js: no file over 500 lines: cut it by subject', $long === [], implode(' ', array_map('basename', $long)));
$mute = array_filter($files, fn($f) => !preg_match('#^// [A-Z].{10,}\.\n#', (string)file_get_contents($f)));
check('app.js: each file says on its first line what it holds', $mute === [], implode(' ', array_map('basename', $mute)));

$js = AppScript::source();
check('app.js: strict, and every file whole, in order', str_starts_with($js, "'use strict';\n") && array_reduce($files, function ($at, $f) use ($js) {
    $p = $at === false ? false : strpos($js, (string)file_get_contents($f), $at); return $p; }, 0) !== false);
// one script: a name defined at the top of two files would stop it, or silently replace the first
preg_match_all('/^(?:async )?(?:function\*? |const |let |class )(\w+)/m', $js, $m);
$twice = array_keys(array_filter(array_count_values($m[1]), fn($n) => $n > 1));
check('app.js: a name is defined once', $twice === [], implode(' ', $twice));
if (need('node', 'the whole script parses')) {
    $tmp = tap_tmp($js); rename($tmp, "$tmp.js");
    exec('node --check ' . escapeshellarg("$tmp.js") . ' 2>&1', $o, $rc); unlink("$tmp.js");
    check('app.js: the whole parses', $rc === 0, implode(' ', array_slice($o, 0, 5)));
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
