<?php
declare(strict_types=1);
// Redesign D8 (docs/design/redesign/maquettes/pages/fichiers): the Files view (#view-library) and the reader (#viewer, with
// the Milkdown editor). Its CSS is one section of app.css where every selector needs the library or the reader, and every
// size is a token; the hooks app.js and the tests use stay, and the vendored Milkdown is not edited. 1.88.0 (D15b): one
// interface: the selectors no longer need .ui-next, and the toolbar's and the reader's buttons lost their inline icons in
// app.html (app.js gives each the sprite's).
// The browser side is in tests/browser/files.mjs.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$raw = (string)file_get_contents("$pub/app.css");
$html = (string)file_get_contents("$pub/app.html");
$js = (string)file_get_contents("$pub/app.js");
$head = '/* === section: files (D8) === */';

// ---------- the section ----------
$at = strpos($raw, $head);
$d3 = strpos($raw, '/* === section: shell (D3) === */');
check('ui files: app.css has the files section, once, after the shell (D3)', $at !== false && substr_count($raw, $head) === 1 && $d3 !== false && $at > $d3);
$sec = $at === false ? '' : substr($raw, $at + strlen($head));
if (preg_match('~\n/\* ={3}~', $sec, $m, PREG_OFFSET_CAPTURE)) $sec = substr($sec, 0, $m[0][1]); // up to the next section, if one follows
$css = preg_replace('~/\*.*?\*/~s', '', $sec);

// every rule: [selector, body], in or out of @media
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
    if (str_contains($part, 'ui-next') || !preg_match('/#view-library\b|#viewer\b/', $part)) $bad[] = $part;
}
check('ui files: the section has rules', count($rules) > 60, (string)count($rules));
check('ui files: every selector needs the library (#view-library) or the reader (#viewer), none names ui-next', $bad === [], json_encode(array_slice($bad, 0, 6)));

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
check('ui files: no colour, size or duration written out: font sizes, radii, gaps and spacing from the scale', $off === [], json_encode(array_slice($off, 0, 8)));
preg_match_all('/(?<![\w-]):root\s*\{([^}]*)\}/', $css, $tk);
$tok = [];
foreach ($tk[1] as $body) if (preg_match_all('/(--[\w-]+)\s*:\s*([^;]+)/', $body, $mm, PREG_SET_ORDER)) foreach ($mm as [, $k, $v]) $tok[$k] = trim($v);
$socle = (string)file_get_contents("$root/docs/design/redesign/maquettes/socle/tokens.css");
$same = fn(string $k) => isset($tok[$k]) && (bool)preg_match('/' . preg_quote($k, '/') . ':\s*' . preg_quote($tok[$k], '/') . '\s*;/', $socle);
check('ui files: the inspector and reading widths are the socle\'s (--inspector-w, --reading-w), the tree has its own token', $same('--inspector-w') && $same('--reading-w') && isset($tok['--tree-w']), json_encode($tok));
check('ui files: and none of the section\'s tokens is the scale (--fs, --sp, --r, --h-btn, --lh)', $tok !== [] && array_filter(array_keys($tok), fn($k) => preg_match('/^--(fs|sp|r|h-btn|lh)(-|$)/', $k)) === []);
check('ui files: the breakpoints are the socle\'s (760 / 1279)', str_contains($css, '(max-width:760px)') && str_contains($css, '(max-width:1279px)'));
check('ui files: the reader is an overlay over the scrim, its page at the reading width', (bool)preg_match('/#viewer\.viewer\{[^}]*box-shadow:var\(--shadow-xl\),0 0 0 100vmax var\(--overlay\)/', $css)
    && (bool)preg_match('/\.md-visual\{[^}]*max-width:var\(--reading-w\)/', $css));

// ---------- the hooks stay; the markup has no icon of its own ----------
$ids = ['view-library', 'lib-upload-input', 'lib-toolbar', 'lib-tree-btn', 'lib-back', 'lib-up', 'lib-crumbs', 'lib-search', 'lib-search-toggle', 'lib-q', 'lib-scope', 'lib-regex',
    'lib-prev-btn', 'lib-chips', 'lib-view-btn', 'lib-view-n', 'lib-folder-menu', 'lib-add', 'lib-selbar', 'lib-sel-clear', 'lib-sel-n', 'lib-sel-move', 'lib-sel-zip', 'lib-sel-del',
    'lib-tree', 'lib-main', 'lib-inline', 'lib-inline-input', 'lib-inline-cancel', 'lib-results', 'lib-list', 'lib-count', 'lib-stats', 'lib-prev',
    'viewer', 'viewer-name', 'viewer-path', 'viewer-close', 'viewer-ask', 'viewer-download', 'viewer-more', 'viewer-open', 'viewer-share', 'viewer-rename', 'viewer-move',
    'viewer-reindex', 'viewer-connector', 'viewer-script', 'viewer-contribute', 'viewer-delete', 'viewer-form', 'viewer-input', 'viewer-form-cancel', 'viewer-body'];
$gone = array_values(array_filter($ids, fn($id) => substr_count($html, "id=\"$id\"") !== 1));
check('ui files: every id of the library and the reader is in app.html, once', $gone === [], json_encode($gone));
$lib = preg_match('~<section id="view-library".*?</section>~s', $html, $m) ? $m[0] : '';
$old = [];
foreach (['lib-tree-btn', 'lib-back', 'lib-up', 'lib-search-toggle', 'lib-prev-btn', 'lib-view-btn', 'lib-folder-menu'] as $id) if (!str_contains($lib, "id=\"$id\"") || preg_match('~id="' . $id . '"[^>]*>\s*<svg~', $lib)) $old[] = $id;
check('ui files: the toolbar\'s buttons and the reader\'s Close carry no inline icon in app.html (1.88.0: app.js gives the sprite\'s), ＋ New keeps its glyph for libNext',
    $lib !== '' && $old === [] && substr_count($lib, '<svg') === 0 && str_contains($lib, 'aria-label="Add">＋ <span>New</span>')
    && (bool)preg_match('~id="viewer-close"[^>]*></button>~', $html) && !str_contains($html, 'href="#i-'), json_encode($old));
foreach (['lib-row', 'lib-folder', 'c-pick', 'pick', 'c-type', 'c-size', 'c-mod', 'c-by', 'row-end', 'kebab', 'class="ico', 'lib-cols', 'tree-row', 'tree-head', 'tree-trash', 'md-editor', 'md-visual'] as $hook)
    if (!str_contains($js, $hook)) $gone[] = $hook;
check('ui files: app.js still builds the rows, the tree and the editor with their classes', $gone === [], json_encode($gone));

// ---------- the vendored Milkdown is not edited ----------
$vendor = ['milkdown-7.22.3.css' => '7192b9583baadacc7bd17f6129262c231641676a69025e2b3ccd879565c1c0d4', 'milkdown-7.22.3.js' => 'd8e75d6aaaddb17faaceafc28cfa7921e916c90de4b12d395bcc5a7e16b2fbb2',
    'milkdown-7.22.3.LICENSE.txt' => 'a9d856fd85b6598d7e894ce064a35921f2fb9bb4d903b905dd8d7b639e05422f'];
$changed = [];
foreach ($vendor as $f => $sum) if (!is_file("$pub/vendor/$f") || hash_file('sha256', "$pub/vendor/$f") !== $sum) $changed[] = $f;
check('ui files: the vendored Milkdown (CSS, script, licence) is byte for byte the one shipped', $changed === [], json_encode($changed));

// ---------- the script: always, with icons the sprite has ----------
check('ui files: app.js gives the library its icons, always; the old drawings (libSvg) are gone', (bool)preg_match("/^libNext\(\);$/m", $js) && str_contains($js, 'function libNext(')
    && !str_contains($js, 'libSvg') && !preg_match('/\b(PIN|CHEVRON|TRASH|DL|LINK|KEBAB)_SVG\b/', $js));
check('ui files: a file\'s badge class is one of the socle\'s five, always', str_contains($js, 'const ft = fileFt(f);')
    && preg_match_all("/return '(pdf|doc|xls|md|img)';/", $js) === 5);
$fn = preg_match('/function libNext\(\) \{.*?\n\}/s', $js, $m) ? $m[0] : '';
// the library's rows, tree and reader ask icon('…') directly since 1.88.0: every name app.js asks for is checked
preg_match_all("/\bicon\('([\w-]+)'/", $js, $b);
preg_match_all("/icon\(sel === '#lib-add' \? '([\w-]+)' : '([\w-]+)'\)/", $js, $c);
$names = array_unique(array_merge($b[1], $c[1], $c[2], preg_match_all("/\['[^']+', '([\w-]+)'\]/", $fn, $d) ? $d[1] : []));
$sprite = (string)file_get_contents("$pub/icons.js");
$none = array_values(array_filter($names, fn($n) => !preg_match('/"' . preg_quote($n, '/') . '"/', $sprite)));
check('ui files: every icon the library (and the rest of app.js) asks for is in the sprite', count($names) >= 30 && $none === [], json_encode(['missing' => $none, 'n' => count($names)]));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
