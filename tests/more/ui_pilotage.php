<?php
declare(strict_types=1);
// Redesign D10 (docs/design/redesign/maquettes/pages/automatiser/pilotage.html): Pilotage, the director's cockpit
// (#view-pilotage). Its CSS is one section of app.css where every selector needs #view-pilotage, and every size is a token
// of the scale or of the section's own block; the markup and its hooks stay (the markup's tab order, « Objectives », the
// toolbar's seven controls), the tabs' loaders and the roles API are untouched, and the script that reorders the tabs (the
// work sites keep « Missions », audit 8.5's vocabulary) and gathers the agents' settings in a menu runs at start. 1.88.0
// (D15b): one interface: no .ui-next, no flag in the script. Automations and Jobs (D11) are not styled here. The browser side is in tests/browser/pilotage.mjs.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$raw = (string)file_get_contents("$pub/app.css");
$html = (string)file_get_contents("$pub/app.html");
$js = (string)file_get_contents("$pub/app.js");
$fr = (string)file_get_contents("$pub/i18n/fr.js");
$head = '/* === section: pilotage (D10) === */';

// ---------- the section ----------
$at = strpos($raw, $head);
$d3 = strpos($raw, '/* === section: shell (D3) === */');
check('ui pilotage: app.css has the pilotage section, once, after the shell (D3)', $at !== false && substr_count($raw, $head) === 1 && $d3 !== false && $at > $d3);
$sec = $at === false ? '' : substr($raw, $at + strlen($head));
if (preg_match('~\n/\* ={3}~', $sec, $m, PREG_OFFSET_CAPTURE)) $sec = substr($sec, 0, $m[0][1]); // up to the next section, if one follows
$css = preg_replace('~/\*.*?\*/~s', '', $sec);
check('ui pilotage: every brace of the section is closed', $css !== '' && substr_count($css, '{') === substr_count($css, '}'));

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
foreach ($rules as [$s]) foreach (preg_split('/,(?![^(]*\))/', $s) as $part) {
    $part = trim($part);
    if ($part === ':root') continue; // the section's token block
    if (str_contains($part, 'ui-next') || !preg_match('/#view-pilotage\b/', $part)) $bad[] = $part;
}
check('ui pilotage: the section has rules', count($rules) > 60, (string)count($rules));
check('ui pilotage: every selector needs the view (#view-pilotage), none names ui-next', $bad === [], json_encode(array_slice($bad, 0, 6)));
check('ui pilotage: Automations and Jobs (D11) are not styled here', !preg_match('/#view-(auto|jobs|tasks)\b/', $css));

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
check('ui pilotage: no colour, size or duration written out: font sizes, radii, gaps and spacing from the scale', $off === [], json_encode(array_slice($off, 0, 8)));
preg_match_all('/(?<![\w-]):root\s*\{([^}]*)\}/', $css, $tk);
$tok = [];
foreach ($tk[1] as $body) if (preg_match_all('/(--[\w-]+)\s*:\s*([^;]+)/', $body, $mm, PREG_SET_ORDER)) foreach ($mm as [, $k, $v]) $tok[$k] = trim($v);
$elsewhere = $at === false ? $raw : substr($raw, 0, $at) . substr($raw, $at + strlen($head) + strlen($sec));
$taken = array_values(array_filter(array_keys($tok), fn($k) => preg_match('/' . preg_quote($k, '/') . '\s*:/', $elsewhere)));
check('ui pilotage: the section\'s tokens are its own (--pl-*): none is the scale or another step\'s', $tok !== [] && $taken === []
    && array_filter(array_keys($tok), fn($k) => !str_starts_with($k, '--pl-')) === [], json_encode(['taken' => $taken, 'tok' => array_keys($tok)]));
check('ui pilotage: the breakpoints are the socle\'s (760 / 1279)', str_contains($css, '(max-width:760px)') && str_contains($css, '(max-width:1279px)'));
check('ui pilotage: the board is a list | session grid, and a role\'s detail sits beside the specialization map',
    (bool)preg_match('/#ab-main\{[^}]*grid-template-columns:var\(--pl-list-w\) minmax\(0,1fr\)/', $css)
    && (bool)preg_match('/#pilot-roles\{[^}]*grid-template-columns:minmax\(0,1fr\) var\(--pl-role-w\)/', $css));
check('ui pilotage: the selected role is lit in the brand\'s soft colour', (bool)preg_match('/\.pnode(\.sel|\[aria-pressed=true\])[^{]*\{[^}]*background:var\(--brand-soft\)/', $css));

// ---------- the markup and its hooks stay ----------
$ids = ['view-pilotage', 'ptab-kb', 'ptab-agents', 'ptab-roles', 'ptab-chantiers', 'ppanel-kb', 'ppanel-agents', 'ppanel-roles', 'ppanel-chantiers', 'pilot-tab-kbsrc', 'pilot-tab-agents',
    'pilot-tab-roles', 'pilot-tab-chantiers', 'ab', 'ab-sub', 'ab-new-btn', 'ab-goal-btn', 'ab-connect', 'ab-auto-btn', 'ab-know-btn', 'ab-notify', 'ab-perms', 'ab-main', 'ab-cols', 'ab-pane',
    'ab-empty', 'ab-detail', 'ab-new', 'ab-goal', 'ab-setup', 'ab-auto', 'pl-auto', 'ab-know', 'pilot-chantiers', 'pilot-roles', 'pilot-kb'];
$gone = array_values(array_filter($ids, fn($id) => substr_count($html, "id=\"$id\"") !== 1));
check('ui pilotage: every id of Pilotage is in app.html, once', $gone === [], json_encode($gone));
$view = preg_match('~<section id="view-pilotage".*?\n    </section>~s', $html, $m) ? $m[0] : '';
preg_match_all('/data-ptab="(\w+)"/', $view, $order);
check('ui pilotage: the markup keeps its tab order, « Objectives » (1.165.0, J3-1) and the toolbar\'s seven controls (pilotNext moves them at run time)',
    implode(',', $order[1]) === 'kb,agents,roles,chantiers' && str_contains($view, '<span>Objectives</span>') && !preg_match('/ab-set-(btn|menu)/', $view)
    && (bool)preg_match('~<div class="ab-tools">\s*<button[^>]*id="ab-new-btn".*id="ab-goal-btn".*id="ab-connect".*id="ab-auto-btn".*id="ab-know-btn".*id="ab-notify".*id="ab-perms".*?</div>~s', $view));
check('ui pilotage: the tabs, their loaders and the roles API are as they were', str_contains($js, "const PILOT_TABS = ['kb', 'agents', 'roles', 'chantiers'];")
    && str_contains($js, '({ agents: pilotAgents, chantiers: pilotChantiers, roles: pilotRoles, kb: pilotKb }[tab])')
    && str_contains($js, "const { roles, overlaps, archived } = await api('api/roles');") && str_contains($js, 'function dirRow(d, refresh = loadJobs) {'));

// ---------- the script: always ----------
$fn = preg_match('/\nfunction pilotNext\(\) \{.*?\n\}\n/s', $js, $m) ? $m[0] : '';
check('ui pilotage: app.js reshapes Pilotage always, called after the Files step, with no flag left', $fn !== ''
    && (bool)preg_match("/\nlibNext\(\);\n(?:.*\n)*?pilotNext\(\);\n/", $js) && substr_count($js, "\npilotNext();") === 1 && !str_contains($js, 'uiMode('));
check('ui pilotage: it orders the tabs as the mockup, Agents first, names the phone\'s « Knowledge », and names the objectives « Objectifs » (1.165.0, J3-1: « Missions » before, never « Chantiers »: audit 8.5)',
    str_contains($fn, "['agents', 'chantiers', 'roles', 'kb']") && str_contains($fn, "t('Knowledge')") && !preg_match('/textContent = t\(/', $fn)
    && str_contains($fr, '"Objectives": "Objectifs"') && (bool)preg_match('/"Knowledge": "[^"]+"/', $fr));
check('ui pilotage: it gathers Autonomy, What I know, Notify me and Permissions in one settings menu, which Escape and a click outside shut',
    str_contains($fn, 'ab-set-btn') && str_contains($fn, 'ab-set-menu') && str_contains($fn, "'#ab-auto-btn'") && str_contains($fn, "'#ab-know-btn'")
    && str_contains($fn, "'Escape'") && str_contains($fn, 'aria-expanded'));
check('ui pilotage: the agents\' columns take an icon always', str_contains($js, '<h4>${icon(AB_COL_ICONS[k])}${esc(t(label))}'));
preg_match_all("/icon\('([\w-]+)'/", $fn, $a);
preg_match_all("/'([\w-]+)'/", preg_match('/const AB_COL_ICONS = \{[^}]*\}/', $js, $c) ? $c[0] : '', $b);
$names = array_unique(array_merge($a[1], $b[1]));
$sprite = (string)file_get_contents("$pub/icons.js");
$none = array_values(array_filter($names, fn($n) => !preg_match('/"' . preg_quote($n, '/') . '"/', $sprite)));
check('ui pilotage: every icon Pilotage asks for is in the sprite', count($names) >= 7 && $none === [], json_encode(['missing' => $none, 'names' => $names]));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
