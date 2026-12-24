<?php
declare(strict_types=1);
// What the PHP tests go through in src/, in lines (pcov) or in lines and branches (Xdebug, slower).
//   php tests/coverage.php [--branches] [--jobs=4] [--class=Name,Name] [tests/run.php] [file of tests/more/ …]
// Without a file: the whole suite, several files at a time. --class keeps to these classes, and lists
// their lines that no test reaches: the way to get the branches of the whole suite, too slow on all of src/.
// Not counted: the browser suite, and a process stopped by a signal (it has no time to write what it did).
$root = dirname(__DIR__);
$opt = ['branches' => false, 'jobs' => 4, 'class' => ''];
$files = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--(branches|jobs|class)(?:=([\w,]+))?$/', $a, $m)) $opt[$m[1]] = $m[2] ?? true;
    elseif (is_file(__DIR__ . "/more/$a.php")) $files[] = __DIR__ . "/more/$a.php";
    elseif (is_file($a)) $files[] = (string)realpath($a);
    else { fwrite(STDERR, "unknown argument or test file: $a\n"); exit(2); }
}
$only = [];
foreach (array_filter(explode(',', (string)$opt['class'])) as $class) {
    if (!$found = glob("$root/src/*/$class.php")) { fwrite(STDERR, "no such class in src/: $class\n"); exit(2); }
    $only[] = $found[0];
}
$ext = $opt['branches'] ? 'xdebug' : 'pcov';
if (!is_file(ini_get('extension_dir') . "/$ext.so")) { fwrite(STDERR, "the PHP extension $ext is not installed (Debian: apt install php-$ext)\n"); exit(2); }

$work = sys_get_temp_dir() . '/talixio-coverage-' . getmypid();
foreach (['', '/ini', '/data', '/log'] as $d) mkdir($work . $d, 0777);
chmod("$work/data", 0777);
file_put_contents("$work/ini/coverage.ini", ($opt['branches'] ? "zend_extension=xdebug.so\nxdebug.mode=coverage\nopcache.enable=0\n" : "extension=pcov.so\npcov.enabled=1\npcov.directory=$root/src\n")
    . "talixio.coverage_dir=$work/data\ntalixio.coverage_only=" . implode(':', $only) . "\nauto_prepend_file=" . __DIR__ . "/coverage/record.php\n");
$env = ['PHP_INI_SCAN_DIR' => ":$work/ini", 'TALIXIO_TEST_ROUTER' => __DIR__ . '/coverage/router.php'] + getenv();

// 1. the tests, --jobs at a time; the oldest ones (run.php) first, they take the longest
$todo = array_map(fn($f) => [$f, '--core'], $files ?: [__DIR__ . '/run.php', ...glob(__DIR__ . '/more/*.php')]);
$running = $failed = [];
while ($todo || $running) {
    while ($todo && count($running) < (int)$opt['jobs']) {
        $cmd = array_shift($todo);
        $name = basename($cmd[0], '.php');
        $running[$name] = proc_open([PHP_BINARY, ...$cmd], [['file', '/dev/null', 'r'], ['file', "$work/log/$name", 'w'], ['file', "$work/log/$name", 'a']], $pipes, $root, $env);
    }
    usleep(100000);
    foreach ($running as $name => $p) if (!($s = proc_get_status($p))['running']) { if ($s['exitcode'] !== 0) $failed[] = $name; unset($running[$name]); }
}
foreach ($failed as $name) echo "FAILED $name\n" . implode("\n", preg_grep('/^(FAIL|PHP Fatal)/', file("$work/log/$name", FILE_IGNORE_NEW_LINES))) . "\n";

// 2. every class loaded once, so that one no test touches counts as 0 % instead of being left out
$before = glob("$work/data/*");
$p = proc_open([PHP_BINARY, __DIR__ . '/coverage/load.php'], [2 => ['file', "$work/log/load", 'w']], $pipes, $root, $env);
proc_close($p);
$loaded = array_values(array_diff(glob("$work/data/*"), $before));

// 3. the sum: [covered?] per line and per branch
$lines = $ways = [];
foreach (array_merge($before, $loaded) as $f) {
    [$l, $w] = unserialize((string)file_get_contents($f), ['allowed_classes' => false]);
    $counts = !in_array($f, $loaded, true);
    foreach ([[&$lines, $l], [&$ways, $w]] as [&$sum, $part]) foreach ($part as $file => $points) foreach ($points as $point => $hit) $sum[$file][$point] = ($sum[$file][$point] ?? false) || ($hit && $counts);
    unset($sum);
}
$pct = fn(array $p): string => $p ? sprintf('%5.1f %%', 100 * count(array_filter($p)) / count($p)) : '      -';
$row = fn(string $name, array $l, array $w) => printf("%-44s %s of %5d lines%s\n", $name, $pct($l), count($l), $opt['branches'] ? sprintf('   %s of %5d branches', $pct($w), count($w)) : '');
ksort($lines);
$folders = [];
foreach ($lines as $file => $l) {
    $w = $ways[$file] ?? [];
    $row($file, $l, $w);
    foreach ([dirname($file), ''] as $group) {
        $folders[$group] ??= [[], []];
        array_push($folders[$group][0], ...array_values($l));
        array_push($folders[$group][1], ...array_values($w));
    }
}
echo "\n";
foreach ($folders as $name => [$l, $w]) if ($name !== '' && $name !== '.') $row($name . '/', $l, $w);
$row('all of src/', ...$folders['']);
if ($only) foreach ($lines as $file => $l) {
    ksort($l);
    echo "\n$file, lines no test reaches: " . implode(' ', array_keys(array_filter($l, fn($hit) => !$hit))) . "\n";
    $half = [];
    foreach ($ways[$file] ?? [] as $way => $hit) if (!$hit) $half[(int)substr((string)strrchr($way, '@'), 1)] = true;
    ksort($half);
    if ($half) echo "lines with a branch no test takes: " . implode(' ', array_keys($half)) . "\n";
}
if (!getenv('TALIXIO_COVERAGE_KEEP')) exec('rm -rf ' . escapeshellarg($work)); else echo "\nkept: $work\n";
exit($failed ? 1 : 0);
