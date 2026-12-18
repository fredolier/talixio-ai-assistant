<?php
declare(strict_types=1);
// 1.130.0 (S-5; PRD R244–R246): the quota register. Spend this month by provider and call type (conversation, voice,
// background), limits over the budget, notices at 80 % and 100 %, background work stopped at 100 %, what you ask never;
// objectives' share of the Claude plan's week.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Abort, Agent, App, Quotas};

$d = test_dir('quotas');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$q = $app->quotas();

check('quotas: call types', Quotas::typeOf('web') === 'conversation' && Quotas::typeOf('telegram') === 'conversation' && Quotas::typeOf('voice') === 'voice'
    && Quotas::typeOf('heartbeat') === 'background' && Quotas::typeOf('job') === 'background' && Quotas::typeOf('transcription') === 'background');
check('quotas: providers from the model when the account says nothing', $q->providerOf('voxtral-mini-latest', '-') === 'mistral' && $q->providerOf('whisper.cpp ggml-base', '-') === 'local'
    && $q->providerOf('claude-sonnet-5-5', '-') === 'anthropic' && $q->providerOf('gpt-4o-mini-transcribe', '-') === 'openai' && $q->providerOf('deepseek-chat', '-') === 'deepseek');

$u = fn(string $model) => ['model' => $model, 'in' => 100, 'out' => 50, 'cache_read' => 0, 'cache_write' => 0];
$app->store->addUsage($u('claude-sonnet-5-5'), 2.00, 'web', 'standard', null, '-');
$app->store->addUsage($u('claude-sonnet-5-5'), 1.00, 'voice', 'standard', null, '-');
$app->store->addUsage($u('claude-haiku-5-5'), 0.50, 'heartbeat', 'fast', null, '-');
$app->store->addUsage($u('claude-haiku-5-5'), 0.25, 'job (batch)', 'fast', null, '-');
$app->store->addUsage($u('voxtral-mini-latest'), 0.10, 'transcription', 'fast', null, '-');
$app->store->q('INSERT INTO usage(ts,model,input_tokens,output_tokens,cost_usd,source,tier,account) VALUES(?,?,?,?,?,?,?,?)', [strtotime('first day of last month 12:00'), 'claude-opus-5-5', 1, 1, 99.0, 'web', 'deep', '-']);
$s = $q->spend(strtotime('first day of this month 00:00'));
check('quotas: this month by provider, last month left out', abs($s['provider']['anthropic'] - 3.75) < 1e-9 && abs($s['provider']['mistral'] - 0.10) < 1e-9, json_encode($s['provider']));
check('quotas: by call type (a batch counts as its source)', abs($s['type']['conversation'] - 2.0) < 1e-9 && abs($s['type']['voice'] - 1.0) < 1e-9 && abs($s['type']['background'] - 0.85) < 1e-9, json_encode($s['type']));
check('quotas: provider × type', abs($s['cross']['anthropic']['background'] - 0.75) < 1e-9 && abs($s['cross']['mistral']['background'] - 0.10) < 1e-9);

$l = $q->setLimits(['provider' => ['anthropic' => 4, 'mistral' => '0.12', 'nowhere' => 5, 'google' => -3], 'type' => ['background' => 10, 'sleep' => 2], 'objectives_week' => 140]);
check('quotas: limits kept only for known providers and types, positive, the share at most 100', $l['provider'] === ['anthropic' => 4.0, 'mistral' => 0.12] && $l['type'] === ['background' => 10.0] && $l['objectives_week'] === 100, json_encode($l));
$r = $q->register();
$anth = array_values(array_filter($r['providers'], fn($p) => $p['id'] === 'anthropic'))[0];
check('quotas: the register gives the ratio against the limit', $anth['limit'] === 4.0 && abs($anth['ratio'] - 0.938) < 0.001 && isset($anth['types']['voice']), json_encode($anth));

$unread = $app->notifier()->unread();
check('quotas: notices at 80 % (anthropic, mistral), once', $q->check() === 2 && $q->check() === 0 && $app->notifier()->unread() === $unread + 2);
$app->store->addUsage($u('claude-sonnet-5-5'), 0.50, 'web', 'standard', null, '-');
check('quotas: then at 100 %, once more', $q->check() === 1 && $q->check() === 0);

check('quotas: background on a used-up provider is stopped, what you ask is not', $q->blocks('heartbeat', 'anthropic') !== null && $q->blocks('job (batch)', 'mistral') === null
    && $q->blocks('web', 'anthropic') === null && $q->blocks('voice', 'anthropic') === null && $q->blocks('heartbeat', 'google') === null);
$q->setLimits(['provider' => ['other' => 0.01], 'type' => [], 'objectives_week' => 0]);
$app->store->addUsage($u('echo'), 0.02, 'web', 'fast', null, '');
$threw = null;
try { $app->agent()->run('job', 'fast', 'chat', [['role' => 'user', 'content' => 'hello']]); } catch (Abort $e) { $threw = $e->getMessage(); }
check('quotas: a background model call over its quota does not go', $threw !== null && str_contains($threw, 'quota'), (string)$threw);
$reply = $app->agent()->chat('web', 'hello there');
check('quotas: a question of yours still goes', $reply !== '' && !str_contains($reply, 'quota'), $reply);
$q->setLimits([]);
$before = (int)$app->store->q("SELECT COUNT(*) FROM usage WHERE source = 'voice'")->fetchColumn();
$fake = new FakeModel();
$fake->script = function ($last, $tools, $onUsage) { $onUsage(['model' => 'echo', 'in' => 10, 'out' => 5, 'cache_read' => 0, 'cache_write' => 0]); return 'Il était une fois.'; };
$app->providerOverride = $fake;
$app->agent()->chat('web', Agent::SPOKEN . ' raconte-moi une histoire courte');
check('quotas: what is asked aloud is counted as voice', (int)$app->store->q("SELECT COUNT(*) FROM usage WHERE source = 'voice'")->fetchColumn() > $before);
$was = (int)$app->store->q("SELECT COUNT(*) FROM usage WHERE source = 'voice'")->fetchColumn();
$app->agent()->chat('web', 'raconte-moi une autre histoire');
check('quotas: what is typed is not', (int)$app->store->q("SELECT COUNT(*) FROM usage WHERE source = 'voice'")->fetchColumn() === $was);
$app->providerOverride = null;

// the objectives' share of the plan's week
$hub = $app->agentHub();
$app->store->q('INSERT INTO agent_usage(machine, ts, five, five_reset, week, week_reset) VALUES(?,?,?,?,?,?)', ['m', time(), 10, time() + 3600, 62, time() + 3 * 86400]);
check('quotas: no share set, objectives do not wait for it', $hub->shareWait() === 0);
$q->setLimits(['objectives_week' => 60]);
check('quotas: the share used, objectives wait (6 h at most)', $hub->shareWait() === 6 * 3600);
$q->setLimits(['objectives_week' => 70]);
check('quotas: the share not reached, they go on', $hub->shareWait() === 0);
$q->setLimits(['objectives_week' => 60]);
$app->store->q('UPDATE agent_usage SET ts = ?', [time() - 3 * 3600]);
check('quotas: an old reading changes nothing', $hub->shareWait() === 0);
check('quotas: usage_report tells the quotas', str_contains($app->tools->run('usage_report', []), 'Quotas'));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
