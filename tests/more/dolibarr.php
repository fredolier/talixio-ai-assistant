<?php
declare(strict_types=1);
// 1.141.0 (J2-3): Dolibarr read: invoices, quotes and customers from its REST API; « qui me doit de l'argent ? » without the model.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Dolibarr, Tools};

$d = test_dir('dolibarr');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_DOLIBARR_URL', 'TALIXIO_DOLIBARR_KEY'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv('TALIXIO_DOLIBARR_URL'); putenv('TALIXIO_DOLIBARR_KEY');
$app = App::fromEnv(); $app->cfg->notify = [];

check('dolibarr: the tool only reads, asks nothing, and what it returns counts as written by others',
    in_array('dolibarr', Tools::READS, true) && !$app->tools->needsApproval('dolibarr') && Tools::untrustedSource('dolibarr'));
$r = $app->tools->run('dolibarr', ['what' => 'summary']);
check('dolibarr: not set up, it says where to set it', str_contains($r, 'Settings → Connected accounts → Dolibarr'), $r);

$port = free_port(); // a port nobody holds (a random one once met another test's fake)
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/../fakes/dolibarr.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(function () use ($proc) { proc_terminate($proc); });
wait_port($port);
$app->cfg->dolibarrUrl = "http://127.0.0.1:$port";
$app->cfg->dolibarrKey = 'wrong-key-0123456789';
$r = $app->tools->run('dolibarr', ['what' => 'unpaid']);
check('dolibarr: a refused key is named, with where to fix it', str_contains($r, 'refused the API key') && str_contains($r, 'TALIXIO_DOLIBARR_KEY'), $r);

$app->cfg->dolibarrKey = 'good-key-0123456789';
$r = $app->tools->run('dolibarr', ['what' => 'unpaid']);
check('dolibarr: unpaid invoices, the latest due first, with the customer and what is left', str_contains($r, '3 unpaid invoice(s), 2 080,50 € left to collect')
    && strpos($r, 'FA2611-0007 Acme SARL: 400 € left of 600 €') < strpos($r, 'FA2612-0001') && strpos($r, 'FA2612-0001') < strpos($r, 'FA2612-0002')
    && str_contains($r, '(40 days late)') && !str_contains($r, 'FA2611-0003'), $r);
try { $s = $app->dolibarr()->summary(); } catch (\RuntimeException $e) { $s = ['error' => $e->getMessage()]; }
check('dolibarr: the summary counts unpaid, late and open quotes', $s['unpaid'] === ['count' => 3, 'total' => 2080.5] && $s['overdue'] === ['count' => 2, 'total' => 1600.0]
    && $s['quotes'] === ['count' => 1, 'total' => 2500.0], json_encode($s));
$r = $app->tools->run('dolibarr', ['what' => 'quotes']);
check('dolibarr: open quotes, with their customer', str_contains($r, 'PR2612-0004 Cabinet Martin: 2 500 €'), $r);
$r = $app->tools->run('dolibarr', ['what' => 'customer', 'name' => 'acme']);
check('dolibarr: one customer: what they owe and their invoices', str_contains($r, 'Acme SARL: 1 600 € owed on 2 invoice(s), 0 open quote(s)') && str_contains($r, 'FA2611-0007'), $r);
$r = $app->tools->run('dolibarr', ['what' => 'customer', 'name' => "x')||(t.rowid:>:0"]);
check('dolibarr: a name cannot reach sqlfilters\' syntax (quotes and brackets are dropped)', str_contains($r, 'No customer named'), $r);
$r = $app->tools->run('dolibarr', ['what' => 'customer', 'name' => 'Nobody']);
check('dolibarr: an unknown customer is said', str_contains($r, 'No customer named « Nobody »'), $r);

check('dolibarr: « qui me doit de l\'argent ? » is understood, spoken or written', Dolibarr::isAsk("Talia, qui me doit de l'argent ?") && Dolibarr::isAsk('factures impayées')
    && Dolibarr::isAsk('who owes me money') && !Dolibarr::isAsk('qui me doit une réponse sur le devis Acme'));
$reply = $app->agent()->chat("web", "qui me doit de l'argent ?");
check('dolibarr: answered without the model, the late customers named on the web app', str_contains($reply, '3 unpaid invoice(s)') && str_contains($reply, 'Acme SARL 1 600 €')
    && str_contains($reply, "\n---\n```card\n") && str_contains($reply, '["Acme SARL","FA2611-0007",400,40]'), $reply);
$reply = $app->agent()->chat("telegram", "qui me doit de l'argent ?");
check('dolibarr: on a chat app, customers named only where the level is internal (the totals otherwise)', str_contains($reply, '3 unpaid invoice(s)')
    && ($app->privacy()->effective() === 'internal') === str_contains($reply, 'Acme'), $reply);

proc_terminate($proc);
foreach ($saved as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
