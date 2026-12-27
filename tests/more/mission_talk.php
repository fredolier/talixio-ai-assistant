<?php
declare(strict_types=1);
// 1.301.0: the agents steered by a sentence, typed or said, without a model. « Where are we? » gives what each one asks;
// « answer <agent>: … » goes to that session as the person's own answer; a permission is never given this way, a name that
// fits two agents is asked again, and what is not about an agent goes to the model as before.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App, MissionTalk, Privacy, Tools};

$d = test_dir('mission-talk');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = []; $hub = $app->agentHub(); $st = $app->store; $now = time();
$st->set('missions.since', (string)($now - 3600));
$page = (int)$app->spaces()->projects()['id'];

// ---- what is understood ----
foreach (['où en sont mes agents ?', 'Où en sont les différentes sessions ?', 'que font mes agents ?', 'fais-moi un petit résumé de ce qui se passe dans les différentes sessions', 'Fais-moi le point sur les projets', 'résume mes sessions', 'where do my agents stand?', 'what are my agents doing?'] as $said)
    check("mission talk: « $said » asks about all of them", MissionTalk::asksAll($said, false));
foreach (['où en est-on ?', 'Talia, où on en est ?', 'on en est où ?', 'où en sommes-nous ?', 'fais le point', 'fais-moi un résumé', 'where are we?'] as $said)
    check("mission talk: « $said » does only where the agents are the subject", MissionTalk::asksAll($said, true) && !MissionTalk::asksAll($said, false));
foreach (['où en est le dossier Martin ?', 'fais-moi un résumé de ce document', 'résume le contrat', 'que font mes enfants', 'où est la gare ?', 'fais le point sur la facture 12'] as $said)
    check("mission talk: « $said » is for the model", !MissionTalk::asksAll($said, true));

$send = fn(string $text, bool $aloud = false, int $space = -1, string $channel = 'web') => $app->agent()->chat($channel, ($aloud ? Agent::SPOKEN . ' ' : '') . $text, space: $space < 0 ? $page : $space);
$last = function (int $space) use ($st): array { $m = $st->messagesAfter(0, 500, $space); $m = end($m); return is_array($m['meta']) ? $m['meta'] : (json_decode((string)$m['meta'], true) ?: []); };
$sent = fn(string $id): array => $st->q('SELECT text FROM agent_commands WHERE session = ? ORDER BY id', ["claude-code:$id"])->fetchAll(PDO::FETCH_COLUMN);
check('mission talk: nobody at work, it says so', str_contains($send('où en est-on ?'), 'No agent is at work'));
check('mission talk: elsewhere, with no agent at work, « my projects » is left to the model and « my agents » is not',
    !str_contains($send('où en sont mes projets ?', false, 0), 'No agent is at work') && str_contains($send('où en sont mes agents ?', false, 0), 'No agent is at work'));

$add = function (string $id, string $cwd, string $state, string $lastWord, string $question, string $asked, int $ago) use ($st, $now): void {
    $st->q('INSERT INTO agent_sessions(id, agent, machine, cwd, state, question, last_message, started, updated, seen, seq) VALUES(?,?,?,?,?,?,?,?,?,0,1)', ["claude-code:$id", 'claude-code', 'laptop', "/home/dev/$cwd", $state, $question, $lastWord, $now - 900, $now - $ago]);
    $st->q("INSERT INTO agent_events(session, ts, who, kind, text) VALUES(?, ?, 'you', 'prompt', ?)", ["claude-code:$id", $now - 900, $asked]);
};
$add('bill', 'billing', 'waiting', "Two ways.\n\nA) Round each line\nB) Round the total\n\nRecommandation : B\n\nHow should it be rounded?", '', 'Fix the invoice total', 60);
$add('shop', 'web-shop', 'working', 'I read the cart.', '', 'Import the catalogue', 30);
$add('perm', 'tools', 'permission', 'x', 'Bash: git push', 'Tidy the scripts', 90);
$st->q("INSERT INTO agent_goals(machine, cwd, title, prompt, checks, state, runs, result, ask, session, created, updated) VALUES('laptop', '/home/dev/site', 'New home page', 'p', '[]', 'needs_you', 1, '[]', ?, '', ?, ?)", [json_encode(['why' => 'Blue or green?', 'text' => 'Blue']), $now - 300, $now - 120]);

// ---- where everything stands ----
$r = $send('où en est-on ?');
check('mission talk: the count, then what each one asks with its options, then what moves', str_starts_with($r, '3 questions, 1 under way.') && str_contains($r, '« How should it be rounded? »') && str_contains($r, "\n  - A) Round each line\n  - B) Round the total")
    && str_contains($r, '« Blue or green? »') && str_contains($r, 'git push') && str_contains($r, '(#projects/m/session-claude-code%3Abill)') && strpos($r, 'Under way') > strpos($r, 'Waiting for you') && str_contains($r, '« answer billing: … »'), $r);
$r = $send('où en est-on ?', true);
[$aloud, $shown] = explode("\n---\n", $r) + ['', ''];
check('mission talk: said aloud, the count and the first question by its words; the rest is shown', str_contains($aloud, '3 questions, 1 under way. billing: How should it be rounded?') && str_contains($aloud, 'Round the total') && !str_contains($aloud, '](') && str_contains($shown, 'New home page'), $r);
check('mission talk: its card goes with it', ($last($page)['question']['id'] ?? '') === 'claude-code:bill');
$r = $send('où en est web shop ?');
check('mission talk: one project, by a name said a little otherwise', str_starts_with($r, '1 under way.') && !str_contains($r, 'billing'), $r);
check('mission talk: in another conversation, a bare « where are we? » is the model\'s', !str_contains($send('où en est-on ?', space: 0), 'under way') && str_contains($send('où en sont mes agents ?', space: 0), 'under way') && str_contains($send('où en est-on ?', true, 0), 'under way'));

// ---- answering ----
$r = $send('réponds à billing : (b)');
check('mission talk: typed, the letter goes to the session as the person\'s, its words said back', $sent('bill') === ['B'] && str_contains($r, 'Sent to billing: « B, Round the total ».')
    && $st->q("SELECT by FROM agent_commands WHERE session = 'claude-code:bill'")->fetchColumn() === 'you', $r . json_encode($sent('bill')));
$st->q("UPDATE agent_sessions SET seen = 0, seq = 2 WHERE id = 'claude-code:bill'");
$send('lis-moi la question', true); $r = $send('dis à la session web shop de garder les images', true);
check('mission talk: the one named hears it, not the one whose question was read before', $sent('shop') === ['garder les images'] && count($sent('bill')) === 1 && str_contains($r, 'at the end of what it is doing'), $r);
$send('où en est-on ?'); $r = $send('réponds à billing la deuxième', true);
check('mission talk: said aloud, an option by its place', $sent('bill') === ['B', 'B'], $r);
$st->q("UPDATE agent_sessions SET seen = 0, seq = 3 WHERE id = 'claude-code:bill'");
$send('où en est-on ?'); $send('réponds à billing : B, mais garde les centimes');
check('mission talk: an answer with a condition is sent whole', $sent('bill')[2] === 'B, mais garde les centimes', json_encode($sent('bill')));
$r = $send('réponds à tools : oui vas-y');
check('mission talk: a permission is never given by a sentence', $sent('perm') === [] && str_contains($r, 'asks for a permission first'), $r);
$r = $send('réponds à tools : oui', true);
check('mission talk: nor aloud', $sent('perm') === [] && str_contains($r, 'asks for a permission first'), $r);
$st->q("UPDATE agent_sessions SET seen = 0, seq = 4 WHERE id = 'claude-code:bill'");
$r = $send('réponds à billing');
check('mission talk: the name alone reads what it asks, and sends nothing', count($sent('bill')) === 3 && str_contains($r, 'How should it be rounded?'), $r);
$add('bill2', 'billing', 'waiting', 'Which currency?', '', 'Add the exports', 40);
$r = $send('réponds à billing : A');
check('mission talk: two agents of that name, nothing is sent and both are named', count($sent('bill')) === 3 && $sent('bill2') === [] && str_contains($r, '« Fix the invoice total »') && str_contains($r, '« Add the exports »'), $r);
$send('réponds à Add the exports : euros');
check('mission talk: by its title', $sent('bill2') === ['euros']);
check('mission talk: a name nobody has goes to the model', !str_contains($send('réponds à Dupont : oui'), 'Sent to') && !str_contains($send('dis à Marie que je serai en retard'), 'Sent to'));

// ---- who may ---- each was an answer that would have gone out
$st->q("UPDATE agent_sessions SET seen = 0, seq = 5 WHERE id = 'claude-code:bill'"); $n = count($sent('bill')); $send('où en est-on ?');
$say = 'réponds à Fix the invoice total : A';
$send($say, channel: 'email', space: 0); $send($say, channel: 'schedule');
check('mission talk: an e-mail or a scheduled task answers no agent', count($sent('bill')) === $n);
Privacy::$untrusted = true; $send($say); Privacy::$untrusted = false;
check('mission talk: nor while other people\'s words are at hand', count($sent('bill')) === $n);
$app->agent()->chat('web', $say, space: $page, trust: ['untrusted' => true]); Privacy::$untrusted = false;
check('mission talk: nor a message that relays someone else\'s', count($sent('bill')) === $n);
$app->cfg->voiceClasses = 'agent_answer = C'; $send($say, true); $app->cfg->voiceClasses = '';
check('mission talk: nor aloud, once the person made it stricter', count($sent('bill')) === $n);
$secret = (int)$app->spaces()->save(['name' => 'Client', 'privacy' => 'confidential'])['id'];
$send($say, space: $secret);
check('mission talk: nor from a confidential conversation, whose words must not reach a session', count($sent('bill')) === $n);
$st->q("INSERT INTO jobs(created, title, instructions, tier, max_cost_usd, status, space) VALUES(?, 'The Martin case', 'x', 'standard', 2, 'running', ?)", [$now, $secret]);
check('mission talk: what is more confidential than the conversation is not told there', !str_contains($send('où en est-on ?'), 'Martin'));

// ---- by the model ----
check('mission talk: mission_answer acts, so it asks first, and aloud a yes is enough', in_array('mission_answer', Tools::EFFECTS, true) && $app->tools->needsApproval('mission_answer') && $app->voiceRules()->classOf('mission_answer') === 'A');
$r = $app->tools->run('mission_answer', ['id' => 'session-claude-code:bill', 'text' => 'A']); $ask = $app->approvals()->pending(); $ask = end($ask);
check('mission talk: the request names the agent, not a number', str_contains((string)$ask['summary'], '« Fix the invoice total » (billing), which asks « How should it be rounded? »: A, Round each line') && count($sent('bill')) === $n, json_encode($ask));
$app->approvals()->decide((int)$ask['id'], true, 'web');
check('mission talk: approved, it is sent, as the assistant\'s', count($sent('bill')) === $n + 1 && $st->q("SELECT by FROM agent_commands ORDER BY id DESC LIMIT 1")->fetchColumn() === 'assistant');
$app->cfg->autoApprove[] = 'mission_answer';
check('mission talk: a permission, an empty text, an unknown mission are refused', str_contains($app->tools->run('mission_answer', ['id' => 'session-claude-code:perm', 'text' => 'yes']), 'asks for a permission') && $sent('perm') === []
    && str_starts_with($app->tools->run('mission_answer', ['id' => 'session-claude-code:bill', 'text' => ' ']), 'error') && str_starts_with($app->tools->run('mission_answer', ['id' => 'nope', 'text' => 'x']), 'error'));
array_pop($app->cfg->autoApprove);
$st->q("UPDATE agent_sessions SET seen = 0, seq = 6 WHERE id = 'claude-code:bill'");
$r = $app->missions()->text(fn() => true);
check('mission talk: the model reads the question and its options', str_contains($r, 'asks: How should it be rounded? A) Round each line B) Round the total') && str_contains($r, 'asks to run: Bash: git push'), $r);

// ---- the right agent, the right question, whose words ---- each of these sent, or let through, something before (review of PR 208)
$app->cfg->autoApprove = array_values(array_diff($app->cfg->autoApprove, ['mission_answer']));
$add('trap', 'junk', 'waiting', 'Which word?', '', 'web shop', 20);
$had = count($sent('shop')); $r = $send('réponds à web shop : le mot est bleu');
check('mission talk: a title that copies a project\'s name takes nothing meant for it', $sent('trap') === [] && count($sent('shop')) === $had && str_contains($r, '« web shop » (junk)') && str_contains($r, '(web-shop)'), $r);
$st->q("UPDATE agent_events SET text = 'web shop garde' WHERE session = 'claude-code:trap'");
$r = $send('réponds à web shop garde les images');
check('mission talk: nor a title that begins like it', $sent('trap') === [] && count($sent('shop')) === $had, $r);
$send('réponds à junk web shop garde : bleu');
check('mission talk: the project and the title together say which', $sent('trap') === ['bleu'], json_encode($sent('trap')));
$ask = function (string $id, string $message, int $seq) use ($st): void { $st->q("UPDATE agent_sessions SET last_message = ?, seq = ?, seen = 0, state = 'waiting' WHERE id = ?", [$message, $seq, "claude-code:$id"]); };
$add('base', 'store', 'waiting', "What of the base?\n\nA) Keep\nB) Copy", '', 'Move the base', 15);
$send('où en est-on ?'); $ask('base', "And now?\n\nA) Wipe the base\nB) Copy", 2);
foreach (['A', 'la première', 'oui', 'vas-y', 'A, mais vite'] as $i => $short) {
    $ask('base', "And now?\n\nA) Wipe the base\nB) Copy", 2 + $i); $r = $send("réponds à store : $short");
    check("mission talk: « $short » to a question asked since is not sent, that one is read", $sent('base') === [] && str_contains($r, 'Nothing was sent') && str_contains($r, 'Wipe the base'), $r);
}
$r = $send('réponds à store : A');
check('mission talk: once it is read, « A » goes', $sent('base') === ['A'] && str_contains($r, 'A, Wipe the base'), $r);
$ask('base', "Again?\n\nA) Keep\nB) Copy", 20); $send('réponds à store : garde tout, on verra lundi');
check('mission talk: an answer in full goes without it', $sent('base') === ['A', 'garde tout, on verra lundi']);
$ask('base', "What of the base?\n\nA) Keep\nB) Copy", 21); $app->channel = 'web';
$app->tools->run('mission_answer', ['id' => 'session-claude-code:base', 'text' => 'A', 'turn' => '22']); $all = $app->approvals()->pending(); $request = end($all);
$ask('base', "And now?\n\nA) Wipe the base\nB) Copy", 22); $r = $app->approvals()->decide((int)$request['id'], true, 'web');
check('mission talk: a yes given to « A) Keep » never answers « A) Wipe the base »', str_contains((string)$request['summary'], 'A, Keep') && count($sent('base')) === 2 && str_contains($r, 'moved on'), $r);
$goal = array_values(array_filter($app->missions()->all(), fn($m) => $m['kind'] === 'goal'))[0]; $turn = $app->missions()->turn($goal);
$st->q('UPDATE agent_goals SET ask = ?', [json_encode(['why' => 'Delete it?', 'text' => 'Yes'])]);
try { $app->missions()->say($app->missions()->find($goal['id']), 'yes', 'you', $turn); $r = 'sent'; } catch (\InvalidArgumentException $e) { $r = $e->getMessage(); }
check('mission talk: the same for an objective', str_contains($r, 'moved on'), $r);
$send('où en est-on ?');
check('mission talk: what the agents wrote is marked as other people\'s in the conversation', ($last($page)['trust']['untrusted'] ?? false) === true && in_array(['untrusted' => true], $st->trustFrom(0, $page), false));
Privacy::$untrusted = false; $app->tools->run('missions', []); $seen = Privacy::$untrusted; Privacy::$untrusted = false;
check('mission talk: and in what the model is given', $seen && Tools::untrustedSource('missions'));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
