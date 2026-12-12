<?php
declare(strict_types=1);
// 1.100.0: one sign-in for all of a person's linked assistants. Signing in with the password on one also opens the
// others: the answer carries a ticket for each (Links, one use, one minute), which the browser presents in the
// background (/sso?bg=1: a session and no page). The root of a server with several assistants under one address lists
// the ones this device opened (Fleet::portal), read from the browser only.
require_once __DIR__ . '/../helpers.php';
use Talixio\Fleet;

$ka = bin2hex(random_bytes(32)); $kb = bin2hex(random_bytes(32));
$b64 = fn(string $r): string => rtrim(strtr(base64_encode($r), '+/', '-_'), '=');
// B, "home": it accepts tickets from "work"
$wb = test_dir('signin-all-b');
$B = web_app($wb, ['TALIXIO_WEB_PASSWORD' => 'pw-home-123', 'TALIXIO_INSTANCE' => 'home', 'TALIXIO_SSO_KEY' => $kb,
    'TALIXIO_LINKS' => json_encode([['id' => 'work', 'name' => 'Work', 'url' => 'https://acme.example/work/', 'key' => $ka]])]);
// A, "work": it opens "home"
$wa = test_dir('signin-all-a');
$A = web_app($wa, ['TALIXIO_WEB_PASSWORD' => 'pw-work-123', 'TALIXIO_INSTANCE' => 'work', 'TALIXIO_SSO_KEY' => $ka, 'TALIXIO_INSTANCE_NAME' => 'Work',
    'TALIXIO_LINKS' => json_encode([['id' => 'home', 'name' => 'Home', 'url' => 'https://acme.example/home/', 'key' => $kb]])]);

$bad = $A('/api/login', ['password' => 'nope'], 'x');
check('signin all: a wrong password opens nothing elsewhere', $bad['_code'] === 401 && !isset($bad['open']), $bad['_raw']);

$r = $A('/api/login', ['password' => 'pw-work-123'], 'p');
$open = $r['open'] ?? [];
check('signin all: the password on one assistant gives a ticket for each linked one', $r['_code'] === 200 && count($open) === 1
    && ($open[0]['id'] ?? '') === 'home' && str_starts_with((string)($open[0]['url'] ?? ''), 'https://acme.example/home/sso?t=')
    && str_ends_with((string)$open[0]['url'], '&bg=1'), $r['_raw']);
$t = preg_match('/[?&]t=([^&]+)/', (string)($open[0]['url'] ?? ''), $m) ? $m[1] : '';

$st = $B('/api/status', null, 'p');
check('signin all: before the ticket, the other assistant is signed out', $st['_code'] === 401);
$bg = $B("/sso?t=$t&bg=1", null, 'p');
check('signin all: presented in the background, the ticket opens a session with no page', $bg['_code'] === 204 && ($bg['_raw'] ?? '') === ''
    && str_contains(strtolower((string)($bg['_headers']['set-cookie'] ?? '')), 'samesite=lax') && str_contains($bg['_headers']['cache-control'] ?? '', 'no-store'), json_encode($bg['_headers']));
$st = $B('/api/status', null, 'p');
check('signin all: … the other assistant is then signed in', $st['_code'] === 200, (string)$st['_code']);
check('signin all: the ticket works once', $B("/sso?t=$t&bg=1", null, 'q')['_code'] === 204 && $B('/api/status', null, 'q')['_code'] === 401);
$bad = $B('/sso?t=nonsense&bg=1', null, 'r');
check('signin all: a bad ticket in the background opens nothing', $bad['_code'] === 204 && $B('/api/status', null, 'r')['_code'] === 401);

// a session opened by a ticket does not hand out tickets in turn: only the password (and its code) does
$wc = test_dir('signin-all-c');
$C = web_app($wc, ['TALIXIO_WEB_PASSWORD' => 'pw-solo-123']);
$r = $C('/api/login', ['password' => 'pw-solo-123']);
check('signin all: an assistant with no links answers as before', $r['_code'] === 200 && !isset($r['open']), $r['_raw']);

// the portal at the root of a server with several assistants under one address
$html = Fleet::portal();
check('signin all: the portal lists, from this browser only, the assistants it opened', str_contains($html, 'talixio.visited') && str_contains($html, 'localStorage')
    && str_contains($html, 'Open the address you were given.'), $html);
check('signin all: … writes no HTML from what it reads (text only, and only addresses of this site)', !str_contains($html, 'innerHTML') && str_contains($html, 'location.origin'), $html);
check('signin all: … holds nothing Caddy would read as a placeholder or the end of its text', !preg_match('/\{[A-Za-z_][A-Za-z0-9_.\-]*\}/', $html) && !str_contains($html, '`'), $html);
$cf = (new Fleet(test_dir('signin-all-fleet')))->caddyfile(['settings' => ['domain' => 'acme.example', 'mode' => 'path'], 'instances' => []]);
check('signin all: the root of the server serves the portal', str_contains($cf, 'respond `' . $html . '` 200'), $cf);
