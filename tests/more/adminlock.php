<?php
// 1.72.0 (the assessor, batch K, decided by the owner): on a shared server, the Europe lock the admin turns on for the
// assistants (eu_only) can no longer be undone by the person: its on/off, its mode and its allowed hosts are set on the
// admin page. The provider stays the person's choice (the lock refuses the ones outside Europe anyway).
// One mechanism: TALIXIO_ADMIN_LOCKED lists the settings the admin set; Settings refuses them, shows the admin's value,
// and ignores a value saved before. The name (TALIXIO_INSTANCE_NAME) goes through it too.
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, Config, Fleet, Settings};

$root = dirname(__DIR__, 2);
$d = test_dir('adminlock');
$throws = function (callable $f): string { try { $f(); return ''; } catch (\Throwable $e) { return $e->getMessage(); } };
$lockKeys = 'TALIXIO_SOVEREIGN_ONLY,TALIXIO_EU_LOCK_MODE,TALIXIO_EU_LOCK_HOSTS';

// ---- the container template ----
$f = new Fleet("$d/st", "$d/no-docker.sock");
$st = $f->state();
$st['instances']['a'] = ['name' => 'A', 'email' => '', 'memory_mb' => 1024, 'cpus' => 1.5, 'created' => 1, 'password_hash' => '', 'reset' => '', 'sandbox' => true];
$env = fn(array $set) => (function () use ($f, $st, $set) { $s = $st; $s['settings'] = $set + $s['settings']; return $f->spec('a', $s)['Env']; })();
$pick = fn(array $e) => array_values(preg_grep('/^TALIXIO_(PROVIDER|SOVEREIGN|SOVEREIGN_ONLY|SOVEREIGN_KEY|SOVEREIGN_URL|EU_LOCK_MODE|EU_LOCK_HOSTS|ADMIN_LOCKED)=/', $e));
check('admin lock: without eu_only or a provider, the template is as before (nothing about Europe)', $pick($env([])) === []);
check('admin lock: a provider without the lock, as before: the provider, the lock off, nothing locked',
    $pick($env(['eu_provider' => 'mistral', 'eu_key' => 'k'])) === ['TALIXIO_PROVIDER=sovereign', 'TALIXIO_SOVEREIGN=mistral', 'TALIXIO_SOVEREIGN_ONLY=0', 'TALIXIO_SOVEREIGN_KEY=k'], json_encode($pick($env(['eu_provider' => 'mistral', 'eu_key' => 'k']))));
$e = $pick($env(['eu_provider' => 'mistral', 'eu_only' => true, 'eu_lock_mode' => 'enforce', 'eu_lock_hosts' => 'llm.acme.eu,models.example.org']));
check('admin lock: eu_only sets the lock, its mode and hosts, and locks the three', $e === ['TALIXIO_PROVIDER=sovereign', 'TALIXIO_SOVEREIGN=mistral', 'TALIXIO_SOVEREIGN_ONLY=1',
    'TALIXIO_EU_LOCK_MODE=enforce', 'TALIXIO_EU_LOCK_HOSTS=llm.acme.eu,models.example.org', "TALIXIO_ADMIN_LOCKED=$lockKeys"], json_encode($e));
$e = $pick($env(['eu_only' => true]));
check('admin lock: eu_only without a provider sets the lock (enforce by default) and forces no provider',
    $e === ['TALIXIO_SOVEREIGN_ONLY=1', 'TALIXIO_EU_LOCK_MODE=enforce', 'TALIXIO_EU_LOCK_HOSTS=', "TALIXIO_ADMIN_LOCKED=$lockKeys"], json_encode($e));
$set = $f->setSettings(['eu_only' => true, 'eu_lock_mode' => 'enforce', 'eu_lock_hosts' => 'https://LLM.acme.eu/v1, models.example.org llm.acme.eu']);
check('admin lock: the admin sets the mode and the hosts (cleaned, once each)', $set['eu_lock_mode'] === 'enforce' && $set['eu_lock_hosts'] === 'llm.acme.eu,models.example.org', json_encode([$set['eu_lock_mode'], $set['eu_lock_hosts']]));
check('admin lock: a mode is observe or enforce, a host a host', str_contains($throws(fn() => $f->setSettings(['eu_lock_mode' => 'off'])), 'observe')
    && str_contains($throws(fn() => $f->setSettings(['eu_lock_hosts' => 'not a host!'])), 'not a host'));
check('admin lock: a fresh fleet: enforce (the owner\'s choice), no hosts', (new Fleet("$d/st2", "$d/no-docker.sock"))->state()['settings']['eu_lock_mode'] === 'enforce' && (new Fleet("$d/st2", "$d/no-docker.sock"))->state()['settings']['eu_lock_hosts'] === '');
$agent = (string)file_get_contents("$root/deploy/docker/agent.php"); $aw = (string)file_get_contents("$root/src/Fleet/AdminWeb.php");
check('admin lock: the agent and the admin page pass them on, and a change re-makes the containers', str_contains($agent, "'eu_only', 'eu_lock_mode', 'eu_lock_hosts'];") && str_contains($aw, "'eu_only', 'eu_lock_mode', 'eu_lock_hosts'"));
$ah = (string)file_get_contents("$root/web/admin/admin.html"); $aj = (string)file_get_contents("$root/web/admin/admin.js");
check('admin lock: the admin page edits them next to the lock', str_contains($ah, 'id="st-eu-mode"') && str_contains($ah, 'id="st-eu-hosts"') && str_contains($aj, "eu_lock_mode: \$('#st-eu-mode').value"));
check('admin lock: the admin page shows Refuse when nothing is set (own-d)', str_contains($aj, "s.eu_lock_mode || 'enforce'") && str_contains($ah, '<option value="enforce" selected>'));

// ---- in the assistant: the settings ----
$keep = [];
$put = function (array $vars) use (&$keep) { foreach ($vars as $k => $v) { if (!array_key_exists($k, $keep)) $keep[$k] = getenv($k); $v === null ? putenv($k) : putenv("$k=$v"); } };
$data = "$d/data"; @mkdir($data, 0700, true);
$base = ['TALIXIO_DATA_DIR' => $data, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_INSTANCE' => '', 'TALIXIO_INSTANCE_NAME' => '',
    'TALIXIO_SOVEREIGN_ONLY' => '', 'TALIXIO_EU_LOCK_MODE' => '', 'TALIXIO_EU_LOCK_HOSTS' => '', 'TALIXIO_ADMIN_LOCKED' => null];
$put($base);
// before the lock: the person had saved the lock off, observe and a host of theirs
check('admin lock: without the lock, the person changes all three as before', Settings::save($data, ['TALIXIO_SOVEREIGN_ONLY' => '0', 'TALIXIO_EU_LOCK_MODE' => 'observe', 'TALIXIO_EU_LOCK_HOSTS' => 'mine.example'], []) === []);
$c = Config::fromEnv();
check('admin lock: ... and what they saved applies', $c->sovereignOnly === false && $c->euLockHosts === ['mine.example']);
// the admin turns the lock on
$put(['TALIXIO_INSTANCE' => 'a', 'TALIXIO_SOVEREIGN_ONLY' => '1', 'TALIXIO_EU_LOCK_MODE' => 'enforce', 'TALIXIO_EU_LOCK_HOSTS' => 'llm.acme.eu', 'TALIXIO_ADMIN_LOCKED' => $lockKeys]);
$c = Config::fromEnv();
check('admin lock: a value saved before the lock does not win over the admin\'s', $c->sovereignOnly === true && $c->euLockMode === 'enforce' && $c->euLockHosts === ['llm.acme.eu'],
    json_encode([$c->sovereignOnly, $c->euLockMode, $c->euLockHosts]));
$err = Settings::save($data, ['TALIXIO_SOVEREIGN_ONLY' => '0'], []) + Settings::save($data, ['TALIXIO_EU_LOCK_MODE' => 'observe'], []) + Settings::save($data, ['TALIXIO_EU_LOCK_HOSTS' => 'x.example'], []);
check('admin lock: Settings refuses each locked one ("set on the admin page")', $err === ['TALIXIO_SOVEREIGN_ONLY' => 'set on the admin page', 'TALIXIO_EU_LOCK_MODE' => 'set on the admin page', 'TALIXIO_EU_LOCK_HOSTS' => 'set on the admin page'], json_encode($err));
check('admin lock: the provider stays the person\'s choice', Settings::save($data, ['TALIXIO_SOVEREIGN' => 'scaleway'], []) === [] && Config::fromEnv()->sovereign === 'scaleway');
$fields = array_column(array_merge(...array_column(Settings::describe($data), 'fields')), null, 'key');
check('admin lock: Settings shows them locked, with the admin\'s value', $fields['TALIXIO_SOVEREIGN_ONLY']['locked'] === true && $fields['TALIXIO_SOVEREIGN_ONLY']['value'] === '1'
    && $fields['TALIXIO_EU_LOCK_MODE']['locked'] === true && $fields['TALIXIO_EU_LOCK_MODE']['value'] === 'enforce' && $fields['TALIXIO_EU_LOCK_HOSTS']['value'] === 'llm.acme.eu'
    && str_contains($fields['TALIXIO_EU_LOCK_MODE']['help'], 'Set by your administrator') && $fields['TALIXIO_SOVEREIGN']['locked'] === false,
    json_encode(array_map(fn($k) => [$fields[$k]['locked'], $fields[$k]['value']], ['TALIXIO_SOVEREIGN_ONLY', 'TALIXIO_EU_LOCK_MODE', 'TALIXIO_EU_LOCK_HOSTS'])));
$put(['TALIXIO_ADMIN_LOCKED' => 'TALIXIO_SOVEREIGN_ONLY,TALIXIO_WEB_PASSWORD_HASH,NOT_A_SETTING']);
check('admin lock: the list locks only settings (a name that is not one is ignored)', Settings::locked() === ['TALIXIO_SOVEREIGN_ONLY'], json_encode(Settings::locked()));
$put(['TALIXIO_ADMIN_LOCKED' => $lockKeys]);

// ---- the name, through the same mechanism, as before ----
$put(['TALIXIO_INSTANCE_NAME' => 'Admin name']);
$fields = array_column(array_merge(...array_column(Settings::describe($data), 'fields')), null, 'key');
check('admin lock: the name the admin set is locked as before', Settings::save($data, ['TALIXIO_NAME' => 'Mine'], []) === ['TALIXIO_NAME' => 'set on the admin page']
    && $fields['TALIXIO_NAME']['locked'] === true && $fields['TALIXIO_NAME']['value'] === 'Admin name' && str_contains($fields['TALIXIO_NAME']['help'], 'Actions → Name and email'));
$put(['TALIXIO_INSTANCE_NAME' => '']);
check('admin lock: without an admin name, the person names it', Settings::save($data, ['TALIXIO_NAME' => 'Mine'], []) === [] && Config::fromEnv()->name === 'Mine');

// ---- every route the person has: refused ----
$put(['TALIXIO_INSTANCE' => '', 'TALIXIO_SOVEREIGN_ONLY' => '', 'TALIXIO_EU_LOCK_MODE' => '', 'TALIXIO_EU_LOCK_HOSTS' => '', 'TALIXIO_ADMIN_LOCKED' => null]);
$w = "$d/web"; mkdir($w, 0700);
$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123', 'TALIXIO_INSTANCE' => 'a', 'TALIXIO_SOVEREIGN_ONLY' => '1', 'TALIXIO_EU_LOCK_MODE' => 'enforce',
    'TALIXIO_EU_LOCK_HOSTS' => 'llm.acme.eu', 'TALIXIO_ADMIN_LOCKED' => $lockKeys]);
$web('/api/login', ['password' => 'a-long-password-123']);
$now = function () use ($web) { $g = array_column(array_merge(...array_column($web('/api/settings')['groups'] ?? [], 'fields')), 'value', 'key'); return [$g['TALIXIO_SOVEREIGN_ONLY'] ?? null, $g['TALIXIO_EU_LOCK_MODE'] ?? null, $g['TALIXIO_EU_LOCK_HOSTS'] ?? null]; };
$admin = ['1', 'enforce', 'llm.acme.eu'];
$r = $web('/api/settings', ['changes' => ['TALIXIO_SOVEREIGN_ONLY' => '0', 'TALIXIO_EU_LOCK_MODE' => 'observe', 'TALIXIO_EU_LOCK_HOSTS' => 'x.example']]);
check('admin lock: Settings (the route) refuses the three', ($r['errors']['TALIXIO_SOVEREIGN_ONLY'] ?? '') === 'set on the admin page' && count($r['errors'] ?? []) === 3 && $now() === $admin, json_encode([$r['errors'] ?? null, $now()]));
$r = $web('/api/sovereign/lock', ['only' => false]);
check('admin lock: the Models tab\'s lock toggle is refused', $r['_code'] === 403 && str_contains((string)($r['error'] ?? ''), 'administrator') && $now() === $admin, json_encode([$r['_code'], $r['error'] ?? null, $now()]));
$r = $web('/api/sovereign/apply', ['service' => 'mistral', 'key' => 'k', 'only' => false]);
check('admin lock: "Use a European provider" cannot turn the lock off', $r['_code'] === 403 && str_contains((string)($r['error'] ?? ''), 'administrator') && $now() === $admin, json_encode([$r['_code'], $r['error'] ?? null, $now()]));
$r = $web('/api/privacy/eu-allow', ['host' => 'x.example']);
check('admin lock: "Allow this host" is refused, with a way out', $r['_code'] === 403 && str_contains((string)($r['error'] ?? ''), 'Ask your administrator to allow this address') && $now() === $admin, json_encode([$r['_code'], $r['error'] ?? null]));
$s = $web('/api/sovereign'); $p = $web('/api/privacy');
check('admin lock: the app is told the lock is the admin\'s', ($s['locked'] ?? null) === true && ($p['eu_lock']['locked'] ?? null) === true, json_encode([$s['locked'] ?? null, $p['eu_lock'] ?? null]));
// "Use a European provider" with the lock as the admin set it goes on to its own checks (an unknown provider here, so no network)
$r = $web('/api/sovereign/apply', ['service' => 'nope', 'key' => 'k', 'only' => true]);
check('admin lock: choosing a European provider is not refused by the lock', !str_contains((string)($r['error'] ?? ''), 'administrator'), json_encode([$r['_code'], $r['error'] ?? null]));
// without the lock, the same routes work as before
$w2 = "$d/web2"; mkdir($w2, 0700);
$web2 = web_app($w2, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123', 'TALIXIO_INSTANCE' => 'a']);
$web2('/api/login', ['password' => 'a-long-password-123']);
$r1 = $web2('/api/sovereign/lock', ['only' => true]); $r2 = $web2('/api/privacy/eu-allow', ['host' => 'x.example']); $r3 = $web2('/api/settings', ['changes' => ['TALIXIO_EU_LOCK_MODE' => 'enforce']]);
check('admin lock: without eu_only, nothing changes for the person', $r1['_code'] === 200 && $r2['_code'] === 200 && empty($r3['errors']) && ($web2('/api/sovereign')['locked'] ?? null) === false,
    json_encode([$r1['_code'], $r2['_code'], $r3['errors'] ?? null]));

// ---- what the person sees ----
$js = (string)file_get_contents("$root/web/public/app.js");
check('admin lock: the app shows locked settings read-only, "Set by your administrator"', str_contains($js, "t('Set by your administrator')") && str_contains($js, 'f.locked ? \' disabled\''));
check('admin lock: the Privacy page asks the administrator instead of "Allow this host"', str_contains($js, "t('Ask your administrator to allow this address')") && str_contains($js, 'd.eu_lock?.locked'));
foreach (['English/Privacy/Staying in Europe.md' => 'set on the admin page', 'Français/Confidentialité/Rester en Europe.md' => "réglé dans l'administration"] as $faq => $w)
    check("admin lock: the FAQ ($faq) says the person cannot undo it, and the provider stays theirs", str_contains($t = (string)file_get_contents("$root/docs/faq/$faq"), $w) && str_contains($t, '1.72.0'));

foreach ($keep as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
