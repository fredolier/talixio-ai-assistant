<?php
declare(strict_types=1);
// 1.73.0 (redesign D1, docs/design/redesign/tech-components.md §4-6): the interface's foundations. 1.88.0 (D15b): there is
// one interface, no flag: the tokens (shadcn's names, the socle's values) sit in :root, in light, dark and per-space tint
// (C1: the older names are gone, one set of colour names); the scale is set once there; Geist, the icons and ui.js are served by our server, under the
// paths the page asks for, always loaded, and the installed app caches them. The browser side is in tests/browser/design.mjs.
require_once __DIR__ . '/../helpers.php';
use Talixio\Web;

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$css = preg_replace('~/\*.*?\*/~s', '', (string)file_get_contents("$pub/app.css"));
$js = Talixio\AppScript::source();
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
$light = $block($css, ':root');
$dark = $block($css, ':root[data-theme=dark]');
$sys = $darkMedia($css, ':root:not([data-theme=light])');
$names = ['--background', '--foreground', '--card', '--card-foreground', '--popover', '--popover-foreground', '--primary', '--primary-foreground',
    '--primary-hover', '--secondary', '--secondary-foreground', '--muted', '--muted-foreground', '--accent', '--accent-foreground', '--border',
    '--input', '--ring', '--brand', '--brand-foreground', '--brand-soft', '--destructive', '--destructive-foreground', '--success', '--warning'];
$missing = array_values(array_diff($names, array_keys($light)));
check('ui next: the shadcn tokens are defined in :root', $missing === [], json_encode($missing));
$dmissing = array_values(array_filter($names, fn($n) => !isset($dark[$n]) && !preg_match('/^var\(/', $light[$n] ?? '')));
check('ui next: and every colour of them again for the dark theme (data-theme=dark)', $light !== [] && $dmissing === [], json_encode($dmissing));
check('ui next: the system dark theme has the same values as data-theme=dark', $dark !== [] && $sys == $dark, json_encode(array_diff_assoc($dark, $sys) + array_diff_assoc($sys, $dark)));
// the socle's values, the five owner decisions included: a teal primary, inputs at 3:1 (--input), the logo tile
$sl = $block($socle, ':root,.light,[data-theme="light"]');
$sd = $block($socle, '.dark,[data-theme="dark"]');
// C1: the socle's --muted and --accent are ours under the same names (until C1 they were --sc-muted and --sc-accent here)
$diff = [];
foreach ($sl as $k => $sv) if (isset($light[$k]) && strcasecmp($sv, $light[$k])) $diff[] = "light $k: {$light[$k]}, socle $sv";
foreach ($sd as $k => $sv) if (isset($dark[$k]) && strcasecmp($sv, $dark[$k])) $diff[] = "dark $k: {$dark[$k]}, socle $sv";
check('ui next: the values are the socle\'s (docs/design/redesign/maquettes/socle/tokens.css)', count($light) > 20 && count($sl) > 20 && count($sd) > 20 && $diff === [], json_encode(array_slice($diff, 0, 6)));
check('ui next: the owner\'s choices: a teal primary button and control borders at 3:1 (--input)', ($light['--primary'] ?? '') === 'var(--brand)'
    && ($light['--brand'] ?? '') === '#0f766e' && ($light['--input'] ?? '') === '#85858d' && ($dark['--input'] ?? '') === '#6b6b74');
// the space colour: the brand follows it, lightened in dark
$tint = $block($css, ':root.tinted');
$tintDark = $block($css, ':root.tinted[data-theme=dark]');
$tintSys = $darkMedia($css, ':root.tinted:not([data-theme=light])');
check('ui next: a space colour (--tint) becomes the brand, in light and both darks', str_contains($tint['--brand'] ?? '', 'var(--tint)')
    && str_contains($tintDark['--brand'] ?? '', 'var(--tint)') && $tintSys == $tintDark && array_keys($tint) == array_keys($tintDark), json_encode([$tint, $tintDark]));
// C1: one set of colour names. The older ones (fed from these until 1.88.0) were renamed to shadcn's in every rule, the
// inline styles app.js writes and the tests: none is defined or read any more, so no rule reads a name nothing sets.
$html = (string)file_get_contents("$pub/app.html");
$gone = ['--bg', '--surface', '--sunk', '--ink', '--line', '--accent-ink', '--accent-soft', '--warn', '--danger', '--sans', '--serif', '--mono', '--sc-muted', '--sc-accent'];
$left = [];
foreach ($gone as $g) foreach (['app.css' => $css, 'app.js' => $js, 'app.html' => $html] as $f => $src) if (preg_match('/(?<![\w-])' . preg_quote($g, '/') . '(?![\w-])/', $src)) $left[] = "$f $g";
check('ui next: one set of colour names: no older name (--bg, --ink, --line, --sc-muted…) is defined or read (C1)', $left === [], json_encode($left));
// --muted and --accent kept their names with shadcn's meaning (a calm surface, the hover grey): they are never a text
// colour (before C1, --muted was the secondary text, now --muted-foreground, and --accent the app's colour, now --brand)
preg_match_all('/(?<![\w-])color:var\(--(?:muted|accent)\)/', $css, $txt);
check('ui next: --muted and --accent are surfaces now (shadcn), never a text colour', $txt[0] === [], json_encode($txt[0]));
// every token a rule reads is defined, in app.css or by app.js (a misspelt or removed name would silently fall back)
preg_match_all('/(?<![\w-])(--[\w-]+)\s*:/', $css . $html, $d1); preg_match_all("/setProperty\('(--[\w-]+)'/", $js, $d2); preg_match_all('/(--[\w-]+):/', $js, $d3);
preg_match_all('/var\((--[\w-]+)/', $css, $rd);
$undef = array_values(array_diff(array_unique($rd[1]), $d1[1], $d2[1], $d3[1]));
check('ui next: every token app.css reads is defined (in app.css, or set by app.js)', count($rd[1]) > 1000 && $undef === [], json_encode($undef));
// C1, dead CSS: [hidden]{display:none!important} is set once at the top; a rule that hides X[hidden] again changes nothing
preg_match_all('/(?:^|[}\s])([^{}@]*\[hidden\][^{}]*)\{\s*display:\s*none\s*;?\s*\}/', $css, $hid);
$again = array_values(array_filter(array_map('trim', $hid[1]), fn($s) => $s !== '[hidden]' && !array_filter(explode(',', $s), fn($p) => !str_ends_with(trim($p), '[hidden]'))));
check('ui next: no rule hides X[hidden] again (the global [hidden] rule already does, !important) (C1)', str_contains($css, '[hidden]{display:none!important}') && $again === [], json_encode($again));

// ---------- the scale ----------
// 1.74.0 (D2), a decision: the owner validated the socle, so the type steps are the socle's (--fs-1…7, checked in
// ui_components.php and assess_f.php). 1.88.0 (D15b): the scale (--fs, --sp, --r, --h-btn) is set in :root and nowhere else.
preg_match_all('/([^{}]*)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
$scale = []; $where = [];
// 1.247.0: a customer's theme (Theme, :root[data-skin=<id>]) may set its own corners, nothing else of the scale
foreach ($rules as [, $sel, $body]) if (!(preg_match('/^:root\[data-skin=\w+\]$/', trim((string)preg_replace('~/\*.*?\*/~s', '', $sel))) && !preg_match('/--(fs|sp|h-btn)/', $body)) && preg_match_all('/(--(?:fs|sp|r|r-sm|r-pill|h-btn|h-btn-sm|radius)(?:-\d+|-half)?)\s*:/', $body, $mm)) {
    if (trim($sel) !== ':root') $scale[] = trim($sel) . ' ' . implode(',', $mm[1]);
    foreach ($mm[1] as $t) $where[$t] = ($where[$t] ?? 0) + 1;
}
$twice = array_keys(array_filter($where, fn($n) => $n > 1));
check('ui next: only :root sets the scale (--fs-1…7, --sp, --r, --h-btn), each step once', isset($where['--fs-7'], $where['--sp-6'], $where['--h-btn']) && $scale === [] && $twice === [],
    json_encode([$scale, $twice]));
// Geist is named in its @font-face and in the font tokens, nowhere else: every rule reads it through var(--font-sans)
preg_match_all('/([^{}]*)\{([^{}]*Geist[^{}]*)\}/', $css, $g, PREG_SET_ORDER);
$leak = [];
foreach ($g as [, $sel, $body]) if (trim($sel) !== ':root' && !str_contains($sel, '@font-face')) $leak[] = trim($sel);
check('ui next: Geist is named only in its @font-face and in the font tokens of :root', $g !== [] && $leak === [] && str_contains($light['--font-sans'] ?? '', 'Geist'), json_encode($leak));
// the font files, from where app.css is served (v/<version>/app.css)
preg_match_all('/@font-face\s*\{[^}]*\}/', $css, $ff);
$urls = [];
foreach ($ff[0] as $f) if (preg_match_all('/url\("?([^")]+)"?\)/', $f, $u)) $urls = array_merge($urls, $u[1]);
$bad = array_values(array_filter(array_unique($urls), fn($u) => !str_starts_with($u, '../../vendor/') || !is_file($pub . '/' . substr($u, 6))));
check('ui next: the @font-face files exist, addressed from v/<version>/app.css', count(array_unique($urls)) === 2 && $bad === [], json_encode($bad ?: $urls));

// ---------- one interface, at the top of app.js ----------
$lines = explode("\n", $js);
$at = fn(string $needle) => ($i = array_search(true, array_map(fn($l) => str_contains($l, $needle), $lines), true)) === false ? 99999 : $i + 1;
$clear = "localStorage.removeItem(LSK + 'talixio.ui')";
check('ui next: app.js clears the kept choice and takes ?ui= out of the address at its top, after LSK', $at("const LSK") < $at($clear)
    && $at($clear) < 20 && $at("q.delete('ui')") < 20 && str_contains($js, 'history.replaceState(history.state'), $at($clear) . ' ' . $at("q.delete('ui')"));
check('ui next: app.js always loads icons.js and ui.js, at its top, and has icon()', (bool)preg_match("/^\{ const here = [^\n]*\n\s*for \(const f of \['icons\.js', 'ui\.js'\]\)/m", $js)
    && $at("['icons.js', 'ui.js']") < 20 && str_contains($js, 'function icon('), (string)$at("['icons.js', 'ui.js']"));
$html = (string)file_get_contents("$pub/app.html");
$flag = array_values(array_filter(['ui-next', 'UI_NEXT', 'uiMode', 'uiSwitch', 'uiModeField', "get('ui')"], fn($n) => str_contains($js . $html . $css, $n)));
check('ui next: no flag is left: no ui-next class, UI_NEXT, uiMode(), uiSwitch or ?ui= reading in app.js, app.html or app.css', $flag === [] && substr_count($js, "'talixio.ui'") === 1,
    json_encode($flag) . ' ' . substr_count($js, "'talixio.ui'"));
check('ui next: the page does not load them itself (app.js does, once)', !preg_match('/(ui|icons)\.js|vendor\/geist/', $html));
$icon = (string)shell_exec('node -e ' . escapeshellarg('const s=require("fs").readFileSync(' . json_encode("$root/web/app/010-core.js") . ',"utf8"); const m=s.match(/^function icon\(.*$/m); eval(m[0]); process.stdout.write(icon("inbox")+"|"+icon("x","i-sm"))') . ' 2>&1');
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
$gone = array_values(array_filter($files[1], fn($f) => $f !== 'app.js' && !is_file("$pub/$f"))); // app.js: made of web/app (app_script.php)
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
$parts = preg_split('~(?=/\* === section: [^*]+=== \*/)~', $raw);
array_shift($parts); // everything before the first step's section
$unbalanced = [];
foreach ($parts as $part) {
    $name = preg_match('~/\* === (section: [^*]+?) === \*/~', $part, $hm) ? $hm[1] : '?';
    $body = preg_replace('~/\*.*?\*/~s', '', $part);
    $depth = 0; $low = 0;
    foreach (str_split($body) as $ch) { if ($ch === '{') $depth++; elseif ($ch === '}') { $depth--; $low = min($low, $depth); } }
    if ($depth !== 0 || $low < 0) $unbalanced[] = "$name ($depth, $low)";
}
check('ui next: there are step sections in app.css', count($parts) >= 3, (string)count($parts));
check('ui next: every step section of app.css closes the braces it opens, no more', $unbalanced === [], json_encode($unbalanced, JSON_UNESCAPED_UNICODE));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
