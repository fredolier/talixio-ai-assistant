<?php
declare(strict_types=1);
// 1.234.1: every setting the code reads can be found by the person: on the Settings page, or in config/talixio.env.example.
// And one address per provider: the ones Config names are not written again elsewhere.
require_once __DIR__ . '/../helpers.php';
use Talixio\Config;

$root = dirname(__DIR__, 2);
preg_match_all('/\$e\(\'([A-Z0-9_]+)\'/', (string)file_get_contents("$root/src/Core/Config.php"), $m);
$read = array_values(array_unique($m[1]));
$example = (string)file_get_contents("$root/config/talixio.env.example"); $page = (string)file_get_contents("$root/src/Core/Settings.php");
$lost = array_filter($read, fn($k) => !preg_match("/^(# )?$k=/m", $example) && !str_contains($page, "'$k'"));
check('settings: each one read is on the Settings page or in the example file', count($read) > 180 && $lost === [], count($read) . ' ' . implode(' ', $lost));

$again = [];
foreach (src_files() as $f) if (basename($f) !== 'Config.php') foreach (file($f) as $i => $l) {
    foreach ([Config::OPENAI_API, Config::ANTHROPIC_API, Config::GITHUB_API] as $u) if (str_contains($l, "'$u") || str_contains($l, "\"$u")) $again[] = basename($f) . ':' . ($i + 1);
}
check('settings: a provider\'s address is written once, in Config', $again === [], implode(' ', $again));
