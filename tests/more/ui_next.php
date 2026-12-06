<?php
declare(strict_types=1);
// 1.73.0 (redesign D1, docs/design/redesign/tech-components.md §4-6): the new interface's foundations, behind a flag.
// ?ui=next sets <html class="ui-next">; its tokens (shadcn's names, the socle's values) apply only under that class, in
// light, dark and per-space tint; the scale stays app.css's own (1.74.0: but for the socle's type steps, ui_components.php); Geist, the icons and ui.js are served by our server,
// under the paths the page asks for, and the installed app caches them. The browser side is in tests/browser/design.mjs.
require_once __DIR__ . '/../helpers.php';
use Talixio\Web;

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$css = preg_replace('~/\*.*?\*/~s', '', (string)file_get_contents("$pub/app.css"));
$js = (string)file_get_contents("$pub/app.js");
$socle = preg_replace('/,\s*\n\s*/', ',', preg_replace('~/\*.*?\*/~s', '', (string)file_get_contents("$root/docs/design/redesign/maquettes/socle/tokens.css")));

/** The declarations of every rule whose selector is exactly $sel (in or out of a media query), merged. */
$block = function (string $src, string $sel): array {
    $out = [];
    if (preg_match_all('/(?:^|[}{;])\s*' . preg_quote($sel, '/') . '\s*\{([^{}]*)\}/', $src, $m)) foreach ($m[1] as $body)
        foreach (explode(';', $body) as $d) if (preg_match('/^\s*(--[\w-]+)\s*:\s*(.+?)\s*$/s', $d, $kv)) $out[$kv[1]] = preg_replace(['/\s+/', '/\s*,\s*/', '/(?<![\d.])0\./'], [' ', ',', '.'], $kv[2]);
    return $out;
};
$darkMedia = function (string $src, string $sel) use ($block): array { // the same rule inside @media (prefers-color-scheme:dark)
    $out = [];
    if (preg_match_all('/@media\s*\(prefers-color-scheme:\s*dark\)\s*\{((?:[^{}]*\{[^{}]*\})*[^{}]*)\}/', $src, $m)) foreach ($m[1] as $in) $out += $block($in, $sel);
    return $out;
};

// ---------- the tokens ----------
$light = $block($css, ':root.ui-next');
$dark = $block($css, ':root.ui-next[data-theme=dark]');
$sys = $darkMedia($css, ':root.ui-next:not([data-theme=light])');
$names = ['--background', '--foreground', '--card', '--card-foreground', '--popover', '--popover-foreground', '--primary', '--primary-foreground',
    '--primary-hover', '--secondary', '--secondary-foreground', '--sc-muted', '--muted-foreground', '--sc-accent', '--accent-foreground', '--border',
    '--input', '--ring', '--brand', '--brand-foreground', '--brand-soft', '--destructive', '--destructive-foreground', '--success', '--warning'];
$missing = array_values(array_diff($names, array_keys($light)));
check('ui next: the shadcn tokens are defined under :root.ui-next', $missing === [], json_encode($missing));
$dmissing = array_values(array_filter($names, fn($n) => !isset($dark[$n]) && !preg_match('/^var\(/', $light[$n] ?? '')));
check('ui next: and every colour of them again for the dark theme (data-theme=dark)', $light !== [] && $dmissing === [], json_encode($dmissing));
check('ui next: the system dark theme has the same values as data-theme=dark', $dark !== [] && $sys == $dark, json_encode(array_diff_assoc($dark, $sys) + array_diff_assoc($sys, $dark)));
// the socle's values, the five owner decisions included: a teal primary, inputs at 3:1 (--input), the logo tile
$sl = $block($socle, ':root,.light,[data-theme="light"]');
$sd = $block($socle, '.dark,[data-theme="dark"]');
$diff = [];
foreach ($light as $k => $v) if (isset($sl[$k]) && strcasecmp($sl[$k], $v)) $diff[] = "light $k: $v, socle {$sl[$k]}";
foreach ($dark as $k => $v) if (isset($sd[$k]) && strcasecmp($sd[$k], $v)) $diff[] = "dark $k: $v, socle {$sd[$k]}";
check('ui next: the values are the socle\'s (docs/design/redesign/maquettes/socle/tokens.css)', count($light) > 20 && count($sl) > 20 && count($sd) > 20 && $diff === [], json_encode(array_slice($diff, 0, 6)));
check('ui next: the owner\'s choices: a teal primary button and control borders at 3:1 (--input)', ($light['--primary'] ?? '') === 'var(--brand)'
    && ($light['--brand'] ?? '') === '#0f766e' && ($light['--input'] ?? '') === '#85858d' && ($dark['--input'] ?? '') === '#6b6b74');
// the space colour: the brand follows it, lightened in dark (as --accent does in the old interface)
$tint = $block($css, ':root.ui-next.tinted');
$tintDark = $block($css, ':root.ui-next.tinted[data-theme=dark]');
$tintSys = $darkMedia($css, ':root.ui-next.tinted:not([data-theme=light])');
check('ui next: a space colour (--tint) becomes the brand, in light and both darks', str_contains($tint['--brand'] ?? '', 'var(--tint)')
    && str_contains($tintDark['--brand'] ?? '', 'var(--tint)') && $tintSys == $tintDark && array_keys($tint) == array_keys($tintDark), json_encode([$tint, $tintDark]));
// the old tokens are fed from the new ones under the flag, so today's pages sit on the new palette until they are restyled
$feed = $block($css, ':root.ui-next.ui-next');
check('ui next: the old tokens follow the new ones under the flag', ($feed['--bg'] ?? '') === 'var(--background)' && ($feed['--accent'] ?? '') === 'var(--brand)'
    && ($feed['--muted'] ?? '') === 'var(--muted-foreground)' && ($feed['--sans'] ?? '') === 'var(--font-sans)', json_encode($feed));

// ---------- the scale ----------
// 1.73.0 kept app.css's scale under the flag. 1.74.0 (D2), a decision: the owner validated the socle, so under the flag the
// type steps are the socle's (--fs-1…7, checked in ui_components.php and assess_f.php), set once in :root.ui-next; spacing,
// radii and button heights are never redefined under .ui-next, and no other rule there touches the type scale.
preg_match_all('/([^{}]*\.ui-next[^{}]*)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
$scale = [];
foreach ($rules as [, $sel, $body]) if (preg_match_all('/(--(?:fs|sp|r|r-sm|r-pill|h-btn|h-btn-sm|radius)(?:-\d+|-half)?)\s*:/', $body, $mm)) {
    // the socle's steps the app does not have (--sp-half, --sp-8…16) are added there too; the shared --sp-1…6 are not
    $ok = trim($sel) === ':root.ui-next' ? array_filter($mm[1], fn($t) => !preg_match('/^--(fs-[1-7]|sp-(half|8|10|12|16))$/', $t)) : $mm[1];
    if ($ok) $scale[] = trim($sel) . ' ' . implode(',', $ok);
}
check('ui next: under .ui-next only :root.ui-next sets the type scale (--fs-1…7); --sp, --r, --h-btn are never redefined', $rules !== [] && $scale === [], json_encode($scale));
// outside .ui-next, nothing names Geist: without the flag the old interface keeps its fonts
preg_match_all('/([^{}]*)\{([^{}]*Geist[^{}]*)\}/', $css, $g, PREG_SET_ORDER);
$leak = [];
foreach ($g as [, $sel, $body]) if (!str_contains($sel, '.ui-next') && !str_contains($sel, '@font-face')) $leak[] = trim($sel);
check('ui next: Geist is named only in its @font-face and under .ui-next', $g !== [] && $leak === [], json_encode($leak));
// the font files, from where app.css is served (v/<version>/app.css)
preg_match_all('/@font-face\s*\{[^}]*\}/', $css, $ff);
$urls = [];
foreach ($ff[0] as $f) if (preg_match_all('/url\("?([^")]+)"?\)/', $f, $u)) $urls = array_merge($urls, $u[1]);
$bad = array_values(array_filter(array_unique($urls), fn($u) => !str_starts_with($u, '../../vendor/') || !is_file($pub . '/' . substr($u, 6))));
check('ui next: the @font-face files exist, addressed from v/<version>/app.css', count(array_unique($urls)) === 2 && $bad === [], json_encode($bad ?: $urls));

// ---------- the flag, at the top of app.js ----------
$lines = explode("\n", $js);
$at = fn(string $needle) => ($i = array_search(true, array_map(fn($l) => str_contains($l, $needle), $lines), true)) === false ? 99999 : $i + 1;
check('ui next: app.js reads ?ui= at its top, after LSK, before anything else runs', $at("const LSK") < $at("get('ui')") && $at("get('ui')") < 20
    && $at("classList.add('ui-next')") < 30 && str_contains($js, "LSK + 'talixio.ui'"), $at("get('ui')") . ' ' . $at("classList.add('ui-next')"));
check('ui next: app.js loads icons.js and ui.js only under the flag, and has icon() and uiMode()', (bool)preg_match("/if \(UI_NEXT\)[^\n]*\n?[^\n]*\['icons\.js', 'ui\.js'\]/", $js)
    && str_contains($js, 'function icon(') && str_contains($js, 'function uiMode('));
$html = (string)file_get_contents("$pub/app.html");
check('ui next: the page does not load them itself (the old interface stays as it was)', !preg_match('/(ui|icons)\.js|vendor\/geist/', $html));
$icon = (string)shell_exec('node -e ' . escapeshellarg('const s=require("fs").readFileSync(' . json_encode("$pub/app.js") . ',"utf8"); const m=s.match(/^function icon\(.*$/m); eval(m[0]); process.stdout.write(icon("inbox")+"|"+icon("x","i-sm"))') . ' 2>&1');
check('ui next: icon(name) gives the sprite\'s <svg>', $icon === '<svg class="i" aria-hidden="true"><use href="#i-inbox"/></svg>|<svg class="i i-sm" aria-hidden="true"><use href="#i-x"/></svg>', $icon);
check('ui next: ui.js is small and has no dependency', is_file("$pub/ui.js") && count(file("$pub/ui.js")) < 300 && !preg_match('/\b(import|require)\s*\(|^import /m', (string)file_get_contents("$pub/ui.js")));
$rcs = 0;
foreach (['ui.js', 'icons.js'] as $f) { exec('node --check ' . escapeshellarg("$pub/$f") . ' 2>&1', $o, $rc); $rcs += $rc; }
check('ui next: ui.js and icons.js parse', is_file("$pub/ui.js") && is_file("$pub/icons.js") && $rcs === 0, implode(' ', $o));

// ---------- the installed app caches them ----------
$sw = (string)file_get_contents("$root/web/sw.template.js");
$shell = preg_match('/const SHELL = (.*?)\.map\(u => ROOT \+ u\);/s', $sw, $m) ? $m[1] : '';
$need = ["'ui.js'", "'icons.js'", "'vendor/geist-5.3.0/geist-latin-wght-normal.woff2'", "'vendor/geist-5.3.0/geist-mono-latin-wght-normal.woff2'"];
check('ui next: the service worker caches ui.js and icons.js under the version, and the two fonts', array_filter($need, fn($n) => !str_contains($shell, $n)) === []
    && (bool)preg_match("/\['app\.css', 'app\.js', 'i18n\.js', 'i18n\/fr\.js', 'ui\.js', 'icons\.js'\]\.map\(u => 'v\/' \+ VERSION/", $shell), $shell);
preg_match_all("/'([a-z0-9][\w.\/-]*\.(?:js|css|woff2|png|svg|json))'/", $shell, $files);
$gone = array_values(array_filter($files[1], fn($f) => !is_file("$pub/$f")));
check('ui next: every file the service worker caches exists', $files[1] !== [] && $gone === [], json_encode($gone));

// ---------- served as the page asks for them ----------
$d = test_dir('ui-next');
$call = web_app($d);
$v = Web::assetVersion();
foreach (["/v/$v/ui.js" => ['javascript', "$pub/ui.js"], "/v/$v/icons.js" => ['javascript', "$pub/icons.js"],
    '/vendor/geist-5.3.0/geist-latin-wght-normal.woff2' => ['font/woff2', "$pub/vendor/geist-5.3.0/geist-latin-wght-normal.woff2"],
    '/vendor/geist-5.3.0/geist-mono-latin-wght-normal.woff2' => ['font/woff2', "$pub/vendor/geist-5.3.0/geist-mono-latin-wght-normal.woff2"]] as $path => [$type, $file]) {
    $r = $call($path);
    check("ui next: $path is served as $type", $r['_code'] === 200 && str_contains($r['_headers']['content-type'] ?? '', $type) && is_file($file) && $r['_raw'] === file_get_contents($file),
        $r['_code'] . ' ' . ($r['_headers']['content-type'] ?? ''));
}
// what a browser does with app.css's url(): relative to /v/<version>/app.css
foreach ($urls as $u) {
    $abs = preg_replace('#[^/]+/\.\./#', '', "/v/$v/$u"); $abs = preg_replace('#[^/]+/\.\./#', '', $abs);
    $r = $call($abs);
    check("ui next: the font app.css asks for ($abs) is the file", $r['_code'] === 200 && str_contains($r['_headers']['content-type'] ?? '', 'font/woff2'), $r['_code'] . ' ' . ($r['_headers']['content-type'] ?? ''));
}
$r = $call('/sw.js');
check('ui next: the service worker served carries the new files', str_contains($r['_raw'], "'ui.js'") && str_contains($r['_raw'], 'geist-5.3.0'));


// 1.77.0: each step's section closes every brace it opens. A merge of two sections that both end with a media query once
// kept a single closing brace for the two: the first section's @media swallowed the next section, and nothing but the
// browser flows noticed.
$raw = (string)file_get_contents("$pub/app.css");
$parts = preg_split('~(?=/\* === ui-next: [^*]+=== \*/)~', $raw);
array_shift($parts); // everything before the first step's section
$unbalanced = [];
foreach ($parts as $part) {
    $name = preg_match('~/\* === (ui-next: [^*]+?) === \*/~', $part, $hm) ? $hm[1] : '?';
    $body = preg_replace('~/\*.*?\*/~s', '', $part);
    $depth = 0; $low = 0;
    foreach (str_split($body) as $ch) { if ($ch === '{') $depth++; elseif ($ch === '}') { $depth--; $low = min($low, $depth); } }
    if ($depth !== 0 || $low < 0) $unbalanced[] = "$name ($depth, $low)";
}
check('ui next: there are step sections in app.css', count($parts) >= 3, (string)count($parts));
check('ui next: every step section of app.css closes the braces it opens, no more', $unbalanced === [], json_encode($unbalanced, JSON_UNESCAPED_UNICODE));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
