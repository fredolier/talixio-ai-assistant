<?php
declare(strict_types=1);
// 1.118.0 (Talia, J1-3; PRD R158, R267): what a « yes » said aloud may approve. Before, a spoken « oui » to a request read
// back ran it whatever it was: an email to a client, a shell command, a payment through a connector. Now: class A (it can be
// undone) runs after the hold; class B (it leaves the server) waits for a touch on the screen; class C (code, installs,
// money) is never approved by voice. Settings can make an action stricter, never looser. « oui, mais … » sets the request
// aside and the model prepares it again with the change.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App, Approvals, VoiceRules, QuickAnswers};

$d = test_dir('talia-classes');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$rules = $app->voiceRules();
check('voice classes: a note is A, an email B, a shell command C', $rules->classOf('kb_save_note') === 'A' && $rules->classOf('mail_send') === 'B' && $rules->classOf('shell_run') === 'C');
check('voice classes: a calendar entry is A, with guests B (they get an invitation)', $rules->classOf('calendar_add', ['title' => 'x']) === 'A' && $rules->classOf('calendar_add', ['attendees' => ['a@b.c']]) === 'B');
check('voice classes: a connector\'s action is B, its payment or declaration C', $rules->classOf('mcp_crm_add_contact') === 'B' && $rules->classOf('mcp_bank_transfer') === 'C' && $rules->classOf('mcp_dolibarr_invoice_validate') === 'C');
check('voice classes: an unknown action is B', $rules->classOf('something_new') === 'B');
$app->cfg->voiceClasses = 'mail_send = C; kb_save_note=B; shell_run = A; nonsense';
check('voice classes: the setting makes an action stricter', $rules->classOf('mail_send') === 'C' && $rules->classOf('kb_save_note') === 'B');
check('voice classes: never looser (shell_run = A changes nothing)', $rules->classOf('shell_run') === 'C');
check('voice classes: the setting is read leniently', VoiceRules::parse("a_b = c\nx=y, mail_send=b") === ['a_b' => 'C', 'mail_send' => 'B']);
$app->cfg->voiceClasses = '';

$ask = function (string $tool, array $args, string $summary) use ($app): int {
    $app->channel = 'web';
    $r = $app->approvals()->request($tool, $args, $summary);
    $app->channel = '';
    return (int)(preg_match('/request #(\d+)/', $r, $m) ? $m[1] : 0);
};
$status = fn(int $id) => $app->approvals()->get($id)['status'];

// the attack: a spoken « oui » to an email read back
$mail = $ask('mail_send', ['to' => 'client@example.com', 'subject' => 'x', 'body' => 'y'], 'Send an email to client@example.com');
$read = $app->approvals()->readBack($mail, 'web');
check('voice classes: an email read back says it takes a touch on the screen', str_contains($read['say'], 'confirm on the screen'), $read['say']);
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' oui');
check('voice classes: a spoken « oui » does not send the email: it asks for a touch', $status($mail) === 'pending' && str_contains($reply, 'touch on the screen'), $reply);
$last = $app->store->messagesAfter(0, 500, 0); $last = end($last);
$meta = is_array($last['meta']) ? $last['meta'] : (json_decode((string)$last['meta'], true) ?: []);
check('voice classes: the answer carries the request to confirm (the Talia screen shows its buttons)', ($meta['confirm'] ?? 0) === $mail, json_encode($meta));
$app->driving = true;
$app->approvals()->readBack($mail, 'web');
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' oui');
check('voice classes: driving, it waits until you stop', $status($mail) === 'pending' && str_contains($reply, 'until you stop'), $reply);
$app->driving = false;
$app->approvals()->decide($mail, true, 'web');
check('voice classes: the touch (the app\'s button) approves it', in_array($status($mail), ['done', 'failed'], true));

// C: never by voice, but « non » still works
$sh = $ask('shell_run', ['command' => 'rm -rf /tmp/x'], 'Run a command');
$read = $app->approvals()->readBack($sh, 'web');
check('voice classes: a command read back says it is approved in the app only', str_contains($read['say'], 'in the app only'), $read['say']);
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' oui');
check('voice classes: a spoken « oui » never runs a command', $status($sh) === 'pending' && str_contains($reply, 'never approved by voice'), $reply);
$app->approvals()->readBack($sh, 'web');
$app->agent()->chat('web', Agent::SPOKEN . ' non');
check('voice classes: « non » refuses it (the voice may reduce)', $status($sh) === 'rejected');

// A: held, then runs
$note = $ask('kb_save_note', ['name' => 'n.md', 'folder' => '/Notes', 'content' => 'n'], 'Save a note');
$app->approvals()->readBack($note, 'web');
$app->agent()->chat('web', Agent::SPOKEN . ' oui');
check('voice classes: a note is approved by voice (held, then runs)', $status($note) === 'held');

// « oui, mais … »
check('yes but: parsed', QuickAnswers::parseYesBut('oui, mais en français') === 'en français' && QuickAnswers::parseYesBut('Yes but shorter please') === 'shorter please' && QuickAnswers::parseYesBut('oui') === null && QuickAnswers::parseYesBut('mais non') === null);
$fake = new FakeModel();
$fake->script = function ($last, $tools, $on) { $on(['model' => 'fake', 'in' => 1, 'out' => 1, 'cache_read' => 0, 'cache_write' => 0, 'cost' => null]); return 'Je le refais en français.'; };
$app->providerOverride = $fake;
$m2 = $ask('mail_send', ['to' => 'client@example.com', 'subject' => 'x', 'body' => 'hello'], 'Send an email to client@example.com');
$app->approvals()->readBack($m2, 'web');
$app->agent()->chat('web', Agent::SPOKEN . ' oui, mais en français');
$seen = end($fake->calls);
$all = ($seen['system'] ?? '') . ($seen['context'] ?? '') . json_encode($seen['messages'] ?? [], JSON_UNESCAPED_UNICODE);
check('yes but: the request is set aside, nothing sent', $status($m2) === 'revised');
check('yes but: the model is told the change and to ask again', str_contains($all, "Answer to request #$m2") && str_contains($all, 'en français') && str_contains($all, 'Prepare the same action again'), mb_substr($all, -500));
$app->agent()->chat('web', Agent::SPOKEN . ' oui, mais plus court');
$seen = end($fake->calls);
check('yes but: with nothing read back, it is an ordinary message (nothing set aside)', !str_contains(($seen['system'] ?? '') . ($seen['context'] ?? '') . json_encode($seen['messages'] ?? []), 'Answer to request'));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
