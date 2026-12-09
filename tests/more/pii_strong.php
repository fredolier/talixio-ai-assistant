<?php
declare(strict_types=1);
// Pseudonymisation, stronger detection (docs/design/pseudonymisation.md §9): phase 2, a first-name dictionary the owner
// downloads (a small fixture here: no download in tests) and merging two values; phase 4, a local detection model at
// storage time (a fake model here).
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Http, Pii, PiiDict, PiiModel, Privacy, PrivacyBlocked, Provider, Settings, Tools};

$d = test_dir('pii-strong');
$keep = [];
foreach (['TALIXIO_DATA_DIR' => $d, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_PII' => '', 'TALIXIO_PII_MODEL' => '',
    'TALIXIO_PII_FIRSTNAMES_URL' => ''] as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$app = App::fromEnv();
$pii = $app->pii();
$s = $app->store;

// ---- phase 2: INSEE's first names ----
$csv = "sexe;preusuel;annais;nombre\n2;MAËLYS;2015;400\n2;MAËLYS;2016;450\n1;KYLIAN;2010;900\n1;_PRENOMS_RARES;2010;99999\n1;ZORGLUB;2010;20\n"
    . "1;AVEC;2010;5000\n2;LOU-ANN;2012;800\n1;LOU;2012;3000\n2;ANN;2012;3000\n1;OSWIN;2001;600\n1;TIMÉO;2015;700\n2;ROXANE;2015;900\n2;CHLOÉ;2015;800\n1;NOLAN;2015;900\n2;INAYA;2018;700\n";
$parsed = PiiDict::parse($csv);
check('pii dict: births are added up per name over the years', ($parsed[Pii::fold('Maëlys')] ?? 0) === 850, json_encode($parsed)); // folded as the install folds (accents kept without intl, as in the image)
check('pii dict: rare names, the rare-names line and everyday words are left out', !isset($parsed['zorglub']) && !isset($parsed['_prenoms_rares']) && !isset($parsed['avec']), json_encode($parsed));
$text = "Compte rendu : Maëlys Durand présente, Kylian Ferrand excusé.\nDurand enverra le devis.";
$before = $pii->mask($text);
check('pii dict: before the download, a first name outside the built-in list is not seen', str_contains($before, 'Maëlys Durand') && str_contains($before, 'Kylian Ferrand'), $before);
// the download goes through Http (the Privacy rules and the journal); nothing is fetched in tests
$seen = []; $hook = Http::$hook;
Http::$hook = function (string $url, int $bytes) use (&$seen) { $seen[] = [$url, Privacy::$purpose, Privacy::$allowOnce]; throw new PrivacyBlocked('blocked in tests'); };
try { $app->piiDict()->download(); $thrown = false; } catch (PrivacyBlocked) { $thrown = true; }
Http::$hook = $hook;
check('pii dict: the download goes through Http::check, as a dictionary download the owner asked for', $thrown && ($seen[0][0] ?? '') === PiiDict::FIRSTNAMES['url'] && $seen[0][1] === 'dictionary' && $seen[0][2] === true, json_encode($seen));
check('pii dict: nothing is kept when it fails', $app->piiDict()->status()['firstnames']['installed'] === null);
// a zip, as INSEE serves it
$zipPath = "$d/nat.zip"; $z = new ZipArchive(); $z->open($zipPath, ZipArchive::CREATE); $z->addFromString('nat2022.csv', $csv); $z->close();
$zip = (string)file_get_contents($zipPath);
$st = $app->piiDict()->import($zip, 'https://www.insee.fr/fixture.zip')['firstnames']['installed'];
check('pii dict: the size and the SHA-256 of what was downloaded are kept', $st['bytes'] === strlen($zip) && $st['sha256'] === hash('sha256', $zip) && $st['count'] === count($parsed), json_encode($st));
$after = $pii->mask($text);
check('pii dict: after it, "Maëlys Durand" is a person', !str_contains($after, 'Maëlys') && !str_contains($after, 'Kylian Ferrand') && $pii->restore($after) === $text, $after);
check('pii dict: ... and the surname alone is the same person', (bool)preg_match('/<PERSON_(\d+)> présente.*\n<PERSON_\1a> enverra/su', $after), $after);
check('pii dict: the table says where it comes from', $s->q('SELECT source FROM pii_entities WHERE key = ?', [Pii::fold('Maëlys Durand')])->fetchColumn() === 'dictionary');
$t = $pii->mask('Lou-Ann Berthier arrive.');
check('pii dict: a hyphenated first name of two listed names', !str_contains($t, 'Berthier'), $t);
$t = $pii->mask('La réunion Avec Martin. Zorglub Martinez arrive.');
check('pii dict: an everyday word or a rare name is not a first name', str_contains($t, 'Avec') && str_contains($t, 'Zorglub Martinez'), $t);
$app->piiDict()->remove();
check('pii dict: removed, the list is empty', $app->piiDict()->firstNames() === [] && $app->piiDict()->status()['firstnames']['installed'] === null);

// ---- phase 2: merge two values into one ----
$x = $pii->add('Jean-Paul Sartorius', 'PERSON');
$y = $pii->add('JP Sartorius', 'PERSON');
$f = $app->library()->saveNote('/Inbox', 'Merge.md', "Notes : JP Sartorius signe.\n");
$fileBefore = (string)$s->q('SELECT text FROM files WHERE id = ?', [$f['id']])->fetchColumn();
$mid = $s->addMessage('user', 'web', 'JP Sartorius et Jean-Paul Sartorius', null, [], 0);
$s->logTool('memory_write', ['text' => 'Appeler JP Sartorius'], 'ok: JP Sartorius noté', 0);
$tl = $s->q("SELECT id, args, result FROM tool_log ORDER BY id DESC LIMIT 1")->fetch();
// P1 stores summaries and message meta masked too: a merge rewrites their markers as well
$mid2 = $s->addMessage('assistant', 'web', 'Noté.', ['note' => 'pour JP Sartorius'], [], 0);
$sid = $s->addSummary($mid, $mid2, time() - 60, time(), 'Résumé : JP Sartorius signe.');
check('pii merge: the two values start apart', $x['id'] !== $y['id'] && str_contains((string)$s->q('SELECT content FROM messages WHERE id = ?', [$mid])->fetchColumn(), "<PERSON_{$y['id']}>")
    && str_contains($fileBefore, "<PERSON_{$y['id']}>"), $fileBefore);
$r = $pii->merge($y['id'], $x['id']);
check('pii merge: one value is left, with both forms', $r['id'] === $x['id'] && in_array('JP Sartorius', $r['forms'], true) && !$s->q('SELECT 1 FROM pii_entities WHERE id = ?', [$y['id']])->fetchColumn(), json_encode($r));
$pii->reload();
$msg = (string)$s->q('SELECT content FROM messages WHERE id = ?', [$mid])->fetchColumn();
$fileAfter = (string)$s->q('SELECT text FROM files WHERE id = ?', [$f['id']])->fetchColumn();
$tl2 = $s->q('SELECT args, result FROM tool_log WHERE id = ?', [$tl['id']])->fetch();
check('pii merge: the stored texts hold the new marker and read as before', !str_contains($msg . $fileAfter . $tl2['args'] . $tl2['result'], "_{$y['id']}>")
    && $pii->restore($msg) === 'JP Sartorius et Jean-Paul Sartorius' && $pii->restore($fileAfter) === "Notes : JP Sartorius signe.\n"
    && $pii->realArgs((string)$tl2['args']) === '{"text":"Appeler JP Sartorius"}' && $pii->restore((string)$tl2['result']) === 'ok: JP Sartorius noté', "$msg | $fileAfter | " . json_encode($tl2));
$m2 = $pii->mask('JP Sartorius et Jean-Paul Sartorius.');
check('pii merge: the model now sees one person', (bool)preg_match("/^<PERSON_{$x['id']}[a-z]+> et <PERSON_{$x['id']}>\\.$/", $m2), $m2);
check('pii merge: the search entry of a message is rebuilt', !$s->q("SELECT 1 FROM docs WHERE kind = 'message' AND ref = ? AND text LIKE ?", [$mid, "%person {$y['id']}%"])->fetchColumn()
    && !$s->q("SELECT 1 FROM docs WHERE kind = 'message' AND ref = ? AND text LIKE ?", [$mid, "%PERSON_{$y['id']}>%"])->fetchColumn());
$meta = (string)$s->q('SELECT meta FROM messages WHERE id = ?', [$mid2])->fetchColumn();
$sum = (string)$s->q('SELECT text FROM summaries WHERE id = ?', [$sid])->fetchColumn();
check('pii merge: summaries and message meta hold the new marker and read as before', !str_contains($meta . $sum, "_{$y['id']}>") && str_contains($sum, "<PERSON_{$x['id']}")
    && $pii->restore($sum) === 'Résumé : JP Sartorius signe.' && (json_decode($pii->restore($meta), true)['note'] ?? '') === 'pour JP Sartorius', "$meta | $sum");
check('pii merge: the search entry of a summary is rebuilt', !$s->q("SELECT 1 FROM docs WHERE kind = 'summary' AND ref = ? AND text LIKE ?", [$sid, "%PERSON_{$y['id']}>%"])->fetchColumn());
try { $pii->merge($x['id'], $x['id']); $ok = false; } catch (InvalidArgumentException) { $ok = true; }
check('pii merge: a value is not merged with itself', $ok);

// ---- phase 4: a local detection model, at storage time ----
check('pii model: off by default', $app->cfg->piiModel === '' && !$app->piiModel()->enabled());
check('pii model: a setting of its own, in Security', isset(Settings::fields()['TALIXIO_PII_MODEL']) && Settings::SECTIONS[Settings::fields()['TALIXIO_PII_MODEL']['group']] === 'security');
$GLOBALS['fakeDetector'] = [];
$fake = new class implements Provider {
    public function complete(string $system, string $context, array $messages, Tools $tools, callable $onUsage, ?callable $onEvent = null): string
    {
        $GLOBALS['fakeDetector'][] = ['system' => $system, 'user' => (string)$messages[0]['content']];
        return "<think>names…</think>```json\n[{\"text\": \"Zoltan Krzyzanowski\", \"type\": \"PERSON\"}, {\"text\": \"Quorvex\", \"type\": \"ORG\"}, {\"text\": \"Bordeaux\", \"type\": \"LOC\"}, {\"text\": \"not in the text\", \"type\": \"PERSON\"}]\n```";
    }
};
$app->providerOverride = $fake;
$app->cfg->piiModel = 'fake-detector:1b';
$doc = "Rapport : Zoltan Krzyzanowski a rencontré l'équipe de Quorvex à Bordeaux.\n";
$g = $app->library()->saveNote('/Inbox', 'Rapport.md', $doc);
$stored = (string)$s->q('SELECT text FROM files WHERE id = ?', [$g['id']])->fetchColumn();
check('pii model: the rules alone miss these names', str_contains($stored, 'Zoltan Krzyzanowski') && str_contains($stored, 'Quorvex'), $stored);
$s->addMessage('user', 'web', $doc, null, [], 0);
$pii->forModel($doc, 'internal', false);
check('pii model: not called when a document is first stored, a message stored or a text sent (the background pass only)', $GLOBALS['fakeDetector'] === [], json_encode($GLOBALS['fakeDetector']));
for ($i = 0; $i < 30 && $pii->tick() > 0; $i++);
$calls = fn() => array_values(array_filter($GLOBALS['fakeDetector'], fn($c) => str_contains($c['user'], 'Rapport :')));
$stored = (string)$s->q('SELECT text FROM files WHERE id = ?', [$g['id']])->fetchColumn();
check('pii model: the background pass asks the model, then masks what it found', count($calls()) === 1 && !str_contains($stored, 'Zoltan Krzyzanowski') && !str_contains($stored, 'Quorvex')
    && str_contains($stored, 'Bordeaux') && $pii->restore($stored) === $doc, $stored . ' | ' . count($calls()));
check('pii model: the model reads the real text (it is on this server) through the shielded provider path', str_contains($calls()[0]['user'] ?? '', 'Zoltan Krzyzanowski')
    && !str_contains($calls()[0]['system'] ?? '', 'placeholders such as'));
check('pii model: what it found is a value of its own source, then matched everywhere', $s->q("SELECT source FROM pii_entities WHERE key = 'zoltan krzyzanowski'")->fetchColumn() === 'model'
    && !str_contains($pii->mask('Merci à Zoltan Krzyzanowski.'), 'Krzyzanowski'));
$n = count($GLOBALS['fakeDetector']);
$pii->tick();
check('pii model: a document is read once', count($calls()) === 1 && count($GLOBALS['fakeDetector']) === $n);
check('pii model: the answer is read as JSON only (types, forms in the text)', PiiModel::parse('[{"text":"Acme","type":"company"},{"text":"x","type":"PERSON"},{"text":"Paris","type":"LOC"}]') === [['Acme', 'ORG']]
    && PiiModel::parse('Sorry, no JSON') === []);
// nothing is sent outside: an Ollama address that is not on this server or its network is refused
$app->cfg->ollamaUrl = 'https://ollama.example.com';
$GLOBALS['fakeDetector'] = [];
check('pii model: a remote Ollama is refused (nothing sent)', $app->piiModel()->config() === null && $app->piiModel()->find('Zoltan Krzyzanowski') === [] && $GLOBALS['fakeDetector'] === []);
$app->cfg->ollamaUrl = 'http://127.0.0.1:11434';
$app->providerOverride = null;
$app->cfg->piiModel = '';

foreach ($keep as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) tests_done();
