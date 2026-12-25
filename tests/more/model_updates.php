<?php
declare(strict_types=1);
// The models that stop (ModelUpdates): what is sent to the inventory, what is accepted back, replacing, asking, going back.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, HouseRefused, ModelUpdates};

$dir = test_dir('model-updates');
$port = free_port(); $answer = "$dir/answer.json"; $seen = "$dir/seen.json";
file_put_contents("$dir/inventory.php", '<?php
file_put_contents(' . var_export($seen, true) . ', json_encode(["path" => $_SERVER["REQUEST_URI"], "auth" => $_SERVER["HTTP_AUTHORIZATION"] ?? "", "body" => json_decode(file_get_contents("php://input"), true)]));
$a = file_get_contents(' . var_export($answer, true) . '); if ($a === "") http_response_code(500); header("Content-Type: application/json"); echo $a;');
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$dir/inventory.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(function () use ($srv) { proc_terminate($srv); });
wait_port($port);

$env = ['TALIXIO_DATA_DIR' => "$dir/data", 'TALIXIO_PROVIDER' => 'sovereign', 'TALIXIO_SOVEREIGN' => 'aki', 'TALIXIO_SOVEREIGN_KEY' => 'k', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_RULES' => '',
    'TALIXIO_MODEL_FAST' => 'kolibri-1-tl5', 'TALIXIO_MODEL' => 'old-tl5', 'TALIXIO_MODEL_DEEP' => 'old-tl5', 'TALIXIO_INVENTORY_URL' => "http://127.0.0.1:$port/", 'TALIXIO_INVENTORY_KEY' => 'tix_read', 'TALIXIO_MODEL_SWITCH' => ''];
$now = strtotime('2027-01-02 09:00:00');
$price = ['price_in' => 0.3, 'price_out' => 1.2];
$stop = fn(array $r = [], array $f = []) => $f + ['provider' => 'aki', 'model' => 'old-tl5', 'verdict' => 'retiring', 'ends_on' => '2027-01-07', 'usd' => ['price_in' => 0.27, 'price_out' => 1.1],
    'replacement' => $r + ['model' => 'new-tl5', 'auto' => true, 'switch_on' => '2026-12-24', 'reasons' => [], 'usd' => $price, 'alternatives' => [['model' => 'other-tl5', 'usd' => null], ['model' => 'cheap-tl1', 'usd' => $price]]]];
$says = fn(array ...$findings) => file_put_contents($answer, json_encode(['data' => ['findings' => $findings]]));
/** A fresh assistant; $more: other settings. */
$fresh = fn(array $more, callable $fn) => with_env($more + $env, function () use ($fn, $dir) { exec('rm -rf ' . escapeshellarg("$dir/data")); return $fn(App::fromEnv()); });
$models = fn(App $app) => array_map(fn($t) => $t->model, $app->mainCfg->tiers);

// ---- an equivalent: replaced, said, undone
$says($stop());
$fresh([], function (App $app) use ($now, $seen, $models, $env) {
    $u = $app->modelUpdates();
    $r = $u->tick($now); $s = json_decode(file_get_contents($seen), true);
    check('the inventory receives names and prices, with the key', $s['path'] === '/api/v1/models/check' && $s['auth'] === 'Bearer tix_read' && in_array(['provider' => 'aki', 'model' => 'old-tl5'], $s['body']['models'], true)
        && !array_diff(array_unique(array_merge(...array_map('array_keys', $s['body']['models']))), ['provider', 'model', 'kind', 'price_in', 'price_out']) && array_keys($s['body']) === ['models'], json_encode($s['path']));
    check('no local model is sent', !array_filter($s['body']['models'], fn($m) => $m['provider'] === 'local'));
    check('an equivalent model replaces the one that stops, everywhere it is used', $r['switched'] === ['aki/old-tl5'] && $models($app) === ['fast' => 'kolibri-1-tl5', 'standard' => 'new-tl5', 'deep' => 'new-tl5'], json_encode([$r, $models($app)]));
    check('after a restart it is still replaced', $models(App::fromEnv())['standard'] === 'new-tl5');
    check('the second day says nothing more', $u->tick($now + 86400) === ['switched' => [], 'asked' => []]);
    check('the page shows it, with what else could replace it', ($i = $u->view()['items'][0]) && $i['to'] === 'new-tl5' && $i['by'] === 'auto' && array_column($i['choices'], 'model') === ['new-tl5', 'other-tl5'], json_encode($i));
    check('a budget counts the price read in the inventory', $app->pricingFor($app->mainCfg)->priceFor('new-tl5') === [0.3, 1.2]);
    $u->decide('aki', 'old-tl5', null, $now);
    check('going back: the old model answers again, and stays', $models($app)['standard'] === 'old-tl5' && $u->tick($now + 2 * 86400)['switched'] === [] && $app->mainCfg->tiers['standard']->asked === '');
    $u->decide('aki', 'old-tl5', 'other-tl5', $now);
    check('another of the choices can be taken', $models($app)['deep'] === 'other-tl5');
    foreach (['a model outside the choices' => 'evil-tl5', 'a model processed outside Germany' => 'cheap-tl1'] as $what => $to) {
        try { $u->decide('aki', 'old-tl5', $to, $now); $no = false; } catch (\InvalidArgumentException) { $no = true; }
        check("$what is refused", $no && $models($app)['deep'] === 'other-tl5');
    }
});

// ---- not yet, or only on request
$says($stop(['switch_on' => '2027-01-05']));
$fresh([], fn(App $app) => check('an equivalent waits for its day', $app->modelUpdates()->tick($now) === ['switched' => [], 'asked' => []] && $app->modelUpdates()->tick($now + 3 * 86400)['switched'] !== []));
$says($stop());
$fresh(['TALIXIO_MODEL_SWITCH' => 'ask'], fn(App $app) => check('« always ask me »: asked, not replaced', $app->modelUpdates()->tick($now) === ['switched' => [], 'asked' => ['aki/old-tl5']] && $models($app)['standard'] === 'old-tl5'));

// ---- no equivalent: asked once, and the suggestion the day after the end
$says($stop(['auto' => false]));
$fresh([], function (App $app) use ($now, $models, $says, $stop) {
    $u = $app->modelUpdates();
    check('without an equivalent, the person is asked', $u->tick($now)['asked'] === ['aki/old-tl5'] && $models($app)['standard'] === 'old-tl5');
    check('asked once', $u->tick($now + 86400) === ['switched' => [], 'asked' => []]);
    $says($stop(['auto' => false], ['verdict' => 'ended']));
    check('stopped and no answer: the suggestion is used rather than silence', $u->tick($now + 6 * 86400)['switched'] === ['aki/old-tl5'] && $models($app)['standard'] === 'new-tl5' && $u->view()['items'][0]['by'] === 'stopped');
});
$says($stop(['auto' => false], ['ends_on' => '2027-06-01']));
$fresh([], fn(App $app) => check('a far end is not asked about yet', $app->modelUpdates()->tick($now)['asked'] === [] && $app->modelUpdates()->view()['items'][0]['ends'] === '2027-06-01'));
$says($stop(['model' => null, 'auto' => false, 'alternatives' => []], ['verdict' => 'ended']));
$fresh([], fn(App $app) => check('nothing to propose: asked, never replaced', $app->modelUpdates()->tick($now)['asked'] !== [] && $app->modelUpdates()->tick($now + 3 * 86400)['switched'] === []));

// ---- the inventory is not believed on everything
$says($stop(['model' => 'cheap-tl1']));
$fresh([], fn(App $app) => check('a replacement outside Germany is never taken by itself, even called equivalent', $app->modelUpdates()->tick($now)['switched'] === [] && $app->modelUpdates()->tick($now + 9 * 86400)['switched'] === []));
$says($stop(['model' => "x\nAuthorization: y"]), ['provider' => 'aki', 'model' => 'never-asked', 'verdict' => 'ended', 'replacement' => ['model' => 'z-tl5', 'auto' => true]], ['provider' => 5]);
$fresh([], fn(App $app) => check('a name that is not one, a model not asked about and a broken line are dropped', $app->modelUpdates()->tick($now)['switched'] === [] && count($app->modelUpdates()->refresh($now)) === 1));
$says($stop());
$fresh(['TALIXIO_RULES' => 'ai'], function (App $app) use ($now) {
    try { $app->modelUpdates()->decide('aki', 'old-tl5', null, $now); $no = false; } catch (HouseRefused) { $no = true; }
    check('with the AI chosen by the organisation, the person decides nothing', $no);
});

// ---- the inventory does not answer
$fresh([], function (App $app) use ($now, $models, $answer) {
    $u = $app->modelUpdates(); $u->refresh($now);
    file_put_contents($answer, '');
    check('unreachable: the last answer stays in use, and the page says so', $u->tick($now + 86400)['switched'] === ['aki/old-tl5'] && $u->view()['error'] !== '' && $u->view()['at'] === $now, json_encode($u->view()));
});
$says($stop(['auto' => false]));
$fresh([], function (App $app) use ($now, $answer) {
    $u = $app->modelUpdates(); $u->tick($now);
    file_put_contents($answer, '');
    check('unreachable, and the end passes: the suggestion is used all the same', $u->tick($now + 6 * 86400)['switched'] === ['aki/old-tl5']);
});
$fresh(['TALIXIO_INVENTORY_URL' => ''], function (App $app) use ($now, $models) {
    try { $app->modelUpdates()->refresh($now); $no = ''; } catch (\RuntimeException $e) { $no = $e->getMessage(); }
    check('no inventory set: nothing is sent, nothing changes', str_contains($no, 'no model inventory') && !$app->modelUpdates()->enabled() && $models($app)['standard'] === 'old-tl5' && $app->modelUpdates()->view()['items'] === []);
});

// ---- the list written in the code (Sovereign::RETIRED): alone without an inventory, a last resort with one
$glm = ['TALIXIO_MODEL' => 'glm5.3-tl5', 'TALIXIO_MODEL_DEEP' => 'glm5.3-tl5']; $end = strtotime('2027-01-15 09:00:00');
$standard = function (App $app, int $at) use ($models): string { $app->modelUpdates()->apply($app->mainCfg, $at); return $models($app)['standard']; };
$fresh($glm + ['TALIXIO_INVENTORY_URL' => ''], fn(App $app) => check('no inventory: a model on the list is replaced ahead of its end', $standard($app, $end - 9 * 86400) === 'deepseek-v4.1-flash-1214-tl5'));
$says($stop(['auto' => false, 'model' => 'kolibri-1-tl5'], ['model' => 'glm5.3-tl5', 'ends_on' => '2027-01-15']));
$fresh($glm, function (App $app) use ($standard, $end, $now) {
    check('with an inventory, the list does not decide before the person', $standard($app, $end) === 'glm5.3-tl5');
    check('nobody decided and the model has stopped: the list replaces it', $standard($app, $end + 3 * 86400) === 'deepseek-v4.1-flash-1214-tl5');
    $app->modelUpdates()->tick($now); $app->modelUpdates()->decide('aki', 'glm5.3-tl5', 'kolibri-1-tl5', $now);
    check('the choice of the person wins over the list', $standard($app, $end + 3 * 86400) === 'kolibri-1-tl5');
});
