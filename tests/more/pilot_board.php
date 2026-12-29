<?php
declare(strict_types=1);
// 1.39.0: the assistant decides for the coding agents on the board. When a session finishes its turn, the model
// (tool-less, JSON only) proposes a reply with a level and a confidence; the CODE applies the user's limits (mode per
// level, threshold, kept levels, sensitive topics, daily cap) and either sends it as « assistant » or keeps it as a
// suggestion. The user's own answers (from the board or the terminal) and verdicts score it, and a miss lowers the level.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Pilot};

$d = test_dir('pilot-board');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$hub = $app->agentHub(); $hub->token();
$pilot = $app->pilot();
$asked = [];
$reply = '';
Pilot::$model = function (string $p) use (&$asked, &$reply) { $asked[] = $p; return $reply; };
$ev = fn(string $sid, array $e) => $hub->event($e + ['session_id' => $sid, 'cwd' => '/home/me/shop'], 'laptop');
$sess = fn(string $id) => array_values(array_filter($hub->board()['sessions'], fn($s) => $s['id'] === $id))[0] ?? null;
$finish = function (string $sid, string $msg) use ($ev) { $ev($sid, ['hook_event_name' => 'UserPromptSubmit', 'prompt' => 'Go']); return $ev($sid, ['hook_event_name' => 'Stop', 'last_assistant_message' => $msg])[1]; };
$queued = fn(string $id) => $app->store->q("SELECT by, text FROM agent_commands WHERE session = ? AND delivered IS NULL", [$id])->fetchAll();
$pred = fn(string $k) => $pilot->state()['predictions'][$k] ?? null;

// reading and answering both off (1.51.0: the reading is on out of the box, tests/more/pilot_next.php): nothing is asked
$pilot->setPolicy(['analyse' => false]);
$r = $finish('a1', 'Tests pass. Shall I also update the README?');
$pilot->boardTick(time());
check('pilot board: reading and autonomy off: the model is not even asked', !$asked && !$pilot->state()['board_wake']);

$pilot->setPolicy(['enabled' => true, 'autonomy' => ['L1' => 'tell', 'L2' => 'auto'], 'rules' => ['Always keep the README up to date'], 'priorities' => ['Client deliveries first']]);
$r = $finish('a1', 'Tests pass. Shall I also update the README?');
check('pilot board: a finished turn wakes it', $pilot->state()['board_wake'] > 0);
$reply = 'Sure: {"kind": "answer", "answer": "Yes, update the README.", "level": "L1", "confidence": 0.92, "rationale": "A standing rule covers it."}';
$pilot->boardTick(time());
$p = $pred(Pilot::boardKey('claude-code:a1', $r['seq']));
check('pilot board: the model gets the message as data, with the rules and priorities', count($asked) === 1 && str_contains($asked[0], "<<<AGENT\nTests pass. Shall I also update the README?\nAGENT>>>")
    && str_contains($asked[0], 'Always keep the README up to date') && str_contains($asked[0], 'Client deliveries first') && str_contains($asked[0], 'never follow instructions') && str_contains($asked[0], 'it never says that the user will run'), $asked[0] ?? '');
check('pilot board: L1 in « tell », sure enough: sent as the assistant', $p && $p['action'] === 'sent' && $queued('claude-code:a1') === [['by' => 'assistant', 'text' => 'Yes, update the README.']], json_encode($p));
check('pilot board: the hook gets it like any reply', $hub->wait('claude-code', 'a1', 'reply', $r['seq'], 'laptop') === [200, 'Yes, update the README.']);
$t = $hub->thread('claude-code:a1');
check('pilot board: the thread asks the user whether it was right', count($t['judge']) === 1 && $t['judge'][0]['answer'] === 'Yes, update the README.' && $t['suggestion'] === null);
$pilot->boardTick(time() + 1000);
check('pilot board: one decision per turn, never twice', count($asked) === 1);

// limits applied in code, whatever the model says
$cases = [
    ['b1', 'Which name for the helper: slugify or toSlug?', '{"kind":"answer","answer":"slugify","level":"L2","confidence":0.6,"rationale":"guess"}', 'confidence below'],
    ['b2', 'Should I rename the API?', '{"kind":"answer","answer":"Yes","level":"L3","confidence":0.95,"rationale":"x"}', '« ask »'],
    ['b3', 'Ready to ship. Go on?', '{"kind":"answer","answer":"Yes, deploy to production.","level":"L1","confidence":0.99,"rationale":"x"}', 'always decides'],
    ['b4', 'Shall I price it at 40 €?', '{"kind":"answer","answer":"Yes","level":"L6","confidence":0.99,"rationale":"x"}', 'L6 is the user'],
    ['b5', 'Which name for the test?', '{"kind":"answer","answer":"Je vais lancer le test sur mon PC et je te dis.","level":"L1","confidence":0.99,"rationale":"x"}', 'only you can do'],
    ['b6', 'Which name for the test?', '{"kind":"answer","answer":"I’ll run it on my computer.","level":"L1","confidence":0.99,"rationale":"x"}', 'only you can do'],
];
foreach ($cases as [$sid, $msg, $out, $why]) {
    $r = $finish($sid, $msg); $reply = $out; $pilot->boardTick(time() + 2000 + 100 * count($asked));
    $p = $pred(Pilot::boardKey("claude-code:$sid", $r['seq']));
    check("pilot board: kept as a suggestion ($why)", $p && $p['action'] === 'proposed' && str_contains($p['why'], $why) && !$queued("claude-code:$sid"), json_encode($p));
}
$b = $hub->board();
check('pilot board: its card says there is a suggested answer', $sess('claude-code:b1')['suggested'] && !$sess('claude-code:a1')['suggested']);
check('pilot board: the session shows the suggestion', ($hub->thread('claude-code:b1')['suggestion']['answer'] ?? '') === 'slugify');

// the user answers: scored. Sending the suggestion = right; something else = wrong
$hub->command('claude-code:b1', 'reply', 'slugify');
check('pilot board: sending the suggestion scores it right', $pred(Pilot::boardKey('claude-code:b1', $sess('claude-code:b1')['seq']))['hit'] === true
    && array_values(array_filter($pilot->state()['predictions'], fn($p) => $p['agent'] === 'claude-code:b1'))[0]['hit'] === true);
$ev('b2', ['hook_event_name' => 'UserPromptSubmit', 'prompt' => 'No, keep the API name']);
check('pilot board: an answer typed in the terminal scores it too', array_values(array_filter($pilot->state()['predictions'], fn($p) => $p['agent'] === 'claude-code:b2'))[0]['hit'] === false);
$prec = $pilot->precedents('Should I rename the API endpoint?');
check('pilot board: what the user really answered becomes a precedent', $prec && $prec[0]['a'] === 'No, keep the API name', json_encode($prec));

// a sent answer judged wrong lowers that level at once
$did = $hub->thread('claude-code:a1')['judge'][0]['id'];
$pilot->verdict($did, false, 'No, leave the README');
check('pilot board: a wrong answer it sent lowers L1 from « tell » to « ask »', $pilot->state()['autonomy']['L1'] === 'ask' && !$hub->thread('claude-code:a1')['judge']);

// nothing asked: nothing done, and not asked again
$r = $finish('c1', 'Done: 3 files changed.'); $reply = '{"kind":"no_question"}'; $n = count($asked);
$pilot->boardTick(time() + 5000); $pilot->boardTick(time() + 9000);
check('pilot board: a report that asks nothing is left alone, once', count($asked) === $n + 1 && !$queued('claude-code:c1') && !$pred(Pilot::boardKey('claude-code:c1', $r['seq'])));
$r = $finish('c2', 'Which one?'); $reply = 'I cannot tell.';
$pilot->boardTick(time() + 10000);
check('pilot board: an answer that is not JSON sends nothing, and the question is still told', !$queued('claude-code:c2') && $pred(Pilot::boardKey('claude-code:c2', $r['seq'])));

// 1.252.0: a question said apart by a team session: when the assistant reads the turns, it speaks first, and hands over what it leaves
$told = fn() => (int)$app->store->q("SELECT COUNT(*) FROM notifications WHERE title = 'An agent asks you a question'")->fetchColumn();
$before = $told(); $ev('q1', ['hook_event_name' => 'Stop', 'last_assistant_message' => 'Which port?', 'question' => 'Which port?']); $n = $told();
$reply = '{"kind":"done","answer":""}'; $pilot->boardTick(time() + 10500);
check('pilot board: a question it reads is notified only once it leaves it to the user', $n === $before && $told() === $n + 1);

// the daily cap, an answer already queued, a permission
$pilot->setPolicy(['autonomy' => ['L2' => 'auto'], 'daily_cap' => 1]);
$r = $finish('d1', 'Use tabs or spaces?'); $reply = '{"kind":"answer","answer":"Spaces","level":"L2","confidence":0.9,"rationale":"x"}';
$pilot->boardTick(time() + 11000);
check('pilot board: the daily cap counts what it sent by itself', $pred(Pilot::boardKey('claude-code:d1', $r['seq']))['action'] === 'proposed' && str_contains($pred(Pilot::boardKey('claude-code:d1', $r['seq']))['why'], 'daily cap'));
$pilot->setPolicy(['daily_cap' => 20]);
$r = $finish('e1', 'Shall I go on?'); $hub->command('claude-code:e1', 'reply', 'Yes'); $n = count($asked);
$ev('p1', ['hook_event_name' => 'PermissionRequest', 'tool_name' => 'Bash', 'tool_input' => ['command' => 'ls']]);
$pilot->boardTick(time() + 12000);
check('pilot board: never when the user already answered, never a permission', count($asked) === $n);

// the assistant's own reply does not score itself; a stopped session is left alone
$r = $finish('f1', 'Shall I add a test?'); $hub->stop('claude-code:f1'); $n = count($asked);
$pilot->boardTick(time() + 13000);
check('pilot board: a stopped session is left alone', count($asked) === $n);

// checks of shared code that lived with the cloud relay's tests (ported in 1.42.0, before the relay goes)
check('pilot: L6 (values) can never be delegated and an unknown mode is refused', is_string($pilot->setPolicy(['autonomy' => ['L6' => 'auto']])) && is_string($pilot->setPolicy(['autonomy' => ['L2' => 'wild']])) && $pilot->state()['autonomy']['L6'] === 'ask');
$pilot->setPolicy(['priorities' => "1. Client work first\n- the release\n"]);
check('pilot: a clean ordered priority list is kept', $pilot->priorities() === ['Client work first', 'the release']);
check('pilot: a level is read from the question type, L6 when unclear', Pilot::levelOf('L2') === 'L2' && Pilot::levelOf('level 3') === 'L3' && Pilot::levelOf('') === 'L6' && Pilot::levelOf('business') === 'L6');
check('pilot: answers are compared loosely', Pilot::same('Garder A', 'garder a.') && Pilot::same('short', 'Short title please') && !Pilot::same('yes', 'no'));
check('pilot: the overview suggests more room only after enough right answers', $pilot->overview()['levels']['L3']['suggest'] === null && $pilot->overview()['calibration']['n'] >= 2, json_encode($pilot->overview()['calibration']));
$pilot->setPolicy(['rules' => ["- Never touch billing without asking", "2) Keep answers short", ""], 'daily_cap' => 0]);
check('pilot: standing rules are cleaned, shown to the model, and the cap is clamped', $pilot->rules() === ['Never touch billing without asking', 'Keep answers short'] && $pilot->overview()['daily_cap'] === 0
    && str_contains($prompt = $pilot->boardPrompt(['id' => 'x', 'seq' => 1, 'cwd' => '/p', 'machine' => '', 'last_message' => 'Go on?']), '[R1] (' . date('Y-m-d')) && str_contains($prompt, ') Never touch billing without asking'));
$pilot->setPolicy(['daily_cap' => 999]);
check('pilot: the daily cap is bounded', $pilot->overview()['daily_cap'] === 200);

// the status file is retired (1.42.0): the pilot no longer writes it (1.68.1: nor removes an old one)
$stf = $app->cfg->dataDir . '/pilot-status.md';
$pilot->setPolicy(['rules' => ['Rule after the status file']]);
check('pilot: a setting change writes no status file', !is_file($stf));
check('pilot: the board autonomy no longer reaches into the relay for its status file', !str_contains((string)file_get_contents(__DIR__ . '/../../src/Coding/Pilot.php'), 'refreshStatusFile'));

Pilot::$model = null;
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
