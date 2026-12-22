<?php
declare(strict_types=1);
// Redesign D14: the accessibility and responsive pass over the interface. Its CSS is the last section of app.css, where every
// size is a token; its script adds attributes and listeners at start (a skip link, the main landmark named after the page,
// aria-current on the navigation, the reader's focus, the sign-in's focus, one field's name), and app.html has none of it.
// 1.88.0 (D15b): one interface: no .ui-next, no flag in the script. The browser side (every view at five widths in both
// themes, the keyboard, the dialogs, reduced motion, 200 % zoom, the journey) is tests/browser/a11y.mjs.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$raw = (string)file_get_contents("$pub/app.css");
$html = (string)file_get_contents("$pub/app.html");
$js = (string)file_get_contents("$pub/app.js");
$fr = (string)file_get_contents("$pub/i18n/fr.js");
$head = '/* === section: a11y pass (D14) === */';

// ---------- the section ----------
$at = strpos($raw, $head);
$d10 = strpos($raw, '/* === section: pilotage (D10) === */');
check('ui a11y: app.css has the a11y section, once, after the pilotage (D10)', $at !== false && substr_count($raw, $head) === 1 && $d10 !== false && $at > $d10);
$sec = $at === false ? '' : substr($raw, $at + strlen($head));
if (preg_match('~\n/\* ={3}~', $sec, $m, PREG_OFFSET_CAPTURE)) $sec = substr($sec, 0, $m[0][1]); // up to the next section, if one follows
$css = preg_replace('~/\*.*?\*/~s', '', $sec);
check('ui a11y: every brace of the section is closed', $css !== '' && substr_count($css, '{') === substr_count($css, '}'));

$sels = []; $medias = [];
$walk = function (string $src) use (&$walk, &$sels, &$medias) {
    $i = 0; $n = strlen($src);
    while ($i < $n) {
        $o = strpos($src, '{', $i); if ($o === false) break;
        $sel = trim(substr($src, $i, $o - $i));
        $depth = 1; $j = $o + 1;
        while ($j < $n && $depth) { if ($src[$j] === '{') $depth++; elseif ($src[$j] === '}') $depth--; $j++; }
        $body = substr($src, $o + 1, $j - $o - 2);
        if (str_starts_with($sel, '@')) { $medias[] = $sel; $walk($body); } else $sels[] = $sel;
        $i = $j;
    }
};
$walk($css);
check('ui a11y: the section has rules', count($sels) >= 10, (string)count($sels));
$noFlag = [];
$split = function (string $s): array { // at the commas outside brackets (:is() and :not() nest)
    $out = []; $d = 0; $cur = '';
    foreach (str_split($s) as $ch) { if ($ch === '(') $d++; elseif ($ch === ')') $d--; if ($ch === ',' && $d === 0) { $out[] = $cur; $cur = ''; } else $cur .= $ch; }
    return [...$out, $cur];
};
foreach ($sels as $s) foreach ($split($s) as $part) if (str_contains(trim($part), 'ui-next')) $noFlag[] = trim($part);
check('ui a11y: no selector of the section names ui-next any more (1.88.0)', $noFlag === [], json_encode(array_slice($noFlag, 0, 6)));

// sizes and colours from the tokens only
preg_match_all('/font-size:\s*([^;}]+)/', $css, $fs);
$rawFs = array_values(array_filter(array_map('trim', $fs[1]), fn($v) => !preg_match('/^var\(--fs-\d\)$/', $v)));
check('ui a11y: every font size is a --fs token', $rawFs === [], json_encode($rawFs));
preg_match_all('/border-radius:\s*([^;}]+)/', $css, $br);
$rawR = array_values(array_filter(array_map('trim', $br[1]), fn($v) => !preg_match('/^((var\(--r(-sm|-pill)?\)|0|50%)\s*){1,4}$/', $v)));
check('ui a11y: every radius is --r-sm, --r, --r-pill, a circle or none', $rawR === [], json_encode($rawR));
preg_match_all('/(?<![\w-])(?:gap|padding|margin):\s*([^;}]+)/', $css, $gp);
$rawG = array_values(array_filter(array_map('trim', $gp[1]), fn($v) => !preg_match('/^((var\(--sp-\d\)|0)\s*){1,4}$/', $v)));
check('ui a11y: every gap, padding and margin is a spacing step', $rawG === [], json_encode($rawG));
$body = preg_replace(['/(?<![\w-]):root\s*\{[^}]*\}/', '/@media[^{]*\{/'], ['', '{'], $css); // a breakpoint's width is not a size
preg_match_all('/(?<![\w.-])(\d+(?:\.\d+)?)(px|rem|em|ms|s)\b/', $body, $un, PREG_SET_ORDER);
$rawU = array_values(array_filter(array_map(fn($u) => $u[0], $un), fn($u) => !preg_match('/^[012]px$/', $u)));
check('ui a11y: no length over 2px, no rem, no duration outside the token block', $rawU === [], json_encode($rawU));
check('ui a11y: no colour written out: only the tokens', !preg_match('/#[0-9a-f]{3,8}\b(?![\w-])|rgba?\(|hsla?\(|oklch\(|\blab\(/i', preg_replace('/#[a-z][\w-]*[a-z_-][\w-]*/i', '', $body))
    && !preg_match('/:\s*[^;]*\b(white|black|red|green|blue|gray|grey|silver|orange|yellow|purple|pink|teal|navy)\b/i', $body));

preg_match_all('/(?<![\w-]):root\s*\{([^}]*)\}/', $css, $tk);
$tok = [];
foreach ($tk[1] as $b) if (preg_match_all('/(--[\w-]+)\s*:\s*([^;]+)/', $b, $mm, PREG_SET_ORDER)) foreach ($mm as [, $k, $v]) $tok[$k] = trim($v);
check('ui a11y: its one token is new (--a11y-line-min), not the scale nor another step\'s', array_keys($tok) === ['--a11y-line-min'] && substr_count($raw, '--a11y-line-min:') === 1, json_encode($tok));
check('ui a11y: the phone breakpoint is the socle\'s (760px), and reduced motion has its block', in_array('@media (max-width:760px)', $medias, true) && in_array('@media (prefers-reduced-motion:reduce)', $medias, true), json_encode($medias));

// what the section does
check('ui a11y: the skip link hides above the page and shows on focus, at a phone\'s target height', (bool)preg_match('/(?<![\w-])\.skip-link\{[^}]*position:fixed[^}]*min-height:var\(--h-btn-lg\)/', $css)
    && (bool)preg_match('/(?<![\w-])\.skip-link:focus\{[^}]*transform:none/', $css));
check('ui a11y: main and the reader take the focus without a ring around the whole page', str_contains($css, "\n#shell main:focus,#viewer:focus{outline:none}"));
$all = preg_replace('~/\*.*?\*/~s', '', (string)file_get_contents("$root/web/public/app.css"));
check('ui a11y: the search fields keep a 3:1 edge (--input), the ring still showing on focus', (bool)preg_match('/\n:root input:where\([^{]*\{[^}]*border:1px solid var\(--input\)/', $all) // 1.226.3: every field has it, no longer a list of ids
    && !preg_match('/#(set-search|search-q|jobs-search|cd-dep-q)[^{}]*\{[^}]*border(-color)?:/', $all) && (bool)preg_match('/:root select:focus-visible\{[^}]*border-color:var\(--ring\)/', $all));
check('ui a11y: the palette\'s field shows a ring when it has the focus (D4 left it to the audit)', (bool)preg_match('/\n#palette \.command-head:focus-within\{[^}]*var\(--ring\)/', $css));
check('ui a11y: Privacy\'s chips and its chosen letter read at 4.5:1', (bool)preg_match('/\n#view-privacy \.pv-chips span\{[^}]*background:transparent/', $css)
    && (bool)preg_match('/\n#view-privacy \.pii-letters button\.on\{[^}]*color:var\(--primary-foreground\)/', $css));
check('ui a11y: on a phone the small buttons and fields of the plain pages grow to 44 px', (bool)preg_match('/@media \(max-width:760px\)\{.*#view-settings.*min-height:var\(--h-btn-lg\)/s', $css)
    && (bool)preg_match('/@media \(max-width:760px\)\{.*#view-chat #input\{min-height:var\(--h-btn-lg\)\}/s', $css));
check('ui a11y: with reduced motion asked, nothing moves', (bool)preg_match('/@media \(prefers-reduced-motion:reduce\)\{\*,\*::before,\*::after\{transition:none!important;animation:none!important\}/', $css));

// ---------- the markup has none of it ----------
check('ui a11y: app.html has no skip link, aria-current nor main label of its own (the script adds them)', !str_contains($html, 'skip-link') && !str_contains($html, 'aria-current') && str_contains($html, "\n  <main>\n"));

// ---------- the script: always ----------
$a = strpos($js, '// ---- accessibility pass (D14) ----'); $z = strpos($js, '// ---- end of accessibility pass (D14) ----');
$blk = $a !== false && $z !== false && $z > $a ? substr($js, $a, $z - $a) : '';
check('ui a11y: app.js has its block, run always, after the pages\' own (pilotNext), with no flag left', $blk !== '' && str_contains($blk, 'function a11yNext(')
    && (bool)preg_match("/^a11yNext\(\);$/m", $js) && !str_contains($js, 'uiMode(') && substr_count($js, 'a11yNext();') === 1 && strpos($js, 'pilotNext();') < strpos($js, 'a11yNext();'));
$outBlk = $a === false ? $js : substr($js, 0, $a) . substr($js, (int)$z);
check('ui a11y: nothing outside its block adds them (the skip link, the rail\'s aria-current)', !preg_match('/skip-link|rail[^\n]*aria-current|function a11yNext/', $outBlk));
check('ui a11y: a skip link first in the shell, to the page\'s main', str_contains($blk, "shell.insertAdjacentHTML('afterbegin', `<a class=\"skip-link\" href=\"#\">") && str_contains($blk, "t('Skip to content')") && str_contains($blk, 'main.focus()'));
check('ui a11y: route() is wrapped, not rewritten: aria-current on the active entries, main named after the page, More lit on a phone',
    str_contains($blk, 'const routed = route;') && str_contains($blk, "setAttribute('aria-current', 'page')") && str_contains($blk, "main.setAttribute('aria-label', name)") && str_contains($blk, "classList.toggle('active'"));
check('ui a11y: the reader takes the focus, keeps Tab and gives the focus back', str_contains($blk, 'viewer.tabIndex = -1') && str_contains($blk, "attributeFilter: ['hidden']") && str_contains($blk, "e.key !== 'Tab'"));
check('ui a11y: the sign-in puts the focus in its field; the never-mask list gets a name', str_contains($blk, 'showLogin = function') && str_contains($blk, "\$('#pii-never')?.setAttribute('aria-label', t('Never mask'))"));
preg_match_all("/\bt\('((?:[^'\\\\]|\\\\.)+)'/", $blk, $st);
$keys = array_values(array_unique($st[1]));
$noFr = array_values(array_filter($keys, fn($k) => !str_contains($fr, json_encode(stripslashes($k), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ':')));
check('ui a11y: every string it shows has its French', count($keys) >= 2 && $noFr === [], json_encode($noFr));
check('ui a11y: the French says « Aller au contenu »', str_contains($fr, '"Skip to content": "Aller au contenu"'));

// ---------- the browser suite runs ----------
$run = (string)file_get_contents("$root/tests/browser/run.mjs");
check('ui a11y: the browser suite a11y runs before the flows, the palette still last', (bool)preg_match("/'inbox', 'pilotage', 'a11y', 'flows', 'palette'\]/", $run));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
