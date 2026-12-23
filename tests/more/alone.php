<?php
declare(strict_types=1);
// 1.234.1: a test file run on its own must say it failed. Most files do not call tests_done(), and a failed check exited 0.
// Each case is a file written beside this one for the time of the check, run as a person would run it.
require_once __DIR__ . '/../helpers.php';

$alone = function (string $code): array {
    $f = __DIR__ . '/zz-alone-' . getmypid() . '.tmp'; // not .php: run.php must never pick it up
    file_put_contents($f, "<?php\nrequire_once __DIR__ . '/../helpers.php';\n$code\n");
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($f) . ' 2>&1', $out, $rc);
    unlink($f);
    return [$rc, implode("\n", $out)];
};
[$rc, $out] = $alone("check('x', false);");
check('tests alone: a failed check exits 1, with the summary', $rc === 1 && str_contains($out, '1 FAILED'), "$rc $out");
[$rc, $out] = $alone("check('x', true);");
check('tests alone: all passed exits 0, said once', $rc === 0 && substr_count($out, 'all passed') === 1, "$rc $out");
[$rc, $out] = $alone("check('x', false); tests_done();");
check('tests alone: a file that ends itself says it once', $rc === 1 && substr_count($out, 'FAILED') === 1, "$rc $out");
[$rc, $out] = $alone('$d = test_dir("alone"); echo "dir=$d\n"; check("x", false);');
check('tests alone: its temporary folder is still removed', $rc === 1 && preg_match('/dir=(\S+)/', $out, $m) === 1 && !is_dir($m[1]), "$rc $out");
[$rc, $out] = $alone('nope();');
check('tests alone: a file that dies keeps PHP\'s own exit code', $rc === 255, "$rc $out");

// the checks that read the code go through src_files(): its sub-folders too, and never a short list
$n = count(src_files());
check('tests: src_files() reads all the code', $n >= 160 && $n >= count(glob(dirname(__DIR__, 2) . '/src/*.php')), (string)$n);
$flat = [];
foreach (glob(__DIR__ . '/*.php') as $f) if ($f !== __FILE__ && preg_match('#glob\([^;]*/src/\*\.php#', (string)file_get_contents($f))) $flat[] = basename($f);
check('tests: no check reads src/ without its sub-folders', $flat === [], implode(', ', $flat));
