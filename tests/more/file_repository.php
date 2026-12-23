<?php
declare(strict_types=1);
// 1.234.3: the files table has one owner, FileRepository: a rule that holds for every file (the trash, the user's own
// writing) is then written once. And what its queries must not get wrong.
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, Config, FileRepository};

// the tables' creation and their one-time repairs are the Store's; Transfer reads the copy of a database, not this one
$allowed = ['FileRepository.php', 'Store.php', 'Transfer.php'];
$out = [];
foreach (src_files() as $f) if (!in_array(basename($f), $allowed, true)) foreach (file($f) as $i => $l) if (preg_match('/\b(FROM|INTO|UPDATE)\s+files\b/', $l)) $out[] = basename($f) . ':' . ($i + 1);
check('files table: only FileRepository queries it', $out === [], implode(' ', $out));

$d = test_dir('filerepo');
putenv("TALIXIO_DATA_DIR=$d");
$app = new App(Config::fromEnv());
putenv('TALIXIO_DATA_DIR');
$r = $app->fileRepository();
$now = time();
$add = fn(string $folder, string $name, array $more = []) => $r->add($more + ['name' => $name, 'mime' => 'text/plain', 'kind' => 'text', 'size' => 3, 'path' => "/x/$name", 'created' => $now, 'folder' => $folder, 'status' => 'ready', 'text' => "text of $name"]);

$a = $add('/Clients/Acme', 'a.txt'); $b = $add('/Clients/Acme/2026', 'B.txt'); $c = $add('/clients/acme', 'c.txt'); $t = $add('/Clients/Acme', 'old.txt', ['deleted_at' => $now - 50, 'deleted_with' => '/Clients/Acme']);
check('files table: a row added reads back whole', $r->get($a)['name'] === 'a.txt' && $r->get($a)['text'] === 'text of a.txt' && $r->folderOf($a) === '/Clients/Acme');
check('files table: a folder and what is under it, in its case, without the trash', $r->idsBelow('/Clients/Acme') === [$a, $b] && array_diff([$a, $b, $t], $r->idsBelow('/Clients/Acme', trashed: true)) === []
    && array_column($r->below('/Clients/Acme'), 'name') === ['a.txt', 'B.txt'] && $r->anyBelow('/Clients') && !$r->anyBelow('/Client'));
check('files table: a trashed file is not found, unless asked for', $r->get($t) === null && $r->get($t, true)['name'] === 'old.txt' && $r->named('/Clients/Acme', 'old.txt') === [] && $r->brief([$a, $t]) === [$a => $r->brief([$a])[$a]]
    && $r->folderOf($t) === '/Clients/Acme' && $r->folderOf(9999) === null);
check('files table: a list never carries the text', !array_key_exists('text', $r->below('/')[0]) && !array_key_exists('text', $r->brief([$a])[$a]));
check('files table: a name is taken whatever its case, but by the file itself', $r->taken('/Clients/Acme', 'A.TXT') === $a && $r->taken('/Clients/Acme', 'A.TXT', $a) === null && $r->taken('/Clients/Acme', 'old.txt') === null);
$r->moveBelow('/Clients/Acme', '/Fini');
check('files table: a folder moves with its subfolders and its trash', $r->folderOf($a) === '/Fini' && $r->folderOf($b) === '/Fini/2026' && $r->folderOf($t) === '/Fini' && $r->folderOf($c) === '/clients/acme');

$w = $add('/Inbox', 'w.txt', ['status' => 'pending', 'text' => null]); $e = $add('/Notes', 'typed.md', ['stale' => $now]);
check('files table: a file being typed waits for the pause', $r->waiting($now - 90, 20) === [$w] && $r->waiting($now + 1, 20) === [$w, $e] && $r->waiting($now + 1, 1) === [$w]);
check('files table: a file is taken once', $r->claim($w, waiting: true) && !$r->claim($w) && !$r->claim($w, waiting: true));
$r->readAgain($w);
check('files table: a file being read is not put back in the queue, except after a restart', $r->get($w)['status'] === 'processing' && ($r->recoverInterrupted() ?? $r->get($w)['status']) === 'pending');

$r->set($a, ['note' => 1, 'changed_by' => 'you']); $r->set($b, ['origin' => 'upload']); $r->set($c, ['note' => 1, 'changed_by' => 'assistant']);
check('files table: the user\'s own writing', $r->countOwn([$a, $b, $c]) === 2 && $app->files()->own($a, $b, $a) && !$app->files()->own($a, $c) && !$app->files()->own(9999));

$app->pii()->schema();
$r->set($a, ['text' => 'taux de 100% <X_1>', 'pii' => 1]); $r->set($b, ['text' => 'taux de 100 euros', 'pii' => 1]);
check('files table: % and _ are looked for as they are', $r->anyHolding('100%') && $r->countHolding('100%') === 1 && !$r->anyHolding('X_2') && !$r->anyHolding('X%1'));
check('files table: only the masked texts that hold it are redone', $r->remaskHolding('<X_1>', 'nowhere') === 1 && (int)$r->get($a)['pii'] === 2 && (int)$r->get($b)['pii'] === 1);
[$total, $left] = $r->maskProgress(0);
check('files table: how far the masking is', $total === count($r->texts()) + 1 && $left === $total - 1, "$total $left"); // + 1: the trash is masked too; - 1: $b
$bad = 0;
foreach ([['name = 1 --' => 'x'], ['x']] as $row) try { $r->set($a, $row); } catch (\InvalidArgumentException) { $bad++; }
check('files table: nothing but a column name goes into a query', $bad === 2);

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
