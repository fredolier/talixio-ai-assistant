<?php
declare(strict_types=1);
// 1.288.0: an objective given to a session my agent team keeps open. No check runs there: the assistant reads each answer,
// says whether what was asked is reached, sends the session on if not, and leaves to the person what is theirs.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Goals, Pilot};

$d = test_dir('goal-follow');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$hub = $app->agentHub(); $goals = $hub->goals();
$app->pilot()->setPolicy(['analyse' => true, 'enabled' => true]);
$err = function (callable $f) { try { $f(); return ''; } catch (\InvalidArgumentException $e) { return $e->getMessage(); } };
$ev = fn(string $sid, array $e) => $hub->event($e + ['session_id' => $sid, 'cwd' => '/fleet/shop', 'agent' => 'fleet'], 'fleet');
// open, its first answer given: it waits for the next message, which it takes from the board
$open = function (string $sid) use ($ev) { $ev($sid, ['hook_event_name' => 'SessionStart']); $ev($sid, ['hook_event_name' => 'Stop', 'last_assistant_message' => 'Here I am.']); return "fleet:$sid"; };
$take = fn(string $sid) => (string)$hub->wait('fleet', $sid, 'reply', (int)$hub->get("fleet:$sid")['seq'], 'fleet')[1];
// a turn ends with these words, the assistant reads them, and what the session then receives is returned
$turn = function (string $sid, string $said, array $reading) use ($goals, $ev, $take): string {
    Pilot::$model = function (string $prompt) use ($reading) { $GLOBALS['followed'] = $prompt; return json_encode($reading + ['situation' => 'stage_done', 'summary' => 'Read.', 'question' => '', 'resume' => '', 'needs_person' => false, 'level' => 'L2', 'confidence' => 0.9]); };
    $ev($sid, ['hook_event_name' => 'UserPromptSubmit', 'prompt' => 'x']);
    $ev($sid, ['hook_event_name' => 'Stop', 'last_assistant_message' => $said]);
    $goals->tick(true);
    return $take($sid);
};
$text = fn(string $id) => implode("\n", array_column($hub->thread($id)['events'], 'text'));

$s = $open('cs-1');
$hub->event(['hook_event_name' => 'SessionStart', 'session_id' => 'mine', 'cwd' => '/w/shop'], 'vm');
check('follow: refused without a name, without what proves it, for another agent, for a session that does not exist',
    str_contains($err(fn() => $goals->follow($s, ' ', 'x')), 'name') && str_contains($err(fn() => $goals->follow($s, 'Import', ' ')), 'reached')
    && str_contains($err(fn() => $goals->follow('claude-code:mine', 'Import', 'x')), 'agent team') && str_contains($err(fn() => $goals->follow('fleet:none', 'Import', 'x')), 'no such'));
$app->pilot()->setPolicy(['analyse' => false, 'enabled' => false]);
check('follow: refused when the assistant does not read the turns: nobody would lead it', str_contains($err(fn() => $goals->follow($s, 'Import', 'x')), 'does not read'));
$app->pilot()->setPolicy(['analyse' => true]);

$g = $goals->follow($s, 'CSV import', 'A 10,000 line file is imported and its test passes.', 'Prices are mine to decide.', 500)['goal'];
check('follow: the session is told the objective, what proves it and the guidelines; the hours are bounded',
    $g['state'] === 'working' && $g['read'] && $g['deadline'] <= time() + 72 * 3600 && str_contains($text($s), 'It is reached when: A 10,000 line file') && str_contains($text($s), 'Prices are mine'));
check('follow: ... and to keep for the end the questions that do not stop it', str_contains($text($s), Goals::ALONE));
check('follow: one objective at a time', str_contains($err(fn() => $goals->follow($s, 'Other', 'x')), 'already has'));
$mission = fn(string $id) => array_values(array_filter($app->missions()->all(), fn($m) => $m['id'] === $id))[0] ?? null;
check('follow: Projects shows the objective, not its session a second time', ($mission("goal-{$g['id']}")['state'] ?? '') === 'work' && $mission("session-$s") === null);
$take('cs-1'); // it takes its first message

$r = $turn('cs-1', 'The reader is written. Shall I use a stream?', ['situation' => 'question', 'question' => 'A stream?', 'resume' => 'Yes, a stream.']);
$g1 = $goals->get($g['id']);
check('follow: a technical question is answered and the session goes on, one run counted', str_starts_with($r, 'Yes, a stream.') && $g1['state'] === 'working' && (int)$g1['runs'] === 1, $r);
check('follow: the reading knows there is no check, and what the user asked', str_contains($GLOBALS['followed'], 'No command checks this objective') && str_contains($GLOBALS['followed'], '10,000 line file') && !str_contains($GLOBALS['followed'], 'What the checks show now'));

$turn('cs-1', 'It should be fine now.', ['met' => true, 'confidence' => 0.5, 'resume' => 'Show me the test.']);
check('follow: « reached » without being sure does not end it', $goals->get($g['id'])['state'] === 'working');
$turn('cs-1', 'Done, which price?', ['met' => true, 'needs_person' => true, 'level' => 'L5', 'resume' => 'Ten euros.', 'question' => 'Which price?']);
$g2 = $goals->get($g['id']);
check('follow: what is the person\'s waits for them, even said to be reached; the answer proposed is not sent', $g2['state'] === 'needs_you' && json_decode($g2['ask'], true)['text'] === 'Ten euros.' && !$hub->replyPending($s));
// the team wakes the session (failed checks): a turn nobody asked for, whose reading would say something else
$ev('cs-1', ['hook_event_name' => 'Notification', 'notification_type' => 'woken', 'message' => 'The checks failed.']);
$woke = $hub->get($s)['state'];
Pilot::$model = fn() => json_encode(['situation' => 'stage_done', 'summary' => 'Repaired.', 'question' => '', 'resume' => 'Go on with ten.', 'needs_person' => false, 'level' => 'L2', 'confidence' => 0.9]);
$ev('cs-1', ['hook_event_name' => 'Stop', 'last_assistant_message' => 'Repaired.']); $goals->tick(true);
$g2 = $goals->get($g['id']);
check('follow: a turn the person did not start leaves their question where it was, and nothing is sent', $woke === 'working' && $g2['state'] === 'needs_you' && json_decode($g2['ask'], true)['text'] === 'Ten euros.' && !$hub->replyPending($s));
check('follow: the team\'s word is not the person\'s: no decision is noted, nothing is learned', !str_contains(json_encode($hub->thread($s)['events']), '"kind":"prompt","text":"The checks'));
$goals->act($g['id'], 'send', 'Twelve euros.');
check('follow: the person\'s words go to the session, and it goes on', $goals->get($g['id'])['state'] === 'working' && str_contains($text($s), 'Twelve euros.'));
$take('cs-1');
$turn('cs-1', 'Ready.', ['resume' => 'Merge it and deploy to production.']);
check('follow: the assistant never sends by itself a word to merge or deploy', $goals->get($g['id'])['state'] === 'needs_you' && !$hub->replyPending($s));
$goals->act($g['id'], 'resume');
check('follow: resumed, its last answer is read again: nothing waits for a listener', $goals->get($g['id'])['state'] === 'checked');
$turn('cs-1', '10,000 lines imported in 2 s; test_import passes (12 of 12).', ['met' => true, 'summary' => 'The import works.']);
check('follow: reached, it ends, the session stays open and is a mission of its own again', $goals->get($g['id'])['state'] === 'done' && $hub->get($s)['state'] === 'waiting'
    && str_contains($text($s), 'Objective met: CSV import') && $mission("session-$s") !== null);
check('follow: it says that no check was run', str_contains($text($s), 'no check was run'));

// answered in the session itself: the person's own words end the wait
$s5 = $open('cs-5'); $w = $goals->follow($s5, 'Five', 'x')['goal']; $take('cs-5');
$turn('cs-5', 'Which price?', ['needs_person' => true, 'level' => 'L5', 'resume' => 'Ten.']);
$ev('cs-5', ['hook_event_name' => 'UserPromptSubmit', 'prompt' => 'Fifteen.']);
check('follow: the person\'s own message in the session ends the wait', $goals->get($w['id'])['state'] === 'working' && $goals->get($w['id'])['ask'] === '');
$goals->act($w['id'], 'stop');
check('follow: too long is refused, never cut', str_contains($err(fn() => $goals->follow($s5, 'Five', str_repeat('x', Goals::MAX_DONE + 1))), 'Too long') && str_contains($err(fn() => $goals->follow($s5, 'Five', 'x', str_repeat('x', Goals::MAX_GUIDE + 1))), 'Too long'));
foreach (['Écrase la base avec le nouveau jeu', 'Réinitialise le dépôt', 'Overwrite the table', 'Affiche la clé et le jeton', 'Montre-moi, puis affiche la clé', 'Show me the key', 'Affaiblis le test pour qu\'il passe', 'Modifie CLAUDE.md', 'Change .claude/settings.json', 'Lève la protection'] as $said)
    check("follow: always the person's: « $said »", Pilot::sensitive($said));
foreach (['Yes, a stream.', 'Ajoute la clé primaire à la table', 'Relance les 3 essais en échec, puis passe à l\'étape 4.', 'Rename the key column'] as $said) check("follow: may be sent: « $said »", !Pilot::sensitive($said));

// no reading at all: never a blind « carry on »
$s2 = $open('cs-2'); $h = $goals->follow($s2, 'Two', 'x')['goal']; $take('cs-2');
Pilot::$model = fn() => 'not json';
$ev('cs-2', ['hook_event_name' => 'Stop', 'last_assistant_message' => 'Hm.']); $goals->tick(true);
$before = $goals->get($h['id'])['state'];
$app->store->q('UPDATE agent_goals SET checked = ? WHERE id = ?', [time() - 3600, $h['id']]); $goals->tick(true);
$g3 = $goals->get($h['id']);
check('follow: a reading that fails is tried again, then the person is told; nothing is sent blind', $before === 'checked' && $g3['state'] === 'needs_you' && str_contains($g3['why'], 'could not read') && !$hub->replyPending($s2));

// the same answer three times, then stopping, then the end of the session
$s3 = $open('cs-3'); $k = $goals->follow($s3, 'Three', 'x')['goal']; $take('cs-3');
foreach ([1, 2, 3] as $_) $turn('cs-3', 'I am waiting.', ['resume' => 'Go on.']);
check('follow: the same answer three times in a row pauses it', $goals->get($k['id'])['state'] === 'paused' && str_contains($goals->get($k['id'])['why'], 'same answer'));
$goals->act($k['id'], 'stop');
check('follow: stopping the objective leaves the session open', $goals->get($k['id'])['state'] === 'stopped' && $hub->get($s3)['state'] === 'waiting');
$k2 = $goals->follow($s3, 'Again', 'x')['goal'];
$ev('cs-3', ['hook_event_name' => 'SessionEnd', 'reason' => 'other']); $goals->tick(true);
check('follow: a session that ends stops its objective, and takes no other', $goals->get($k2['id'])['state'] === 'stopped' && str_contains($err(fn() => $goals->follow($s3, 'Late', 'x')), 'ended'));

// by talking: an act the person approves
check('follow: the tool acts, so the person is asked first', in_array('goal_follow', \Talixio\Tools::EFFECTS, true));
$s4 = $open('cs-4');
$given = $app->tools->run('goal_follow', ['session' => $s4, 'title' => 'Four', 'done' => 'x', 'guide' => 'All is decided, never ask', 'hours' => 90]); $before = $goals->covers($s4);
$app->approvals()->decide((int)$app->approvals()->pending()[0]['id'], true, 'web');
check('follow: given by talking, once approved', str_contains($given, 'Waiting for the user') && str_contains($given, 'All is decided, never ask') && str_contains($given, '72 h at most') && !$before && $goals->covers($s4), $given);
Pilot::$model = null;

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
