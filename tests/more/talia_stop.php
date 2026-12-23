<?php
declare(strict_types=1);
// 1.116.0 (Talia, J1-6; PRD R249, R250 tranché par M47): « stop » cuts what was just approved. A « yes » said aloud is held a
// few seconds (Approvals::HOLD) before anything goes out; « stop » (or the Stop button) in that time cancels it, and after it
// Talia says honestly that it already went ahead. Only words said aloud stop: a typed « stop » is a message like any other.
// Mode trajet: answers said aloud while driving are told that nothing is shown.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App, Approvals, QuickAnswers};

$d = test_dir('talia-stop');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$ask = function (string $text) use ($app): int {
    $app->channel = 'web';
    $r = $app->approvals()->request('kb_save_note', ['name' => "$text.md", 'folder' => '/Notes', 'content' => $text], "Run kb_save_note: $text");
    $app->channel = '';
    return (int)(preg_match('/request #(\d+)/', $r, $m) ? $m[1] : 0);
};
$status = fn(int $id) => $app->approvals()->get($id)['status'];
$yes = function (int $id) use ($app): string { $app->approvals()->readBack($id, 'web'); return $app->agent()->chat('web', Agent::SPOKEN . ' oui'); };

foreach (['stop', 'Stop.', 'Talia, stop !', 'arrête', 'arrete tout', 'annule', 'annule ça', 'stop Talia'] as $w)
    check("talia stop: « $w » is the word that cuts", QuickAnswers::isStop($w));
foreach (['stop telling me about the weather', 'arrête de m\'envoyer ça', 'stoppez la routine du lundi', 'annule le rendez-vous de demain', 'non'] as $w)
    check("talia stop: « $w » is not", !QuickAnswers::isStop($w));

// a spoken « oui », then « stop » within the hold: nothing runs
$a = $ask('mail-a');
$reply = $yes($a);
check('talia stop: a spoken « oui » holds the action and says how to cancel it', $status($a) === 'held' && str_contains($reply, 'stop'), $reply);
check('talia stop: the held action is listed for the app', array_column($app->approvals()->held('web'), 'id') === [$a]);
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' stop');
check('talia stop: « stop » said aloud cancels it, without a model', $status($a) === 'stopped' && str_contains($reply, 'Nothing went out'), $reply);
$app->approvals()->release(time() + 60);
check('talia stop: once stopped, it never runs', $status($a) === 'stopped' && !is_file("$d/kb/Notes/mail-a.md"));
check('talia stop: the conversation records it', (bool)array_filter($app->store->messagesAfter(0, 200, 0), fn($m) => str_contains($m['content'], 'Stopped before it went ahead: Run kb_save_note: mail-a')));

// too late: it already went ahead, Talia says so
$b = $ask('mail-b');
$yes($b);
$app->approvals()->release(time() + Approvals::HOLD);
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' stop');
check('talia stop: after the hold, « stop » says honestly that it already went ahead', $status($b) === 'done' && str_contains($reply, 'Too late'), $reply);

// a typed « stop » is not the word (it may be a routine's feedback), and another channel does not cut this one
$c = $ask('mail-c');
$yes($c);
$app->agent()->chat('web', 'stop');
check('talia stop: a typed « stop » does not cancel a held action', $status($c) === 'held');
$app->approvals()->stop('telegram');
check('talia stop: « stop » on another channel does not cut what was approved here', $status($c) === 'held');
$app->approvals()->release(time() + Approvals::HOLD);
check('talia stop: left alone, the held action runs', $status($c) === 'done');

// the typed and button approvals are not held (nothing changes for them)
$e = $ask('mail-e');
$app->approvals()->decide($e, true, 'web');
check('talia stop: an approval by button runs at once, as before', $status($e) === 'done');

// the web app: the Stop button, the list of what is held
$w = test_dir('talia-stop-web');
$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$web('/api/login', ['password' => 'a-long-password-123']);
putenv("TALIXIO_DATA_DIR=$w"); $wa = App::fromEnv(); $wa->cfg->notify = [];
$wa->channel = 'web';
$r = $wa->approvals()->request('kb_save_note', ['name' => 'x.md', 'folder' => '/Notes', 'content' => 'x'], 'Run kb_save_note: x');
$wid = (int)(preg_match('/request #(\d+)/', $r, $m) ? $m[1] : 0);
$web("/api/approvals/$wid/read", []);
$web('/api/chat', ['text' => 'oui', 'voice' => true]);
$list = $web('/api/approvals');
check('talia stop (web): GET /api/approvals lists what is held', array_column($list['held'] ?? [], 'id') === [$wid], $list['_raw']);
$res = $web('/api/talia/stop', []);
$st = $wa->store->q('SELECT status FROM approvals WHERE id = ?', [$wid])->fetchColumn();
check('talia stop (web): POST /api/talia/stop cancels it and says so', $res['_code'] === 200 && ($res['stopped'] ?? []) === [$wid] && $st === 'stopped', $res['_raw']);
check('talia stop (web): with nothing held, it just stops', $web('/api/talia/stop', [])['say'] === 'Stopped.');

// mode trajet: the model is told nothing is shown
$fake = new FakeModel();
$fake->script = function ($last, $tools, $on) { $on(['model' => 'fake', 'in' => 1, 'out' => 1, 'cache_read' => 0, 'cache_write' => 0, 'cost' => null]); return 'Deux projets avancent.'; };
$app->providerOverride = $fake;
$app->driving = true;
$app->agent()->chat('web', Agent::SPOKEN . ' où en sont mes projets ?');
$seen = end($fake->calls);
check('talia stop: driving, the model is told nothing is shown', str_contains(($seen['system'] ?? '') . ($seen['context'] ?? '') . json_encode($seen['messages'] ?? []), 'The user is driving'));
$app->driving = false;
$app->agent()->chat('web', Agent::SPOKEN . ' où en sont mes projets ?');
$seen = end($fake->calls);
check('talia stop: not driving, no such instruction', !str_contains(($seen['system'] ?? '') . ($seen['context'] ?? '') . json_encode($seen['messages'] ?? []), 'The user is driving'));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
