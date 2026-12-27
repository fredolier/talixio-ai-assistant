<?php
declare(strict_types=1);
// 1.302.0: the morning point. Once a morning, one notification with numbers only, which stands for the notices the night
// held; what the agents did alone since the evening before; silent when there is nothing to say, at night, and when off.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, MorningPoint, Notifier};

$d = test_dir('morning-point');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_MORNING_AT', 'TALIXIO_LANG'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
foreach (['TALIXIO_DATA_DIR' => $d, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_LANG' => 'en'] as $k => $v) putenv("$k=$v");
putenv('TALIXIO_MORNING_AT');
$app = App::fromEnv(); $c = $app->cfg; $c->notify = []; $st = $app->store; $p = $app->morningPoint();
$at = fn(int $h, int $m = 0, int $day = 0) => (int)mktime($h, $m, 0, (int)date('n'), (int)date('j') + $day, (int)date('Y'));
$st->set('missions.since', (string)$at(0, 0, -5));
$bell = fn() => array_map(fn($n) => [$n['title'], $n['body'], $n['url']], $app->notifier()->inbox());
$job = function (string $title, string $status, int $end) use ($st, $at): string {
    $f = ['created' => $at(12, 0, -1), 'title' => $title, 'instructions' => 'x', 'tier' => 'standard', 'max_cost_usd' => 2, 'status' => $status, 'result' => 'text of the agent', 'finished' => $end];
    $st->q('INSERT INTO jobs(' . implode(',', array_keys($f)) . ') VALUES(' . implode(',', array_fill(0, count($f), '?')) . ')', array_values($f));
    return 'job-' . $st->db->lastInsertId();
};
$again = fn() => $st->set('morning.told', '');

check('morning: at 8 unless set', $c->morningAt === '08:00');
check('morning: nothing to say, nothing sent, and the day is done', !$p->tick($at(8)) && $bell() === [] && !$p->tick($at(8, 5)));
$again(); $job('Before the evening', 'done', $at(18, 30, -1)); $job('Failed at night', 'failed', $at(3));
check('morning: neither what ended before the evening nor what failed is « done alone »', $p->night($at(8))['done'] === [] && $p->nightText($at(8)) === '');
$one = $job('Secret offer for Acme', 'done', $at(2)); $two = $job('Second study', 'done', $at(4));
$app->missions()->act($two, 'read');
$pred = fn(string $action, int $ts, string $q) => ['id' => $q, 'agent' => 'claude-code:p', 'name' => 'shop (laptop)', 'board' => true, 'kind' => 'answer', 'summary' => $q, 'level' => 'L1', 'topic' => 'code', 'question' => 'long text', 'answer' => "Answer\nto $q", 'confidence' => 0.9, 'rationale' => '', 'sources' => [], 'action' => $action, 'why' => '', 'ts' => $ts];
$ref = new ReflectionMethod($app->pilot(), 'mutate');
$ref->invoke($app->pilot(), function (array $s) use ($pred, $at) { $s['predictions'] = ['a' => $pred('sent', $at(1), 'which name?'), 'b' => $pred('proposed', $at(1), 'which price?'), 'c' => $pred('sent', $at(10, 0, -1), 'yesterday?')]; return [$s, null]; });
$merge = fn(int $ts, string $of) => ['ts' => $ts, 'done' => true, 'session' => $of, 'url' => '', 'commit' => '', 'branch' => 'main', 'reason' => ''];
$st->set('agents.merges', json_encode([$merge($at(5), 'shop'), $merge($at(9, 0, -1), 'earlier')]));
$st->set('agents.merges.refused', json_encode([['done' => false] + $merge($at(5), 'refused')]));
$night = $p->night($at(8));
check('morning: the missions finished, read or not, the newest first', array_column($night['done'], 'id') === [$two, $one], json_encode($night['done']));
check('morning: the questions settled alone, not those only proposed nor yesterday\'s', count($night['answered']) === 1 && $night['answered'][0]['question'] === 'which name?' && $night['answered'][0]['answer'] === 'Answer to which name?', json_encode($night['answered']));
check('morning: the merges made that night, not the refused ones', array_column($night['merged'], 'session') === ['shop'], json_encode($night['merged']));

// one notification, which stands for what the night held
$c->notifyRoutes = array_fill_keys(array_keys(Notifier::TYPES), ['ntfy']); $c->notifyRoutes['system'] = ['email'];
$add = fn(string $type) => $app->heldNotices()->add($app->notifier()->inApp("held $type", 'x', '#rules') ? (int)$st->q('SELECT MAX(id) FROM notifications')->fetchColumn() : 0, $type, "held $type", 'x', '#rules', 0, []);
foreach (['agent', 'news', 'approval', 'system'] as $type) $add($type);
$st->q("INSERT INTO approvals(created, tool, args, summary, status) VALUES(?, 'shell', '{}', 'Do it', 'pending')", [time()]);
$c->notifyNight = '23-9';
check('morning: it waits for the end of the quiet hours', !$p->tick($at(8)) && $st->get('morning.told') === '');
$c->notifyNight = '23-8';
check('morning: not before its hour', !$p->tick($at(7, 59)));
$n = count($bell()); $sent = $p->tick($at(8)); $first = $bell()[0];
check('morning: one notification, that opens Projects', $sent && count($bell()) === $n + 1 && $first[2] === '#projects' && $first[0] === 'Your morning point: 1 thing waits for you', json_encode($first));
check('morning: numbers only, no title nor word of an agent', $first[1] === 'Since yesterday evening: 2 missions finished, 1 question settled for you, 1 merge made. 3 notices of the night are in the bell.', $first[1]);
check('morning: the notices it stands for do not ring, one that goes elsewhere does; the bell keeps them all', $st->q('SELECT type FROM notices_held')->fetchAll(PDO::FETCH_COLUMN) === ['system'] && count($bell()) === 5);
check('morning: once a day', !$p->tick($at(8, 1)) && !$p->tick($at(10)) && $st->get('morning.told') === date('Y-m-d', $at(8)));
$again(); check('morning: a server switched on at noon does not say it', !$p->tick($at(12)) && $st->get('morning.told') !== '');

// the page, off, a profession without agents, what Talia says
check('morning: the page has it until noon', $p->page($at(9))['answered'][0]['session'] === 'claude-code:p' && $p->page($at(12)) === null);
$again(); $c->morningAt = ''; check('morning: off', !$p->tick($at(8))); $c->morningAt = '08:00';
$c->featuresOff = ['pilotage', 'team']; check('morning: a profession without agents has none', !$p->tick($at(8)) && $p->page($at(9)) === null); $c->featuresOff = [];
foreach (['off' => '', '7:30' => '7:30', '25:00' => ''] as $set => $is) { putenv("TALIXIO_MORNING_AT=$set"); check("morning: « $set » is read", App::fromEnv()->cfg->morningAt === $is); }
$c->morningAt = '7:30'; $c->notifyNight = 'off'; check('morning: an hour of one figure', !$p->tick($at(7, 29)) && $p->tick($at(7, 30)));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
