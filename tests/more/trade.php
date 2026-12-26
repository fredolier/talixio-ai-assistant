<?php
declare(strict_types=1);
// 1.244.0 (docs/design/trades.md): the profession the assistant is set up for. Nothing chosen, nothing changes; a feature out of
// sight is not proposed but still works; the starting settings give way to every choice; leaving puts all back.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Env, Settings, Tools, Trade};

$dir = test_dir('trade');
$keep = []; foreach (['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_TRADE', 'TALIXIO_FEATURES_OFF', 'TALIXIO_ADMIN_LOCKED', 'TALIXIO_GUESTS', 'TALIXIO_SOVEREIGN_ONLY', 'TALIXIO_NOTIFY_NEUTRAL', 'TALIXIO_FEATURES_WITHHELD'] as $k) $keep[$k] = getenv($k);
$env = function (array $v) use ($keep) { foreach ($keep as $k => $_) if ($k !== 'TALIXIO_DATA_DIR') putenv(isset($v[$k]) ? "$k={$v[$k]}" : $k); };
putenv("TALIXIO_DATA_DIR=$dir");
$names = fn(Tools $t) => array_column($t->schemas(), 'name');
$fresh = fn() => App::fromEnv();
$env(['TALIXIO_PROVIDER' => 'echo']);

// --- nothing chosen
$a = $fresh(); $all = $names($a->tools);
$st = $a->trade()->status();
check('trade: nothing chosen, nothing out of sight, no word changed, no setting added', $a->cfg->trade === '' && $a->cfg->featuresOff === [] && $st['views'] === [] && (array)$st['words'] === [] && $st['ideas'] === []
    && $st['level'] === 'internal' && $a->trade()->prompt() === '' && !Env::saved('TALIXIO_GUESTS') && !$a->cfg->guests && $a->tools->offered() === $a->tools, json_encode($st));
$env(['TALIXIO_PROVIDER' => 'echo', 'TALIXIO_SOVEREIGN_ONLY' => '1']); $locked = $fresh()->trade()->european(); $env(['TALIXIO_PROVIDER' => 'echo', 'TALIXIO_TRADE' => 'lawyer']);
check('trade: the Europe lock or a lawyer asks for a European model, nothing else does', !$a->trade()->european() && $locked && $fresh()->trade()->european()); $env(['TALIXIO_PROVIDER' => 'echo']);
$plain = $a->agent()->systemPrompt();

// --- every profession is made of what exists
$settings = Settings::fields(); $groups = array_keys(Settings::schema()); $js = (string)file_get_contents(dirname(__DIR__, 2) . '/web/app/460-navigation.js') . file_get_contents(dirname(__DIR__, 2) . '/web/app/420-talia.js') . file_get_contents(dirname(__DIR__, 2) . '/web/app/450-talia-page.js');
$bad = [];
foreach (Trade::FEATURES as $id => [$label, $about, $views, $gr, $tools]) {
    foreach (array_diff($gr, $groups) as $x) $bad[] = "$id: group $x";
    foreach ($views as $v) if (!preg_match("/\\b$v\\b/", $js)) $bad[] = "$id: view $v";
    foreach ($tools as $p) if (!array_filter(array_merge($all, Tools::READS, Tools::EFFECTS), fn($n) => str_ends_with($p, '_') ? str_starts_with($n, $p) : $n === $p)) $bad[] = "$id: tool $p";
}
$fr = fn(string $s) => \Talixio\I18n::tl('fr', $s);
foreach (Trade::TRADES as $id => $t) {
    foreach (array_diff($t['off'], array_keys(Trade::FEATURES)) as $x) $bad[] = "$id: feature $x";
    foreach ($t['start'] as $k => $v) if (!isset($settings[$k]) || $settings[$k]['type'] === 'secret') $bad[] = "$id: setting $k";
    foreach ($t['words'] as $w => $said) {
        if ($fr($w) === $w) $bad[] = "$id: « $w » is not a text of the interface";
        $holes = fn(string $x) => preg_match_all('/\{\w+\}/', $x, $m) ? (sort($m[0]) ? $m[0] : []) : [];
        if (count($said) !== 2 || array_filter($said, fn($x) => trim($x) === '' || $holes($x) !== $holes($w))) $bad[] = "$id: « $w » is not said in the two languages, with the same {placeholders}";
        if (preg_match('/\bspaces?\b(?! name| general)/i', str_replace('/space', '', $said[0])) || preg_match('/\bespaces?\b/iu', str_replace('/espace', '', $said[1]))) $bad[] = "$id: « $w » still says space";
    }
    foreach ([$t['name'], $t['about'], $t['first'], ...$t['ideas']] as $s) if ($fr($s) === $s) $bad[] = "$id: « $s » has no French";
}
foreach (Trade::FEATURES as [$label, $about]) if ($fr($about) === $about) $bad[] = "« $about » has no French";
check('trade: its features, settings and words all exist', $bad === [], implode(' | ', $bad));

// --- the lawyer
check('trade: choosing is saved', $a->trade()->save('lawyer', null) === []);
$a = $fresh(); $st = $a->trade()->status(); $off = $names($a->tools->offered());
check('trade: lawyer: the pages that do not concern them are out of sight, the others show', $a->cfg->trade === 'lawyer' && in_array('agents', $st['views'], true) && in_array('apps', $st['views'], true) && !array_intersect(['mail', 'people', 'tasks', 'talia'], $st['views']), json_encode($st['views']));
check('trade: lawyer: the tools of those features are not offered; the law, the library and the mail are', !array_filter($off, fn($n) => preg_match('/^(agents_|app_|shell_|money_|direct$)/', $n)) && in_array('kb_search', $off, true) && in_array('eurlex_search', $off, true), implode(' ', $off));
$focus = $a->tools->offered()->focus('donne une mission à mes agents claude code, fais une app et lance le script'); $more = array_values(array_filter($focus->schemas(), fn($s) => $s['name'] === 'tools_more'))[0]['description'] ?? '';
check('trade: nor through the focused list or tools_more', !array_filter($names($focus), fn($n) => Trade::hides($a->cfg->featuresOff, $n)) && !preg_match('/\b(agents|apps|shell|infra):/', $more), $more);
check('trade: a tool out of sight still runs when called', !str_contains($a->tools->offered()->run('app_list', []), 'unknown tool'));
$a->routine = 7; check('trade: a routine made before keeps its tools', $names($a->tools->offered()) === $all); $a->routine = 0;
$a->jobId = 7; check('trade: a job too', $names($a->tools->offered()) === $all); $a->jobId = null;
$p = $a->agent()->systemPrompt();
check('trade: the assistant is told the profession and what is out of sight', str_contains($p, 'professional secrecy') && str_contains($p, 'Do not propose them') && !str_contains($plain, 'professional secrecy'));
check('trade: starting settings apply without being written', $a->cfg->guests && $a->cfg->notifyNeutral && !isset(Settings::load($dir)['TALIXIO_GUESTS']));
check('trade: the Europe lock is not set with a provider outside Europe: the assistant would have no model', !$a->cfg->sovereignOnly);
$field = function (string $k) use ($dir) { foreach (Settings::describe($dir) as $g) foreach ($g['fields'] as $f) if ($f['key'] === $k) return $f; };
check('trade: the Settings page says where the value comes from', $field('TALIXIO_GUESTS')['source'] === 'trade' && $field('TALIXIO_GUESTS')['value'] === '1');
$env(['TALIXIO_PROVIDER' => 'sovereign']); check('trade: with a European provider the lock is on', $fresh()->cfg->sovereignOnly);
$env(['TALIXIO_PROVIDER' => 'sovereign', 'TALIXIO_SOVEREIGN_ONLY' => '0', 'TALIXIO_GUESTS' => '0']); $b = $fresh();
check('trade: what the server set wins over a starting setting', !$b->cfg->sovereignOnly && !$b->cfg->guests);
$env(['TALIXIO_PROVIDER' => 'echo']);
Settings::save($dir, ['TALIXIO_GUESTS' => '0']); check('trade: what the person set wins too', !$fresh()->cfg->guests); Settings::save($dir, [], ['TALIXIO_GUESTS']);

// --- 1.294.0: those whose spaces are client files
$env(['TALIXIO_PROVIDER' => 'sovereign']);
foreach (['wealth' => ['conseil', 'Never choose an investment'], 'accountant' => ['etude', 'never say that you entered, filed or declared']] as $id => [$theme, $rule]) {
    $a = $fresh(); $a->trade()->save($id, null); $a = $fresh(); $st = $a->trade()->status(); $p = $a->agent()->systemPrompt();
    check("trade: $id: the Europe lock, neutral notices, invitations, their theme, a confidential client file", $a->cfg->sovereignOnly && $a->cfg->notifyNeutral && $a->cfg->guests && $a->cfg->theme === $theme && $st['simple'] && $st['level'] === 'confidential', json_encode($st['level']));
    check("trade: $id: the law shows, what concerns a server or a developer does not", !array_diff(['pilotage', 'technical', 'apps'], $st['off']) && !in_array('law', $st['off'], true) && $a->lawCheck()->offered());
    check("trade: $id: the assistant is told their limits, and nothing of a lawyer", str_contains($p, $rule) && str_contains($p, 'nothing from one client file in another') && str_contains($p, 'Never give a reference you did not find') && !str_contains($p, 'lawyer'));
    check("trade: $id: a space is a client file, in what the server says too", Trade::word($id, 'fr', 'Space “{a}” created.') === 'Dossier client « {a} » créé.' && Trade::word($id, 'fr', 'Model') === 'IA' && array_column($a->trade()->page()['steps'], 'label')[3] === 'Open your first client file');
}
$env(['TALIXIO_PROVIDER' => 'echo']); $fresh()->trade()->save('lawyer', null);

// --- one's own list, and leaving
$a = $fresh(); $a->trade()->save('lawyer', array_merge(array_diff(Trade::TRADES['lawyer']['off'], ['apps']), ['talia', 'nonsense']));
$a = $fresh(); check('trade: features ticked one by one, an unknown one dropped', !in_array('apps', $a->cfg->featuresOff, true) && in_array('talia', $a->cfg->featuresOff, true) && !in_array('nonsense', $a->cfg->featuresOff, true));
$a->trade()->save('lawyer', []); check('trade: every feature put back while staying a lawyer', $fresh()->cfg->featuresOff === [] && $fresh()->cfg->trade === 'lawyer');
$a->trade()->save('lawyer', Trade::TRADES['lawyer']['off']); check('trade: the profession\'s own list is not written: it follows the versions', !isset(Settings::load($dir)['TALIXIO_FEATURES_OFF']));
$page = $fresh()->trade()->page(); $none = array_values(array_filter($page['trades'], fn($t) => $t['id'] === ''))[0];
check('trade: before leaving, the page says which settings go back', in_array(['key' => 'TALIXIO_GUESTS', 'label' => 'Invite people to folders', 'value' => 'off'], $none['settings'], true), json_encode($none['settings']));
check('trade: what is left to do is said', count($page['steps']) === 6 && $page['steps'][0]['done'] === false);
check('trade: an unknown profession is refused', $a->trade()->save('astronaut', null) !== [] && $fresh()->cfg->trade === 'lawyer');
$a->trade()->save('', null); $a = $fresh();
check('trade: leaving puts everything back', $a->cfg->trade === '' && !$a->cfg->guests && !$a->cfg->notifyNeutral && $names($a->tools->offered()) === $all && $a->agent()->systemPrompt() === $plain);
$a->trade()->save('', ['spotify']); check('trade: a feature can be put out of sight without a profession', $fresh()->cfg->featuresOff === ['spotify']); $a->trade()->save('', []);

// --- given by the server
Settings::save($dir, [], ['TALIXIO_TRADE', 'TALIXIO_FEATURES_OFF']);
$env(['TALIXIO_PROVIDER' => 'echo', 'TALIXIO_TRADE' => 'lawyer']); $a = $fresh();
check('trade: the server gives the profession one starts with', $a->cfg->trade === 'lawyer' && $a->cfg->guests && in_array('apps', $a->cfg->featuresOff, true));
$a->trade()->save('', null); check('trade: and the person can leave it', $fresh()->cfg->trade === '' && !$fresh()->cfg->guests);
$env(['TALIXIO_PROVIDER' => 'echo', 'TALIXIO_TRADE' => 'astronaut']); Settings::save($dir, [], ['TALIXIO_TRADE']); check('trade: an unknown one from the server is none', $fresh()->cfg->trade === '');

// --- 1.246.0 (docs/design/client-offers.md): what the offer does not include is refused by the server, not only out of sight
Settings::save($dir, [], ['TALIXIO_TRADE', 'TALIXIO_FEATURES_OFF']);
check('offer: every feature that can be left out has its API written down; reminders cannot be left out', array_keys(Trade::AREAS) === array_values(array_diff(array_keys(Trade::FEATURES), ['automations'])));
$env(['TALIXIO_PROVIDER' => 'echo', 'TALIXIO_TRADE' => 'lawyer', 'TALIXIO_FEATURES_WITHHELD' => 'pilotage, team,infra,technical,nonsense']); $a = $fresh();
$gone = fn(App $a) => array_filter($names($a->tools), fn($n) => (bool)preg_match('/^(agents_|agent_|goal_|team_|infra_|shell_|connector_)/', $n));
check('offer: the tools of a feature left out do not exist', $gone($a) === [] && in_array('kb_search', $names($a->tools), true) && in_array('app_list', $names($a->tools), true), implode(' ', $gone($a)));
check('offer: calling one by its name runs nothing', str_contains($a->tools->run('agents_list', []), 'unknown tool') && str_contains($a->tools->run('shell_run', ['command' => 'id']), 'unknown tool'));
$a->routine = 7; check('offer: a routine does not get them back', $gone($a) === []); $a->routine = 0;
$a->trade()->save('lawyer', []); $a = $fresh();
check('offer: the person cannot tick it again, and their choice for the rest holds', $gone($a) === [] && $a->cfg->featuresOff === ['pilotage', 'team', 'infra', 'technical'], json_encode($a->cfg->featuresOff));
$a->trade()->save('', null); check('offer: leaving the profession does not give it either', $gone($fresh()) === [] && in_array('team', $fresh()->trade()->status()['off'], true));
$feat = array_column($fresh()->trade()->page()['features'], null, 'id');
check('offer: the card says what is not included', $feat['team']['included'] === false && $feat['team']['on'] === false && $feat['mail']['included'] === true);
$saved = Settings::load($dir); file_put_contents("$dir/settings.json", json_encode(['TALIXIO_FEATURES_WITHHELD' => ''] + $saved)); $a = $fresh();
check('offer: written among the settings of the app, it does not lift the limit', $gone($a) === [] && Trade::withheld() === ['pilotage', 'team', 'infra', 'technical']);
file_put_contents("$dir/settings.json", json_encode((object)$saved));
$group = array_merge(array_column(Settings::schema()['team'][2], 0), array_column(Settings::schema()['shell'][2], 0));
check('offer: the settings of a feature left out are locked', $group !== [] && !array_diff($group, Settings::locked()), json_encode(array_diff($group, Settings::locked())));
$p = $a->agent()->systemPrompt();
check('offer: the assistant is told it is not included, not that it can be shown again', str_contains($p, 'Not part of this assistant') && !str_contains($p, 'Features the user does not see'));
$no = fn(string $m, string $path) => Trade::refused($m, $path);
check('offer: its API refuses to act, and the doors open without a session are closed', $no('POST', '/api/agents/start') && $no('POST', '/api/agents') && $no('POST', '/api/team/missions') && $no('DELETE', '/api/roles/3')
    && $no('GET', '/api/team/library') && $no('GET', '/api/agents/hook') && $no('POST', '/api/infra/alert'));
check('offer: the rest answers, and what is already there is still read', !$no('POST', '/api/chat') && !$no('GET', '/api/agents') && !$no('POST', '/api/agentsx') && !$no('POST', '/api/mail/send') && !$no('GET', '/'));
$env(['TALIXIO_PROVIDER' => 'echo']);
check('offer: nothing left out, nothing refused', !$no('POST', '/api/agents/start') && $names($fresh()->tools) === $all);
$bad = ''; try { Trade::withholdable(['team', 'piloting']); } catch (\InvalidArgumentException $e) { $bad = $e->getMessage(); }
check('offer: a mistyped feature is refused, never ignored', str_contains($bad, 'piloting') && Trade::withholdable(['team', 'mail', 'team']) === ['mail', 'team']);

foreach ($keep as $k => $v) putenv($v === false ? $k : "$k=$v");
Env::set([]);
