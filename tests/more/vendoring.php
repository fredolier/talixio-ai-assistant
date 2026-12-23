<?php
declare(strict_types=1);
// 1.73.0 (redesign D1, docs/design/redesign/tech-components.md §6): what the page loads comes from our own server, and
// every third-party file we copy into web/public/vendor/ says which version it is and carries its licence.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$vendor = "$pub/vendor";
$version = '/-\d+\.\d+\.\d+(?:[.-]|$)/';
// before this rule: one file kept under its old name. It is qrcode-generator 1.4.4 (byte for byte the same as 1.5.0 and
// 1.5.2), MIT in its header; renaming it means changing the admin page's route too (src/Fleet/AdminWeb.php): docs/ROADMAP.md.
$legacy = ['qrcode.js'];
$licenceNear = function (string $path): bool {
    if (is_dir($path)) return (bool)glob("$path/LICEN[CS]E*");
    $dir = dirname($path); $name = basename($path);
    $stem = preg_replace('/\.(js|css|woff2?|svg|json|txt)$/', '', $name);
    if (glob("$dir/" . vendoring_glob_escape($stem) . '.LICEN[CS]E*') || glob("$dir/" . vendoring_glob_escape($stem) . '-LICEN[CS]E*')) return true;
    return (bool)preg_match('/\blicen[cs]ed?\b/i', (string)file_get_contents($path, false, null, 0, 2048)); // a licence header
};
function vendoring_glob_escape(string $s): string { return preg_replace('/([*?\[\]])/', '[$1]', $s); }

$entries = array_values(array_diff(scandir($vendor) ?: [], ['.', '..']));
$noVersion = $noLicence = [];
foreach ($entries as $e) {
    if (preg_match('/^LICEN[CS]E|\.LICEN[CS]E|-LICEN[CS]E/i', $e)) continue; // a licence file sits next to what it covers
    if (!preg_match($version, $e) && !in_array($e, $legacy, true)) $noVersion[] = $e;
    if (!$licenceNear("$vendor/$e")) $noLicence[] = $e;
}
check('vendoring: every file and folder in web/public/vendor/ has its version in its name', $entries !== [] && $noVersion === [], json_encode($noVersion));
check('vendoring: every file and folder in web/public/vendor/ has its licence next to it (or in its header)', $noLicence === [], json_encode($noLicence));
check('vendoring: the old exception is still needed (remove it from this test once qrcode.js is renamed)', array_diff($legacy, $entries) === []);

// the redesign's foundations: Geist (OFL) and the Lucide subset (ISC), each with its version and licence
$geist = glob("$vendor/geist-*", GLOB_ONLYDIR) ?: [];
check('vendoring: Geist is in vendor/geist-<version>/ with its OFL licence and its two woff2 files', count($geist) === 1
    && preg_match($version, basename($geist[0])) && str_contains((string)@file_get_contents("$geist[0]/LICENSE.txt"), 'SIL Open Font License')
    && is_file("$geist[0]/geist-latin-wght-normal.woff2") && is_file("$geist[0]/geist-mono-latin-wght-normal.woff2"), json_encode($geist));
$lucide = glob("$vendor/lucide-*", GLOB_ONLYDIR) ?: [];
$icons = (string)@file_get_contents("$pub/icons.js");
$lv = $lucide ? substr(basename($lucide[0]), strlen('lucide-')) : '?';
check('vendoring: the Lucide subset (icons.js) names its version and points at the ISC licence beside it', count($lucide) === 1
    && str_contains((string)@file_get_contents("$lucide[0]/LICENSE.txt"), 'ISC License') && str_contains($icons, "lucide-static $lv")
    && str_contains($icons, 'vendor/lucide-' . $lv . '/LICENSE.txt'), json_encode($lucide));
check('vendoring: the generator of icons.js is kept with the other build scripts', is_file("$root/web/vendor-src/lucide/build-icons.mjs")
    && str_contains((string)file_get_contents("$root/web/vendor-src/lucide/build-icons.mjs"), "lucide-static $lv"));

// nothing loaded from outside: no address in the styles and scripts, and in the page only links a person clicks
$out = [];
foreach (['app.css', 'ui.js', 'icons.js'] as $f) {
    $s = (string)@file_get_contents("$pub/$f");
    if ($s === '') { $out[] = "$f missing"; continue; }
    $s = str_replace('http://www.w3.org/2000/svg', '', $s); // the SVG namespace is a name, not a request
    if (preg_match_all('#(?:https?:)?//[a-z0-9.-]+\.[a-z]{2,}#i', $s, $m)) $out[] = "$f: " . implode(' ', array_unique($m[0]));
}
$html = (string)file_get_contents("$pub/app.html");
if (preg_match_all('#<(?:script|img|iframe|audio|video|source|link)\b[^>]*\b(?:src|href|srcset)="(?:https?:)?//[^"]*"#i', $html, $m)) $out[] = 'app.html: ' . implode(' ', $m[0]);
if (preg_match_all('#url\(\s*[\'"]?(?:https?:)?//|@import#i', $html, $m)) $out[] = 'app.html: ' . implode(' ', $m[0]);
check('vendoring: no outside address in app.css, ui.js and icons.js, and app.html loads nothing from outside', $out === [], json_encode($out));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
