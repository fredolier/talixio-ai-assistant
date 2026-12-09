<?php
declare(strict_types=1);
// 1.89.1, going back to the previous version and forward again: the database is copied before another version's code
// changes it, and texts older code left masked under pii 0 (its "to redo", its switch-off that kept a message's meta and
// the summaries masked) are redone by the pass instead of keeping their markers as written for good.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Store};

$d = test_dir('upgrade-safety');
$keep = [];
foreach (['TALIXIO_DATA_DIR' => $d, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_PII' => ''] as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$app = App::fromEnv();
$s = $app->store;
$db = $s->path;
$copies = fn() => glob(dirname($db) . '/backups/talixio-before-update-*.db') ?: [];
check('upgrade: a new database is not copied', $copies() === []);

$app->pii()->mask('Rendez-vous avec Jean Dupont demain.');
$n = (int)$s->q("SELECT entity FROM pii_forms WHERE form = 'Jean Dupont'")->fetchColumn();
// what older code leaves: a message switched off (content real, meta still masked), a summary it never restored,
// a message it marked "to redo" (0) while masked, and a real text with a marker of no known value
$s->q("INSERT INTO messages(role, channel, content, ts, meta, files, space, pii) VALUES('user', 'web', 'Bonjour.', 1, ?, '[]', 0, 0)", [json_encode(['note' => "pour <PERSON_$n>"])]);
$metaId = (int)$s->db->lastInsertId();
$s->q("INSERT INTO messages(role, channel, content, ts, meta, files, space, pii) VALUES('user', 'web', ?, 2, NULL, '[]', 0, 0)", ["Appeler <PERSON_$n>."]);
$redoId = (int)$s->db->lastInsertId();
$s->q("INSERT INTO messages(role, channel, content, ts, meta, files, space, pii) VALUES('user', 'web', 'Le gabarit montre <PERSON_99999>.', 3, NULL, '[]', 0, 0)");
$otherId = (int)$s->db->lastInsertId();
$s->q("INSERT INTO summaries(from_id, to_id, ts_from, ts_to, text, pii) VALUES(1, 2, 1, 2, ?, 0)", ["Résumé : <PERSON_$n> rappelle."]);
$sumId = (int)$s->db->lastInsertId();
$s->db->exec('PRAGMA user_version = 12345'); // another version's code ran on it
unset($app, $s);

$s2 = new Store($db);
$c = $copies();
check('upgrade: the database is copied before it is changed', count($c) === 1 && (new PDO('sqlite:' . $c[0]))->query('PRAGMA user_version')->fetchColumn() == 12345, json_encode($c));
check('upgrade: the copy is private', $c && (fileperms($c[0]) & 0077) === 0);
$st = fn(string $t, int $id) => (int)$s2->q("SELECT pii FROM $t WHERE id = ?", [$id])->fetchColumn();
check('upgrade: a message whose meta older code left masked is redone', $st('messages', $metaId) === 2);
check('upgrade: a message older code marked to redo with 0 is redone', $st('messages', $redoId) === 2);
check('upgrade: a summary older code left masked is redone', $st('summaries', $sumId) === 2);
check('upgrade: a real text holding a marker of no known value stays real', $st('messages', $otherId) === 0);
unset($s2);
new Store($db);
check('upgrade: the same version again copies nothing', count($copies()) === 1);

// the pass then shows the real values (masking off: restored; the meta too)
$app = App::fromEnv();
$app->pii()->tick();
$m = $app->store->q('SELECT content, meta, pii FROM messages WHERE id = ?', [$metaId])->fetch();
$sum = (string)$app->store->q('SELECT text FROM summaries WHERE id = ?', [$sumId])->fetchColumn();
check('upgrade: the pass gives the real values back', $app->pii()->enabled()
    ? (int)$m['pii'] === 1 && $app->pii()->restore((string)$sum) === 'Résumé : Jean Dupont rappelle.' && str_contains($app->pii()->realArgs((string)$m['meta']), 'Jean Dupont')
    : (int)$m['pii'] === 0 && $sum === 'Résumé : Jean Dupont rappelle.' && str_contains((string)$m['meta'], 'Jean Dupont'), json_encode([$m, $sum]));

foreach ($keep as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) tests_done();
