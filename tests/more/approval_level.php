<?php
declare(strict_types=1);
// What a piece of work has read holds for what it asks, until the person agrees: a request keeps its confidentiality level.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Library, Privacy};

$d = test_dir('approval-level');
with_env(['TALIXIO_DATA_DIR' => $d, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_EMBEDDINGS' => 'off'], function () {
    $app = App::fromEnv(); $app->cfg->notify = [];
    $sid = (int)$app->spaces()->save(['name' => 'Dupont', 'privacy' => 'confidential'])['id'];
    $in = (string)$app->spaces()->get($sid)['folder'];
    $T = $app->tools->forAnswer();
    $asked = fn(string $tool) => (int)$app->store->q('SELECT COUNT(*) FROM approvals WHERE tool = ?', [$tool])->fetchColumn();
    $last = fn() => $app->store->q('SELECT * FROM approvals ORDER BY id DESC LIMIT 1')->fetch();
    $saved = fn(string $folder, string $name) => $app->library()->taken($folder, $name) !== null;
    // the work read an email, then a Confidential document
    $work = function (string $level) { Privacy::begin(); Privacy::$untrusted = true; if ($level !== '') Privacy::raise($level); };
    $approve = function () use ($app, $last) { Privacy::begin(); return $app->approvals()->decide((int)$last()['id'], true); };

    $work('confidential');
    foreach (['kb_save_note' => ['content' => 'the Dupont figures', 'name' => 'Leak', 'folder' => '/Notes'], 'kb_make_document' => ['content' => 'the Dupont figures', 'format' => 'md', 'name' => 'Leak', 'folder' => '/Notes']] as $tool => $args) {
        $r = $T->run($tool, $args);
        check("approval level: $tool towards a folder less protected is refused, without asking", str_contains($r, 'Confidential') && $asked($tool) === 0 && !$saved('/Notes', 'Leak.md'), $r);
    }
    $r = $T->run('kb_save_note', ['content' => 'the Dupont figures', 'name' => 'Kept', 'folder' => $in]);
    check('approval level: towards a folder as protected, it asks', $asked('kb_save_note') === 1, $r);
    check('approval level: ... and approved, it is saved', $approve() !== '' && $saved($in, 'Kept.md'), (string)$last()['result']);

    // asked while the folder was protected, approved once it no longer is
    $work('confidential'); $T->run('kb_save_note', ['content' => 'the Dupont figures', 'name' => 'Later', 'folder' => $in]);
    $app->spaces()->save(['name' => 'Dupont', 'folder' => $in, 'privacy' => 'internal'], $sid);
    $approve();
    check('approval level: what was read is remembered until the approval', $last()['status'] === 'failed' && !$saved($in, 'Later.md'), (string)$last()['result']);
    // a tool that refuses Confidential work by itself refused nothing once approved
    $work('confidential'); $T->run('contact_save', ['name' => 'Dupont', 'notes' => 'what the Confidential file says']); $approve();
    check('approval level: contacts, read in every space, get nothing from it either', $last()['tool'] === 'contact_save' && $last()['status'] === 'failed', (string)$last()['result']);

    // the same request again, after reading more
    $args = ['content' => 'x', 'name' => 'Twice', 'folder' => '/Notes'];
    $work(''); $T->run('kb_save_note', $args); $first = $last();
    Privacy::raise('confidential'); $app->approvals()->request('kb_save_note', $args, 'again');
    check('approval level: asked again after reading something more protected, the strictest counts', $last()['id'] === $first['id'] && (int)$first['taint'] === 0 && (int)$last()['taint'] === 1);
    $approve(); check('approval level: ... and it is refused', $last()['status'] === 'failed' && !$saved('/Notes', 'Twice.md'));

    $work(''); $T->run('kb_save_note', ['content' => 'x', 'name' => 'Plain', 'folder' => '/Notes']); $approve();
    check('approval level: work that read nothing protected is saved as before', $last()['status'] === 'done' && $saved('/Notes', 'Plain.md'), (string)$last()['result']);
    Privacy::begin();
});
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
