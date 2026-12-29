<?php
declare(strict_types=1);
// The models that stop (ModelUpdates): what is sent to the inventory, what is accepted back, replacing, asking, going back.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, HouseRefused, ModelUpdates};

$dir = test_dir('model-updates');
$port = free_port(); $answer = "$dir/answer.json"; $seen = "$dir/seen.json";
file_put_contents("$dir/inventory.php", '<?php
file_put_contents(' . var_export($seen, true) . ' . (str_ends_with($_SERVER["REQUEST_URI"], "/software") ? ".software" : ""), json_encode(["path" => $_SERVER["REQUEST_URI"], "auth" => $_SERVER["HTTP_AUTHORIZATION"] ?? "", "body" => json_decode(file_get_contents("php://input"), true)]));
if (str_ends_with($_SERVER["REQUEST_URI"], "/software")) { http_response_code(404); exit("{}"); }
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
    check('the inventory receives names and prices, with the key', $s['path'] === '/api/v1/models/check' && $s['auth'] === 'Bearer tix_read' && in_array(['provider' => 'aki', 'model' => 'old-tl5', 'used' => true], $s['body']['models'], true)
        && !array_diff(array_unique(array_merge(...array_map('array_keys', $s['body']['models']))), ['provider', 'model', 'kind', 'price_in', 'price_out', 'used']) && array_keys($s['body']) === ['instance', 'models'], json_encode($s['path']));
    $used = fn(array $s) => array_values(array_map(fn($m) => $m['model'], array_filter($s['body']['models'], fn($m) => ($m['used'] ?? null) === true)));
    check('the models in use are marked, the rest of the catalogue is not', count($s['body']['models']) > 10 && !array_diff($used($s), ['old-tl5', 'kolibri-1-tl5']) && count($used($s)) === 2, json_encode($used($s)));
    $made = json_decode(file_get_contents("$seen.software"), true);
    check('the inventory is told what the assistant is made of, and nothing else', $made['path'] === '/api/v1/software' && $made['auth'] === 'Bearer tix_read' && $made['body'] === Talixio\Components::all(), json_encode(array_keys($made['body'])));
    check('no local model is sent', !array_filter($s['body']['models'], fn($m) => $m['provider'] === 'local'));
    check('an equivalent model replaces the one that stops, everywhere it is used', $r['switched'] === ['aki/old-tl5'] && $models($app) === ['fast' => 'kolibri-1-tl5', 'standard' => 'new-tl5', 'deep' => 'new-tl5'], json_encode([$r, $models($app)]));
    check('after a restart it is still replaced', $models(App::fromEnv())['standard'] === 'new-tl5');
    check('the second day says nothing more', $u->tick($now + 86400) === ['switched' => [], 'asked' => []]);
    $next = json_decode(file_get_contents($seen), true); $day2 = $used($next);
    check('the assistant keeps its number, which says nothing of the person', preg_match('/^[a-f0-9]{12}$/', $s['body']['instance']) === 1 && $next['body']['instance'] === $s['body']['instance'], json_encode($s['body']['instance']));
    check('once replaced, the new model is the one in use', in_array('new-tl5', $day2, true) && !in_array('old-tl5', $day2, true), json_encode($day2));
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

// ---- nothing dearer, elsewhere or of an unknown price without a yes
$late = $now + 6 * 86400;
$refuses = function (string $what, array $r, array $f = []) use ($fresh, $says, $stop, $now, $late, $models) {
    foreach ([true, false] as $auto) { // called equivalent by the inventory, or asked and left without an answer
        $says($stop(['auto' => $auto] + $r, $f));
        $fresh([], function (App $app) use ($what, $now, $late, $models, $auto, $says, $stop, $r, $f) {
            $u = $app->modelUpdates(); $first = $u->tick($now);
            check("$what: the page does not announce a replacement", array_filter(array_column($u->view()['items'], 'auto')) === []);
            $says($stop(['auto' => $auto] + $r, ['verdict' => 'ended'] + $f)); $then = $u->tick($late); $u->tick($late + 86400);
            $told = array_column($app->store->q('SELECT title FROM notifications')->fetchAll(), 'title');
            check("$what: never by itself, even once stopped" . ($auto ? ', even called equivalent' : ''), $first['switched'] === [] && $then['switched'] === [] && !in_array('new-tl5', $models($app), true), json_encode([$first, $then]));
            check("$what: asked, then alerted once", count(array_filter($told, fn($t) => str_contains($t, 'choose the next one'))) === 1 && count(array_filter($told, fn($t) => str_contains($t, 'nothing replaces it'))) === 1, json_encode($told));
        });
    }
};
$refuses('an input price clearly higher', ['usd' => ['price_in' => 0.6, 'price_out' => 1.1]]);
$refuses('an output price clearly higher', ['usd' => ['price_in' => 0.27, 'price_out' => 2.2]]);
$refuses('an unknown price', ['usd' => null]);
$says($stop(['auto' => false], ['model' => 'old-tl1'])); // a model AKI.IO may process anywhere: where it was is not known
$fresh(['TALIXIO_MODEL' => 'old-tl1', 'TALIXIO_MODEL_DEEP' => 'old-tl1'], fn(App $app) => check('from a region that is not known: never by itself', $app->modelUpdates()->tick($now)['switched'] === [] && $app->modelUpdates()->tick($late)['switched'] === [] && $models($app)['standard'] === 'old-tl1'));

// ---- the list written in the code (Sovereign::RETIRED), without an inventory or for a model it does not know
$end = strtotime('2027-01-07 09:00:00');
$alone = fn(string $model) => ['TALIXIO_MODEL' => $model, 'TALIXIO_MODEL_DEEP' => $model, 'TALIXIO_INVENTORY_URL' => ''];
$fresh($alone('gpt-oss-120b-tl5'), function (App $app) use ($models, $end) {
    $u = $app->modelUpdates();
    check('no inventory: the person is asked, nothing is replaced ahead', $u->tick($end - 9 * 86400) === ['switched' => [], 'asked' => ['aki/gpt-oss-120b-tl5']] && $models($app)['standard'] === 'gpt-oss-120b-tl5');
    check('no inventory: once stopped, the model at a close price is used', $u->tick($end + 86400)['switched'] === ['aki/gpt-oss-120b-tl5'] && $models($app)['standard'] === 'kolibri-1-tl5', json_encode($models($app)));
});
foreach (['', 'http://127.0.0.1:' . $port . '/'] as $url) {
    $says(['provider' => 'aki', 'model' => 'glm5.3-tl5', 'verdict' => 'unknown']);
    $fresh(['TALIXIO_INVENTORY_URL' => $url] + $alone('glm5.3-tl5'), function (App $app) use ($models, $end, $url) {
        $u = $app->modelUpdates();
        check('on the list only' . ($url ? ', unknown to the inventory' : '') . ': asked, and the choice of the person is used', $u->tick($end)['asked'] === ['aki/glm5.3-tl5'] && $u->decide('aki', 'glm5.3-tl5', 'kolibri-1-tl5', $end) === null && $models($app)['deep'] === 'kolibri-1-tl5');
    });
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
