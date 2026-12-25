<?php
// Fake EUR-Lex: CELLAR SPARQL + content-by-CELEX for tests.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = (string)file_get_contents('php://input');

if ($log = getenv('TALIXIO_FAKE_LAW_LOG')) file_put_contents($log, $_SERVER['REQUEST_URI'] . ' ' . urldecode($body) . "\n", FILE_APPEND);
if (@file_get_contents(getenv('TALIXIO_FAKE_LAW') ?: '/dev/null') === 'down') { http_response_code(503); echo 'Unavailable'; return; } // 1.260.0

if ($path === '/sparql') {
    parse_str($body, $p);
    $q = strtolower($p['query'] ?? '');
    header('Content-Type: application/sparql-results+json');
    if (str_contains($q, 'values ?celex')) { // 1.260.0: which of these exist (LawCheck); 31993L0013 is known without a text
        preg_match_all('/"([0-9a-z]+)"\^\^/', $q, $asked);
        $known = array_intersect(array_map('strtoupper', $asked[1]), @file_get_contents(getenv('TALIXIO_FAKE_LAW') ?: '/dev/null') === 'renamed' ? [] : ['32016R0679', '31993L0013', '62014CJ0362']);
        echo json_encode(['results' => ['bindings' => array_map(fn($c) => ['celex' => ['value' => $c]], array_values($known))]]); return;
    }
    $bindings = str_contains($q, 'protection des données') || str_contains($q, 'data protection') ? [
        ['celex' => ['value' => '32016R0679'], 'title' => ['value' => 'General Data Protection Regulation (GDPR)'], 'd' => ['value' => '2016-04-27']],
    ] : [];
    echo json_encode(['results' => ['bindings' => $bindings]]); return;
}
if (preg_match('#^/resource/celex/(.+)$#', $path, $mm)) {
    $celex = rawurldecode($mm[1]);
    if ($celex === '62014CJ0362') { header('Content-Type: text/html; charset=utf-8'); echo '<p>ARRÊT DE LA COUR (grande chambre)</p><p>6 octobre 2015</p><p>Dans l’affaire C‑362/14,</p>'; return; }
    if ($celex !== '32016R0679') { http_response_code(404); echo 'Not found'; return; }
    header('Content-Type: text/html; charset=utf-8');
    echo '<html><body><h1>Regulation (EU) 2016/679 (GDPR)</h1><p>Article&nbsp;1<br/>This Regulation lays down rules&hellip;</p><script>x()</script></body></html>'; return;
}
http_response_code(404); echo 'Not found';
