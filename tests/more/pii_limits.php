<?php
declare(strict_types=1);
// Pseudonymisation, the known limits closed after 1.72 (docs/design/pseudonymisation.md §10): a text that looks like a
// marker is shown as written, a question made of a masked name cites the right page, summaries and message meta are
// stored masked.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Summarizer};

$d = test_dir('pii-limits');
$keep = [];
foreach (['TALIXIO_DATA_DIR' => $d, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_PII' => ''] as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$app = App::fromEnv();
$pii = $app->pii();
$s = $app->store;

// ---- 1. a look-alike marker in the real text is shown as written, not as the value that marker stands for
$pii->mask('Rendez-vous avec Jean Dupont demain.');
$n = (int)$s->q("SELECT entity FROM pii_forms WHERE form = 'Jean Dupont'")->fetchColumn();
$look = "Le modèle affiche <PERSON_$n> à la place du nom. Signé : Sophie Martin.";
$web = web_app($d, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123', 'TALIXIO_PII' => '']);
$web('/api/login', ['password' => 'a-long-password-123']);

$note = $app->library()->saveNote('/Inbox', 'Gabarit.md', $look);
check('pii limits: the look-alike is stored escaped, the real name masked', str_contains((string)$s->q('SELECT text FROM files WHERE id = ?', [$note['id']])->fetchColumn(), "<\u{2060}PERSON_$n>"));
$r = $web("/api/files/{$note['id']}/text");
check('pii limits: a note whose text holds a marker look-alike is shown as written (its source)', ($r['text'] ?? '') === $look, $r['_raw']);
$doc = $app->library()->saveNote('/Inbox', 'Gabarit.txt', $look); // a text file: its source is shown too; the stored text is read by the tools
$r = $web("/api/files/{$doc['id']}/text");
check('pii limits: ... a text file too', ($r['text'] ?? '') === $look, $r['_raw']);
$s->q("UPDATE files SET note = 0, kind = 'pdf' WHERE id = ?", [$doc['id']]); // "Text only" of a PDF: the stored (masked) text
$r = $web("/api/files/{$doc['id']}/text");
check('pii limits: ... and the stored text of a document', ($r['text'] ?? '') === $look, $r['_raw']);

$mid = $s->addMessage('user', 'web', $look, null, [], 0);
$r = $web('/api/messages?after=0');
$row = array_values(array_filter($r['messages'] ?? [], fn($m) => (int)($m['id'] ?? 0) === $mid))[0] ?? null;
check('pii limits: a chat message that holds a look-alike is shown as written', ($row['content'] ?? '') === $look, $r['_raw']);
$app->ws->write('MEMORY.md', "- $look\n");
$r = $web('/api/memory');
check('pii limits: so is a memory file', ($r['files']['MEMORY.md'] ?? '') === "- $look\n", $r['_raw']);
check('pii limits: the real markers of the same answer are still restored', !str_contains($r['_raw'], 'PERSON_') || str_contains($r['_raw'], "<PERSON_$n>"), $r['_raw']);
$mixed = $pii->mask("Rappeler Jean Dupont. $look");
check('pii limits: in one text, the real marker is restored and the look-alike kept', $pii->restoreDeep(['t' => $mixed])['t'] === "Rappeler Jean Dupont. $look", $pii->restoreDeep(['t' => $mixed])['t']);

// ---- 2. a question made only of a masked name cites the page where the name is
$pages = "Introduction générale du projet de rénovation.\fBudget prévisionnel et calendrier des travaux.\fValidation finale : Jean Dupont a signé le procès-verbal.\f";
$rep = $app->library()->saveNote('/Inbox', 'Rapport.txt', $pages);
check('pii limits: the report is stored masked', !str_contains((string)$s->q('SELECT text FROM files WHERE id = ?', [$rep['id']])->fetchColumn(), 'Jean Dupont'));
$hit = array_values(array_filter($app->library()->search('Jean Dupont', '/', 10, false), fn($h) => $h['id'] === (int)$rep['id']))[0] ?? null;
check('pii limits: a question made of a masked name cites the page that holds it', ($hit['page'] ?? null) === 3, json_encode($hit, JSON_UNESCAPED_UNICODE));

// ---- 3. conversation summaries and message meta are stored masked, shown real
$sid = $s->addSummary($mid, $mid, time() - 60, time(), "- Rappeler Jean Dupont lundi pour le devis.", 1, 0);
$raw = $s->q('SELECT * FROM summaries WHERE id = ?', [$sid])->fetch();
check('pii limits: a summary is stored masked', !str_contains((string)$raw['text'], 'Jean Dupont') && str_contains((string)$raw['text'], "<PERSON_$n>") && (int)($raw['pii'] ?? 0) === 1, json_encode($raw, JSON_UNESCAPED_UNICODE));
check('pii limits: ... and so is its search entry', !$s->q("SELECT 1 FROM docs WHERE kind = 'summary' AND ref = ? AND text LIKE '%Dupont%'", [$sid])->fetchColumn()
    && $s->q("SELECT 1 FROM docs WHERE kind = 'summary' AND ref = ?", [$sid])->fetchColumn());
check('pii limits: the digest has the real name', str_contains((new Summarizer($app))->digest(0), 'Rappeler Jean Dupont lundi'));
$r = $web('/api/memory/digest');
check('pii limits: ... so does the Memory page', str_contains((string)($r['digest'] ?? ''), 'Rappeler Jean Dupont lundi'), $r['_raw']);

$meta = ['model' => 'Fast', 'trace' => ['docs' => [['name' => 'CR Jean Dupont.md', 'chars' => 120]], 'out' => [], 'local' => ['Library search: Jean Dupont'], 'blocked' => []], 'level' => 'internal'];
$m2 = $s->addMessage('assistant', 'web', 'Voici le compte rendu.', $meta, [], 0);
$rawMeta = (string)$s->q('SELECT meta FROM messages WHERE id = ?', [$m2])->fetchColumn();
check('pii limits: a message\'s meta is stored masked, still valid JSON', !str_contains($rawMeta, 'Dupont') && str_contains($rawMeta, '<PERSON_') && is_array(json_decode($rawMeta, true)), $rawMeta);
$shown = array_values(array_filter($s->messagesAfter(0, 50, 0), fn($r) => (int)$r['id'] === $m2))[0] ?? [];
check('pii limits: ... and shown real', ($shown['meta']['trace']['docs'][0]['name'] ?? '') === 'CR Jean Dupont.md' && ($shown['meta']['trace']['local'][0] ?? '') === 'Library search: Jean Dupont',
    json_encode($shown['meta'] ?? null, JSON_UNESCAPED_UNICODE));

// the switch: off puts the real values back in summaries and meta, on masks them again with the same markers
$pii->setEnabled(false);
while ($pii->tick() > 0);
check('pii limits: switched off, the summary and the meta hold the real values again',
    (string)$s->q('SELECT text FROM summaries WHERE id = ?', [$sid])->fetchColumn() === "- Rappeler Jean Dupont lundi pour le devis."
    && str_contains((string)$s->q('SELECT meta FROM messages WHERE id = ?', [$m2])->fetchColumn(), 'CR Jean Dupont.md')
    && (bool)$s->q("SELECT 1 FROM docs WHERE kind = 'summary' AND ref = ? AND text LIKE '%Jean Dupont%'", [$sid])->fetchColumn());
$pii->setEnabled(true);
while ($pii->tick() > 0);
check('pii limits: switched on again, masked again', (string)$s->q('SELECT text FROM summaries WHERE id = ?', [$sid])->fetchColumn() === (string)$raw['text']
    && (string)$s->q('SELECT meta FROM messages WHERE id = ?', [$m2])->fetchColumn() === $rawMeta && $pii->progress()['rows_left'] === 0, json_encode($pii->progress()));
// the summaries written before: masked by the pass
$s->q("INSERT INTO summaries(from_id, to_id, ts_from, ts_to, text, level, space) VALUES(1, 1, 1, 2, '- Voir Sophie Martin vendredi.', 1, 0)");
$old = (int)$s->db->lastInsertId();
check('pii limits: a summary written before is left to mask', $pii->progress()['rows_left'] >= 1, json_encode($pii->progress()));
while ($pii->tick() > 0);
check('pii limits: ... and masked by the pass', !str_contains((string)$s->q('SELECT text FROM summaries WHERE id = ?', [$old])->fetchColumn(), 'Sophie Martin'));

foreach ($keep as $k => $v) putenv($v === false ? $k : "$k=$v");
