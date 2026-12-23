<?php
declare(strict_types=1);
// 1.136.0 (J3-9): the loose ends, found without a model: an objective without news, one waiting for you, an email
// waiting for your answer, a task past its date, a gesture and a request waiting for days, a study older than a month on
// a subject spoken of this week. Said in the morning point, listed by « qu'est-ce qui traîne ? », read by loose_ends.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App, LooseEnds, Tools};

$d = test_dir('loose-ends');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$st = $app->store; $le = $app->looseEnds();
$day = 86400; $now = time();

check('loose ends: the phrases', LooseEnds::isAsk("Qu'est-ce qui traîne ?") && LooseEnds::isAsk('Talia, qu’est-ce que j’ai oublié') && LooseEnds::isAsk("what's left hanging?")
    && !LooseEnds::isAsk('le linge traîne par terre') && !LooseEnds::isAsk('traîne'));
check('loose ends: nothing at first', $le->find() === [] && $le->brief() === '' && str_contains($le->text(), 'Nothing is left hanging') || str_contains($le->text(), 'Rien ne traîne'), $le->text());

$hub = $app->agentHub(); $hub->token();
foreach (['shop', 'site', 'new'] as $i => $f) $hub->event(['hook_event_name' => 'SessionStart', 'session_id' => "s$i", 'cwd' => "/w/$f"], 'vm'); // the machine reports its folders
$hub->next('vm');
$g1 = $hub->goals()->start('vm', '/w/shop', 'Migrate the shop', 'Migrate it.', 'make test')['goal'];
$g2 = $hub->goals()->start('vm', '/w/site', 'Site redesign', 'Redo it.', 'make test')['goal'];
$g3 = $hub->goals()->start('vm', '/w/new', 'Fresh one', 'Go.', 'make test')['goal'];
$st->q("UPDATE agent_goals SET state = 'working', updated = ? WHERE id = ?", [$now - 4 * $day, $g1['id']]);
$st->q("UPDATE agent_goals SET state = 'needs_you', updated = ? WHERE id = ?", [$now - 2 * $day, $g2['id']]);
$st->q("UPDATE agent_goals SET state = 'stopped', updated = ? WHERE id = ?", [$now - 9 * $day, $g3['id']]);
$st->q("INSERT INTO mail_triage(uid, ts, sender, email, subject, snippet, label, by, created) VALUES(1, ?, 'Alice', 'a@x', 'Quote for the roof', '', 'reply', 'model', ?)", [$now - 3 * $day, $now]);
$st->q("INSERT INTO mail_triage(uid, ts, sender, email, subject, snippet, label, by, created) VALUES(2, ?, 'Bob', 'b@x', 'Newsletter', '', 'fyi', 'model', ?)", [$now - 5 * $day, $now]);
$st->q("INSERT INTO mail_triage(uid, ts, sender, email, subject, snippet, label, by, created) VALUES(3, ?, 'Carol', 'c@x', 'Fresh question', '', 'reply', 'model', ?)", [$now - 3600, $now]);
$app->board()->create(['title' => 'Send the invoice', 'due_date' => date('Y-m-d', $now - 3 * $day)], 0);
$app->board()->create(['title' => 'Later thing', 'due_date' => date('Y-m-d', $now + 3 * $day)], 0);
$gs = $app->gestures()->prepare(['kind' => 'merge', 'title' => 'Merge PR 90'], 'test');
$st->q('UPDATE gestures SET created = ?, due = ? WHERE id = ?', [$now - 3 * $day, $now - 3 * $day, $gs['id']]);
$st->q("INSERT INTO approvals(tool, args, summary, status, created) VALUES('mail_send', '{}', 'Send the quote to Alice', 'pending', ?)", [$now - 2 * $day]);
$old = $st->addJob('Compare heat pumps for the house', 'x', 'standard', 1.0);
$st->q("UPDATE jobs SET status = 'done', report_file = 1, finished = ? WHERE id = ?", [$now - 45 * $day, $old]);
$other = $st->addJob('Bike trip options in Brittany', 'x', 'standard', 1.0);
$st->q("UPDATE jobs SET status = 'done', report_file = 2, finished = ? WHERE id = ?", [$now - 60 * $day, $other]);
$st->addMessage('user', 'web', 'I am still thinking about the heat pumps for the house, the installer called.');

$items = $le->find();
$kinds = array_count_values(array_column($items, 'kind'));
$titles = array_column($items, 'title');
check('loose ends: an objective without news for days, and one waiting for you; a stopped one is not counted',
    ($kinds['objective'] ?? 0) === 1 && ($kinds['objective_waits'] ?? 0) === 1 && in_array('Migrate the shop', $titles, true) && !in_array('Fresh one', $titles, true), json_encode($items));
check('loose ends: the email waiting for an answer for days (not a newsletter, not this morning\'s)', ($kinds['email'] ?? 0) === 1 && in_array('Alice : Quote for the roof', $titles, true));
check('loose ends: the task past its date, not the one to come', ($kinds['task'] ?? 0) === 1 && (bool)array_filter($titles, fn($t) => str_ends_with($t, 'Send the invoice')));
check('loose ends: your gesture and the request waiting for days', ($kinds['gesture'] ?? 0) === 1 && ($kinds['approval'] ?? 0) === 1);
check('loose ends: the study on a subject spoken of this week, not the other', ($kinds['study'] ?? 0) === 1 && in_array('Compare heat pumps for the house', $titles, true) && !in_array('Bike trip options in Brittany', $titles, true));
$st->addTask('Again', '', '0 8 * * 1', $now + $day, 'standard', 0, $old);
check('loose ends: a study a routine runs again is not proposed', !in_array('study', array_column($le->find(), 'kind'), true));

$brief = $le->brief();
check('loose ends: the morning point says how many, not what', str_contains($brief, '1 email') || str_contains($brief, '1 mail'), $brief);
check('loose ends: … without a subject or a name', !str_contains($brief, 'Alice') && !str_contains($brief, 'roof'));
$reply = $app->agent()->chat('web', 'le point du matin');
check('loose ends: in the morning point', str_contains($reply, $brief), $reply);
$list = $app->agent()->chat('web', "qu'est-ce qui traîne ?");
check('loose ends: « qu\'est-ce qui traîne ? » lists them, without the model', str_contains($list, 'Quote for the roof') && str_contains($list, 'Migrate the shop') && str_contains($list, 'Merge PR 90'), $list);
$tg = $app->agent()->chat('telegram', "qu'est-ce qui traîne ?");
check('loose ends: in a chat app outside, the titles only where the level allows (counts otherwise)', $app->privacy()->effective() === 'internal' ? str_contains($tg, 'Quote for the roof') : (!str_contains($tg, 'Alice') && str_contains($tg, $brief)), $tg);
check('loose ends: the tool reads, and counts as outside content (email subjects)', in_array('loose_ends', Tools::READS, true) && Tools::untrustedSource('loose_ends')
    && str_contains($app->tools->run('loose_ends', []), 'Quote for the roof'));

// 1.172.0 (PRD Fleet, proactive analyses): the daily point, without a model: what newly hangs, once a day, again after a week
$count = fn() => (int)$st->q('SELECT COUNT(*) FROM notifications')->fetchColumn();
$app->cfg->looseEndsAt = '09:00';
$morning = strtotime('today 08:30', $now); $later = strtotime('today 09:05', $now);
// Carol's « fresh » email (an hour old at $now) would be old enough two days after 09:05 when the suite runs before 10:05: closed here
$st->q("UPDATE mail_triage SET status = 'done' WHERE uid = 3");
$n0 = $count();
check('loose ends nudge: not before the time', $le->nudge($morning) === 0 && $count() === $n0);
$sent = $le->nudge($later);
$last = $st->q('SELECT title, body FROM notifications ORDER BY id DESC LIMIT 1')->fetch();
check('loose ends nudge: at the time, one notification with what hangs', $sent >= 4 && $count() === $n0 + 1 && str_contains($last['body'], 'Quote for the roof') && str_contains($last['body'], 'Migrate the shop'), json_encode($last));
check('loose ends nudge: once a day', $le->nudge($later + 3600) === 0 && $count() === $n0 + 1);
check('loose ends nudge: the next day, nothing new means nothing sent', $le->nudge($later + $day) === 0 && $count() === $n0 + 1);
$st->q("INSERT INTO mail_triage(uid, ts, sender, email, subject, snippet, label, by, created) VALUES(4, ?, 'Dan', 'd@x', 'Contract renewal', '', 'reply', 'model', ?)", [$now - 3 * $day, $now]);
$sent = $le->nudge($later + 2 * $day);
$last = $st->q('SELECT title, body FROM notifications ORDER BY id DESC LIMIT 1')->fetch();
check('loose ends nudge: only what is new is said', $sent === 1 && str_contains($last['body'], 'Contract renewal') && !str_contains($last['body'], 'Quote for the roof'), json_encode($last));
$sent = $le->nudge($later + 8 * $day);
$last = $st->q('SELECT title, body FROM notifications ORDER BY id DESC LIMIT 1')->fetch();
check('loose ends nudge: after a week, what still hangs comes back, marked so', $sent >= 4 && str_contains($last['body'], 'Quote for the roof') && (str_contains($last['body'], 'after a week') || str_contains($last['body'], 'après une semaine')), json_encode($last));
$app->cfg->looseEndsAt = '';
check('loose ends nudge: empty setting = off', $le->nudge($later + 20 * $day) === 0);

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
