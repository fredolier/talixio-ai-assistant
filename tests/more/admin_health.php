<?php
// 1.69.3 (the assessor): the admin container's healthcheck curls it from inside the container (loopback). Once an
// owner set allowed addresses, loopback was refused like any other address, and the container stayed "unhealthy".
// A bare health answer is served to loopback only (REMOTE_ADDR itself, never a forwarded header); everyone else
// still meets the address check first, the health path included.
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$d = sys_get_temp_dir() . '/talixio-admin-health-' . bin2hex(random_bytes(4));
mkdir("$d/adm", 0700, true);
file_put_contents("$d/adm/admin.json", json_encode(['allow_ips' => ['203.0.113.0/24']]));

// another address of this machine, so a request can come from outside loopback for real
$other = '';
foreach (preg_split('/\s+/', trim((string)shell_exec('hostname -I 2>/dev/null'))) as $ip)
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !str_starts_with($ip, '127.')) { $other = $ip; break; }

$port = free_port();
$env = ['TALIXIO_ADMIN_DIR' => "$d/adm", 'TALIXIO_AGENT_URL' => 'http://127.0.0.1:9', 'TALIXIO_AGENT_TOKEN' => str_repeat('k', 40),
    'TALIXIO_BASE_PATH' => 'admin', 'TALIXIO_TRUSTED_PROXIES' => 'private', 'PATH' => getenv('PATH')];
if (getenv('PHP_INI_SCAN_DIR') !== false) $env['PHP_INI_SCAN_DIR'] = getenv('PHP_INI_SCAN_DIR');
$router = "$d/router.php";
file_put_contents($router, "<?php\nif (\$x = ini_get('auto_prepend_file')) require_once \$x;\nreturn require " . var_export("$root/deploy/docker/admin.php", true) . ";\n");
$p = proc_open([PHP_BINARY, '-S', "0.0.0.0:$port", '-t', $d, $router], [0 => ['file', '/dev/null', 'r'], 1 => ['file', "$d/log", 'w'], 2 => ['file', "$d/log", 'a']], $pp, null, $env);
wait_port($port);

$get = function (string $host, string $path, array $headers = []) use ($port): array {
    $ch = curl_init("http://$host:$port$path");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => $headers]);
    $body = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$code, $body];
};

[$c, $b] = $get('127.0.0.1', '/health');
check('admin health: with allowed addresses set, loopback gets 200 "ok" on the health path', $c === 200 && $b === 'ok', "$c " . substr($b, 0, 80));
[$c] = $get('127.0.0.1', '/');
check('admin health: loopback is still refused everywhere else', $c === 403, (string)$c);
[$c, $b] = $get('127.0.0.1', '/health', ['X-Forwarded-For: 198.51.100.20']);
check('admin health: a request forwarded through loopback is not loopback (it meets the address check)', $c === 403, "$c $b");
check('admin health: this machine has an address outside loopback to test from', $other !== '');
if ($other !== '') {
    $codes = [];
    foreach (['/health', '/', '/icon.svg', '/api/me'] as $path) $codes[$path] = $get($other, $path)[0];
    check('admin health: a non-loopback address still gets 403 everywhere, the health path included', array_unique(array_values($codes)) === [403], json_encode($codes));
}
// the stack's healthcheck asks for it
check('admin health: the compose healthcheck of the admin page uses the health path',
    (bool)preg_match('~container_name: talixio-admin.*?healthcheck:[^\n]*http://127\.0\.0\.1:8080/health"~s', (string)file_get_contents("$root/deploy/docker/compose.yml")));

proc_terminate($p); proc_close($p);
exec('rm -rf ' . escapeshellarg($d));
