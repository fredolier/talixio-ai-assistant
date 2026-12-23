<?php
declare(strict_types=1);
// 1.121.0 (B-1; PRD R160, R299): an objective launched from the chat or by voice (goal_start, approved first), followed with
// « où en est l'objectif X ? », its report read with « compte rendu de l'objectif X », without the model.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App, Tools, QuickAnswers};

$d = test_dir('talia-goal-status');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];

$app->agentHub(); // its tables
check('goal status: goal_start is a tool that acts and asks first', in_array('goal_start', Tools::EFFECTS, true) && $app->tools->needsApproval('goal_start'));
check('goal status: by voice it takes a touch (class B)', $app->voiceRules()->classOf('goal_start') === 'B');
check('goal status: the agent board tools still all there (moved to AgentTools)', !array_diff(['agents_list', 'agents_knowledge', 'agents_priorities', 'agent_answer', 'agent_start', 'agent_stop'], $app->tools->names()));
$r = $app->tools->run('goal_start', ['machine' => 'nowhere', 'folder' => '/x', 'title' => 'T', 'prompt' => 'p', 'checks' => 'make test']);
check('goal status: called by the model, it becomes an approval request (nothing starts)', str_contains($r, 'Waiting for the user\'s approval') && !$app->store->q('SELECT COUNT(*) FROM agent_goals')->fetchColumn(), $r);

foreach (["où en est l'objectif migration ?" => 'migration', 'Où en sont mes objectifs ?' => '', 'compte rendu de l’objectif « Site web »' => 'Site web', 'status of objective backup' => 'backup', 'où en est le projet' => null, 'statut ?' => null] as $said => $want)
    check("goal status: « $said »", QuickAnswers::parseGoalStatus($said) === $want, var_export(QuickAnswers::parseGoalStatus($said), true));

$reply = $app->agent()->chat('web', Agent::SPOKEN . ' où en sont mes objectifs ?');
check('goal status: none, it says so', str_contains($reply, 'No objective is running'), $reply);
$now = time();
$add = fn(string $title, string $cwd, string $state, int $runs, string $result = '', string $session = '') => $app->store->q("INSERT INTO agent_goals(machine, cwd, title, prompt, checks, state, runs, result, session, created, updated) VALUES('m', ?, ?, 'p', '', ?, ?, ?, ?, ?, ?)",
    [$cwd, $title, $state, $runs, $result, $session, $now - 600, $now - 120]);
$add('Migration de la base', '/home/dev/talixio-backup', 'checked', 3, json_encode([['ok' => true], ['ok' => false]]));
$app->agentHub();
$app->store->q("INSERT INTO agent_sessions(id, agent, machine, cwd, state, question, last_message, started, updated) VALUES('claude-code:s1','claude-code','m','/home/dev/site','ended','','**Report.** All 12 tests pass. The CI is green. Left: the DNS change, owned by you. Then a long paragraph of details nobody needs to hear while driving.', ?, ?)", [$now, $now]);
$add('Site web', '/home/dev/site', 'done', 5, json_encode([['ok' => true]]), 'claude-code:s1');
$reply = $app->agent()->chat('web', Agent::SPOKEN . " où en est l'objectif migration ?");
check('goal status: state, turns, checks, age, in one sentence', str_contains($reply, '« Migration de la base »') && str_contains($reply, 'turn 3 of 20') && str_contains($reply, '1 of 2 checks pass'), $reply);
$reply = $app->agent()->chat('web', Agent::SPOKEN . " compte rendu de l'objectif site web");
check('goal status: done, the start of its report is read', str_contains($reply, 'done') && str_contains($reply, 'All 12 tests pass. The CI is green.') && !str_contains($reply, 'nobody needs'), $reply);
$reply = $app->agent()->chat('telegram', "compte rendu de l'objectif site web");
check('goal status: from a chat app outside, no agent words unless the level allows', $app->privacy()->effective() === 'internal' || str_contains($reply, 'Open the app'), $reply);
$reply = $app->agent()->chat('web', 'où en sont mes objectifs ?');
check('goal status: all running, one line each (a done one is not running)', str_contains($reply, 'Migration de la base') && !str_contains($reply, 'Site web'), $reply);

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
