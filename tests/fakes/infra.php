<?php
declare(strict_types=1);
// A fake talixio-monit collector (talixio-debian) for tests/more/infra_state.php: the three read routes infra_state uses.
header('Content-Type: application/json');
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer reader-token-0123456789') { http_response_code(401); echo '{"success":false}'; return; }
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$hosts = [
    ['id' => 1, 'hostname' => 'pve3-caddy', 'group' => 'pve3-admin', 'status' => 'WARNING', 'seconds_since_report' => 300],
    ['id' => 2, 'hostname' => 'pihole-102', 'group' => 'pve1-production', 'status' => 'OK', 'seconds_since_report' => 200],
    ['id' => 3, 'hostname' => 'old-box', 'group' => 'pve1-test', 'status' => 'OK', 'seconds_since_report' => 3 * 86400],
];
$ok = fn(array $d) => print(json_encode(['success' => true, 'data' => $d]));
if ($path === '/api/v1/hosts') { $ok($hosts); return; }
if (preg_match('#^/api/v1/hosts/by-name/(.+)$#', $path, $m)) {
    foreach ($hosts as $h) if ($h['hostname'] === rawurldecode($m[1])) { $ok($h); return; }
    http_response_code(404); echo '{"success":false}'; return;
}
if ($path === '/api/v1/hosts/1/history') {
    $state = ['os' => ['codename' => 'trixie', 'debian_version' => '13.2'], 'packages_count' => 412,
        'updates' => [['package' => 'openssl', 'from' => '3.5.1-1', 'to' => '3.5.4-1', 'suite' => 'trixie-security', 'security' => true],
                      ['package' => 'tzdata', 'from' => '2025a-1', 'to' => '2025b-1', 'suite' => 'trixie-updates', 'security' => false]],
        'failed_services' => ['caddy.service'], 'reboot' => ['required' => true, 'packages' => ['linux-image-amd64']],
        'backup' => ['known' => true, 'status' => 'success', 'age_hours' => 30.5]];
    $ok(['history' => [
        ['collected_at' => '2026-12-17 20:00:00', 'raw_data' => ['data' => ['system_metrics' => []]]], // a 5-minute metrics push
        ['collected_at' => '2026-12-17 03:00:00', 'raw_data' => ['data' => ['modules' => ['monit' => ['tasks' => ['state' => ['metrics' => $state]]]]]]],
    ]]);
    return;
}
if ($path === '/api/v1/hosts/2/history') { $ok(['history' => []]); return; }
$f1 = ['cve' => 'CVE-2025-0001', 'source' => 'openssl', 'packages' => ['openssl', 'libssl3'], 'installed' => '3.5.1-1', 'fixed' => '3.5.4-1', 'fixable' => true, 'status' => 'resolved', 'urgency' => 'high', 'description' => 'x'];
$f2 = ['cve' => 'CVE-2025-0002', 'source' => 'glibc', 'packages' => ['libc6'], 'installed' => '2.41-12', 'fixed' => null, 'fixable' => false, 'status' => 'open', 'urgency' => 'low', 'description' => 'y'];
if ($path === '/api/v1/cve') {
    $ok(['totals' => ['hosts' => 3, 'known' => 1, 'total' => 2, 'fixable' => 1, 'high' => 1], 'tracker_at' => 1, 'hosts' => [
        ['host_id' => 1, 'hostname' => 'pve3-caddy', 'known' => true, 'codename' => 'trixie', 'summary' => ['total' => 2, 'fixable' => 1, 'high' => 1, 'medium' => 0, 'low' => 1, 'other' => 0], 'findings' => [$f1]],
        ['host_id' => 2, 'hostname' => 'pihole-102', 'known' => false, 'reason' => 'no state reported'],
    ]]);
    return;
}
if ($path === '/api/v1/hosts/1/cve') { $ok(['host_id' => 1, 'hostname' => 'pve3-caddy', 'known' => true, 'codename' => 'trixie', 'summary' => ['total' => 2, 'fixable' => 1], 'findings' => [$f1, $f2]]); return; }
http_response_code(404); echo '{"success":false}';
