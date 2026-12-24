<?php
declare(strict_types=1);
// 1.74.0 (redesign D2, docs/design/redesign/tech-components.md §4-6): the interface's components. The socle's look
// (docs/design/redesign/maquettes/socle/ui.css) is ported onto the app's own classes, in the redesign's part of app.css
// (from D1's « 1.73.0: the redesign's base » to the end), on tokens only; the socle's type scale applies (the owner
// validated the socle on 6 Dec). 1.88.0 (D15b): those rules no longer need the class ui-next, so « the redesign's rules »
// are the ones after that marker, and the older rules before it may not use the socle's new steps. The browser side
// (menus and dialogs with the keyboard, toasts, contrast) is in tests/browser/design.mjs.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$rawCss = (string)file_get_contents("$pub/app.css");
$mark = strpos($rawCss, "1.73.0: the redesign's base");
$start = $mark === false ? strlen($rawCss) : (int)strrpos(substr($rawCss, 0, $mark), '/*');
$css = preg_replace('~/\*.*?\*/~s', '', $rawCss);
$before = preg_replace('~/\*.*?\*/~s', '', substr($rawCss, 0, $start));
$after = preg_replace('~/\*.*?\*/~s', '', substr($rawCss, $start));
$socle = preg_replace('~/\*.*?\*/~s', '', (string)file_get_contents("$root/docs/design/redesign/maquettes/socle/tokens.css"));

// every innermost rule (inside a media query or not): [selector, body], before the redesign's marker and after it
preg_match_all('/([^{}]+)\{([^{}]*)\}/', $before, $all, PREG_SET_ORDER);
preg_match_all('/([^{}]+)\{([^{}]*)\}/', $after, $nextAll, PREG_SET_ORDER);
$next = array_values(array_filter(array_map(fn($r) => [trim($r[1]), $r[2]], $nextAll), fn($r) => !str_starts_with($r[0], '@font-face')));
check('ui components: app.css has the redesign\'s marker, with older rules before it', $mark !== false && count($all) > 500 && count($next) > 500, count($all) . ' ' . count($next));

// ---------- every component has a rule in the redesign's part ----------
$components = [
    'button' => '\.btn(?![\w-])', 'primary button' => '\.btn-primary\b', 'quiet button' => '\.btn-quiet\b', 'small button' => '\.btn\.small\b',
    'secondary button' => '\.btn-secondary\b', 'destructive button' => '\.btn-destructive\b', 'icon button' => '\.btn-icon\b',
    'text field' => '(?<![\w-])input(?![\w-])', 'text area' => '(?<![\w-])textarea\b', 'select' => '(?<![\w-])select(?![\w-])',
    'check box' => '\.check\b[^,]*input', 'radio' => '\.radio\b[^,]*input', 'switch' => '\.switch\b[^,]*input',
    'card' => '\.card(?![\w-])', 'badge' => '\.badge(?![\w-])', 'status badges' => '\.badge-(brand|success|warning|danger)\b',
    'segmented control' => '\.seg\b', 'tabs' => '\.tabs?\b', 'table' => '(\.table-wrap|table)\b', 'banner' => '\.banner\b',
    'empty state' => '\.empty\b', 'skeleton' => '\.skeleton\b', 'progress' => '\.progress\b',
    'dialog' => '\.dialog\b', 'dialog backdrop' => '\.dialog[^,]*::backdrop', 'sheet' => '\.sheet\b', 'menu (the app\'s .space-menu)' => '\.space-menu\b',
    'menu item (the app\'s .space-item)' => '\.space-item\b', 'menu (new markup)' => '\.menu-item\b', 'popover' => '\.popover\b',
    'tooltip' => '\.tooltip\b', 'toast (#toast)' => '#toast\b',
];
$missing = [];
foreach ($components as $name => $re) if (!array_filter($next, fn($r) => preg_match("/$re/", $r[0]))) $missing[] = $name;
check('ui components: every component has a rule in the redesign\'s part', $next !== [] && $missing === [], json_encode($missing));

// ---------- on tokens only ----------
// In a rule of the redesign's part, outside the custom properties that define the tokens: no colour written out (hex, rgb(),
// hsl(), a named colour), no length above a 2 px hairline, no rem, no duration; font sizes, radii and gaps from the scale.
$named = 'white|black|red|green|blue|gray|grey|silver|orange|yellow|purple|pink|teal|navy';
$raw = [];
foreach ($next as [$sel, $body]) {
    $theme = preg_match('/^(\.look-paper|:is\()?\[data-skin[^\s]*$/', $sel); // 1.247.0: a customer's theme (Theme) sets tokens too
    if ($theme || (preg_match('/^:root(?![\w-])/', $sel) && !preg_match('/^[^,]*\s/', $sel))) { // a token block: only custom properties
        foreach (explode(';', $body) as $d) if (trim($d) !== '' && !preg_match('/^\s*--[\w-]+\s*:/', $d) && !preg_match('/^\s*color-scheme\s*:/', $d)) $raw[] = "$sel: " . trim($d);
        continue;
    }
    foreach (explode(';', $body) as $d) {
        if (!preg_match('/^\s*([\w-]+)\s*:\s*(.+?)\s*$/s', $d, $kv)) continue;
        [, $prop, $val] = $kv;
        if (str_starts_with($prop, '--')) { $raw[] = "$sel: token $prop defined outside :root"; continue; }
        $v = preg_replace('/var\(--[\w-]+\)/', 'V', $val);
        $bad = preg_match('/#[0-9a-f]{3,8}\b|\b(rgba?|hsla?|oklch|lab)\(/i', $v) || preg_match("/(?<![\w-])($named)(?![\w-])/i", $v)
            || preg_match('/(?<![\w.-])(?:[3-9]|\d{2,})(?:\.\d+)?px\b|\d*\.?\d+rem\b|\d+m?s\b/', $v);
        if ($prop === 'font-size' && !preg_match('/^(var\(--fs-[1-7]\)|inherit)$/', $val)) $bad = true;
        if ($prop === 'border-radius' && !preg_match('/^((var\(--r(-sm|-pill)?\)|0|50%|inherit)\s*){1,4}$/', $val)) $bad = true;
        if (in_array($prop, ['gap', 'row-gap', 'column-gap'], true) && !preg_match('/^((var\(--sp-(\d+|half)\)|0|[12]px)\s*){1,2}$/', $val)) $bad = true;
        if ($bad) $raw[] = "$sel { $prop: $val }";
    }
}
check('ui components: no rule of the redesign\'s part writes a colour, a size or a duration outside the tokens', count($next) > 40 && $raw === [], json_encode(array_slice($raw, 0, 8)));

// ---------- the socle's scale ----------
$block = function (string $src, string $sel): array {
    $out = [];
    if (preg_match_all('/(?:^|[}{;])\s*' . preg_quote($sel, '/') . '\s*\{([^{}]*)\}/', $src, $m)) foreach ($m[1] as $body)
        foreach (explode(';', $body) as $d) if (preg_match('/^\s*(--[\w-]+)\s*:\s*(.+?)\s*$/s', $d, $kv)) $out[$kv[1]] = preg_replace('/\s+/', ' ', $kv[2]);
    return $out;
};
$px = fn(string $v) => preg_match('/^([\d.]+)rem$/', $v, $m) ? (float)$m[1] * 16 : (preg_match('/^([\d.]+)px$/', $v, $m) ? (float)$m[1] : null);
$sizes = $block(preg_replace('/@media[^{]*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/', '', $socle), ':root'); // the sizes block, not its reduced-motion variant
$ui = $block($css, ':root');
$steps = array_map(fn($i) => $px($ui["--fs-$i"] ?? ''), range(1, 7));
check('ui components: the type scale is the socle\'s seven steps, 12/13/14/16/20/24/32 px', $steps === [12.0, 13.0, 14.0, 16.0, 20.0, 24.0, 32.0], json_encode($steps));
$want = ['--fs-1', '--fs-2', '--fs-3', '--fs-4', '--fs-5', '--fs-6', '--fs-7', '--lh-1', '--lh-2', '--lh-3', '--lh-4', '--lh-5', '--lh-6', '--lh-7',
    '--fw-regular', '--fw-medium', '--fw-semibold', '--tracking-tight', '--tracking-snug', '--sp-half', '--sp-8', '--sp-10', '--sp-12', '--sp-16',
    '--h-btn-lg', '--h-input', '--icon', '--icon-sm', '--icon-lg', '--ring-width', '--ring-offset', '--ease', '--dur-1', '--dur-2'];
$diff = [];
foreach ($want as $k) if (!isset($sizes[$k]) || ($ui[$k] ?? null) !== $sizes[$k]) $diff[] = "$k: " . ($ui[$k] ?? 'missing') . ' / socle ' . ($sizes[$k] ?? 'missing');
check('ui components: the socle\'s other sizes the components need are there, with its values', $sizes !== [] && $diff === [], json_encode($diff));
// the steps both scales share keep their values: spacing, radii and the two button heights (set once: ui_next.php)
$same = [];
foreach (['--sp-1', '--sp-2', '--sp-3', '--sp-4', '--sp-5', '--sp-6', '--r-sm', '--r', '--r-pill', '--h-btn', '--h-btn-sm'] as $k)
    if (($ui[$k] ?? 'x') !== ($sizes[$k] ?? 'y')) $same[] = $k;
check('ui components: spacing, radii and button heights are the app\'s and the socle\'s alike', $same === [], json_encode($same));
// the older rules (before the redesign's marker) keep the app's scale: none uses a step only the socle has
$only = [];
foreach ($all as [, $sel, $body]) if (preg_match('/var\(--(fs-[67]|lh-\d|fw-\w+|sp-half|sp-(8|10|12|16)|h-btn-lg|h-input|icon(-sm|-lg)?|ring-\w+|dur-\d|ease)\)/', $body, $m)) $only[] = trim($sel) . ' ' . $m[0];
check('ui components: the socle\'s new steps are used only in the redesign\'s part', $only === [], json_encode(array_slice($only, 0, 6)));

// ---------- behaviours ----------
$ui_js = (string)file_get_contents("$pub/ui.js");
check('ui components: ui.js shows a tooltip on hover and focus, hides it with Escape, and describes its trigger', str_contains($ui_js, 'data-tooltip')
    && str_contains($ui_js, "'tooltip'") && str_contains($ui_js, 'aria-describedby') && str_contains($ui_js, "'Escape'"));
check('ui components: ui.js places an open popover next to the button that opened it', (bool)preg_match('/popovertarget|commandfor/', $ui_js) && str_contains($ui_js, "'toggle'"));
check('ui components: ui.js closes a dialog on a click on its backdrop when it asks for it (closedby="any")', str_contains($ui_js, 'closedby'));
check('ui components: ui.js stays small', count(file("$pub/ui.js")) < 300);
$js = Talixio\AppScript::source();
check('ui components: toast() keeps #toast and draws it as the socle\'s toast, with its icon', (bool)preg_match("/function toast\(text\) \{[^}]*\\\$\('#toast'\)[^}]*\n\s*t\.innerHTML = icon\('info'\) \+ '<span class=\"toast-text\">/s", $js));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
