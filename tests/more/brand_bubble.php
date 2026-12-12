<?php
declare(strict_types=1);
// 1.101.0: the logo is the bubble (piste A of the icon study, chosen 2026-12-12): a speech bubble with the T carved in it,
// the same drawing everywhere: the installed app's icons, the favicon, the sprite the sign-in and the answers use, and the
// mark at the top of the menu and in the empty chat (a teal square with a dot until now, unlike the icon).
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2); $pub = "$root/web/public";
$bubble = 'M160 104H352a48 48 0 0 1 48 48V296a48 48 0 0 1-48 48H244L170 402';
$oldT = 'M155 133H347';
$svg = (string)file_get_contents("$pub/icon.svg");
check('brand: icon.svg is the bubble, not the « T. »', str_contains($svg, $bubble) && !str_contains($svg, $oldT), $svg);
$sprite = (string)file_get_contents("$pub/icons.js");
check('brand: the sprite\'s logo is the bubble, at 512, 32 and 16 px', str_contains($sprite, $bubble) && !str_contains($sprite, $oldT)
    && !str_contains($sprite, 'cx="22" cy="22"') && !str_contains($sprite, 'x="10" y="10.5"'));
$html = (string)file_get_contents("$pub/app.html"); $js = (string)file_get_contents("$pub/app.js"); $css = (string)file_get_contents("$pub/app.css");
check('brand: the menu\'s mark draws the logo (put in by app.js: app.html names no sprite icon)', str_contains($js, "\$('#brand-mark').innerHTML = '<svg class=\"logo\" aria-hidden=\"true\"><use href=\"#logo-mark\"/></svg>';")
    && str_contains($html, 'aria-label="Switch assistant" disabled></button>'));
check('brand: … and so does the empty chat', str_contains($js, '<div class="mark" aria-hidden="true"><svg class="logo" aria-hidden="true"><use href="#logo-mark"/></svg></div><h3>'));
check('brand: the mark is no longer a square with a dot drawn in CSS', !str_contains($css, 'radial-gradient(circle at 70% 30%'));
$logo = "$root/docs/design/redesign/maquettes/socle/logo";
$left = array_values(array_filter(glob("$logo/*.{svg,html}", GLOB_BRACE), fn($f) => str_contains((string)file_get_contents($f), $oldT)));
check('brand: no drawing of the socle\'s logo folder keeps the « T. »', $left === [], json_encode(array_map('basename', $left)));
