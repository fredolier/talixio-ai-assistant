<?php
declare(strict_types=1);
// 1.105.0: the assistant beside a file being edited changes that file, not a new one: shell_save with file_id writes
// what it made in /work as a new version of the library file (the previous content kept in its versions), only with the
// same extension, and never a level down (audit S7). The chat marks the file being edited, so the model knows which one.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Privacy, Shell};

$d = test_dir('shellversion');
file_put_contents("$d/fake-bwrap", "#!/bin/sh\nwhile [ \"\$1\" != \"/bin/sh\" ]; do if [ \"\$1\" = --bind ] && [ \"\$3\" = /work ]; then cd \"\$2\"; fi; shift; done\nexec \"\$@\"\n"); chmod("$d/fake-bwrap", 0755);
Shell::$binaryOverride = "$d/fake-bwrap";
$keep = [];
foreach (['TALIXIO_DATA_DIR' => "$d/data", 'TALIXIO_PROVIDER' => 'claude-code', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_SHELL' => 'auto'] as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$app = App::fromEnv();
$app->spaces()->save(['name' => 'Client Iso', 'folder' => '/Clients/Iso', 'privacy' => 'confidential']);
$book = $app->files()->save(tap_tmp('old workbook'), 'test excel.xlsx', 'application/octet-stream', '/Maison');
$conf = $app->files()->save(tap_tmp('the Iso terms'), 'terms.txt', 'text/plain', '/Clients/Iso');
$app->setSpace(0); Privacy::begin();
$app->tools->run('shell_run', ['command' => 'printf "new workbook" > book.xlsx; printf "a chart" > chart.png']);
$n = count($app->store->q('SELECT id FROM files')->fetchAll());
$r = $app->tools->run('shell_save', ['path' => 'book.xlsx', 'file_id' => $book]);
$f = $app->files()->get($book);
check('shellversion: shell_save with file_id writes a new version of that file, not a new file', str_contains($r, 'new version') && str_contains($r, "#$book")
    && file_get_contents($f['path']) === 'new workbook' && count($app->files()->versions($book)) === 1 && count($app->store->q('SELECT id FROM files')->fetchAll()) === $n, $r);
$r = $app->tools->run('shell_save', ['path' => 'chart.png', 'file_id' => $book]);
check('shellversion: ... only with the same extension', str_starts_with($r, 'error') && file_get_contents($app->files()->get($book)['path']) === 'new workbook', $r);
$r = $app->tools->run('shell_save', ['path' => 'book.xlsx', 'file_id' => 999999]);
check('shellversion: ... and a file that exists', str_starts_with($r, 'error'), $r);
// what read a Confidential file does not go down into a plain one
$app->cfg->provider = 'anthropic'; $app->cfg->anthropicKey = 'k'; Privacy::begin();
$app->tools->run('shell_run', ['command' => 'cp in/terms.txt book.xlsx', 'files' => [$conf]]);
$r = $app->tools->run('shell_save', ['path' => 'book.xlsx', 'file_id' => $book]);
check('shellversion: a Confidential work is not written into a plain file', str_contains($r, 'not done') && file_get_contents($app->files()->get($book)['path']) === 'new workbook', $r);
Privacy::begin();
// the chat's reference to a file being edited says to change it, through shell_save's file_id
$ref = $app->files()->reference([$book], $book);
check('shellversion: the file being edited is marked in the chat for the model, with the way to change it', str_contains($ref, "#$book") && str_contains($ref, 'open in the editor') && str_contains($ref, 'file_id'), $ref);
check('shellversion: other attachments are not marked', !str_contains($app->files()->reference([$book]), 'open in the editor'));
Privacy::trustAgain(); Privacy::$taint = 0; Shell::$binaryOverride = null;
foreach ($keep as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
