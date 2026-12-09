<?php
// Small test website for the browser's journal (S2): a button that calls the site without leaving the page, a link to
// another page, and a link that redirects to another host (a.localhost → b.localhost: both are this machine).
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$port = (int)($_SERVER['SERVER_PORT'] ?? 80);
if ($p === '/favicon.ico') { http_response_code(404); return; }
if ($p === '/one') { ?><!doctype html><title>One</title><p id="n">no call yet</p>
<button onclick="fetch('/api').then(r => r.json()).then(j => document.getElementById('n').textContent = 'called ' + j.n)">Call</button>
<a href="/two">Next page</a> <a href="/go">Elsewhere</a>
<?php } elseif ($p === '/api') { header('Content-Type: application/json'); echo '{"n": 1}'; }
elseif ($p === '/two') { ?><!doctype html><title>Two</title><p>Second page</p><?php }
elseif ($p === '/go') { header("Location: http://b.localhost:$port/three", true, 302); }
elseif ($p === '/three') { ?><!doctype html><title>Three</title><p>Third page, on another host</p><img src="http://a.localhost:<?= $port ?>/pixel" alt=""><?php }
elseif ($p === '/pixel') { header('Content-Type: image/gif'); echo base64_decode('R0lGODlhAQABAAAAACw='); }
else http_response_code(404);
