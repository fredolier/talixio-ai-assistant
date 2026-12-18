<?php
declare(strict_types=1);
// 1.109.0: Claude Code's status line reports how much of the Claude plan is used (rate_limits) through the hook script's
// "status" mode; the board shows the latest reading, and warns once a week when the week is used faster than it passes.
// The script is run for real against a real server.
require_once __DIR__ . '/../helpers.php';
use Talixio\App;

$d = test_dir('agent-usage');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$hub = $app->agentHub();

check('agent usage: nothing reported yet, nothing shown', $hub->board()['usage'] === null);
check('agent usage: a reading without a percentage is refused', $hub->usage(['five' => 'a lot'], 'laptop')[0] === 400);
$wr = time() + 4 * 86400; // 3 days of the week gone: 43 %
[$code] = $hub->usage(['five' => 23.5, 'five_reset' => time() + 3600, 'week' => 30, 'week_reset' => $wr], 'laptop');
$u = $hub->board()['usage'];
check('agent usage: the latest reading is on the board, with the share of the week gone', $code === 200 && $u['five'] === 23.5 && $u['week'] === 30.0
    && $u['elapsed'] === 43 && $u['ahead'] === false && $u['machine'] === 'laptop', json_encode($u));
$n0 = count($app->notifier()->inbox());
$hub->usage(['five' => 80, 'week' => 60, 'week_reset' => $wr], 'laptop');
$n1 = $app->notifier()->inbox();
check('agent usage: used faster than the week passes, it says so', $hub->usageNow()['ahead'] === true && count($n1) === $n0 + 1
    && str_contains(json_encode($n1[0], JSON_UNESCAPED_UNICODE), '60'), json_encode($n1[0] ?? null));
$hub->usage(['five' => 90, 'week' => 65, 'week_reset' => $wr], 'laptop');
check('agent usage: only once a week', count($app->notifier()->inbox()) === $n0 + 1);
$hub->usage(['week' => 150, 'week_reset' => $wr], 'laptop');
check('agent usage: a percentage is kept within 0-100, a missing window stays empty', $hub->usageNow()['week'] === 100.0 && $hub->usageNow()['five'] === null);
check('agent usage: the assistant reads it with the board (agents_list)', str_contains($hub->summary(), '100% of the week') && str_contains($hub->summary(), 'used faster than the week passes'), $hub->summary());

// for real: the status line runs the script, which prints a short line and sends the reading
$dw = "$d/w"; @mkdir($dw, 0777, true);
putenv("TALIXIO_DATA_DIR=$dw");
$wa = App::fromEnv(); $wa->cfg->notify = [];
$web = web_app($dw, ['TALIXIO_WEB_PASSWORD' => 'pw']);
$port = (int)(new ReflectionFunction($web))->getStaticVariables()['port'];
$hookF = "$d/agent-hook.sh"; file_put_contents($hookF, preg_replace("/^U=.*$/m", "U='http://127.0.0.1:$port'", $wa->agentHub()->script('laptop')));
$runSh = function (string $stdin) use ($hookF, $d) {
    $p = proc_open(['sh', $hookF, 'status'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, null, ['TALIXIO_HOME' => $d, 'HOME' => $d, 'PATH' => getenv('PATH')]);
    fwrite($pp[0], $stdin); fclose($pp[0]);
    $o = stream_get_contents($pp[1]); stream_get_contents($pp[2]);
    return [proc_close($p), $o];
};
$line = fn(float $f, float $w) => json_encode(['model' => ['display_name' => 'Opus'], 'context_window' => ['used_percentage' => 12],
    'rate_limits' => ['five_hour' => ['used_percentage' => $f, 'resets_at' => time() + 3600], 'seven_day' => ['resets_at' => $wr, 'used_percentage' => $w]]], JSON_PRETTY_PRINT);
[$rc, $o] = $runSh(json_encode(['model' => ['display_name' => 'Opus']]));
check('agent usage: before the first answer (no rate_limits), the line says only Talixio', $rc === 0 && trim($o) === 'Talixio', $o);
[$rc, $o] = $runSh($line(23.5, 41.2));
$wu = $wa->agentHub()->usageNow();
check('agent usage: the status line prints the plan and sends it', $rc === 0 && trim($o) === 'Max 23% (5h) 41% (week)' && $wu && $wu['week'] === 41.2
    && $wu['five'] === 23.5 && $wu['week_reset'] === $wr, $o . ' ' . json_encode($wu));
$count = fn() => (int)$wa->store->q('SELECT COUNT(*) FROM agent_usage')->fetchColumn();
$runSh($line(23.9, 41.4));
check('agent usage: the same whole percentages within 5 minutes are not sent again', $count() === 1);
$runSh($line(24.1, 41.4));
check('agent usage: a move is sent at once', $count() === 2);
// 1.150.0: each session's cost goes with the reading; the week is shared among every session, Fleet's included
$withCost = fn(string $sid, float $cost, float $w) => json_encode(['session_id' => $sid, 'cost' => ['total_cost_usd' => $cost, 'total_duration_ms' => 1260000],
    'rate_limits' => ['five_hour' => ['used_percentage' => 30, 'resets_at' => time() + 3600], 'seven_day' => ['resets_at' => $wr, 'used_percentage' => $w]]], JSON_PRETTY_PRINT);
$runSh($withCost('sess-a1', 3.0, 50));
$runSh($withCost('sess-a1', 2.5, 50)); // an older reading never lowers what the session cost
$wa->agentHub()->event(['session_id' => 'run-7', 'hook_event_name' => 'SessionStart', 'cwd' => '/work/site', 'agent' => 'fleet'], 'fleet');
[$cc] = $wa->agentHub()->usage(['agent' => 'fleet', 'session' => 'run-7', 'cost' => 1.0, 'duration_ms' => 600000], 'fleet');
$co = $wa->agentHub()->board()['costs'];
$byId = array_column($co['sessions'], null, 'id');
check('agent usage: each session\'s cost, the highest kept, a Fleet session without a plan reading too', $cc === 200 && ($byId['claude-code:sess-a1']['cost'] ?? 0) === 3.0
    && ($byId['claude-code:sess-a1']['minutes'] ?? 0) === 21 && ($byId['fleet:run-7']['cost'] ?? 0) === 1.0 && ($byId['fleet:run-7']['project'] ?? '') === 'site' && $co['total'] === 4.0, json_encode($co));
check('agent usage: the week used is shared by cost', $byId['claude-code:sess-a1']['share'] === 37.5 && $byId['fleet:run-7']['share'] === 12.5 && $co['sessions'][0]['id'] === 'claude-code:sess-a1', json_encode($co));
check('agent usage: the assistant reads the sessions by cost', str_contains($wa->agentHub()->summary(), "fleet:run-7 (site) on fleet: \$1, 10 min [12.5%]"), $wa->agentHub()->summary());
check('agent usage: a session id that is not one, or a cost that is not a number, is not kept', $wa->agentHub()->usage(['session' => '../x', 'cost' => 1], 'm')[0] === 400
    && $wa->agentHub()->usage(['session' => 'ok', 'cost' => '9'], 'm')[0] === 400 && $wa->agentHub()->usage(['session' => 'ok', 'cost' => -1], 'm')[0] === 400);
$ch = curl_init("http://127.0.0.1:$port/api/agents/usage"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{"five":1}']);
curl_exec($ch);
check('agent usage: without the agents token, nothing is accepted', curl_getinfo($ch, CURLINFO_HTTP_CODE) === 401);

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
