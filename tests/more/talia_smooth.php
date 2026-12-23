<?php
declare(strict_types=1);
// 1.128.0 (S-13): the plan's use smoothed over the week, background work first. When the use the machines report (Z-1) is
// ahead of the week's share by more than 5 points, an objective that would go on waits until the share catches up (30 min
// to 6 h); stale or even use changes nothing.
require_once __DIR__ . '/../helpers.php';
use Talixio\App;

$d = test_dir('talia-smooth');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$hub = $app->agentHub();
$now = time();
$use = fn(float $week, int $ago = 60) => $app->store->q('INSERT INTO agent_usage(machine, ts, five, five_reset, week, week_reset) VALUES(?,?,?,?,?,?)', ['m', $now - $ago, 10, $now + 3600, $week, $now + 4 * 86400]);

check('smooth: no use reported, no wait', $hub->smoothWait() === 0);
$use(40); // the week is about 43 % gone
check('smooth: even use, no wait', $hub->smoothWait() === 0);
$use(60);
$w = $hub->smoothWait();
check('smooth: 60 % used at 43 % of the week: a wait, 30 min to 6 h', $w >= 1800 && $w <= 6 * 3600, (string)$w);
$use(99);
check('smooth: far ahead, 6 h at most', $hub->smoothWait() === 6 * 3600);
$use(99, 3 * 3600);
check('smooth: a report older than two hours changes nothing', $hub->smoothWait() === 0);

// an objective whose checks came back unmet waits instead of going on
$use(70);
$app->store->q("INSERT INTO agent_sessions(id, agent, machine, cwd, state, question, last_message, started, updated) VALUES('claude-code:g','claude-code','m','/home/dev/p','waiting','','done for now',?,?)", [$now, $now]);
$app->store->q("INSERT INTO agent_goals(machine, cwd, title, prompt, checks, state, session, deadline, created, updated) VALUES('m','/home/dev/p','Tests','p',?,'checking','claude-code:g',?,?,?)",
    [json_encode([['cmd' => 'make test', 'expect' => '']]), $now + 3600 * 10, $now, $now]);
$gid = (int)$app->store->db->lastInsertId();
$hub->goals()->report('m', $gid, "=== 0 1\nfailed\n");
$g = $hub->goals()->get($gid);
check('smooth: the objective waits, says why, and nothing is sent to its session', (int)$g['wait_until'] > $now && str_contains((string)$g['why'], 'ahead of the week')
    && !$app->store->q("SELECT COUNT(*) FROM agent_commands WHERE session = 'claude-code:g'")->fetchColumn(), json_encode(['why' => $g['why'], 'until' => $g['wait_until'], 'state' => $g['state']]));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
