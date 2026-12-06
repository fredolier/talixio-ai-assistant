<?php
declare(strict_types=1);
// 1.75.0 (redesign D3, docs/design/redesign/tech-components.md §5): the shell (sidebar in groups, icon rail, bottom bar of
// five). Its CSS is one section of app.css where every size is a token and the menus' places outrank the generic menu.
// 1.88.0 (D15b): one interface: the section's selectors no longer need .ui-next, the rail's entries in app.html lost their
// inline icons (app.js gives each its sprite icon), and app.js builds the shell always. The browser side is in
// tests/browser/shell.mjs.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$raw = (string)file_get_contents("$pub/app.css");
$html = (string)file_get_contents("$pub/app.html");
$js = (string)file_get_contents("$pub/app.js");
$head = '/* === section: shell (D3) === */';

// ---------- the section ----------
$at = strpos($raw, $head);
$d1 = strpos($raw, "1.73.0: the redesign's base");
check('ui shell: app.css has the shell section, once, after the foundations (D1)', $at !== false && substr_count($raw, $head) === 1 && $d1 !== false && $at > $d1);
$sec = $at === false ? '' : substr($raw, $at + strlen($head));
if (preg_match('~\n/\* ={3}~', $sec, $m, PREG_OFFSET_CAPTURE)) $sec = substr($sec, 0, $m[0][1]); // up to the next section, if one follows
$css = preg_replace('~/\*.*?\*/~s', '', $sec);

// every rule's selector, in or out of @media
$sels = [];
$walk = function (string $src) use (&$walk, &$sels) {
    $i = 0; $n = strlen($src);
    while ($i < $n) {
        $o = strpos($src, '{', $i); if ($o === false) break;
        $sel = trim(substr($src, $i, $o - $i));
        $depth = 1; $j = $o + 1;
        while ($j < $n && $depth) { if ($src[$j] === '{') $depth++; elseif ($src[$j] === '}') $depth--; $j++; }
        $body = substr($src, $o + 1, $j - $o - 2);
        if (str_starts_with($sel, '@')) $walk($body); else $sels[] = $sel;
        $i = $j;
    }
};
$walk($css);
$bad = [];
foreach ($sels as $s) foreach (preg_split('/,(?![^(]*\))/', $s) as $part) if (str_contains($part, 'ui-next')) $bad[] = trim($part);
check('ui shell: the section has rules', count($sels) > 30, (string)count($sels));
check('ui shell: no selector of the section names ui-next any more (1.88.0)', $bad === [], json_encode(array_slice($bad, 0, 6)));
$weak = [];
foreach ($sels as $s) foreach (preg_split('/,(?![^(]*\))/', $s) as $part)
    if (preg_match('/(account|more|assistant|rail-space|space)-menu\b/', $part) && !preg_match('/\.(rail|shell|topbar|space-head)\b[^,]*\s[^,]*-menu/', $part)) $weak[] = trim($part);
check('ui shell: the menus\' places outrank the generic .space-menu (an ancestor first, CLAUDE.md)', $weak === [], json_encode($weak));

// sizes from the scale only (the rules of tests/more/assess_f.php, and the same for padding, margin and colours)
preg_match_all('/font-size:\s*([^;}]+)/', $css, $fs);
$rawFs = array_values(array_filter(array_map('trim', $fs[1]), fn($v) => !preg_match('/^var\(--fs-\d\)$/', $v)));
check('ui shell: every font size is a --fs token', $fs[1] !== [] && $rawFs === [], json_encode($rawFs));
preg_match_all('/border-radius:\s*([^;}]+)/', $css, $br);
$rawR = array_values(array_filter(array_map('trim', $br[1]), fn($v) => !preg_match('/^((var\(--r(-sm|-pill)?\)|0|50%)\s*){1,4}$/', $v)));
check('ui shell: every radius is --r-sm, --r, --r-pill, a circle or none', $rawR === [], json_encode($rawR));
preg_match_all('/(?<![\w-])gap:\s*([^;}]+)/', $css, $gp);
$rawG = array_values(array_filter(array_map('trim', $gp[1]), fn($v) => !preg_match('/^((var\(--sp-\d\)|0|[12]px)\s*){1,2}$/', $v)));
check('ui shell: every gap is a spacing step', $gp[1] !== [] && $rawG === [], json_encode($rawG));
preg_match_all('/(?<![\w-])(?:padding|margin)(?:-[a-z]+)?:\s*([^;}]+)/', $css, $pm);
$term = '(var\(--sp-\d\)|0|[12]px|auto|calc\([^;]*?var\(--sp-\d\)[^;]*?\)|env\([^)]*\)|calc\(\s*-1\s*\*\s*var\(--sp-\d\)\s*\)|calc\(\s*var\(--[\w-]+\)\s*\+\s*env\([^)]*\)\s*\))';
$rawP = array_values(array_filter(array_map('trim', $pm[1]), fn($v) => !preg_match('/^(' . $term . '\s*){1,4}$/', $v)));
check('ui shell: every padding and margin is built from spacing steps', $pm[1] !== [] && $rawP === [], json_encode($rawP));
check('ui shell: no colour written out: only the tokens', !preg_match('/#[0-9a-f]{3,8}\b|rgba?\(|hsla?\(/i', $css), (string)(preg_match('/#[0-9a-f]{3,8}\b|rgba?\([^)]*\)/i', $css, $c) ? $c[0] : ''));
// the sizes the socle has and app.css had not: defined here, in :root, with the socle's values
preg_match_all('/(?<![\w-]):root\s*\{([^}]*)\}/', $css, $tk);
$tok = [];
foreach ($tk[1] as $body) if (preg_match_all('/(--[\w-]+)\s*:\s*([^;]+)/', $body, $mm, PREG_SET_ORDER)) foreach ($mm as [, $k, $v]) $tok[$k] = trim($v);
$socle = (string)file_get_contents("$root/docs/design/redesign/maquettes/socle/tokens.css");
$off = [];
foreach ($tok as $k => $v) if (!preg_match('/' . preg_quote($k, '/') . ':\s*' . preg_quote($v, '/') . '\s*;/', $socle)) $off[] = "$k: $v";
check('ui shell: the shell\'s own sizes (sidebar widths, heights) are the socle\'s', isset($tok['--sidebar-w'], $tok['--sidebar-w-collapsed'], $tok['--h-nav'], $tok['--h-tabbar']) && $off === [], json_encode($off ?: $tok));
check('ui shell: and none of them is the scale (--fs, --sp, --r, --h-btn)', array_filter(array_keys($tok), fn($k) => preg_match('/^--(fs|sp|r|h-btn)(-|$)/', $k)) === []);
check('ui shell: the breakpoints are the socle\'s (760 / 761-1279 / 1280)', str_contains($css, '(max-width:760px)') && str_contains($css, '(min-width:761px)') && str_contains($css, '(max-width:1279px)'));

// ---------- the markup: app.html's entries have no icon of their own, app.js gives each the sprite's ----------
$rail = preg_match('~<nav class="rail"[^>]*>(.*?)\n  </nav>~s', $html, $m) ? $m[1] : '';
preg_match_all('~<a href="#(\w+)" data-view="\1"[^>]*><span>~', $rail, $links);
check('ui shell: the rail\'s eight entries in app.html carry no inline icon (1.88.0: app.js adds the sprite\'s)', $links[1] === ['chat', 'board', 'library', 'apps', 'notifications', 'mail', 'people', 'pilotage']
    && !preg_match('~<a href="#\w+" data-view="\w+"[^>]*><svg~', $rail), json_encode($links[1]));
check('ui shell: nor does More (app.js adds its icon)', (bool)preg_match('~id="more-btn"[^>]*><span>More</span></button>~', $rail));
check('ui shell: app.html has no sprite icon and no group of its own (app.js adds them)', !str_contains($html, 'href="#i-') && !str_contains($html, 'nav-group') && !str_contains($html, 'nav-label'));

// ---------- the script: always, with icons the sprite has ----------
check('ui shell: app.js builds the shell always, at its start, and only shellNext sets the rail\'s width at start', (bool)preg_match('/^shellNext\(\);$/m', $js) && str_contains($js, 'function shellNext(')
    && !preg_match('/^(else )?applyRail\(railCollapsed\(\)\);$/m', $js) && str_contains($js, "\$('#more-btn').insertAdjacentHTML('afterbegin', icon('layout-grid'))"));
$map = preg_match('/const NAV_ICONS = \{([^}]*)\}/', $js, $m) ? $m[1] : '';
preg_match_all("/(\w+): '([\w-]+)'/", $map, $ic, PREG_SET_ORDER);
$sprite = (string)file_get_contents("$pub/icons.js");
$none = array_values(array_filter($ic, fn($p) => !preg_match('/"' . preg_quote($p[2], '/') . '"/', $sprite)));
check('ui shell: every view has a Lucide icon, and the sprite has each', count($ic) >= 14 && $none === [], json_encode(array_column($none, 2)));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
