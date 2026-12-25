<?php
declare(strict_types=1);
// 1.246.0 (docs/design/client-offers.md): the command of the Debian package, against a fake docker and a fake installation:
// it installs once, then only when the version or an option changes; a first password never leaves the machine's own files.
require_once __DIR__ . '/../helpers.php';
$root = dirname(__DIR__, 2); $d = test_dir('package');
@mkdir("$d/bin"); @mkdir("$d/lib/deploy/docker", 0777, true); @symlink("$root/src", "$d/lib/src"); file_put_contents("$d/lib/VERSION", "9.0.0\n");
file_put_contents("$d/lib/deploy/docker/install-stack.sh", "#!/bin/sh\necho \"\$TALIXIO_STACK_ENV \$*\" >> $d/installs\necho 'setup code: ABC'\n[ -e $d/broken ] && exit 3\ntouch $d/up\n"); chmod("$d/lib/deploy/docker/install-stack.sh", 0755);
file_put_contents("$d/bin/docker", "#!/bin/sh\nif [ \"\$1\" = inspect ]; then [ -e $d/up ] && echo true; exit 0; fi\necho \"\$*\" >> $d/execs\ncat > $d/sent\ncat $d/answer\n"); chmod("$d/bin/docker", 0755);
file_put_contents("$d/answer", '{"changes":["new assistant ada (firm-a)"],"created":[{"client":"firm-a","id":"ada","password":"FIRST-SECRET","url":"u"}],"left":[]}' . "\n");
$cmd = 'apply';
$go = function (array $file, string ...$more) use ($root, $d, &$cmd): array {
    $p = proc_open([PHP_BINARY, "$root/packaging/talixio-assistant", $cmd, '-', ...$more], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $io, null, ['PATH' => "$d/bin:" . getenv('PATH'), 'TALIXIO_ASSISTANT_ROOT' => "$d/m", 'TALIXIO_ASSISTANT_LIB' => "$d/lib"]);
    fwrite($io[0], json_encode($file)); fclose($io[0]); $out = (string)stream_get_contents($io[1]); $code = proc_close($p);
    return [$code, json_decode($out, true) ?? [], $out];
};
$n = fn(string $f) => count(array_filter(explode("\n", (string)@file_get_contents("$d/$f"))));
$doc = ['domain' => 'firm.example.com', 'behind_proxy' => '8080', 'services' => ['search' => false], 'clients' => ['firm-a' => ['people' => ['ada' => ['name' => 'Ada']]]]];
[$c, $r] = $go($doc, '--check');
check('package: a check on a bare machine says what it would do and installs nothing', $c === 0 && count($r['changes']) === 2 && $n('installs') === 0 && $n('execs') === 0, json_encode($r));
[$c, $r] = $go(['clients' => $doc['clients']]); check('package: without a domain, a bare machine is refused', $c === 1 && str_contains($r['error'] ?? '', 'domain') && $n('installs') === 0);
[$c, $r, $out] = $go($doc); $args = (string)file_get_contents("$d/installs"); $pw = "$d/m/etc/talixio-assistant/first-passwords/ada";
check('package: it installs with the file\'s options, its own settings file kept in /etc', $c === 0 && str_contains($args, 'etc/talixio-assistant/stack.env --domain firm.example.com --behind-proxy 8080 --without-search --whisper-model none'), $args);
check('package: the first password is in a file of root\'s, not in the answer', !str_contains($out, 'FIRST-SECRET') && trim((string)@file_get_contents($pw)) === 'FIRST-SECRET' && (fileperms($pw) & 0777) === 0600 && (fileperms("$d/m/var/log/talixio-assistant.log") & 0777) === 0600, $out);
check('package: nor is the setup code of the admin page', !str_contains($out, 'ABC') && str_contains((string)file_get_contents("$d/m/var/log/talixio-assistant.log"), 'ABC'));
$go($doc); $go(['clients' => $doc['clients']]); check('package: again, or for another client of the machine, nothing is installed', $n('installs') === 1 && $n('execs') === 3);
file_put_contents("$d/lib/VERSION", "9.1.0\n"); $go(['clients' => $doc['clients']]);
check('package: a new version is installed, with the options kept, without turning transcription off', $n('installs') === 2 && !str_contains(explode("\n", (string)file_get_contents("$d/installs"))[1], 'whisper') && str_contains(explode("\n", (string)file_get_contents("$d/installs"))[1], '--behind-proxy 8080'));
touch("$d/broken"); file_put_contents("$d/lib/VERSION", "9.2.0\n"); [$c, $r] = $go($doc); $x = $n('execs'); unlink("$d/broken"); $go($doc);
check('package: an installation that stops is an error, and is done again the next time', $c === 1 && str_contains($r['error'] ?? '', 'exit 3') && $x === 4 && $n('installs') === 4);
[$c, $r] = $go(['clients' => ['firm-a' => ['people' => ['ada' => ['without' => ['teem']]]]]]); check('package: a mistyped feature stops it before anything', $c === 1 && str_contains($r['error'] ?? '', 'teem') && $n('execs') === 5);
file_put_contents("$d/lib/VERSION", "9.3.0\n"); $i = $n('installs'); $was = (string)file_get_contents("$d/answer"); file_put_contents("$d/answer", "ada\trunning\tu\n");
[$c, $r] = $go(['clients' => ['firm-a' => ['domain' => 'a.example.com', 'people' => ['ada' => [], 'bea' => []]]]], '--check'); file_put_contents("$d/answer", $was); file_put_contents("$d/lib/VERSION", "9.2.0\n");
check('package: a check before an update is not refused by the version there, which may not know the file\'s words', $c === 0 && $n('installs') === $i && $r['changes'][0] === 'server: version 9.3.0 (was 9.2.0)' && $r['changes'][1] === 'new assistant bea (firm-a)' && count($r['changes']) === 3, json_encode($r));
$cmd = 'mail'; [$c, $r, $out] = $go(['host' => 'smtp.example.com', 'from' => 'a@example.com', 'password' => 'MAIL-SECRET']); $ex = (string)file_get_contents("$d/execs");
check('package: the mail account goes by stdin, its password neither on a command line nor in the answer', $c === 0 && $r['changes'] === ['mail account saved'] && str_contains((string)file_get_contents("$d/sent"), 'MAIL-SECRET') && str_contains($ex, 'fleetctl.php mail') && !str_contains($ex . $out, 'MAIL-SECRET'), $out);
unlink("$d/up"); [$c, $r] = $go(['host' => 'smtp.example.com']); check('package: no mail account on a machine without a server', $c === 1 && str_contains($r['error'] ?? '', 'no assistant server'));
