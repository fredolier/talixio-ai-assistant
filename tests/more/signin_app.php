<?php
declare(strict_types=1);
// 1.99.2: signing in from the app installed on a phone. The session cookie was SameSite=Strict: a launch from the home
// screen (Firefox for Android, and launches from another app) is a navigation the browser does not count as same-site, so
// the cookie was not sent, the page showed the sign-in every time, and after « Sign in » the next request could come back
// without it (the sign-in again, as if nothing happened). It is now Lax, so a top-level opening of the app carries it; what
// Strict also refused, a request to the API sent from another site (or another assistant on a neighbouring subdomain),
// is refused by its Sec-Fetch-Site instead (the attack replayed below: a session cookie sent with a cross-site request).
require_once __DIR__ . '/../helpers.php';

$d = test_dir('signin_app');
$w = "$d/data"; mkdir($w, 0700);
$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);

$r = $web('/api/login', ['password' => 'a-long-password-123']);
$ck = strtolower((string)($r['_headers']['set-cookie'] ?? ''));
check('signin app: the session cookie is SameSite=Lax (sent when the installed app is opened)', ($r['_code'] ?? 0) === 200 && str_contains($ck, 'samesite=lax'), $ck);
check('signin app: … still HttpOnly', str_contains($ck, 'httponly'), $ck);

$ok = $web('/api/status', null, 'a', '', ['Sec-Fetch-Site: same-origin']);
check('signin app: the app\'s own requests go through', ($ok['_code'] ?? 0) === 200, $ok['_raw'] ?? '');
$ok = $web('/api/status');
check('signin app: … and those of a browser that does not say where they come from', ($ok['_code'] ?? 0) === 200, $ok['_raw'] ?? '');
$ok = $web('/api/status', null, 'a', '', ['Sec-Fetch-Site: none']);
check('signin app: … and an address typed in the bar', ($ok['_code'] ?? 0) === 200, $ok['_raw'] ?? '');

// the attack: another site (or an assistant on a neighbouring subdomain) opens an API address in the person's browser,
// which now sends the Lax cookie with a top-level GET
foreach (['cross-site', 'same-site'] as $site) {
    $x = $web('/api/status', null, 'a', '', ["Sec-Fetch-Site: $site", 'Sec-Fetch-Mode: navigate']);
    check("signin app: an API request from another site ($site) is refused, cookie or not", ($x['_code'] ?? 0) === 403, ($x['_code'] ?? 0) . ' ' . ($x['_raw'] ?? ''));
    $x = $web('/api/library/note', ['folder' => '/Notes', 'name' => 'X.md', 'content' => 'x'], 'a', '', ["Sec-Fetch-Site: $site"]);
    check("signin app: … a POST too ($site)", ($x['_code'] ?? 0) === 403, ($x['_code'] ?? 0) . ' ' . ($x['_raw'] ?? ''));
}
// the page itself opens from anywhere (a launch from the home screen, a link): it shows the app, signed in
$page = $web('/', null, 'a', '', ['Sec-Fetch-Site: cross-site', 'Sec-Fetch-Mode: navigate', 'Accept: text/html']);
check('signin app: the page opened from elsewhere knows the session (no sign-in screen first)', str_contains($page['_raw'] ?? '', 'data-session="1"'), substr($page['_raw'] ?? '', 0, 200));
