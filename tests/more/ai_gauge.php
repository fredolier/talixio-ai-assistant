<?php
declare(strict_types=1);
// 1.244.0: the gauge of the AI left, and an allowance given by the server that the person cannot stretch.
require_once __DIR__ . '/../helpers.php';
use Talixio\{AiGauge, App, Env, Fleet, Settings};

$dir = test_dir('gauge');
$vars = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_BUDGET_MONTHLY_USD', 'TALIXIO_BUDGET_DAILY_USD', 'TALIXIO_ADMIN_LOCKED', 'TALIXIO_PRICES'];
$keep = []; foreach ($vars as $k) $keep[$k] = getenv($k);
$env = function (array $v) use ($vars, $dir) { foreach ($vars as $k) putenv(isset($v[$k]) ? "$k={$v[$k]}" : $k); putenv("TALIXIO_DATA_DIR=$dir"); };
$noon = strtotime('first day of this month 12:00') + 10 * 86400; // the 11th at noon: 10.5 days gone
$env(['TALIXIO_PROVIDER' => 'echo']); $a = App::fromEnv(); $s = $a->store;
$spend = fn(float $usd, int $ts) => $s->q("INSERT INTO usage(ts,model,input_tokens,output_tokens,cost_usd,source,tier,account) VALUES(?,?,1,1,?,'web','standard','')", [$ts, 'mistral-large', $usd]);
$say = function (int $n, int $ts) use ($s) { for ($i = 0; $i < $n; $i++) $s->q("INSERT INTO messages(role,channel,content,ts) VALUES('user','web','x',?)", [$ts]); };

$g = $a->aiGauge()->data($noon);
check('gauge: one\'s own key without a limit: nothing to fill, said so', $g['kind'] === 'open' && $g['used'] === null && $g['state'] === 'ok', json_encode($g));
$spend(4.0, $noon - 86400); $say(9, $noon - 86400);
$env(['TALIXIO_PROVIDER' => 'echo', 'TALIXIO_BUDGET_MONTHLY_USD' => '10']); $a = App::fromEnv(); $g = $a->aiGauge()->data($noon);
check('gauge: a share of the month, and the day it starts again', $g['kind'] === 'limit' && $g['used'] === 0.4 && $g['period'] === 'month' && $g['resets'] === strtotime('first day of next month 00:00', $noon), json_encode($g));
check('gauge: too few questions to tell how many are left', $g['questions'] === null);
$say(1, $noon - 86400); $g = $a->aiGauge()->data($noon);
check('gauge: about how many questions are left (4 $ for 10, 6 $ left)', $g['questions'] === 15, json_encode($g));
check('gauge: when it runs out at this pace: 40 % in 10.5 days, so on day 26.25', $g['ends'] === (int)(strtotime('first day of this month 00:00', $noon) + 10.5 * 86400 / 0.4), date('c', (int)$g['ends']));
$g = $a->aiGauge()->data($noon + 16 * 86400); check('gauge: nothing said when it lasts', $g['ends'] === null, json_encode($g));
$env(['TALIXIO_PROVIDER' => 'echo', 'TALIXIO_BUDGET_MONTHLY_USD' => '100', 'TALIXIO_BUDGET_DAILY_USD' => '1']); $spend(0.9, $noon - 60);
$g = App::fromEnv()->aiGauge()->data($noon); check('gauge: the day\'s limit when it is the one that stops first', $g['period'] === 'day' && $g['used'] === 0.9 && $g['state'] === 'low' && $g['resets'] === strtotime('tomorrow', $noon), json_encode($g));

// --- the Claude plan
$env(['TALIXIO_PROVIDER' => 'claude-code']); $a = App::fromEnv(); $t = time();
check('gauge: the Claude plan without a reading: no figure', $a->aiGauge()->data()['used'] === null);
$a->store->q('INSERT INTO agent_usage(machine, ts, five, five_reset, week, week_reset) VALUES(?,?,?,?,?,?)', ['pc', $t, 5, $t + 3600, 60, $t + (int)(3.5 * 86400)]);
$g = $a->aiGauge()->data($t); check('gauge: the plan\'s week, and that it runs out early at this pace', $g['kind'] === 'plan' && $g['used'] === 0.6 && $g['period'] === 'week' && $g['ends'] !== null && $g['ends'] < $g['resets'], json_encode($g));

// --- an allowance given by the server: seen failing before the fix (a small bill typed in shrank what was counted)
$given = ['TALIXIO_PROVIDER' => 'echo', 'TALIXIO_BUDGET_MONTHLY_USD' => '4', 'TALIXIO_ADMIN_LOCKED' => 'TALIXIO_BUDGET_MONTHLY_USD,TALIXIO_PRICES'];
$s->q('DELETE FROM usage'); $spend(4.5, time() - 1); $env($given); $a = App::fromEnv();
check('allowance: known as given, used up', AiGauge::included() && $a->aiGauge()->data()['kind'] === 'included' && $a->budget()->status()['state'] === 'blocked');
$a->calibration()->report(0.5, 'USD', date('Y-m'));
check('allowance: a bill typed in does not stretch it', $a->calibration()->factor() < 1 && App::fromEnv()->budget()->status()['state'] === 'blocked', json_encode(App::fromEnv()->budget()->status()));
$err = Settings::save($dir, ['TALIXIO_BUDGET_MONTHLY_USD' => '999', 'TALIXIO_PRICES' => 'mistral=0/0']);
check('allowance: the person can neither raise it nor set prices of their own', isset($err['TALIXIO_BUDGET_MONTHLY_USD'], $err['TALIXIO_PRICES']) && App::fromEnv()->cfg->budgetMonthly === 4.0);
$reply = json_encode($a->agent()->chat('web', 'bonjour'), JSON_UNESCAPED_UNICODE);
check('allowance: used up, the assistant says when it comes back, with no setting to raise', (bool)preg_match('/allowance is used up|quota d’IA est épuisé/u', $reply) && !str_contains($reply, 'TALIXIO_BUDGET'), $reply);
$count = fn() => (int)$a->store->q("SELECT COUNT(*) FROM notifications WHERE title LIKE '%allowance%' OR title LIKE '%quota d’IA%'")->fetchColumn();
check('allowance: one notice when it is used up, once in the month', $a->aiGauge()->check() && !$a->aiGauge()->check() && $count() === 1, (string)$count());
$env(['TALIXIO_PROVIDER' => 'echo', 'TALIXIO_BUDGET_MONTHLY_USD' => '4']); check('allowance: a budget of one\'s own sends no such notice', !App::fromEnv()->aiGauge()->check());

// --- given on the admin page
$f = new Fleet(test_dir('gauge-fleet'), '/nonexistent.sock');
$state = ['image' => ['current' => 'talixio:t'], 'settings' => $f->state()['settings'], 'instances' => ['a' => ['name' => 'A', 'email' => '', 'memory_mb' => 1024, 'cpus' => 1.0, 'created' => 1]]];
$of = function (array $more, array $set = []) use ($f, $state) { $x = $state; $x['instances']['a'] += $more; $x['settings'] = $set + $x['settings']; return $f->spec('a', $x); };
$get = fn(array $spec, string $k) => array_values(array_filter($spec['Env'], fn($e) => str_starts_with($e, "$k=")));
check('fleet: without a profession nor an allowance, the container is the one it was', $of([]) === $of(['trade' => '', 'ai_monthly' => 0]) && $get($of([]), 'TALIXIO_ADMIN_LOCKED') === [] && $get($of([]), 'TALIXIO_TRADE') === []);
$o = $of(['trade' => 'lawyer', 'ai_monthly' => 12.5], ['eu_only' => true]);
check('fleet: both are given, with the Europe lock\'s own locks', $get($o, 'TALIXIO_TRADE') === ['TALIXIO_TRADE=lawyer'] && $get($o, 'TALIXIO_BUDGET_MONTHLY_USD') === ['TALIXIO_BUDGET_MONTHLY_USD=12.5']
    && $get($o, 'TALIXIO_ADMIN_LOCKED') === ['TALIXIO_ADMIN_LOCKED=TALIXIO_SOVEREIGN_ONLY,TALIXIO_EU_LOCK_MODE,TALIXIO_EU_LOCK_HOSTS,TALIXIO_BUDGET_MONTHLY_USD,TALIXIO_PRICES'], json_encode($get($o, 'TALIXIO_ADMIN_LOCKED')));
$throws = function (callable $c) { try { $c(); return ''; } catch (\Throwable $e) { return $e->getMessage(); } };
check('fleet: an unknown profession or a wrong amount is refused', str_contains($throws(fn() => $f->setOffer('a', 'astronaut', 0)), 'profession') && str_contains($throws(fn() => $f->setOffer('a', '', -1)), 'allowance') && str_contains($throws(fn() => $f->setOffer('a', '', NAN)), 'allowance'));

foreach ($keep as $k => $v) putenv($v === false ? $k : "$k=$v");
Env::set([]);
