<?php
// S3 (Q25, the review of the PHP `@` lines and app.js's silent catch blocks): the ones that hid a security-relevant
// failure now say it or refuse. Each check replays the failure that used to pass unnoticed.
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, JsonFile};

$root = dirname(__DIR__, 2);
require_once "$root/src/autoload.php";
$d = test_dir('silent');

// ---- 1. the admin page: an admin.json that does not read was taken as no admin at all ----
// AdminWeb::conf() read it with `@` and `?: []`: a file cut short or edited by hand gave an empty configuration, so the
// allowed addresses were gone, the page offered its first setup, and hash_equals('', '') let anyone through that setup
// with an empty code: a new password and authenticator, i.e. the admin page taken over. At the next start, boot()
// replaced the file with a new setup code, which lost the owner's password and allowed addresses without a word.
mkdir("$d/adm", 0700, true);
$broken = '{"password_hash":"' . password_hash('a long admin password', PASSWORD_DEFAULT) . '","totp_secret":"JBSWY3DPEHPK3PXP","gen":"g1","allow_ips":["203.0.113.0/24"]';
file_put_contents("$d/adm/admin.json", $broken);
$port = free_port();
$env = ['TALIXIO_ADMIN_DIR' => "$d/adm", 'TALIXIO_AGENT_URL' => 'http://127.0.0.1:9', 'TALIXIO_AGENT_TOKEN' => str_repeat('k', 40), 'PATH' => getenv('PATH')];
if (getenv('PHP_INI_SCAN_DIR') !== false) $env['PHP_INI_SCAN_DIR'] = getenv('PHP_INI_SCAN_DIR');
$router = "$d/router.php";
file_put_contents($router, "<?php\nif (\$x = ini_get('auto_prepend_file')) require_once \$x;\nreturn require " . var_export("$root/deploy/docker/admin.php", true) . ";\n");
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $d, $router], [0 => ['file', '/dev/null', 'r'], 1 => ['file', "$d/admin-web.log", 'w'], 2 => ['file', "$d/admin-web.log", 'a']], $pp, null, $env);
wait_port($port);
$call = function (string $path, ?array $body = null) use ($port): array {
    $ch = curl_init("http://127.0.0.1:$port$path");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ['X-Talixio: 1', 'Content-Type: application/json']]
        + ($body === null ? [] : [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body)]));
    $out = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$code, $out];
};
[$c, $b] = $call('/api/setup', ['setup_code' => '']);
check('silent: a broken admin.json does not open the first setup to anyone (empty setup code)', $c !== 200 && !str_contains($b, 'secret'), "$c " . substr($b, 0, 120));
[$c, $b] = $call('/api/me');
check('silent: a broken admin.json does not drop the allowed addresses (the page is refused, not served as new)', $c === 503 && !str_contains($b, 'configured'), "$c " . substr($b, 0, 120));
// an admin.json with no setup code and no password (written by hand, or by an older tool): an empty code is no code
file_put_contents("$d/adm/admin.json", json_encode(['allow_ips' => []]));
[$c, $b] = $call('/api/setup', ['setup_code' => '']);
check('silent: with no setup code on file, an empty code does not pass the setup', $c === 401 && !str_contains($b, 'secret'), "$c " . substr($b, 0, 120));
proc_terminate($srv); proc_close($srv);
file_put_contents("$d/adm/admin.json", $broken);
$p = proc_open([PHP_BINARY, "$root/deploy/docker/admin.php"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $bp, null, $env);
$bootOut = stream_get_contents($bp[1]) . stream_get_contents($bp[2]); fclose($bp[1]); fclose($bp[2]); proc_close($p);
check('silent: at the start, a broken admin.json is kept as it is (not replaced by a new setup) and the log says so',
    file_get_contents("$d/adm/admin.json") === $broken && str_contains($bootOut, 'admin.json'), substr($bootOut, 0, 200));

// ---- 2. the trust state shared with Claude Code's tool process ----
// Privacy::sync() returned in silence when the shared file did not open: what the tools read (outside content, the
// level of what they saw) was then not counted for the answer, and nothing said so.
$p = proc_open([PHP_BINARY, '-r', 'require ' . var_export("$root/src/autoload.php", true) . '; Talixio\Privacy::sync(' . var_export("$d/no-such-folder/.trust", true) . ');'],
    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $sp);
$syncOut = stream_get_contents($sp[1]) . stream_get_contents($sp[2]); fclose($sp[1]); fclose($sp[2]); proc_close($p);
check('silent: a trust file that does not open is said in the log (what the tools read would not count)', str_contains($syncOut, 'WARN') && str_contains($syncOut, '.trust'), $syncOut);

// ---- 3. a settings file that cannot be read was taken as empty, and replaced ----
// JsonFile::update() read it with `@`: a file there but not readable (its owner or mode changed) read as false, then as
// [], and the change was written over it: every other setting (the Europe lock, the keys, the limits) was gone.
if (function_exists('posix_geteuid') && posix_geteuid() === 0 && is_executable('/usr/bin/setpriv')) {
    mkdir("$d/jf"); chmod("$d/jf", 0777);
    file_put_contents("$d/jf/settings.json", '{"TALIXIO_EU_LOCK_MODE":"enforce","keep":"x"}'); chmod("$d/jf/settings.json", 0600);
    $code = 'require ' . var_export("$root/src/autoload.php", true) . '; try { Talixio\JsonFile::update(' . var_export("$d/jf/settings.json", true)
        . ', fn(array $s) => [$s + ["new" => 1], null]); echo "written"; } catch (\Throwable $e) { echo "refused: " . $e->getMessage(); }';
    exec('/usr/bin/setpriv --reuid=65534 --regid=65534 --clear-groups ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $o);
    $after = (string)file_get_contents("$d/jf/settings.json");
    check('silent: a settings file that cannot be read is not replaced by the one change (the others kept)',
        $after === '{"TALIXIO_EU_LOCK_MODE":"enforce","keep":"x"}' && str_contains(implode("\n", $o), 'refused'), implode(' ', $o) . ' | ' . $after);
} else {
    echo "skip silent: an unreadable settings file needs root and setpriv\n"; $GLOBALS['skips']++;
}

// ---- 4. disconnecting an account that keeps its keys ----
// Spotify, Microsoft and Google forgot their tokens with `@unlink`: when the file stayed, the account stayed connected
// and the person was not told. A file that holds keys is removed or the disconnection says it failed.
$keep = [];
foreach (['TALIXIO_DATA_DIR' => "$d/data", 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_INSTANCE' => ''] as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$app = App::fromEnv();
$throws = function (callable $f): string { try { $f(); return ''; } catch (\Throwable $e) { return $e->getMessage(); } };
$data = $app->cfg->dataDir;
mkdir("$data/spotify.json/held", 0700, true); // a path unlink() cannot remove, as root too
mkdir("$data/microsoft.json/held", 0700, true);
$sp = $throws(fn() => $app->spotify()->disconnect());
$ms = $throws(fn() => $app->microsoft()->disconnect());
check('silent: disconnecting Spotify or Microsoft says so when the keys could not be removed', str_contains($sp, 'could not be disconnected') && str_contains($ms, 'could not be disconnected'), "$sp | $ms");
exec('rm -rf ' . escapeshellarg("$data/spotify.json") . ' ' . escapeshellarg("$data/microsoft.json"));
file_put_contents("$data/spotify.json", '{"refresh_token":"r"}');
check('silent: a normal disconnection removes the file, and one with no file is fine', $throws(fn() => $app->spotify()->disconnect()) === '' && !file_exists("$data/spotify.json")
    && $throws(fn() => $app->microsoft()->disconnect()) === '');
foreach ($keep as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
