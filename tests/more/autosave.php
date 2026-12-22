<?php
declare(strict_types=1);
// 1.229.0: a file saved as it is typed (Library::saveNote with $draft, Files::replace, settle): one version per editing session,
// its text and its index brought up to date when the typing pauses, or as soon as something reads it.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Conflict, Library};

$d = test_dir('autosave');
$envKeys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$envSaved = array_combine($envKeys, array_map(fn($k) => getenv($k), $envKeys));
putenv("TALIXIO_DATA_DIR=$d/app"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv();
$files = $app->files(); $lib = $app->library(); $st = $app->store;
$body = fn(int $id) => (string)file_get_contents($files->get($id)['path']);
$rev = fn(int $id) => Library::rev($files->get($id));
$type = fn(int $id, string $text, string $s = 'window-1') => $lib->saveNote('', '', $text, $id, $rev($id), $s);
$found = fn(string $w) => array_column($lib->search($w, '/', 10, false), 'id');

$id = (int)$lib->saveNote('/Notes', 'Diary.md', "Monday quokka.\n")['id'];
foreach (['Monday quokka. T', 'Monday quokka. Tues', 'Monday quokka. Tuesday wombat.'] as $x) $type($id, "$x\n");
check('autosave: the file holds the last words typed', $body($id) === "Monday quokka. Tuesday wombat.\n");
check('autosave: one version for the session, what the file was before it', count($files->versions($id)) === 1
    && file_get_contents($files->version($id, $files->versions($id)[0]['id'])['path']) === "Monday quokka.\n");
check('autosave: it is not read and indexed at every save, and stays found by its earlier words', $found('quokka') === [$id] && $found('wombat') === [] && (int)$files->get($id)['stale'] > 0);
check('autosave: whoever reads it gets the text as it is now', str_contains($files->text($id), 'wombat') && $found('wombat') === [$id] && (int)$files->get($id)['stale'] === 0);

// ---- the sessions ----
$type($id, "Monday.\n", 'window-2');
check('autosave: another window is another session, with its version', count($files->versions($id)) === 2);
$type($id, "Monday. Again.\n", 'window-2');
$files->replace($id, tap_tmp("By the assistant.\n"));
$n = count($files->versions($id));
$type($id, "By the assistant, and me.\n", 'window-2');
check('autosave: a text written by something else meanwhile is kept as a version', count($files->versions($id)) === $n + 1
    && file_get_contents($files->version($id, $files->versions($id)[0]['id'])['path']) === "By the assistant.\n");
$st->set("edit:$id", json_encode(['window-2', time() - 3600, $rev($id)]));
$type($id, "By the assistant, and me, an hour later.\n", 'window-2');
check('autosave: a long pause starts a new session', count($files->versions($id)) === $n + 2);
$old = $rev($id); $type($id, "Newer.\n", 'window-2');
$e = null; try { $lib->saveNote('', '', "Older.\n", $id, $old, 'window-1'); } catch (Conflict $x) { $e = $x; }
check('autosave: a save made from an older text is refused, like the others', $e !== null && $body($id) === "Newer.\n");

// ---- the pause, the window closed ----
$files->text($id); $type($id, "Kangaroo.\n", 'window-2');
$files->processPending();
check('autosave: while one types, the worker leaves it alone', $found('kangaroo') === []);
$st->q('UPDATE files SET stale = ? WHERE id = ?', [time() - \Talixio\Files::DRAFT_IDLE - 5, $id]);
$files->processPending();
check('autosave: after a pause, the worker reads and indexes it', $found('kangaroo') === [$id] && (int)$files->get($id)['stale'] === 0);
$type($id, "Platypus.\n", 'window-2');
$app->presence()->beat($id, 'window-2-abcdef', 'Firefox', true);
check('autosave: an open window does not read it', $found('platypus') === []);
$app->presence()->beat($id, 'window-2-abcdef', 'Firefox', false, true);
check('autosave: the window closed, it is found at once', $found('platypus') === [$id]);
$lib->saveNote('', '', "Echidna.\n", $id, $rev($id));
check('autosave: a save asked for by the person is indexed at once, as before', $found('echidna') === [$id]);

foreach ($envSaved as $k => $v) putenv($v === false ? $k : "$k=$v");
