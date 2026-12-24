<?php
declare(strict_types=1);
// 1.247.0 (docs/design/trades.md): the look of one customer (theme, colour, logo) and the simple display a profession asks for.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Env, Settings, Theme, Trade};

$dir = test_dir('theme');
$keep = []; foreach (['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_TRADE', 'TALIXIO_THEME', 'TALIXIO_THEME_COLOR', 'TALIXIO_THEME_LOGO', 'TALIXIO_THEME_ORG'] as $k) $keep[$k] = getenv($k);
$env = function (array $v) use ($keep) { foreach ($keep as $k => $_) if ($k !== 'TALIXIO_DATA_DIR') putenv(isset($v[$k]) ? "$k={$v[$k]}" : $k); };
putenv("TALIXIO_DATA_DIR=$dir");
$theme = function (array $v = []) use ($env) { $env($v + ['TALIXIO_PROVIDER' => 'echo']); return App::fromEnv()->theme(); };
$uri = fn(string $type, string $bytes) => "data:$type;base64," . base64_encode($bytes);
$svg = $uri('image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 8 8"><rect width="8" height="8" fill="#123"/></svg>');

// --- nothing chosen
$t = $theme();
check('theme: nothing chosen, nothing changes', $t->attributes() === '' && $t->color() === '' && $t->logoUrl() === '' && $t->outsideCss() === '' && !$t->own());

// --- a theme, a colour, a logo
$t = $theme(['TALIXIO_THEME' => 'cabinet']);
check('theme: a theme brings its skin and its colour, but not the customer\'s name before sign-in', str_contains($t->attributes(), 'data-skin="cabinet"') && str_contains($t->attributes(), 'data-house="#1f3a5f"') && !str_contains($t->attributes(), 'data-org') && !$t->own(), $t->attributes());
$t = $theme(['TALIXIO_THEME' => 'cabinet', 'TALIXIO_THEME_COLOR' => '#7A1F2B', 'TALIXIO_THEME_LOGO' => $svg]);
check('theme: the customer\'s colour wins, their logo has an address', $t->color() === '#7a1f2b' && preg_match('~/theme/logo\?[0-9a-f]{12}$~', $t->logoUrl()) === 1 && $t->own() && str_contains($t->outsideCss(), '#7a1f2b'));
check('theme: an unknown theme is Talixio\'s look', $theme(['TALIXIO_THEME' => 'neon'])->attributes() === '');
check('theme: every theme with a skin has its rules in app.css', array_filter(array_keys(Theme::THEMES), fn($id) => $id !== '' && !str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/web/public/app.css'), "\n[data-skin=$id]{")) === []);

$ratio = function (string $h) { [$r, $g, $b] = array_map(fn($x) => ($x /= 255) <= 0.04045 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4, sscanf($h, '#%02x%02x%02x')); return 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05); };
$low = array_filter(['#ffffff', '#ffe600', '#7fd1ae', '#1f3a5f', '#000000'], fn($h) => $ratio(Theme::readable($h)) < 4.5);
check('theme: white text can be read on any colour', $low === [] && Theme::readable('#1f3a5f') === '#1f3a5f', implode(' ', $low));
check('theme: a colour is a colour', Theme::hex('#ABC') === '#aabbcc' && Theme::hex('red;}body{display:none') === '' && $theme(['TALIXIO_THEME_COLOR' => '"><script>'])->attributes() === '');

// --- the name of the organisation
$t = $theme(['TALIXIO_THEME_ORG' => ' Durand & "Fils" $1 ']);
check('theme: the organisation\'s name is the one shown, written as text', $t->organisation() === 'Durand & "Fils" $1' && $t->own() && $t->shownName() === 'Durand &amp; &quot;Fils&quot; $1' && str_contains($t->attributes(), 'data-org="Durand &amp; &quot;Fils&quot; $1"'), $t->attributes());
check('theme: without a name, the assistant\'s', $theme()->organisation() === '' && $theme()->shownName() === 'Talixio');
$names = ['a tag' => '<img src=x onerror=alert(1)>', 'too long' => str_repeat('é', Theme::ORG_MAX + 1), 'a line break' => "a\nb", 'not UTF-8' => "\xFF"];
check('theme: a name is a name, when saved and when read', array_filter($names, fn($n) => Theme::error('TALIXIO_THEME_ORG', $n) === '' || $theme(['TALIXIO_THEME_ORG' => $n])->organisation() !== '') === [] && Theme::error('TALIXIO_THEME_ORG', str_repeat('é', Theme::ORG_MAX)) === '');

// --- the list of themes
$ids = fn(array $v) => array_column($theme($v)->page()['themes'], 'id');
check('theme: a lawyer is shown the themes drawn for them first, everyone has them all', count($ids(['TALIXIO_TRADE' => 'lawyer'])) === count(Theme::THEMES) && $ids(['TALIXIO_TRADE' => 'lawyer'])[0] === 'cabinet' && $ids([])[0] === '' && count(array_filter(Theme::THEMES, fn($t) => in_array('lawyer', $t['for'], true))) >= 4);
$say = array_filter(Theme::THEMES, fn($t) => \Talixio\I18n::tl('fr', $t['about']) === $t['about'] || array_diff($t['for'], array_keys(Trade::TRADES)) || ($t['color'] !== '' && Theme::readable($t['color']) !== $t['color']));
check('theme: each has its French, a profession that exists and a colour that needs no darkening', $say === [], implode(' ', array_keys($say)));

// --- what a logo cannot be: an address outside, a page, a script
$bad = [
    'an address' => 'https://example.com/logo.png', 'a page' => $uri('text/html', '<script>1</script>'), 'a page said to be a PNG' => $uri('image/png', '<html>'),
    'a script' => $uri('image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'), 'an event' => $uri('image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'),
    'a foreign object' => $uri('image/svg+xml', '<svg><foreignObject><body/></foreignObject></svg>'), 'an entity' => $uri('image/svg+xml', '<!DOCTYPE svg [<!ENTITY x "y">]><svg/>'), 'too big' => $uri('image/png', "\x89PNG\r\n" . str_repeat('x', Theme::LOGO_MAX + 8)),
];
$passed = array_keys(array_filter($bad, fn($v) => Theme::logo($v) !== null));
$pics = array_filter(['image/png' => "\x89PNG\r\n..", 'image/jpeg' => "\xFF\xD8\xFF..", 'image/webp' => 'RIFF....WEBP'], fn($b, $m) => Theme::logo($uri($m, $b)) !== [$m, $b], ARRAY_FILTER_USE_BOTH);
check('theme: PNG, JPEG, WebP and SVG are accepted', $pics === [] && Theme::logo($svg) !== null);
check('theme: a logo is a picture, without a script, of 64 KB at most', $passed === [], implode(', ', $passed));
check('theme: the settings refuse a bad colour and a bad logo', array_keys(Settings::save($dir, ['TALIXIO_THEME_COLOR' => 'blue', 'TALIXIO_THEME_LOGO' => $bad['a script']])) === ['TALIXIO_THEME_COLOR', 'TALIXIO_THEME_LOGO']);
$env(['TALIXIO_PROVIDER' => 'echo']); $ok = Settings::save($dir, ['TALIXIO_THEME_COLOR' => '#7a1f2b', 'TALIXIO_THEME_LOGO' => $svg]);
$look = App::fromEnv()->theme()->color(); $f = []; foreach (Settings::describe($dir) as $g) foreach ($g['fields'] as $x) $f[$x['key']] = $x;
check('theme: the logo is kept, and not sent with the settings', $ok === [] && $f['TALIXIO_THEME_LOGO']['set'] && $f['TALIXIO_THEME_LOGO']['value'] === '' && $look === "#7a1f2b", json_encode([$ok, $look, $f["TALIXIO_THEME_LOGO"]]));
Settings::save($dir, [], ['TALIXIO_THEME_COLOR', 'TALIXIO_THEME_LOGO']);

// --- the simple display
check('simple: every setting it keeps exists', array_diff(Settings::SIMPLE, array_keys(Settings::fields())) === []);
$secret = array_filter(Settings::SIMPLE, fn($k) => preg_match('/_(HOST|PORT|URL|MODEL|TOKEN)$/', $k)); check('simple: no server, port or model among them', $secret === [], implode(' ', $secret));
$env(['TALIXIO_PROVIDER' => 'echo']); check('simple: not without a profession that asks for it', App::fromEnv()->trade()->status()['simple'] === false && App::fromEnv()->cfg->theme === '');
$env(['TALIXIO_PROVIDER' => 'echo', 'TALIXIO_TRADE' => 'lawyer']); $a = App::fromEnv();
check('simple: the lawyer has it, with the theme of a law firm', $a->trade()->status()['simple'] === true && $a->cfg->theme === 'cabinet');
$steps = fn() => array_column(App::fromEnv()->trade()->page()['steps'], 'done', 'label');
$env(['TALIXIO_PROVIDER' => 'echo', 'TALIXIO_TRADE' => 'lawyer']); $before = $steps(); App::fromEnv()->spaces()->save(['name' => 'Martin v. Durand', 'privacy' => 'internal']);
check('simple: the first steps follow what is done', $before['Open your first matter'] === false && $steps()['Open your first matter'] === true && $steps()['Connect your mailbox'] === false, json_encode($steps()));

App::fromEnv()->trade()->save('lawyer', ['mail', 'law']); check('simple: no step for a feature out of sight', count($steps()) === 4 && !isset($steps()['Connect your mailbox']), json_encode($steps()));

foreach ($keep as $k => $v) putenv($v === false ? $k : "$k=$v");
Env::set([]);
