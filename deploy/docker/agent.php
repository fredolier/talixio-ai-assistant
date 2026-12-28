<?php
declare(strict_types=1);
// The Talixio agent (multi-user server): the only service with access to Docker. Reached by the
// admin page (with a shared token) and by Caddy (/ask, for certificates in subdomain mode), on the
// internal control network only. Every route maps to one fixed action of Talixio\Fleet.
//   php -S 0.0.0.0:8090 /opt/talixio/deploy/docker/agent.php
require __DIR__ . '/../../src/autoload.php';

use Talixio\{Fleet, FleetServices};

ini_set('display_errors', '0');
set_time_limit(0);
$state = getenv('TALIXIO_STATE_DIR') ?: '/state';
$fleet = new Fleet($state);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$json = function (mixed $d, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
};

// Caddy, before getting a certificate for a subdomain: yes only for existing instances
if ($path === '/ask') { http_response_code($fleet->ask(strtolower((string)($_GET['domain'] ?? ''))) ? 200 : 404); return; }
// 1.249.0: an assistant's sign-in code to send, through Caddy's own door for it: the assistant's key, no token
if ($path === Talixio\FleetSignin::PATH) {
    $b = $method === 'POST' ? json_decode((string)file_get_contents('php://input', false, null, 0, 4096), true) : null;
    try { $sent = is_array($b) && (new Talixio\FleetSignin($fleet, $state))->send($b); $json(['ok' => $sent], $sent ? 200 : 403); }
    catch (\Throwable $e) { error_log('signin code: ' . $e->getMessage()); $json(['ok' => false], 422); }
    return;
}
if ($path === '/health') { $json(['ok' => true]); return; }

$token = (string)getenv('TALIXIO_AGENT_TOKEN');
if (strlen($token) < 32 || !hash_equals($token, (string)($_SERVER['HTTP_X_AGENT_TOKEN'] ?? ''))) { $json(['error' => 'forbidden'], 403); return; }
$b = json_decode((string)file_get_contents('php://input'), true) ?: [];

/** Long actions (update, rollback, model download, a service turned on or off, disk cleanup) run on their own; the admin page follows them in job.json. */
$background = function (string $kind, string $arg = '') use ($state, $json, $fleet): void {
    $job = $fleet->job();
    if (($job['state'] ?? '') === 'running') { $json(['error' => 'Another long action is running: ' . ($job['kind'] ?? '')], 409); return; }
    file_put_contents("$state/job.json", json_encode(['kind' => $kind, 'state' => 'running', 'message' => 'Starting…', 'log' => [], 'started' => time(), 'updated' => time()]));
    Talixio\Background::start([PHP_BINARY, __DIR__ . '/fleet-job.php', $kind, $arg], "$state/job.out");
    $json(['ok' => true]);
};

try {
    $m = [];
    match (true) {
        $path === '/instances' && $method === 'GET' => $json($fleet->shown() + ['clients' => (object)Fleet::publicClients($fleet->state()), 'settings' => Fleet::publicSettings($fleet->state()['settings']), 'trades' => \Talixio\Trade::choices(), 'rules' => \Talixio\FleetRules::catalog(), 'ai_providers' => array_map(fn($p) => ['id' => $p, 'name' => \Talixio\FleetAi::label(['provider' => $p])], \Talixio\FleetAi::providers()), 'signin' => ['session_hours' => \Talixio\Settings::SESSION_CHOICES, 'trust_days' => \Talixio\Settings::TRUST_CHOICES], 'features' => array_intersect_key(\Talixio\Trade::featureNames(), \Talixio\Trade::AREAS)]),
        $path === '/instances' && $method === 'POST' => $json($fleet->create((string)($b['id'] ?? ''), (string)($b['name'] ?? ''), (string)($b['email'] ?? ''),
            isset($b['memory_mb']) ? (int)$b['memory_mb'] : null, isset($b['cpus']) ? (float)$b['cpus'] : null, keptData: !empty($b['kept_data']))),
        (bool)preg_match('#^/instances/([a-z0-9-]+)/(' . Fleet::ACTIONS . ')$#', $path, $m) && $method === 'POST' => (function () use ($fleet, $state, $m, $b, $json) {
            [, $id, $act] = $m;
            if (Talixio\FleetCommons::is($fleet->state()['instances'][$id] ?? []) && !in_array($act, Talixio\FleetCommons::ACTIONS, true)) throw new InvalidArgumentException('This is a common library, not an assistant.');
            $colleagues = new Talixio\FleetColleagues($fleet, $state); $lang = ($b['lang'] ?? '') === 'fr' ? 'fr' : 'en';
            $r = match ($act) {
                'start' => $fleet->start($id), 'stop' => $fleet->stop($id), 'restart' => $fleet->restart($id), 'recreate' => $fleet->recreate($id),
                'suspend' => $fleet->suspend($id, true),
                'resume' => ['answer' => $colleagues->resume($id)],
                'access-link' => ['answer' => $colleagues->access($id, $lang, !empty($b['new']))],
                'reset-password' => ['password' => $fleet->resetPassword($id)],
                'reset-totp' => $fleet->resetTotp($id),
                'doctor' => ['text' => $fleet->doctor($id)],
                'logs' => ['text' => $fleet->logs($id, !empty($b['all']))],
                'backup' => ['text' => $fleet->backup($id)],
                'limits' => $fleet->setLimits($id, (int)($b['memory_mb'] ?? 1024), (float)($b['cpus'] ?? 1.5)),
                'links' => ['links' => $fleet->setLinks($id, array_map('strval', (array)($b['links'] ?? [])))],
                'rename' => $fleet->rename($id, (string)($b['name'] ?? ''), (string)($b['email'] ?? '')),
                'remove' => $fleet->remove($id, !empty($b['delete_data'])),
                'sandbox' => $fleet->setSandbox($id, !empty($b['on'])),
                'offer' => $fleet->setOffer($id, (string)($b['trade'] ?? ''), (float)($b['ai_monthly'] ?? 0), isset($b['without']) && is_array($b['without']) ? $b['without'] : null),
                'rules' => $fleet->setRules($id, (array)($b['rules'] ?? []), (string)($b['ai_pack'] ?? '')),
                'signin' => $fleet->setSignin($id, (array)($b['signin'] ?? [])),
                'web-server' => $fleet->setWebServer($id, (string)($b['server'] ?? '')),
            };
            $json(is_array($r) ? $r : ['ok' => true]);
        })(),
        (bool)preg_match('#^/clients/([a-z0-9-]+)/add$#', $path, $m) && $method === 'POST' => $json(['answer' => (new Talixio\FleetColleagues($fleet, $state))->addTo($m[1], $b)]),
        (bool)preg_match('#^/clients/([a-z0-9-]+)/house$#', $path, $m) && $method === 'POST' => (function () use ($fleet, $m, $b, $json) { $fleet->setHouse($m[1], (string)($b['what'] ?? ''), (array)($b['value'] ?? [])); $json(['ok' => true]); })(),
        (bool)preg_match('#^/ai-packs/([a-z0-9-]+)$#', $path, $m) && $method === 'POST' => (function () use ($fleet, $m, $b, $json) { $fleet->setAiPack($m[1], isset($b['pack']) ? (array)$b['pack'] : null); $json(['ok' => true]); })(),
        $path === '/settings' && $method === 'POST' => (function () use ($fleet, $b, $json) {
            $before = $fleet->state()['settings'];
            $after = $fleet->setSettings($b);
            $fleet->reloadCaddy();
            if (($before['domain'] ?? null) !== $after['domain']) { try { (new FleetServices($fleet))->domainChanged(); } catch (\Throwable $e) { error_log('collabora: ' . $e->getMessage()); } }
            if (($before['ollama'] ?? true) !== $after['ollama']) { try { $fleet->setOllama($after['ollama']); } catch (\Throwable $e) { error_log('ollama: ' . $e->getMessage()); } }
            // what instances get from these settings changed: make their containers again
            $keys = ['rules', 'law', 'mode', 'ollama', 'ollama_model', 'google_client_id', 'google_client_secret', 'email_authserv', 'domain', 'eu_provider', 'eu_key', 'eu_url', 'inventory_url', 'inventory_key', 'inventory_ip', 'eu_only', 'eu_lock_mode', 'eu_lock_hosts'];
            $redo = array_filter($keys, fn($k) => ($before[$k] ?? null) !== ($after[$k] ?? null));
            if ($redo) foreach (array_keys($fleet->state()['instances']) as $id) $fleet->recreate($id);
            $json(['settings' => Fleet::publicSettings($after), 'recreated' => (bool)$redo]);
        })(),
        $path === '/server' => $json($fleet->server()),
        $path === '/caddyfile' => $json(['caddyfile' => $fleet->caddyfile()]),
        $path === '/check-update' => $json($fleet->checkUpdate((string)($_GET['branch'] ?? (getenv('TALIXIO_GIT_BRANCH') ?: 'main')))),
        $path === '/job' => $json($fleet->job()),
        $path === '/night' => $json((object)(new Talixio\FleetNight($fleet, $state))->state()),
        $path === '/store' && $method === 'GET' => $json($fleet->storeState()),
        $path === '/store/decide' && $method === 'POST' => $json(['submission' => $fleet->storeDecide((string)($b['id'] ?? ''), !empty($b['approve']), (string)($b['note'] ?? ''))]),
        $path === '/store/add' && $method === 'POST' => $json(['id' => $fleet->storeAdd((string)($b['kind'] ?? ''), (array)($b['data'] ?? []))]),
        $path === '/store/add-faq' && $method === 'POST' => $json(['added' => $fleet->storeAddFaq()]),
        $path === '/store/remove' && $method === 'POST' => (function () use ($fleet, $b, $json) { $fleet->storeRemove((string)($b['id'] ?? '')); $json(['ok' => true]); })(),
        $path === '/update' && $method === 'POST' => $background('update', (string)($b['branch'] ?? (getenv('TALIXIO_GIT_BRANCH') ?: 'main'))),
        $path === '/rollback' && $method === 'POST' => $background('rollback'),
        $path === '/clean' && $method === 'POST' => $background('clean'), // takes nothing from the page: what goes is written in Fleet::clean
        $path === '/pull-model' && $method === 'POST' => $background('pull-model', (string)($b['model'] ?? '')),
        $path === '/service' && $method === 'POST' => $background('service', json_encode(FleetServices::request($b))), // one of a closed list, checked before anything runs
        $path === '/transfer' && $method === 'POST' => (function () use ($background, $b) {
            if (!Fleet::validId((string)($b['id'] ?? ''))) throw new \InvalidArgumentException('The identifier is 2 to 30 lower-case letters, digits or dashes, starting with a letter.');
            if (!preg_match('#^https://\S+$#', (string)($b['source'] ?? '')) || !preg_match('/^tx-[0-9a-f]{40}$/', (string)($b['code'] ?? ''))) throw new \InvalidArgumentException('The old assistant\'s address (https://…) and its transfer code (tx-…) are needed.');
            $background('transfer', json_encode(array_intersect_key($b, array_flip(['id', 'name', 'source', 'code', 'final']))));
        })(),
        default => $json(['error' => 'not found'], 404),
    };
} catch (\InvalidArgumentException $e) {
    $json(['error' => $e->getMessage()], $e->getCode() === \Talixio\Fleet::KEPT_DATA ? 409 : 400);
} catch (\Throwable $e) {
    error_log('agent: ' . $e->getMessage());
    $json(['error' => $e->getMessage()], 500);
}
