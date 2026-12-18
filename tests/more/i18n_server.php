<?php
declare(strict_types=1);
// 1.128.1: the server's sentences that the screen shows and Talia says as they are (the answers without the model) follow
// the interface language from its French dictionary too, not only from the server's own short list.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, I18n};

$d = test_dir('i18n-server');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];

$en = 'Nothing waits for you.';
check('i18n server: English stays English', I18n::tl('en', $en) === $en);
$fr = I18n::tl('fr', $en);
check('i18n server: a Talia sentence comes in French from the interface dictionary', $fr !== $en && $fr !== '' && !str_contains($fr, 'Nothing'), $fr);
$w = I18n::tl('fr', 'Waiting for you: {list}.', ['list' => 'XYZ']);
check('i18n server: its placeholders are filled', str_contains($w, 'XYZ') && !str_contains($w, '{list}') && !str_contains($w, 'Waiting for you'), $w);
check('i18n server: the server\'s own list still wins', I18n::tl('fr', 'Cancelled: {what}', ['what' => 'envoi']) === 'Annulé : envoi');
check('i18n server: an unknown sentence stays as it is', I18n::tl('fr', 'Something nobody wrote') === 'Something nobody wrote');
$app->cfg->lang = 'fr';
$said = $app->agent()->chat('web', "qu'est-ce qui m'attend ?");
check('i18n server: « qu\'est-ce qui m\'attend ? » is answered in French with a French interface', $said === $fr, $said);
$app->cfg->lang = 'auto';

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
