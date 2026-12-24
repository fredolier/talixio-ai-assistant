<?php
declare(strict_types=1);
// 1.255.0 (docs/design/trades.md): the customer's look outside the page: the installed app's icon and name, the emails, and
// the server's own sentences in the words of the profession.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Env, I18n, MailTemplate, Smtp, Theme, ThemeIcon, Trade, TradeWords};

$uri = fn(string $type, string $bytes) => "data:$type;base64," . base64_encode($bytes);
$svg = fn(string $in, string $attrs = 'viewBox="0 0 200 80"') => "<svg xmlns=\"http://www.w3.org/2000/svg\" $attrs>$in</svg>";
$wide = $svg('<rect width="200" height="80" fill="#7a1f2b"/>'); $square = $svg('<rect width="24" height="24" fill="#7a1f2b"/>', 'width="24" height="24px"');
$at = function (?string $png, int $x, int $y): string { if ($png === null) return 'none'; $c = imagecolorat(imagecreatefromstring($png), $x, $y); return sprintf('#%06x', $c & 0xFFFFFF); };
$raster = function (int $w, int $h): string { $i = imagecreatetruecolor($w, $h); imagefill($i, 0, 0, 0x123456); ob_start(); imagepng($i); return (string)ob_get_clean(); };

// ---------- the pictures ----------
$dir = test_dir('theme-out'); $icon = fn(?string $logo, string $color = '', string $type = 'image/svg+xml') => new ThemeIcon($dir, $logo === null ? null : [$type, $logo], $color);
check('icon: nothing chosen, no icon of its own', !$icon(null)->own() && $icon(null)->png(192) === null && $icon(null)->mail() === '');
$sizes = array_filter(ThemeIcon::SIZES, fn($n) => array_slice(getimagesizefromstring((string)$icon($wide)->png($n)) ?: [], 0, 2) !== [$n, $n]);
check('icon: a square PNG at each size asked for, and no other size', $sizes === [] && $icon($wide)->png(64) === null, implode(' ', $sizes));
$p = $icon($wide)->png(192);
check('icon: a wide logo sits whole in the middle of a white tile', $at($p, 96, 20) === '#ffffff' && $at($p, 4, 96) === '#ffffff' && $at($p, 24, 96) === '#7a1f2b', $at($p, 24, 96));
check('icon: a square logo fills it', $at($icon($square)->png(192), 1, 1) === '#7a1f2b' && $at($icon($square)->png(192), 190, 190) === '#7a1f2b');
$m = $icon($wide)->png(512, true); // Android may cut everything outside a circle of 80 % of the width
check('icon: the one a phone cuts keeps its drawing in the middle', $at($m, 60, 256) === '#ffffff' && $at($m, 256, 256) === '#7a1f2b');
check('icon: without a logo, the app\'s mark in their colour', $at($icon(null, '#1f3a5f')->png(192), 2, 2) === '#1f3a5f' && $at($icon(null, '#1f3a5f')->png(192), 60, 60) === '#ffffff');
check('icon: a PNG logo works too', $at($icon($raster(300, 300), '', 'image/png')->png(180), 90, 90) === '#123456');
$files = fn() => array_map('basename', glob("$dir/theme/*.png")); $one = $icon($wide); $one->png(32); $one->mail(); $kept = $files();
check('icon: made once, the pictures of an older look go', count($kept) === 2 && array_filter($kept, fn($f) => !str_starts_with($f, $one->mark())) === [] && $one->mark() !== $icon($square)->mark(), implode(' ', $kept));
file_put_contents("$dir/theme/{$one->mark()}-32.png", $sentinel = $raster(2, 2)); check('icon: ... and read back', $one->png(32) === $sentinel);
$broken = $icon('<svg><rect'); check('icon: a drawing that cannot be read gives none, and is not tried at every page', $broken->png(32) === null && filesize("$dir/theme/{$broken->mark()}-32.png") === 0 && $broken->png(32) === null);
touch("$dir/theme/{$broken->mark()}-32.png", time() - 7200); check('icon: ... but again later', $broken->png(32) === null && filemtime("$dir/theme/{$broken->mark()}-32.png") > time() - 60);
$bomb = $raster(1, 1); $bomb = substr($bomb, 0, 16) . pack('NN', 60000, 60000) . substr($bomb, 24); // 64 KB at most, but it says 60 000 × 60 000
check('icon: a picture that would fill the memory is not opened', $icon($bomb, '', 'image/png')->png(192) === null);
[$w, $h] = getimagesizefromstring((string)base64_decode(substr($icon($wide)->mail(), strlen('data:image/png;base64,'))));
check('icon: the email\'s logo keeps its proportions', [$w, $h] === [(int)(ThemeIcon::MAIL_HEIGHT * 2.5), ThemeIcon::MAIL_HEIGHT], "$w × $h");

// ---------- the attack: a logo that reads a file of the server, or an address, once it is drawn here ----------
$reads = ['a file' => '<image href="file:///etc/passwd" width="9" height="9"/>', 'an address' => '<image width="9" xlink:href="https://example.com/x.png"/>', 'a path' => "<image href='/data/.env'/>", 'a filter' => '<filter><feImage href="file:///etc/hostname"/></filter>', 'another drawing' => '<use href="other.svg#x"/>'];
$through = array_keys(array_filter($reads, fn($x) => Theme::logo($uri('image/svg+xml', $svg($x))) !== null));
check('logo: one that names a file or an address is refused', $through === [], implode(', ', $through));
check('logo: one that holds its own picture, or reuses a part of itself, is not', Theme::logo($uri('image/svg+xml', $svg('<image href="data:image/png;base64,AAAA"/><path id="a" d="M0 0"/><use href="#a"/>'))) !== null);

// ---------- the installed app ----------
$pub = dirname(__DIR__, 2) . '/web/public';
$plain = web_app(test_dir('theme-out-plain'), ['TALIXIO_WEB_PASSWORD' => 'pw']); $raw = $plain('/manifest.json');
check('app: without a look, the manifest is the shipped one, byte for byte', $raw['_raw'] === file_get_contents("$pub/manifest.json") && str_contains($raw['_headers']['content-type'], 'manifest+json'));
check('app: ... the page keeps its icons, and there is no other', str_contains($plain('/')['_raw'], 'href="icon.svg"') && str_contains($plain('/')['_raw'], 'icons/apple-touch-icon.png') && $plain('/theme/icon/192')['_code'] === 404 && str_contains($plain('/sw.js')['_raw'], "icon: ROOT + 'icons/icon-192.png'"));
$firm = web_app(test_dir('theme-out-firm'), ['TALIXIO_WEB_PASSWORD' => 'pw', 'TALIXIO_TRADE' => 'lawyer', 'TALIXIO_THEME_ORG' => 'Cabinet Durand & Fils', 'TALIXIO_THEME_COLOR' => '#7a1f2b', 'TALIXIO_THEME_LOGO' => $uri('image/svg+xml', $square)]);
$m = $firm('/manifest.json');
check('app: installed, it carries the firm\'s name and colour', $m['name'] === 'Cabinet Durand & Fils' && $m['short_name'] === $m['name'] && $m['theme_color'] === '#7a1f2b' && $m['start_url'] === './?source=app#chat', $m['_raw']);
$bad = array_filter($m['icons'], function ($i) use ($firm) { $r = $firm('/' . $i['src']); return $r['_code'] !== 200 || $r['_headers']['content-type'] !== 'image/png' || !str_contains($r['_headers']['cache-control'], 'immutable'); });
check('app: its icons are the firm\'s, for the phone that asks without a session', count($m['icons']) === 4 && $bad === [] && array_unique(array_column($m['icons'], 'purpose')) !== ['any'], json_encode($bad));
$html = $firm('/')['_raw']; $sw = $firm('/sw.js')['_raw'];
check('app: the tab, the iPhone and the notifications have it too', !str_contains($html, 'icon.svg"') && preg_match('~rel="icon"[^>]*href="theme/icon/32\?~', $html) === 1 && preg_match('~rel="apple-touch-icon"[^>]*href="theme/icon/180\?~', $html) === 1 && str_contains($sw, "theme/icon/192?") && !str_contains($sw, "icon: ROOT + 'icons/"));
check('app: no size but those', $firm('/theme/icon/4000')['_code'] === 404);

// ---------- the emails ----------
$keep = []; foreach (['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_TRADE', 'TALIXIO_LANG', 'TALIXIO_THEME_COLOR', 'TALIXIO_THEME_LOGO', 'TALIXIO_THEME_ORG'] as $k) $keep[$k] = getenv($k);
$app = function (array $v = []) use ($keep, $dir): App { foreach ($keep as $k => $_) putenv(isset($v[$k]) ? "$k={$v[$k]}" : $k); putenv("TALIXIO_DATA_DIR=$dir/app"); putenv('TALIXIO_PROVIDER=echo'); return App::fromEnv(); };
$a = $app(); $was = MailTemplate::page('Hello', ['title' => 'T', 'app' => $a->cfg->name, 'base' => $a->shares()->baseUrl(), 'button' => I18n::t($a, 'Open {name}', ['name' => $a->cfg->name]), 'footer' => I18n::t($a, 'Sent by {name}, your assistant.', ['name' => $a->cfg->name])]);
check('mail: without a look, as before', $a->email()->html('Hello', ['title' => 'T']) === $was);
$a = $app(['TALIXIO_THEME_ORG' => 'Durand & Fils', 'TALIXIO_THEME_COLOR' => '#7a1f2b', 'TALIXIO_THEME_LOGO' => $uri('image/svg+xml', $wide)]); $h = $a->email()->html('Hello', ['title' => 'T', 'color' => '', 'url' => 'https://example.com']);
check('mail: the firm\'s logo, name and colour', str_contains($h, '<img src="data:image/png;base64,') && str_contains($h, 'Durand &amp; Fils') && str_contains($h, '#7a1f2b'));
check('mail: a space\'s own colour stays', str_contains($a->email()->html('Hello', ['color' => '#0b5394']), '#0b5394'));
check('mail: only a PNG written in the page is a logo', !str_contains(MailTemplate::page('x', ['logo' => 'https://example.com/spy.png']), 'spy.png'));
$raw = Smtp::build('a@example.com', 'b@example.com', 'S', 'Hello', '<1@x>', [], $h);
preg_match('/multipart\/related; type="text\/html"; boundary="(\w+)"/', $raw, $r); preg_match('/Content-ID: <([^>]+)>/', $raw, $cid);
$parts = explode('--' . ($r[1] ?? '?'), $raw); $body = quoted_printable_decode($parts[1] ?? ''); if (str_contains($parts[1] ?? '', 'base64')) $body = base64_decode(explode("\r\n\r\n", $parts[1], 2)[1]);
check('mail: the logo is attached and named, since mail apps do not show a data: address', count($parts) === 4 && str_starts_with($parts[3], '--') && isset($cid[1]) && str_contains($body, "src=\"cid:{$cid[1]}\"") && !str_contains($body, 'data:image'), substr($raw, 0, 900));
check('mail: ... whole', str_starts_with((string)base64_decode(explode("\r\n\r\n", $parts[2] ?? '', 2)[1] ?? ''), "\x89PNG"));
check('mail: one without a picture is written as before', !str_contains(Smtp::build('a@example.com', 'b@example.com', 'S', 'Hello', '<1@x>', [], $was), 'multipart/related'));
$look = Theme::mailLook($dir, ['name' => 'cabinet', 'color' => '', 'logo' => '']);
check('mail: the server\'s agent uses the same rule, from what it keeps of an assistant', $look === ['color' => Theme::THEMES['cabinet']['color'], 'logo' => ''] && Theme::mailLook($dir, []) === ['color' => '', 'logo' => '']);

// ---------- the server's sentences ----------
[$key, $said] = [array_key_first($w = array_filter(TradeWords::LAWYER, fn($s, $k) => str_contains($k, '{'), ARRAY_FILTER_USE_BOTH)), reset($w)];
preg_match_all('/\{(\w+)\}/', $key, $holes); $vars = array_fill_keys($holes[1], 'Durand'); $fill = fn(string $s) => preg_replace('/\{\w+\}/', 'Durand', $s);
$law = $app(['TALIXIO_TRADE' => 'lawyer', 'TALIXIO_LANG' => 'fr']);
check('words: the server says « affaire » to a lawyer', I18n::t($law, $key, $vars) === $fill($said[TradeWords::LANGS['fr']]), I18n::t($law, $key, $vars));
check('words: ... and « espace » to everyone else, visitors included', I18n::t($app(['TALIXIO_LANG' => 'fr']), $key, $vars) === I18n::tl('fr', $key, $vars) && I18n::tl('fr', $key, $vars) !== $fill($said[TradeWords::LANGS['fr']]));
check('words: a text the profession does not say another way is unchanged', Trade::word('lawyer', 'fr', 'Save') === null && Trade::word('', 'fr', $key) === null && I18n::t($law, 'Save') === I18n::tl('fr', 'Save'));

foreach ($keep as $k => $v) putenv($v === false ? $k : "$k=$v");
Env::set([]);
