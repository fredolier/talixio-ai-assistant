<?php
declare(strict_types=1);
// Redesign cleanup C2: the markup's last inline pictures became the sprite's icons, and the D14 audit's leftovers were closed
// (an h1 per page, the reader's backdrop, Settings' tabs on a phone, the chat at 200 % zoom, a chart's dates). Its CSS is one
// section at the end of app.css, sizes from tokens; app.html draws no picture and has no h1 in the shell; its script adds the
// icons, the backdrop and the heading. The browser side is tests/browser/a11y.mjs (cleanupC2) and palette.mjs.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$raw = (string)file_get_contents("$pub/app.css");
$html = (string)file_get_contents("$pub/app.html");
$js = (string)file_get_contents("$pub/app.js");
$build = (string)file_get_contents("$root/web/vendor-src/lucide/build-icons.mjs");
$icons = (string)file_get_contents("$pub/icons.js");
$head = '/* === section: cleanup (C2) === */';

// ---------- the section ----------
$at = strpos($raw, $head);
check('ui cleanup: app.css has the C2 section, once, after the a11y pass (D14)', $at !== false && substr_count($raw, $head) === 1 && $at > (int)strpos($raw, '/* === section: a11y pass (D14) === */'));
$sec = $at === false ? '' : substr($raw, $at + strlen($head));
if (preg_match('~\n/\* ={3}~', $sec, $m, PREG_OFFSET_CAPTURE)) $sec = substr($sec, 0, $m[0][1]);
$css = preg_replace('~/\*.*?\*/~s', '', $sec);
check('ui cleanup: every brace of the section is closed', $css !== '' && substr_count($css, '{') === substr_count($css, '}'));
preg_match_all('/font-size:\s*([^;}]+)/', $css, $fs);
check('ui cleanup: no font size of its own', $fs[1] === [], json_encode($fs[1]));
preg_match_all('/(?<![\w-])(?:gap|padding|margin):\s*([^;}]+)/', $css, $gp);
$rawG = array_values(array_filter(array_map('trim', $gp[1]), fn($v) => !preg_match('/^((var\(--sp-\d\)|0)\s*){1,4}$/', $v)));
check('ui cleanup: every gap, padding and margin is a spacing step', $rawG === [], json_encode($rawG));
$body = preg_replace(['/(?<![\w-]):root\s*\{[^}]*\}/', '/@media[^{]*\{/'], ['', '{'], $css);
preg_match_all('/(?<![\w.-])(\d+(?:\.\d+)?)(px|rem|em|vh|vw|ms|s)\b/', $body, $un, PREG_SET_ORDER);
check('ui cleanup: no length outside the token block', $un === [], json_encode(array_map(fn($u) => $u[0], $un)));
check('ui cleanup: no colour written out: only the tokens', !preg_match('/#[0-9a-f]{3,8}\b(?![\w-])|rgba?\(|hsla?\(|oklch\(/i', preg_replace('/#[a-z][\w-]*[a-z_-][\w-]*/i', '', $body)));
preg_match_all('/(?<![\w-]):root\s*\{([^}]*)\}/', $css, $tk);
$tok = [];
foreach ($tk[1] as $b) if (preg_match_all('/(--[\w-]+)\s*:\s*([^;]+)/', $b, $mm, PREG_SET_ORDER)) foreach ($mm as [, $k, $v]) $tok[$k] = trim($v);
$dup = array_values(array_filter(array_keys($tok), fn($k) => substr_count($raw, "$k:") !== 1));
check('ui cleanup: its tokens are its own (one :root block), set nowhere else', count($tk[1]) === 1 && count($tok) >= 5 && $dup === [], json_encode([$tok, $dup]));
preg_match_all('/@media[^{]*/', $css, $md);
check('ui cleanup: the phone breakpoint is the socle\'s (760px)', array_values(array_unique(array_map('trim', $md[0]))) === ['@media (max-width:760px)', '@media (max-height:500px)'], json_encode($md[0]));

// what the section does
check('ui cleanup: the reader\'s backdrop is a fixed layer under the box (same layer, before it)', (bool)preg_match('/\n\.viewer-scrim\{position:fixed;inset:0;z-index:9\}/', $css));
check('ui cleanup: a chart\'s dates are cut with an ellipsis, not let out', (bool)preg_match('/\n\.x-axis span\{[^}]*overflow:hidden;text-overflow:ellipsis/', $css));
check('ui cleanup: Settings\' section tabs reach 44 px on a phone', str_contains($css, '@media (max-width:760px){#view-settings .set-tabs .tab{min-height:var(--h-btn-lg)}}'));
check('ui cleanup: a short window caps the docked approvals', str_contains($css, '@media (max-height:500px){.chat-view .approvals{max-height:var(--approvals-short)}}'));

// ---------- the markup draws no picture ----------
check('ui cleanup: app.html has no inline picture left (the sprite draws them)', substr_count($html, '<svg') === 0, (string)substr_count($html, '<svg'));
check('ui cleanup: app.html has no h1 in the shell (the sign-in\'s only): the script adds the page\'s', substr_count($html, '<h1') === 1 && strpos($html, '<h1') < strpos($html, 'id="shell"'));
// app.js: its drawings are the sprite's use, the logo marks and the two charts (pring, pspark) only
preg_match_all('/<svg(?![^>]*aria-hidden="true"><use href="#i-)[^>]*>/', $js, $own);
$own = array_values(array_filter($own[0], fn($s) => !preg_match('/class="(?:[^"]*\b)?(logo|pring|pspark)\b/', $s) && !str_contains($s, '${')));
check('ui cleanup: app.js draws no picture of its own beyond the logo and the charts', $own === [], json_encode(array_slice($own, 0, 4)));

// ---------- the script ----------
$a = strpos($js, '// ---- cleanup (C2) ----'); $z = strpos($js, '// ---- end of cleanup (C2) ----');
$blk = $a !== false && $z > $a ? substr($js, $a, $z - $a) : '';
check('ui cleanup: the shell\'s icons are added from the sprite before the shell is set up', $blk !== '' && str_contains($blk, 'function markupIcons(') && strpos($js, 'markupIcons();') < strpos($js, "\nshellNext();")
    && preg_match_all("/icon\('[a-z-]+'/", $blk) >= 6);
$a2 = strpos($js, "// ---- cleanup (C2): the reader's backdrop, the page's heading ----"); $z2 = strpos($js, "// ---- end of cleanup (C2): the reader's backdrop, the page's heading ----");
$blk2 = $a2 !== false && $z2 > $a2 ? substr($js, $a2, $z2 - $a2) : '';
check('ui cleanup: after the a11y pass, the backdrop shuts the reader and the page gets an h1 named like main', $blk2 !== '' && $a2 > (int)strpos($js, 'a11yNext();')
    && str_contains($blk2, 'closeViewer()') && str_contains($blk2, 'e.stopPropagation()') && str_contains($blk2, "attributeFilter: ['aria-label']") && str_contains($blk2, "createElement('h1')"));
check('ui cleanup: the palette lists Background work under its page\'s name', str_contains($js, "['jobs', 'Background work', 'background jobs missions']") && !str_contains($js, "['jobs', 'Missions'"));

// ---------- the sprite ----------
$need = ['panel-left-close', 'cloud', 'server', 'timer', 'calendar', 'log-out', 'chevron-up', 'chevron-down', 'x', 'shield-check'];
$miss = array_values(array_filter($need, fn($n) => !str_contains($icons, "\"$n\"") && !str_contains($icons, "'$n'") && !str_contains($icons, "i-$n")));
check('ui cleanup: the icons it uses are in the generated sprite, and in its build list', $miss === [] && str_contains($build, 'panel-left-close'), json_encode($miss));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
