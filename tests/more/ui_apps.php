<?php
declare(strict_types=1);
// Redesign D13 (docs/design/redesign/maquettes/pages/fichiers/apps.html): the Apps view (#view-apps), the sign-in screen
// (#login) and the assistant's mark beside an answer, in the new interface, behind the ui-next flag. Its CSS is one section
// of app.css where every selector needs .ui-next and the view, and every size is a token; the old interface keeps its markup,
// the hooks app.js and the tests use stay, the PWA's icons are the socle's « T. » and the manifest is untouched, and a card
// says what an app reads by host or folder, never a full address. The browser side is in tests/browser/apps.mjs.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$raw = (string)file_get_contents("$pub/app.css");
$html = (string)file_get_contents("$pub/app.html");
$js = (string)file_get_contents("$pub/app.js");
$head = '/* === ui-next: apps and login (D13) === */';

// ---------- the section ----------
$at = strpos($raw, $head);
$d8 = strpos($raw, '/* === ui-next: files (D8) === */');
check('ui apps: app.css has the apps and login section, once, after the files (D8)', $at !== false && substr_count($raw, $head) === 1 && $d8 !== false && $at > $d8);
$sec = $at === false ? '' : substr($raw, $at + strlen($head));
if (preg_match('~\n/\* ={3}~', $sec, $m, PREG_OFFSET_CAPTURE)) $sec = substr($sec, 0, $m[0][1]);
$css = preg_replace('~/\*.*?\*/~s', '', $sec);
check('ui apps: the section closes every brace it opens', substr_count($css, '{') === substr_count($css, '}') && $css !== '');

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
    if ($part === ':root.ui-next') continue;
    // the Apps view, the sign-in screen, or the assistant's mark inside the chat view: nothing else
    if (!str_contains($part, '.ui-next') || !preg_match('/#view-apps\b|#login\b|\.chat-view\b.*\.msg-logo\b/', $part)) $bad[] = $part;
}
check('ui apps: the section has rules', count($rules) > 40, (string)count($rules));
check('ui apps: every selector needs .ui-next and the Apps view (#view-apps), the sign-in (#login) or the chat\'s .msg-logo', $bad === [], json_encode(array_slice($bad, 0, 6)));

// ---------- on tokens only ----------
$off = [];
$term = '(var\(--sp-(\d+|half)\)|0|[12]px|auto|calc\([^;]*?var\(--[\w-]+\)[^;]*?\)|env\([^)]*\))';
foreach ($rules as [$sel, $body]) {
    $token = trim($sel) === ':root.ui-next';
    foreach (explode(';', $body) as $d) {
        if (!preg_match('/^\s*([\w-]+)\s*:\s*(.+?)\s*$/s', $d, $kv)) continue;
        [, $prop, $val] = $kv;
        if ($token) { if (!str_starts_with($prop, '--')) $off[] = "$sel { $prop }"; continue; }
        if (str_starts_with($prop, '--')) { $off[] = "$sel: token $prop outside :root.ui-next"; continue; }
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
check('ui apps: no colour, size or duration written out: font sizes, radii, gaps and spacing from the scale', $off === [], json_encode(array_slice($off, 0, 8)));
preg_match_all('/:root\.ui-next\s*\{([^}]*)\}/', $css, $tk);
$tok = [];
foreach ($tk[1] as $body) if (preg_match_all('/(--[\w-]+)\s*:\s*([^;]+)/', $body, $mm, PREG_SET_ORDER)) foreach ($mm as [, $k, $v]) $tok[$k] = trim($v);
check('ui apps: the section has its own tokens (the app tile, the card\'s width, the sign-in card, the answer\'s mark)', isset($tok['--app-tile'], $tok['--app-card-min'], $tok['--w-login'], $tok['--logo-avatar']), json_encode($tok));
// none of the scale, and none another step already defines (D1 to D8): a token is defined once
$before = substr($raw, 0, (int)$at);
$taken = array_values(array_filter(array_keys($tok), fn($k) => preg_match('/^--(fs|sp|r|h-btn|lh)(-|$)/', $k) || preg_match('/' . preg_quote($k, '/') . '\s*:/', $before)));
check('ui apps: and none of them is the scale (--fs, --sp, --r, --h-btn, --lh) or a token of another step', $tok !== [] && $taken === [], json_encode($taken));
check('ui apps: the breakpoints are the socle\'s (760), and the mark beside an answer shows from 1024', str_contains($css, '(max-width:760px)') && str_contains($css, '(min-width:1024px)'));
check('ui apps: an open app fills the view: no frame border or radius, the frame grows', (bool)preg_match('/#view-apps\.app-wide \.app-frame\{[^}]*flex:1[^}]*border:0[^}]*border-radius:0/', $css));

// ---------- the hooks and the old markup stay ----------
$ids = ['login', 'login-form', 'password', 'code-row', 'login-code', 'login-error', 'view-apps', 'apps-list', 'app-open'];
$gone = array_values(array_filter($ids, fn($id) => substr_count($html, "id=\"$id\"") !== 1));
check('ui apps: every id of the sign-in and the Apps view is in app.html, once', $gone === [], json_encode($gone));
check('ui apps: the old sign-in keeps its drawn mark (the logo goes in under the flag only)', str_contains($html, '<div class="mark" aria-hidden="true"></div>') && !str_contains($html, 'logo-mark'));
foreach (['id="apps-ask"', 'id="apps-import"', 'id="app-share"', 'id="app-to-store"', 'id="app-edit"', 'id="app-del"', 'id="app-approve"', 'id="app-share-box"',
    'class="app-card card"', 'class="app-icon"', "'store-box'", 'store-item', 'data-ex=', 'data-store-install', 'class="row wrap app-bar"', 'class="app-frame"', '← Apps'] as $hook)
    if (!str_contains($js, $hook)) $gone[] = $hook;
check('ui apps: app.js still builds the old cards, examples, bar, buttons and frame with their ids and classes', $gone === [], json_encode($gone));

// ---------- the script: under the flag only, with icons the sprite has ----------
check('ui apps: the Apps view and the sign-in change only in the new interface', (bool)preg_match("/\nif \(uiMode\(\) === 'next'\) appsNext\(\);\n/", $js) && (bool)preg_match("/\nif \(uiMode\(\) === 'next'\) loginNext\(\);\n/", $js)
    && str_contains($js, 'function appsNext(') && str_contains($js, 'function loginNext(') && str_contains($js, "const next = uiMode() === 'next';"));
check('ui apps: the assistant\'s mark is added to an answer only under the flag', (bool)preg_match("/m\.role === 'assistant' && uiMode\(\) === 'next' \? '<svg class=\"logo msg-logo\" aria-hidden=\"true\"><use href=\"#logo-mark\"\/><\/svg>'/", $js));
check('ui apps: the store is shown once even when the list loads twice', str_contains($js, "box.querySelector('.store-box')?.remove();"));
$fn = preg_match('/const APP_ICONS = .*?\n\n/s', $js, $m) ? $m[0] : '';
preg_match_all("/'([a-z][\w-]+)'/", $fn, $a);
preg_match_all("/icon\('([\w-]+)'/", $js, $b);
$names = array_unique(array_merge($a[1], $b[1]));
$sprite = (string)file_get_contents("$pub/icons.js");
$none = array_values(array_filter($names, fn($n) => !preg_match('/"' . preg_quote($n, '/') . '"/', $sprite)));
check('ui apps: every icon the Apps view asks for is in the sprite', $fn !== '' && count($names) >= 20 && $none === [], json_encode(['missing' => $none, 'n' => count($names)]));
check('ui apps: the sprite has the logo the sign-in and the answers use', str_contains($sprite, 'logo-mark'));

// ---------- the PWA: the socle's « T. », the manifest untouched ----------
$logo = "$root/docs/design/redesign/maquettes/socle/logo";
$pairs = ['icons/icon-192.png' => 'talixio-icon-192.png', 'icons/icon-512.png' => 'talixio-icon-512.png', 'icons/icon-maskable-512.png' => 'talixio-icon-maskable-512.png', 'icons/favicon-32.png' => 'favicon-32.png'];
$diff = [];
foreach ($pairs as $mine => $theirs) if (!is_file("$pub/$mine") || hash_file('sha256', "$pub/$mine") !== hash_file('sha256', "$logo/$theirs")) $diff[] = $mine;
$svg = preg_replace('/ width="512" height="512"/', '', (string)@file_get_contents("$logo/talixio-icon-512.svg"), 1); // the root's size only
if (trim((string)file_get_contents("$pub/icon.svg")) !== trim($svg)) $diff[] = 'icon.svg';
check('ui apps: the installed app\'s icons are the socle\'s « T. » teal (192, 512, maskable 512, favicon, icon.svg)', $diff === [], json_encode($diff));
check('ui apps: the manifest is the one shipped (name, colours, icons and shortcuts unchanged)', hash_file('sha256', "$pub/manifest.json") === 'cad719b12809e5bd8c8b00b3a9e3aa17e261d00dccae9ad838680e609e45bcbb');

// ---------- what a card says an app reads: a host or a folder, never a full address ----------
$reads = \Talixio\Apps::reads(json_encode([
    ['name' => 'q', 'type' => 'web', 'url' => 'https://stooq.com/q/l/?s={symbol}&f=sd2t2ohlcv&h&e=csv'],
    ['name' => 'q2', 'type' => 'web', 'url' => 'https://stooq.com/other?k=secret'],
    ['name' => 'd', 'type' => 'folder', 'folder' => 'Clients/Quotes'],
    ['name' => 't', 'type' => 'tasks'],
    ['name' => 'c', 'type' => 'mcp', 'server' => 'crm', 'tool' => 'list'],
    'junk', ['type' => 7],
]));
check('ui apps: Apps::reads gives each source\'s kind and its host, folder or connector, once each', $reads === [
    ['type' => 'web', 'what' => 'stooq.com'], ['type' => 'folder', 'what' => 'Clients/Quotes'], ['type' => 'tasks', 'what' => ''], ['type' => 'mcp', 'what' => 'crm']], json_encode($reads));
check('ui apps: and never a path, a query or a key of the address', !str_contains(json_encode($reads), 'secret') && !str_contains(json_encode($reads), '/q/'));
check('ui apps: Apps::reads takes a broken list as no source', \Talixio\Apps::reads('not json') === [] && \Talixio\Apps::reads('') === []);

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
