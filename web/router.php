<?php
declare(strict_types=1);
// Front controller for `php -S ... -t web/public web/router.php`, and for FrankenPHP (deploy/frankenphp/Caddyfile).
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (getenv('TALIXIO_TEST_INFLIGHT')) { require_once __DIR__ . '/../src/autoload.php'; Talixio\InFlight::enter(); } // browser tests only: the requests in PHP now
// the interface's script: the files of web/app/ sent as one (AppScript)
if (preg_match('#^/(?:v/[0-9a-f]{12}/)?app\.js$#', $path)) {
    require_once __DIR__ . '/../src/autoload.php';
    $js = Talixio\AppScript::source();
    header('Content-Type: text/javascript; charset=utf-8');
    header('Cache-Control: ' . Talixio\AppScript::cacheControl($path));
    header('Content-Length: ' . strlen($js));
    header('X-Content-Type-Options: nosniff');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') echo $js;
    return true;
}
// the app's scripts and styles under their version (v/<version>/app.css): a new address for every version
if (preg_match('#^/v/[0-9a-f]{12}/((?:i18n/)?[a-z0-9]+\.(js|css))$#', $path, $m) && is_file(__DIR__ . '/public/' . $m[1])) {
    require_once __DIR__ . '/../src/autoload.php';
    header('Content-Type: ' . ($m[2] === 'css' ? 'text/css' : 'text/javascript') . '; charset=utf-8');
    header('Cache-Control: ' . Talixio\AppScript::cacheControl($path));
    readfile(__DIR__ . '/public/' . $m[1]);
    return true;
}
// assistants under one address (/fred-work/, /fred-pia/) linked together: the installed app covers the whole address, so
// switching to another one stays in the app's window instead of showing it as an outside page with an address bar
if ($path === '/manifest.json' && trim((string)getenv('TALIXIO_BASE_PATH'), '/') !== '' && json_decode((string)getenv('TALIXIO_LINKS'), true)) {
    $m = json_decode((string)file_get_contents(__DIR__ . '/public/manifest.json'), true);
    $m['scope'] = '/';
    header('Content-Type: application/manifest+json');
    header('Cache-Control: no-cache');
    echo json_encode($m, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    return true;
}
// 1.67.4: the page itself (app.html) goes through Web::handle, which sends it with its CSP and X-Frame-Options
if ($path !== '/' && is_file(__DIR__ . '/public' . $path) && !str_contains($path, '..') && !preg_match('#\.html?$#i', $path)) {
    if (PHP_SAPI === 'cli-server') return false; // static asset, served by the built-in server
    // 1.72.5: FrankenPHP sends every request here (deploy/frankenphp/Caddyfile), so the file is sent from PHP, with the
    // type php -S gives it. The same rules decide what is a file: nothing with '..', never an .html page.
    $types = ['js' => 'text/javascript; charset=utf-8', 'mjs' => 'text/javascript; charset=utf-8', 'css' => 'text/css; charset=utf-8',
        'json' => 'application/json', 'webmanifest' => 'application/manifest+json', 'svg' => 'image/svg+xml', 'png' => 'image/png',
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'ico' => 'image/x-icon',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'txt' => 'text/plain; charset=utf-8', 'map' => 'application/json',
        'wasm' => 'application/wasm', 'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'pdf' => 'application/pdf', 'xml' => 'text/xml'];
    $file = __DIR__ . '/public' . $path;
    header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($file));
    header('X-Content-Type-Options: nosniff');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') readfile($file);
    return true;
}
// Warnings must never leak into JSON responses: log them (journald) instead of printing them.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', 'php://stderr');
set_time_limit(0); // model calls with tools can take minutes
require_once __DIR__ . '/../src/autoload.php';
(new Talixio\Web(Talixio\App::fromEnv()))->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);
