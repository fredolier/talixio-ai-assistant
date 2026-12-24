<?php
declare(strict_types=1);
// A fake Dolibarr REST API for tests/more/dolibarr.php: the read routes the dolibarr tool uses.
header('Content-Type: application/json');
$path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// J5-2 (1.204.0): drafts: only the drafts' key may create an invoice; what was sent is written beside, for the test
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $key = $_SERVER['HTTP_DOLAPIKEY'] ?? '';
    if ($key !== 'draft-key-0123456789') { http_response_code($key === 'good-key-0123456789' ? 403 : 401); echo '{"error":{"code":403,"message":"Access denied"}}'; return; }
    if ($path !== '/api/index.php/invoices') { http_response_code(404); echo '{}'; return; }
    file_put_contents(sys_get_temp_dir() . '/talixio-fake-dolibarr-' . (getenv('FAKE_DOLIBARR_TAG') ?: 'x') . '.json', (string)file_get_contents('php://input'));
    echo '42'; return;
}
if (($_SERVER['HTTP_DOLAPIKEY'] ?? '') !== 'good-key-0123456789') { http_response_code(401); echo '{"error":{"code":401}}'; return; }
if ($path === '/api/index.php/invoices/42') { echo json_encode(['id' => '42', 'ref' => '(PROV42)', 'statut' => '0']); return; }
$now = time() - 60; // a minute back: the assistant reads its clock before asking, so a second passing in between made "40 days late" 39
$day = 86400;
$third = [1 => 'Acme SARL', 2 => 'Bistro du Port', 3 => 'Cabinet Martin'];
$inv = [
    ['ref' => 'FA2612-0001', 'socid' => 1, 'date' => $now - 40 * $day, 'date_lim_reglement' => $now - 10 * $day, 'total_ttc' => '1200.00', 'total_ht' => '1000.00', 'remaintopay' => '1200', 'paye' => '0', 'statut' => '1'],
    ['ref' => 'FA2612-0002', 'socid' => 2, 'date' => $now - 5 * $day, 'date_lim_reglement' => $now + 25 * $day, 'total_ttc' => '480.50', 'total_ht' => '400.42', 'remaintopay' => '480.5', 'paye' => '0', 'statut' => '1'],
    ['ref' => 'FA2611-0007', 'socid' => 1, 'date' => $now - 70 * $day, 'date_lim_reglement' => $now - 40 * $day, 'total_ttc' => '600.00', 'sumpayed' => '200', 'paye' => '0', 'statut' => '1'],
    ['ref' => 'FA2611-0003', 'socid' => 3, 'date' => $now - 80 * $day, 'date_lim_reglement' => $now - 50 * $day, 'total_ttc' => '900.00', 'remaintopay' => '0', 'paye' => '1', 'statut' => '2'],
];
$q = $_GET;
if ($path === '/api/index.php/invoices') {
    $l = $inv;
    if (($q['status'] ?? '') === 'unpaid') $l = array_values(array_filter($l, fn($i) => $i['paye'] === '0' && $i['statut'] === '1'));
    if (isset($q['thirdparty_ids'])) $l = array_values(array_filter($l, fn($i) => (string)$i['socid'] === $q['thirdparty_ids']));
    if (!$l) { http_response_code(404); echo '{"error":{"code":404,"message":"No invoice found"}}'; return; }
    echo json_encode($l); return;
}
if ($path === '/api/index.php/proposals') {
    if (($q['sqlfilters'] ?? '') !== '(t.fk_statut:=:1)') { http_response_code(400); echo '{}'; return; }
    echo json_encode([['ref' => 'PR2612-0004', 'socid' => 3, 'total_ttc' => '2500', 'statut' => '1', 'fin_validite' => $now + 20 * $day]]); return;
}
if ($path === '/api/index.php/thirdparties') {
    if (!preg_match("/^\\(t\\.nom:like:'%([^'%]+)%'\\)$/", (string)($q['sqlfilters'] ?? ''), $m)) { http_response_code(400); echo '{}'; return; }
    $l = [];
    foreach ($third as $id => $n) if (stripos($n, $m[1]) !== false) $l[] = ['id' => (string)$id, 'name' => $n];
    if (!$l) { http_response_code(404); echo '{}'; return; }
    echo json_encode($l); return;
}
if (preg_match('#^/api/index.php/thirdparties/(\d+)$#', $path, $m) && isset($third[(int)$m[1]])) { echo json_encode(['id' => $m[1], 'name' => $third[(int)$m[1]], 'email' => (int)$m[1] === 1 ? 'compta@acme.example' : '']); return; }
http_response_code(404); echo '{}';
