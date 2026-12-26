<?php
declare(strict_types=1);
// 1.281.0: asked for by the person's own sentence, without a model; the version that is coming may be one before the latest
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App, Privacy, TeamUpdateAsk};

foreach (['mets à jour la flotte' => 'update', 'Talia, mets la flotte à jour maintenant.' => 'update', 'Tu peux mettre à jour la flotte Talixio, stp ?' => 'update', 'lance la mise à jour de la flotte' => 'update',
    "mets à jour mon équipe d'agents" => 'update', 'update the fleet' => 'update', 'Y a-t-il une nouvelle version de la flotte ?' => 'look', "vérifie s'il y a une mise à jour de la flotte" => 'look', 'la flotte est-elle à jour ?' => 'look',
    'quelle est la version de la flotte ?' => 'look', "mets à jour l'équipe" => null, 'mets à jour la flotte et Debian' => null, 'mets à jour la note sur la flotte' => null, 'comment mettre à jour la flotte ?' => null,
    'ne mets pas à jour la flotte' => null, 'mets à jour le groupe web' => null, 'la flotte est à jour, publie la note' => null] as $said => $want)
    check("team update: « $said »", (TeamUpdateAsk::parse($said)['do'] ?? null) === $want, json_encode(TeamUpdateAsk::parse($said)));
check('team update: a version named is read', TeamUpdateAsk::parse('mets la flotte à jour en 0.77.0') === ['do' => 'update', 'version' => '0.77.0', 'anyway' => false]);

if (!function_exists('openssl_pkey_new')) { echo "  (team update: no openssl extension, the rest skipped)\n"; return; }
$d = test_dir('team-update');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_TEAM_URL', 'TALIXIO_TEAM_TOKEN', 'TALIXIO_TEAM_FINGERPRINT'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
[$port, $fp, $log] = team_master($d);
$lastReq = function () use ($log) { $l = array_values(array_filter(explode("\n", (string)@file_get_contents($log)))); return json_decode(end($l) ?: '[]', true) + ['method' => '', 'path' => '']; };
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv("TALIXIO_TEAM_URL=https://127.0.0.1:$port"); putenv('TALIXIO_TEAM_TOKEN=txa_scoped'); putenv("TALIXIO_TEAM_FINGERPRINT=$fp");
$app = App::fromEnv(); $app->cfg->notify = [];
$state = fn(array $more) => file_put_contents("$log.update", json_encode($more + ['version' => '0.79.0', 'mode' => 'button', 'available' => '0.80.0', 'can_check' => true, 'last' => null]));
$say = fn(string $t, string $channel = 'web') => $app->agent()->chat($channel, $t);
$state(['mode' => 'auto', 'available' => '0.81.0', 'planned' => '0.80.0', 'planned_at' => 1766700000000]);
$r = $say('la flotte est-elle à jour ?');
check('team update: asked about, the version out and the one that is coming, nothing sent', str_contains($r, 'Version 0.81.0 is out') && str_contains($r, 'Version 0.80.0 installs itself') && $lastReq()['path'] !== '/api/update/check', $r);
check('team update: the notice names the version that is coming', $app->team()->noticeUpdate()
    && $app->store->q('SELECT title FROM notifications ORDER BY id DESC LIMIT 1')->fetchColumn() === 'Your agent team will move to version 0.80.0');
$r = $say('mets la flotte à jour en 0.80.0');
check('team update: another version than the latest is not asked for', str_contains($r, 'Only the latest') && $lastReq()['method'] === 'GET', $r);
$state([]);
$say('mets à jour la flotte', 'email'); $say('mets à jour la flotte', 'schedule');
check('team update: an e-mail or a routine asks for nothing', $lastReq()['method'] !== 'POST' || $lastReq()['path'] !== '/api/update', json_encode($lastReq()));
$r = $say(Agent::SPOKEN . ' Mets à jour la flotte');
check('team update: asked for at once, with nothing but the request', str_contains($r, 'move to version 0.80.0') && $lastReq()['path'] === '/api/update' && $lastReq()['method'] === 'POST' && in_array($lastReq()['body'], ['[]', '{}'], true)
    && !$app->approvals()->pending(), $r . json_encode($lastReq()));
check('team update: not over yet, nothing is said', !$app->team()->noticeUpdate());
foreach (['busy' => 'was not updated', 'failed' => 'did not go through', 'updated' => 'is now on version 0.80.0'] as $how => $title) {
    $app->team()->followUpdate();
    $state(['last' => ['state' => $how, 'from' => '0.79.0', 'to' => '0.80.0', 'at' => (time() + 1) * 1000, 'detail' => '']]);
    check("team update: how it went is told once ($how)", $app->team()->noticeUpdate() && !$app->team()->noticeUpdate()
        && str_contains((string)$app->store->q('SELECT title FROM notifications ORDER BY id DESC LIMIT 1')->fetchColumn(), $title));
}
$held = ['last' => ['state' => 'held', 'from' => '0.79.0', 'to' => '0.80.0', 'at' => 1, 'detail' => '']];
$state($held); $r = $say('mets à jour la flotte');
check('team update: a version the person set aside is not asked for without saying so', str_contains($r, 'set version 0.80.0 aside') && $lastReq()['method'] === 'GET', $r);
$r = $say('mets à jour la flotte quand même');
check('team update: … but it is when they say so', !str_contains($r, 'aside') && $lastReq()['method'] === 'POST' && $lastReq()['path'] === '/api/update', $r); // the stand-in master takes one request only
$state(['asked' => true]);
check('team update: already under way', str_contains($say('mets à jour la flotte'), 'under way') && $lastReq()['method'] === 'GET');
$state(['available' => '']);
check('team update: nothing newer known, its machine looks again', str_contains($say('mets à jour la flotte'), 'looking again') && $lastReq()['path'] === '/api/update/check');
$state(['mode' => 'off']);
check('team update: off on its machine, said', str_contains($say('mets à jour la flotte'), 'fleet-auto'));
// 1.283.0: the buttons of the notification that announces a version
$ask = new TeamUpdateAsk($app);
$buttons = TeamUpdateAsk::buttons($app, '0.80.0');
check('team update: the notification has two buttons that name the version', array_column($buttons, 'id') === ['install', 'stop'] && $buttons[1]['body'] === ['do' => 'stop', 'version' => '0.80.0'], json_encode($buttons));
$coming = ['mode' => 'auto', 'planned' => '0.80.0', 'planned_at' => 1766700000000];
$state($coming); $r = $ask->pressed('stop', '0.80.0');
check('team update: « do not install it » stops the version it names', str_contains($r, 'Stopped') && $lastReq()['path'] === '/api/update/hold', $r);
$state(['planned' => '0.81.0'] + $coming); $r = $ask->pressed('stop', '0.80.0');
check('team update: … and no other one', str_contains($r, 'no longer') && $lastReq()['method'] === 'GET', $r);
$state([]); $r = $ask->pressed('stop', '0.80.0');
check('team update: … nor when nothing is coming', str_contains($r, 'no longer') && $lastReq()['method'] === 'GET', $r);
$state(['available' => '0.81.0'] + $coming); $r = $ask->pressed('install', '0.80.0');
check('team update: « install now » never installs another version than the one it names', str_contains($r, 'Only the latest') && $lastReq()['method'] === 'GET', $r);
$state($coming); $r = $ask->pressed('install', '0.80.0');
check('team update: « install now » asks for it', $lastReq()['path'] === '/api/update' && $lastReq()['method'] === 'POST', $r); // refused by the stand-in master: it takes one request only
foreach ([['erase', '0.80.0'], ['install', '']] as [$do, $v]) {
    try { $ask->pressed($do, $v); $refused = false; } catch (\InvalidArgumentException) { $refused = true; }
    check("team update: an answer that is not one of the buttons is refused (« $do », « $v »)", $refused);
}
$state($coming); $app->team()->update();
Privacy::$untrusted = true;
$state([]); $say('mets à jour la flotte');
check('team update: other people\'s words at hand, nothing is asked for', $lastReq()['method'] === 'GET' || $lastReq()['path'] !== '/api/update');
Privacy::$untrusted = false;
@unlink("$log.update");
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
