<?php
declare(strict_types=1);
// 1.115.0 (Talia, J1-1 and J1-2): words said aloud are answered to be heard: the model is told to start with one to three
// short plain sentences (read aloud), details after a « --- » line (shown only), and never to end with an offer. Typed
// words are answered as before. The screen itself is checked in the browser (tests/browser/talia1115.mjs).
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App};

$d = test_dir('talia-screen');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$fake = new FakeModel();
$fake->script = function ($last, $tools, $on) { $on(['model' => 'fake', 'in' => 1, 'out' => 1, 'cache_read' => 0, 'cache_write' => 0, 'cost' => null]); return "Deux projets avancent.\n\n---\n- backup\n- debian"; };
$app->providerOverride = $fake;

$reply = $app->agent()->chat('web', Agent::SPOKEN . ' où en sont mes projets ?');
$seen = end($fake->calls);
$all = ($seen['system'] ?? '') . "\n" . ($seen['context'] ?? '') . "\n" . json_encode($seen['messages'] ?? [], JSON_UNESCAPED_UNICODE);
check('talia screen: said aloud, the model is told to answer to be heard (short, plain, details after ---, no offer)',
    str_contains($all, 'The user said this message aloud') && str_contains($all, 'a line holding only ---') && str_contains($all, 'Never end with an offer'), mb_substr($all, -600));
check('talia screen: asked aloud for a report or an app, it is made and said in one sentence (J2-4)', str_contains($all, 'kb_make_document') && str_contains($all, 'app_save') && str_contains($all, 'in Files'));
check('talia screen: figures said aloud come with a card (J2-1)', str_contains($all, '```card') && str_contains($all, '\\"type\\":\\"line\\"') || str_contains($all, '"type":"line"'));
check('talia screen: the answer is kept whole in the conversation (the screen reads aloud only its first part)', str_contains($reply, "---\n- backup"), $reply);
$app->agent()->chat('web', 'où en sont mes projets ?');
$seen = end($fake->calls);
$all = ($seen['system'] ?? '') . "\n" . ($seen['context'] ?? '') . "\n" . json_encode($seen['messages'] ?? [], JSON_UNESCAPED_UNICODE);
check('talia screen: typed, no such instruction', !str_contains($all, 'The user said this message aloud'));

// 1.117.0 (J1-7): the answers to words said aloud are marked so in the conversation, the typed ones not
$msgs = array_values(array_filter($app->store->messagesAfter(0, 200, 0), fn($m) => $m['role'] === 'assistant'));
$meta = fn($m) => is_array($m['meta']) ? $m['meta'] : (json_decode((string)$m['meta'], true) ?: []);
check('talia said aloud: the answer to words said aloud is marked spoken', !empty($meta($msgs[0])['spoken']), json_encode($msgs[0]['meta'] ?? null));
check('talia said aloud: the answer to typed words is not', empty($meta($msgs[1])['spoken']));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
