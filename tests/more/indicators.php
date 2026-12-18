<?php
declare(strict_types=1);
// 1.139.0 (J3-10; PRD R089): the indicators, counted without a model and only from truths outside the agents: your
// decisions on their requests, the objectives' checks, your votes on the routines, the gestures you did.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Indicators, Tools};

$d = test_dir('indicators');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$st = $app->store; $in = $app->indicators();
$now = time(); $day = 86400;

check('indicators: the phrases', Indicators::isAsk('Les indicateurs ?') && Indicators::isAsk('Talia, comment vont mes agents') && Indicators::isAsk('indicators') && !Indicators::isAsk('les indicateurs de la bourse montent'));
check('indicators: nothing yet, said so', str_contains($in->text(), 'No indicator this week') && $in->report()['week']['accepted'] === null);

$add = fn(string $status, int $at) => $st->q("INSERT INTO approvals(tool, args, summary, status, created, decided) VALUES('mail_send', '{}', 'x', ?, ?, ?)", [$status, $at, $at]);
foreach (['approved', 'approved', 'approved', 'rejected'] as $s) $add($s, $now - $day);
foreach (['approved', 'rejected'] as $s) $add($s, $now - 9 * $day); // the week before
$add('pending', $now); // not decided: not counted
$st->q("INSERT INTO routine_feedback(ts, task, title, item, vote) VALUES(?, 1, 'r', 'a', 1), (?, 1, 'r', 'b', 1), (?, 1, 'r', 'c', -1)", [$now - 3600, $now - 3600, $now - 3600]);
$gs = $app->gestures();
$g1 = $gs->prepare(['kind' => 'push', 'title' => 'Push it'], 't'); $gs->close($g1['id']);
$g2 = $gs->prepare(['kind' => 'deploy', 'title' => 'Deploy it'], 't'); $gs->close($g2['id'], false);
$app->agentHub();
$st->q("INSERT INTO agent_goals(machine, cwd, title, prompt, checks, report, allow, job, state, max_runs, deadline, created, updated) VALUES('vm', '/w', 'A', '', '[]', '', '', 0, 'done', 1, 0, ?, ?)", [$now - $day, $now - $day]);
$st->q("INSERT INTO agent_goals(machine, cwd, title, prompt, checks, report, allow, job, state, max_runs, deadline, created, updated) VALUES('vm', '/w', 'B', '', '[]', '', '', 0, 'stopped', 1, 0, ?, ?)", [$now - $day, $now - $day]);

$r = $in->report();
check('indicators: your decisions this week (pending ones are not counted)', $r['week']['approved'] === 3 && $r['week']['refused'] === 1 && $r['week']['accepted'] === 75, json_encode($r['week']));
check('indicators: … and the week before, to compare', $r['before']['accepted'] === 50);
check('indicators: objectives met by their checks, votes, gestures', $r['week']['goals'] === 50 && $r['week']['votes'] === 67 && $r['week']['gestures'] === 50, json_encode($r['week']));
$t = $in->text();
check('indicators: said in one sentence, with last week where it differs', str_contains($t, '75 %') && str_contains($t, '(last week 50 %)') && str_contains($t, '67 %'), $t);
check('indicators: « les indicateurs » answers without the model', $app->agent()->chat('web', 'les indicateurs') === $t);
check('indicators: a read tool, not counted as outside content', in_array('indicators', Tools::READS, true) && !Tools::untrustedSource('indicators') && str_contains($app->tools->run('indicators', []), '75 %'));

$w = test_dir('indicators-web');
$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$web('/api/login', ['password' => 'a-long-password-123']);
$a = $web('/api/activity');
check('indicators web: on the Activity page', array_key_exists('accepted', $a['indicators']['week'] ?? []) && array_key_exists('loose_ends', $a['indicators']), $a['_raw']);

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
