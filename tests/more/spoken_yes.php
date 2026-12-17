<?php
declare(strict_types=1);
// 1.110.0 (Talia, J0-1): a « oui » said aloud approved whatever request waited alone, a routine's included, though nobody
// had read it to you: a « oui » said to something else (« oui, je sais »), or heard by the microphone from the room, ran a
// send or a payment. A spoken « yes » now approves only the request read back to you on this channel, for 30 seconds.
// The attack is replayed through the web app (Talia sends `voice: true`) and through a voice note's transcript.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App, Approvals};

$d = test_dir('spoken-yes');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$ask = function (string $channel, string $text, int $routine = 0) use ($app): int {
    $app->channel = $channel;
    $r = $app->approvals()->request('kb_save_note', ['name' => "$text.md", 'folder' => '/Notes', 'content' => $text], "Run kb_save_note: $text", $routine);
    $app->channel = '';
    return (int)(preg_match('/request #(\d+)/', $r, $m) ? $m[1] : 0);
};
$status = fn(int $id) => $app->approvals()->get($id)['status'];

// the routine's request waits alone: the attack
$routine = $ask('schedule', 'routine-transfer', 7);
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' oui');
check('spoken yes: a spoken « oui » with nothing read back approves nothing, not even the only request waiting (a routine\'s)',
    $status($routine) === 'pending' && str_contains($reply, 'Nothing was read back'), $reply);
$reply = $app->agent()->chat('web', Agent::SPOKEN . " oui $routine");
check('spoken yes: nor does « oui » with its number, unread', $status($routine) === 'pending', $reply);
check('spoken yes: a typed « oui » still answers the only request waiting (unchanged)', Approvals::parseReply('oui') === [true, null]);

// read back, then too late
$read = $app->approvals()->readBack($routine, 'web');
check('spoken yes: reading a request back gives the words to say and the window', $read['id'] === $routine && str_contains($read['say'], "#$routine")
    && str_contains($read['say'], 'routine-transfer') && $read['until'] === time() + Approvals::SPOKEN_WINDOW, json_encode($read));
$app->store->q('UPDATE approvals SET read_at = ? WHERE id = ?', [time() - Approvals::SPOKEN_WINDOW - 1, $routine]);
$app->agent()->chat('web', Agent::SPOKEN . ' oui');
check('spoken yes: past the window the « oui » approves nothing', $status($routine) === 'pending');

// read on another channel: nothing here
$app->approvals()->readBack($routine, 'telegram');
$app->agent()->chat('web', Agent::SPOKEN . ' oui');
check('spoken yes: a request read back on another channel is not answered from this one', $status($routine) === 'pending');

// two requests: the one read back, and only it
$mail = $ask('web', 'mail-to-client');
$app->approvals()->readBack($mail, 'web');
$reply = $app->agent()->chat('web', Agent::SPOKEN . " oui $routine");
check('spoken yes: a number other than the one read back approves nothing', $status($routine) === 'pending' && $status($mail) === 'pending'
    && str_contains($reply, "#$mail") && str_contains($reply, "#$routine"), $reply);
$app->agent()->chat('web', Agent::SPOKEN . ' oui');
check('spoken yes: « oui » approves the request read back, and only it (held, 1.116.0)', $status($mail) === 'held' && $status($routine) === 'pending');
$app->approvals()->release(time() + Approvals::HOLD);
check('spoken yes: once its hold is over it runs', $status($mail) === 'done');
$app->agent()->chat('web', Agent::SPOKEN . ' oui');
check('spoken yes: once answered, a second « oui » approves nothing else', $status($routine) === 'pending');

// « non »: the same rule
$app->approvals()->readBack($routine, 'web');
$app->agent()->chat('web', Agent::SPOKEN . ' non');
check('spoken yes: « non » refuses the request read back', $status($routine) === 'rejected');
check('spoken yes: a request already decided cannot be read back', $app->approvals()->readBack($routine, 'web') === null);

// the same through the web app: Talia sends voice: true
$w = test_dir('spoken-yes-web');
$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$web('/api/login', ['password' => 'a-long-password-123']);
putenv("TALIXIO_DATA_DIR=$w"); $wa = App::fromEnv(); $wa->cfg->notify = [];
$wa->channel = 'schedule';
$r = $wa->approvals()->request('kb_save_note', ['name' => 'x.md', 'folder' => '/Notes', 'content' => 'x'], 'Run kb_save_note: x', 3);
$wid = (int)(preg_match('/request #(\d+)/', $r, $m) ? $m[1] : 0);
$res = $web('/api/chat', ['text' => 'oui', 'voice' => true]);
$st = fn() => $wa->store->q('SELECT status FROM approvals WHERE id = ?', [$wid])->fetchColumn();
check('spoken yes (web): « oui » sent as spoken by Talia approves nothing unread', $res['_code'] === 200 && $st() === 'pending', $res['_raw']);
$said = array_values(array_filter($res['messages'] ?? [], fn($x) => $x['role'] === 'user'));
check('spoken yes (web): the message keeps the spoken mark', str_starts_with((string)($said[0]['content'] ?? ''), Agent::SPOKEN), json_encode($said));
$rb = $web("/api/approvals/$wid/read", []);
check('spoken yes (web): POST /api/approvals/N/read answers with the words to say', $rb['_code'] === 200 && ($rb['id'] ?? 0) === $wid && str_contains((string)($rb['say'] ?? ''), "#$wid"), $rb['_raw']);
check('spoken yes (web): reading an unknown request is a 404', $web('/api/approvals/999/read', [])['_code'] === 404);
$web('/api/chat', ['text' => 'oui', 'voice' => true]);
check('spoken yes (web): after the read back, the spoken « oui » approves it (held a few seconds)', $st() === 'held', (string)$st());
$wa->store->q('UPDATE approvals SET hold_until = ? WHERE id = ?', [time() - 1, $wid]);
$web('/api/approvals');
check('spoken yes (web): the app\'s poll lets it go ahead once its hold is over, worker or not', $st() === 'done', (string)$st());

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
