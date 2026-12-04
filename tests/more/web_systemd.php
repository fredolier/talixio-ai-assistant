<?php
declare(strict_types=1);
// 1.72.7 (FrankenPHP step 1d, docs/design/frankenphp.md): on a single server (install.sh, systemd), the web app starts
// through deploy/talixio-web.sh like the container does, so TALIXIO_WEB_SERVER in /etc/talixio/talixio.env picks the
// server. The default stays php -S, with exactly the command the unit ran before. install.sh never downloads FrankenPHP:
// with frankenphp chosen and no usable binary, it stops before restarting anything.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$d = test_dir('web-systemd');
$unit = (string)@file_get_contents("$root/deploy/talixio-web.service");
$lines = array_filter(array_map('trim', explode("\n", $unit)), fn($l) => $l !== '' && $l[0] !== '#');
$kv = []; foreach ($lines as $l) if (str_contains($l, '=')) { [$k, $v] = explode('=', $l, 2); $kv[$k][] = $v; }
$envs = []; foreach ($kv['Environment'] ?? [] as $e) { [$k, $v] = explode('=', $e, 2); $envs[$k] = $v; }

// the unit
check('web systemd: the unit starts the launcher', ($kv['ExecStart'] ?? []) === ['/bin/sh /opt/talixio/deploy/talixio-web.sh'], json_encode($kv['ExecStart'] ?? null));
check('web systemd: the unit names the code folder and the system PHP', ($envs['TALIXIO_ROOT'] ?? '') === '/opt/talixio' && ($envs['TALIXIO_PHP'] ?? '') === '/usr/bin/php'
    && ($envs['TALIXIO_FRANKENPHP'] ?? '') === '/usr/local/bin/frankenphp', json_encode($envs));
check('web systemd: the unit does not choose the server (the default stays php -S)', !isset($envs['TALIXIO_WEB_SERVER']));
check('web systemd: the unit keeps its user, config and confinement', ($kv['User'] ?? []) === ['talixio'] && ($kv['EnvironmentFile'] ?? []) === ['/etc/talixio/talixio.env']
    && ($kv['NoNewPrivileges'] ?? []) === ['true'] && ($kv['ProtectSystem'] ?? []) === ['full'] && ($kv['PrivateTmp'] ?? []) === ['true']
    && ($envs['PHP_CLI_SERVER_WORKERS'] ?? '') === '10');

// the unit's environment, run through the launcher with stand-in programs: the same php -S command as before 1.72.7
$bin = "$d/bin"; @mkdir($bin);
foreach (['php' => "$bin/system-php", 'frankenphp' => "$bin/frankenphp"] as $name => $path) {
    file_put_contents($path, "#!/bin/sh\necho \"$name \$*\" > \"$d/started.txt\"\n"); chmod($path, 0755);
}
// a php first on the PATH (the unit's PATH starts with the talixio user's own folder): it must not be the one run
file_put_contents("$bin/php", "#!/bin/sh\necho 'php from PATH' > \"$d/started.txt\"\n"); chmod("$bin/php", 0755);
$run = function (array $env) use ($root, $bin, $d, $envs) {
    @unlink("$d/started.txt");
    $env += ['TALIXIO_ROOT' => $envs['TALIXIO_ROOT'] ?? '', 'TALIXIO_PHP' => "$bin/system-php", 'TALIXIO_FRANKENPHP' => "$bin/frankenphp",
        'TALIXIO_WEB_BIND' => '127.0.0.1:8080', 'PATH' => "$bin:/usr/bin:/bin"];
    $p = proc_open(['/bin/sh', "$root/deploy/talixio-web.sh"], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, $d, $env);
    $err = stream_get_contents($pp[2]); $rc = proc_close($p);
    return [$rc, trim((string)@file_get_contents("$d/started.txt")), $err];
};
$before = 'php -d variables_order=EGPCS -d upload_max_filesize=500M -d post_max_size=510M -d memory_limit=512M -d session.upload_progress.enabled=0 -d max_execution_time=0 -S 127.0.0.1:8080 -t /opt/talixio/web/public /opt/talixio/web/router.php';
[$rc, $s] = $run([]);
check('web systemd: by default the unit runs the same php -S command as before, with the system PHP', $rc === 0 && $s === $before, $s);
[$rc, $s] = $run(['TALIXIO_WEB_SERVER' => 'frankenphp']);
check('web systemd: TALIXIO_WEB_SERVER=frankenphp in the config starts the pinned path', $rc === 0 && str_starts_with($s, 'frankenphp run --config /opt/talixio/deploy/frankenphp/Caddyfile'), $s);

// the check install.sh runs before restarting the web app
$chk = "$root/deploy/web-server-check.sh";
$check = function (string $server, string $fp) use ($chk, $d) {
    $p = proc_open(['/bin/sh', $chk, $server, $fp], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, $d, ['PATH' => '/usr/bin:/bin', 'TALIXIO_ROOT' => dirname(__DIR__, 2)]);
    $out = stream_get_contents($pp[1]) . stream_get_contents($pp[2]); $rc = proc_close($p);
    return [$rc, $out];
};
check('web systemd: the server check is there', is_file($chk));
[$rc] = $check('php', "$d/none");
check('web systemd: php needs nothing more', $rc === 0);
[$rc, $o] = $check('apache', "$d/none");
check('web systemd: another server name is refused', $rc === 2 && str_contains($o, 'php or frankenphp'), $o);
[$rc, $o] = $check('frankenphp', "$d/none");
check('web systemd: frankenphp without its binary is refused, and nothing is downloaded', $rc === 1 && str_contains($o, "$d/none") && str_contains($o, 'TALIXIO_WEB_SERVER=php'), $o);
// a binary whose PHP is the plain command line (not thread-safe): refused by the PHP check
file_put_contents("$bin/fp-nts", "#!/bin/sh\n[ \"\$1\" = php-cli ] && { shift; exec php \"\$@\"; }\n[ \"\$1\" = version ] && echo 'FrankenPHP v0 (stand-in)'\n"); chmod("$bin/fp-nts", 0755);
[$rc, $o] = $check('frankenphp', "$bin/fp-nts");
check('web systemd: frankenphp whose PHP is not thread-safe is refused', PHP_ZTS || ($rc === 1 && str_contains($o, 'thread-safe')), $o);
// a binary whose PHP passes: accepted
file_put_contents("$bin/fp-ok", "#!/bin/sh\n[ \"\$1\" = php-cli ] && exit 0\n[ \"\$1\" = version ] && echo 'FrankenPHP v0 (stand-in)'\n"); chmod("$bin/fp-ok", 0755);
[$rc, $o] = $check('frankenphp', "$bin/fp-ok");
check('web systemd: frankenphp whose PHP passes is accepted', $rc === 0, $o);
// the PHP check itself, with this PHP: an extension list like the image's, thread safety, the PHP2Shell version
$p = proc_open([PHP_BINARY, "$root/deploy/frankenphp/check.php"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp);
$o = stream_get_contents($pp[1]) . stream_get_contents($pp[2]); $rc = proc_close($p);
check('web systemd: the PHP check refuses a PHP that is not thread-safe', PHP_ZTS || ($rc === 1 && str_contains($o, 'thread-safe')), $o);
$df = (string)file_get_contents("$root/deploy/docker/base.Dockerfile"); $ck = (string)@file_get_contents("$root/deploy/frankenphp/check.php");
preg_match('/foreach \(\[([^\]]+)\] as \$e\) if \(!extension_loaded/', $df, $m1); preg_match('/\[([^\]]+)\]/', $ck, $m2);
check('web systemd: the PHP check asks for the same extensions as the image build', ($m1[1] ?? 'a') === ($m2[1] ?? 'b'), ($m1[1] ?? '') . ' | ' . ($m2[1] ?? ''));

// install.sh
$inst = (string)file_get_contents("$root/install.sh");
check('web systemd: install.sh takes --web-server and writes it to the config', str_contains($inst, '--web-server) WEB_SERVER_ARG=')
    && (bool)preg_match('/TALIXIO_WEB_SERVER=\$WEB_SERVER_ARG/', $inst));
$ckAt = strpos($inst, 'deploy/web-server-check.sh'); $rsAt = strpos($inst, 'systemctl restart talixio-worker talixio-web');
check('web systemd: install.sh checks the chosen server before it restarts anything', $ckAt !== false && $rsAt !== false && $ckAt < $rsAt);
check('web systemd: install.sh never downloads FrankenPHP', !preg_match('/(curl|wget)[^\n]*frankenphp/i', $inst));
$ex = (string)file_get_contents("$root/config/talixio.env.example");
check('web systemd: the example config documents the setting, commented out (php -S stays the default)', (bool)preg_match('/^# TALIXIO_WEB_SERVER=php$/m', $ex) && !preg_match('/^TALIXIO_WEB_SERVER=/m', $ex));

// 1.72.11: the FAQ's checksums come from one download made while writing it; the owner also compares them with the
// digest GitHub shows on the release page, and stops if they differ.
foreach (['English/Installing and updating/Installing Talixio.md' => ['releases/tag/v1.14.0', 'digest', 'stop', 'one download'],
          'Français/Installation et mises à jour/Installer Talixio.md' => ['releases/tag/v1.14.0', 'empreinte', 'arrêtez', 'un seul téléchargement']] as $faq => $words) {
    $t = (string)@file_get_contents("$root/docs/faq/$faq");
    $at = strpos($t, 'releases/tag/v1.14.0');
    $near = $at === false ? '' : substr($t, max(0, $at - 400), 800);
    check("web systemd: the FAQ ($faq) asks to compare the checksum with GitHub's release page, and to stop if they differ",
        $near !== '' && !array_filter($words, fn($w) => stripos($near, $w) === false), $near);
}
