<?php
declare(strict_types=1);
// 1.274.0: a <task-notification> block, which Claude Code writes to itself when a background command ends, came to the board
// as something the person had typed: shown under their name, and kept as their answer to the agent.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, HarnessNote};

$d = test_dir('agent-harness');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$hub = $app->agentHub();
$ev = fn(array $e) => $hub->event($e + ['session_id' => 'live', 'cwd' => '/fleet/shop', 'agent' => 'fleet'], 'fleet');
$s = fn() => $hub->thread('fleet:live')['session'];
$last = function (int $n = 1) use ($hub) { return array_map(fn($e) => [$e['who'], $e['kind'], $e['text']], array_slice($hub->thread('fleet:live')['events'], -$n)); };
$note = fn(string $status, string $summary) => "<task-notification>\n<task-id>b4a</task-id>\n<output-file>/tmp/b4a.output</output-file>\n<status>$status</status>\n<summary>$summary</summary>\n</task-notification>";

$p = HarnessNote::split($note('failed', 'Background command "run.sh &gt; log 2&gt;&amp;1" failed with exit code 126'));
check('harness note: a block is read for its status and its summary, as written', $p === ['words' => '', 'notes' => [['kind' => 'task_failed', 'text' => 'Background command "run.sh > log 2>&1" failed with exit code 126']]], json_encode($p));
$p = HarnessNote::split($note('completed', 'Tests done') . "\n" . $note('killed', 'Server') . "\nand now the docs");
check('harness note: several blocks, and what the person wrote with them', $p['words'] === 'and now the docs' && array_column($p['notes'], 'kind') === ['task_done', 'task_stopped'], json_encode($p));
$cut = substr($note('completed', 'A long summary'), 0, -40);
check('harness note: a block cut by the size limit is still one', HarnessNote::split($cut)['words'] === '' && count(HarnessNote::split($cut)['notes']) === 1);
$asked = 'Why do I see <task-notification> in my logs?';
check('harness note: words about the block are the person\'s', HarnessNote::split($asked) === ['words' => $asked, 'notes' => []]);

$ev(['hook_event_name' => 'UserPromptSubmit', 'prompt' => 'Run the tests']);
$ev(['hook_event_name' => 'Stop', 'last_assistant_message' => 'They run. Shall I fix what fails?']);
check('harness note: no working time once the turn is over', $s()['since'] === 0);
$ev(['hook_event_name' => 'UserPromptSubmit', 'prompt' => $note('failed', 'Tests failed')]);
check('harness note: the thread gives it to the agent, not to the person', $last() === [['agent', 'task_failed', 'Tests failed']], json_encode($last()));
check('harness note: the session works again', $s()['state'] === 'working' && $s()['since'] > 0);
check('harness note: it is not kept as the person\'s answer', $app->knowledge()->decisions('', '', '', 20) === [], json_encode($app->knowledge()->decisions('', '', '', 20)));

$hub->stop('fleet:live');
$ev(['hook_event_name' => 'UserPromptSubmit', 'prompt' => $note('completed', 'Build done')]);
check('harness note: a stop asked meanwhile still holds', $s()['stopping'] === true);
[, $r] = $ev(['hook_event_name' => 'PreToolUse', 'tool_name' => 'Bash', 'tool_input' => ['command' => 'ls']]);
check('harness note: ... and takes effect at the next step', ($r['stop'] ?? false) === true && $s()['state'] === 'stopped');

$ev(['hook_event_name' => 'UserPromptSubmit', 'prompt' => $note('completed', 'Lint done') . "\ngo on"]);
check('harness note: words sent with a block are shown apart, as the person\'s', $last(2) === [['agent', 'task_done', 'Lint done'], ['you', 'prompt', 'go on']], json_encode($last(2)));
$app->store->q("INSERT INTO agent_events(session, ts, who, kind, text) VALUES('fleet:live', 1, 'you', 'prompt', ?)", [$note('completed', 'Kept before')]);
check('harness note: a block kept as a prompt by an older version is shown for what it is', $last() === [['agent', 'task_done', 'Kept before']], json_encode($last()));

$ev(['hook_event_name' => 'PreToolUse', 'tool_name' => 'Claude Code', 'tool_input' => ['query' => '…']]);
check('agent hub: a tool without a name says nothing of what is done', $s()['doing'] === '');
$ev(['hook_event_name' => 'PreToolUse', 'tool_name' => 'Edit', 'tool_input' => ['file_path' => 'a.php']]);
check('agent hub: a known one is shown', $s()['doing'] === 'Edit: a.php');

// the working time runs from the first thing given after the last answer, not from the last note
$t = time();
$app->store->q("UPDATE agent_events SET ts = ? WHERE session = 'fleet:live'", [$t - 600]);
$ev(['hook_event_name' => 'Stop', 'last_assistant_message' => 'Done.']);
$app->store->q("INSERT INTO agent_events(session, ts, who, kind, text) VALUES('fleet:live', ?, 'you', 'prompt', 'Next')", [$t - 240]);
$ev(['hook_event_name' => 'UserPromptSubmit', 'prompt' => $note('completed', 'Side task')]);
check('agent hub: « working for » counts from the start of the turn', $s()['since'] === $t - 240, (string)($t - $s()['since']));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
