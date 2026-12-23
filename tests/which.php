<?php
declare(strict_types=1);
// Which tests cover a class: php tests/which.php AgentHub   (the file named after it first, then those that name it most)
$class = $argv[1] ?? '';
if (!preg_match('/^\w+$/', $class) || !is_file(dirname(__DIR__) . "/src/$class.php")) { fwrite(STDERR, "usage: php tests/which.php <a class of src/, e.g. AgentHub>\n"); exit(2); }
$found = [];
foreach (array_merge([__DIR__ . '/run.php'], glob(__DIR__ . '/more/*.php')) as $f) {
    // the class by its name, or by App's method that gives it: $app->agentHub()
    $n = preg_match_all('/\b' . $class . '\b|->' . lcfirst($class) . '\(\)/', (string)file_get_contents($f));
    $own = str_starts_with(basename($f), strtolower((string)preg_replace('/(?<!^)[A-Z]/', '_$0', $class)));
    if ($n || $own) $found[substr($f, strlen(dirname(__DIR__)) + 1)] = $own ? 1000 + $n : $n;
}
arsort($found);
foreach (array_slice($found, 0, 15, true) as $f => $n) printf("%4d  %s\n", $n % 1000, $f);
if (!$found) { echo "No test names $class.\n"; exit(1); }
