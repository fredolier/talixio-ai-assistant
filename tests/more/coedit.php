<?php
declare(strict_types=1);
// 1.99.0 (docs/design/explorateur.md, task 4.2): one person on several windows and devices, and the assistant, Collabora
// or a share changing a file meanwhile. Checked: a save made from a version that is no longer the file's is refused (409,
// the browser then merges), a save from the current one goes through and gives the next version, and presence (who else
// has the file open, whether it changed): its window id, a window gone, one not heard from for a minute, the device's name.
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, Library, Presence};

$d = test_dir('coedit');
$w = "$d/data"; mkdir($w, 0700);
foreach (['TALIXIO_DATA_DIR' => $w, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_PII' => ''] as $k => $v) putenv("$k=$v");

$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$web('/api/login', ['password' => 'a-long-password-123']);
$n = $web('/api/library/note', ['folder' => '/Notes', 'name' => 'Plan.md', 'content' => "# Plan\n\nOne.\n"]);
$id = (int)($n['file']['id'] ?? 0);
check('coedit: a new note gives its version', $id > 0 && strlen((string)($n['rev'] ?? '')) >= 8, $n['_raw'] ?? '');
$t = $web("/api/files/$id/text");
check('coedit: opening it gives the same version', ($t['rev'] ?? '') === $n['rev'], json_encode([$t['rev'] ?? null, $n['rev']]));

// window A and window B opened it at this version; A saves, then B saves from the old one
$a = $web('/api/library/note', ['id' => $id, 'folder' => '/Notes', 'name' => 'Plan.md', 'content' => "# Plan\n\nOne, by A.\n", 'rev' => $t['rev']]);
check('coedit: a save from the current version goes through and gives the next one', ($a['_code'] ?? 0) === 200 && ($a['rev'] ?? '') !== '' && $a['rev'] !== $t['rev'], $a['_raw'] ?? '');
$b = $web('/api/library/note', ['id' => $id, 'folder' => '/Notes', 'name' => 'Plan.md', 'content' => "# Plan\n\nOne, by B.\n", 'rev' => $t['rev']]);
check('coedit: a save from a version that is no longer the file\'s is refused (409), A\'s text kept', ($b['_code'] ?? 0) === 409 && !empty($b['conflict'])
    && str_contains((string)file_get_contents((string)\Talixio\App::fromEnv()->files()->get($id)['path']), 'by A'), $b['_raw'] ?? '');
$b = $web('/api/library/note', ['id' => $id, 'folder' => '/Notes', 'name' => 'Plan.md', 'content' => "# Plan\n\nOne, by A and B.\n", 'rev' => $a['rev']]);
check('coedit: … and from the version it merged with, it goes through', ($b['_code'] ?? 0) === 200, $b['_raw'] ?? '');
$c = $web('/api/library/note', ['id' => $id, 'folder' => '/Notes', 'name' => 'Plan.md', 'content' => "# Plan\n\nWithout a version.\n"]);
check('coedit: a save without a version (older pages, other callers) still goes through', ($c['_code'] ?? 0) === 200, $c['_raw'] ?? '');

// presence
$p1 = $web("/api/files/$id/presence", ['tab' => 'window-aaaa-1', 'device' => 'Firefox on Linux', 'editing' => false]);
check('coedit: presence, alone: no one else, and the file\'s version', ($p1['others'] ?? null) === [] && ($p1['rev'] ?? '') === $c['rev'], $p1['_raw'] ?? '');
$p2 = $web("/api/files/$id/presence", ['tab' => 'window-bbbb-2', 'device' => "Safari on iPhone<b>\n", 'editing' => true]);
check('coedit: a second window sees the first (its device, not editing)', ($p2['others'] ?? null) === [['device' => 'Firefox on Linux', 'editing' => false]], $p2['_raw'] ?? '');
$p1 = $web("/api/files/$id/presence", ['tab' => 'window-aaaa-1', 'device' => 'Firefox on Linux', 'editing' => false]);
check('coedit: … and the first the second: editing, its name cleaned', ($p1['others'] ?? null) === [['device' => 'Safari on iPhone b', 'editing' => true]], $p1['_raw'] ?? '');
$web("/api/files/$id/presence", ['tab' => 'window-bbbb-2', 'gone' => true]);
$p1 = $web("/api/files/$id/presence", ['tab' => 'window-aaaa-1', 'device' => 'Firefox on Linux']);
check('coedit: a window closed is gone at once', ($p1['others'] ?? null) === [], $p1['_raw'] ?? '');
$r = $web("/api/files/$id/presence", ['tab' => 'x', 'device' => 'y']);
check('coedit: an odd window id is refused', ($r['_code'] ?? 0) === 400, $r['_raw'] ?? '');
$r = $web('/api/files/99999/presence', ['tab' => 'window-aaaa-1']);
check('coedit: an unknown file is a 404', ($r['_code'] ?? 0) === 404, $r['_raw'] ?? '');

// 1.107.0: presence says who wrote the content now: the window that sees the assistant's new version shows it at once
check('coedit: presence gives the origin of the content now (a note saved here: not the assistant)', ($p1['origin'] ?? null) !== null && $p1['origin'] !== 'assistant', $p1['_raw'] ?? '');
$tmpA = tempnam(sys_get_temp_dir(), 'as'); file_put_contents($tmpA, "# Plan\n\nFilled by the assistant.\n");
App::fromEnv()->files()->replace($id, $tmpA, 'text/markdown', false, 'assistant');
$pA = $web("/api/files/$id/presence", ['tab' => 'window-aaaa-1', 'device' => 'Firefox on Linux']);
check('coedit: … and after the assistant wrote a new version, its origin and the new version', ($pA['origin'] ?? '') === 'assistant' && ($pA['rev'] ?? '') !== $p1['rev'], $pA['_raw'] ?? '');
// unit: a window not heard from for a minute is gone; a long name is cut
$app = App::fromEnv();
$app->store->set("presence:$id", json_encode(['old-window-1' => ['d' => 'Old', 'e' => true, 'ts' => time() - Presence::TTL - 1], 'new-window-1' => ['d' => 'New', 'e' => false, 'ts' => time()]]));
$r = $app->presence()->beat($id, 'window-cccc-3', str_repeat('é', 80), false);
check('coedit: a window not heard from for a minute is gone', $r['others'] === [['device' => 'New', 'editing' => false]], json_encode($r));
check('coedit: a device\'s name is cut to 60 characters', mb_strlen(Presence::device(str_repeat('é', 80))) === 60 && Presence::device(" a\x07b ") === 'a b');
check('coedit: the version follows the bytes, not the time', Library::rev(['path' => (string)$app->files()->get($id)['path']]) === $r['rev'] && Library::rev(['path' => "$d/none"]) === '');

// 1.99.1: what refers to a file erased for good goes with it (a new file may get its id)
$z = $web('/api/library/note', ['folder' => '/Notes', 'name' => 'Erased.md', 'content' => "# Erased\n"]);
$zid = (int)($z['file']['id'] ?? 0);
$web('/api/library/favs', ['add' => ['file' => $zid]]);
$web("/api/files/$zid/text");
$app->library()->opened($zid);
$web("/api/files/$zid/presence", ['tab' => 'window-zzzz-9', 'device' => 'X']);
$app->library()->deleteFile($zid); $app->library()->purgeFile($zid);
check('coedit: an erased file leaves the favourites, the recent files and presence', !in_array("f:$zid", json_decode($app->store->get('library_favs', '[]'), true), true)
    && !in_array($zid, json_decode($app->store->get('library_opened', '[]'), true), true) && $app->store->get("presence:$zid") === '', json_encode([$app->store->get('library_favs'), $app->store->get('library_opened')]));

// 1.99.1: a page of the FAQ (read only) is copied into /Documents, and a copy refused leaves nothing behind
Library::$system = true;
$tmp = "$d/faq.md"; file_put_contents($tmp, "# A FAQ page\n");
try { $faq = (int)$app->files()->save($tmp, 'Page.md', 'text/markdown', '/FAQ/English'); } finally { Library::$system = false; }
$before = glob("$w/cp*") ?: [];
$r = $web("/api/files/$faq/copy", []);
check('coedit: a FAQ page is copied into /Documents', ($r['_code'] ?? 0) === 200 && ($r['file']['folder'] ?? '') === '/Documents', $r['_raw'] ?? '');
check('coedit: no temporary copy is left in the data folder', (glob("$w/cp*") ?: []) === $before, json_encode(glob("$w/cp*")));
