<?php
declare(strict_types=1);
// 1.226.3: after the drop-down lists (selects.php), one look for the text fields, the text areas, the states and the tables. Each page
// used to dress its own. The common rules are in the redesign's part of app.css; a page sets a width and a place.
require_once __DIR__ . '/../helpers.php';

$css = preg_replace('~/\*.*?\*/~s', '', (string)file_get_contents(dirname(__DIR__, 2) . '/web/public/app.css'));
preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
$dress = '/^(height|min-height|font|font-size|border|border-color|border-radius|background|background-color)$/';
$props = fn(string $body) => array_filter(array_map(fn($d) => trim(explode(':', $d, 2)[0]), explode(';', $body)));

// ---- text fields: a rule whose last element is an input, without a check box, a radio… in it
$own = '/checkbox|radio|::|:checked|:focus|:hover|:disabled|aria-invalid|\.changed|\.check|\.switch|cd-check|label input|c-pick|nf-kind|ms-pick|mb-lock|pl-switch|scope input|bool > input/'; // boxes and states
$place = '/command-head|#viewer|\.composer|\.rte-|\.csv-|\.ab-compose|pl-auto textarea|\.tl-row|forced/'; // the palette, the reader's bars, the composers, the cells
$odd = []; $n = 0;
foreach ($rules as [, $sel, $body]) {
    $flat = trim((string)preg_replace('/\s+/', ' ', $sel));
    if (str_starts_with($flat, ':root') || str_starts_with($flat, 'input') || str_starts_with($flat, 'textarea') || str_starts_with($flat, '.btn,input')) continue; // the common rules
    foreach (preg_split('/,(?![^()]*\))/', $flat) as $one) {
        if (!preg_match('/(?<![\w#.-])(input|textarea)(?![\w-])[^\s>+~]*$/', trim($one)) || preg_match($own, $one) || preg_match($place, $one)) continue;
        $n++;
        foreach ($props($body) as $p) if (preg_match($dress, $p)) $odd[] = trim($one) . " { $p }";
    }
}
check('controls: the pages\' field rules were read', $n > 15, (string)$n);
check('controls: no page gives a text field its own height, font, border or background', $odd === [], json_encode(array_slice(array_unique($odd), 0, 12)));

// ---- states: the chip is written once
$chip = array_filter($rules, fn($r) => preg_match('/\.(status|ix-status|au-st)(?![\w-])/', $r[1]) && !str_contains($r[1], '.status i') && !str_contains($r[1], '#status') && preg_match('/(^|;)\s*(height|border-radius|font-weight)\s*:/', $r[2]));
check('controls: no view redefines the state chip', $chip === [], json_encode(array_map(fn($r) => trim($r[1]), array_values($chip))));

// ---- tables: no head in capitals, no first column in grey
$heads = array_filter($rules, fn($r) => preg_match('/(?<![\w.#-])(th|td)(?![\w-])/', $r[1]) && (str_contains($r[2], 'uppercase') || (str_contains($r[1], 'td:first-child') && str_contains($r[2], '--muted-foreground'))));
check('controls: no table has a head in capitals or a grey first column', $heads === [], json_encode(array_map(fn($r) => trim($r[1]), array_values($heads))));

// ---- 1.226.5: the labels (.chip), the filters (.tag) and the level of a space (.privacy-badge) are written once; no card title in capitals
$own = '/chat-view .privacy-badge(:has|svg)|\.privacy-badge:has|\.when \.chip|\.chip button|svg/'; // the level alone, on a narrow bar; a date said as text; what is inside
$odd = [];
foreach ($rules as [, $sel, $body]) foreach (preg_split('/,(?![^()]*\))/', trim((string)preg_replace('/\s+/', ' ', $sel))) as $one) {
    $one = trim($one);
    if (!preg_match('/(\.(chip|tag|utag)(?![\w-])|\.(privacy-badge|space-chip|dir-chip)(?![\w-]))[^\s>+~]*$/', $one) || preg_match('/^(span|button|:root button)?\.(chip|tag|utag|privacy-badge)(\.small|:where\(:not\(\.small\)\))?$|^:root :is\(button/', $one) || preg_match($own, $one)) continue;
    foreach ($props($body) as $p) if (preg_match('/^(height|min-height|padding|font|font-size|font-weight|border-radius)$/', $p)) $odd[] = "$one { $p }";
}
check('controls: no page redefines a label, a filter or the level of a space', $odd === [], json_encode(array_slice(array_unique($odd), 0, 12)));
$caps = array_filter($rules, fn($r) => preg_match('/\.(ucard|utag|tl-sort|chip|tag)(?![\w-])/', $r[1]) && str_contains($r[2], 'uppercase'));
check('controls: no title of a model card, label or sort button in capitals', $caps === [], json_encode(array_map(fn($r) => trim($r[1]), array_values($caps))));
