<?php
// The assessor's batch F (1.69.0), Q8: one type, spacing and radius scale, and one button with a fixed height.
// Static checks on app.css; the browser suite measures the buttons themselves (tests/browser/design.mjs).
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
// 1.73.0: every style sheet of the app, not only app.css (the redesign keeps its CSS in app.css, but a new sheet is read too)
$sheets = glob("$root/web/public/*.css") ?: [];
$css = implode("\n", array_map(fn($f) => (string)file_get_contents($f), $sheets));
check('assess Q8: the app\'s style sheets are read (app.css among them)', in_array("$root/web/public/app.css", $sheets, true), json_encode($sheets));
$html = (string)file_get_contents("$root/web/public/app.html");
$js = (string)file_get_contents("$root/web/public/app.js");
$noComments = preg_replace('~/\*.*?\*/~s', '', $css);

// the tokens, once, in :root
$root1 = preg_match('/:root\{([^}]*--fs-1[^}]*)\}/', $noComments, $m) ? $m[1] : '';
$want = ['--fs-1', '--fs-2', '--fs-3', '--fs-4', '--fs-5', '--sp-1', '--sp-2', '--sp-3', '--sp-4', '--sp-5', '--sp-6', '--r-sm', '--r', '--r-pill', '--h-btn', '--h-btn-sm'];
$missing = array_values(array_filter($want, fn($t) => !preg_match('/' . preg_quote($t, '/') . ':/', $root1)));
check('assess Q8: the type, spacing, radius and button-height tokens are defined in :root', $missing === [], json_encode($missing));
preg_match_all('/--sp-(\d):(\d+)px/', $root1, $sp, PREG_SET_ORDER);
check('assess Q8: the spacing steps are 4 px apart', count($sp) === 6 && array_reduce($sp, fn($ok, $s) => $ok && (int)$s[2] === 4 * (int)$s[1], true), json_encode($sp));
check('assess Q8: --r-sm is 6px, --r 12px, --r-pill a pill', (bool)preg_match('/--r-sm:6px/', $root1) && (bool)preg_match('/--r:12px/', $root1) && (bool)preg_match('/--r-pill:\d{3,}px/', $root1));

// 1.74.0, a decision (redesign D2): two type scales live side by side until the switch-over. The old interface keeps the
// five steps above (--fs-1…5 in :root). The new one (?ui=next, class ui-next on <html>) takes the socle's seven steps,
// 12/13/14/16/20/24/32 px, which the owner validated with the socle on 6 Dec 2026 (docs/design/redesign/maquettes/socle/
// tokens.css); they are defined once, in :root.ui-next. Spacing, radii and button heights are the same in both.
$next = preg_match_all('/:root\.ui-next\{([^}]*)\}/', $noComments, $nx) ? implode(';', $nx[1]) : '';
$steps = [];
for ($i = 1; $i <= 7; $i++) $steps[] = preg_match('/--fs-' . $i . ':\s*([\d.]+)rem/', $next, $n) ? (float)$n[1] * 16 : null;
check('assess Q8 (1.74.0 decision): the new interface\'s type scale is the socle\'s, 12/13/14/16/20/24/32 px, in :root.ui-next', $steps === [12.0, 13.0, 14.0, 16.0, 20.0, 24.0, 32.0], json_encode($steps));
check('assess Q8 (1.74.0 decision): spacing, radii and button heights are not redefined for the new interface',
    !preg_match('/--(sp-[1-6]|r|r-sm|r-pill|h-btn|h-btn-sm):/', $next), $next === '' ? 'no :root.ui-next' : '');
// each rule with its selector, to tell the old interface's rules from the new one's (.ui-next in the selector)
preg_match_all('/([^{}]+)\{([^{}]*)\}/', $noComments, $ruleSets, PREG_SET_ORDER);
$decls = function (string $prop) use ($ruleSets): array {
    $out = [];
    foreach ($ruleSets as [, $sel, $body]) if (preg_match_all('/(?<![\w-])' . $prop . ':\s*([^;}!]+)/', $body, $m))
        foreach ($m[1] as $v) $out[] = [str_contains($sel, '.ui-next'), trim($v)];
    return $out;
};

// every font size is a token, except relative sizes (em, %) and the few display titles above the scale; --fs-6 and
// --fs-7 exist only in the new interface's scale
$raw = array_values(array_unique(array_map(fn($d) => $d[1], array_filter($decls('font-size'), fn($d) => !preg_match($d[0] ? '/^(var\(--fs-[1-7]\)|inherit|[\d.]+em|[\d.]+%|0)$/' : '/^(var\(--fs-[1-5]\)|inherit|[\d.]+em|[\d.]+%|0)$/', $d[1])
    && !(!$d[0] && preg_match('/^([\d.]+)rem$/', $d[1], $r) && (float)$r[1] >= 1.15)))));
check('assess Q8: every font size in the app is on the scale (no stray .7rem, .74rem, 13px…)', $raw === [], json_encode($raw));

// radii: a token, a circle or none
preg_match_all('/border-radius:\s*([^;}!]+)/', $noComments, $br);
$rawR = array_values(array_unique(array_filter(array_map('trim', $br[1]), fn($v) => !preg_match('/^((var\(--r(-sm|-pill)?\)|0|50%)\s*){1,4}$/', $v))));
check('assess Q8: every border radius is --r-sm, --r, --r-pill, a circle or none', $rawR === [], json_encode($rawR));

// gaps: on the scale (1 and 2 px hairlines aside)
// (1.74.0: the new interface also has the socle's --sp-half, 2 px between grouped icons, and --sp-8…16)
$rawG = array_values(array_unique(array_map(fn($d) => $d[1], array_filter($decls('gap'), fn($d) => !preg_match($d[0] ? '/^((var\(--sp-([1-6]|half|8|10|12|16)\)|0|[12]px)\s*){1,2}$/' : '/^((var\(--sp-\d\)|0|[12]px)\s*){1,2}$/', $d[1])))));
check('assess Q8: every gap is a spacing step', $rawG === [], json_encode($rawG));

// the button: one component, a fixed height, the variants named as the brief asks
$btn = preg_match('/(?:^|\})\s*\.btn\{([^}]*)\}/', $noComments, $b) ? $b[1] : '';
check('assess Q8: .btn has a fixed height and does not wrap', str_contains($btn, 'height:var(--h-btn)') && str_contains($btn, 'white-space:nowrap'), $btn);
check('assess Q8: .btn-primary and .btn-quiet exist', (bool)preg_match('/\.btn-primary\b[^{]*\{/', $noComments) && (bool)preg_match('/\.btn-quiet\b[^{]*\{/', $noComments));
check('assess Q8: the small button has its own fixed height, defined once', preg_match_all('/\.btn\.small\b[^{]*\{[^}]*height:var\(--h-btn-sm\)/', $noComments) >= 1
    && preg_match_all('/(?:^|[},])\s*\.btn\.small\{/', $noComments) === 1);
check('assess Q8: the markup uses btn-primary and btn-quiet, not the old primary and ghost',
    !preg_match('/class="[^"]*\bbtn\b[^"]*(?<![\w-])(primary|ghost)(?![\w-])/', $html) && !preg_match('/class="[^"]*\bbtn\b[^"]*(?<![\w-])(primary|ghost)(?![\w-])/', $js));

// the badge is straight, on the tokens (the owner's choice, 1.69.0)
$seal = preg_match('/\.eu-seal,\.eu-stamp\{([^}]*)\}/', $noComments, $s) ? $s[1] : '';
check('assess Q8: the « EU · GDPR » badge is flat, no longer tilted', $seal !== '' && !str_contains($seal, 'rotate') && str_contains($seal, 'var(--r-pill)'), $seal);

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
