<?php
declare(strict_types=1);
// 1.210.0 (PRD Business pilot): prospects to follow up (the daily point, the email through mail_send), administrative
// deadlines reminded with the period's invoicing (never declared), and an invoice reminded once a week at most.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App, Business, Tools};

$d = test_dir('business');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_DOLIBARR_URL', 'TALIXIO_DOLIBARR_KEY', 'TALIXIO_DEADLINES', 'TALIXIO_LOOSE_ENDS_AT'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv('TALIXIO_DOLIBARR_URL'); putenv('TALIXIO_DOLIBARR_KEY'); putenv('TALIXIO_LOOSE_ENDS_AT=09:00');
putenv('TALIXIO_DEADLINES=URSSAF=monthly:last; TVA CA3 = monthly:24 ; CFE=yearly:12-15; junk=weekly:3; Trimestre=quarterly:last');
$app = App::fromEnv(); $app->cfg->notify = [];
$b = $app->business();

check('business: prospects and deadlines are read tools, saving a prospect is an act, none of them declares or pays',
    in_array('prospects', Tools::READS, true) && in_array('deadlines', Tools::READS, true) && in_array('prospect_save', Tools::EFFECTS, true)
    && in_array('prospect_save', $app->tools->names(), true) && !array_filter($app->tools->names(), fn($n) => preg_match('/(urssaf|declare|tax_pay|deadline_(send|submit))/', $n)));

// prospects
$now = mktime(10, 0, 0, 12, 18, 2026);
$p = $b->save(['name' => 'Claire Dupont', 'email' => 'Claire@Example.org', 'org' => 'Atelier Dupont', 'stage' => 'new', 'source' => 'LinkedIn post 3', 'note' => 'asked about hosting at home'], $now);
check('business: a new prospect is due today', is_array($p) && $p['stage'] === 'new' && $p['email'] === 'claire@example.org' && date('Y-m-d', (int)$p['next_ts']) === '2026-12-18', json_encode($p));
$p2 = $b->save(['name' => 'Marc', 'stage' => 'contacted'], $now);
$p3 = $b->save(['name' => 'Maître Leroy', 'stage' => 'signed_up', 'source' => 'waiting list'], $now);
check('business: signed_up (waiting list, trial) is a stage, followed up in two weeks', is_array($p3) && $p3['stage'] === 'signed_up' && date('Y-m-d', (int)$p3['next_ts']) === date('Y-m-d', strtotime('today', $now) + 14 * 86400), json_encode($p3));
check('business: the pipeline is given as a funnel in one line', str_contains($b->prospectsText('all', '', $now), 'Pipeline: new 1 → contacted 1 → replied 0 → signed_up 1 → meeting 0 → proposal 0; won 0, lost 0.'), $b->prospectsText('all', '', $now));
check('business: contacted is followed up a week later', is_array($p2) && date('Y-m-d', (int)$p2['next_ts']) === '2026-12-25');
check('business: wrong input is refused', str_contains((string)$b->save(['name' => '', 'stage' => 'new'], $now), 'name')
    && str_contains((string)$b->save(['name' => 'X', 'email' => 'nope'], $now), 'not valid') && str_contains((string)$b->save(['name' => 'X', 'stage' => 'hot'], $now), 'stage is one of')
    && str_contains((string)$b->save(['name' => 'X', 'next' => 'tomorrow'], $now), 'next is a date'));
$again = $b->save(['name' => 'Someone', 'email' => 'claire@example.org', 'note' => 'replied: wants a demo', 'stage' => 'replied'], $now + 3600);
check('business: the same address updates the prospect, notes add up dated, a new stage dates the next follow-up',
    is_array($again) && (int)$again['id'] === (int)$p['id'] && str_contains($again['notes'], '2026-12-18 asked about hosting') && str_contains($again['notes'], 'replied: wants a demo')
    && date('Y-m-d', (int)$again['next_ts']) === '2026-12-21', json_encode($again));
$b->save(['name' => 'Marc', 'next' => '+0'], $now);
$due = $b->prospectsText('due', '', $now + 3 * 86400);
check('business: the follow-ups due, with what is known and how to send (mail_send, approved)', str_contains($due, '2 follow-up(s) due') && str_contains($due, 'Claire Dupont (Atelier Dupont) — claire@example.org')
    && str_contains($due, 'wants a demo') && str_contains($due, 'mail_send') && str_contains($due, 'Marc — no email address'), $due);
$b->save(['name' => 'Marc', 'stage' => 'lost'], $now);
check('business: a lost prospect is never followed up', count($b->due($now + 30 * 86400)) === 2 && str_contains($b->prospectsText('all'), '## lost (1)'));

// deadlines
$up = $b->upcoming($now);
$names = array_column($up, 'name');
check('business: the rules read, the wrong one ignored', $names === ['TVA CA3', 'URSSAF', 'Trimestre', 'CFE'] || $names === ['TVA CA3', 'URSSAF', 'CFE', 'Trimestre'], json_encode($up));
$byName = array_column($up, null, 'name');
check('business: monthly covers the month before, quarterly the quarter before, yearly next year once passed',
    date('Y-m-d', $byName['URSSAF']['due']) === '2026-12-31' && $byName['URSSAF']['days'] === 13 && date('Y-m-d', $byName['URSSAF']['from']) === '2026-11-01'
    && date('Y-m-d', $byName['URSSAF']['to']) === '2026-11-30' && date('Y-m-d', $byName['TVA CA3']['due']) === '2026-12-24'
    && date('Y-m-d', $byName['Trimestre']['due']) === '2027-01-31' && $byName['Trimestre']['period'] === 'Q4 2026'
    && date('Y-m-d', $byName['CFE']['due']) === '2027-12-15', json_encode($byName));
$t = $b->deadlinesText($now);
check('business: the deadlines said, each one, with the reminder that the user declares and signs', str_contains($t, 'URSSAF') && str_contains($t, '13 day(s) left') && str_contains($t, 'sign yourself'), $t);

// the daily point: the follow-up and the deadlines within a week, the day before said again
$items = $app->looseEnds()->find($now + 3 * 86400);
$kinds = array_count_values(array_column($items, 'kind'));
check('business: the daily point holds the follow-up due and the deadline this week (not the one in ten days)', ($kinds['prospect'] ?? 0) === 1 && ($kinds['deadline'] ?? 0) === 1, json_encode($items));
$text = $app->looseEnds()->text($now + 3 * 86400);
check('business: said as follow-up and as a deadline to declare yourself', str_contains($text, 'Prospect to follow up : Claire Dupont') && str_contains($text, 'Deadline to declare yourself : TVA CA3 2026-12-24'), $text);
$day = mktime(9, 30, 0, 12, 23, 2026);
$first = $app->looseEnds()->nudge(mktime(9, 30, 0, 12, 20, 2026));
$ids = fn($t) => array_column(array_filter($app->looseEnds()->find($t), fn($i) => $i['kind'] === 'deadline'), 'id');
check('business: the day before, a deadline comes back under another id (said again)', in_array('TVA CA3|2026-12-24|1', $ids($day), true) && in_array('TVA CA3|2026-12-24|7', $ids(mktime(9, 30, 0, 12, 20, 2026)), true) && $first > 0);

// voice
check('business: « les échéances » and « qui relancer ? » are understood', Business::isDeadlinesAsk('Talia, quelles échéances ?') && Business::isDeadlinesAsk('les échéances')
    && Business::isFollowUpAsk('qui relancer ?') && !Business::isFollowUpAsk('relance le serveur'));
check('business: spoken, the names stay out where they may not be read', $b->followUpText(false, $now + 3 * 86400) === '1 follow-up(s) due.' && str_contains($b->followUpText(true, $now + 3 * 86400), 'Claire Dupont'));

// Dolibarr: the period's invoicing, and an invoice reminded once a week at most
$port = free_port();
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/../fakes/dolibarr.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['FAKE_DOLIBARR_TAG' => 'b' . getmypid(), 'PATH' => getenv('PATH')]);
register_shutdown_function(function () use ($proc) { proc_terminate($proc); });
wait_port($port);
$app->cfg->dolibarrUrl = "http://127.0.0.1:$port";
$app->cfg->dolibarrKey = 'good-key-0123456789';
$inv = $app->dolibarr()->invoiced(time() - 45 * 86400, time());
check('business: invoiced over a period: the validated invoices dated in it, excluding and including tax', $inv === ['count' => 2, 'ht' => 1400.42, 'ttc' => 1680.5], json_encode($inv));
$r1 = $app->dolibarr()->remindersText();
$r2 = $app->dolibarr()->remindersText();
$r3 = $app->dolibarr()->remindersText('', true);
$r4 = $app->dolibarr()->remindersText('', false, time() + 8 * 86400);
check('business: a reminder prepared is not prepared again within a week, unless asked; after a week it comes back',
    str_contains($r1, '## Acme SARL') && !str_contains($r2, '## Acme SARL') && str_contains($r2, 'Already reminded these last 7 days') && str_contains($r2, 'FA2612-0001')
    && str_contains($r3, '## Acme SARL') && str_contains($r4, '## Acme SARL'), $r2);
proc_terminate($proc);

foreach ($saved as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
