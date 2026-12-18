<?php
// A fake site statistics endpoint (the site kit's GET /_stats) and GitHub API (1.202.0, tests/more/visibility.php)
// Each request is appended to $TALIXIO_FAKE_LOG (method, path and query, authorization).
$uri = (string)($_SERVER['REQUEST_URI'] ?? '');
file_put_contents((string)getenv('TALIXIO_FAKE_LOG'), json_encode(['uri' => $uri, 'auth' => (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '')]) . "\n", FILE_APPEND);
header('Content-Type: application/json');
if ($uri === '/_stats') {
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer stats-key') { http_response_code(401); echo '{"error":"unauthorized"}'; return; }
    echo '{"month":"2026-12","visitors":312,"pageviews":1045,"days":[{"day":"2026-12-14","visitors":20,"pageviews":61}],'
        . '"top":[{"path":"/articles/fleet/","pageviews":220},{"path":"/","pageviews":180}],"referrers":[{"host":"linkedin.com","visits":40}],"updated":"2026-12-14T09:00:00Z"}'; return;
}
if ($uri === '/repos/acme/app') { echo '{"stargazers_count":21}'; return; }
if ($uri === '/repos/acme/site') { echo '{"stargazers_count":4}'; return; }
http_response_code(404); echo '{}';
