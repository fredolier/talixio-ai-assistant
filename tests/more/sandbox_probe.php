<?php
// 1.72.26 (the assessor, after the owner ran the admin page's sandbox check by hand on Debian 13): the check was its own
// hand-written bubblewrap line, without the /lib64 link the real sandbox makes, so on every merged-/usr image /bin/true
// could not be found ("bwrap: execvp /bin/true: No such file or directory", exit 1) and every assistant read "the sandbox
// cannot start". The check is now the real sandbox's command line (Shell::argv), run inside the assistant's container by
// "talixio sandbox-check"; and only bubblewrap's own failure (namespace, mount, permission) counts as "cannot start".
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, Fleet, Shell};

$root = dirname(__DIR__, 2);
$d = test_dir('sandbox_probe');
$keep = [];
$env = function (array $vars) use (&$keep) { foreach ($vars as $k => $v) { if (!array_key_exists($k, $keep)) $keep[$k] = getenv($k); $v === null ? putenv($k) : putenv("$k=$v"); } };
$env(['TALIXIO_DATA_DIR' => "$d/data", 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_SHELL' => 'auto',
    'TALIXIO_INSTANCE' => 'alice', 'TALIXIO_SANDBOX' => null]);
$cli = fn(): array => [exec('php ' . escapeshellarg("$root/bin/talixio") . ' sandbox-check 2>&1', $o, $rc), $rc, implode("\n", $o)];

// ---- the admin page runs the assistant's own check, not a list of its own ----
check('sandbox probe: the admin page runs talixio sandbox-check in the container, no bubblewrap line of its own',
    Fleet::SANDBOX_PROBE === ['php', '/opt/talixio/bin/talixio', 'sandbox-check'], json_encode(Fleet::SANDBOX_PROBE));

// ---- the check is the real sandbox's command line ----
$args = "$d/args";
$fake = "$d/fake-bwrap";
$fakeSays = function (string $words, int $code) use ($fake, $args) {
    file_put_contents($fake, "#!/bin/sh\nprintf '%s\\n' \"\$@\" > " . escapeshellarg($args) . "\n" . ($words !== '' ? 'echo ' . escapeshellarg($words) . " >&2\n" : '') . "exit $code\n");
    chmod($fake, 0755);
};
$fakeSays('', 0);
Shell::$binaryOverride = $fake;
$app = App::fromEnv();
$probe = method_exists(Shell::class, 'probe') ? fn() => Shell::probe($app) : fn() => [null, 'no Shell::probe'];
[$works] = $probe();
$ran = file_exists($args) ? explode("\n", rtrim((string)file_get_contents($args), "\n")) : [];
$real = array_slice($app->shell()->argv('exit 0', false), 1);
check('sandbox probe: what it runs is the real sandbox\'s command line (Shell::argv), so the two cannot drift apart', $works === true && $ran === $real, json_encode([$works, array_slice($ran, 0, 6)]));
check('sandbox probe: with the links a merged-/usr system needs (/lib64 here: the missing one)', !is_link('/lib64') || str_contains(implode(' ', $ran), '--symlink usr/lib64 /lib64'));

// ---- only bubblewrap's own failure is "cannot start" ----
$fakeSays('bwrap: execvp /bin/true: No such file or directory', 1);
[$works, $out] = $probe();
check('sandbox probe: a program not found inside the sandbox is not "cannot start" (it started)', $works !== false, json_encode([$works, $out]));
$fakeSays('bwrap: setting up uid map: Permission denied', 1);
[$works, $out] = $probe();
check('sandbox probe: bubblewrap refused a namespace is "cannot start", in its words', $works === false && str_contains((string)$out, 'setting up uid map: Permission denied'), json_encode([$works, $out]));
$fakeSays('bwrap: Can\'t mount proc on /newroot/proc: Operation not permitted', 1);
check('sandbox probe: and so is a mount it was refused', $probe()[0] === false);
Shell::$binaryOverride = "$d/none";
check('sandbox probe: no bubblewrap is "unknown", not "cannot start"', $probe()[0] === null);
Shell::$binaryOverride = null;

// ---- for real, where bubblewrap can start here (this container, CI's runner) ----
$old = ['bwrap', '--ro-bind', '/usr', '/usr', '--symlink', 'usr/bin', '/bin', '--symlink', 'usr/lib', '/lib', '--proc', '/proc', '--dev', '/dev', '--unshare-all', '--die-with-parent', '/bin/true'];
exec(implode(' ', array_map('escapeshellarg', $old)) . ' 2>&1', $oldOut, $oldRc);
if (Shell::binary() !== null && is_link('/lib64') && $oldRc === 1 && str_contains(implode("\n", $oldOut), 'execvp /bin/true: No such file or directory')) {
    // the owner's report replayed: the old line fails here exactly as on their Debian 13
    [, $rc, $txt] = $cli();
    check('sandbox probe: where the old check said "execvp /bin/true: No such file or directory", talixio sandbox-check starts the sandbox', $rc === 0, "exit $rc: $txt");
} else echo "  (sandbox probe: the old check does not fail this way here, not replayed: exit $oldRc " . implode(' ', $oldOut) . ")\n";
$env(['TALIXIO_SANDBOX' => 'off']);
[, $rc, $txt] = $cli();
check('sandbox probe: an assistant whose sandbox is off answers "unknown" (3), not "cannot start"', $rc === 3, "exit $rc: $txt");

// ---- Fleet reads the exit codes: 0 starts, 1 cannot start, anything else unknown ----
$fl = (string)file_get_contents("$root/src/Fleet/Fleet.php");
check('sandbox probe: the admin page maps 0 / 1 / other to starts / cannot start / unknown',
    str_contains($fl, '$works = match ($code) { 0 => true, 1 => false, default => null };'));

foreach ($keep as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");

// ---- elsewhere the row words it neutrally and points to the FAQ (install-stack.sh only where the host restricts) ----
$js = (string)file_get_contents("$root/web/admin/admin.js");
check('sandbox probe: without the host restriction, the row points to the FAQ instead of install-stack.sh',
    str_contains($js, "p.sandbox_apparmor ? ' (' + esc(t('run install-stack.sh once')) + ')' : ' (' + esc(t('see the FAQ, Several people on one server')) + ')'"));
