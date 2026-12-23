<?php
// 1.71.0 (the assessor, P7): the Europe lock as an allowlist. Today it refuses the services known to be outside Europe
// (a denylist): any other address (a model at your own address, a search service) goes out. With the lock on, a
// destination is now also checked against what is known to be in Europe or near: the European providers, the configured
// SearXNG, this server and its private network, and the hosts the owner lists. TALIXIO_EU_LOCK_MODE: observe refuses
// nothing more than before and journals what enforce would refuse; enforce refuses it. Owner's decision 2026-12-07 (own-d):
// enforce is the default; observe stays available.
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, Privacy, PrivacyBlocked, Settings};

$root = dirname(__DIR__, 2);
$d = test_dir('eulock');
$keep = [];
foreach (['TALIXIO_DATA_DIR' => "$d/data", 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_INSTANCE' => '',
    'TALIXIO_EU_LOCK_MODE' => '', 'TALIXIO_EU_LOCK_HOSTS' => '', 'TALIXIO_SOVEREIGN_ONLY' => ''] as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$app = App::fromEnv();
$c = $app->cfg; $pv = $app->privacy();
Privacy::trustAgain(); Privacy::$taint = 0; Privacy::begin(); $app->space = 0;
check('eu lock: a fresh config is enforce (the owner\'s choice), observe stays available', ($c->euLockMode ?? null) === 'enforce', (string)($c->euLockMode ?? ''));

// a model at an address that is not known to be in Europe (an OpenAI-compatible server somewhere)
$c->provider = 'openai'; $c->openaiBaseUrl = 'https://llm.unknown.example/v1'; $c->openaiKey = 'k';
$c->searxngUrl = 'https://searx.acme.example';
$go = function (string $url, string $purpose = 'model') use ($pv): string {
    try { Privacy::as($purpose, fn() => $pv->outbound($url, 100)); return 'sent'; } catch (PrivacyBlocked $e) { return $e->getMessage(); }
};
$rows = fn() => $app->store->q('SELECT * FROM egress ORDER BY id')->fetchAll();
$would = fn() => array_values(array_filter($rows(), fn($r) => (int)($r['eu_would'] ?? 0) === 1));

// the lock off: nothing changes, nothing is noted
$c->sovereignOnly = false;
check('eu lock: off, a model at an unknown address goes out and nothing is noted', $go('https://llm.unknown.example/v1/chat/completions') === 'sent' && $would() === []);

// observe: what passes today still passes; the journal says what enforce would refuse
$c->sovereignOnly = true; $c->euLockMode = 'observe';
$calls = ['model' => 'https://llm.unknown.example/v1/chat/completions', 'search' => 'https://search.unknown.example/api?q=x',
    'transcription' => 'https://stt.unknown.example/v1/audio', 'embeddings' => 'https://llm.unknown.example/v1/embeddings',
    'forecast' => 'https://forecast.unknown.example/predict', 'decision' => 'https://llm.unknown.example/v1/chat/completions'];
$res = []; foreach ($calls as $p => $u) $res[$p] = $go($u, $p);
check('eu lock: observe never blocks a call that passes today', array_unique(array_values($res)) === ['sent'], json_encode($res));
$w = $would();
check('eu lock: observe journals each call enforce would refuse, with its host and purpose', count($w) === 6
    && array_column($w, 'host') === ['llm.unknown.example', 'search.unknown.example', 'stt.unknown.example', 'llm.unknown.example', 'forecast.unknown.example', 'llm.unknown.example']
    && array_column($w, 'purpose') === array_keys($calls) && array_sum(array_column($w, 'blocked')) === 0, json_encode($w));
check('eu lock: today\'s denylist keeps working in observe', str_starts_with($go('https://api.anthropic.com/v1/messages'), 'blocked: only European providers may be used'));
$n = count($would());
check('eu lock: observe notes nothing for what is allowed', $go('https://api.mistral.ai/v1/embeddings', 'embeddings') === 'sent' && $go('https://searx.acme.example/search?q=x', 'search') === 'sent'
    && $go('http://127.0.0.1:11434/api/embed', 'embeddings') === 'sent' && count($would()) === $n);
check('eu lock: reading a web page is not what the lock is about', $go('https://example.org/', 'web') === 'sent' && count($would()) === $n);

// the Privacy page lists those hosts, and "Allow this host" adds one to the owner's list
$list = $pv->euWould();
check('eu lock: the Privacy page lists the hosts the lock would refuse, most used first', array_column($list, 'host') === ['llm.unknown.example', 'forecast.unknown.example', 'search.unknown.example', 'stt.unknown.example']
    && $list[0]['calls'] === 3 && $list[0]['purposes'] === ['model', 'embeddings', 'decision'], json_encode($list));
$api = (string)file_get_contents("$root/src/Web/Web.php");
check('eu lock: the Privacy page gets them, and has a route to allow one', str_contains($api, "'eu_would' => \$this->app->privacy()->euWould()") && str_contains($api, "\$path === '/api/privacy/eu-allow' && \$m === 'POST'"));
$saved = $pv->allowEuHost(' LLM.Unknown.example ');
check('eu lock: "Allow this host" adds it to the owner\'s list, in the settings', $saved === ['llm.unknown.example'] && Settings::load("$d/data")['TALIXIO_EU_LOCK_HOSTS'] === 'llm.unknown.example', json_encode([$saved, Settings::load("$d/data")['TALIXIO_EU_LOCK_HOSTS'] ?? null]));
check('eu lock: ... and keeps the hosts already listed, once each', $pv->allowEuHost('stt.unknown.example') === ['llm.unknown.example', 'stt.unknown.example'] && $pv->allowEuHost('llm.unknown.example') === ['llm.unknown.example', 'stt.unknown.example']);
check('eu lock: a host is a host name, not anything', str_contains((function () use ($pv) { try { $pv->allowEuHost('evil.example/../x'); return ''; } catch (\InvalidArgumentException $e) { return $e->getMessage(); } })(), 'host'));
$w = "$d/web"; mkdir($w, 0700);
$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123', 'TALIXIO_SOVEREIGN_ONLY' => '1']);
$web('/api/login', ['password' => 'a-long-password-123']);
$r1 = $web('/api/privacy/eu-allow', ['host' => 'Models.Example.org']); $r2 = $web('/api/privacy/eu-allow', ['host' => 'not a host']); $r3 = $web('/api/privacy');
check('eu lock: the route allows a host from the Privacy page, refuses what is not one, and the page gets the list', $r1['_code'] === 200 && $r1['hosts'] === ['models.example.org']
    && ($r2['_code'] ?? 0) === 400 && is_array($r3['eu_would'] ?? null) && ($r3['eu_lock'] ?? null) === ['on' => true, 'mode' => 'enforce', 'locked' => false], json_encode([$r1['_code'], $r1['hosts'] ?? null, $r2['_code'], $r3['eu_lock'] ?? null]));
$c->euLockHosts = ['llm.unknown.example', 'stt.unknown.example'];
check('eu lock: an allowed host leaves the list', array_column($pv->euWould(), 'host') === ['forecast.unknown.example', 'search.unknown.example']);

// enforce: an unknown host is refused, in the same words as today's lock; a listed host and local addresses pass
$c->euLockMode = 'enforce'; $c->euLockHosts = ['allowed.example'];
$r = $go('https://llm.unknown.example/v1/chat/completions');
check('eu lock: enforce refuses an unknown host, in the style of today\'s lock', str_starts_with($r, 'blocked: only European providers may be used (Settings → AI model): ') && str_contains($r, 'llm.unknown.example'), $r);
$last = $rows()[count($rows()) - 1];
check('eu lock: ... and the journal line says it was refused', (int)$last['blocked'] === 1 && $last['host'] === 'llm.unknown.example', json_encode($last));
check('eu lock: enforce refuses an unknown search or transcription host too', str_starts_with($go('https://search.unknown.example/api', 'search'), 'blocked: only European')
    && str_starts_with($go('https://stt.unknown.example/v1', 'transcription'), 'blocked: only European'));
$c->openaiBaseUrl = 'https://api.allowed.example/v1';
check('eu lock: enforce lets a listed host through, its subdomains too', $go('https://allowed.example/v1/x', 'search') === 'sent' && $go('https://api.allowed.example/v1/chat/completions') === 'sent'
    && str_starts_with($go('https://allowed.example.evil.example/x', 'search'), 'blocked'));
$local = [];
foreach (['http://127.0.0.1:11434/api/embed', 'http://[::1]:8080/x', 'http://10.0.0.5:8765/predict', 'http://192.168.1.20/v1', 'http://talixio-caddy:11434/api/embed', 'http://ollama.internal/api'] as $u)
    $local[$u] = $go($u, 'embeddings');
check('eu lock: enforce lets local, private and fleet-internal addresses through', array_unique(array_values($local)) === ['sent'], json_encode($local));
check('eu lock: enforce lets the European providers and the configured SearXNG through', $go('https://api.mistral.ai/v1/embeddings', 'embeddings') === 'sent'
    && $go('https://api.scaleway.ai/v1/audio', 'transcription') === 'sent' && $go('https://searx.acme.example/search', 'search') === 'sent');
check('eu lock: today\'s denylist keeps working in enforce', str_starts_with($go('https://api.openai.com/v1/embeddings', 'embeddings'), 'blocked: only European providers may be used'));
check('eu lock: enforce leaves what the lock is not about (a web page) alone', $go('https://example.org/', 'web') === 'sent');
// own-d (enforce by default): the person's own settings that the lock does not know are listed in Settings (the "Still
// outside Europe" card) before a request is refused, with where to allow them
$c->euLockHosts = []; $c->provider = 'openai'; $c->openaiBaseUrl = 'https://llm.unknown.example/v1'; $c->forecastUrl = 'https://forecast.unknown.example'; $c->decisionUrl = '';
$known = fn() => array_values(array_filter(\Talixio\Sovereign::outside($app), fn($o) => ($o['href'] ?? '') === '#privacy'));
$k = $known();
check('eu lock: Settings lists the configured addresses the lock does not know, with the Privacy page to allow them', array_column($k, 'name') === ['llm.unknown.example', 'forecast.unknown.example']
    && str_contains($k[0]['why'], 'refuses') && str_contains($k[0]['why'], 'Allow this host'), json_encode($k));
$c->euLockHosts = ['llm.unknown.example'];
check('eu lock: ... an allowed one leaves the card', array_column($known(), 'name') === ['forecast.unknown.example']);
$c->euLockMode = 'observe';
check('eu lock: ... in observe the card says they go out and are noted', str_contains($known()[0]['why'] ?? '', 'noted'), json_encode($known()));
$c->sovereignOnly = false;
check('eu lock: ... and with the lock off nothing is listed for it', $known() === []);
$c->euLockMode = 'enforce'; $c->forecastUrl = ''; $c->euLockHosts = ['allowed.example'];
$c->sovereignOnly = false;
check('eu lock: enforce with the lock off refuses nothing', $go('https://search.unknown.example/api', 'search') === 'sent');

// the setting, and what people read
$c2 = (function () use ($d) { putenv("TALIXIO_DATA_DIR=$d/fresh"); putenv('TALIXIO_EU_LOCK_MODE=enforce'); putenv('TALIXIO_EU_LOCK_HOSTS=A.example, https://b.example/path'); $x = \Talixio\Config::fromEnv(); putenv('TALIXIO_EU_LOCK_MODE='); putenv('TALIXIO_EU_LOCK_HOSTS='); return $x; })();
check('eu lock: the mode and the list come from the settings', $c2->euLockMode === 'enforce' && $c2->euLockHosts === ['a.example', 'b.example'], json_encode([$c2->euLockMode, $c2->euLockHosts]));
putenv('TALIXIO_EU_LOCK_MODE=everything'); check('eu lock: an unknown mode is enforce (the default)', \Talixio\Config::fromEnv()->euLockMode === 'enforce'); putenv('TALIXIO_EU_LOCK_MODE=');
putenv('TALIXIO_EU_LOCK_MODE=Observe'); check('eu lock: observe can still be chosen', \Talixio\Config::fromEnv()->euLockMode === 'observe'); putenv('TALIXIO_EU_LOCK_MODE=');
check('eu lock: Settings shows enforce as the default', Settings::DEFAULTS['TALIXIO_EU_LOCK_MODE'] === 'enforce');
$keys = array_keys(Settings::fields());
check('eu lock: both settings are in Settings', in_array('TALIXIO_EU_LOCK_MODE', $keys, true) && in_array('TALIXIO_EU_LOCK_HOSTS', $keys, true));
$js = (string)file_get_contents("$root/web/public/app.js");
check('eu lock: the Privacy page shows them with an "Allow this host" action', str_contains($js, 'Would be refused by the Europe lock') && str_contains($js, 'Allow this host') && str_contains($js, "post('api/privacy/eu-allow'"));
foreach (['English' => 'Would be refused by the Europe lock', 'Français' => 'Serait refusé par le verrou Europe'] as $lang => $words) {
    $faq = implode("\n", array_map('file_get_contents', glob("$root/docs/faq/$lang/*/*.md")));
    check("eu lock: the FAQ ($lang) explains observe and enforce", str_contains($faq, 'TALIXIO_EU_LOCK_MODE') && str_contains($faq, $words));
}

Privacy::begin();
foreach ($keep as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
