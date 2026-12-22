<?php
declare(strict_types=1);
// 1.226.2: one look for the drop-down lists. Until then about fifteen page rules each gave <select> its own padding, corners
// and background, and some lists had none. The style is « :root select » (and .small) in app.css; a page places a list, it
// does not dress it. States (focus, invalid, disabled, changed, forced colours) may set the border.
require_once __DIR__ . '/../helpers.php';

$css = preg_replace('~/\*.*?\*/~s', '', (string)file_get_contents(dirname(__DIR__, 2) . '/web/public/app.css'));
preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
$base = 0; $odd = [];
foreach ($rules as [, $sel, $body]) {
    // the selectors of the rule whose last element is a list: « .x select.small:hover », « .x > :is(select,input) »
    $flat = trim((string)preg_replace('/\s+/', ' ', $sel));
    if (!preg_match('/(?<![\w-])select(?![\w-])[^\s,>+~]*(\s*,|$)/', $flat)) continue;
    if (preg_match('/^:root (select(\.small)?|:is\(select,select\.small\))$/', $flat)) { $base++; continue; }
    if (str_starts_with($flat, ':root :is(input')) continue; // 1.226.3: the fields' common size on a phone
    foreach (explode(';', $body) as $d) {
        $prop = trim(explode(':', $d, 2)[0]);
        if (preg_match('/^(padding|height|min-height|font|font-size|border-radius|appearance)/', $prop) || $prop === 'background') {
            if ($flat === 'input:where(:not([type=checkbox],[type=radio],[type=range],[type=file],[type=color],[type=hidden],[type=submit],[type=button],[type=reset],[type=image])), textarea,select' && $prop === 'border-radius') continue; // the fields' shared base
            if (str_contains($flat, '.c-status') && $prop === 'font-weight') continue; // the status in a task's row reads as text
            $odd[] = "$flat { $prop }";
        }
    }
}
check('selects: the common style is there, with its small size and its phone height', $base === 3, (string)$base);
check('selects: no page gives a drop-down list its own size, corners, font or background', $odd === [], json_encode($odd));
