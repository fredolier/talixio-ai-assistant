<?php
declare(strict_types=1);
// 1.93.0 (docs/design/explorateur.md, task 1.8): the explorer's favourites (folders and files) and the files opened lately
// are kept on the server, so they follow the person from one browser to another. A favourite or a recent file that was
// deleted drops out; a file seen once is listed once, the last opened first, at most 20.
require_once __DIR__ . '/../helpers.php';

$d = test_dir('explorer-lib');
$web = web_app($d, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$web('/api/login', ['password' => 'a-long-password-123']);
$note = fn(string $folder, string $name) => (int)($web('/api/library/note', ['folder' => $folder, 'name' => $name, 'content' => "# $name\n"])['file']['id'] ?? 0);
$a = $note('/Explorer', 'Alpha.md'); $b = $note('/Explorer', 'Beta.md'); $c = $note('/Explorer/Sub', 'Gamma.md');
check('explorer lib: three notes saved', $a && $b && $c, json_encode([$a, $b, $c]));

// favourites
$r = $web('/api/library/favs');
check('explorer lib: no favourite at first', $r['_code'] === 200 && ($r['items'] ?? null) === [], $r['_raw']);
$web('/api/library/favs', ['add' => ['folder' => 'Explorer/Sub/']]);
$r = $web('/api/library/favs', ['add' => ['file' => $a]]);
$items = $r['items'] ?? [];
check('explorer lib: a folder and a file added, in that order', count($items) === 2 && ($items[0]['folder'] ?? '') === '/Explorer/Sub' && ($items[0]['name'] ?? '') === 'Sub'
    && ($items[1]['id'] ?? 0) === $a && ($items[1]['name'] ?? '') === 'Alpha.md' && ($items[1]['folder'] ?? '') === '/Explorer', $r['_raw']);
$r = $web('/api/library/favs', ['add' => [['file' => $a], ['file' => $b]]]);
check('explorer lib: several at once, a favourite added twice is there once', array_column($r['items'] ?? [], 'id') === [$a, $b], $r['_raw']);
$r = $web('/api/library/favs', ['remove' => ['folder' => '/Explorer/Sub']]);
check('explorer lib: a favourite removed', array_column($r['items'] ?? [], 'id') === [$a, $b] && array_column($r['items'] ?? [], 'folder') === ['/Explorer', '/Explorer'], $r['_raw']);
$r = $web('/api/library/favs', ['add' => ['file' => 999999]]);
check('explorer lib: a file that does not exist is not listed', array_column($r['items'] ?? [], 'id') === [$a, $b], $r['_raw']);
$web("/api/files/$b/delete", []);
$r = $web('/api/library/favs');
check('explorer lib: a deleted file drops out of the favourites', array_column($r['items'] ?? [], 'id') === [$a], $r['_raw']);

// recents
$r = $web('/api/library/recents');
check('explorer lib: nothing opened yet', $r['_code'] === 200 && ($r['items'] ?? null) === [], $r['_raw']);
foreach ([$a, $c, $a] as $id) $web('/api/library/opened', ['id' => $id]);
$r = $web('/api/library/recents');
check('explorer lib: the last opened first, each once', array_column($r['items'] ?? [], 'id') === [$a, $c] && ($r['items'][1]['name'] ?? '') === 'Gamma.md', $r['_raw']);
$r = $web('/api/library/opened', ['id' => 0]);
check('explorer lib: opening no file is refused', $r['_code'] === 400, $r['_raw']);
$ids = []; for ($i = 0; $i < 22; $i++) { $ids[] = $id = $note('/Explorer/Many', "n$i.md"); $web('/api/library/opened', ['id' => $id]); }
$r = $web('/api/library/recents');
check('explorer lib: at most 20, the newest kept', count($r['items'] ?? []) === 20 && ($r['items'][0]['id'] ?? 0) === end($ids), (string)count($r['items'] ?? []));
$web("/api/files/" . end($ids) . "/delete", []);
$r = $web('/api/library/recents');
check('explorer lib: a deleted file drops out of the recents', !in_array(end($ids), array_column($r['items'] ?? [], 'id'), true));

// 1.93.0 (task 1.4): duplicate, from the explorer's menu
$r = $web("/api/files/$a/copy", []);
$cp = (int)($r['file']['id'] ?? 0);
check('explorer lib: a file duplicated gets a new id, a free name, in the same folder', $r['_code'] === 200 && $cp > 0 && $cp !== $a
    && ($r['file']['folder'] ?? '') === '/Explorer' && ($r['file']['name'] ?? '') !== 'Alpha.md' && str_ends_with((string)($r['file']['name'] ?? ''), '.md'), $r['_raw']);
check('explorer lib: with the same content', ($web("/api/files/$cp/text")['text'] ?? '') === ($web("/api/files/$a/text")['text'] ?? 'x'));
check('explorer lib: duplicating a file that does not exist is refused', $web('/api/files/999999/copy', [])['_code'] === 404);

// 1.235.0: what others changed and the person has not opened (the badge of « Recent changes »); a request's class (« approve them together »)
putenv("TALIXIO_DATA_DIR=$d"); $app = new \Talixio\App(\Talixio\Config::fromEnv()); putenv("TALIXIO_DATA_DIR"); // the server's data, from here
$unseen = fn() => (int)($web('/api/library/tree')['unseen'] ?? -1);
$n0 = $unseen();
$app->store->q("UPDATE files SET changed_by = 'assistant', change = 'changed', changed = ?, seen = NULL WHERE id = ?", [time(), $cp]);
check('explorer lib: a change by the assistant counts as not opened', $n0 >= 0 && $unseen() === $n0 + 1, "$n0 -> " . $unseen());
$app->store->q("UPDATE files SET changed_by = 'you' WHERE id = ?", [$cp]);
check('explorer lib: a change of your own does not', $unseen() === $n0);
$app->approvals()->request('shell_run', ['command' => 'ls'], 'Run ls'); $app->approvals()->request('board_add', ['title' => 'x'], 'Run board_add: title "x"');
$cls = array_column($web('/api/approvals')['approvals'] ?? [], 'class', 'tool');
check('explorer lib: a request says its class: a command is C, never approved with the others', ($cls['shell_run'] ?? '') === 'C' && ($cls['board_add'] ?? '') === 'A', json_encode($cls));
