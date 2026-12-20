<?php
declare(strict_types=1);
// 1.119.0 (Talia, J3-5; PRD R190, R191, R158): the agent sessions' questions read aloud as cards, answered aloud as yours.
// « lis-moi la question » reads the oldest session that needs you: project, question, options, the one recommended. The
// answer said aloud (« A », « A, mais … », « vas-y », « non », « réponds : … ») goes to that session by « you » within the
// window; anything else is an ordinary message. A permission request is class C: the voice denies it, never allows it.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App, TaliaQuestions};

$d = test_dir('talia-questions');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$q = $app->taliaQuestions();

$card = "J'ai deux façons de migrer la base.\n\n**A)** Migrer en une fois ce soir\n**B)** Migrer table par table\n- C : Attendre la semaine prochaine\n\nRecommandation : B (moins risqué)\n\nQuelle option ?";
check('talia questions: options parsed', TaliaQuestions::options($card) === ['A' => 'Migrer en une fois ce soir', 'B' => 'Migrer table par table', 'C' => 'Attendre la semaine prochaine'], json_encode(TaliaQuestions::options($card), JSON_UNESCAPED_UNICODE));
check('talia questions: the recommended one', TaliaQuestions::recommended($card, TaliaQuestions::options($card)) === 'B');
check('talia questions: the question line', TaliaQuestions::question($card) === 'Quelle option ?');
check('talia questions: a single « A) » is no choice', TaliaQuestions::options("A) one thing only") === []);
foreach (['A' => ['reply', 'A'], 'b.' => ['reply', 'B'], 'option C' => ['reply', 'C'], 'la A' => ['reply', 'A'], 'A, mais sans toucher la table users' => ['reply', 'A, mais sans toucher la table users'],
    'vas-y' => ['reply', 'vas-y'], 'non' => ['deny', 'non'], 'réponds : prends la B demain' => ['reply', 'prends la B demain'], 'statut ?' => null, 'Avance sur le reste' => null] as $said => $want)
    check("talia questions: « $said » as an answer", TaliaQuestions::parseAnswer($said) === $want, json_encode(TaliaQuestions::parseAnswer($said), JSON_UNESCAPED_UNICODE));

$now = time();
$add = fn(string $id, string $cwd, string $state, int $ago, string $question = '', string $last = '') => $app->store->q(
    'INSERT INTO agent_sessions(id, agent, machine, cwd, state, question, last_message, started, updated, seen, seq) VALUES(?,?,?,?,?,?,?,?,?,0,1)',
    ["claude-code:$id", 'claude-code', 'talixio', $cwd, $state, $question, $last, $now - $ago - 60, $now - $ago]);

$reply = $app->agent()->chat('web', Agent::SPOKEN . ' lis-moi la question');
check('talia questions: nothing waits, it says so', str_contains($reply, 'No agent session needs you'), $reply);

$add('mig', '/home/dev/talixio-backup', 'waiting', 600, last: $card);
$add('perm', '/home/dev/talixio-debian', 'permission', 60, question: 'Bash: rm -rf build');
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' lis-moi la question');
check('talia questions: the oldest is read as a card: project, question, options, recommended, how many after', str_contains($reply, 'talixio-backup')
    && str_contains($reply, 'Quelle option') && str_contains($reply, 'Migrer table par table') && str_contains($reply, 'lean towards: Migrer table par table') && !preg_match('/\\b[ABC],/', $reply) && str_contains($reply, '1 more'), $reply);
$msgs = $app->store->messagesAfter(0, 500, 0); $last = end($msgs);
$meta = is_array($last['meta']) ? $last['meta'] : (json_decode((string)$last['meta'], true) ?: []);
check('talia questions: the card goes with the answer (the screen shows a button per option)', ($meta['question']['id'] ?? '') === 'claude-code:mig' && count($meta['question']['options'] ?? []) === 3 && ($meta['question']['recommended'] ?? '') === 'B', json_encode($meta));

$app->agent()->chat('web', 'A'); // typed: not the spoken answer
check('talia questions: a typed « A » is not sent to the session', !$app->store->q("SELECT COUNT(*) FROM agent_commands WHERE session = 'claude-code:mig'")->fetchColumn());
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' A, mais sans toucher la table users');
$cmd = $app->store->q("SELECT * FROM agent_commands WHERE session = 'claude-code:mig'")->fetch();
check('talia questions: « A, mais … » said aloud goes to the session as your answer (by you, R191)', $cmd && $cmd['kind'] === 'reply' && $cmd['text'] === 'A, mais sans toucher la table users' && $cmd['by'] === 'you' && str_contains($reply, 'Sent to talixio-backup'), json_encode($cmd));
$app->agent()->chat('web', Agent::SPOKEN . ' B');
check('talia questions: once answered, the window is closed (a second letter goes nowhere)', (int)$app->store->q("SELECT COUNT(*) FROM agent_commands WHERE session = 'claude-code:mig'")->fetchColumn() === 1);

// the permission: never allowed by voice, denied yes
$app->store->q("UPDATE agent_sessions SET seen = updated WHERE id = 'claude-code:mig'");
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' lis-moi la question');
check('talia questions: a permission request is read with how to answer it', str_contains($reply, 'asks to run: Bash: rm -rf build') && str_contains($reply, 'Allow it on the board'), $reply);
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' oui');
check('talia questions: a spoken « oui » never allows a permission', !$app->store->q("SELECT COUNT(*) FROM agent_commands WHERE session = 'claude-code:perm'")->fetchColumn() && str_contains($reply, 'never given by voice'), $reply);
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' non');
$cmd = $app->store->q("SELECT * FROM agent_commands WHERE session = 'claude-code:perm'")->fetch();
check('talia questions: « non » denies it', $cmd && $cmd['kind'] === 'deny', json_encode($cmd));

// the window: past it, a letter is an ordinary message; an approval read back after a question takes the « oui »
$add('late', '/home/dev/x', 'waiting', 30, last: "A) un\nB) deux");
$app->agent()->chat('web', Agent::SPOKEN . ' lis-moi la question');
$app->store->set('talia.question.web', json_encode(['id' => 'claude-code:late', 'seq' => 1, 'at' => time() - TaliaQuestions::WINDOW - 1]));
check('talia questions: past the window, no target', $q->target('web') === null);
$app->agent()->chat('web', Agent::SPOKEN . ' lis-moi la question');
$app->channel = 'web'; $r = $app->approvals()->request('kb_save_note', ['name' => 'n.md', 'folder' => '/Notes', 'content' => 'n'], 'Save a note'); $app->channel = '';
$aid = (int)(preg_match('/request #(\d+)/', $r, $m) ? $m[1] : 0);
$app->approvals()->readBack($aid, 'web');
check('talia questions: reading a request back closes the question window (the last thing read is answered)', $q->target('web') === null);

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
