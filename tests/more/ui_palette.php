<?php
declare(strict_types=1);
// Redesign D4 (docs/design/redesign/tech-components.md §4.3-§6, ux-architecture.md §3.4): the ⌘K command palette and the
// « + New » button of the new interface, behind the ui-next flag. Its CSS is one section of app.css where every selector
// needs .ui-next and every size is a token; the palette's behaviour is the app's own (ui.js, no third-party script), its
// markup is added by app.js under the flag only, and every label it shows is in the French dictionary. The browser side
// (keyboard, roles, filtering, the New menu's actions, phone sheet, nothing from outside) is tests/browser/palette.mjs.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$raw = (string)file_get_contents("$pub/app.css");
$html = (string)file_get_contents("$pub/app.html");
$js = (string)file_get_contents("$pub/app.js");
$ui = (string)file_get_contents("$pub/ui.js");
$head = '/* === ui-next: palette (D4) === */';

// ---------- the section ----------
$at = strpos($raw, $head);
$d3 = strpos($raw, '/* === ui-next: shell (D3) === */');
check('ui palette: app.css has the palette section, once, after the shell (D3)', $at !== false && substr_count($raw, $head) === 1 && $d3 !== false && $at > $d3);
$sec = $at === false ? '' : substr($raw, $at + strlen($head));
if (preg_match('~\n/\* ={3}~', $sec, $m, PREG_OFFSET_CAPTURE)) $sec = substr($sec, 0, $m[0][1]);
$css = preg_replace('~/\*.*?\*/~s', '', $sec);

// every rule, in or out of @media: [selector, body]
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
foreach ($rules as [$s]) foreach (preg_split('/,(?![^(]*\))/', $s) as $part) if (!str_contains($part, '.ui-next')) $bad[] = trim($part);
check('ui palette: the section has rules', count($rules) > 15, (string)count($rules));
check('ui palette: every selector of the section needs .ui-next (the old interface is untouched)', $rules !== [] && $bad === [], json_encode(array_slice($bad, 0, 6)));
foreach (['#palette', '.command-item', '.side-actions', '.search-trigger', '.new-btn', '#new-menu', '.kbd'] as $need)
    check("ui palette: the section styles $need", (bool)array_filter($rules, fn($r) => str_contains($r[0], $need)));
check('ui palette: on a phone the palette is a full-screen sheet (760 px and less)', (bool)preg_match('/@media\s*\(max-width:760px\)\s*\{[^@]*#palette[^{]*\{[^}]*(inset:0|width:100%)/s', $css));
$weak = [];
foreach ($rules as [$s]) foreach (preg_split('/,(?![^(]*\))/', $s) as $part)
    if (str_contains($part, 'new-menu') && !preg_match('/\.ui-next[^,]*\.(rail|shell)\b[^,]*#?new-menu/', $part)) $weak[] = trim($part);
check('ui palette: the New menu\'s places outrank the generic menu rules (.ui-next + an ancestor, CLAUDE.md)', $weak === [], json_encode($weak));

// on tokens only: no colour, no length above a 2 px hairline, no rem, no duration; the scale for type, radii, gaps, spacing
$off = [];
$named = 'white|black|red|green|blue|gray|grey|silver|orange|yellow|purple|pink|teal|navy';
$tok = [];
foreach ($rules as [$sel, $body]) {
    if (preg_match('/^:root\.ui-next$/', $sel)) {
        foreach (explode(';', $body) as $d) {
            if (trim($d) === '') continue;
            if (preg_match('/^\s*(--[\w-]+)\s*:\s*(.+?)\s*$/s', $d, $kv)) $tok[$kv[1]] = $kv[2]; else $off[] = "$sel: " . trim($d);
        }
        continue;
    }
    foreach (explode(';', $body) as $d) {
        if (!preg_match('/^\s*([\w-]+)\s*:\s*(.+?)\s*$/s', $d, $kv)) continue;
        [, $prop, $val] = $kv;
        if (str_starts_with($prop, '--')) { $off[] = "$sel: token $prop outside :root.ui-next"; continue; }
        $v = preg_replace('/var\(--[\w-]+\)/', 'V', $val);
        $no = preg_match('/#[0-9a-f]{3,8}\b|\b(rgba?|hsla?|oklch|lab)\(/i', $v) || preg_match("/(?<![\w-])($named)(?![\w-])/i", $v)
            || preg_match('/(?<![\w.-])(?:[3-9]|\d{2,})(?:\.\d+)?px\b|\d*\.?\d+rem\b|\d+m?s\b/', $v);
        if ($prop === 'font-size' && !preg_match('/^var\(--fs-[1-7]\)$/', $val)) $no = true;
        if ($prop === 'border-radius' && !preg_match('/^((var\(--r(-sm|-pill)?\)|0|50%)\s*){1,4}$/', $val)) $no = true;
        if (in_array($prop, ['gap', 'row-gap', 'column-gap'], true) && !preg_match('/^((var\(--sp-(\d+|half)\)|0|[12]px)\s*){1,2}$/', $val)) $no = true;
        if (preg_match('/^(padding|margin)(-[a-z]+)?$/', $prop) && !preg_match('/^((var\(--sp-(\d+|half)\)|0|[12]px|auto|calc\([^;]*?var\(--sp-[\d]+\)[^;]*?\)|env\([^)]*\))\s*){1,4}$/', $val)) $no = true;
        if ($no) $off[] = "$sel { $prop: $val }";
    }
}
check('ui palette: no colour, size or duration written out: tokens and the scale only', $rules !== [] && $off === [], json_encode(array_slice($off, 0, 8)));
check('ui palette: the palette\'s own sizes are defined in the section, under :root.ui-next', isset($tok['--w-command'], $tok['--h-command-input'], $tok['--h-command-list']), json_encode($tok));
check('ui palette: none of them redefines the scale (--fs, --sp, --r, --h-btn)', array_filter(array_keys($tok), fn($k) => preg_match('/^--(fs|sp|r|h-btn)(-|$)/', $k)) === [], json_encode(array_keys($tok)));
$prev = substr($raw, 0, $at === false ? 0 : $at);
check('ui palette: and none of them was already defined before the section', array_filter(array_keys($tok), fn($k) => preg_match('/' . preg_quote($k, '/') . '\s*:/', $prev)) === [], json_encode(array_keys($tok)));

// ---------- behaviour: the app's own, nothing third-party, nothing from outside ----------
check('ui palette: ui.js offers the palette (TalixioUI.command) as a combobox driving a listbox (WAI-ARIA)',
    str_contains($ui, 'command') && preg_match('/Object\.freeze\(\{[^}]*\bcommand\b/', $ui) && str_contains($ui, "'combobox'") && str_contains($ui, "'listbox'")
    && str_contains($ui, "'option'") && str_contains($ui, 'aria-activedescendant') && str_contains($ui, 'aria-selected'));
$vend = glob("$pub/vendor/basecoat-*") ?: [];
if ($vend) {
    check('ui palette: vendored Basecoat carries its version and its licence', count($vend) === 1 && preg_match('/basecoat-\d+\.\d+\.\d+$/', $vend[0]) && glob("$vend[0]/LICEN[CS]E*"), json_encode($vend));
} else {
    check('ui palette: no third-party script for it: nothing under vendor/basecoat-*, no reference to one', !preg_match('~vendor/basecoat|basecoat[\w.-]*\.js~i', $js . $ui . $html));
}
check('ui palette: ui.js and app.js call no outside address', !preg_match('~https?://(?!www\.w3\.org/2000/svg)~', $ui) && !preg_match('~(fetch|import)\(\s*[\'"`]https?:~', $js));

// ---------- under the flag only ----------
check('ui palette: app.html has none of it (app.js adds it under the flag)', !preg_match('/(?<![\w-])(search-trigger|new-btn|side-actions|more-search|more-new)\b|id="(palette|new-menu)"/', $html));
$p0 = strpos($js, '// ---- palette and New (D4)'); $p1 = strpos($js, '// ---- end of palette and New (D4)');
check('ui palette: app.js has the palette block, once', $p0 !== false && $p1 !== false && $p1 > $p0 && substr_count($js, '// ---- palette and New (D4)') === 1);
$block = $p0 === false || $p1 === false ? '' : substr($js, $p0, $p1 - $p0);
check('ui palette: it is started only in the new interface', (bool)preg_match('/else applyRail\(railCollapsed\(\)\);\nif \(uiMode\(\) === \'next\'\) paletteNext\(\);/', $js) && substr_count($js, 'paletteNext()') === 1 + (int)str_contains($block, 'function paletteNext()'),
    (string)substr_count($js, 'paletteNext()'));
check('ui palette: its keyboard shortcut is wired inside that block', str_contains($block, "addEventListener('keydown'") && preg_match("/key[^;]*'k'/i", $block));

// ---------- every label in French ----------
$dict = (string)file_get_contents("$pub/i18n/fr.js");
preg_match_all("/\\bt\\('((?:[^'\\\\]|\\\\.)*)'/", $block, $tm);
$labels = array_unique(array_map(fn($s) => stripcslashes($s), $tm[1]));
$miss = array_values(array_filter($labels, fn($k) => !str_contains($dict, json_encode($k, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ':')));
check('ui palette: its labels go through t() and are in fr.js', count($labels) >= 8 && $miss === [], json_encode($miss));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
