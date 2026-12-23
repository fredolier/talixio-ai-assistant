<?php
declare(strict_types=1);
// 1.234.2: src/ is sorted in folders by subject, one namespace for all: each file holds the class of its name, no name is used
// twice (the autoloader knows a class by its name alone), and every folder is described in src/README.md.
require_once __DIR__ . '/../helpers.php';

$src = dirname(__DIR__, 2) . '/src';
$where = $twice = $other = [];
foreach (src_files() as $f) {
    $rel = substr($f, strlen($src) + 1);
    if ($rel === 'autoload.php') continue;
    $name = basename($f, '.php');
    if (isset($where[$name])) $twice[] = "$rel, {$where[$name]}";
    $where[$name] = $rel;
    $code = (string)file_get_contents($f);
    if (!preg_match('/^namespace Talixio;$/m', $code) || !preg_match('/^(?:final |abstract |readonly )*(?:class|interface|enum|trait) ' . $name . '\b/m', $code) || substr_count($rel, '/') !== 1) $other[] = $rel;
}
check('src: every class is in a folder, in a file of its name, in the namespace Talixio', count($where) >= 160 && $other === [], implode(' ', $other));
check('src: no class name is used twice', $twice === [], implode(' ', $twice));
$lost = array_filter(array_keys($where), fn($c) => !class_exists("Talixio\\$c") && !interface_exists("Talixio\\$c") && !enum_exists("Talixio\\$c"));
check('src: every class is found by its name', $lost === [], implode(' ', $lost));
$readme = (string)file_get_contents("$src/README.md");
$unsaid = array_filter(array_unique(array_map('dirname', $where)), fn($d) => !str_contains($readme, "| `$d` |"));
check('src: every folder is in src/README.md', $unsaid === [], implode(' ', $unsaid));
// a path written from a class's own folder must not have stayed one level short when the classes moved
$short = [];
foreach (src_files() as $f) if (basename($f) !== 'autoload.php') foreach (file($f) as $i => $l) if (preg_match('/dirname\(__DIR__\) \. .\/(bin|docs|deploy|web|config|VERSION)/', $l)) $short[] = basename($f) . ':' . ($i + 1);
check('src: the project\'s root is two folders up from a class', $short === [], implode(' ', $short));
