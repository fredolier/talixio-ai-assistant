<?php
declare(strict_types=1);
// 1.306.0: « ajoute web1 à la sauvegarde »: the sentence, the machine, what is said aloud, one « oui », then the proof of the first copy.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, BackupProtect, MachineName, Tools};

// ---------- the sentence ----------
$parsed = fn(string $s) => BackupProtect::parse($s)['machine'] ?? null;
foreach (['Tiens, ajoute talixio-dolibarr à la sauvegarde.' => 'talixio-dolibarr', 'ajoute ta Lexio Tolibar à la sauvegarde' => 'ta lexio tolibar', 'Talia, tu peux ajouter le serveur web1 aux sauvegardes ?' => 'web1',
    'mets web1 dans les sauvegardes' => 'web1', 'rajoute la machine web1 à la sauvegarde s\'il te plaît' => 'web1', 'protège la machine web1' => 'web1', 'sauvegarde le serveur web1' => 'web1',
    'add web1 to the backups' => 'web1', 'Can you back up the server web1?' => 'web1'] as $said => $machine) check("backup-protect: « $said » is heard", $parsed($said) === $machine, json_encode($parsed($said)));
check('backup-protect: a fleet may be named', BackupProtect::parse('ajoute web1 à la sauvegarde du parc client-a') === ['machine' => 'web1', 'fleet' => 'client-a']);
foreach (['ajoute ce fichier à la sauvegarde', 'ajoute le dossier Clients à la sauvegarde', 'ajoute la note du jour aux sauvegardes', 'sauvegarde ce document', 'sauvegarde web1', 'protège mes données', 'ajoute tout à la sauvegarde',
    'où en est la sauvegarde', 'ajoute web1 à la liste', 'supprime web1 de la sauvegarde', 'add this file to the backups'] as $other) check("backup-protect: « $other » is not one", $parsed($other) === null, json_encode($parsed($other)));

// ---------- the machine ----------
$names = ['talixio-dolibarr-109', 'talixio-admin', 'talixio-code', 'web1', 'web2', 'nextcloud-103'];
foreach (['ta lexio tolibar' => ['talixio-dolibarr-109'], 'dolibarr' => ['talixio-dolibarr-109'], 'talixio-dolibarr-109' => ['talixio-dolibarr-109'], 'next cloud' => ['nextcloud-103'], 'Web 1' => ['web1'],
    'web3' => [], 'imprimante' => [], '…' => []] as $said => $found) check("machine names: « $said »", MachineName::closest($said, $names) === $found, json_encode(MachineName::closest($said, $names)));
check('machine names: two as close: both are given, none is chosen', MachineName::closest('web', $names) === ['web1', 'web2'], json_encode(MachineName::closest('web', $names)));
check('machine names: three at most', count(MachineName::closest('node', ['node1', 'node2', 'node3', 'node4'])) === 3);

// ---------- with talixio-cli ----------
$d = test_dir('backup-protect');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_INFRA_URL', 'TALIXIO_INFRA_TOKEN', 'TALIXIO_INFRA_CLI_URL', 'TALIXIO_INFRA_CLI_TOKEN', 'TALIXIO_AUTO_APPROVE'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
foreach ($keys as $k) putenv($k);
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = []; $app->cfg->timezone = 'Europe/Paris';
$ask = fn(string $s, string $channel = 'web') => $app->agent()->chat($channel, $s);
$approvals = fn() => (int)$app->store->q('SELECT COUNT(*) FROM approvals')->fetchColumn();
$notice = fn() => $app->store->q('SELECT title, body FROM notifications ORDER BY id DESC LIMIT 1')->fetch(\PDO::FETCH_ASSOC) ?: ['title' => '', 'body' => ''];

$r = $ask('ajoute web1 à la sauvegarde');
check('backup-protect: without machines connected the sentence is the model\'s', !str_contains($r, 'operator token') && $approvals() === 0, $r);

$port = free_port();
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/../fakes/infra.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
wait_port($port);
$log = sys_get_temp_dir() . "/talixio-fake-cli-$port.log";
$app->cfg->infraUrl = "http://127.0.0.1:$port"; $app->cfg->infraToken = 'reader-token-0123456789';
$r = $ask('ajoute web1 à la sauvegarde');
check('backup-protect: machines read only: it says what to connect', str_contains($r, 'Actions on the machines are not connected'), $r);
$app->cfg->infraCliUrl = "http://127.0.0.1:$port"; $app->cfg->infraCliToken = 'operator-token-0123456789';

$ready = ['reachable' => true, 'changes' => ['install talixio-agent 1.0.0-1', 'add it to the backup server backup1', 'start the first backup now'],
    'protection' => ['known' => false, 'server' => 'backup1', 'bytes' => 2_430_000_000, 'folders' => ['/etc', '/srv'], 'databases' => ['shop', '/var/lib/app/app.db', 'erp_mariadb/erp'],
        'uncovered' => ['PostgreSQL: its files are saved as they are', 'the database in the Docker container old-db: saved as it is'], 'no_database' => false, 'schedule' => ['kind' => 'daily', 'at' => '02:30']]];
$off = fn(string $why) => ['reachable' => false, 'changes' => [], 'error' => $why];
$world = ['hosts' => ['talixio-web1' => $ready, 'talixio-dolibarr-109' => $off('talixio-dolibarr-109 does not answer: timed out'), 'far1' => $off('far1 does not reach the backup server at https://b:8444: its address is to be let in'),
        'safe1' => $off('safe1 takes signed changes only: from the console'), 'bare1' => $off('talixio-backup-agent is not in the apt repositories of bare1'), 'late1' => $off('adding a machine is not set up here: backup.grants takes'),
        'odd1' => $off('odd1 has no room for the copies of its databases'), 'known1' => ['reachable' => true, 'changes' => [], 'protection' => ['known' => true]]],
    'outcome' => ['outcome' => 'done', 'detail' => 'enrolled; its first backup is running', 'first_run' => 'jr_1']];
$set = function (array $more = []) use (&$world, $log) { $world = $more + $world; file_put_contents("$log.protect", json_encode($world)); };
$set();

$before = $approvals();
foreach (['ajoute talixio dolibar à la sauvegarde' => 'talixio-dolibarr-109 does not answer: it is off', 'ajoute far1 à la sauvegarde' => 'far1 does not reach the backup server: its address has to be let in there first, and that is yours to agree to.',
    'ajoute safe1 à la sauvegarde' => 'safe1 only takes changes signed', 'ajoute bare1 à la sauvegarde' => 'does not have Talixio\'s packages', 'ajoute late1 à la sauvegarde' => 'the backup server has to allow it first',
    'ajoute odd1 à la sauvegarde' => 'odd1 was not added to the backups: odd1 has no room', 'ajoute known1 à la sauvegarde' => 'known1 is already in the backups.', 'ajoute imprimante à la sauvegarde' => 'I know no machine named « imprimante »',
    'ajoute web1 à la sauvegarde du parc nulle-part' => 'Actions on the machines are not connected'] as $said => $why) {
    $r = $ask($said);
    check("backup-protect: « $said »: says why, and asks nothing", str_contains($r, $why) && !str_contains($r, 'oui'), $r);
}
check('backup-protect: none of them made a request', $approvals() === $before);

$r = $app->backupProtect()->spoken(['machine' => 'web1', 'fleet' => ''], false);
check('backup-protect: where machines may not be named, nothing is looked up', $r === 'This conversation may not name machines: ask me in the app.', $r);

// ---------- one « oui » ----------
@unlink($log);
$app->channel = 'voice';
$r = $ask('Tiens, ajoute talixio web un à la sauvegarde', 'voice');
$r = $ask('Tiens, ajoute talixio web1 à la sauvegarde', 'voice');
check('backup-protect: the machine, the size, the hour here, what is whole and what is not', str_starts_with($r, 'I found talixio-web1. To save: 2.4 GB, every night at ')
    && preg_match('/every night at [34]:30\./', $r) && str_contains($r, 'Databases copied whole: shop, app.db, erp.') && str_contains($r, 'Careful, NOT copied whole: PostgreSQL, the database in the Docker container old-db.')
    && str_contains($r, 'Nothing is changed yet. Say « oui » to add it (request #'), $r);
$id = preg_match('/request #(\d+)/', $r, $m) ? (int)$m[1] : 0;
check('backup-protect: nothing ran before the « oui »', !str_contains((string)file_get_contents($log), '/execute'));
$sum = (string)($app->approvals()->get($id)['summary'] ?? '');
check('backup-protect: what is approved says the machine and what is not copied whole', str_starts_with($sum, 'Add talixio-web1 to the backups') && str_contains($sum, 'NOT copied whole: PostgreSQL'), $sum);
$app->cfg->autoApprove = ['infra_execute'];
check('backup-protect (security): no setting lets it run without the « oui »', $app->tools->needsApproval('infra_execute'));
$app->cfg->autoApprove = [];
$app->approvals()->decide($id, true, 'voice');
$told = (string)$app->store->q("SELECT result FROM approvals WHERE id=?", [$id])->fetchColumn();
check('backup-protect: carried out once, with its code, and the first copy is announced', str_contains((string)file_get_contents($log), '/execute {"confirm":"c0ffee12"}')
    && str_contains($told, 'talixio-web1 is in the backups. Its first copy is under way'), $told);

// ---------- the proof ----------
$now = time();
$p = $app->backupProtect();
$row = fn(array $run, string $host = 'talixio-web1') => ['machines' => [['host' => 'other', 'last_run' => ['id' => 'jr_9', 'status' => 'success', 'started_at' => $now + 5, 'error' => null]], ['host' => $host, 'last_run' => $run + ['id' => 'jr_1', 'started_at' => $now, 'error' => null]]]];
$n = $notice();
check('first copy: the backups cannot be read: nothing is told yet', $p->follow($now + 60) === 0 && $notice() === $n);
$set(['overview' => $row(['status' => 'running'])]);
check('first copy: still running: nothing is told yet', $p->follow($now + 60) === 0 && $notice() === $n);
$set(['overview' => $row(['status' => 'success', 'id' => 'jr_0', 'started_at' => $now - 9999])]);
check('first copy: an older success is not taken for this one', $p->follow($now + 60) === 0 && $notice() === $n);
$set(['overview' => $row(['status' => 'success'])]);
check('first copy: its success is told', $p->follow($now + 120) === 1 && str_contains($notice()['body'], 'talixio-web1: its first copy succeeded'), json_encode($notice()));
$n = $app->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn();
check('first copy: told once', $p->follow($now + 180) === 0 && $app->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn() === $n);

$start = fn() => $p->carriedOut(['talixio-web1' => ['outcome' => 'done', 'first_run' => null]], 'main');
$start(); $set(['overview' => $row(['status' => 'failed', 'id' => 'jr_2', 'started_at' => $now + 60, 'error' => 'disk full'])]);
check('first copy: a failure is told as « NOT saved », with why', $p->follow($now + 120) === 1 && str_contains($notice()['body'], 'talixio-web1 is NOT saved: its first copy failed: disk full'), json_encode($notice()));
$start(); $set(['overview' => $row(['status' => 'partial', 'id' => 'jr_3', 'started_at' => $now + 60])]);
check('first copy: an incomplete one is not called a success', $p->follow($now + 120) === 1 && $notice()['title'] === 'First backup incomplete', json_encode($notice()));
$start(); $set(['overview' => ['machines' => []]]);
check('first copy: after a day without an end, it says so and stops', $p->follow($now + 86000) === 0 && $p->follow($now + 86500) === 1 && $notice()['title'] === 'First backup not confirmed' && $p->follow($now + 86600) === 0);

$r = $p->carriedOut(['talixio-web1' => ['outcome' => 'failed', 'detail' => 'talixio-web1 is NOT saved yet: the agent could not be installed']], 'main');
check('backup-protect: a failure never says « in the backups », and nothing is followed', $r === 'talixio-web1 is NOT saved yet: the agent could not be installed' && $p->follow($now + 90000) === 0, $r);
check('backup-protect: an empty answer is an error', str_starts_with($p->carriedOut([], 'main'), 'error:'));

// ---------- the model's way ----------
$r = $app->tools->run('infra_plan', ['action' => 'backup-protect', 'host' => 'far1']);
check('infra_plan: a machine left out says why', str_contains($r, '- far1: left out: far1 does not reach the backup server') && str_contains($r, 'Nothing to carry out'), $r);
$r = $app->tools->run('infra_plan', ['action' => 'backup-protect', 'host' => 'talixio-web1']);
check('infra_plan: backup-protect is offered to the model, and only simulates', str_contains($r, 'call infra_execute with plan') && in_array('infra_plan', Tools::READS, true), $r);

// ---------- other fleets, other hours, French ----------
$app->cfg->infraFleet = 'home'; $app->cfg->infraFleets = ['client-a' => ['url' => '', 'token' => '', 'alert_secret' => '', 'cli_url' => "http://127.0.0.1:$port", 'cli_token' => 'operator-token-0123456789']];
$r = $ask('ajoute talixio-web1 aux sauvegardes');
check('fleets: a machine two fleets have: asks which', str_contains($r, 'talixio-web1 is in several fleets: home, client-a.'), $r);
$r = $ask('ajoute talixio-web1 aux sauvegardes du parc client-a');
check('fleets: the fleet named is the one', str_contains($r, 'I found talixio-web1.'), $r);
$app->cfg->infraFleets = [];
$world['hosts']['small1'] = ['reachable' => true, 'changes' => ['x'], 'protection' => ['bytes' => 85_000_000, 'no_database' => true, 'uncovered' => ['MariaDB: it does not answer', 'the SQLite database "a b": its name cannot be used here', 'the MariaDB databases: there are 90, more than 50', 'something new']]];
$world['hosts']['small2'] = $world['hosts']['small1'];
$set();
$r = $ask('ajoute small1 aux sauvegardes');
check('backup-protect: no hour known, no database found, and words it does not know are given as they are', str_contains($r, 'To save: 85 MB, at the backup server\'s own times.') && str_contains($r, 'I found no database on it')
    && str_contains($r, 'MariaDB, which does not answer, the database a b, 90 databases, too many to be chosen alone, something new.'), $r);
$r = $ask('ajoute small aux sauvegardes');
check('backup-protect: two machines as close: asks which', str_contains($r, 'Which machine: small1, small2?'), $r);
$app->cfg->lang = 'fr';
$r = $ask('ajoute talixio-web1 à la sauvegarde');
check('backup-protect: in French, as it is read aloud', str_starts_with($r, 'J\'ai trouvé talixio-web1. À sauvegarder : 2,4 Go, chaque nuit à ') && str_contains($r, 'n\'est PAS copié entier : PostgreSQL, la base du conteneur Docker old-db.'), $r);
$app->cfg->infraCliToken = 'refused-token';
$r = $ask('ajoute web1 à la sauvegarde');
check('backup-protect: a refused token is said, nothing asked', str_contains($r, 'talixio-cli'), $r);

proc_terminate($proc);
@unlink($log); @unlink("$log.protect");
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
