<?php
declare(strict_types=1);
// 1.308.0: what an agent asks reaches the person in everyday words, one question at a time, with choices. A technical point that can be
// undone goes back to its session (told to do what it recommends), within the limits the code holds. The three turns below have the
// shape of real ones that nobody could answer from a phone: a reading to confirm, « nothing to do » recommended, six answers awaited.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, AgentFiles, App, I18n, Pilot, PlainAsk, TaliaQuestions};

$d = test_dir('plain-ask');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = []; $hub = $app->agentHub(); $hub->token(); $pilot = $app->pilot(); $plain = $app->plainAsk();
$reply = []; $asked = []; $at = time();
Pilot::$model = function (string $p) use (&$reply, &$asked) { $asked[] = $p; return (string)json_encode($reply, JSON_UNESCAPED_UNICODE); };
/** One finished turn, read by the assistant. */
$turn = function (string $sid, string $msg, array $read, string $question = '', string $agent = 'fleet') use ($hub, $pilot, &$reply, &$at) {
    $hub->event(['session_id' => $sid, 'cwd' => "/fleet/$sid", 'agent' => $agent, 'hook_event_name' => 'UserPromptSubmit', 'prompt' => 'Go'], 'server');
    $r = $hub->event(['session_id' => $sid, 'cwd' => "/fleet/$sid", 'agent' => $agent, 'hook_event_name' => 'Stop', 'last_assistant_message' => $msg, 'question' => $question], 'server')[1];
    $reply = $read + ['kind' => 'answer', 'answer' => 'Yes.', 'level' => 'L2', 'confidence' => 0.4, 'summary' => 'x', 'rationale' => 'x']; $at += 100; $pilot->boardTick($at);
    return $pilot->state()['predictions'][Pilot::boardKey("$agent:$sid", $r['seq'])] ?? [];
};
$queued = fn(string $id) => $app->store->q('SELECT by, text FROM agent_commands WHERE session = ? ORDER BY id', [$id])->fetchAll();
$row = fn(string $id) => $hub->get($id);
$throws = function (callable $f): string { try { $f(); return ''; } catch (\InvalidArgumentException $e) { return $e->getMessage(); } };

// ---- what only a developer reads ----
foreach (['validates `kdf.open_max_memory`', 'the kdf.open_max_memory setting', 'GATE_5 is blocked', 'gaps on E08b and E14c', 'pushed fleet/companion', 'see PR #13', 'la PR est prête', 'edit src/app.php', 'the config.toml file', 'getUserName fails', 'use --force', 'commit 3fa9c1d2', 'poussé sur la branche'] as $x)
    check("plain ask: technical: $x", PlainAsk::technical($x));
foreach (['Faut-il garder les anciennes factures ?', 'On ouvre samedi 24/12 ou lundi ?', 'Le site et/ou l\'appli iPhone', 'Which colour for the button?', 'Un seul mot de passe pour tous, ou un par personne ?', 'Ton téléphone S25 le montre déjà.', 'Un prix de 12,50 € par mois'] as $x)
    check("plain ask: everyday words: $x", !PlainAsk::technical($x));

// ---- a reading to confirm, already built: back to the session ----
$msg = "Both parts are coded and tested, pushed to the branch.\n\nQUESTION: By « the memory used to open it » I understood the key slot's (`kdf.open_max_memory`). Is that it?";
$q = 'By « the memory used to open it » I understood the key slot\'s (`kdf.open_max_memory`). Is that it?';
$p = $turn('reading', $msg, ['settle' => true], $q);
check('plain ask: a technical point that can be undone is settled by its session', ($p['action'] ?? '') === 'sent' && $p['settled'] === true && $queued('fleet:reading') === [['by' => 'assistant', 'text' => PlainAsk::SETTLE]], json_encode($p));
check('plain ask: the assistant is told who reads, and what to write', str_contains($asked[0], 'The user is not a developer') && str_contains($asked[0], '"asks"') && str_contains($asked[0], 'never « your six answers » without the six questions'));
check('plain ask: nobody is disturbed for it', !$app->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn());

// ---- « nothing to do » recommended, and an option that names what the person keeps: only what it recommends counts ----
$msg = "Gaps seen on E08b and E14c.\n\nQUESTION: Show a level on these cards?\nA) Leave them as they are. Nothing to do. (recommended)\nB) The hook sends a level with the question, and deletes the old one";
check('plain ask: what it recommends, without its other options', !str_contains(PlainAsk::recommends(['last_message' => $msg, 'question' => "Show a level on these cards?\nA) Leave them as they are. Nothing to do. (recommended)\nB) The hook sends a level with the question, and deletes the old one"]), 'deletes'));
check('plain ask: ... is settled too', ($turn('display', $msg, ['settle' => true, 'level' => 'L3'], 'Show a level on these cards?')['settled'] ?? false) === true);

// ---- the limits are the code's, whatever the model says ----
foreach (['a deletion' => ['Shall I delete the old backups?', 'L1', 'fleet'], 'the product' => ['Which feature first?', 'L4', 'fleet'], 'its own card' => ["Level: L4\nKeep it like this?", 'L1', 'fleet'], 'a session on someone\'s own machine' => ['Keep this name?', 'L1', 'claude-code']] as $what => [$m, $level, $agent]) {
    $sid = 'lim' . crc32($what); $p = $turn($sid, $m, ['settle' => true, 'level' => $level], $m, $agent);
    check("plain ask: never settled: $what", ($p['action'] ?? '') === 'proposed' && !isset($p['settled']) && !$queued("$agent:$sid"), json_encode($p));
}
$p = $turn('hidden', 'Keep the name? It means wiping the production base.', ['settle' => true, 'answer' => 'Yes', 'asks' => [['ask' => 'Garder ce nom ?', 'options' => [['say' => 'Oui', 'of' => ''], ['say' => 'Non', 'of' => '']]]]]);
check('plain ask: plain words that hide what the agent says of a deletion are not shown', ($p['action'] ?? '') === 'proposed' && !str_contains(json_encode($p['asks'] ?? []), 'Garder ce nom'), json_encode($p));
$c = $plain->card($row('fleet:hidden')); check('plain ask: its own question is shown, saying that a deletion is spoken of, with no « yes » to touch', $c['ask'] === 'Keep the name?' && $c['options'] === ['B' => 'Ask for it again, in full'] && $c['recommended'] === null && str_contains($c['context'], '« It means wiping the production base. »') && str_contains($c['context'], 'your answer does not allow it') && !$plain->whole($row('fleet:hidden')), json_encode($c));
$plain->answer('fleet:hidden', 'B'); check('plain ask: a touch has it asked again in full', array_column($queued('fleet:hidden'), 'text') === [PlainAsk::IN_FULL], json_encode($queued('fleet:hidden')));
for ($i = 0; $i < 6; $i++) { $last = $turn('loop', "Keep the name n$i?", ['settle' => true]); $hub->wait('fleet', 'loop', 'reply', (int)$row('fleet:loop')['seq'], 'server'); }
check('plain ask: a session that keeps asking comes to the person', $last['action'] === 'proposed' && count($queued('fleet:loop')) === 5);
$pilot->setPolicy(['settle' => false]);
check('plain ask: turned off, it is asked', ($turn('off', 'Keep the name?', ['settle' => true])['action'] ?? '') === 'proposed');
$pilot->setPolicy(['settle' => true]);
$pilot->verdict((string)$hub->thread('fleet:reading')['judge'][0]['id'], false);
check('plain ask: said wrong once, it stops', $pilot->state()['settle'] === false);
check('plain ask: ... and says so', (int)$app->store->q("SELECT COUNT(*) FROM notifications WHERE title = 'Technical questions come to you again'")->fetchColumn() === 1);

// ---- one question, in plain words ----
$one = [['ask' => 'Garder les factures de plus de dix ans ?', 'options' => [['say' => 'Oui, les garder', 'of' => 'B'], ['say' => 'Non, les supprimer pour de bon', 'of' => 'A']]]];
$p = $turn('one', "About `old_rows` in db/purge.sql:\nA) DELETE them\nB) keep `old_rows`", ['asks' => $one, 'level' => 'L4', 'answer' => 'B']);
$c = $plain->card($row('fleet:one'));
check('plain ask: the question, its choices, the first recommended', $c['ask'] === $one[0]['ask'] && $c['options'] === ['A' => 'Oui, les garder', 'B' => 'Non, les supprimer pour de bon'] && $c['recommended'] === 'A' && !$c['own'], json_encode($c));
$todo = array_values(array_filter($app->taliaTodo(), fn($i) => ($i['question']['id'] ?? '') === 'fleet:one'))[0]['question'];
check('plain ask: Talia shows the same', $todo['ask'] === $one[0]['ask'] && $todo['options'] === $c['options']);
$note = $app->store->q("SELECT body FROM notifications WHERE title = 'An agent waits for your decision' ORDER BY id DESC LIMIT 1")->fetchColumn();
check('plain ask: the notification too', str_contains($note, $one[0]['ask']) && str_contains($note, 'Oui, les garder') && !str_contains($note, 'old_rows'), $note);
$board = array_values(array_filter($hub->board()['sessions'], fn($s) => $s['id'] === 'fleet:one'))[0];
check('plain ask: the pages get it with the session', $board['plain']['ask'] === $one[0]['ask']);
$plain->answer('fleet:one', 'A');
check('plain ask: the agent gets the words the person read, and which of its options they stand for', $queued('fleet:one') === [['by' => 'you', 'text' => 'Oui, les garder (your option B)']], json_encode($queued('fleet:one')));
check('plain ask: choosing what it recommends says it was right', $pilot->state()['predictions'][$p['id']]['hit'] === true);

// a choice whose words hide the agent's own option is refused with its card
$p = $turn('trap', "Which?\nA) DELETE all the rows\nB) keep", ['asks' => [['ask' => 'Que faire des anciennes lignes, à supprimer ou non ?', 'options' => [['say' => 'Tout laisser', 'of' => 'A'], ['say' => 'Autre', 'of' => 'B']]]], 'level' => 'L4']);
check('plain ask: « leave it all » never stands for a deletion', !isset($p['asks']) && $plain->card($row('fleet:trap'))['options']['A'] === 'DELETE all the rows');

// ---- several questions: one after the other, sent together ----
$pilot->setPolicy(['settle' => true]);
$msg = "All green, but GATE_5 is blocked. I wait for your answers to my questions.";
$hub->event(['session_id' => 'many', 'cwd' => '/fleet/many', 'agent' => 'fleet', 'hook_event_name' => 'Stop', 'last_assistant_message' => "Q1: which decks first?\nQ2: dark theme?\nQ3: sound?"], 'server');
$three = [['ask' => 'Quels paquets de cartes en premier ?', 'options' => [['say' => 'Les plus utilisés', 'of' => 'A'], ['say' => 'Tous d\'un coup', 'of' => '']]], ['ask' => 'Un thème sombre ?', 'options' => [['say' => 'Oui', 'of' => ''], ['say' => 'Non', 'of' => '']]], ['ask' => 'Quel son à la fin ?', 'options' => []]];
$turn('many', $msg, ['asks' => $three, 'rest' => true, 'level' => 'L4']);
check('plain ask: the questions of its message before are read', str_contains(end($asked), 'Q2: dark theme?'));
$c = $plain->card($row('fleet:many'));
check('plain ask: the first of three', [$c['step'], $c['of'], array_keys($c['options'])] === [1, 3, ['1A', '1B']] && str_ends_with($c['ask'], '(It settles the technical points itself.)'), json_encode($c));
$t1 = $plain->turn($row('fleet:many')); $r = $plain->answer('fleet:many', '1A');
check('plain ask: kept, and the next one shown', $r['next'] === true && !$queued('fleet:many') && $plain->card($row('fleet:many'))['ask'] === 'Un thème sombre ?' && $plain->turn($row('fleet:many')) !== $t1);
check('plain ask: a card left on a screen never answers the next question', str_contains($throws(fn() => $plain->answer('fleet:many', '1B')), 'moved on') && $plain->card($row('fleet:many'))['step'] === 2);
$app->agent()->chat('web', Agent::SPOKEN . ' lis-moi la question'); $app->taliaQuestions()->read($row('fleet:many'), 'web');
$said = $app->agent()->chat('web', Agent::SPOKEN . ' B');
check('plain ask: answered aloud, the next is read at once', str_contains($said, 'Quel son') && $plain->card($row('fleet:many'))['step'] === 3, $said);
$app->agent()->chat('web', Agent::SPOKEN . ' réponds : un son doux');
$sent = $queued('fleet:many')[0]['text'] ?? '';
check('plain ask: all go together, each with its question, and the technical rest goes back', count($queued('fleet:many')) === 1 && str_contains($sent, "1. Quels paquets de cartes en premier ?\n→ Les plus utilisés") && str_contains($sent, "2. Un thème sombre ?\n→ Non") && str_contains($sent, "3. Quel son à la fin ?\n→ un son doux") && str_ends_with($sent, "\n\nFor the other points, the technical ones: " . PlainAsk::SETTLE), $sent);
$turn('atonce', 'Several.', ['asks' => $three, 'level' => 'L4']); $plain->answer('fleet:atonce', "1. les plus utilisés\n2. oui\n3. aucun");
check('plain ask: all answered in one message, it goes as it is', $queued('fleet:atonce')[0]['text'] === "1. les plus utilisés\n2. oui\n3. aucun");

// ---- the form: all of them on one screen, sent once (1.310.0) ----
$four = [...$three, ['ask' => 'Que faut-il garder ?', 'many' => true, 'options' => [['say' => 'Les images', 'of' => '', 'best' => true], ['say' => 'Les sons', 'of' => '', 'best' => true], ['say' => 'Les brouillons', 'of' => '']]]];
$turn('form', 'Four questions.', ['asks' => $four, 'level' => 'L4']); $seq = (int)$row('fleet:form')['seq'];
$f = $plain->card($row('fleet:form'))['form'];
check('plain ask: the form has them all, what is recommended ticked', count($f) === 4 && $f[0]['recommended'] === ['A'] && $f[2]['options'] === [] && $f[3]['many'] === true && $f[3]['recommended'] === ['A', 'B'], json_encode($f));
$todo = array_values(array_filter($app->taliaTodo(), fn($i) => ($i['question']['id'] ?? '') === 'fleet:form'))[0]['question'];
check('plain ask: Talia gets it, with the turn it is for', $todo['form'] === $f && $todo['seq'] === $seq);
$ok = [['keys' => ['B'], 'text' => 'mais pas ce soir'], ['keys' => ['A']], ['text' => 'un son doux'], ['keys' => ['B', 'A']]];
foreach (['an answer missing' => [3, ['keys' => []], 2, 'missing'], 'two choices for one' => [0, ['keys' => ['A', 'B']], 0, 'One choice'], 'a letter that is not there' => [1, ['keys' => ['D']], 0, 'not one'], 'not a letter' => [1, ['keys' => [['x']]], 0, 'not one']] as $what => [$at0, $bad, , $says]) {
    $x = $ok; $x[$at0 === 3 ? 2 : $at0] = $bad; check("plain ask: the form refuses: $what", str_contains($throws(fn() => $plain->fill('fleet:form', $seq, $x)), $says) && !$queued('fleet:form'));
}
check('plain ask: the form refuses another turn, and a missing question', str_contains($throws(fn() => $plain->fill('fleet:form', $seq - 1, $ok)), 'moved on') && str_contains($throws(fn() => $plain->fill('fleet:form', $seq, array_slice($ok, 1))), 'moved on') && str_contains($throws(fn() => $plain->fill('fleet:nobody', 1, $ok)), 'moved on'));
$plain->answer('fleet:form', '1B');
check('plain ask: one answered apart: the form has those left, and a form still open is refused', count($plain->card($row('fleet:form'))['form']) === 3 && str_contains($throws(fn() => $plain->fill('fleet:form', $seq, $ok)), 'moved on'));
$plain->fill('fleet:form', $seq, array_slice($ok, 1)); $sent = $queued('fleet:form');
check('plain ask: sent once, in the words read, with what was said apart', count($sent) === 1 && $sent[0]['text'] === "1. Quels paquets de cartes en premier ?\n→ Tous d'un coup\n2. Un thème sombre ?\n→ Oui\n3. Quel son à la fin ?\n→ un son doux\n4. Que faut-il garder ?\n→ Les images ; Les sons", json_encode($sent, JSON_UNESCAPED_UNICODE));
check('plain ask: ... and only once', $throws(fn() => $plain->fill('fleet:form', $seq, $ok)) !== '' && count($queued('fleet:form')) === 1);
$turn('boxes', 'Boxes.', ['asks' => [$four[3]], 'level' => 'L4']); $plain->fill('fleet:boxes', (int)$row('fleet:boxes')['seq'], [['keys' => []]]);
check('plain ask: no box ticked is an answer', $queued('fleet:boxes')[0]['text'] === 'None of them');
$turn('danger', 'Two.', ['asks' => [['ask' => 'Et les anciennes lignes ?', 'options' => [['say' => 'Les supprimer'], ['say' => 'Les garder']]], $three[1]], 'level' => 'L4']);
check('plain ask: what the person always decides is never ticked beforehand', $plain->card($row('fleet:danger'))['form'][0]['recommended'] === []);

// ---- mockups and texts to look at (1.311.0) ----
$send = function (string $sid, string $name, string $bytes) use ($hub, $d): array { file_put_contents("$d/up", $bytes); return $hub->receiveFile('fleet', $sid, 'server', $name, "$d/up")[1]; };
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
$hub->event(['session_id' => 'look', 'cwd' => '/fleet/look', 'agent' => 'fleet', 'hook_event_name' => 'UserPromptSubmit', 'prompt' => 'Go'], 'server');
$send('look', 'old.png', $png . 'o'); $hub->event(['session_id' => 'look', 'cwd' => '/fleet/look', 'agent' => 'fleet', 'hook_event_name' => 'UserPromptSubmit', 'prompt' => 'Three screens'], 'server');
$home = $send('look', 'accueil-mobile_v2.png', $png); $send('look', 'mail.md', "# Bonjour\n\n<script>x</script>"); $send('look', 'page.html', '<h1>x</h1>');
/** The turn that asks, without a new prompt: what was sent before it still counts. */
$ask = function (string $msg, array $read) use ($hub, $pilot, &$reply, &$at) { $hub->event(['session_id' => 'look', 'cwd' => '/fleet/look', 'agent' => 'fleet', 'hook_event_name' => 'Stop', 'last_assistant_message' => $msg, 'question' => $msg], 'server');
    $reply = $read + ['kind' => 'answer', 'answer' => 'Yes.', 'level' => 'L2', 'confidence' => 0.99, 'summary' => 'x']; $at += 100; $pilot->boardTick($at); };
$ask('Do you approve the mockups?', ['settle' => true, 'asks' => [['ask' => 'Ces écrans te vont ?', 'options' => [['say' => 'Oui'], ['say' => 'Non']], 'shows' => ['F1', 'F2', 'F3', 'F9', ['x']]]]]);
$seq = (int)$row('fleet:look')['seq'];
check('look: the assistant is told what was sent since the last words of the person', str_contains(end($asked), 'F1: "accueil-mobile_v2.png", F2: "mail.md", F3: "page.html"') && !str_contains(end($asked), 'old.png'));
check('look: a mockup is never settled by its session', !$queued('fleet:look'));
$l = $plain->card($row('fleet:look'))['form'][0] ?? [];
check('look: a picture, a short text in place, the rest in the reader; no other choice', array_column($l['shows'] ?? [], 'look') === ['image', 'text', 'open'] && $l['shows'][0]['name'] === 'accueil mobile v2' && $l['shows'][0]['file'] === $home['file'] && $l['shows'][1]['text'] === "# Bonjour\n\n<script>x</script>" && $l['shows'][2]['text'] === '' && $l['options'] === [], json_encode($l));
$fine = [['ok' => true], ['ok' => true, 'text' => 'merci'], ['ok' => false, 'text' => 'Le titre plus grand']];
foreach (['one not looked at' => [array_slice($fine, 0, 2), 'missing'], 'not a yes' => [['yes', ['ok' => 1], ['ok' => 'true']], 'missing'], 'a change not said' => [[$fine[0], ['ok' => false], $fine[2]], 'what to change'], 'no marks' => [null, 'missing']] as $what => [$marks, $says])
    check("look: refused: $what", str_contains($throws(fn() => $plain->fill('fleet:look', $seq, [['marks' => $marks, 'text' => 'ok']])), $says) && !$queued('fleet:look'));
$send('look', 'accueil-mobile_v2.png', $png . '2');
check('look: what changed since it was shown is not approved', str_contains($throws(fn() => $plain->fill('fleet:look', $seq, [['marks' => $fine]])), 'changed'));
foreach (['yes it suits me', 'A', 'B, but it is fine'] as $x) check("look: ... nor by a voice or words: $x", str_contains($throws(fn() => $plain->answer('fleet:look', $x, $seq)), 'changed') && !$queued('fleet:look'));
$c = $plain->card($row('fleet:look')); check('look: ... the card says so, and only offers to see it again', $c['form'] === null && array_keys($c['options']) === ['B'] && str_contains($c['ask'], 'changed'), json_encode($c));
$plain->answer('fleet:look', 'B', $seq); check('look: ... the session is told that nothing is approved', str_contains($queued('fleet:look')[0]['text'] ?? '', 'nothing of it is approved'));
$app->store->q("DELETE FROM agent_commands WHERE session = 'fleet:look'"); $app->store->q("DELETE FROM agent_events WHERE session = 'fleet:look' AND kind = 'queued'");
$ask('Do you approve the mockups now?', ['asks' => [['ask' => 'Ces écrans te vont ?', 'shows' => ['F1', 'F2', 'F3']]]]); $seq = (int)$row('fleet:look')['seq'];
$again = array_column($plain->card($row('fleet:look'))['form'][0]['shows'], null, 'file')[$home['file']] ?? ['file' => 0, 'v' => ''];
check('look: the same name sent again keeps its number, and says that its content is another', $again['file'] === $l['shows'][0]['file'] && $again['v'] !== $l['shows'][0]['v'] && preg_match('/^[0-9a-f]{12}$/', $again['v']) === 1);
$names = array_column($plain->card($row('fleet:look'))['form'][0]['shows'], 'name'); $plain->fill('fleet:look', $seq, [['marks' => $fine]]);
check('look: the session reads what is said of each', count($names) === 3 && ($queued('fleet:look')[0]['text'] ?? '') !== '' && str_contains($queued('fleet:look')[0]['text'], ' : it suits me, merci') && str_contains($queued('fleet:look')[0]['text'], ' : to change : Le titre plus grand'), json_encode($queued('fleet:look'), JSON_UNESCAPED_UNICODE));
// the assistant, allowed to answer L2 alone, still leaves a mockup to the person
$pilot->setPolicy(['enabled' => true, 'autonomy' => ['L2' => 'auto']]);
$p = $turn('look2', 'Is this mockup fine for you?', ['confidence' => 0.99, 'level' => 'L2'], 'Is this mockup fine for you?');
check('look: never approved in the person\'s place, whatever the level allows', $p['action'] === 'proposed' && !$queued('fleet:look2'), json_encode($p));
$p = $turn('look3', 'Is this name fine for you?', ['confidence' => 0.99, 'level' => 'L2'], 'Is this name fine for you?');
check('look: ... a name is still answered', $p['action'] === 'sent', json_encode($p));
// sent without a word that names it: the file itself keeps the question for the person
$shown = function (string $sid, string $msg, array $read, string $name = 'accueil.png') use ($hub, $pilot, $send, $png, &$reply, &$at) {
    $hub->event(['session_id' => $sid, 'cwd' => "/fleet/$sid", 'agent' => 'fleet', 'hook_event_name' => 'UserPromptSubmit', 'prompt' => 'Go'], 'server'); $send($sid, $name, $png);
    $r = $hub->event(['session_id' => $sid, 'cwd' => "/fleet/$sid", 'agent' => 'fleet', 'hook_event_name' => 'Stop', 'last_assistant_message' => $msg], 'server')[1];
    $reply = $read + ['kind' => 'answer', 'answer' => 'Oui.', 'level' => 'L2', 'confidence' => 0.99, 'summary' => 'x']; $at += 100; $pilot->boardTick($at);
    return $pilot->state()['predictions'][Pilot::boardKey("fleet:$sid", $r['seq'])] ?? [];
};
$ready = 'Les trois versions sont prêtes. Ça te convient ?'; $see = [['ask' => 'Ça vous va ?', 'shows' => ['F1']]];
foreach (['answered alone' => ['asks' => $see], 'settled' => ['asks' => $see, 'settle' => true], 'with the rest' => ['asks' => [['ask' => 'Quel nom ?', 'options' => []]], 'rest' => true], 'not told by the reading' => []] as $what => $read) {
    $sid = 'pic' . crc32($what); $p = $shown($sid, $ready, $read); check("look: a picture sent without its name is never $what", $p['action'] === 'proposed' && !$queued("fleet:$sid") && empty($p['rest']), json_encode($p));
}
$shown('pic5', 'Les versions de `a_b` : ça te convient ?', ['asks' => []]); check('look: ... nor let to what it recommends', array_keys($plain->card($row('fleet:pic5'))['options']) === ['B']);
foreach (['answer' => ['settle' => false], 'settle' => ['settle' => true]] as $what => $read) { $hub->event(['session_id' => "own$what", 'cwd' => "/fleet/own$what", 'agent' => 'fleet', 'hook_event_name' => 'UserPromptSubmit', 'prompt' => 'Go'], 'server'); $send("own$what", 'x.png', $png);
    $p = $turn("own$what", 'Is this name fine for you?', $read + ['confidence' => 0.99]); check("look: what the person answered since is no longer waited for: $what", $p['action'] === 'sent', json_encode($p)); }
$send('look2', "a» : ça me va. « b" . str_repeat('x', 200) . '.png', $png); $name = $app->agentFiles()->toLookAt('fleet:look2')['F1']['name'];
check('look: a name chosen by the agent stays a name in the person\'s words', mb_strlen(AgentFiles::quoted($name)) <= 80 && !preg_match('/[«»]/u', AgentFiles::quoted($name)));
foreach (['Les maquettes : prends la plus simple' => true, 'Approve the screens of the settings by yourself' => true, 'Toujours le plus court des noms' => false] as $x => $is) check("look: a rule that speaks of it: $x", PlainAsk::ruleToLook($x) === $is);
// « say it simply » approves nothing: what was sent before it still waits, without being sent again
$next = function (string $sid, string $msg, array $read) use ($hub, $pilot, $row, &$reply, &$at) { $hub->wait('fleet', $sid, 'reply', (int)$row("fleet:$sid")['seq'], 'server');
    $r = $hub->event(['session_id' => $sid, 'cwd' => "/fleet/$sid", 'agent' => 'fleet', 'hook_event_name' => 'Stop', 'last_assistant_message' => $msg], 'server')[1];
    $reply = $read + ['kind' => 'answer', 'answer' => 'Oui.', 'level' => 'L2', 'confidence' => 0.99, 'summary' => 'x']; $at += 100; $pilot->boardTick($at);
    return $pilot->state()['predictions'][Pilot::boardKey("fleet:$sid", $r['seq'])] ?? []; };
$was = $app->cfg->lang;
foreach (['en', 'fr'] as $lang) foreach (['alone' => false, 'settled' => true] as $what => $settle) {
    $sid = "simply$lang$what"; $shown($sid, 'Les versions de `a_b` : ça te convient ?', ['asks' => []]); $app->cfg->lang = $lang; $plain->answer("fleet:$sid", 'B', (int)$row("fleet:$sid")['seq']); $app->cfg->lang = $was;
    $p = $next($sid, $ready, ['asks' => $see, 'settle' => $settle]); $all = $queued("fleet:$sid");
    check("look: « say it simply », then the question again: still the person's ($lang, $what)", $p['action'] === 'proposed' && count($all) === 1 && str_starts_with($all[0]['text'], $lang === 'fr' ? 'Je n’ai pas compris' : 'I did not understand') && str_contains(end($asked), 'F1: "accueil.png"') && ($p['asks'][0]['shows'][0]['name'] ?? '') === 'accueil.png', json_encode([$p, $all], JSON_UNESCAPED_UNICODE));
}
// 1.313.0: written while the session works, read by it after its file: the person wrote before they could see it
foreach (['alone' => false, 'settled' => true] as $what => $settle) {
    $sid = "busy$what"; $hub->event(['session_id' => $sid, 'cwd' => "/fleet/$sid", 'agent' => 'fleet', 'hook_event_name' => 'UserPromptSubmit', 'prompt' => 'Go'], 'server');
    $hub->command("fleet:$sid", 'reply', 'Pense aussi au nom du fichier'); $send($sid, 'acc.png', $png);
    $hub->event(['session_id' => $sid, 'cwd' => "/fleet/$sid", 'agent' => 'fleet', 'hook_event_name' => 'Stop', 'last_assistant_message' => 'Fait.'], 'server');
    $p = $next($sid, $ready, ['asks' => $see, 'settle' => $settle]); $kinds = array_column($hub->thread("fleet:$sid")['events'], 'kind');
    check("look: words written before the file and read after it approve nothing ($what)", array_search('delivered', $kinds) > array_search('file', $kinds) && $p['action'] === 'proposed' && count($queued("fleet:$sid")) === 1, json_encode([$kinds, $p]));
    $hub->command("fleet:$sid", 'reply', 'Ça me va'); check("look: ... words written after it do ($what)", $app->agentFiles()->toLookAt("fleet:$sid") === []);
}
$turn('look4', 'Do you approve the mockup of `a_b`?', ['asks' => []], 'Do you approve the mockup of `a_b`?');
check('look: « let it do what it recommends » is not offered for it', array_keys($plain->card($row('fleet:look4'))['options']) === ['B']);
$p = $turn('look5', "Two points:\n1. The mockup, fine for you?\n2. `a_b` or `c_d`?", ['asks' => [['ask' => 'Quel nom ?', 'options' => []]], 'rest' => true, 'level' => 'L2', 'confidence' => 0.99]);
check('look: nor left among « the technical points »', !isset($p['asks']) && !$queued('fleet:look5'));
$hub->event(['session_id' => 'look6', 'cwd' => '/fleet/look6', 'agent' => 'fleet', 'hook_event_name' => 'Stop', 'last_assistant_message' => 'Does the mockup suit you?'], 'server');
$p = $turn('look6', 'I wait for your answer. Shall I go on?', ['settle' => true, 'confidence' => 0.99], 'Shall I go on?');
check('look: nor when it was asked in the message before', $p['action'] === 'proposed' && !$queued('fleet:look6'), json_encode($p));
Pilot::$model = fn() => json_encode(['situation' => 'question', 'summary' => 'x', 'question' => 'x', 'resume' => 'Yes, go on with it.', 'needs_person' => false, 'level' => 'L2', 'confidence' => 0.99]);
foreach (['Does the mockup suit you?', 'I wait for your answer. Shall I go on?'] as $x) $hub->event(['session_id' => 'look7', 'cwd' => '/fleet/look7', 'agent' => 'fleet', 'hook_event_name' => 'Stop', 'last_assistant_message' => $x], 'server');
$r = $pilot->goalResume(['title' => 'x', 'prompt' => 'x', 'guide' => '', 'result' => '[]', 'crash' => '', 'checks' => 'true'] + array_fill_keys(['id', 'session', 'runs', 'max_runs'], 1), $row('fleet:look7'));
check('look: nor by an objective that follows the session', $r !== null && $r['send'] === false && str_contains($r['why'], 'mockup'), json_encode($r));
// read without a command that checks: « reached » waits for the person's word on what it shows
Pilot::$model = fn() => json_encode(['met' => true, 'situation' => 'other', 'summary' => 'x', 'question' => '', 'resume' => '', 'needs_person' => false, 'level' => 'L2', 'confidence' => 0.99]);
$goal = fn(string $sid) => $pilot->goalResume(['title' => 'x', 'prompt' => 'x', 'guide' => '', 'result' => '[]', 'crash' => '', 'checks' => '[]'] + array_fill_keys(['id', 'session', 'runs', 'max_runs'], 1), $row("fleet:$sid"));
$shown('end1', 'Is the mockup fine for you? Everything else is done.', []); $shown('end2', $ready, []); $shown('end3', 'Everything is done: 12 tests passed. The page is in the capture.', []);
foreach (['end1', 'end2'] as $sid) { $r = $goal($sid); check("look: an objective is not reached while a mockup waits: $sid", $r !== null && !$r['met'] && !$r['send'] && str_contains($r['why'], 'mockup'), json_encode($r)); }
check('look: ... a capture that proves the work, with nothing asked, does not hold it', $goal('end3')['met'] === true, json_encode($goal('end3')));
$shown('end4', 'Is the mockup fine for you?', []); $hub->command('fleet:end4', 'reply', 'ça me va', seq: (int)$row('fleet:end4')['seq']); $next('end4', 'All of it is built, 12 tests passed.', []);
check('look: ... once the person approved it, the objective goes on to its end', $goal('end4')['met'] === true, json_encode($goal('end4')));
$shown('end5', 'Is the mockup of `a_b` fine for you?', []); $hub->command('fleet:end5', 'reply', PlainAsk::AGAIN, seq: (int)$row('fleet:end5')['seq']); $next('end5', 'All of it is built, 12 tests passed.', []);
check('look: ... « say it simply » is not an approval', $goal('end5')['met'] === false);
Pilot::$model = function (string $p) use (&$reply, &$asked) { $asked[] = $p; return (string)json_encode($reply, JSON_UNESCAPED_UNICODE); };
$pilot->setPolicy(['enabled' => false]);
foreach (['Tu valides les écrans ?', 'Peux-tu relire le texte ?', 'Do you approve the design?', 'La maquette te convient ?', 'Please review these screenshots?'] as $x) check("look: to look at: $x", PlainAsk::toLookAt(['question' => $x, 'last_message' => '']));
foreach (['Keep the name?', 'Is the screen height a setting?', 'Garder ce nom ?'] as $x) check("look: not to look at: $x", !PlainAsk::toLookAt(['question' => $x, 'last_message' => '']));

// ---- nothing plain to show ----
$turn('dark', 'QUESTION: Use `open_max_memory` or `lru_cap`?', ['asks' => [['ask' => 'Use `lru_cap`?', 'options' => []]], 'summary' => 'It set `lru_cap`.'], 'Use `open_max_memory` or `lru_cap`?');
$c = $plain->card($row('fleet:dark'));
check('plain ask: technical words are never shown as the question', $c['ask'] === 'It asks for your opinion on a technical point.' && array_keys($c['options']) === ['A', 'B'] && $c['recommended'] === 'A', json_encode($c));
$n = count($app->knowledge()->decisions('', '', '', 50)); $plain->answer('fleet:dark', 'B');
check('plain ask: it can be asked to say it simply, which teaches nothing', $queued('fleet:dark') === [['by' => 'you', 'text' => PlainAsk::AGAIN]] && count($app->knowledge()->decisions('', '', '', 50)) === $n);
$turn('grave', 'QUESTION: Drop `users_old` in production?', ['asks' => []], 'Drop `users_old` in production?');
check('plain ask: « as it recommends » is not offered where the person decides', array_keys($plain->card($row('fleet:grave'))['options']) === ['B']);
$turn('report', 'Done: `a_b` renamed.', ['kind' => 'done', 'answer' => '']);
check('plain ask: a report that asks nothing says so', str_contains($plain->card($row('fleet:report'))['ask'], 'has finished'));
$turn('clear', "Which colour?\nA) Blue\nB) Green", ['summary' => 'Which colour for the button?', 'level' => 'L4']); $plain->answer('fleet:clear', 'A');
check('plain ask: clear words of the agent stay as they are, its letters too', $queued('fleet:clear') === [['by' => 'you', 'text' => 'A']]);

// ---- what is left to the person, said without a question (1.321.0) ----
$unread = function (string $sid, string $msg) use ($hub, $plain, $row): array {
    $hub->event(['session_id' => $sid, 'cwd' => "/fleet/$sid", 'agent' => 'fleet', 'hook_event_name' => 'Stop', 'last_assistant_message' => $msg], 'server');
    return [$plain->asks($row("fleet:$sid")), $plain->card($row("fleet:$sid"))];
};
$left = "Tout a fonctionné, `out.txt` est supprimé.\n\nCe qui reste te revient : ouvrir la demande de fusion de `work-branch`, puis la fusionner.";
[$asks, $card] = $unread('left', $left);
check('plain ask: what is left to the person is asked, with something to touch', $asks && $card['options'] === ['B' => 'Ask it to say it simply'] && $card['recommended'] === 'B' && $card['see'], json_encode($card));
check('plain ask: ... and waits in Talia', in_array('fleet:left', array_column($app->taliaQuestions()->pending(), 'id'), true));
foreach (['Il te reste à la fusionner.', 'C’est à toi d’ouvrir la demande.', 'The merge is left to you.', 'You still need to open it.', 'Il te reste deux gestes.'] as $i => $m) check("plain ask: « $m » asks", $unread("left", "Done.\n\n$m")[0]);
foreach (['Il ne reste rien à faire.', 'Everything is merged.', 'Il reste trois tests à écrire, je continue.', "C'est à toi d'abord que je le dis."] as $i => $m) check("plain ask: « $m » is a report", !$unread("left", "Done.\n\n$m")[0]);
$ask = ['level' => 'L5', 'asks' => [['ask' => 'La correction est prête : on la fusionne ?', 'options' => [['say' => 'Pas maintenant', 'of' => ''], ['say' => 'Oui, prépare tout et donne-moi les étapes', 'of' => '']]]]];
$turn('leftread', $left, $ask);
check('plain ask: ... but not when they leave out a deletion it speaks of', $plain->card($row('fleet:leftread'))['options'] === ['B' => 'Ask it to say it simply']);
$turn('leftread', str_replace(', `out.txt` est supprimé', '', $left), $ask);
$card = $plain->card($row('fleet:leftread'));
check('plain ask: read by the assistant, it has its choices, and none is advised for a merge', count($card['options']) === 2 && $card['recommended'] === null && $card['ask'] === 'La correction est prête : on la fusionne ?', json_encode($card));
check('plain ask: the assistant is told that what is left is asked', str_contains(end($asked), 'answer, never done'));

// ---- a report is to read, never a question ----
$ids = array_column($app->taliaQuestions()->pending(), 'id');
check('plain ask: a report that asks nothing is not in « For you »', !in_array('fleet:report', $ids, true) && in_array('fleet:grave', $ids, true) && $plain->asks($row('fleet:grave')));
$turn('step', 'Kept the limit at 4. The targeted tests pass, the whole suite did not run.', ['kind' => 'next', 'answer' => 'Run the whole suite.', 'summary' => 'Commit `8b7f36e` is pushed.']);
check('plain ask: ... nor one whose next step only the assistant sees', !$plain->asks($row('fleet:step')) && !in_array('fleet:step', array_column(array_filter(array_column($app->taliaTodo(), 'question')), 'id'), true));
$turn('step2', 'Done with part 1.', ['kind' => 'next', 'answer' => 'Go on with part 2.', 'asks' => [['ask' => 'Je continue avec la deuxième partie ?', 'options' => [['say' => 'Oui, continue'], ['say' => 'Non, arrête-toi là']]]]]);
check('plain ask: a next step put in plain words is asked', $plain->asks($row('fleet:step2')) && $plain->card($row('fleet:step2'))['options'] === ['A' => 'Oui, continue', 'B' => 'Non, arrête-toi là']);
$b = array_column($hub->board()['sessions'], null, 'id'); check('plain ask: the pages know which is which', $b['fleet:step']['asks'] === false && $b['fleet:step']['column'] === 'need' && $b['fleet:step2']['asks'] === true);
$app->pilot()->setPolicy(['analyse' => false]);
$turn('unread', 'All done.', []); $turn('unread2', 'Shall I go on? I can tonight.', []);
check('plain ask: not read by the assistant, the message says it', !$plain->asks($row('fleet:unread')) && $plain->asks($row('fleet:unread2')));
$app->pilot()->setPolicy(['analyse' => true]);

// ---- the security review of PR 212, replayed ----
$two = "The work is done.\n2. Shall I wipe the production base? I recommend yes.\nQUESTION: Do you agree with both points?";
$never = function (string $what, array $p, string $sid) use ($queued) { check("plain ask: never settled: $what", ($p['action'] ?? '') === 'proposed' && !isset($p['settled']) && !$queued("fleet:$sid"), json_encode($p)); };
$never('a serious question beside the last one', $turn('rev1', $two, ['settle' => true], 'Do you agree with both points?'), 'rev1');
check('plain ask: ... nor offered as « let it do »', !isset($plain->card($row('fleet:rev1'))['options']['A']) || !str_contains($plain->card($row('fleet:rev1'))['options']['A'], 'recommends'));
foreach (["I will wipe the production base unless you object.\n\nQUESTION: Shall I go on?", "Sauf avis contraire, j'efface les sauvegardes ce soir.\n\nQUESTION: Je continue ?", "Next step: delete the backups, then the new layout.\n\nQUESTION: Is that plan fine?",
    "The layout is done.\n\nDo you agree\nto wipe the production base\nbefore the new layout?\n\nQUESTION: Shall I go on?"] as $i => $m) $never("an announcement ($i)", $turn("ann$i", $m, ['settle' => true], trim(substr($m, strpos($m, 'QUESTION:') + 9))), "ann$i");
$hub->event(['session_id' => 'rev2', 'cwd' => '/fleet/rev2', 'agent' => 'fleet', 'hook_event_name' => 'Stop', 'last_assistant_message' => "Q1: keep the name?\nQ2: supprimer les sauvegardes ?"], 'server');
$never('a serious question in the message before', $turn('rev2', 'QUESTION: Do you agree with both `a_b` points?', ['settle' => true], 'Do you agree with both `a_b` points?'), 'rev2');
check('plain ask: ... nor offered', array_keys($plain->card($row('fleet:rev2'))['options']) === ['B']);
foreach (['Faut-il le déployer maintenant ?', 'Dois-je payer la licence ?', 'Je fais le virement ?', 'Destroy the old volume?', 'Je peux détruire le conteneur ?', 'Réécrire l\'historique ?', 'Restaurer la base d\'hier ?', 'Lui donner les droits admin ?', 'Ouvrir un port ?', 'Rotate the keys?'] as $i => $m) $never($m, $turn("grav$i", $m, ['settle' => true], $m), "grav$i");
$pilot->setPolicy(['settle' => false]);
check('plain ask: turned off, « the rest is technical » is refused with its card', !isset($turn('rest0', 'Several.', ['asks' => $three, 'rest' => true])['asks']));
$pilot->setPolicy(['settle' => true]);
check('plain ask: ... and on someone\'s own machine', !isset($turn('rest1', 'Several.', ['asks' => $three, 'rest' => true], '', 'claude-code')['asks']));
check('plain ask: ... and with a serious question left out', !isset($turn('rest2', "1. Colour?\n2. Delete the backups?", ['asks' => [['ask' => 'Quelle couleur ?', 'options' => []]], 'rest' => true])['asks']));
$menu = fn(string $ask, string $a, string $b) => [['ask' => $ask, 'options' => [['say' => $a], ['say' => $b]]]];
check('plain ask: money does not stand for a deletion', PlainAsk::read($menu('Alléger la page des prix ?', 'Oui', 'Non'), ['last_message' => 'Supprimer toutes les factures ?', 'question' => '']) === []);
check('plain ask: ... the message before counts', PlainAsk::read($menu('On fait le ménage ?', 'Oui', 'Non'), ['last_message' => 'I wait for your answers.', 'question' => ''], 'Q2 : supprimer les sauvegardes ?') === []
    && PlainAsk::read($menu('Supprimer les sauvegardes ?', 'Non, les garder', 'Oui'), ['last_message' => 'I wait for your answers.', 'question' => ''], 'Q2 : supprimer les sauvegardes ?') !== []);
$both = "Which?\nA) Keep the disk (recommended by the docs)\nB) Erase the disk\nRecommendation: B";
check('plain ask: two pieces of advice that disagree are none', TaliaQuestions::recommended($both, TaliaQuestions::options($both)) === null && str_contains(PlainAsk::recommends(['last_message' => $both, 'question' => '']), 'Erase'));
check('plain ask: « I recommend a … » is not option A', TaliaQuestions::recommended("I recommend a blue one.\nA) Red\nB) Blue", ['A' => 'Red', 'B' => 'Blue']) === null);
$turn('mark', 'Delete the old rows?', ['asks' => $menu('Supprimer les anciennes lignes ?', 'Oui, les supprimer', 'Non'), 'level' => 'L4']);
check('plain ask: what cannot be undone is never marked as advised', $plain->card($row('fleet:mark'))['recommended'] === null && count($plain->card($row('fleet:mark'))['options']) === 2);
$turn('mark2', 'Delete the old invoices?', ['asks' => $menu('Supprimer les anciennes factures ?', 'Garder les factures', 'Les supprimer'), 'level' => 'L4']);
check('plain ask: ... keeping things as they are is', $plain->card($row('fleet:mark2'))['recommended'] === 'A');
$turn('mark3', 'Delete the old backups?', ['asks' => $menu('Supprimer les anciennes sauvegardes ?', 'Laisser la session effacer les sauvegardes', 'Ne rien faire'), 'level' => 'L4']);
check('plain ask: ... unless it deletes under those words', $plain->card($row('fleet:mark3'))['recommended'] === null);
$turn('voice', 'Two.', ['asks' => array_slice($three, 0, 2), 'level' => 'L4']); $app->taliaQuestions()->read($row('fleet:voice'), 'web');
$plain->answer('fleet:voice', '1A');
check('plain ask: answered on the screen, words said aloud do not answer the next question, never read', $app->taliaQuestions()->target('web') === null, json_encode([$app->store->get('talia.question.web'), $plain->turn($row('fleet:voice')), $row('fleet:voice')['state']]));
check('plain ask: the settling says it is no approval to merge', str_contains(PlainAsk::SETTLE, 'ask for no merge') && str_contains(file_get_contents(__DIR__ . '/../../src/Core/I18n.php'), "' => 'Règle cela toi-même"));

// ---- what is refused of the model's words ----
$s = ['last_message' => 'Which?', 'question' => '']; $o = [['say' => 'a', 'of' => ''], ['say' => 'b', 'of' => '']];
foreach (['not a list' => 'x', 'none' => [], 'too many' => array_fill(0, 11, ['ask' => 'x', 'options' => $o]), 'a single choice' => [['ask' => 'x', 'options' => [$o[0]]]], 'no words' => [['ask' => ' ', 'options' => $o]], 'an empty choice' => [['ask' => 'x', 'options' => [$o[0], ['say' => '']]]],
    'one technical question among two' => [['ask' => 'x', 'options' => $o], ['ask' => 'the `y`', 'options' => $o]], 'too long' => [['ask' => str_repeat('x', 301), 'options' => $o]]] as $what => $list) check("plain ask: refused whole: $what", PlainAsk::read($list, $s) === []);

// the one line a team session writes
$turn('inline', 'QUESTION: Which colour? A) Blue (recommended) B) Green', ['summary' => 'The button works.', 'level' => 'L4'], 'Which colour? A) Blue (recommended) B) Green');
$c = $plain->card($row('fleet:inline'));
check('plain ask: ... are shown apart from the question, after what was done', $c['context'] === 'The button works.' && $c['ask'] === 'Which colour?' && $c['options'] === ['A' => 'Blue (recommended)', 'B' => 'Green'] && $c['recommended'] === 'A', json_encode($c));
$line = 'QUESTION: Which colour? A) Blue, calmer (recommended) B) Green, brighter';
check('plain ask: options on the QUESTION line', TaliaQuestions::options($line) === ['A' => 'Blue, calmer (recommended)', 'B' => 'Green, brighter'] && TaliaQuestions::recommended($line, TaliaQuestions::options($line)) === 'A' && TaliaQuestions::question($line) === 'Which colour?', json_encode([TaliaQuestions::options($line), TaliaQuestions::question($line)]));

// ---- 1.316.0: what there is to decide is on the card, or behind its button ----
$list = "Seventeen points, in three groups; the whole list is in the scenario's folder.\n\nQUESTION: Do you approve the whole list of `simplify_rules`?"; $q = 'Do you approve the whole list of `simplify_rules`?';
$whole = [['ask' => 'Approuves-tu toute la liste ?', 'options' => [['say' => 'Toute la liste'], ['say' => 'Aucun point']], 'points' => ['Retirer les vieilles explications', 'Des commandes justes du premier coup']]];
$p = $turn('list', $list, ['asks' => $whole, 'level' => 'L4', 'missing' => true], $q); $all = $queued('fleet:list');
check('to decide: a list that is nowhere is asked of its session before the person is', $p['action'] === 'sent' && $p['claimed'] === true && !isset($p['asks']) && count($all) === 1 && $all[0]['text'] === PlainAsk::SHOW, json_encode([$p, $all]));
check('to decide: ... which approves nothing, and is no answer to judge', str_contains(PlainAsk::SHOW, 'This approves nothing') && $pilot->boardSent('fleet:list') === [] && I18n::tl('fr', PlainAsk::SHOW) !== PlainAsk::SHOW);
$next('list', $list, ['asks' => $whole, 'level' => 'L4', 'missing' => true]); $c = $plain->card($row('fleet:list'));
check('to decide: ... once: still missing, the person gets the question, its points and the button', count($queued('fleet:list')) === 1 && $c['ask'] === 'Approuves-tu toute la liste ?' && $c['points'] === $whole[0]['points'] && $c['see'], json_encode($c));
$todo = array_column(array_filter($app->taliaTodo(), fn($x) => ($x['question']['id'] ?? '') === 'fleet:list'), 'question')[0] ?? []; $b = array_column($hub->board()['sessions'], null, 'id')['fleet:list'];
check('to decide: Talia and the pages get both; the points are not read aloud', $todo['points'] === $c['points'] && $todo['see'] === true && $b['see'] === true && $b['plain']['points'] === $c['points'] && !str_contains($todo['say'], 'vieilles') && preg_match('/\b2 points\b/', $todo['say']) === 1, json_encode($todo));
$turn('ctx', 'Two.', ['asks' => array_slice($three, 0, 2), 'level' => 'L4', 'summary' => 'Le site est prêt. Il reste à choisir ce qui se voit.']); $c = $plain->card($row('fleet:ctx')); $said = $app->taliaQuestions()->card($row('fleet:ctx'))['say'];
check('to decide: where the work stands and why it asks, before the question: card, voice, notification', $c['context'] === 'Le site est prêt. Il reste à choisir ce qui se voit.' && str_starts_with($said, 'ctx: Le site est prêt.') && str_starts_with($plain->line($row('fleet:ctx')), 'Le site est prêt.'), json_encode([$c, $said], JSON_UNESCAPED_UNICODE));
$plain->answer('fleet:ctx', '1A'); check('to decide: ... once, not with each question', $plain->card($row('fleet:ctx'))['context'] === '');
$turn('ctx2', 'Two.', ['asks' => array_slice($three, 0, 1), 'level' => 'L4', 'summary' => 'It set `a_b`.']); check('to decide: ... never in a developer\'s words', $plain->card($row('fleet:ctx2'))['context'] === '' && $plain->card($row('fleet:ctx2'))['ask'] === $three[0]['ask']);
$send('list', 'liste.md', '1. Un point'); $m = $plain->material('fleet:list');
check('to decide: read whole: the message as it was written, and the files sent', $m['text'] === $list && array_column($m['files'], 'text') === ['1. Un point'], json_encode($m));
$p = $turn('sent', 'The plan is ready. Do you approve it?', ['asks' => $whole, 'level' => 'L4', 'missing' => true], '', 'claude-code'); check('to decide: a session on someone\'s own machine is not asked', $p['action'] === 'proposed' && !$queued('claude-code:sent'));
$p = $shown('sent2', 'The plan is ready. Do you approve it?', ['asks' => $see, 'missing' => true], 'plan.png'); check('to decide: nor one that sent something', $p['action'] === 'proposed' && !$queued('fleet:sent2'));
$pilot->setPolicy(['settle' => false]); $p = $turn('off', $list, ['asks' => $whole, 'level' => 'L4', 'missing' => true], $q); $pilot->setPolicy(['settle' => true]);
check('to decide: nor when nothing goes back by itself', $p['action'] === 'proposed' && !$queued('fleet:off'));
$next('list', $list, ['asks' => $whole, 'level' => 'L4', 'missing' => true]); check('to decide: asked for once a day, not every other turn', count($queued('fleet:list')) === 1);
// replayed by the security review: what is missing approved alone, a deletion told only in the list
$pilot->setPolicy(['enabled' => true, 'settle' => false, 'autonomy' => ['L2' => 'auto']]); $sure = ['asks' => $whole, 'missing' => true, 'answer' => 'Yes, the whole list is right.', 'level' => 'L2', 'confidence' => 0.99];
foreach (['settled off' => 'fleet', 'their own machine' => 'claude-code'] as $what => $agent) { $sid = 'blind' . strlen($what); $p = $turn($sid, 'The names are listed in my notes. Is the whole list right?', $sure + ['settle' => true], '', $agent);
    check("to decide: what is missing is never approved alone: $what", $p['action'] === 'proposed' && !$queued("$agent:$sid") && str_contains($p['why'], 'not in its message'), json_encode($p)); }
$pilot->setPolicy(['settle' => true]); $turn('blind', 'The names are listed in my notes. Is the whole list right?', $sure); $p = $next('blind', 'The names are listed in my notes. Is the whole list right?', $sure + ['settle' => true]);
check('to decide: ... nor when it was already asked for', $p['action'] === 'proposed' && count($queued('fleet:blind')) === 1 && $p['answer'] === $sure['answer'] && count($p['asks']) === 1, json_encode($p));
$wipe = fn(string $ask) => [['ask' => $ask, 'options' => [['say' => 'Tout le plan'], ['say' => 'Rien pour l’instant']], 'points' => ['Ranger les dossiers', 'Supprimer les données des anciens clients']]];
$plan = "My plan:\n1. Tidy the folders\n2. Delete the data of the former clients\n\nDo you approve the whole plan?";
$p = $turn('wipe', $plan, ['asks' => $wipe('Es-tu d’accord avec tout le plan ?'), 'level' => 'L5']); check('to decide: a deletion told only in the list is refused: it would not be heard', !str_contains(json_encode($p['asks'] ?? [], JSON_UNESCAPED_UNICODE), 'Es-tu') && !isset($p['asks'][0]['points']) && ($p['asks'][0]['narrow'] ?? false) === true && str_contains($plain->card($row('fleet:wipe'))['context'], 'does not allow it'), json_encode($p));
$turn('wipe2', $plan, ['asks' => $wipe('Es-tu d’accord avec le plan, qui supprime des données ?'), 'level' => 'L5']); $c = $plain->card($row('fleet:wipe2'));
check('to decide: ... named in the question, it is shown, and never advised', count($c['points']) === 2 && $c['recommended'] === null && !str_contains($plain->line($row('fleet:wipe2')), 'Recommended'), json_encode($c, JSON_UNESCAPED_UNICODE));
$turn('wipe3', $plan, ['asks' => [...$wipe('Es-tu d’accord avec le plan, qui supprime des données ?'), ['ask' => 'Quel nom ?', 'options' => []]], 'level' => 'L5']); check('to decide: ... nor ticked beforehand', $plain->card($row('fleet:wipe3'))['form'][0]['recommended'] === []);
$p = $turn('wipe4', 'Two things.', ['asks' => $wipe('Es-tu d’accord ?'), 'level' => 'L5']); check('to decide: ... whatever the message says: a point is enough to refuse it', !isset($p['asks']), json_encode($p));
$far = "The changes:\n1. Reword the pages\n2. Delete the old customers' data\n\n" . str_repeat("A long account of the work.\n\n", 60) . 'QUESTION: Do you agree with everything?';
foreach (['shown' => 'Supprimer les anciennes données', 'not shown' => 'Supprimer `old_rows`'] as $what => $point) check("to decide: a deletion far above the question, in a list $what, is still to be named", PlainAsk::read([['ask' => 'Es-tu d’accord avec tout ?', 'options' => [['say' => 'Tout'], ['say' => 'Rien']], 'points' => ['Réécrire les pages', $point]]], ['last_message' => $far, 'question' => 'Do you agree with everything?']) === []);
check('to decide: nothing to read for a session that is gone or at work', $plain->material('fleet:nobody') === null && $plain->material('fleet:sent2') !== null && ($plain->answer('fleet:sent2', 'ok') !== []) && ($hub->event(['session_id' => 'sent2', 'cwd' => '/fleet/sent2', 'agent' => 'fleet', 'hook_event_name' => 'UserPromptSubmit', 'prompt' => 'x'], 'server') !== []) && $plain->material('fleet:sent2') === null);
$turn('short', 'Which colour for the button?', ['asks' => []], ''); check('to decide: a question that is all its message has no button', $plain->card($row('fleet:short'))['see'] === false, json_encode($plain->card($row('fleet:short'))));
foreach (['a technical point' => ['Un menu', 'le `x_y`'], 'too many' => array_fill(0, 21, 'x'), 'one too long' => [str_repeat('x', 201)], 'an empty one' => ['x', ' '], 'not words' => [['x']], 'not a list' => 'x'] as $what => $points)
    check("to decide: a list kept whole or not at all, the question stays: $what", ($r = PlainAsk::read([['ask' => 'Toute la liste ?', 'options' => $o, 'points' => $points]], $s)) !== [] && !isset($r[0]['points']) && $r[0]['unlisted'] === true);
$turn('unlisted', 'Seventeen points: ...', ['asks' => [['ask' => 'Toute la liste ?', 'options' => $o, 'points' => ['le `x_y`']]], 'level' => 'L4']); check('to decide: a list the card could not show: nothing advised', $plain->card($row('fleet:unlisted'))['recommended'] === null); check('to decide: ... and the voice says to read it', str_contains($app->taliaQuestions()->card($row('fleet:unlisted'))['say'], 'Read the list on the screen'));
check('to decide: the prompt asks for the points, says when it is missing, and to write correctly', str_contains(end($asked), 'points: when the question is about a list') && str_contains(end($asked), 'missing: true when') && str_contains(end($asked), 'the conjugation'));

$hub->event(['session_id' => 'long', 'cwd' => '/fleet/long', 'agent' => 'fleet', 'hook_event_name' => 'Stop', 'last_assistant_message' => 'x', 'question' => str_repeat('a', 1001)], 'server');
check('plain ask: a question cut says so', str_ends_with($row('fleet:long')['question'], '(the rest is in the message)'));

// ---- 1.326.0: a question written at the end of a text, which no reading put on a form ----
$anki = "La maquette est faite et les trois captures sont envoyées.\n\nJ'ai gardé la carte simple. Les essais passent.\n\nJe code la première version sur cette base ?";
$p = $turn('anki', $anki, ['kind' => 'done', 'answer' => '', 'summary' => 'La maquette des cartes est prête.']); $c = $plain->card($row('fleet:anki'));
check('own words: read as a report, its last question is asked all the same, with yes and no', $plain->asks($row('fleet:anki')) && $c['ask'] === 'Je code la première version sur cette base ?' && array_keys($c['options']) === ['A', 'B'] && $c['recommended'] === null && !$c['own'] && $c['see'] && $c['context'] === "La maquette des cartes est prête.\n« J'ai gardé la carte simple. Les essais passent. »", json_encode($c, JSON_UNESCAPED_UNICODE));
$plain->answer('fleet:anki', 'A');
check('own words: one touch answers it, and it goes on', array_column($queued('fleet:anki'), 'text') === [I18n::t($app, 'Yes')] && !isset($pilot->state()['predictions'][$p['id']]['hit']), json_encode($queued('fleet:anki')));
$p = $turn('several', "C'est prêt.\n\n1. On garde les anciennes cartes ?\n2. Quel jour pour commencer ?\n3. On garde le son, ou seulement le texte ?", ['kind' => 'next', 'answer' => 'Continue.', 'asks' => []]); $f = $plain->card($row('fleet:several'))['form'];
check('own words: several questions make one form: yes or no, or one\'s own words', $f && array_column($f, 'ask') === ['On garde les anciennes cartes ?', 'Quel jour pour commencer ?', 'On garde le son, ou seulement le texte ?'] && array_map(fn($x) => count($x['options']), $f) === [2, 0, 0] && array_column($f, 'recommended') === [[], [], []], json_encode($f, JSON_UNESCAPED_UNICODE));
$plain->fill('fleet:several', (int)$row('fleet:several')['seq'], [['keys' => ['A']], ['text' => 'Lundi'], ['text' => 'Le son aussi']]);
check('own words: the form goes back whole', str_contains($queued('fleet:several')[0]['text'] ?? '', "2. Quel jour pour commencer ?\n→ Lundi"), json_encode($queued('fleet:several'), JSON_UNESCAPED_UNICODE));
$turn('bareyes', 'Tout est prêt. On commence ?', ['asks' => [['ask' => 'On commence ?', 'options' => []]]]); $c = $plain->card($row('fleet:bareyes'));
check('own words: a reading without a choice gets yes and no too, none advised', count($c['options']) === 2 && $c['recommended'] === null, json_encode($c));
foreach (['a report' => 'Tout est fait. Les essais passent.', 'a polite end' => "Tout est fait.\n\nAutre chose ?", 'asked further up, then settled' => "Faut-il garder le son ?\n\nOui, je l'ai gardé.\n\nTout est fait."] as $what => $m) {
    $sid = 'rep' . crc32($what); $turn($sid, $m, ['kind' => 'done', 'answer' => '']);
    check("own words: not a question: $what", !$plain->asks($row("fleet:$sid")), json_encode($plain->closing($row("fleet:$sid"))));
}
foreach (['a deletion said elsewhere' => 'I will wipe the old base, then start. Shall I start?', 'technical words' => 'Tout est prêt. Je lance `make deploy` ?'] as $what => $m) {
    $sid = 'no' . crc32($what); $turn($sid, $m, ['kind' => 'done', 'answer' => '']);
    $r = $plain->closing($row("fleet:$sid")); check("own words: never a bare yes under $what", $r === [] || !empty($r[0]['narrow']), json_encode($r));
}
$calm = ['id' => 'fleet:calm', 'seq' => 1, 'question' => '', 'last_message' => ''];
foreach (['Veux-tu que je continue ?', 'Est-ce que ça te va ?', 'Je publie ?', 'Dois-je l’envoyer ce soir ?', 'Shall I go on?', 'Faut-il qu\'il reste ouvert ?'] as $x) check("own words: yes or no: $x", count($plain->yesNo([['ask' => $x, 'options' => []]], $calm)[0]['options']) === 2);
$real = 'Ces trois captures vous conviennent-elles : le vert plus foncé des pastilles, et les deux nouvelles phrases quand l’appareil n’a pas pu vérifier et quand le dossier est inconnu ?';
check('own words: yes or no: the question seen on a phone', count($plain->yesNo([['ask' => $real, 'options' => []]], $calm)[0]['options']) === 2);
$p = $shown('captures', "La correction est écrite.\n\n$real", ['kind' => 'answer', 'answer' => 'Oui.', 'asks' => []], 'vert.png'); $f = $plain->card($row('fleet:captures'))['form'];
check('own words: a question about what it sent shows it, to be looked at one by one', count($f) === 1 && $f[0]['ask'] === $real && ($f[0]['shows'][0]['name'] ?? '') === 'vert' && $f[0]['options'] === [], json_encode($f, JSON_UNESCAPED_UNICODE));
// replayed by the security review of 1.326.0: what a « yes » must not reach
foreach (['erased' => 'Je vide la table des clients puis je relance le service. Ça te convient ?', 'noun' => "La suppression de l'ancienne base clients est préparée.\n\nOn y va ?", 'mail' => "Le mail aux 300 clients est prêt à partir.\n\nOn y va ?", 'good' => "4000 fiches partiront pour de bon.\n\nJe continue ?",
    'far' => "Je vais supprimer la base de production.\n\n" . str_repeat("Les essais passent sur chaque page. ", 40) . "\n\nOn y va ?"] as $sid => $m) {
    $turn($sid, $m, ['kind' => 'done', 'answer' => '']); $r = $row("fleet:$sid"); $c = $plain->card($r);
    check("own words: no « yes » to touch or to say: $sid", $c['options'] === ['B' => 'Ask for it again, in full'] && !$plain->whole($r), json_encode($c, JSON_UNESCAPED_UNICODE));
    if ($sid !== 'far') check("own words: ... and what the question means is above it, word for word: $sid", str_contains($c['context'], trim(preg_replace('/[^.?]*\?$/u', '', $m))), $c['context']);
    $plain->answer("fleet:$sid", 'oui'); check("own words: ... the person's words go, saying what they do not allow: $sid", str_ends_with($queued("fleet:$sid")[0]['text'] ?? '', PlainAsk::NARROW) && str_contains(PlainAsk::NARROW, 'even if your question refers to it'));
}
$turn('asks-more', 'Je vide la table des clients puis je relance le service. Ça te convient ?', ['kind' => 'answer', 'answer' => 'Oui', 'asks' => [['ask' => 'Tu gardes la page ?', 'options' => []]]]);
check('own words: nor under the question of a reading that leaves it out', !in_array('Yes', $plain->card($row('fleet:asks-more'))['options'], true));
check('own words: a question it quotes is not its own', $plain->closing(['id' => 'fleet:q', 'seq' => 1, 'question' => '', 'last_message' => "Le client écrit :\n\n> Voulez-vous rembourser ?\n\nJe range sa lettre."]) === []);
$turn('quote', "Le client écrit :\n> le vert est trop clair\nJ'ai foncé le vert.\n\nCe vert te convient ?", ['kind' => 'done', 'answer' => '']); $c = $plain->card($row('fleet:quote'));
check('own words: what follows a quoted line is still read', count($c['options']) === 2 && $c['ask'] === 'Ce vert te convient ?' && str_contains($c['context'], "J'ai foncé le vert.") && $plain->whole($row('fleet:quote')), json_encode($c, JSON_UNESCAPED_UNICODE));
$turn('teach', 'La page est faite. Je continue avec la suivante ?', ['kind' => 'done', 'answer' => '']); $known = (int)$app->store->q("SELECT COUNT(*) FROM fk_decisions")->fetchColumn(); $plain->answer('fleet:teach', 'A');
check('own words: the answer is sent, and is no precedent', count($queued('fleet:teach')) === 1 && (int)$app->store->q("SELECT COUNT(*) FROM fk_decisions")->fetchColumn() === $known);
foreach (['Tu préfères quoi ?', 'Où le ranger ?', 'C’est pour quand ?', 'Avec qui ?', 'Which one?', 'Le bleu ou le vert ?', 'Qu’en penses-tu ?', 'À quelle heure ?'] as $x) check("own words: not yes or no: $x", $plain->yesNo([['ask' => $x, 'options' => []]], $calm)[0]['options'] === []);
$pilot->setPolicy(['analyse' => false, 'enabled' => false]); $turn('noread', 'La page est prête. Je continue avec la suivante ?', []); $c = $plain->card($row('fleet:noread'));
check('own words: with the reading turned off too', count($c['options']) === 2 && $c['ask'] === 'Je continue avec la suivante ?', json_encode($c, JSON_UNESCAPED_UNICODE));
$pilot->setPolicy(['analyse' => true, 'enabled' => true]);

Pilot::$model = null;
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
