<?php
declare(strict_types=1);
// install-stack.sh on a machine without Docker: Compose 2 has another package name on Ubuntu, in Docker's repository and
// on Debian 13. The block is run with stand-ins for apt-get, systemctl and docker.
require_once __DIR__ . '/../helpers.php';

$stack = (string)file_get_contents(dirname(__DIR__, 2) . '/deploy/docker/install-stack.sh');
preg_match('/\n(if ! command -v docker .*?\nfi\n)/s', $stack, $m);
check('stack compose: the block is found', isset($m[1]));
$d = test_dir('stack_compose');
$run = function (string $has) use ($d, $m): array {
    $h = "$d/" . ($has ?: 'none'); mkdir("$h/bin", 0777, true);
    $bin = [
        'apt-get' => "for a; do :; done\ncase \"\$a\" in docker-compose*) echo \"\$a\" >> $h/tried; [ \"\$a\" = '$has' ] || exit 100; : > $h/compose ;; esac",
        'docker' => "[ -e $h/compose ]",
        'systemctl' => ':',
    ];
    foreach ($bin as $name => $body) { file_put_contents("$h/bin/$name", "#!/bin/sh\n$body\n"); chmod("$h/bin/$name", 0755); }
    file_put_contents("$h/run.sh", "set -euo pipefail\nsay() { :; }\n{$m[1]}echo went on\n");
    exec('PATH=' . escapeshellarg("$h/bin:/usr/bin:/bin") . ' bash ' . escapeshellarg("$h/run.sh") . ' 2>&1', $o, $rc);
    return [$rc, implode("\n", $o), file("$h/tried", FILE_IGNORE_NEW_LINES)];
};
foreach (['docker-compose-v2' => 1, 'docker-compose-plugin' => 2, 'docker-compose' => 3] as $name => $tries) {
    [$rc, $out, $tried] = $run($name);
    check("stack compose: $name is found, and nothing after it is asked", $rc === 0 && str_contains($out, 'went on') && count($tried) === $tries, "$rc $out " . implode(' ', $tried));
}
[$rc, $out] = $run('');
check('stack compose: without any of them it stops and says why', $rc === 1 && str_contains($out, 'Docker Compose 2') && !str_contains($out, 'went on'), "$rc $out");
