<?php
declare(strict_types=1);
// 1.91.1: a space's colour goes into style attributes of the page (style="background:…"): only #rrggbb ever leaves the
// server, even for a value stored before the check or by another way (a copy, a hand edit), so no other CSS rule can
// ride in it. An edit that gives no colour keeps the space's own.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Spaces};

$d = test_dir('space-color');
$keep = [];
foreach (['TALIXIO_DATA_DIR' => $d, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none'] as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$app = App::fromEnv();
$sp = $app->spaces();
$a = $sp->save(['name' => 'Maison', 'color' => '#2563EB']);
check('space colour: a valid colour is kept, in lower case', $a['color'] === '#2563eb', $a['color']);
$b = $sp->save(['name' => 'Bureau', 'color' => 'red;background-image:url(https://evil.example/x)']);
check('space colour: anything else is refused when saved', preg_match('/^#[0-9a-f]{6}$/', $b['color']) === 1, $b['color']);
$e = $sp->save(['name' => 'Maison', 'instructions' => 'Les courses'], (int)$a['id']);
check('space colour: an edit without a colour keeps the space\'s own', $e['color'] === '#2563eb', $e['color']);

$bad = '#000;background-image:url(https://evil.example/x)';
$app->store->q('UPDATE spaces SET color = ? WHERE id = ?', [$bad, $a['id']]); // stored before the check, or by hand
$ok = fn(array $s) => preg_match('/^#[0-9a-f]{6}$/', (string)$s['color']) === 1;
check('space colour: get() gives only #rrggbb', $ok($sp->get((int)$a['id'])), (string)$sp->get((int)$a['id'])['color']);
check('space colour: find() too', $ok($sp->find('Maison')), (string)$sp->find('Maison')['color']);
$row = array_values(array_filter($sp->all(true), fn($s) => $s['id'] === (int)$a['id']))[0];
check('space colour: all() too', $ok($row), (string)$row['color']);
check('space colour: General keeps no colour', $sp->get(0)['color'] === '' && $sp->all()[0]['color'] === '');
$web = web_app($d, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$web('/api/login', ['password' => 'a-long-password-123']);
$r = $web('/api/spaces');
check('space colour: the page never receives the stored value', !str_contains($r['_raw'], 'evil.example') && isset($r['spaces']), $r['_raw']);
$r = $web('/api/privacy');
check('space colour: nor the Privacy page', !str_contains($r['_raw'] ?? '', 'evil.example'), substr($r['_raw'] ?? '', 0, 300));

// the page escapes it as well wherever it is written into a style attribute
$js = (string)file_get_contents(dirname(__DIR__, 2) . '/web/public/app.js');
preg_match_all('/style="[^"]*\$\{(?!esc\()[^}]*color[^}]*\}/', $js, $m);
check('space colour: app.js escapes every colour put in a style attribute', $m[0] === [], implode("\n", $m[0]));

foreach ($keep as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
