<?php
declare(strict_types=1);
// 1.257.0: what an organisation decides for its people (HouseRules, SettingsScope), refused by the assistant itself: each rule is tried
// with something that worked before it. What the server gives each container: the part « house rules » of tests/more/fleet.php.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Config, HouseRefused, HouseRules, Settings, SettingsScope, Trade};

$d = test_dir('house_rules');
$env = ['TALIXIO_DATA_DIR' => $d, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_RULES' => '', 'TALIXIO_ADMIN_LOCKED' => '', 'TALIXIO_TRADE' => '', 'TALIXIO_PII' => ''];
$old = []; foreach ($env as $k => $v) { $old[$k] = getenv($k); putenv("$k=$v"); }
$rules = function (string $r) { putenv("TALIXIO_RULES=$r"); return App::fromEnv(); };
$try = function (callable $f): string { try { $f(); return ''; } catch (\Throwable $e) { return $e::class; } };

// ---- whose each setting is ----
$all = SettingsScope::all(); $owners = [SettingsScope::PERSON, SettingsScope::HOUSE, SettingsScope::AI, SettingsScope::SERVER];
check('settings owners: every setting has one', array_keys($all) === array_keys(Settings::fields()) && !array_diff($all, $owners), json_encode(array_diff($all, $owners)));
check('settings owners: no group and no exception for something that is gone', !array_diff_key(SettingsScope::GROUPS, Settings::schema()) && !array_diff_key(SettingsScope::KEYS, Settings::fields()));
check('settings owners: an exception says something else than its group', !array_filter(SettingsScope::KEYS, fn($o, $k) => SettingsScope::GROUPS[Settings::fields()[$k]['group']] === $o, ARRAY_FILTER_USE_BOTH));
check('settings owners: the language, the mailbox and the calendar are the person\'s; the keys of the AI, the law account and the shell are not', $all['TALIXIO_LANG'] === 'person' && $all['TALIXIO_MAILBOX_PASSWORD'] === 'person' && $all['TALIXIO_CALENDAR_ICS'] === 'person'
    && $all['ANTHROPIC_API_KEY'] === 'ai' && $all['TALIXIO_PISTE_CLIENT_SECRET'] === 'house' && $all['TALIXIO_SHELL'] === 'server');

// ---- the rules written, read, added up ----
$r = HouseRules::check(['sites' => ['https://www.Example.com/x', 'example.com'], 'settings' => true, 'connectors' => ['My CRM', 'my_crm'], 'sharing' => false]);
check('rules: checked, cleaned, in the order of the catalogue; one that is off is not set', $r === ['settings' => true, 'connectors' => ['my_crm'], 'sites' => ['example.com']], json_encode($r));
putenv('TALIXIO_RULES=' . HouseRules::written($r));
check('rules: read as they were written', HouseRules::written($r) === 'settings;connectors=my_crm;sites=example.com' && HouseRules::active() === $r);
putenv('TALIXIO_RULES= settings ;; from-a-later-version ; connectors='); check('rules: one of a later version is left out, an empty list of connectors is none at all', HouseRules::active() === ['settings' => true, 'connectors' => []] && !HouseRules::connector('any'));
$bad = [['nope' => true], ['settings' => 1], ['settings' => 'yes'], ['connectors' => true], ['connectors' => ['a' => 'b']], ['connectors' => ['!!']], ['connectors' => [['x']]], ['sites' => ['not a site']], ['sites' => ["a.example\nX=1"]], ['sites' => array_fill(0, 101, 'a.example')]];
check('rules: whatever is not one is refused', !array_filter($bad, fn($b) => $try(fn() => HouseRules::check($b)) !== InvalidArgumentException::class));
$m = HouseRules::merged(['connectors' => ['a', 'b'], 'sites' => ['x.example']], ['connectors' => ['b', 'c'], 'sites' => ['y.example'], 'neutral' => true], []);
check('rules: added up, never looser than any of them', $m === ['connectors' => ['b'], 'neutral' => true, 'sites' => ['x.example', 'y.example']] && HouseRules::merged(['connectors' => []], ['connectors' => ['a']]) === ['connectors' => []], json_encode($m));

// ---- none set: as before ----
$app = $rules('');
check('no rule: nothing locked, nothing said', Settings::locked() === [] && HouseRules::page() === ['rules' => []] && HouseRules::status($app->cfg) === ['rules' => [], 'ai' => ''] && $app->trade()->status()['simple'] === false);
Settings::save($d, ['TALIXIO_LANG' => 'fr', 'TALIXIO_BUDGET_DAILY_USD' => '50', 'TALIXIO_GUESTS' => '1', 'TALIXIO_AUTO_APPROVE' => 'calendar_add', 'TALIXIO_WEB_TRUSTED' => 'free.example', 'TALIXIO_WEB_BLOCKED' => 'mine.example', 'TALIXIO_NOTIFY_NEUTRAL' => '0', 'OPENAI_API_KEY' => 'sk-mine', 'TALIXIO_PROVIDER' => 'openai']);
$app = $rules('');
$note = $app->library()->saveNote('/Notes', 'a.md', 'text', null); $share = $app->shares()->create(['file' => $note['id']], ['label' => 'before']); $token = (string)$app->store->q('SELECT token FROM shares')->fetchColumn();
$app->accounts()->save(['name' => 'Mine', 'kind' => 'anthropic', 'key' => 'sk-ant-mine']); $app->routing()->set(null, 'deep', 'mine');
$app->mcp()->saveRaw(json_encode(['mcpServers' => ['crm' => ['url' => 'https://crm.example/mcp'], 'other' => ['url' => 'https://other.example/mcp']]]));

// ---- each rule, over what was already there ----
$app = $rules('settings');
$err = Settings::save($d, ['TALIXIO_BUDGET_DAILY_USD' => '99', 'TALIXIO_SHELL' => 'on', 'TALIXIO_THEME' => 'robe']);
check('settings rule: the organisation\'s and the server\'s are refused, and what was saved before does not win', count($err) === 3 && $app->cfg->budgetDaily !== 50.0, json_encode([$err, $app->cfg->budgetDaily]));
$err = Settings::save($d, ['TALIXIO_LANG' => 'en', 'TALIXIO_MAILBOX_USER' => 'me@example.com', 'OPENAI_API_KEY' => 'sk-mine2']);
check('settings rule: the person keeps theirs, and may still choose an AI', $err === [] && $app->cfg->provider === 'openai', json_encode([$err, $app->cfg->provider]));
check('settings rule: the profession is not theirs to change, what is out of sight is', array_keys($app->trade()->save('lawyer', null)) === ['TALIXIO_TRADE'] && $app->trade()->save('', ['spotify']) === [] && App::fromEnv()->cfg->featuresOff === ['spotify']);
Settings::save($d, [], ['TALIXIO_FEATURES_OFF']);

$app = $rules('ai');
check('ai rule: the person\'s provider, key, account and routing no longer count', $app->cfg->provider === 'echo' && $app->cfg->openaiKey === '' && $app->accounts()->all() === [] && $app->accounts()->get('mine', true) === null && $app->routing()->all()['global'] === [], $app->cfg->provider);
check('ai rule: and none can be added', $try(fn() => $app->accounts()->save(['name' => 'New', 'kind' => 'openai', 'key' => 'k'])) === HouseRefused::class && $try(fn() => $app->routing()->set(null, 'fast', '', 'x')) === HouseRefused::class
    && $try(fn() => (new \Talixio\ClaudeLogin($app))->start()) === HouseRefused::class && count(Settings::save($d, ['TALIXIO_PROVIDER' => 'gemini', 'GEMINI_API_KEY' => 'k', 'TALIXIO_MODEL' => 'm', 'TALIXIO_TRANSCRIBE' => 'openai'])) === 4);

$app = $rules('sharing');
check('sharing rule: no new link, and one already sent stops opening', $try(fn() => $app->shares()->create(['file' => $note['id']])) === HouseRefused::class && $try(fn() => $app->shares()->update($share['id'], ['days' => 90])) === HouseRefused::class && $app->shares()->byToken($token) === null);
check('sharing rule: a link can still be revoked, and what was not opens again when the rule is lifted', $rules('')->shares()->byToken($token) !== null && $rules('sharing')->shares()->revoke($share['id']) && $rules('')->shares()->byToken($token) === null);

$app = $rules('connectors=crm');
check('connectors rule: only those of the list run, the others are kept', array_keys($app->mcp()->servers()) === ['crm'] && str_contains($app->mcp()->raw(), 'other.example'));
$raw = json_decode($app->mcp()->raw(), true); $raw['mcpServers']['third'] = ['url' => 'https://third.example/mcp'];
check('connectors rule: no other can be added', $try(fn() => $app->mcp()->saveRaw(json_encode($raw))) === HouseRefused::class && $try(fn() => (new \Talixio\ConnectorPackage($app))->install(1, 'third', [])) === HouseRefused::class);
$spec = ['name' => 'learned', 'title' => 'L', 'base' => 'https://learned.example/api', 'auth' => ['type' => 'none'], 'endpoints' => [['name' => 'list_things', 'method' => 'GET', 'path' => '/things', 'description' => 'Lists the things']]];
$free = $rules(''); $free->siteApis()->save($spec); $app = $rules('connectors=crm');
check('connectors rule: a learned site is one too', $free->siteApis()->get('learned') === null && $app->siteApis()->all() === [] && $try(fn() => $app->siteApis()->save(['name' => 'again'] + $spec)) === HouseRefused::class && count($rules('')->siteApis()->all()) === 1);
check('connectors rule: an empty list stops them all', $rules('connectors=')->mcp()->servers() === [] && count($rules('')->mcp()->servers()) === 2);

$app = $rules('guests;approvals;neutral;masking;sites=bad.example;simple');
check('the other rules win over what the person had saved', !$app->guests()->on() && $app->cfg->autoApprove === [] && $app->cfg->webTrusted === [] && $app->cfg->webSearchTrusted === false && $app->cfg->notifyNeutral === true);
$app->pii()->setEnabled(false);
check('masking rule: the switch of the page changes nothing', $app->pii()->enabled() && $app->pii()->forced());
check('sites rule: added to the person\'s own', $app->cfg->webBlocked === ['mine.example', 'bad.example'] && Settings::save($d, ['TALIXIO_WEB_BLOCKED' => '']) === [] && App::fromEnv()->cfg->webBlocked === ['bad.example']);
check('simple rule: the simple display without a profession', $app->trade()->status()['simple'] === true);
$app->approvals()->request('web_search', ['query' => 'x'], 'Search x'); $id = (int)$app->approvals()->pending()[0]['id'];
$app->approvals()->always($id);
check('approvals rule: « always » is once only', $app->cfg->webSearchTrusted === false && $rules('')->cfg->webSearchTrusted === false);
check('a rule cannot be written from the app', Settings::save($d, ['TALIXIO_RULES' => '']) === ['TALIXIO_RULES' => 'unknown setting']);

// ---- over the web ----
$web = web_app($d, ['TALIXIO_WEB_PASSWORD' => 'pw', 'TALIXIO_RULES' => 'ai;sharing;connectors=;settings', 'TALIXIO_PROVIDER' => 'sovereign', 'TALIXIO_SOVEREIGN' => 'mistral', 'TALIXIO_SOVEREIGN_KEY' => 'house-key'] + $env);
$web('/api/login', ['password' => 'pw']); $st = $web('/api/status');
check('api: the page knows the rules and whose AI it is', $st['house'] === ['rules' => ['settings', 'ai', 'connectors', 'sharing'], 'ai' => 'Mistral AI'], json_encode($st['house'] ?? $st));
check('api: the rules are said with their words', array_column($web('/api/house')['rules'], 'id') === ['settings', 'ai', 'connectors', 'sharing']);
$codes = array_map(fn($x) => $web($x[0], $x[1])['_code'], [['/api/accounts', ['name' => 'x', 'kind' => 'openai', 'key' => 'k']], ['/api/routing', ['usage' => 'fast', 'account' => '']], ['/api/claude-login/start', []], ['/api/sovereign/apply', ['service' => 'scaleway', 'key' => 'k']],
    ['/api/shares', ['file' => $note['id']]], ['/api/mcp', ['raw' => '{"mcpServers":{"x":{"url":"https://x.example"}}}']], ['/api/connectors/install', ['file' => 1, 'name' => 'x']], ['/api/settings', ['changes' => ['TALIXIO_PROVIDER' => 'gemini']]]]);
check('api: each door is closed by the server, not only out of sight', $codes === [403, 403, 403, 403, 403, 403, 403, 422], json_encode($codes));
check('api: the key of the organisation never reaches the page', !str_contains(json_encode($web('/api/settings')), 'house-key'));

foreach ($old as $k => $v) putenv($v === false ? $k : "$k=$v");
\Talixio\Env::set([]);
