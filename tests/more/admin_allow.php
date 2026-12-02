<?php
// 1.69.4 (the assessor): since 1.68.3 the admin page sees the real visitor behind a second proxy, so an allowed address
// that is a proxy's own (with TALIXIO_TRUSTED_PROXIES=private: any private address or range) now lets in only people on
// that network, where it used to let in everyone coming through the proxy. An owner was locked out that way. The page
// warns about such entries, and the server has a documented way to empty the list.
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';

use Talixio\AdminWeb;
use Talixio\Auth;

$root = dirname(__DIR__, 2);
require_once "$root/src/autoload.php";
$was = getenv('TALIXIO_TRUSTED_PROXIES');

// 1.69.5 (the assessor): only the hops this request came through as a trusted proxy are flagged, not every private
// entry. The owner's list, behind their proxy 10.10.10.3, then Caddy (172.18.0.2): only 10.10.10.3 is a proxy's own.
$srv = $_SERVER;
putenv('TALIXIO_TRUSTED_PROXIES=private');
$_SERVER['REMOTE_ADDR'] = '172.18.0.2'; $_SERVER['HTTP_X_FORWARDED_FOR'] = '192.168.0.5, 10.10.10.3';
$hops = method_exists(Auth::class, 'proxyHops') ? Auth::proxyHops() : null;
check('admin allowlist: the proxies a request came through are Caddy and the outer proxy, not the visitor', $hops === ['172.18.0.2', '10.10.10.3'] && Auth::clientIp() === '192.168.0.5', json_encode([$hops, Auth::clientIp()]));
$pe = fn(array $l) => $hops === null ? null : AdminWeb::proxyEntries($l, $hops);
check('admin allowlist: the owner\'s list through 10.10.10.3 flags only 10.10.10.3, not 192.168.0.0/24', $pe(['10.10.10.3', '192.168.0.0/24']) === ['10.10.10.3'], json_encode($pe(['10.10.10.3', '192.168.0.0/24'])));
check('admin allowlist: a range holding a hop is flagged; a list without the proxy flags nothing', $pe(['10.10.10.0/24']) === ['10.10.10.0/24'] && $pe(['192.168.0.0/24', '203.0.113.0/24', 'fd12::/16']) === [], json_encode([$pe(['10.10.10.0/24']), $pe(['192.168.0.0/24', '203.0.113.0/24', 'fd12::/16'])]));
$_SERVER['HTTP_X_FORWARDED_FOR'] = '';
check('admin allowlist: with no forwarded header, nothing was walked past', method_exists(Auth::class, 'proxyHops') && Auth::proxyHops() === []);
$_SERVER['REMOTE_ADDR'] = '203.0.113.9'; $_SERVER['HTTP_X_FORWARDED_FOR'] = '10.10.10.3';
check('admin allowlist: an untrusted sender\'s forwarded header names no proxy', method_exists(Auth::class, 'proxyHops') && Auth::proxyHops() === [] && Auth::clientIp() === '203.0.113.9');
$_SERVER['REMOTE_ADDR'] = '172.18.0.2'; $_SERVER['HTTP_X_FORWARDED_FOR'] = '10.0.0.7, 10.10.10.3';
check('admin allowlist: when every hop is private, the address settled on is not counted as a proxy', method_exists(Auth::class, 'proxyHops') && Auth::proxyHops() === ['172.18.0.2', '10.10.10.3'] && Auth::clientIp() === '10.0.0.7', json_encode(method_exists(Auth::class, 'proxyHops') ? Auth::proxyHops() : null));
$_SERVER = $srv;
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
