<?php
declare(strict_types=1);
// « Today » (1.236.0): what api/home answers, from the database only.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, HomePage};

$dir = sys_get_temp_dir() . '/talixio-home-' . bin2hex(random_bytes(4)); mkdir($dir);
putenv("TALIXIO_DATA_DIR=$dir");
$app = App::fromEnv(); $s = $app->store; $b = $app->board();
$noon = strtotime('today 12:00'); $day = date('Y-m-d', $noon); $ago = date('Y-m-d', $noon - 3 * 86400);
$t = $b->create(['title' => 'Due today', 'status' => 'todo', 'due_date' => $day], 0);
$b->create(['title' => 'In progress', 'status' => 'doing'], 0);
$b->create(['title' => 'Only an idea', 'status' => 'idea', 'due_date' => $day], 0);
$b->create(['title' => 'No date', 'status' => 'todo'], 0);
for ($i = 1; $i <= 4; $i++) $b->create(['title' => "Late $i", 'status' => $i === 1 ? 'doing' : 'todo', 'due_date' => $ago], 0);
$old = $b->create(['title' => 'Done earlier', 'status' => 'done'], 0); $s->q('UPDATE cards SET done_at = ? WHERE id = ?', [strtotime('today') - 60, $old['id']]);
$new = $b->create(['title' => 'Done today', 'status' => 'done'], 0); $s->q('UPDATE cards SET done_at = ? WHERE id = ?', [$noon, $new['id']]);
foreach ([['Running', 'running', null], ['Queued', 'queued', null], ['Finished', 'done', $noon - 60], ['Yesterday', 'done', $noon - 86400]] as [$ti, $st, $fin]) $s->updateJob($s->addJob($ti, 'x', 'standard', 1, 'agent'), ['status' => $st, 'finished' => $fin]);
$s->addTask('Soon', 'x', '0 9 * * *', $noon + 3600, 'standard'); $s->addTask('In two days', 'x', '0 9 * * *', $noon + 2 * 86400, 'standard');

$d = (new HomePage($app))->data($noon);
$titles = fn($l) => array_column($l, 'title');
check('home: today is what is dated today or in progress, without ideas, late ones nor undated ones', $titles($d['tasks']['today']) == ['Due today', 'In progress'] || $titles($d['tasks']['today']) == ['In progress', 'Due today'], json_encode($titles($d['tasks']['today'])));
check('home: the late ones are counted, the first three given, one in progress included once', $d['tasks']['late_count'] === 4 && count($d['tasks']['late']) === 3, json_encode($d['tasks']));
check('home: done today, not yesterday', $d['tasks']['done'] === 1);
check('home: the missions at work, running first; those finished today only', $titles($d['jobs']) === ['Running', 'Queued'] && $titles($d['finished']) === ['Finished'], json_encode([$d['jobs'], $d['finished']]));
check('home: the routines of the next 24 hours', count($d['routines']) === 1 && in_array('Soon', $d['routines'][0], true), json_encode($d['routines']));
check('home: a task is given without its text', !array_key_exists('body', $d['tasks']['today'][0]));
check('home: the budget and the changed files are there', isset($d['budget']['today'], $d['budget']['state']) && is_int($d['changed']));
putenv('TALIXIO_DATA_DIR');
