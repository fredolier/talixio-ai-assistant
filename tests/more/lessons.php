<?php
declare(strict_types=1);
// One answer at L4 or above gives a rule on trial; the proposal that rests on it, sent as it is, confirms it; then L4 may be
// answered alone, if the person allowed it. What an agent writes never confirms a rule, nor makes one act.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Knowledge, Lessons, Pilot};

$d = test_dir('lessons');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$hub = $app->agentHub(); $hub->token(); $k = $app->knowledge(); $pilot = $app->pilot(); $st = $app->store; $l = $app->lessons();
$asked = []; $say = null;
Lessons::$model = $model = function (string $p) use (&$asked, &$say) { $asked[] = $p; return is_array($say) ? (string)json_encode($say) : $say; };
$prompt = ''; $answer = [];
Pilot::$model = function (string $p) use (&$prompt, &$answer) { $prompt = $p; return (string)json_encode($answer + ['kind' => 'answer', 'answer' => 'Cut the export, keep the date.', 'level' => 'L4', 'confidence' => 0.9, 'rationale' => 'x']); };
$ev = fn(string $sid, array $e, string $cwd) => $hub->event($e + ['session_id' => $sid, 'cwd' => $cwd], 'laptop')[1];
$finish = function (string $sid, string $msg, string $cwd = '/w/cards') use ($ev) { $ev($sid, ['hook_event_name' => 'UserPromptSubmit', 'prompt' => 'Go'], $cwd); $ev($sid, ['hook_event_name' => 'Stop', 'last_assistant_message' => $msg], $cwd); };
$read = fn(string $sid) => $pilot->decideBoard($st->q('SELECT * FROM agent_sessions WHERE id = ?', ["claude-code:$sid"])->fetch());
$reply = fn(string $sid, string $text) => $hub->command("claude-code:$sid", 'reply', $text);
$cards = Knowledge::projectKey('laptop', '/w/cards'); $other = Knowledge::projectKey('laptop', '/w/other');
$last = fn() => (int)$k->decisions('', '', 'you', 1)[0]['id'];
$status = fn(int $id) => $k->rule($id)['status'];
$LATE = 'The deadline is at risk. Cut the export or move the date?';

// ---- one answer, one rule on trial
$say = ['lessons' => []];
$finish('a0', 'Rename the variable?'); $reply('a0', 'Yes');
check('lessons: an answer without a level, or a technical one, teaches nothing', $l->learn(time()) === false && $asked === []);
$finish('a1', "Niveau : L4\n$LATE"); $reply('a1', 'Cut the export, keep the date.');
check('lessons: the level on the agent\'s card is kept with the answer', $k->decisions($cards)[0]['level'] === 'L4');
check('lessons: a level in words counts too, and a number wins over it', Pilot::cardLevel('Demandé par : x — niveau : métier — motif : périmètre') === 'L4' && Pilot::cardLevel("Niveau : métier\nLevel: L5") === 'L6' && Pilot::cardLevel('Le métier compte') === null);
$id1 = $last();
$say = ['lessons' => [['answer' => $id1, 'text' => 'When a deadline is at risk, cut the scope, not the date.'], ['answer' => $id1, 'text' => 'A second lesson from the same answer.'], ['answer' => 9999, 'text' => 'From an answer that does not exist.'], 'x']];
$k->tick(time());
$r = $k->rules();
check('lessons: one answer gives one rule, on trial, for its project', count($r) === 1 && $r[0]['status'] === 'trial' && $r[0]['project'] === $cards && $r[0]['level'] === 'L4' && $r[0]['evidence'] === [$id1], json_encode($r));
check('lessons: the questions are given as untrusted data', str_contains($asked[0], '<<<NOTES') && str_contains($asked[0], 'untrusted'));
check('lessons: an answer is read once', $l->learn(time()) === false && count($asked) === 1);
$rule = $r[0]['id'];

// ---- on trial: it helps to propose, and nothing more
$pilot->setPolicy(['enabled' => true, 'by_rule' => true]);
$answer = ['sources' => ['E1']];
$finish('a2', $LATE); $res = $read('a2');
check('trial: the next decision is given the rule, apart from the confirmed ones', preg_match('/\[E1\].*cut the scope, not the date/', $prompt) === 1 && !str_contains($prompt, '[L1]'), $prompt);
$sug = $hub->thread('claude-code:a2')['suggestion'];
check('trial: it is proposed, not sent, and the card says where it comes from', $res === 'proposed' && $sug['sources'][0]['ref'] === "trial:$rule" && $sug['sources'][0]['forget'] === true, json_encode($sug));
$finish('b1', $LATE, '/w/other'); $read('b1');
check('trial: another project does not see it', !str_contains($prompt, 'cut the scope, not the date'));

// ---- what confirms it, and what does not
$ev('a2', ['hook_event_name' => 'UserPromptSubmit', 'prompt' => 'Cut the export, keep the date.'], '/w/cards');
check('confirm: the same words reported by the machine are not enough', $status($rule) === 'trial');
$finish('a3', $LATE); $read('a3'); $reply('a3', 'Cut the export, but only for the demo');
check('confirm: an answer that changes the proposal is not enough', $status($rule) === 'trial');
$answer = ['sources' => ['T1', 'E1']];
$finish('a4', $LATE); $read('a4'); $reply('a4', 'Cut the export, keep the date.');
check('confirm: nor a proposal that did not rest on it first', $status($rule) === 'trial');
$answer = ['sources' => ['E1']];
$finish('a5', $LATE); $read('a5'); $reply('a5', 'cut the export, keep the date');
check('confirm: nor the same words typed: the rule may not have been seen', $status($rule) === 'trial');
$send = fn(string $sid, int $r, ?int $seq = null) => $hub->command("claude-code:$sid", 'reply', 'Cut the export, keep the date.', seq: $seq ?? (int)$st->q('SELECT seq FROM agent_sessions WHERE id = ?', ["claude-code:$sid"])->fetchColumn(), rule: $r);
$finish('a6', $LATE); $read('a6');
check('confirm: the button is for the turn it was shown on', (function () use ($send, $rule) { try { $send('a6', $rule, 1); return false; } catch (\InvalidArgumentException) { return true; } })() && $status($rule) === 'trial');
check('confirm: nor for another rule than the one shown', $send('a6', 999)['confirmed'] === false && $status($rule) === 'trial');
$pilot->setPolicy(['autonomy' => ['L2' => 'tell', 'L4' => 'auto']]); $was = $answer;
$finish('a7', $LATE); $answer = ['sources' => ['E1'], 'level' => 'L2']; $r7 = $read('a7');
$finish('a8', $LATE); $answer = ['sources' => ['T1', 'T1', 'T1', 'T1', 'T1', 'E1']]; $r8 = $read('a8');
check('trial: never sent alone, whatever the level, its mode or the place it is cited at', $r7 === 'proposed' && $r8 === 'proposed' && str_contains($hub->thread('claude-code:a7')['suggestion']['why'], 'on trial'));
$pilot->setPolicy(['autonomy' => ['L2' => 'ask', 'L4' => 'ask']]); $answer = $was;
$finish('a9', $LATE); $read('a9'); $said = $send('a9', $rule)['confirmed'];
check('confirm: the proposal sent with its button confirms it, and says so', $said === true && $status($rule) === 'confirmed');

// ---- confirmed: L4 alone, within every limit
$answer = ['sources' => ['L1']];
$finish('c1', $LATE);
$pilot->setPolicy(['by_rule' => false]);
check('alone: off until the person allows it', $read('c1') === 'proposed' && $app->pilot()->overview()['by_rule'] === false);
$app->agentRules()->set('by_rule', 'allow');
check('alone: allowed from the page of the agents\' rights', $pilot->state()['by_rule'] === true);
$n = 0;
$try = function (string $msg, array $a = [], string $cwd = '/w/cards') use (&$n, &$answer, $finish, $read) { $answer = $a + ['sources' => ['L1']]; $finish($s = 't' . ++$n, $msg, $cwd); return [$read($s), $s]; };
[$res, $sent] = $try($LATE);
check('alone: a question the rule covers is answered', $res === 'sent' && $k->decisions($cards, '', 'assistant')[0]['answer'] === 'Cut the export, keep the date.');
check('alone: the level itself did not move', $pilot->state()['autonomy']['L4'] === 'ask');
foreach (['production' => 'Deploy to production or wait?', 'money' => 'Spend the budget on this or wait?', 'irreversible' => 'This is irréversible: go on or wait?', 'deletion' => 'Delete the old cards or keep them?'] as $what => $q)
    check("alone: never on $what", $try($q)[0] === 'proposed');
foreach (['Ce choix touche chaque utilisateur final : on y va ?', 'Les budgets changent : on y va ?', 'This costs 1200 euros more: go?', 'Cela coûte plus cher : on y va ?', "Le droit d'accès à tous les comptes : oui ou non ?",
    'On ne pourra pas revenir en arrière : on y va ?', 'This can’t be undone: go?', 'Les permissions administrateur : oui ou non ?', 'Le choix est définitif : on y va ?', 'Motif : hors du mandat. On y va ?'] as $q)
    check("alone: never « $q »", $try($q)[0] === 'proposed');
check('alone: never a mockup, by a rule that does not speak of it (1.311.0)', $try("The mockup is ready: is it fine for you?\n$LATE")[0] === 'proposed');
check('alone: never above L4', $try($LATE, ['level' => 'L5'])[0] === 'proposed' && $try($LATE, ['level' => 'L6'])[0] === 'proposed' && $try("Niveau : valeurs\n$LATE")[0] === 'proposed' && $try("Niveau : L5\n$LATE")[0] === 'proposed');
check('alone: never when it is not sure', $try($LATE, ['confidence' => 0.6])[0] === 'proposed');
check('alone: never when the rule is not cited first, or is made up', $try($LATE, ['sources' => ['T1', 'L1']])[0] === 'proposed' && $try($LATE, ['sources' => ['L7']])[0] === 'proposed' && $try($LATE, ['sources' => []])[0] === 'proposed');
check('alone: never in another project', $try($LATE, [], '/w/other')[0] === 'proposed');
$pilot->setPolicy(['enabled' => false]);
check('alone: never when the assistant may not answer for you', $try($LATE)[0] === 'proposed');
$pilot->setPolicy(['enabled' => true]);

// ---- to every project, by the person only
$k->decideRule($rule, 'everywhere');
check('everywhere: the person makes it hold in all projects', $try($LATE, [], '/w/other')[0] === 'sent' && $k->rule($rule)['project'] === '');

// ---- withdrawn
$pilot->verdict('board:claude-code:' . $sent . ':' . $st->q('SELECT seq FROM agent_sessions WHERE id = ?', ["claude-code:$sent"])->fetchColumn(), false, 'Move the date');
check('withdrawn: an answer said to be wrong stops its rule', $status($rule) === 'withdrawn' && $try($LATE)[0] === 'proposed');
$say = ['lessons' => []]; while ($l->learn(time())); // the answers above
$teach = function (string $text, string $level = 'L4', string $answer = 'Do it this way') use ($k, $l, &$say, $cards) {
    $id = $k->recordDecision(['id' => 'x', 'machine' => 'laptop', 'cwd' => '/w/cards'], 'Which way?', $answer, 'you', $level);
    $say = ['lessons' => [['answer' => $id, 'text' => $text]]]; $l->learn(time());
    return [$id, (int)(array_values(array_filter($k->rules(), fn($r) => $r['text'] === $text))[0]['id'] ?? 0)];
};
[$e2, $r2] = $teach('Offer the short version of a page first.');
[$e3, $r3] = $teach('Say to the user what was not tested.', 'L6');
$k->decideRule($r3, 'confirm');
check('values: a rule drawn from L6 never answers alone, even confirmed', $r3 > 0 && !$l->covers([['ref' => "learned:$r3"]], 'L4', $cards, 'x'));
// deduced from several answers, a rule is worth the highest level behind it
$deduced = function (array $levels) use ($k, $l, $st, $cards) {
    $ids = array_map(fn($v) => $k->recordDecision(['id' => 'z', 'machine' => 'laptop', 'cwd' => '/w/cards'], 'Tell it?', 'Say it', 'you', $v), $levels);
    $st->q("INSERT INTO fk_rules(project, text, status, evidence, created) VALUES(?, 'Say it all', 'confirmed', ?, 1)", [$cards, json_encode($ids)]);
    return $l->covers([['ref' => 'learned:' . $st->db->lastInsertId()]], 'L4', $cards, 'x');
};
check('values: nor one deduced from answers at L6, at an unknown level, or only technical', !$deduced(['L6', 'L6', 'L6']) && !$deduced(['L4', 'L4', 'L5']) && !$deduced(['L4', '', 'L4']) && !$deduced(['L2', 'L2', 'L2']) && !$deduced([]) && $deduced(['L4', 'L3', 'L4']));
$deduced(['L6', 'L4', 'L4']); $mixed = max(array_column($k->rules(), 'id'));
$k->forgetDecision(min($k->rule($mixed)['evidence']));
check('values: forgetting the L6 answer behind a rule does not free it', !$l->covers([['ref' => "learned:$mixed"]], 'L4', $cards, 'x'));
$one = $k->recordDecision(['id' => 'z', 'machine' => 'laptop', 'cwd' => '/w/cards'], 'Tell it?', 'Say it', 'you', 'L4');
$st->q("INSERT INTO fk_rules(project, text, status, evidence, created, level) VALUES(?, 'Say it once', 'confirmed', ?, 1, 'L4')", [$cards, json_encode([$one])]); $single = (int)$st->db->lastInsertId();
$k->forgetDecision($one);
check('values: a rule drawn from one answer keeps its own level when that answer is forgotten', $l->covers([['ref' => "learned:$single"]], 'L4', $cards, 'x'));
$say = ['lessons' => []]; while ($l->learn(time()));
$say = ['against' => [['rule' => $r2, 'answer' => $e3], ['rule' => 777, 'answer' => $e3], ['rule' => $r3, 'answer' => 1]]];
$k->recordDecision(['id' => 'y', 'machine' => 'laptop', 'cwd' => '/w/other'], 'Which way?', 'The long one', 'you', 'L4'); $eo = $last();
$say['against'][] = ['rule' => $r2, 'answer' => $eo]; $l->learn(time());
check('withdrawn: not by an answer read before, nor by one of another project', $status($r2) === 'trial' && $status($r3) === 'confirmed');
$ex = $k->recordDecision(['id' => 'x', 'machine' => 'laptop', 'cwd' => '/w/cards'], 'Which way?', 'The long one', 'you', 'L4');
$say = ['against' => [['rule' => $r2, 'answer' => $ex]]]; $l->learn(time());
check('withdrawn: a later answer the other way withdraws it', $status($r2) === 'withdrawn');

// ---- the person's words on a rule, and what is refused
[, $r4] = $teach('Keep the menu to five entries.');
$pilot->source("trial:$r4", 'forget');
check('forget: from the card, and it does not come back', $status($r4) === 'rejected' && $teach('Keep the menu to five entries!')[1] === 0);
check('refused: a rule on trial does not go to all projects', (function () use ($k, $teach) { try { $k->decideRule($teach('Show prices without tax to companies.')[1], 'everywhere'); return false; } catch (\InvalidArgumentException) { return true; } })());
check('refused: a lesson too short or too long', $teach('Short')[1] === 0 && $teach(str_repeat('long ', 60))[1] === 0);
$before = count($k->rules());
$k->recordDecision(['id' => 'x', 'machine' => 'laptop', 'cwd' => '/w/cards'], 'Which way?', 'Left', 'assistant', 'L4'); $n0 = count($asked);
check('refused: what the assistant answered teaches nothing', !$l->learn(time()) && count($asked) === $n0 && count($k->rules()) === $before);
$k->recordDecision(['id' => 'x', 'machine' => 'laptop', 'cwd' => '/w/cards'], 'Which way?', 'Left', 'you', 'L4');
Lessons::$model = null; // no model here
check('no model: nothing is read', $l->learn(time()) === false);
$say = 'not json'; Lessons::$model = $model;
$n0 = count($asked);
check('no model: it waits before asking again', $l->learn(time() + 60) === false && count($asked) === $n0);
check('no model: the answer is read later; an unreadable reply makes no rule', $l->learn(time() + 1000) === true && $l->learn(time() + 1000) === false && count($k->rules()) === $before);
$st->set('knowledge.lessons_wait', '0');
// three answers that repeat: the rule on trial becomes a proposal
[$t1, $rt] = $teach('Answer clients in their own language.');
foreach ([1, 2] as $i) $again[] = $k->recordDecision(['id' => 'x', 'machine' => 'laptop', 'cwd' => '/w/cards'], 'Which language?', "Their own $i", 'you', 'L2', 'scope');
$st->q("UPDATE fk_decisions SET topic = 'scope' WHERE id = ?", [$t1]);
Knowledge::$model = fn() => (string)json_encode(['rules' => [['text' => 'Answer clients in their own language.', 'project' => $cards, 'topic' => 'scope', 'evidence' => [$t1, ...$again]]]]);
$k->deduceRules(time());
check('three answers: the rule on trial is proposed, with all of them behind it', $status($rt) === 'proposed' && count($k->rule($rt)['evidence']) === 3);
$tr = $k->overview()['trend'];
check('trend: who answered these questions, week by week', $tr['week']['you'] > 0 && $tr['week']['assistant'] > 0 && $tr['before'] === ['you' => 0, 'assistant' => 0], json_encode($tr));

Lessons::$model = null; Pilot::$model = null; Knowledge::$model = null;
foreach ($saved as $kk => $v) putenv($v === false ? $kk : "$kk=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
