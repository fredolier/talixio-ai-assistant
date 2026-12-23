<?php
declare(strict_types=1);
// 1.127.0 (Talia, J3-7): the night mandate and the morning's pack. « mandat de nuit : … » becomes, until 08:00, one more
// standing rule the assistant answers the agents by (the user's kept limits still apply in code); « le point du matin »
// sums up the objectives and what waits, and ends the night. An ordinary sentence about the night sets nothing.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App, QuickAnswers};

$d = test_dir('talia-night');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$pilot = $app->pilot();

check('night: parsed', QuickAnswers::parseNight('Mandat de nuit : avance sur la migration, pas de push.') === 'avance sur la migration, pas de push'
    && QuickAnswers::parseNight('night mandate: nothing') === '' && QuickAnswers::parseNight("cette nuit, j'ai mal dormi") === null && QuickAnswers::parseNight('mandat') === null);
check('night: the morning', QuickAnswers::isMorning('Bonjour Talia !') && QuickAnswers::isMorning('le point du matin') && !QuickAnswers::isMorning('bonjour, peux-tu m\'aider ?'));

$reply = $app->agent()->chat('web', Agent::SPOKEN . ' mandat de nuit : avance sur la migration, réponds A quand c\'est recommandé');
$rule = $pilot->night();
check('night: noted until 08:00, said back', count($rule) === 1 && str_contains($rule[0], 'until 08:00') && str_contains($rule[0], 'avance sur la migration') && str_contains($reply, '08:00'), $reply);
$app->agentHub(); // its tables
$prompt = $pilot->boardPrompt(['id' => 'claude-code:x', 'cwd' => '/home/dev/p', 'machine' => 'm', 'last_message' => 'A) un B) deux', 'seq' => 1]);
check('night: the mandate is one of the standing rules the agents are answered by', str_contains($prompt, 'Tonight, until 08:00: avance sur la migration'), mb_substr($prompt, 0, 300));
check('night: it ends at 08:00', $pilot->night(strtotime('tomorrow 08:01')) === [] || $pilot->night(strtotime('08:01')) === []);
$s = $pilot->setNight('x', strtotime('today 07:50'));
check('night: given at 07:50, it holds until the next morning', $s['until'] === strtotime('tomorrow 08:00', strtotime('today 07:50')));
$pilot->setNight('avance', time());

$app->channel = 'web'; $app->approvals()->request('kb_save_note', ['name' => 'n.md', 'folder' => '/Notes', 'content' => 'n'], 'Save a note'); $app->channel = '';
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' bonjour Talia');
check('night: the morning pack says the objectives and what waits', str_contains($reply, 'No objective is running') && str_contains($reply, '1 request(s) to approve'), $reply);
check('night: and the night is over', $pilot->night() === []);
$app->agent()->chat('web', "cette nuit, j'ai mal dormi");
check('night: an ordinary sentence sets nothing', $pilot->night() === []);

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
