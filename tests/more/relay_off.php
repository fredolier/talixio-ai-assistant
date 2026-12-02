<?php
declare(strict_types=1);
// 1.45.0: the cloud relay (the fleet orchestrator, docs/design/relay-retirement.md) is switched off: the fleet_* tools,
// the relay triage and its panels go. 1.68.1 removed the one-time import of its data and its 410 routes (assess_c.php).
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Tools};

$d = test_dir('relay_off');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];

// the tools and the triage
$T = $app->tools->forAnswer();
$names = $T->names();
check('relay off: no fleet_* tool is left', !array_filter($names, fn($n) => str_starts_with($n, 'fleet_')), implode(',', array_filter($names, fn($n) => str_starts_with($n, 'fleet_'))));
check('relay off: the local code sessions stay (conductor_dispatch)', in_array('conductor_dispatch', $names, true));
check('relay off: no fleet_* name is left in the tool lists', !array_filter(array_merge(Tools::READS, Tools::EFFECTS), fn($n) => str_starts_with($n, 'fleet_')));
check('relay off: the relay triage is gone', !method_exists(\Talixio\Pilot::class, 'triagePrompt') && !method_exists(\Talixio\Pilot::class, 'decide'));

// the routes (1.68.1: the 410 tombstones are gone too; an old orchestrator's call is an unknown route, assess_c.php)
$dw = "$d/w"; @mkdir($dw, 0777, true);
$web = web_app($dw, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
check('web: signing in works', ($web('/api/login', ['password' => 'a-long-password-123'])['ok'] ?? false) === true);
foreach (['/api/conductor', '/api/conductor/setup'] as $path) {
    $r = $web($path, $path === '/api/conductor' ? null : []);
    check("relay off: the cockpit route $path is gone", $r['_code'] === 404, $r['_code'] . ' ' . mb_substr($r['_raw'], 0, 200));
}
check('relay off: /api/status no longer reports the relay\'s unread count', !array_key_exists('fleet_unread', $web('/api/status')));

foreach ($saved as $kk => $v) putenv($v === false ? $kk : "$kk=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
