<?php
declare(strict_types=1);
// 1.315.0: every open agent told at once to go on alone, by a sentence or from Projects. A permission, a mockup to look at and a
// form already begun wait for the person: those agents get nothing and are named. The words answer no question: nothing is learnt.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, AllAlone, App, Pilot, PlainAsk, Privacy};

$d = test_dir('all-alone');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = []; $app->agentHub(); $st = $app->store; $now = time();
$st->set('missions.since', (string)($now - 3600));
$page = (int)$app->spaces()->projects()['id'];

// ---- what is understood ----
foreach (['laisse avancer tous les agents' => '', 'Laisse tous mes agents avancer seuls.' => '', "fais avancer toutes mes sessions en autonomie jusqu'à l'étape 5" => "l'étape 5", 'Talia, mets tous les agents en autonomie' => '',
    'laisse avancer mes projets tout seuls' => '', 'laisse tout le monde travailler tout seul' => '', 'let all my agents go on alone until Friday' => 'Friday', 'tu peux laisser avancer les agents ?' => ''] as $said => $stop)
    check("all alone: « $said »", AllAlone::asked($said) === $stop, var_export(AllAlone::asked($said), true));
foreach (['laisse avancer Anki toute seule', 'fais avancer mes projets', 'laisse travailler tout le monde', 'laisse les agents de sécurité entrer', "n'avance pas mes agents", 'que font mes agents ?', 'laisser avancer tous les agents ?', 'let the agents work?', 'ne laisse pas avancer les agents'] as $said)
    check("all alone: « $said » is something else", AllAlone::asked($said) === null);

$add = function (string $id, string $cwd, string $state, string $word, string $question = '', int $seen = 0) use ($st, $now): void {
    $st->q('INSERT INTO agent_sessions(id, agent, machine, cwd, state, question, last_message, started, updated, seen, seq) VALUES(?,?,?,?,?,?,?,?,?,?,1)', ["claude-code:$id", 'claude-code', 'laptop', "/home/dev/$cwd", $state, $question, $word, $now - 900, $now - 60, $seen]);
    $st->q("INSERT INTO agent_events(session, ts, who, kind, text) VALUES(?, ?, 'you', 'prompt', ?)", ["claude-code:$id", $now - 900, "Work on $cwd"]);
};
$sent = fn(string $id): array => $st->q('SELECT text FROM agent_commands WHERE session = ? ORDER BY id', ["claude-code:$id"])->fetchAll(PDO::FETCH_COLUMN);
$total = fn(): int => (int)$st->q('SELECT COUNT(*) FROM agent_commands')->fetchColumn();
$send = fn(string $text, string $channel = 'web', int $space = -1, array $trust = []) => $app->agent()->chat($channel, $text, space: $space < 0 ? $page : $space, trust: $trust);
$r = $send('laisse avancer tous les agents');
check('all alone: nobody open, it says so', str_contains($r, 'Nothing was sent'), $r);

$add('bill', 'billing', 'waiting', "Which way?\n\nA) Lines\nB) Total\n\nHow should it be rounded?");
$add('shop', 'web-shop', 'working', 'I read the cart.');
$add('rest', 'backup', 'waiting', 'The import is done.', '', $now);
$add('perm', 'tools', 'permission', 'x', 'Bash: git push');
$add('look', 'site', 'waiting', 'The mockup of the home page is ready. Do you approve this mockup?');
$add('over', 'old', 'ended', 'Bye.');
$form = "First?\n\nSecond?"; $add('form', 'forms', 'waiting', $form);

foreach (['wipe' => 'Shall I delete the old customers table now?', 'mail' => 'Shall I send the e-mail to the 40 customers now?', 'live' => 'Shall I merge it and deploy to production?', 'bill3' => 'Shall I pay the invoice now?'] as $id => $q)
    $add($id, "grave-$id", 'waiting', "$q\n\nA) Yes (recommended)\nB) Not now");

// ---- who may ----
$say = 'laisse avancer tous les agents';
$send($say, 'email', 0); $send($say, 'schedule');
Privacy::$untrusted = true; $send($say); Privacy::$untrusted = false;
$send($say, trust: ['untrusted' => true]); Privacy::$untrusted = false;
$app->cfg->voiceClasses = 'agent_answer = C'; $send(Agent::SPOKEN . " $say"); $app->cfg->voiceClasses = '';
$send($say, space: (int)$app->spaces()->save(['name' => 'Client', 'privacy' => 'confidential'])['id']);
check('all alone: not from an e-mail, a task, other people\'s words, a stricter voice, nor a confidential conversation', $total() === 0, (string)$total());

// ---- who gets it ----
Pilot::$model = fn() => json_encode(['kind' => 'answer', 'answer' => 'A', 'level' => 'L2', 'confidence' => 0.5, 'asks' => [['ask' => 'First?', 'options' => [['say' => 'a'], ['say' => 'b']]], ['ask' => 'Second?', 'options' => [['say' => 'c'], ['say' => 'd']]]]]);
$app->pilot()->analyseNow('claude-code:form'); Pilot::$model = null;
$app->plainAsk()->answer('claude-code:form', '1A');
check('all alone: a form begun, before', $app->plainAsk()->started($app->agentHub()->get('claude-code:form')) && $sent('form') === []);
$learnt = (int)$st->q('SELECT COUNT(*) FROM fk_decisions')->fetchColumn();
$r = $send($say);
check('all alone: those at work, asking or at rest get the words, with what stays the person\'s', count($sent('bill')) === 1 && $sent('bill') === $sent('shop') && $sent('bill') === $sent('rest')
    && str_contains($sent('bill')[0], 'Go on alone until the end of your plan.') && str_contains($sent('bill')[0], 'What cannot be undone stays mine. This answers no question about deleting, sending, paying, merging or going live: ask me those again. If nothing is left to do'), json_encode($sent('bill')) . $r);
check('all alone: a permission, a mockup, a form begun and an ended session get nothing', $sent('perm') === [] && $sent('look') === [] && $sent('form') === [] && $sent('over') === []);
[$ok, $held] = explode('Not sent', $r) + ['', ''];
check('all alone: each is named on its side', str_contains($ok, 'billing') && str_contains($ok, 'web-shop') && str_contains($ok, 'backup') && str_contains($held, 'tools') && str_contains($held, 'site') && str_contains($held, 'forms') && !str_contains($r, 'old'), $r);
check('all alone: the words are the person\'s, and teach nothing', $st->q("SELECT DISTINCT by FROM agent_commands")->fetchAll(PDO::FETCH_COLUMN) === ['you'] && (int)$st->q('SELECT COUNT(*) FROM fk_decisions')->fetchColumn() === $learnt);
$send($say);
check('all alone: said twice before it is read, it is given once', count($sent('shop')) === 1);

check('all alone: a deletion, an e-mail, a merge, a payment asked for are not agreed to by these words (review of PR 218)', array_merge(...array_map($sent, ['wipe', 'mail', 'live', 'bill3'])) === [] && str_contains($held, 'grave-wipe') && str_contains($held, 'grave-live'), $r);
$may = array_column($app->missions()->page()['missions'], 'alone', 'project');
check('all alone: the page announces those it goes to, and no other', $may['billing'] && $may['web-shop'] && !$may['grave-wipe'] && !$may['tools'] && !$may['site'] && !$may['forms'], json_encode($may));

// ---- a mockup not seen yet is not approved by them (review of PR 218) ----
$pilot = $app->pilot(); $pilot->setPolicy(['enabled' => true, 'autonomy' => ['L1' => 'auto', 'L2' => 'auto'], 'threshold' => 0.6]);
$hub = $app->agentHub(); $ev = fn(string $sid, array $e) => $hub->event($e + ['session_id' => $sid, 'cwd' => "/home/dev/$sid"], 'laptop');
Pilot::$model = fn() => json_encode(['kind' => 'answer', 'answer' => 'Oui.', 'level' => 'L1', 'confidence' => 0.99]);
foreach (['fr' => "Avance seul jusqu’à la fin de ton plan. Garde tes questions pour la fin, sauf si l’une d’elles bloque tout le travail. Pour le reste, fais ce que tu recommandes et note-le. Ce qui ne peut pas être défait reste à moi. Ceci ne répond à aucune question sur une suppression, un envoi, un paiement, une fusion ou une mise en ligne : repose-la-moi.", 'en' => AllAlone::words($app, 'step 5')] as $l => $words) {
    $ev("mock$l", ['hook_event_name' => 'UserPromptSubmit', 'prompt' => 'Draw the home page']);
    file_put_contents($src = "$d/home-$l.png", base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    $st->q("INSERT INTO agent_events(session, ts, who, kind, text) VALUES(?, ?, 'agent', 'file', ?)", ["claude-code:mock$l", $now, json_encode(['file' => $app->files()->save($src, "home-$l.png", 'image/png', '/Inbox')])]);
    $hub->command("claude-code:mock$l", 'reply', $words);
    $end = $ev("mock$l", ['hook_event_name' => 'Stop', 'last_assistant_message' => 'The three versions are ready. Does it suit you?'])[1];
    $row = $hub->get("claude-code:mock$l");
    check("all alone: said ($l) after a mockup came, they are not the person's word on it", $app->plainAsk()->toSee($row) && $app->plainAsk()->toSeeFirst($row));
    $r = $pilot->analyseNow("claude-code:mock$l");
    check("all alone: nor sent « yes » alone ($l)", $r === 'proposed' && count($sent("mock$l")) === 1, $r . json_encode($sent("mock$l")));
}
Pilot::$model = null;

// ---- a stop, one project ----
$r = $app->allAlone()->tell("  step 5\n of the plan ", 'WEB-SHOP');
check('all alone: one project, up to where the person says', $r['sent'] === ['web-shop'] && $r['held'] === [] && str_contains($sent('shop')[1], 'alone until step 5 of the plan.') && count($sent('bill')) === 1, json_encode($r));
$add('shop2', 'web-shop', 'working', 'x'); $r = $app->allAlone()->tell('', 'web-shop');
check('all alone: two sessions of one project are said once', str_contains($r['say'], 'web-shop (2)'), $r['say']);
$n = $total(); $r = $app->allAlone()->tell('', '', fn($m) => false);
check('all alone: what the conversation may not speak of is neither told nor named', $total() === $n && $r['held'] === []);

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
