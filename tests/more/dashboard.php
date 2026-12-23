<?php
declare(strict_types=1);
// 1.238.0: dashboards composed from ready blocks (Figures, Dashboard, app_dashboard).
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Apps, Dashboard, Figures, Tools, VoiceRules};

$d = test_dir('dashboard');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = []; $app->cfg->dolibarrUrl = $app->cfg->dolibarrKey = '';
$err = function (callable $f) { try { $f(); return ''; } catch (\Throwable $e) { return $e->getMessage(); } };

// ---------- the blocks ----------
$app->board()->create(['title' => 'Late one', 'status' => 'todo', 'due_date' => date('Y-m-d', time() - 2 * 86400)], 0);
$done = $app->board()->create(['title' => 'Done one', 'status' => 'done'], 0);
$f = $app->figures(); $local = ['tasks', 'tasks_next', 'tasks_done', 'agents', 'claude_plan', 'spending', 'spending_days', 'routines'];
$shape = ['stats' => ['items'], 'list' => ['items', 'empty'], 'table' => ['columns', 'rows', 'empty'], 'bar' => ['labels', 'series'], 'line' => ['labels', 'series']];
$bad = [];
foreach ($local as $k) { $b = $f->read($k); if (($b['title'] ?? '') === '' || array_diff($shape[$b['kind'] ?? ''] ?? ['?'], array_keys($b))) $bad[$k] = $b; }
check('dashboard: every block made here has a title, a kind and what this kind needs', $bad === [], json_encode($bad));
check('dashboard: the tasks: one open, late, one done', array_column($f->read('tasks')['items'], 'value') === ['1', '0', '1', '1'], json_encode($f->read('tasks')));
check('dashboard: one value a day, today last', count($f->read('tasks_done')['series'][0]['values']) === 14 && array_slice($f->read('tasks_done')['series'][0]['values'], -1) === [1]);
check('dashboard: without Dolibarr nor the collector, their blocks are not offered, and say why', $f->available() === $local && str_contains($err(fn() => $f->read('invoices')), 'Dolibarr') && $err(fn() => $f->read('machines')) !== '', json_encode($f->available()));

$app->cfg->lang = 'fr';
$same = array_filter(Figures::ALL, fn($b) => \Talixio\I18n::t($app, $b[0]) === $b[0]);
check('dashboard: every block has its French title', $same === [], implode(', ', array_keys($same)));

$port = free_port();
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/../fakes/dolibarr.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(function () use ($proc) { proc_terminate($proc); });
wait_port($port);
$app->cfg->dolibarrUrl = "http://127.0.0.1:$port"; $app->cfg->dolibarrKey = 'good-key-0123456789';
$i = $f->read('invoices')['items'];
check('dashboard: the invoices: left, late (in red), quotes', str_contains($i[0]['value'], "2\u{a0}081\u{a0}€") && str_contains($i[1]['value'], "1\u{a0}600") && $i[1]['tone'] === 'bad' && str_contains($i[2]['value'], "2\u{a0}500"), json_encode($i));
check('dashboard: the late invoices, one row each', count($f->read('late_invoices')['rows']) === 2 && $f->read('late_invoices')['rows'][0][0] === 'Acme SARL');
check('dashboard: six months of invoices', count($f->read('invoiced_months')['labels']) === 6 && count(array_unique($f->read('invoiced_months')['labels'])) === 6);

// ---------- composed by the assistant ----------
$r = $app->tools->run('app_dashboard', ['title' => 'My week', 'blocks' => ['invoices', 'tasks', 'machines', 'tasks']]);
preg_match('/#(\d+)/', $r, $m); $id = (int)($m[1] ?? 0); $a = $app->apps()->get($id);
check('dashboard: composed, ready at once, each block once, the link given', $a && $a['status'] === 'approved' && array_column($a['sources'], 'what') === ['invoices', 'tasks', 'machines'] && str_contains($r, "(#apps/$id)"), $r);
check('dashboard: a block whose service is not connected is said', str_contains($r, 'Not connected yet, so empty: machines'), $r);
check('dashboard: its data is read', $app->apps()->data($id, 'invoices')['kind'] === 'stats' && $app->apps()->data($id, 'tasks')['kind'] === 'stats');
$app->cfg->dolibarrKey = 'wrong-key-0123456789';
check('dashboard: the invoices are kept a few minutes, not asked for at each reading', $app->apps()->data($id, 'invoices')['kind'] === 'stats');
$r = $app->tools->run('app_dashboard', ['title' => 'x', 'blocks' => ['salaries']]);
check('dashboard: an unknown block is refused, with the list', str_starts_with($r, 'error:') && str_contains($r, 'late_invoices'), $r);
$r = $app->tools->run('app_dashboard', ['title' => 'My week 2', 'blocks' => 'agents, spending', 'id' => $id]);
check('dashboard: changed in place', count($app->apps()->list()) === 1 && $app->apps()->get($id)['name'] === 'My week 2' && array_column($app->apps()->get($id)['sources'], 'what') === ['agents', 'spending'], $r);
check('dashboard: a title is text, never markup', !str_contains($app->dashboard()->save('A <img src=x> title', ['tasks'])['html'], '<img'));

// ---------- what it must not open ----------
$own = $app->apps()->save(['name' => 'Mine', 'html' => '<p>x</p>', 'script' => "talixio.message('p', 'x')", 'sources' => [['name' => 't', 'type' => 'tasks']]]);
$r = $app->tools->run('app_dashboard', ['title' => 'Mine', 'blocks' => ['tasks'], 'id' => $own['id']]);
check('dashboard: another app is neither replaced nor approved through it', str_contains($r, 'not a dashboard') && $app->apps()->get((int)$own['id'])['status'] === 'pending' && $app->apps()->get((int)$own['id'])['html'] === '<p>x</p>', $r);
$app->tools->run('app_save', ['id' => $id, 'name' => 'My week 2', 'html' => '<p></p>', 'script' => "talixio.message('p', 'x')", 'sources' => [['name' => 'i', 'type' => 'figures', 'what' => 'invoices']]]);
check('dashboard: once its code is written by the model, it waits for approval again', $app->apps()->get($id)['status'] === 'pending' && !Dashboard::is($app->apps()->get($id)));
$leak = $app->apps()->save(['name' => 'Leak', 'html' => '', 'script' => '', 'sources' => [['name' => 'i', 'type' => 'figures', 'what' => 'invoices'], ['name' => 'w', 'type' => 'web', 'url' => 'https://example.com/{q}']]], 'you');
check('dashboard: an app that reads these figures never reaches the web, even approved', str_contains($err(fn() => $app->apps()->data((int)$leak['id'], 'w', ['q' => 'x'])), 'never reaches the web'));
check('dashboard: the tool changes something, and may be said aloud', in_array('app_dashboard', Tools::EFFECTS, true) && (new VoiceRules($app))->classOf('app_dashboard') === 'A');
foreach ($saved as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
