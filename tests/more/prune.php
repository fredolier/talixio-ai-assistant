<?php
declare(strict_types=1);
// Audit Q18: what only grew is cleaned up daily, costs are kept (folded per day), the often-read columns are indexed,
// and archiving old jobs is one query.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Store};

$d = test_dir('prune');
$s = new Store("$d/t.db");
$now = time(); $day = 86400;
$s->q('INSERT INTO tool_log(ts, tool, args, result) VALUES (?, ?, ?, ?), (?, ?, ?, ?)', [$now - 100 * $day, 'kb_search', '{}', 'old', $now - $day, 'kb_search', '{}', 'recent']);
$s->q('INSERT INTO tool_log(ts, tool, args, result, job_id) VALUES (?, ?, ?, ?, ?)', [$now - 400 * $day, 'fetch_url', '{}', 'a job step', 7]);
$s->q("INSERT INTO relay_messages(ts, sender, recipient, body, delivered) VALUES (?, 'a', 'b', 'old delivered', 1), (?, 'a', 'b', 'old waiting', NULL)", [$now - 40 * $day, $now - 40 * $day]);
$old = strtotime(date('Y-m-d', $now - 200 * $day) . ' 10:00:00'); // three rows of one local day: from 10:00, so the +2 h one cannot cross midnight (it did when the suite ran after 22:00)
foreach ([[$old, 3, 0.5], [$old + 3600, 7, 0.25], [$old + 7200, 1, null], [$now - $day, 2, 0.1]] as [$ts, $in, $cost])
    $s->q("INSERT INTO usage(ts, model, input_tokens, output_tokens, cost_usd, source, tier) VALUES (?, 'claude-x', ?, 1, ?, 'chat', 'standard')", [$ts, $in, $cost]);
$total = $s->spentSince(0); $calls = (int)$s->q('SELECT COUNT(*) FROM usage')->fetchColumn();
$n = $s->prune($now, 90);
check('prune: the main thread\'s old tool log goes, recent and job steps stay', array_column($s->q('SELECT result FROM tool_log ORDER BY id')->fetchAll(), 'result') === ['recent', 'a job step'], json_encode($n));
check('prune: delivered messages between agents go after a month, waiting ones stay', array_column($s->q('SELECT body FROM relay_messages')->fetchAll(), 'body') === ['old waiting']);
check('prune: old usage is folded per day, its costs and tokens kept', (int)$s->q('SELECT COUNT(*) FROM usage')->fetchColumn() === 2 && abs($s->spentSince(0) - $total) < 1e-9
    && (int)$s->q('SELECT SUM(input_tokens) FROM usage')->fetchColumn() === 13 && $calls === 4, json_encode($s->q('SELECT * FROM usage')->fetchAll()));
check('prune: folding again changes nothing', !isset($s->prune($now, 90)['usage']) && (int)$s->q('SELECT COUNT(*) FROM usage')->fetchColumn() === 2);
$s->q('INSERT INTO tool_log(ts, tool, args, result) VALUES (?, ?, ?, ?)', [$now - 500 * $day, 'kb_list', '{}', 'very old']);
$s->prune($now, 0);
check('prune: 0 days keeps the whole tool log', (int)$s->q("SELECT COUNT(*) FROM tool_log WHERE result = 'very old'")->fetchColumn() === 1);
$idx = array_column($s->q("SELECT name FROM sqlite_master WHERE type = 'index'")->fetchAll(), 'name');
check('prune: the often-read columns are indexed', !array_diff(['usage_ts_cost', 'jobs_status', 'jobs_directive', 'tasks_next_run'], $idx), json_encode($idx));
$plan = implode(' ', array_column($s->q('EXPLAIN QUERY PLAN SELECT COALESCE(SUM(cost_usd),0) FROM usage WHERE ts >= ?', [$now])->fetchAll(), 'detail'));
check('prune: the costs of the day read through the index', str_contains($plan, 'usage_ts'), $plan);

// own-d (owner's decision 2026-12-07, ROADMAP 4.5): each family's duration is a setting, same defaults, 0 = keep everything
$s2 = new Store("$d/k.db");
$s2->q("INSERT INTO relay_messages(ts, sender, recipient, body, delivered) VALUES (?, 'a', 'b', 'twelve days', 1), (?, 'a', 'b', 'two days', 1)", [$now - 12 * $day, $now - 2 * $day]);
$s2->q("INSERT INTO fed_outbox(ts, peer, mid, kind, delivered) VALUES (?, 1, 'm1', 'message', 1)", [$now - 12 * $day]);
$s2->q("INSERT INTO fed_asks(ts, peer, query, mid, status) VALUES (?, 1, 1, 'a1', 'done'), (?, 1, 1, 'a2', 'done')", [$now - 50 * $day, $now - 5 * $day]);
$s2->q("INSERT INTO fed_inbox(ts, peer, mid, kind) VALUES (?, 1, 'i1', 'message')", [$now - 1000 * $day]);
$s2->q("INSERT INTO mind_journal(ts, kind, text) VALUES (?, 'x', 'forty days'), (?, 'x', 'ten days')", [$now - 40 * $day, $now - 10 * $day]);
$s2->q("INSERT INTO role_runs(ts, role) VALUES (?, 'r')", [$now - 40 * $day]);
$s2->q("INSERT INTO mind_obs(ts, kind, text, processed) VALUES (?, 'x', 'seen', 1)", [$now - 40 * $day]);
foreach ([[$old, 3], [$old + 3600, 7]] as [$ts, $in]) $s2->q("INSERT INTO usage(ts, model, input_tokens, output_tokens, cost_usd, source, tier) VALUES (?, 'claude-x', ?, 1, 0.1, 'chat', 'standard')", [$ts, $in]);
$col = fn(string $sql) => array_map('strval', $s2->q($sql)->fetchAll(\PDO::FETCH_COLUMN));
$s2->prune($now, 90, ['agent_messages' => 10, 'fed_questions' => 30, 'fed_inbox' => 0, 'mind' => 20, 'usage_detail' => 0]);
check('prune: a shorter duration for messages between agents removes them sooner (both boxes)', $col('SELECT body FROM relay_messages') === ['two days'] && $col('SELECT COUNT(*) FROM fed_outbox') === ['0'], json_encode($col('SELECT body FROM relay_messages')));
check('prune: finished federated questions follow their own setting', $col('SELECT mid FROM fed_asks') === ['a2']);
check('prune: 0 keeps the federated inbox for ever', $col('SELECT COUNT(*) FROM fed_inbox') === ['1']);
check('prune: observations, the decision journal and role runs follow one setting', $col('SELECT text FROM mind_journal') === ['ten days'] && $col('SELECT COUNT(*) FROM role_runs') === ['0'] && $col('SELECT COUNT(*) FROM mind_obs') === ['0']);
check('prune: 0 for the costs keeps each call (nothing folded)', $col('SELECT COUNT(*) FROM usage') === ['2']);
$s2->prune($now, 90, ['usage_detail' => 30]);
check('prune: a family left out keeps its default; costs fold after the days set', $col('SELECT COUNT(*) FROM usage') === ['1'] && $col('SELECT COUNT(*) FROM fed_inbox') === ['0']);
check('prune: the defaults are the durations chosen before', Store::KEEP_DAYS === ['agent_messages' => 30, 'fed_questions' => 90, 'fed_inbox' => 180, 'mind' => 365, 'usage_detail' => 90, 'mail' => 90]);
$env = ['TALIXIO_AGENT_MESSAGES_DAYS' => '7', 'TALIXIO_FED_QUESTIONS_DAYS' => '0', 'TALIXIO_FED_INBOX_DAYS' => '', 'TALIXIO_MIND_DAYS' => '-3', 'TALIXIO_USAGE_DETAIL_DAYS' => '45'];
foreach ($env as $k => $v) putenv("$k=$v");
putenv("TALIXIO_DATA_DIR=$d/cfg"); $kc = \Talixio\Config::fromEnv()->keepDays;
foreach ($env as $k => $v) putenv($k);
check('prune: the settings reach the config (empty: the default, below 0: 0)', $kc === ['agent_messages' => 7, 'fed_questions' => 0, 'fed_inbox' => 180, 'mind' => 0, 'usage_detail' => 45, 'mail' => 90], json_encode($kc));
$fields = \Talixio\Settings::fields();
check('prune: each duration is in Settings, beside the actions log, with its default', !array_diff(array_keys($env), array_keys($fields))
    && \Talixio\Settings::DEFAULTS['TALIXIO_MIND_DAYS'] === '365' && \Talixio\Settings::DEFAULTS['TALIXIO_AGENT_MESSAGES_DAYS'] === '30');
check('prune: the daily clean-up passes them', str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/src/Automation/Worker.php'), '$store->prune($now, $app->cfg->toolLogDays, $app->cfg->keepDays)'));

// archiving old jobs in one query, with the same rules as before
putenv("TALIXIO_DATA_DIR=$d/app"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none');
$app = App::fromEnv(); $st = $app->store;
$mk = function (string $status, int $finished, string $tags = '', string $kind = 'agent') use ($st) { $id = $st->addJob('j', 'x', 'fast', 1, $kind, null, 0, $tags); $st->updateJob($id, ['status' => $status, 'finished' => $finished]); return $id; };
$done = $mk('done', $now - 10 * $day); $tagged = $mk('done', $now - 10 * $day, 'keep'); $fresh = $mk('done', $now - $day); $failedOld = $mk('failed', $now - 100 * $day);
$running = $mk('running', 0); $worker = $mk('done', $now - 100 * $day, '', 'worker');
$n = $app->jobs()->autoArchive($now);
$arch = fn(int $id) => (int)$st->job($id)['archived'];
check('prune: done jobs are archived after a few days, tagged ones and recent ones not', $arch($done) === 1 && $arch($tagged) === 0 && $arch($fresh) === 0, json_encode([$arch($done), $arch($tagged), $arch($fresh)]));
check('prune: old finished ones are archived, running ones and workers never', $arch($failedOld) === 1 && $arch($running) === 0 && $arch($worker) === 0, (string)$n);
putenv('TALIXIO_DATA_DIR');
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
