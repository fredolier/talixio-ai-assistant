<?php
declare(strict_types=1);
// 1.244.0 (docs/design/trades.md): the profession the assistant is set up for. Nothing chosen, nothing changes; a feature out of
// sight is not proposed but still works; the starting settings give way to every choice; leaving puts all back.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Env, Settings, Tools, Trade};

$dir = test_dir('trade');
$keep = []; foreach (['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_TRADE', 'TALIXIO_FEATURES_OFF', 'TALIXIO_ADMIN_LOCKED', 'TALIXIO_GUESTS', 'TALIXIO_SOVEREIGN_ONLY', 'TALIXIO_NOTIFY_NEUTRAL'] as $k) $keep[$k] = getenv($k);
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
    if (array_keys($t['words']['en']) !== array_keys($t['words']['fr'])) $bad[] = "$id: words of the two languages";
    foreach (array_keys($t['words']['fr']) as $w) if ($fr($w) === $w) $bad[] = "$id: « $w » is not a text of the interface";
    foreach ([$t['name'], $t['about'], ...$t['ideas']] as $s) if ($fr($s) === $s) $bad[] = "$id: « $s » has no French";
}
foreach (Trade::FEATURES as [$label, $about]) if ($fr($about) === $about) $bad[] = "« $about » has no French";
check('trade: its features, settings and words all exist', $bad === [], implode(' | ', $bad));

// --- the lawyer
check('trade: choosing is saved', $a->trade()->save('lawyer', null) === []);
$a = $fresh(); $st = $a->trade()->status(); $off = $names($a->tools->offered());
check('trade: lawyer: the pages that do not concern them are out of sight, the others show', $a->cfg->trade === 'lawyer' && in_array('pilotage', $st['views'], true) && in_array('apps', $st['views'], true) && !array_intersect(['mail', 'people', 'tasks', 'talia'], $st['views']), json_encode($st['views']));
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

foreach ($keep as $k => $v) putenv($v === false ? $k : "$k=$v");
Env::set([]);
