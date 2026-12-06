<?php
declare(strict_types=1);
// Redesign D9 (docs/design/redesign/maquettes/pages/assistant): the Assistant space, Settings (#view-settings), Memory
// (#view-memory), Privacy (#view-privacy) and Usage (#view-activity). Its CSS is one section of app.css where every selector
// needs one of the four views, and every size is a token; the ids and hooks app.js and the tests use stay, and the one
// sub-navigation is asstNext's and asstNav's. 1.88.0 (D15b): one interface: no .ui-next, the old menus and chips
// (renderSetNav, renderMemNav) hand over to asstNav always, and Appearance has no interface to choose (Classic is gone).
// The browser side is in tests/browser/assistant.mjs.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$raw = (string)file_get_contents("$pub/app.css");
$html = (string)file_get_contents("$pub/app.html");
$js = (string)file_get_contents("$pub/app.js");
$fr = (string)file_get_contents("$pub/i18n/fr.js");
$head = '/* === section: assistant (D9) === */';
$views = '#view-(settings|memory|privacy|activity)\b';

// ---------- the section ----------
$at = strpos($raw, $head);
$d8 = strpos($raw, '/* === section: files (D8) === */');
check('ui assistant: app.css has the assistant section, once, after the files (D8)', $at !== false && substr_count($raw, $head) === 1 && $d8 !== false && $at > $d8);
// the section runs to the next step's header (steps merged after D9 append theirs below it), or to the end of the file
$sec = $at === false ? '' : substr($raw, $at + strlen($head));
if (preg_match('~\n/\* === section: ~', $sec, $nm, PREG_OFFSET_CAPTURE)) $sec = substr($sec, 0, $nm[0][1] + 1);
$css = preg_replace('~/\*.*?\*/~s', '', $sec);
check('ui assistant: every brace the section opens is closed', $sec !== '' && substr_count($css, '{') === substr_count($css, '}'));

$rules = [];
$walk = function (string $src) use (&$walk, &$rules) {
    $i = 0; $n = strlen($src);
    while ($i < $n) {
        $o = strpos($src, '{', $i); if ($o === false) break;
        $sel = trim(substr($src, $i, $o - $i));
        $depth = 1; $j = $o + 1;
        while ($j < $n && $depth) { if ($src[$j] === '{') $depth++; elseif ($src[$j] === '}') $depth--; $j++; }
        $body = substr($src, $o + 1, $j - $o - 2);
        if (str_starts_with($sel, '@')) $walk($body); else $rules[] = [$sel, $body];
        $i = $j;
    }
};
$walk($css);
$bad = [];
$split = function (string $s): array { // the selector list, split on the commas outside parentheses
    $out = []; $cur = ''; $depth = 0;
    foreach (str_split($s) as $c) { if ($c === '(') $depth++; elseif ($c === ')') $depth--; if ($c === ',' && !$depth) { $out[] = $cur; $cur = ''; } else $cur .= $c; }
    return [...$out, $cur];
};
foreach ($rules as [$s]) foreach ($split($s) as $part) {
    $part = trim($part);
    if ($part === ':root') continue; // the section's token block
    if (str_contains($part, 'ui-next') || !preg_match('/' . $views . '/', $part)) $bad[] = $part;
}
check('ui assistant: the section has rules', count($rules) > 60, (string)count($rules));
check('ui assistant: every selector needs one of the four views, none names ui-next', $bad === [], json_encode(array_slice($bad, 0, 6)));

// ---------- on tokens only ----------
$off = [];
$term = '(var\(--sp-(\d+|half)\)|0|[12]px|auto|calc\([^;]*?var\(--sp-\d+\)[^;]*?\)|env\([^)]*\))';
foreach ($rules as [$sel, $body]) {
    $token = trim($sel) === ':root';
    foreach (explode(';', $body) as $d) {
        if (!preg_match('/^\s*([\w-]+)\s*:\s*(.+?)\s*$/s', $d, $kv)) continue;
        [, $prop, $val] = $kv;
        if ($token) { if (!str_starts_with($prop, '--')) $off[] = "$sel { $prop }"; continue; }
        if (str_starts_with($prop, '--')) { $off[] = "$sel: token $prop outside :root"; continue; }
        $v = preg_replace('/var\(--[\w-]+\)/', 'V', preg_replace('/\s*!important$/', '', $val));
        $wrong = preg_match('/#[0-9a-f]{3,8}\b|\b(rgba?|hsla?|oklch|lab)\(/i', $v) || preg_match('/(?<![\w-])(white|black|red|green|blue|gray|grey|silver|orange|yellow|purple|pink|teal|navy)(?![\w-])/i', $v)
            || preg_match('/(?<![\w.-])(?:[3-9]|\d{2,})(?:\.\d+)?px\b|\d*\.?\d+rem\b|\d+m?s\b/', $v);
        if ($prop === 'font-size' && !preg_match('/^var\(--fs-[1-7]\)$/', $val)) $wrong = true;
        if ($prop === 'border-radius' && !preg_match('/^((var\(--r(-sm|-pill)?\)|0)\s*){1,4}$/', $val)) $wrong = true;
        if (in_array($prop, ['gap', 'row-gap', 'column-gap'], true) && !preg_match('/^((var\(--sp-(\d+|half)\)|0)\s*){1,2}$/', $val)) $wrong = true;
        if (preg_match('/^(padding|margin)(-[a-z]+)?$/', $prop) && !preg_match('/^(' . $term . '\s*){1,4}(!important)?$/', $val)) $wrong = true;
        if ($wrong) $off[] = "$sel { $prop: $val }";
    }
}
check('ui assistant: no colour, size or duration written out: font sizes, radii, gaps and spacing from the scale', $off === [], json_encode(array_slice($off, 0, 8)));
preg_match_all('/(?<![\w-]):root\s*\{([^}]*)\}/', $css, $tk);
$tok = [];
foreach ($tk[1] as $body) if (preg_match_all('/(--[\w-]+)\s*:\s*([^;]+)/', $body, $mm, PREG_SET_ORDER)) foreach ($mm as [, $k, $v]) $tok[$k] = trim($v);
$before = preg_replace('~/\*.*?\*/~s', '', (string)substr($raw, 0, (int)$at));
$taken = array_values(array_filter(array_keys($tok), fn($k) => preg_match('/(?<![\w-])' . preg_quote($k, '/') . '\s*:/', $before)));
check('ui assistant: the section\'s tokens are its own (--asst-*), none of the scale and none another step defined', $tok !== [] && $taken === []
    && array_filter(array_keys($tok), fn($k) => !str_starts_with($k, '--asst-')) === [] && isset($tok['--asst-nav-w'], $tok['--asst-form-w'], $tok['--asst-ctl-w']), json_encode(['tokens' => $tok, 'taken' => $taken]));
check('ui assistant: the navigation is a column from 1440 px, a bar below, and the phone\'s breakpoint is the socle\'s (760)', str_contains($css, '(max-width:1439px)') && str_contains($css, '(max-width:760px)')
    && (bool)preg_match('/\.set-layout\{grid-template-columns:var\(--asst-nav-w\) minmax\(0,1fr\)/', $css));
check('ui assistant: a setting is a row, its control on the right at --asst-ctl-w when the column is wide enough (a container query)', (bool)preg_match('/@container \(min-width:\d+px\)\{[^@]*grid-template-columns:minmax\(0,1fr\) minmax\(0,var\(--asst-ctl-w\)\)/s', $css)
    && (bool)preg_match('/\.set-main\{[^}]*container-type:inline-size/', $css));
check('ui assistant: the Save bar is the socle\'s floating bar', (bool)preg_match('/#view-settings \.set-save\{[^}]*background:var\(--popover\);[^}]*box-shadow:var\(--shadow-lg\)/', $css));

// ---------- the hooks stay ----------
$ids = ['view-settings', 'set-search', 'set-health', 'sh-list', 'eu-stamp', 'doctor-run', 'doctor', 'set-chips', 'set-nav', 'appearance-card', 'theme-mode', 'theme-colors', 'install-card',
    'mb-tabs', 'set-save', 'set-save-n', 'set-cancel', 'set-save-btn', 'view-memory', 'search-form', 'search-q', 'mem-chips', 'mem-nav', 'view-privacy', 'pv-level', 'pv-spaces', 'pv-pii',
    'pv-local', 'pv-flows', 'pv-security', 'pv-journal', 'view-activity', 'budget', 'calib', 'usage', 'by-tier', 'by-source', 'memstats', 'hb-run', 'hb-info', 'heartbeats', 'incidents', 'tools'];
$gone = array_values(array_filter($ids, fn($id) => substr_count($html, "id=\"$id\"") !== 1));
check('ui assistant: every id of the four pages is in app.html, once', $gone === [], json_encode($gone));
check('ui assistant: app.html is not where D9 lives (its navigation, sections and switches are drawn by app.js)', !preg_match('/asst-|id="(pv-nav|act-nav|ui-mode|ui-tech)"/', $html));
$old = [];
foreach (["function renderSetNav() {\n  asstNav();", "function renderMemNav() {\n  asstNav();", 'function setNotes()', 'function memNotes()'] as $hook) if (!str_contains($js, $hook)) $old[] = $hook;
check('ui assistant: the old menus and chips are no longer drawn: renderSetNav and renderMemNav hand over to asstNav, which reads the sections\' notes',
    $old === [] && !str_contains($js, "\$('#set-nav').innerHTML") && !str_contains($js, "\$('#mem-nav').innerHTML"), json_encode($old));

// ---------- the script: always, with icons the sprite has, words in French ----------
check('ui assistant: the Assistant space is set up always, at start', (bool)preg_match("/^asstNext\(\);$/m", $js) && str_contains($js, 'function asstNext()'));
$guards = preg_match_all("/\n\s+(asstNav\(\);|asstLoaded\('(privacy|activity)', )/", $js);
check('ui assistant: the menus, the sections and the two loaders hand over to the navigation (and asstLoaded to it too), with no flag left', $guards === 7 && !str_contains($js, 'uiMode('), (string)$guards);
$block = preg_match('~// ---- the Assistant space \(D9\) ----.*?\nasstNext\(\);~s', $js, $m) ? $m[0] : '';
preg_match_all("/\['[\w-]+', '[^']+', '([\w-]+)'\]|icon: '([\w-]+)'|icon\('([\w-]+)'/", $block, $ic);
$names = array_unique(array_filter(array_merge($ic[1], $ic[2], $ic[3], ['chevron-down', 'chevron-right'])));
$sprite = (string)file_get_contents("$pub/icons.js");
$alias = preg_match('/var A = (\{[^}]*\})/', $sprite, $am) ? (array)json_decode($am[1], true) : [];
$none = array_values(array_filter($names, fn($n) => !preg_match('/"' . preg_quote($alias[$n] ?? $n, '/') . '":/', $sprite)));
check('ui assistant: every icon the navigation asks for is in the sprite', count($names) >= 25 && $none === [], json_encode(['missing' => $none, 'n' => count($names)]));
preg_match_all("/(?:title: |t\(|\['[\w-]+', )'([A-Z][^']*)'/", $block, $w);
$miss = array_values(array_filter(array_unique($w[1]), fn($s) => !str_contains($fr, '"' . $s . '":')));
check('ui assistant: every word of the navigation and the switches has its French', count(array_unique($w[1])) >= 30 && $miss === [], json_encode($miss));
// 1.88.0 (D15b): Appearance offers no interface to choose (1.87.0's field and Classic's are gone), and keeps the technical details per device
check('ui assistant: Appearance has no interface to choose, and keeps the technical details per device',
    !preg_match('/ui-mode|uiModeField|uiModeSelect|uiSwitch|\?ui=\'/', $js) && str_contains($block, '<input id="ui-tech" type="checkbox">')
    && str_contains($block, "localStorage.setItem(LSK + 'talixio.tech', '1')")
    && str_contains($block, "document.documentElement.classList.toggle('show-tech'"));
check('ui assistant: the blocks of Privacy and Usage are moved into their sections, never copied', str_contains($block, '(sec || main).append(el)') && !str_contains($block, 'cloneNode') && !str_contains($block, 'outerHTML'));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
