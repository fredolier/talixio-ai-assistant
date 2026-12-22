<?php
declare(strict_types=1);
// Redesign D11 (docs/design/redesign/maquettes/pages/automatiser/: automatisations.html, travaux.html): Automations
// (#view-tasks) and Jobs (#view-jobs). Their CSS is one section of app.css, after the shell's (D3), where every selector needs
// one of the two views, every size is a token and the view's own sizes are the mockup's. The markup's ids and the script's
// hooks are unchanged; the script's code renames labels and never ids, and asks for icons the sprite has. 1.88.0 (D15b): one
// interface: no .ui-next, no flag in the script, and the old pages' reference (automations-old.json) is gone. The browser
// side (the three widths, light and dark, the tabs, the actions, the one empty state) is in tests/browser/automations.mjs.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$raw = (string)file_get_contents("$pub/app.css");
$html = (string)file_get_contents("$pub/app.html");
$js = (string)file_get_contents("$pub/app.js");
$head = '/* === section: automations (D11) === */';

// ---------- the section ----------
$at = strpos($raw, $head);
$d3 = strpos($raw, '/* === section: shell (D3) === */');
check('ui automations: app.css has the automations section, once, after the shell (D3)', $at !== false && substr_count($raw, $head) === 1 && $d3 !== false && $at > $d3);
$sec = $at === false ? '' : substr($raw, $at + strlen($head));
if (preg_match('~\n/\* ={3}~', $sec, $m, PREG_OFFSET_CAPTURE)) $sec = substr($sec, 0, $m[0][1]);
$css = preg_replace('~/\*.*?\*/~s', '', $sec);
check('ui automations: the section closes every brace it opens', $css !== '' && substr_count($css, '{') === substr_count($css, '}'));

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
$split = function (string $s): array { // the selector list's top-level commas (not those inside :is() or :not())
    $out = []; $d = 0; $cur = '';
    foreach (str_split($s) as $ch) { if ($ch === '(') $d++; elseif ($ch === ')') $d--; if ($ch === ',' && !$d) { $out[] = $cur; $cur = ''; } else $cur .= $ch; }
    return [...$out, $cur];
};
foreach ($sels as $s) foreach ($split($s) as $part) {
    $part = trim($part);
    if ($part === ':root') continue;
    if (str_contains($part, 'ui-next') || !preg_match('/#view-(tasks|jobs)\b/', $part)) $bad[] = $part;
}
check('ui automations: the section has rules', count($sels) > 40, (string)count($sels));
check('ui automations: every selector needs Automations or Jobs (the other views are untouched), none names ui-next', $sels !== [] && $bad === [], json_encode(array_slice($bad, 0, 6)));

// sizes from the scale only
preg_match_all('/font-size:\s*([^;}]+)/', $css, $fs);
$rawFs = array_values(array_filter(array_map('trim', $fs[1]), fn($v) => !preg_match('/^var\(--fs-\d\)$/', $v)));
check('ui automations: every font size is a --fs token', $fs[1] !== [] && $rawFs === [], json_encode($rawFs));
preg_match_all('/border-radius:\s*([^;}]+)/', $css, $br);
$rawR = array_values(array_filter(array_map('trim', $br[1]), fn($v) => !preg_match('/^((var\(--r(-sm|-pill)?\)|0|50%)\s*){1,4}$/', $v)));
check('ui automations: every radius is --r-sm, --r, --r-pill or none', $br[1] !== [] && $rawR === [], json_encode($rawR));
preg_match_all('/(?<![\w-])gap:\s*([^;}]+)/', $css, $gp);
$rawG = array_values(array_filter(array_map('trim', $gp[1]), fn($v) => !preg_match('/^((var\(--sp-(\d+|half)\)|0)\s*){1,2}$/', $v)));
check('ui automations: every gap is a spacing step', $gp[1] !== [] && $rawG === [], json_encode($rawG));
preg_match_all('/(?<![\w-])(?:padding|margin)(?:-[a-z]+)?:\s*([^;}]+)/', $css, $pm);
$term = '(var\(--sp-(\d+|half)\)|0|auto|calc\(\s*-1\s*\*\s*var\(--sp-\d+\)\s*\))';
$rawP = array_values(array_filter(array_map('trim', $pm[1]), fn($v) => !preg_match('/^(' . $term . '\s*){1,4}$/', $v)));
check('ui automations: every padding and margin is built from spacing steps', $pm[1] !== [] && $rawP === [], json_encode($rawP));
check('ui automations: no colour written out: only the tokens', !preg_match('/#[0-9a-f]{3,8}\b|rgba?\(|hsla?\(/i', $css), (string)(preg_match('/#[0-9a-f]{3,8}\b|rgba?\([^)]*\)/i', $css, $c) ? $c[0] : ''));
$noTok = preg_replace(['/(?<![\w-]):root\s*\{[^}]*\}/', '/@media[^{]*/'], '', $css); // the token block and the breakpoints aside
preg_match_all('/(?<![\w.-])(\d*\.?\d+)(px|rem|em|ch|ms|s)\b/', $noTok, $ln, PREG_SET_ORDER);
$long = array_values(array_filter(array_map(fn($x) => $x[0], $ln), fn($v) => !preg_match('/^[0-2](\.\d+)?px$/', $v)));
check('ui automations: no length over 2 px, no rem, em or ch, no duration outside the token block', $long === [], json_encode(array_slice($long, 0, 8)));

// the view's own sizes: defined in the section's :root, with the mockup's values
preg_match_all('/(?<![\w-]):root\s*\{([^}]*)\}/', $css, $tk);
$tok = [];
foreach ($tk[1] as $body) if (preg_match_all('/(--[\w-]+)\s*:\s*([^;]+)/', $body, $mm, PREG_SET_ORDER)) foreach ($mm as [, $k, $v]) $tok[$k] = trim($v);
$mock = (string)file_get_contents("$root/docs/design/redesign/maquettes/pages/automatiser/automatiser.css");
$off = [];
foreach ($tok as $k => $v) if (!preg_match('/^\d+(px|ch)$/', $v) || !preg_match('/(?<![\d.])' . preg_quote($v, '/') . '\b/', $mock)) $off[] = "$k: $v";
check('ui automations: the view\'s own sizes (cost, search, filter, tiles, intro) are the mockup\'s', isset($tok['--au-w-cost'], $tok['--au-w-search'], $tok['--au-intro']) && $off === [], json_encode($off ?: $tok));
check('ui automations: a state is 24 px high, as in the mockup, through the common chip (1.226.3)', (bool)preg_match('/--h-status:24px/', (string)file_get_contents("$root/web/public/app.css")) && (bool)preg_match('/\.au-st,[^{]*\{[^}]*height:var\(--h-status\)/', (string)file_get_contents("$root/web/public/app.css")));
check('ui automations: they are the view\'s own (--au-*), never the scale or another step\'s token', $tok !== [] && array_filter(array_keys($tok), fn($k) => !str_starts_with($k, '--au-')) === []);
check('ui automations: the breakpoints are the socle\'s (760 / 1279)', str_contains($css, '(max-width:760px)') && str_contains($css, '(max-width:1279px)')
    && preg_match_all('/@media\s*\(([^)]*)\)/', $css, $mq) && array_diff($mq[1], ['max-width:760px', 'max-width:1279px']) === []);

// ---------- what the section does ----------
$rule = function (string $selRe) use ($css): string {
    preg_match_all('/(?:^|})\s*([^{}@]*' . $selRe . '[^{}]*)\{([^}]*)\}/', $css, $mm, PREG_SET_ORDER);
    return implode(';', array_map(fn($x) => $x[2], $mm));
};
check('ui automations: the top bar sticks and does not shrink under a long page', (bool)preg_match('/position:sticky;top:0;[^}]*flex:none/', $rule('\.au-bar(?=\{)')));
check('ui automations: the two tabs show one panel each (On a schedule, or Periodic checks)', str_contains($css, '#view-tasks[data-au-tab=checks]>:not(.au-bar,.au-checks){display:none}')
    && str_contains($css, '#view-tasks:not([data-au-tab=checks])>.au-checks{display:none}'));
check('ui automations: the templates go three across, then one under 1280 px', str_contains($rule('\.au-templates(?=\{)'), 'grid-template-columns:repeat(3,minmax(0,1fr))')
    && (bool)preg_match('/@media \(max-width:1279px\)\{\s*#view-tasks \.au-templates\{grid-template-columns:minmax\(0,1fr\)\}/', $css));
check('ui automations: on a phone every target is 44 px (--h-btn-lg)', substr_count(preg_match('/@media \(max-width:760px\)\{(.*)\}\s*$/s', $css, $ph) ? $ph[1] : '', 'var(--h-btn-lg)') >= 6);
check('ui automations: a paused automation is not faded (its state says Paused; its text keeps its contrast)', str_contains($rule('>\.task(?=\{)'), 'opacity:1'));

// ---------- the hooks the script and the tests use are unchanged ----------
$ids = ['view-tasks', 'view-jobs', 'briefing-card', 'brief-time', 'brief-days', 'brief-save', 'brief-run', 'weekly-card', 'weekly-save', 'weekly-run', 'watch-card', 'watch-form', 'watch-save', 'watch-new', 'tasks', 'jobs', 'jobs-help', 'jobs-filters',
    'jobs-search', 'jobs-space', 'jobs-archived', 'jobs-archive-all', 'jobs-tags', 'directives', 'hb-run', 'hb-info', 'heartbeats'];
$miss = array_values(array_filter($ids, fn($id) => !str_contains($html, 'id="' . $id . '"')));
check('ui automations: app.html keeps the views\' ids (the periodic checks keep theirs under Usage)', $miss === [], json_encode($miss));
check('ui automations: app.html keeps the subtabs\' links and their names (the script renames the labels at run time)', (bool)preg_match('/<a href="#tasks" data-view="tasks"[^>]*>Routines<\/a>/', $html)
    && (bool)preg_match('/<a href="#jobs" data-view="jobs"[^>]*>Missions<\/a>/', $html));
$cls = ['task', 'job', 'paused', 'when', 'prompt', 'actions', 'routine-allow', 'dir-hint', 'jtags', 'jreport', 'more', 'pill'];
$missC = array_values(array_filter($cls, fn($c) => !preg_match('/["\'` .]' . preg_quote($c, '/') . '["\'` .]/', $js)));
check('ui automations: app.js keeps the classes the rows are built with', $missC === [], json_encode($missC));

// ---------- the script: always, labels renamed (never ids), icons the sprite has ----------
$fn = preg_match('/\nconst JOB_ICONS = .*?\nfunction automationsNext\(\) \{.*?\n\}\n/s', $js, $m) ? $m[0] : '';
check('ui automations: app.js builds the pages always: the setup at start, each row and the hint on the one path', (bool)preg_match("/^automationsNext\(\);$/m", $js) && $fn !== ''
    && preg_match_all("/\n\s+auTaskRow\(el, t, watches\);/", $js) === 1 && preg_match_all("/\n\s+auJobRow\(el, j\);/", $js) === 1
    && (bool)preg_match("/\n\s+auJobsHint\(/", $js) && !str_contains($js, 'uiMode('));
check('ui automations: the setup renames labels, never an id or an href', $fn !== '' && !preg_match('/\.id\s*=(?!=)|setAttribute\(\'(id|href|data-view)\'|\.href\s*=|dataset\.view\s*=/', $fn));
preg_match_all("/icon\('([\w-]+)'\)/", $fn, $a);
preg_match_all("/\['[\w-]+', '([a-z][a-z0-9-]*)'\]/", $fn, $b);
preg_match_all("/auEmpty\('([\w-]+)'/", $js, $c);
preg_match_all("/: '([\w-]+)'/", preg_match('/const JOB_ICONS = \{[^}]*\}/', $fn, $ji) ? $ji[0] : '', $d);
preg_match_all("/'([\w-]+)'/", preg_match('/const ic = watches[^\n]*/', $fn, $ti) ? $ti[0] : '', $e);
$names = array_unique(array_merge($a[1], $b[1], $c[1], $d[1], array_filter($e[1], fn($n) => !in_array($n, ['Morning briefing', 'Weekly review'], true))));
$sprite = (string)file_get_contents("$pub/icons.js");
$none = array_values(array_filter($names, fn($n) => !preg_match('/"' . preg_quote($n, '/') . '"/', $sprite)));
check('ui automations: every icon the two pages ask for is in the sprite', count($names) >= 15 && $none === [], json_encode(['missing' => $none, 'n' => count($names)]));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
