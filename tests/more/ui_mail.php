<?php
declare(strict_types=1);
// Redesign D12 (docs/design/redesign/maquettes/pages/fichiers/contacts.html): People (#view-people) and Mail (#view-mail)
// as a list and a detail. Its CSS is one section of app.css where every selector needs one of the two views, and every size
// is a token; the markup, its ids and the mail-loading function's signature stay (D6 builds on them), and the list and the
// detail are drawn at run time. 1.88.0 (D15b): one interface: no .ui-next, the old rows and the old card are gone. The browser side is in
// tests/browser/mail.mjs.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$raw = (string)file_get_contents("$pub/app.css");
$html = (string)file_get_contents("$pub/app.html");
$js = (string)file_get_contents("$pub/app.js");
$head = '/* === section: mail and contacts (D12) === */';

// ---------- the section ----------
$at = strpos($raw, $head);
$d3 = strpos($raw, '/* === section: shell (D3) === */');
check('ui mail: app.css has the mail and contacts section, once, after the shell (D3)', $at !== false && substr_count($raw, $head) === 1 && $d3 !== false && $at > $d3);
$sec = $at === false ? '' : substr($raw, $at + strlen($head));
if (preg_match('~\n/\* ={3}~', $sec, $m, PREG_OFFSET_CAPTURE)) $sec = substr($sec, 0, $m[0][1]); // up to the next section, if one follows
$css = preg_replace('~/\*.*?\*/~s', '', $sec);
check('ui mail: the section closes every brace it opens', $at !== false && substr_count($css, '{') === substr_count($css, '}'));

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
    if (str_contains($part, 'ui-next') || !preg_match('/#view-people\b|#view-mail\b/', $part)) $bad[] = $part;
}
check('ui mail: the section has rules', count($rules) > 60, (string)count($rules));
check('ui mail: every selector needs People (#view-people) or Mail (#view-mail), none names ui-next', $bad === [], json_encode(array_slice($bad, 0, 6)));

// ---------- on tokens only ----------
$off = [];
$term = '(var\(--sp-(\d+|half)\)|0|[12]px|auto|calc\([^;]*?var\(--sp-(\d+|half)\)[^;]*?\)|env\([^)]*\))';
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
check('ui mail: no colour, size or duration written out: font sizes, radii, gaps and spacing from the scale', $off === [], json_encode(array_slice($off, 0, 8)));
preg_match_all('/(?<![\w-]):root\s*\{([^}]*)\}/', $css, $tk);
$tok = [];
foreach ($tk[1] as $body) if (preg_match_all('/(--[\w-]+)\s*:\s*([^;]+)/', $body, $mm, PREG_SET_ORDER)) foreach ($mm as [, $k, $v]) $tok[$k] = trim($v);
check('ui mail: the section\'s tokens are its own: none is the scale (--fs, --sp, --r, --h-btn, --lh)', $tok !== [] && array_filter(array_keys($tok), fn($k) => preg_match('/^--(fs|sp|r|h-btn|lh)(-|$)/', $k)) === [], json_encode($tok));
$outside = substr($raw, 0, (int)$at);
$taken = array_values(array_filter(array_keys($tok), fn($k) => preg_match('/' . preg_quote($k, '/') . '\s*:/', $outside)));
check('ui mail: and none redefines a token of another step', $tok !== [] && $taken === [], json_encode($taken));
check('ui mail: the detail is the inspector column of D8 (--inspector-w), the head the top bar (--h-topbar, --h-topbar-mobile)', str_contains($css, 'var(--inspector-w)')
    && (bool)preg_match('/\.page-head\{[^}]*height:var\(--h-topbar\)/', $css) && str_contains($css, 'height:var(--h-topbar-mobile)'));
check('ui mail: the breakpoints are the socle\'s (760 / 1279)', str_contains($css, '(max-width:760px)') && str_contains($css, '(max-width:1279px)'));

// ---------- the hooks and the markup stay ----------
$ids = ['view-people', 'people-new', 'people-search', 'people-q', 'people-list', 'person', 'view-mail', 'mail-help', 'mail-run', 'mail-all-label', 'mail-all', 'mail-state', 'mail-list'];
$gone = array_values(array_filter($ids, fn($id) => substr_count($html, "id=\"$id\"") !== 1));
check('ui mail: every id of People and Mail is in app.html, once', $gone === [], json_encode($gone));
check('ui mail: the markup is as it was (the heads change at run time)', str_contains($html, '<button id="people-new" class="btn small" type="button">New contact</button>')
    && str_contains($html, '<button id="mail-run" class="btn small" type="button">Check now</button>') && str_contains($html, '<div id="person" class="person card" hidden></div>')
    && str_contains($html, '<label id="mail-all-label" class="small muted"><input id="mail-all" type="checkbox"> show handled</label>'));
check('ui mail: the mail-loading function keeps its signature and its request, and draws the list (D6 builds on it); an email\'s actions are still mailWire\'s',
    str_contains($js, "async function loadMail() {\n  const d = await api('api/mail' + (\$('#mail-all').checked ? '?all=1' : ''));\n  mailListNext(d);")
    && str_contains($js, 'function mailWire(el, m) {') && str_contains($js, 'mailWire(det, m);') && !str_contains($js, 'mailWire(el, m);'));
foreach (['lib-row', 'mail-row', 'mail-acts', 'person-form', 'data-a="close"', 'data-a="ask"', 'data-a="delete"', 'data-a="draft"', 'data-a="task"'] as $hook)
    if (!str_contains($js, $hook)) $gone[] = $hook;
check('ui mail: app.js still builds the rows and the card with their classes and data-a hooks', $gone === [], json_encode($gone));

// ---------- the script: always ----------
check('ui mail: the two heads are set up always, the init beside the others', (bool)preg_match("/^libNext\(\);\npeopleNext\(\); mailNext\(\);/m", $js)
    && str_contains($js, 'function peopleNext() {') && str_contains($js, 'function mailNext() {'));
check('ui mail: the lists and the card take the one path (the old rows and card are gone)', str_contains($js, "\n  mailListNext(d);") && str_contains($js, "\n  peopleListNext(contacts);")
    && (bool)preg_match('/\n\s+personNext\(p, box\);\n/', $js) && (bool)preg_match('/\n\s+personWire\(p, box\);\n/', $js) && !str_contains($js, 'uiMode('));
$a = strpos($js, '// ---- people and mail (D12) ----');
$blk = $a === false ? '' : substr($js, $a, (int)strpos($js, '// ---- activity ----', $a) - $a);
preg_match_all('/\bicon\(([^)]*)\)/', $blk, $ic);
$names = [];
foreach ($ic[1] as $arg) if (preg_match_all("/'([a-z][\w-]*)'/", $arg, $q)) foreach ($q[1] as $n) if ($n !== 'i-sm') $names[$n] = true;
$names = array_keys($names);
$sprite = (string)file_get_contents("$pub/icons.js");
$none = array_values(array_filter($names, fn($n) => !preg_match('/"' . preg_quote($n, '/') . '"/', $sprite)));
check('ui mail: every icon People and Mail ask for is in the sprite (reply included)', count($names) >= 12 && in_array('reply', $names, true) && $none === [], json_encode(['missing' => $none, 'n' => count($names)]));
$fr = (string)file_get_contents("$pub/i18n/fr.js");
preg_match_all("/\bt\('((?:[^'\\\\]|\\\\.)*)'/", $blk, $tt);
$miss = array_values(array_filter(array_unique($tt[1]), fn($k) => !str_contains($fr, '"' . str_replace("\\'", "'", $k) . '":')));
check('ui mail: every string of People and Mail (D12) is in the French dictionary', count($tt[1]) > 30 && $miss === [], json_encode($miss));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
