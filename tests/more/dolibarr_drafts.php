<?php
declare(strict_types=1);
// 1.202.0 (J5-2): Dolibarr: payment reminders prepared from the late invoices (a read; the email goes through mail_send),
// and draft invoices created with a second key, always asked, never by voice; nothing validates, sends or deletes.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Dolibarr, Tools, VoiceRules};

$d = test_dir('dolibarr-drafts');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_DOLIBARR_URL', 'TALIXIO_DOLIBARR_KEY', 'TALIXIO_DOLIBARR_DRAFT_KEY', 'TALIXIO_AUTO_APPROVE'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv('TALIXIO_DOLIBARR_URL'); putenv('TALIXIO_DOLIBARR_KEY'); putenv('TALIXIO_DOLIBARR_DRAFT_KEY'); putenv('TALIXIO_AUTO_APPROVE=dolibarr_invoice_draft');
$app = App::fromEnv(); $app->cfg->notify = [];

check('dolibarr drafts: reminders only read, the draft is an act that always asks, even when auto-approved in the settings',
    in_array('dolibarr_reminders', Tools::READS, true) && !$app->tools->needsApproval('dolibarr_reminders') && Tools::untrustedSource('dolibarr_reminders')
    && in_array('dolibarr_invoice_draft', Tools::EFFECTS, true) && $app->tools->needsApproval('dolibarr_invoice_draft'));
check('dolibarr drafts: a « yes » said aloud never creates an invoice (class C)', (new VoiceRules($app))->classOf('dolibarr_invoice_draft') === 'C');
check('dolibarr drafts: no tool validates, sends or deletes an invoice', in_array('dolibarr_invoice_draft', $app->tools->names(), true) && !array_filter($app->tools->names(), fn($n) => preg_match('/dolibarr_.*(valid|send|delete|pay)/', $n)));

$bad = [[[], 'give 1 to 50 lines'], [[['label' => '', 'qty' => 1, 'unit_price' => 10]], 'needs a label'], [[['label' => 'x', 'qty' => 0, 'unit_price' => 10]], 'quantity'],
    [[['label' => 'x', 'qty' => 1, 'unit_price' => -5]], 'unit price'], [[['label' => 'x', 'qty' => 1, 'unit_price' => 5, 'vat' => 150]], 'VAT rate']];
check('dolibarr drafts: wrong lines are refused before anything is sent', !array_filter($bad, fn($b) => !str_contains((string)Dolibarr::lines($b[0]), $b[1])));
$lines = [['label' => 'Audit sécurité', 'qty' => 2, 'unit_price' => 450, 'vat' => 20], ['label' => 'Déplacement', 'qty' => 1, 'unit_price' => 80.5, 'vat' => 0]];
check('dolibarr drafts: totals excluding and including tax', Dolibarr::totals(Dolibarr::lines($lines)) === [980.5, 1160.5]);
$sum = $app->dolibarr()->draftSummary('Acme SARL', $lines);
check('dolibarr drafts: the approval shows the customer, each line and the totals, and says it stays a draft', str_contains($sum, '« Acme SARL »') && str_contains($sum, '980,50 € excl. tax')
    && str_contains($sum, 'Audit sécurité: 2 × 450 €') && str_contains($sum, 'stays a draft'), $sum);

$port = free_port();
$tag = 'd' . getmypid();
$sent = sys_get_temp_dir() . "/talixio-fake-dolibarr-$tag.json"; @unlink($sent);
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/../fakes/dolibarr.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['FAKE_DOLIBARR_TAG' => $tag, 'PATH' => getenv('PATH')]);
register_shutdown_function(function () use ($proc, $sent) { proc_terminate($proc); @unlink($sent); });
wait_port($port);
$app->cfg->dolibarrUrl = "http://127.0.0.1:$port";
$app->cfg->dolibarrKey = 'good-key-0123456789';

$r = $app->tools->run('dolibarr_reminders', []);
check('dolibarr drafts: reminders: the late customer with their email, each late invoice and the tone (40 days late: a second reminder)',
    str_contains($r, '1 customer(s) to remind') && str_contains($r, '## Acme SARL — compta@acme.example') && str_contains($r, 'invoice FA2611-0007') && str_contains($r, '(40 days late)')
    && str_contains($r, 'second reminder') && str_contains($r, 'mail_send') && !str_contains($r, 'FA2612-0002'), $r);
$r = $app->tools->run('dolibarr_reminders', ['name' => 'Bistro']);
check('dolibarr drafts: a customer who is not late gets no reminder', str_contains($r, 'No late invoice for this customer'), $r);

$r = $app->dolibarr()->draft('Acme SARL', $lines);
check('dolibarr drafts: without the drafts\' key, nothing is created, and it says which key', str_contains($r, 'TALIXIO_DOLIBARR_DRAFT_KEY') && !is_file($sent), $r);
$app->cfg->dolibarrDraftKey = 'good-key-0123456789'; // the read key given as drafts' key: Dolibarr refuses it, said as such
$r = $app->dolibarr()->draft('Acme SARL', $lines);
check('dolibarr drafts: a key that may not create invoices is refused and named', str_contains($r, 'refused the drafts\' key') && !is_file($sent), $r);
$app->cfg->dolibarrDraftKey = 'draft-key-0123456789';
$r = $app->dolibarr()->draft('a', $lines);
check('dolibarr drafts: an unclear customer is refused before sending', str_contains($r, 'at least two letters') && !is_file($sent), $r);
$r = $app->dolibarr()->draft('Nobody', $lines);
check('dolibarr drafts: an unknown customer is refused before sending', str_contains($r, 'no customer named') && !is_file($sent), $r);
$r = $app->dolibarr()->draft('acme sarl', $lines, 'Merci pour votre confiance.');
$body = json_decode((string)@file_get_contents($sent), true) ?: [];
check('dolibarr drafts: created as a draft, its provisional reference and totals said', str_contains($r, 'Draft invoice (PROV42) created in Dolibarr for Acme SARL: 980,50 € excl. tax, 1 160,50 € incl. tax'), $r);
check('dolibarr drafts: what Dolibarr got: the customer, the lines, the note, nothing that validates', ($body['socid'] ?? 0) === 1 && ($body['type'] ?? -1) === 0 && count($body['lines'] ?? []) === 2
    && $body['lines'][0] === ['desc' => 'Audit sécurité', 'qty' => 2, 'subprice' => 450, 'tva_tx' => 20, 'product_type' => 1] && ($body['note_public'] ?? '') === 'Merci pour votre confiance.'
    && !array_intersect(array_keys($body), ['statut', 'status', 'validate', 'ref']), json_encode($body, JSON_UNESCAPED_UNICODE));

// asked by the model: an approval request, not an invoice
@unlink($sent);
$out = $app->tools->run('dolibarr_invoice_draft', ['customer' => 'Acme SARL', 'lines' => $lines]);
$pending = $app->store->q("SELECT * FROM approvals WHERE tool = 'dolibarr_invoice_draft' ORDER BY id DESC LIMIT 1")->fetch();
check('dolibarr drafts: called by the model, it becomes a request to approve; nothing is sent before', $pending !== false && !is_file($sent), $out);

proc_terminate($proc);
foreach ($saved as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
