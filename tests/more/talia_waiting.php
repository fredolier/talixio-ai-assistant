<?php
declare(strict_types=1);
// 1.113.0 (Talia, J1-4): « lis-moi la demande » reads the oldest request back from the server (its own words, never the
// model's) and opens the 30-second window of the spoken « yes »; « qu'est-ce qui m'attend ? » counts what waits.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App, QuickAnswers};

$d = test_dir('talia-waiting');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$ask = function (string $channel, string $text, int $space = 0) use ($app): int {
    $app->channel = $channel; $was = $app->space; $app->setSpace($space);
    $r = $app->approvals()->request('kb_save_note', ['name' => "$text.md", 'folder' => '/Notes', 'content' => $text], "Run kb_save_note: $text");
    $app->channel = ''; $app->setSpace($was);
    return (int)(preg_match('/request #(\d+)/', $r, $m) ? $m[1] : 0);
};
$status = fn(int $id) => $app->approvals()->get($id)['status'];

check('talia waiting: the phrases are understood, a sentence is not', QuickAnswers::parseWaiting('Lis-moi la demande.') === 'read' && QuickAnswers::parseWaiting('relis la demande en attente ?') === 'read'
    && QuickAnswers::parseWaiting('read me the request') === 'read' && QuickAnswers::parseWaiting('Qu’est-ce qui m’attend ?') === 'count' && QuickAnswers::parseWaiting("what's waiting for me?") === 'count'
    && QuickAnswers::parseWaiting('lis-moi la demande de devis du client et résume-la') === null);
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' lis-moi la demande');
check('talia waiting: nothing to read says so', str_contains($reply, 'Nothing waits for your approval'), $reply);
check('talia waiting: nothing waits', str_contains($app->agent()->chat('web', "qu'est-ce qui m'attend ?"), 'Nothing waits for you'));

$first = $ask('schedule', 'first-request');
$second = $ask('web', 'second-request');
$reply = $app->agent()->chat('web', "Qu'est-ce qui m'attend ?");
check('talia waiting: the count', str_contains($reply, '2 request(s) to approve') && str_contains($reply, 'read me the request'), $reply);
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' lis-moi la demande');
check('talia waiting: the oldest is read back with its own words, the rest counted', str_contains($reply, "Request #$first: Run kb_save_note: first-request. Yes or no?")
    && str_contains($reply, '(1 more after this one.)') && $app->approvals()->spokenTarget('web') === $first, $reply);
$app->agent()->chat('web', Agent::SPOKEN . ' oui');
check('talia waiting: then a spoken « oui » approves that one only (held: « stop » can cancel it)', $status($first) === 'held' && $status($second) === 'pending');
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' lis-moi la demande');
$app->agent()->chat('web', Agent::SPOKEN . ' non');
check('talia waiting: the next one, then « non »', str_contains($reply, "#$second") && !str_contains($reply, 'more after') && $status($second) === 'rejected', $reply);

$cid = (int)$app->spaces()->save(['name' => 'Clients', 'privacy' => 'confidential'])['id'];
$secret = $ask('', 'secret-request', $cid);
$reply = $app->agent()->chat('signal', Agent::SPOKEN . ' lis-moi la demande');
check('talia waiting: a chat app hears only the number of a request from a space above Internal, and nothing is read back',
    str_contains($reply, "Request #$secret waits") && !str_contains($reply, 'secret-request') && $app->approvals()->spokenTarget('signal') === null, $reply);

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
