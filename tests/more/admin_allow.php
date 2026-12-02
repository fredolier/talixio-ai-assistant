<?php
// 1.69.4 (the assessor): since 1.68.3 the admin page sees the real visitor behind a second proxy, so an allowed address
// that is a proxy's own (with TALIXIO_TRUSTED_PROXIES=private: any private address or range) now lets in only people on
// that network, where it used to let in everyone coming through the proxy. An owner was locked out that way. The page
// warns about such entries, and the server has a documented way to empty the list.
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';

use Talixio\AdminWeb;

$root = dirname(__DIR__, 2);
require_once "$root/src/autoload.php";
$was = getenv('TALIXIO_TRUSTED_PROXIES');

// which entries cover an address the page treats as a proxy
putenv('TALIXIO_TRUSTED_PROXIES=private');
$pe = method_exists(AdminWeb::class, 'proxyEntries') ? AdminWeb::proxyEntries(['10.10.10.3', '192.168.0.0/24', '203.0.113.0/24', '2001:4860::/32', 'fd12::/16', '192.0.0.0/8']) : null;
check('admin allowlist: with "private" proxies, private addresses and ranges (and ranges that hold some) are flagged, public ones are not',
    $pe === ['10.10.10.3', '192.168.0.0/24', 'fd12::/16', '192.0.0.0/8'], json_encode($pe));
putenv('TALIXIO_TRUSTED_PROXIES=10.10.10.3');
$pe = method_exists(AdminWeb::class, 'proxyEntries') ? AdminWeb::proxyEntries(['10.10.10.0/24', '10.10.20.0/24', '203.0.113.7']) : null;
check('admin allowlist: with listed proxies, an entry holding one of them is flagged', $pe === ['10.10.10.0/24'], json_encode($pe));
putenv('TALIXIO_TRUSTED_PROXIES');
$pe = method_exists(AdminWeb::class, 'proxyEntries') ? AdminWeb::proxyEntries(['127.0.0.1', '10.10.10.3']) : null;
check('admin allowlist: with the default (loopback) only loopback entries are flagged', $pe === ['127.0.0.1'], json_encode($pe));
$was === false ? putenv('TALIXIO_TRUSTED_PROXIES') : putenv("TALIXIO_TRUSTED_PROXIES=$was");

// locked out: the server empties the list and keeps the rest
$d = sys_get_temp_dir() . '/talixio-admin-allow-' . bin2hex(random_bytes(4));
mkdir($d, 0700);
$keep = ['password_hash' => 'h', 'totp_secret' => 'S', 'gen' => 'g1', 'allow_ips' => ['10.10.10.3', '192.168.0.0/24'], 'totp_last' => 7];
file_put_contents("$d/admin.json", json_encode($keep)); chmod("$d/admin.json", 0644);
$run = function (string $arg) use ($root, $d): array {
    $p = proc_open([PHP_BINARY, "$root/deploy/docker/admin.php", $arg], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, null, ['TALIXIO_ADMIN_DIR' => $d, 'PATH' => getenv('PATH')]);
    $out = stream_get_contents($pp[1]) . stream_get_contents($pp[2]); fclose($pp[1]); fclose($pp[2]);
    return [proc_close($p), $out];
};
[$rc, $out] = $run('clear-allow-ips');
$after = json_decode((string)file_get_contents("$d/admin.json"), true);
check('admin allowlist: "admin.php clear-allow-ips" empties the list and keeps the rest of admin.json', $rc === 0 && $after == ['allow_ips' => []] + $keep,
    "$rc $out " . json_encode($after));
check('admin allowlist: it says what it removed, and writes the file private (0600)', str_contains($out, '10.10.10.3, 192.168.0.0/24') && (fileperms("$d/admin.json") & 0777) === 0600, $out . decoct(fileperms("$d/admin.json") & 0777));
check('admin allowlist: the change is in the activity log', str_contains((string)@file_get_contents("$d/audit.log"), '"what":"allowed addresses cleared from the server"'));
[$rc] = $run('clear-allow-ips');
check('admin allowlist: run again on an empty list, it changes nothing and succeeds', $rc === 0 && json_decode((string)file_get_contents("$d/admin.json"), true)['allow_ips'] === []);

// the FAQ tells how, in both languages, next to the allowlist
foreach (['English/Administration/Several people on one server.md', 'Français/Administration/Plusieurs personnes sur un serveur.md'] as $faq)
    check("admin allowlist: the FAQ ($faq) gives the command", str_contains((string)file_get_contents("$root/docs/faq/$faq"), 'docker exec talixio-admin php /opt/talixio/deploy/docker/admin.php clear-allow-ips'));
exec('rm -rf ' . escapeshellarg($d));
