<?php
declare(strict_types=1);
// A fake talixio-monit collector (talixio-debian) for tests/more/infra_state.php: the three read routes infra_state uses.
header('Content-Type: application/json');
// D-11: a second fleet (a client's), its own tokens, on the same fake server
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (str_starts_with($auth, 'Bearer client-a-')) {
    $p = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $ok = fn(array $d) => print(json_encode(['success' => true, 'data' => $d]));
    if ($auth === 'Bearer client-a-operator-0123456789' && $p === '/api/v1/actions/plan') {
        file_put_contents(sys_get_temp_dir() . '/talixio-fake-cli-' . $_SERVER['SERVER_PORT'] . '.log', "client-a $p\n", FILE_APPEND);
        $ok(['id' => 'ffff0000aaaa1111', 'confirm' => 'cafe0001', 'changes' => 1, 'hosts' => ['client-a-web1' => ['reachable' => true, 'changes' => ['nginx 1.26.0-1 -> 1.26.3-1']]]]);
        return;
    }
    if ($auth !== 'Bearer client-a-reader-0123456789') { http_response_code(401); echo '{"success":false}'; return; }
    $hosts2 = [['id' => 7, 'hostname' => 'client-a-web1', 'group' => 'client-a-prod', 'status' => 'CRITICAL', 'seconds_since_report' => 100]];
    if ($p === '/api/v1/hosts') { $ok($hosts2); return; }
    if ($p === '/api/v1/hosts/by-name/client-a-web1') { $ok($hosts2[0]); return; }
    if ($p === '/api/v1/hosts/7/history') { $ok(['history' => []]); return; }
    if ($p === '/api/v1/cve') { $ok(['totals' => ['hosts' => 1, 'known' => 1, 'total' => 3, 'fixable' => 3, 'high' => 0], 'hosts' => []]); return; }
    http_response_code(404); echo '{"success":false}'; return;
}
// 1.306.0: adding a machine to the backups (talixio-cli `backup-protect`): its inventory, one plan per machine, the console's backups.
// The test writes <log>.protect: {"hosts": {name: what the plan says of it}, "outcome": …, "last_run": …}
$protectLog = sys_get_temp_dir() . '/talixio-fake-cli-' . $_SERVER['SERVER_PORT'] . '.log';
if (is_file($protectLog . '.protect') && $auth === 'Bearer operator-token-0123456789') {
    $set = json_decode((string)file_get_contents($protectLog . '.protect'), true);
    $uri = (string)$_SERVER['REQUEST_URI'];
    $ask = json_decode((string)file_get_contents('php://input'), true) ?: [];
    file_put_contents($protectLog, $_SERVER['REQUEST_METHOD'] . " $uri " . json_encode($ask) . "\n", FILE_APPEND);
    $give = fn(array $d) => print(json_encode(['success' => true, 'data' => $d]));
    $plans = array_combine(array_map(fn($n) => hash('crc32b', $n), array_keys($set['hosts'])), array_keys($set['hosts'])); // the end of a plan's id; its start is new each time
    if ($uri === '/api/v1/hosts') { $give(array_map(fn($n) => ['name' => $n, 'ip' => null], array_keys($set['hosts']))); return; }
    if ($uri === '/api/v1/actions/plan') {
        $name = $ask['target']['hosts'][0];
        $h = $set['hosts'][$name];
        $give(['id' => bin2hex(random_bytes(4)) . array_search($name, $plans, true), 'confirm' => 'c0ffee12', 'changes' => count($h['changes'] ?? []), 'hosts' => [$name => $h]]);
        return;
    }
    if (preg_match('#^/api/v1/actions/[a-f0-9]{8}([a-f0-9]{8})/execute$#', $uri, $m)) { $give(['plan' => $m[1], 'failed' => 0, 'hosts' => [$plans[$m[1]] => $set['outcome']]]); return; }
    if ($uri === '/api/v1/backup/overview?fresh=1' && isset($set['overview'])) { $give($set['overview']); return; }
    if ($uri === '/api/v1/backup/overview' && isset($set['overview_read'])) { $give($set['overview_read']); return; }
    http_response_code(502); echo '{"success":false,"error":{"message":"talixio-backup did not answer"}}'; return;
}
// D-8: the talixio-cli actions API (operator token), on the same fake server
if (str_starts_with((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/api/v1/actions/')) {
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer operator-token-0123456789') { http_response_code(403); echo '{"success":false}'; return; }
    $p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $log = sys_get_temp_dir() . '/talixio-fake-cli-' . $_SERVER['SERVER_PORT'] . '.log';
    file_put_contents($log, $p . ' ' . json_encode($in) . "\n", FILE_APPEND);
    // 1.319.1: a backup server in the plan: the test writes <log>.repositories: {"plan": …, "done": …}, what talixio-cli 1.60.0 says of the backups
    $keys = is_file($log . '.repositories') ? json_decode((string)file_get_contents($log . '.repositories'), true) : [];
    if ($p === '/api/v1/actions/plan' && isset($keys['forged'])) {
        echo json_encode(['success' => true, 'data' => ['id' => 'a1b2c3d4e5f60718', 'confirm' => 'c0ffee12', 'changes' => 1, 'hosts' => ['web1' => ['reachable' => true, 'changes' => [$keys['forged']]], 'web2' => ['reachable' => false, 'error' => $keys['forged']]]]]);
        return;
    }
    if ($p === '/api/v1/actions/plan') {
        echo json_encode(['success' => true, 'data' => ['id' => 'a1b2c3d4e5f60718', 'action' => $in['action'], 'arg' => $in['arg'] ?? null, 'confirm' => 'c0ffee12', 'changes' => 2,
            'hosts' => ['pve3-caddy' => ['reachable' => true, 'changes' => ['libssl3 3.5.1-1 -> 3.5.4-1', 'openssl 3.5.1-1 -> 3.5.4-1']] + (isset($keys['plan']) ? ['repositories' => $keys['plan']] : []), 'old-box' => ['reachable' => false, 'changes' => []]],
            'unreachable' => ['old-box']]]);
        return;
    }
    if ($p === '/api/v1/actions/a1b2c3d4e5f60718/execute') {
        if (($in['confirm'] ?? '') !== 'c0ffee12') { http_response_code(409); echo json_encode(['success' => false, 'error' => ['code' => 'PLAN_REFUSED', 'message' => 'wrong confirmation code']]); return; }
        if (is_file($log . '.done')) { http_response_code(409); echo json_encode(['success' => false, 'error' => ['code' => 'PLAN_REFUSED', 'message' => 'this plan was already executed']]); return; }
        touch($log . '.done');
        echo json_encode(['success' => true, 'data' => ['plan' => 'a1b2c3d4e5f60718', 'failed' => 0, 'hosts' => ['pve3-caddy' => ['outcome' => 'done', 'detail' => 'ok'] + (isset($keys['done']) ? ['repositories' => $keys['done']] : []), 'old-box' => ['outcome' => 'skipped', 'detail' => 'was unreachable at plan time']]]]);
        return;
    }
    http_response_code(404); echo '{"success":false}'; return;
}
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer reader-token-0123456789') { http_response_code(401); echo '{"success":false}'; return; }
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// 1.307.0: how the backups went: the test writes <log>.backups: {"problems": …, "backups": …}, or {"down": true}
if (is_file($protectLog . '.backups') && preg_match('#^/api/v1/fleet/(problems|backups)$#', $path, $m)) {
    $set = json_decode((string)file_get_contents($protectLog . '.backups'), true);
    if (!empty($set['down'])) { http_response_code(502); return; }
    echo json_encode(['success' => true, 'data' => $set[$m[1]]]);
    return;
}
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
