<?php
declare(strict_types=1);
// 1.299.0 (Talia by the headset): what is said to a phone behind its lock screen is answered, and decides or changes nothing;
// each sentence is said locked, then unlocked, where it acts.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App};

$d = test_dir('talia-locked');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_TEAM_URL', 'TALIXIO_TEAM_TOKEN', 'TALIXIO_TEAM_FINGERPRINT'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$team = function_exists('openssl_pkey_new');
if ($team) { [$port, $fp, $log] = team_master($d); putenv("TALIXIO_TEAM_URL=https://127.0.0.1:$port"); putenv('TALIXIO_TEAM_TOKEN=txa_scoped'); putenv("TALIXIO_TEAM_FINGERPRINT=$fp"); }
$app = App::fromEnv(); $app->cfg->notify = []; $app->agentHub();
$say = function (string $t, bool $locked) use ($app): string {
    $app->locked = $locked;
    try { return $app->agent()->chat('web', Agent::SPOKEN . " $t"); } finally { $app->locked = false; }
};
/** Said locked: the refusal, and $done stays false; said unlocked: it is done. */
$both = function (string $name, string $said, callable $done) use ($say): void {
    $r = $say($said, true);
    check("talia locked: $name, nothing is done and it says why", !$done() && str_contains($r, 'Unlock the phone'), $r);
    $r = $say($said, false);
    check("talia locked: $name, done once unlocked", $done(), $r);
};
$ask = function () use ($app): int {
    $app->channel = 'web'; $app->approvals()->request('kb_save_note', ['name' => 'n.md', 'folder' => '/Notes', 'content' => 'n'], 'Save a note'); $app->channel = '';
    $id = (int)$app->store->q('SELECT MAX(id) FROM approvals')->fetchColumn();
    $app->approvals()->readBack($id, 'web');
    return $id;
};
$pending = fn(int $id): bool => $app->approvals()->get($id)['status'] === 'pending';

$id = $ask(); $both('« oui » to a request', 'oui', fn() => !$pending($id));
$id = $ask(); $both('« non » to a request', 'non', fn() => !$pending($id));
$id = $ask(); $both('« oui, mais »', 'oui, mais appelle-la autrement', fn() => !$pending($id));
$both('the night mandate', 'mandat de nuit : avance sur la migration', fn() => $app->pilot()->night() !== []);
$both('a figure to keep', 'impressions LinkedIn : 4 200', fn() => str_contains($app->visibility()->text(), '4'));
$now = time();
$app->store->q('INSERT INTO agent_sessions(id, agent, machine, cwd, state, question, last_message, started, updated, seen, seq) VALUES(?,?,?,?,?,?,?,?,?,0,1)',
    ['claude-code:q', 'claude-code', 'pc', '/home/dev/demo', 'waiting', '', "Le champ ?\n\nA) Garder\nB) Retirer", $now - 120, $now - 60]);
$r = $say('lis-moi la question', true);
check('talia locked: reading stays allowed', str_contains($r, 'Garder'), $r);
$both('an answer to a session', 'retirer', fn() => (bool)$app->store->q("SELECT 1 FROM agent_commands WHERE session = 'claude-code:q'")->fetchColumn());

// 1.301.0: an agent named in the sentence, even when what it asks was read before
$app->store->q('INSERT INTO agent_sessions(id, agent, machine, cwd, state, question, last_message, started, updated, seen, seq) VALUES(?,?,?,?,?,?,?,?,?,0,1)',
    ['claude-code:named', 'claude-code', 'pc', '/home/dev/billing', 'waiting', '', "Which way?\n\nA) Lines\nB) Total", $now - 120, $now - 60]);
$app->store->q("INSERT INTO agent_events(session, ts, who, kind, text) VALUES('claude-code:named', ?, 'you', 'prompt', 'Fix the total')", [$now - 120]);
$r = $say('réponds à billing', true);
check('talia locked: what a named agent asks may be heard', str_contains($r, 'Which way?'), $r);
$named = fn(): int => (int)$app->store->q("SELECT COUNT(*) FROM agent_commands WHERE session = 'claude-code:named'")->fetchColumn();
$both('« answer billing: A »', 'réponds à billing : A', fn() => $named() === 1);
$both('« tell billing to … »', 'dis à billing de garder les centimes', fn() => $named() === 2);
$app->gestures(); $app->store->q("INSERT INTO gestures(title, kind, status, created) VALUES('Tag the release', 'label', 'waiting', ?)", [$now]);
$gesture = fn(): bool => $app->store->q("SELECT status FROM gestures WHERE title = 'Tag the release'")->fetchColumn() !== 'waiting';
$say('lis-moi le geste', true); $both('« geste fait »', 'geste fait', $gesture);

if ($team) {
    $sent = fn(string $path): bool => (bool)array_filter(array_map(fn($l) => json_decode($l, true), explode("\n", (string)file_get_contents($log))), fn($q) => ($q['method'] ?? '') === 'POST' && str_contains((string)$q['path'], $path));
    file_put_contents("$log.sessions", json_encode(['sessions' => [], 'projects' => [['name' => 'demo', 'rules' => ['companion']]]]));
    $both('a code session', 'lance une session sur demo', fn() => $sent('session'));
    file_put_contents("$log.update", json_encode(['version' => '0.79.0', 'mode' => 'button', 'available' => '0.80.0', 'can_check' => true, 'last' => null]));
    $r = $say('la flotte est-elle à jour ?', true);
    check('talia locked: the team\'s version is said', str_contains($r, '0.80.0'), $r);
    $both('the team\'s update', 'mets à jour la flotte', fn() => $sent('/api/update'));
}

// —— the model's tools: a change that usually goes by itself becomes a request ——
$waiting = fn(): int => count($app->approvals()->pending());
$note = ['name' => 'locked.md', 'folder' => '/Notes', 'content' => 'x'];
$app->cfg->autoApprove[] = 'kb_save_note'; $n = $waiting();
$app->locked = true;
$r = $app->tools->run('kb_save_note', $note);
check('talia locked: a tool that changes something asks', $waiting() === $n + 1 && !$app->store->q("SELECT 1 FROM files WHERE name = 'locked.md'")->fetchColumn(), $r);
$app->tools->run('kb_list', []);
check('talia locked: one that reads does not', $waiting() === $n + 1);
check('talia locked: the tool process of Claude Code is told', ($app->tools->env()['TALIXIO_LOCKED'] ?? '') === '1');
$app->locked = false;
$r = $app->tools->run('kb_save_note', $note);
check('talia locked: unlocked, it is done', $waiting() === $n + 1 && (bool)$app->store->q("SELECT 1 FROM files WHERE name = 'locked.md'")->fetchColumn(), $r);

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
