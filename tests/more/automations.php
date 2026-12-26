<?php
declare(strict_types=1);
// 1.280.0: the Automations page. One sentence read without a model, the fields of the form and the scheduler's cron both ways,
// one list whatever runs them, one form saved in the engine concerned, and what each run of a routine gave.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Automations, Rhythm, Routines, Sentence, Store};

$d = test_dir('automations');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_HEARTBEAT_MINUTES'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys)); $zone = date_default_timezone_get();
foreach (['TALIXIO_PROVIDER' => 'echo', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_EMBEDDINGS' => 'off'] as $k => $v) putenv("$k=$v");
putenv("TALIXIO_DATA_DIR=$d");
$app = App::fromEnv(); $app->cfg->notify = []; $au = $app->automations(); $st = $app->store;
$throws = function (callable $f): string { try { $f(); return ''; } catch (\InvalidArgumentException | \Talixio\NotFound $e) { return $e->getMessage(); } };

// ---- when: the form's fields and the cron ----
$noon = strtotime('2026-12-26 12:00'); // a Saturday
$round = fn(string $c) => Rhythm::plan(Rhythm::of($c, null), $noon)['cron'];
foreach (['30 7 * * *', '0 8 * * 1-5', '0 9 * * 2,4', '0 9 1 * *', '15 6 * * 1#1', '*/30 * * * *', '0 * * * *', '0 */2 * * *', '0 9 1 * 1'] as $c) check("rhythm: $c comes back as it was", $round($c) === $c, $round($c));
check('rhythm: each cron has its name', array_map(fn($c) => Rhythm::of($c, null)['every'], ['0 8 * * *', '0 8 * * 1', '0 8 1 * *', '0 8 * * 1#1', '*/5 * * * *', '0 * * * *', '5 */2 * * *']) === ['day', 'week', 'month', 'first', 'minutes', 'hours', 'cron']);
$once = Rhythm::plan(['every' => 'once', 'date' => '2026-12-28', 'time' => '09:30'], $noon);
check('rhythm: once is a date, and reads back', $once['cron'] === null && Rhythm::of(null, $once['next'])['date'] === '2026-12-28' && Rhythm::of(null, $once['next'])['time'] === '09:30');
foreach ([['every' => ''], ['every' => 'once', 'date' => '', 'time' => '09:00'], ['every' => 'once', 'date' => '2026-02-31', 'time' => '09:00'], ['every' => 'once', 'date' => '2026-12-26', 'time' => '09:00'], ['every' => 'day', 'time' => '25:00'],
    ['every' => 'week', 'days' => '1; x', 'time' => '09:00'], ['every' => 'first', 'days' => '1-5', 'time' => '09:00'], ['every' => 'month', 'dom' => 31, 'time' => '09:00'], ['every' => 'minutes', 'n' => 1], ['every' => 'hours', 'n' => 30], ['every' => 'cron', 'cron' => 'x']] as $f)
    check('rhythm: refused, with a sentence: ' . json_encode($f), $throws(fn() => Rhythm::plan($f, $noon)) !== '');

// ---- a sentence ----
$say = function (string $s) use ($noon): string { $r = Sentence::read($s, $noon); $w = $r['every'];
    return implode(' | ', array_filter([$r['type'], $w . match ($w) { 'week', 'first' => " {$r['days']}", 'month' => " {$r['dom']}", 'minutes', 'hours' => " {$r['n']}", 'once' => " {$r['date']}", default => '' } . (in_array($w, ['', 'minutes', 'hours'], true) ? '' : " {$r['time']}"),
        $r['type'] === 'task' ? $r['what'] : '', $r['url'], $r['quiet'] ? 'news' : '', isset($r['days_left']) ? "{$r['days_left']} days" : ''])); };
foreach ([
    'Chaque lundi à 9 h, liste mes mails sans réponse' => 'task | week 1 09:00 | Liste mes mails sans réponse',
    'Liste les devis en attente chaque vendredi à 17h' => 'task | week 5 17:00 | Liste les devis en attente',
    'Tous les soirs à 19h, prépare ma journée de demain' => 'task | day 19:00 | Prépare ma journée de demain',
    'Du lundi au vendredi à 8h30 résume mon agenda' => 'task | week 1-5 08:30 | Résume mon agenda',
    'tous les mardis et jeudis à midi vérifie les stocks' => 'task | week 2,4 12:00 | Vérifie les stocks',
    'Le 1er de chaque mois à 9h fais le point de trésorerie' => 'task | month 1 09:00 | Fais le point de trésorerie',
    "rappelle-moi demain à 9h d'appeler la banque" => "task | once 2026-12-27 09:00 | Rappelle-moi d'appeler la banque",
    'remind me tomorrow at 9 to call the bank' => 'task | once 2026-12-27 09:00 | Remind me to call the bank',
    'every Friday at 5 pm, list my pending quotes' => 'task | week 5 17:00 | List my pending quotes',
    'Toutes les 30 minutes, regarde si une facture est en retard' => 'task | minutes 30 | Regarde si une facture est en retard | news',
    'chaque semaine résume les projets' => 'task | week 1 09:00 | Résume les projets',
    'Préviens-moi si mon site tombe' => 'page',
    'préviens-moi si www.exemple.fr ne répond plus' => 'page | https://www.exemple.fr',
    'surveille le certificat de exemple.fr, 30 jours avant' => 'cert | https://exemple.fr | 30 days',
    'Quand le pipeline GitLab échoue, dis-le moi' => 'webhook',
    'Si un client écrit, préviens-moi' => 'task | Si un client écrit, préviens-moi | news',
    'Fais-moi un résumé du contrat.pdf' => 'task | Fais-moi un résumé du contrat.pdf',
    'écris à paul@exemple.fr' => 'task | écris à paul@exemple.fr',
] as $s => $want) check("sentence: $s", mb_strtolower($say($s)) === mb_strtolower($want), $say($s));
check('sentence: a name without « remind me to »', Sentence::title("Rappelle-moi d'appeler la banque") === 'Appeler la banque' && mb_strlen(Sentence::title(str_repeat('un mot ', 40))) <= 61);
check('sentence: nothing said, nothing understood', Sentence::read('  ', $noon)['what'] === '' && Sentence::read('  ', $noon)['every'] === '');

// ---- one list ----
check('automations: nothing yet: an empty list, the ready-made ones offered', $au->page()['items'] === [] && $au->page()['models'] === ['briefing', 'weekly', 'watch', 'checks'], json_encode($au->page()));
$task = $au->save(['type' => 'task', 'what' => 'List the emails without an answer. With a draft each.', 'every' => 'week', 'days' => '1', 'time' => '09:00', 'quiet' => '']);
check('automations: a routine, named from what it does', $task['id'] === 't1' && $task['title'] === 'List the emails without an answer' && $task['rhythm']['every'] === 'week' && $task['state'] === 'on' && $st->task(1)['cron'] === '0 9 * * 1');
$brief = $au->save(['type' => 'briefing', 'every' => 'week', 'days' => '1-6', 'time' => '07:15', 'extra' => 'The trains.']);
check('automations: the briefing, its days and its own words kept', $st->task(2)['cron'] === '15 7 * * 1-6' && $brief['settings'] === ['extra' => 'The trains.'] && $brief['type'] === 'briefing');
$au->save(['every' => 'day', 'time' => '08:00', 'extra' => ''], 't2');
check('automations: changed by its number, still one briefing', $st->task(2)['cron'] === '0 8 * * *' && $au->one('t2')['settings'] === ['extra' => ''] && count($st->tasks()) === 2);
$st->updateTask(2, ['prompt' => 'My own briefing, in two lines.']);
$au->save(['what' => 'My own briefing, in three lines.', 'title' => Routines::BRIEFING, 'every' => 'day', 'time' => '08:00'], 't2');
check('automations: instructions the person rewrote are edited as they are, never put back', $au->one('t2')['settings'] === null && $st->task(2)['prompt'] === 'My own briefing, in three lines.');
$week = $au->save(['type' => 'weekly', 'every' => 'week', 'days' => '5', 'time' => '17:00', 'folder' => '/Notes/Reviews']);
$watch = $au->save(['type' => 'watch', 'title' => 'AI watch', 'topics' => 'models', 'every' => 'first', 'days' => '2', 'time' => '08:00']);
check('automations: the review and the watch keep their settings', $week['settings'] === ['folder' => '/Notes/Reviews'] && $st->task(4)['cron'] === '0 8 * * 2#1' && $watch['type'] === 'watch' && $watch['what'] === 'models');
check('automations: a watch on several days is refused', $throws(fn() => $au->save(['type' => 'watch', 'title' => 'x', 'topics' => 'y', 'every' => 'week', 'days' => '1-5', 'time' => '08:00'])) === 'Choose the day.');
$page = $au->save(['type' => 'page', 'url' => 'www.example.com', 'then' => 't1', 'notify' => '']);
check('automations: a page watched, named by its site, which wakes a routine without a notice', $page['id'] === 'w1' && $page['title'] === 'www.example.com' && $page['url'] === 'https://www.example.com' && $page['then'] === 't1' && !$page['notify']);
$hook = $au->save(['type' => 'webhook', 'title' => 'Backup']);
check('automations: a webhook gives its secret once', strlen($hook['secret'] ?? '') === 48 && !isset($au->one($hook['id'])['secret']) && !str_contains(json_encode($au->page()), $hook['secret']));
$checks = $au->save(['type' => 'checks', 'what' => '- an unanswered client', 'each' => 20]);
check('automations: the regular check: its list, its minutes', $checks['state'] === 'on' && $checks['each'] === 20 && trim($app->ws->read('HEARTBEAT.md')) === '- an unanswered client' && !in_array('checks', $au->page()['models'], true));
check('automations: one list of them all', count($au->page()['items']) === 7 && $au->page()['models'] === ['watch'], json_encode(array_column($au->page()['items'], 'id')));
foreach ([['type' => 'x'], ['type' => 'task', 'what' => '', 'every' => 'day', 'time' => '08:00'], ['type' => 'task', 'what' => 'x', 'every' => 'day', 'time' => '08:00', 'space' => 99], ['type' => 'page', 'url' => ''], ['type' => 'checks', 'what' => ''], ['type' => 'checks', 'what' => 'x', 'each' => 1]] as $f)
    check('automations: refused: ' . json_encode($f), $throws(fn() => $au->save($f)) !== '');
foreach (['t99', 'w99', 'x1'] as $id) check("automations: $id does not exist", $throws(fn() => $au->one($id)) === 'No such automation.');

// ---- pause, change, delete ----
foreach (['t1', 'w1', 'checks'] as $id) check("automations: $id is paused, then goes on", $au->toggle($id)['state'] === 'off' && $au->toggle($id)['state'] === 'on');
$au->toggle('t1'); $au->save(['title' => 'Emails', 'what' => 'List them.', 'every' => 'day', 'time' => '10:00'], 't1');
check('automations: a change does not wake one that is paused', $au->one('t1')['state'] === 'off' && $st->task(1)['cron'] === '0 10 * * *'); $au->toggle('t1');
$au->toggle('checks'); $app->store->set('heartbeat_last', '0'); $before = count($st->heartbeats());
(new \Talixio\Worker($app))->tick(time());
check('automations: the regular check, paused, does not run', count($st->heartbeats()) === $before); $au->toggle('checks');
$st->addTask('Call the bank', 'Remind me.', null, time() - 60); $gone = (int)$st->db->lastInsertId();
$st->updateTask($gone, ['enabled' => 0, 'next_run' => null, 'last_run' => time() - 50]);
check('automations: what was due once and ran is over, last in the list, and is not taken up again without a new date', $au->one("t$gone")['state'] === 'done' && array_column($au->page()['items'], 'id')[7] === "t$gone" && $throws(fn() => $au->toggle("t$gone")) !== '');

// ---- a run, and what it gave ----
$fm = new FakeModel(); $app->providerOverride = $fm; $app->cfg->learn = false; $fm->script = fn() => "- **Three** emails wait\n- more";
$out = $au->run($st->task(1));
$r = $au->one('t1')['runs'][0] ?? null;
check('automations: a run is kept with its message', $out !== '' && $r && $r['outcome'] === 'sent' && $r['text'] === 'Three emails wait' && abs($r['at'] - time()) < 5, json_encode($r));
$st->updateTask(1, ['quiet' => 1]); $had = $st->countMessages(); $fm->script = fn() => 'NOTHING_NEW: no late invoice.';
check('automations: nothing new: no notice, nothing left in the chat, the run says what it looked at', $au->run($st->task(1)) === '' && $st->countMessages() === $had
    && $au->one('t1')['runs'][0] === ['at' => $au->one('t1')['runs'][0]['at'], 'outcome' => 'quiet', 'text' => 'no late invoice.', 'cost' => $au->one('t1')['runs'][0]['cost'], 'job' => 0] && str_contains(json_encode(end($fm->calls)['messages']), 'NOTHING_NEW'));
$fm->script = fn() => 'An invoice is late.';
check('automations: something new: said as any other', $au->run($st->task(1)) === 'An invoice is late.' && $st->countMessages() === $had + 2 && $au->one('t1')['last']['outcome'] === 'sent');
$st->updateTask(1, ['quiet' => 0]); $fm->script = fn() => 'NOTHING_NEW: said by a routine that always speaks';
check('automations: a routine that always speaks is never silenced', $au->run($st->task(1)) !== '');
$st->updateTask(1, ['next_run' => time() - 5]); $fm->script = fn() => 'From the worker.'; (new \Talixio\Worker($app))->tick(time());
check('automations: the worker keeps its runs too', $au->one('t1')['last']['text'] === 'From the worker.');
check('automations: a mission run again is a run of its own', $throws(fn() => $au->run(['job' => 99] + $st->task(1))) !== '' && $au->one('t1')['runs'][0]['outcome'] === 'error');
check('automations: nothing to run for a webhook', $throws(fn() => $au->now($hook['id'])) !== '');
$au->delete('t1'); $au->delete('w1'); $au->delete('checks');
check('automations: deleted, with what its runs gave (a number can be given again)', $throws(fn() => $au->one('t1')) !== '' && (int)$st->q('SELECT COUNT(*) FROM automation_runs WHERE task = 1')->fetchColumn() === 0 && !array_intersect(['t1', 'w1', 'checks'], array_column($au->page()['items'], 'id')));

// ---- the first time: the messages already sent make the history ----
$st->addMessage('assistant', 'schedule', "# Hello\nSecond line", ['routine' => 2, 'cost' => 0.02, 'cost_known' => true, 'model' => 'm']);
$st->addMessage('assistant', 'schedule', 'Of a routine since deleted', ['routine' => 77]);
$st->db->exec('DROP TABLE automation_runs; PRAGMA user_version = 1');
$again = App::fromEnv(); $one = $again->automations()->one('t2');
check('automations: an update keeps the history of the messages sent', count($one['runs']) === 1 && $one['runs'][0]['text'] === 'Hello' && $one['cost'] === 0.02 && (int)$again->store->q('SELECT COUNT(*) FROM automation_runs')->fetchColumn() === 1, json_encode($one['runs']));

foreach ($saved as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
date_default_timezone_set($zone);
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
