<?php
declare(strict_types=1);
// 1.120.0 (B-2; PRD R105): stop one objective by name, by voice or typed: « arrête l'objectif migration ». The objective and
// its agent stop (it can be resumed from Pilotage); several matches or none are said, nothing is stopped then.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App, QuickAnswers};

$d = test_dir('talia-goal-stop');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$hub = $app->agentHub();

foreach (["arrête l'objectif migration" => 'migration', 'Talia, stop objective backup.' => 'backup', 'coupe l’objectif « Site web »' => 'Site web', 'arrete le objectif du site' => 'site', 'stop' => null, "arrête de m'envoyer l'objectif" => null] as $said => $want)
    check("goal stop: « $said »", QuickAnswers::parseStopGoal($said) === $want, var_export(QuickAnswers::parseStopGoal($said), true));

$reply = $app->agent()->chat('web', Agent::SPOKEN . " arrête l'objectif migration");
check('goal stop: none running, it says so', str_contains($reply, 'No objective is running'), $reply);

$add = fn(string $title, string $cwd, string $state) => $app->store->q("INSERT INTO agent_goals(machine, cwd, title, prompt, checks, state, created, updated) VALUES('m', ?, ?, 'p', '', ?, ?, ?)", [$cwd, $title, $state, time(), time()]);
$add('Migration de la base', '/home/dev/talixio-backup', 'working');
$add('Mise à jour du site', '/home/dev/site', 'needs_you');
$add('Mise à jour des paquets', '/home/dev/talixio-debian', 'paused');
$add('Ancienne migration', '/home/dev/old', 'done');
$state = fn(string $t) => $app->store->q('SELECT state FROM agent_goals WHERE title = ?', [$t])->fetchColumn();

$reply = $app->agent()->chat('web', Agent::SPOKEN . ' arrête l\'objectif mise à jour');
check('goal stop: two match, it asks which and stops nothing', str_contains($reply, 'Several objectives') && $state('Mise à jour du site') === 'needs_you' && $state('Mise à jour des paquets') === 'paused', $reply);
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' arrête l\'objectif migration');
check('goal stop: one matches (a finished one is not counted): it is stopped', $state('Migration de la base') === 'stopped' && $state('Ancienne migration') === 'done' && str_contains($reply, 'Migration de la base'), $reply);
$reply = $app->agent()->chat('telegram', 'stop objective debian');
check('goal stop: by the project too, typed, from a chat app', $state('Mise à jour des paquets') === 'stopped', $reply);
$reply = $app->agent()->chat('web', "arrête l'objectif conférence");
check('goal stop: no match lists what runs', str_contains($reply, 'No running objective matches') && str_contains($reply, 'Mise à jour du site'), $reply);

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
