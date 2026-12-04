<?php
declare(strict_types=1);
// 1.72.23 (the assessor's night plan, item 3): on a host that restricts unprivileged user namespaces (Ubuntu 24.04 and
// later: kernel.apparmor_restrict_unprivileged_userns=1), the sandbox's bubblewrap needs an AppArmor profile. install.sh
// has installed one since the sandboxed shell came; install-stack.sh (Docker) now installs the same one, under the same
// condition, and never changes the setting itself. A host without the setting (Debian) is left as it is.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$one = (string)file_get_contents("$root/install.sh");
$stack = (string)file_get_contents("$root/deploy/docker/install-stack.sh");
$profile = fn(string $s) => preg_match("/<<'AA'\n(.*?)\nAA\n/s", $s, $m) ? $m[1] : '';
check('stack apparmor: install-stack.sh installs the same bubblewrap profile as install.sh', $profile($one) !== '' && $profile($stack) === $profile($one), $profile($stack));
check('stack apparmor: only where the host restricts user namespaces and no profile for bubblewrap is there yet',
    str_contains($stack, '[ "$(cat /proc/sys/kernel/apparmor_restrict_unprivileged_userns 2>/dev/null)" = 1 ] && ! grep -rqs \'bwrap\' /etc/apparmor.d/ 2>/dev/null')
    && str_contains($stack, 'apparmor_parser -r /etc/apparmor.d/talixio-bwrap'));
check('stack apparmor: the setting itself is never changed', !preg_match('/sysctl\s+(-w|--write)|>\s*\/proc\/sys|apparmor_restrict_unprivileged_userns\s*=\s*0/', $stack));
exec('bash -n ' . escapeshellarg("$root/deploy/docker/install-stack.sh") . ' 2>&1', $o, $rc);
check('stack apparmor: the script still parses', $rc === 0, implode("\n", $o));

// the block itself, run with the host's files moved to a test directory: the profile written and loaded on a restricting
// host, nothing done on one that does not restrict or that already has a profile for bubblewrap
$d = test_dir('stack_apparmor');
preg_match('/\n(# the sandbox.*?\nfi\n)/s', $stack, $m);
$block = $m[1] ?? '';
check('stack apparmor: the block is found', $block !== '');
$run = function (string $restrict, bool $existing) use ($d, $block): array {
    $h = "$d/h" . bin2hex(random_bytes(3)); @mkdir("$h/proc", 0777, true); @mkdir("$h/aa", 0777, true); @mkdir("$h/bin", 0777, true);
    if ($restrict !== '') file_put_contents("$h/proc/restrict", $restrict);
    if ($existing) file_put_contents("$h/aa/bwrap", "profile bwrap /usr/bin/bwrap flags=(unconfined) { userns, }\n");
    file_put_contents("$h/bin/apparmor_parser", "#!/bin/sh\necho \"\$@\" >> $h/parser.log\n"); chmod("$h/bin/apparmor_parser", 0755);
    $code = strtr($block, ['/proc/sys/kernel/apparmor_restrict_unprivileged_userns' => "$h/proc/restrict", '/etc/apparmor.d' => "$h/aa"]);
    file_put_contents("$h/run.sh", "set -euo pipefail\nsay() { echo \"==> \$*\"; }\n$code");
    exec('PATH=' . escapeshellarg("$h/bin:" . getenv('PATH')) . ' bash ' . escapeshellarg("$h/run.sh") . ' 2>&1', $o, $rc);
    return [$rc, implode("\n", $o), @file_get_contents("$h/aa/talixio-bwrap"), (string)@file_get_contents("$h/parser.log")];
};
[$rc, $out, $prof, $log] = $run('1', false);
check('stack apparmor: a restricting host gets the profile, loaded', $rc === 0 && $prof !== false && str_contains($prof, 'userns,') && str_contains($log, '-r ') && str_contains($log, '/aa/talixio-bwrap'), "$rc $out $log");
[$rc, $out, $prof, $log] = $run('0', false);
check('stack apparmor: a host that does not restrict is left as it is', $rc === 0 && $prof === false && $log === '', "$rc $out");
[$rc, $out, $prof, $log] = $run('', false);
check('stack apparmor: nor one without the setting (Debian)', $rc === 0 && $prof === false && $log === '', "$rc $out");
[$rc, $out, $prof, $log] = $run('1', true);
check('stack apparmor: nor one that already has a profile for bubblewrap', $rc === 0 && $prof === false && $log === '', "$rc $out");

// the admin page: an assistant whose sandbox cannot start says so on its row (Fleet::list tries bubblewrap, tests/more/fleet.php)
$js = (string)file_get_contents("$root/web/admin/admin.js");
check('stack apparmor: the admin page says when an assistant\'s sandbox cannot start', str_contains($js, 'p.sandbox_works === false') && str_contains($js, "t('the sandbox cannot start on this server')"));
check('stack apparmor: with bubblewrap\'s words, and install-stack.sh named only where the host restricts (1.72.25)', str_contains($js, 'p.sandbox_error')
    && (bool)preg_match("/p\\.sandbox_apparmor \\? [^:]*t\\('run install-stack\\.sh once'\\)/", $js));
