<?php
declare(strict_types=1);
// Redesign D7 (docs/design/redesign/maquettes/pages/taches/): the Tasks view in the new interface's preview. Its CSS is one
// section of app.css, after the shell's (D3), where every selector needs .ui-next and the view (#view-board, or one of its
// dialogs: #board-side, #card-dialog, #move-sheet), every size is a token, the board is one sideways scroller with columns of
// 200 px or more, and a "·" never starts a line. The markup and the script's hooks are unchanged. The browser side (both
// interfaces, the three widths, light and dark, drag and drop) is in tests/browser/tasks.mjs.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$raw = (string)file_get_contents("$pub/app.css");
$html = (string)file_get_contents("$pub/app.html");
$js = (string)file_get_contents("$pub/app.js");
$head = '/* === ui-next: tasks (D7) === */';

// ---------- the section ----------
$at = strpos($raw, $head);
$d3 = strpos($raw, '/* === ui-next: shell (D3) === */');
check('ui tasks: app.css has the tasks section, once, after the shell (D3)', $at !== false && substr_count($raw, $head) === 1 && $d3 !== false && $at > $d3);
$sec = $at === false ? '' : substr($raw, $at + strlen($head));
if (preg_match('~\n/\* ={3}~', $sec, $m, PREG_OFFSET_CAPTURE)) $sec = substr($sec, 0, $m[0][1]);
$css = preg_replace('~/\*.*?\*/~s', '', $sec);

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
foreach ($sels as $s) foreach (preg_split('/,(?![^(]*\))/', $s) as $part) {
    $part = trim($part);
    if ($part === ':root.ui-next') continue;
    if (!str_contains($part, '.ui-next') || !preg_match('/#(view-board|board-side|card-dialog|move-sheet)\b|:is\([^)]*#(card-dialog|move-sheet|board-side)/', $part)) $bad[] = $part;
}
check('ui tasks: the section has rules', count($sels) > 30, (string)count($sels));
check('ui tasks: every selector needs .ui-next and the Tasks view or one of its dialogs (the old interface and the other views are untouched)', $sels !== [] && $bad === [], json_encode(array_slice($bad, 0, 6)));

// sizes from the scale only
preg_match_all('/font-size:\s*([^;}]+)/', $css, $fs);
$rawFs = array_values(array_filter(array_map('trim', $fs[1]), fn($v) => !preg_match('/^var\(--fs-\d\)$/', $v)));
check('ui tasks: every font size is a --fs token', $fs[1] !== [] && $rawFs === [], json_encode($rawFs));
preg_match_all('/border-radius:\s*([^;}]+)/', $css, $br);
$rawR = array_values(array_filter(array_map('trim', $br[1]), fn($v) => !preg_match('/^((var\(--r(-sm|-pill)?\)|0|50%)\s*){1,4}$/', $v)));
check('ui tasks: every radius is --r-sm, --r, --r-pill, a circle or none', $br[1] !== [] && $rawR === [], json_encode($rawR));
preg_match_all('/(?<![\w-])gap:\s*([^;}]+)/', $css, $gp);
$rawG = array_values(array_filter(array_map('trim', $gp[1]), fn($v) => !preg_match('/^((var\(--sp-(\d+|half)\)|0|[12]px)\s*){1,2}$/', $v)));
check('ui tasks: every gap is a spacing step', $gp[1] !== [] && $rawG === [], json_encode($rawG));
preg_match_all('/(?<![\w-])(?:padding|margin)(?:-[a-z]+)?:\s*([^;}]+)/', $css, $pm);
$term = '(var\(--sp-(\d+|half)\)|0|[12]px|auto|calc\(\s*-1\s*\*\s*var\(--(sp-\d+|ring-width)\)\s*\))';
$rawP = array_values(array_filter(array_map('trim', $pm[1]), fn($v) => !preg_match('/^(' . $term . '\s*){1,4}$/', $v)));
check('ui tasks: every padding and margin is built from spacing steps', $pm[1] !== [] && $rawP === [], json_encode($rawP));
check('ui tasks: no colour written out: only the tokens', !preg_match('/#[0-9a-f]{3,8}\b|rgba?\(|hsla?\(/i', $css), (string)(preg_match('/#[0-9a-f]{3,8}\b|rgba?\([^)]*\)/i', $css, $c) ? $c[0] : ''));
$noTok = preg_replace(['/:root\.ui-next\s*\{[^}]*\}/', '/@media[^{]*/'], '', $css); // the token block and the breakpoints aside
preg_match_all('/(?<![\w.-])(\d*\.?\d+)(px|rem|em|ms|s)\b/', $noTok, $ln, PREG_SET_ORDER);
$long = array_values(array_filter(array_map(fn($x) => $x[0], $ln), fn($v) => !preg_match('/^[0-2](\.\d+)?px$/', $v)));
check('ui tasks: no length over 2 px, no rem or em, no duration outside the token block', $long === [], json_encode(array_slice($long, 0, 8)));

// the view's own sizes: defined under the flag, with the mockup's values
preg_match_all('/:root\.ui-next\s*\{([^}]*)\}/', $css, $tk);
$tok = [];
foreach ($tk[1] as $body) if (preg_match_all('/(--[\w-]+)\s*:\s*([^;]+)/', $body, $mm, PREG_SET_ORDER)) foreach ($mm as [, $k, $v]) $tok[$k] = trim($v);
$mock = (string)file_get_contents("$root/docs/design/redesign/maquettes/pages/taches/taches.css");
$off = [];
foreach ($tok as $k => $v) if (!preg_match('/^\d+px$/', $v) || !preg_match('/(?<![\d.])' . preg_quote($v, '/') . '\b/', $mock)) $off[] = "$k: $v";
check('ui tasks: the view\'s own sizes (column, agenda, tray, search, check, rail, row) are the mockup\'s', isset($tok['--board-col-min'], $tok['--w-agenda'], $tok['--tck']) && $off === [], json_encode($off ?: $tok));
check('ui tasks: and none of them is the scale (--fs, --sp, --r, --h-btn)', $tok !== [] && array_filter(array_keys($tok), fn($k) => preg_match('/^--(fs|sp|r|h-btn)(-|$)/', $k)) === []);
check('ui tasks: the breakpoints are the socle\'s (760 / 1279)', str_contains($css, '(max-width:760px)') && str_contains($css, '(max-width:1279px)'));

// ---------- the board: one deliberate sideways scroller, no scrollbar per row of spaces ----------
$rule = function (string $selRe) use ($css): string {
    preg_match_all('/(?:^|})\s*([^{}@]*' . $selRe . '[^{}]*)\{([^}]*)\}/', $css, $mm, PREG_SET_ORDER);
    return implode(';', array_map(fn($x) => $x[2], $mm));
};
$board = $rule('#board\.board\{?');
check('ui tasks: the board is the one scroller: overflow-x auto, snapping on x', (bool)preg_match('/overflow-x:auto/', $board) && (bool)preg_match('/scroll-snap-type:x /', $board), $board);
$row = $rule('\.klane-row(?![\w-])');
check('ui tasks: a row of spaces is a grid of columns of 200 px or more, and does not scroll by itself', str_contains($row, 'grid-auto-columns:minmax(var(--board-col-min),1fr)') && str_contains($row, 'overflow:visible'), $row);
check('ui tasks: each column snaps', (bool)preg_match('/scroll-snap-align:start/', $rule('\.kcol(?![\w-])')));
check('ui tasks: the space\'s name stays in view while the board scrolls', (bool)preg_match('/position:sticky;left:0/', $rule('\.klane-h(?![\w-])')));

// ---------- a "·" never starts a line ----------
check('ui tasks: Today\'s meta keeps each part whole and breaks only after a dot', (bool)preg_match('/\.dr-meta>span\{white-space:nowrap\}/', $css)
    && (bool)preg_match('/\.dr-meta>span\[aria-hidden="true"\]::after\{content:"\\\\200B"\}/', $css) && (bool)preg_match('/\.dr-meta>span\[aria-hidden="true"\]\{white-space:normal/', $css));
check('ui tasks: blocked is never red (red is for what is late)', !preg_match('/s-blocked[^{]*\{[^}]*status-failed/', $css));

// ---------- the hooks the script and the tests use are unchanged ----------
$ids = ['board-space', 'board-new', 'board-changes', 'board-trash', 'board-filter-btn', 'board-filters', 'board-q', 'board-tag', 'board-prio', 'board-sort',
    'board-tag-top', 'board-clear', 'board-count', 'board-summary', 'board', 'card-dialog', 'move-sheet', 'board-side', 'bs-title', 'bs-list', 'bs-close'];
$miss = array_values(array_filter($ids, fn($id) => !str_contains($html, 'id="' . $id . '"')));
check('ui tasks: app.html keeps the view\'s ids', $miss === [], json_encode($miss));
preg_match_all('/data-mode="(\w+)"/', $html, $dm);
check('ui tasks: app.html keeps the six modes', $dm[1] === ['today', 'board', 'list', 'week', 'calendar', 'overall'], json_encode($dm[1]));
$cls = ['kcol', 'kcard', 'kmore', 'klane', 'klane-row', 'klane-h', 'kcards', 'drow', 'dr-meta', 'tck', 'tl-row', 'wk-blk', 'cal-day', 'ms-opt'];
$missC = array_values(array_filter($cls, fn($c) => !preg_match('/["\'` .]' . preg_quote($c, '/') . '["\'` .]/', $js)));
check('ui tasks: app.js keeps the classes the board, Today, List, Week, Month and the move sheet are built with', $missC === [], json_encode($missC));
check('ui tasks: Today\'s meta is still joined with a hidden dot (what the CSS keeps off the start of a line)', str_contains($js, '<span aria-hidden="true">·</span>'));
check('ui tasks: the old interface\'s computed styles are pinned (tests/browser/tasks-old.json)', is_file("$root/tests/browser/tasks-old.json") && is_array(json_decode((string)file_get_contents("$root/tests/browser/tasks-old.json"), true)));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
