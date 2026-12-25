<?php
declare(strict_types=1);
// 1.224.0 (lot 4 of docs/design/talia/presence.md): « For you », one list on Talia's screen: the requests to approve (as
// decision cards), the agent sessions that need you, the gestures only you make, the oldest first (GET /api/talia/todo).
require_once __DIR__ . '/../helpers.php';
use Talixio\App;

$d = test_dir('talia-todo');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = []; $app->agentHub(); $app->taliaQuestions();

check('talia todo: nothing waits, an empty list', $app->taliaTodo() === []);
$now = time();
$app->store->q('INSERT INTO agent_sessions(id, agent, machine, cwd, state, question, last_message, started, updated, seen, seq) VALUES(?,?,?,?,?,?,?,?,?,0,1)',
    ['claude-code:q', 'claude-code', 'talixio', '/home/dev/agriswap', 'waiting', '', "Le champ ?\n\nA) Garder\nB) Retirer", $now - 900, $now - 600]);
$g = $app->gestures()->prepare(['kind' => 'merge', 'title' => 'Fusionner la PR 12', 'command' => 'gh pr merge 12'], 'test');
$app->store->q('UPDATE gestures SET created = ? WHERE id = ?', [$now - 300, (int)$g['id']]);
$app->approvals()->request('send_email', ['to' => 'paul@example.com', 'subject' => 'Devis'], "Send an email to paul@example.com: Devis\nBonjour Paul.");
$items = $app->taliaTodo();
check('talia todo: the three kinds in one list, the oldest first', array_column($items, 'kind') === ['question', 'gesture', 'approval'], json_encode(array_column($items, 'kind')));
check('talia todo: a request comes as its decision card (how to say yes, what, what leaves)', ($items[2]['approval']['what'] ?? '') === 'Send an email to paul@example.com: Devis'
    && in_array($items[2]['approval']['how'] ?? '', ['a', 'b', 'c'], true) && str_contains($items[2]['approval']['detail'] ?? '', 'Bonjour Paul'), json_encode($items[2]));
check('talia todo: a question comes with its project, what to say and its options', ($items[0]['question']['project'] ?? '') === 'agriswap' && count($items[0]['question']['options'] ?? []) === 2, json_encode($items[0]));
check('talia todo: the question alone too, for a screen that shows its options as buttons', ($items[0]['question']['ask'] ?? '') === 'Le champ ?', json_encode($items[0]));
check('talia todo: a gesture comes with its command (shown, never run)', ($items[1]['gesture']['command'] ?? '') === 'gh pr merge 12', json_encode($items[1]));
check('talia todo: the list only reads (nothing approved, nothing sent)', $app->approvals()->pending() !== [] && !$app->store->q('SELECT COUNT(*) FROM agent_commands')->fetchColumn());

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
