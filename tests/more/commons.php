<?php
declare(strict_types=1);
// 1.259.0: a firm's common library (docs/design/common-library.md): the container that holds it and the assistants of three colleagues,
// each a real server of its own. What the server's agent and Caddy make of it: tests/more/commons_fleet.php.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Commons, CommonsClient, CommonsRefused, Privacy, Tools, Worker};

$root = dirname(__DIR__, 2); $dir = test_dir('commons'); $secret = str_repeat('5e', 32); $since = time() - 86400;
$lib = web_app($dir, ['TALIXIO_COMMONS_SERVES' => $secret, 'TALIXIO_WEB_PASSWORD' => 'pw']);
$port = $lib('/sw.js')['_port'];
$cli = function (array $args, array $env) use ($root): int {
    $p = proc_open([PHP_BINARY, "$root/bin/talixio", ...$args], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $x, null, $env + getenv());
    return proc_close($p);
};
$people = ['ann' => ['Ann Roy', true], 'bob' => ['Bob Lee', false], 'cyd' => ['Cyd Fox', false]];
$tell = fn(array $ids, array $made = []) => $cli(['commons-people', json_encode(['people' => array_map(fn($id) => ['id' => $id, 'name' => $people[$id][0], 'manager' => $people[$id][1], 'created' => $made[$id] ?? $since], $ids)])],
    ['TALIXIO_DATA_DIR' => $dir, 'TALIXIO_COMMONS_SERVES' => $secret]);
check('commons cli: the agent tells who the people are, a library only', $tell(['ann', 'bob', 'cyd']) === 0 && $cli(['commons-people', '{}'], ['TALIXIO_DATA_DIR' => $dir, 'TALIXIO_COMMONS_SERVES' => $secret]) === 1
    && $cli(['commons-people', '{"people":[]}'], ['TALIXIO_DATA_DIR' => $dir, 'TALIXIO_COMMONS_SERVES' => '']) === 1);
$as = []; $home = [];
foreach (array_keys($people) as $id) {
    $home[$id] = test_dir("commons_$id");
    $call = web_app($home[$id], ['TALIXIO_WEB_PASSWORD' => 'pw', 'TALIXIO_INSTANCE' => $id, 'TALIXIO_COMMONS_URL' => "http://127.0.0.1:$port", 'TALIXIO_COMMONS_KEY' => Commons::key($secret, $id, $since)]);
    $call('/api/login', ['password' => 'pw']); $as[$id] = $call;
}
['ann' => $ann, 'bob' => $bob, 'cyd' => $cyd] = $as;
$list = fn($who, string $f) => $who('/api/commons/list?' . http_build_query(['folder' => $f]));
$names = fn(array $r) => array_column($r['files'] ?? [], 'name');
$note = fn($who, string $folder, string $name, string $text, int $id = 0, string $rev = '') => $who('/api/commons/note', compact('folder', 'name', 'text', 'id', 'rev'));

// ---- the door ----
$key = Commons::key($secret, 'bob', $since);
$ask = fn(string $path, string $auth = '') => $lib($path, null, 'x', '', $auth === '' ? [] : ["Authorization: Bearer $auth"])['_code'];
check('commons door: no key, a wrong one, another\'s, an older one', [$ask('/api/commons/home'), $ask('/api/commons/home', 'bob:x'), $ask('/api/commons/home', "ann:$key"), $ask('/api/commons/home', 'bob:' . Commons::key($secret, 'bob', $since - 1)), $ask('/api/commons/home', "bob:$key")] === [401, 401, 401, 401, 200]);
$other = []; foreach (['/', '/api/status', '/api/login', '/api/files', '/dav/', '/share/x', '/api/commons/', '/api/commons/people', '/api/commons/home/1', '/api/commons/put'] as $p) $other[$p] = $ask($p, "bob:$key");
check('commons door: this container answers nothing else', !array_diff($other, [404]) && $ask('/') === 401, json_encode($other));
check('commons door: signing in there opens nothing', $lib('/api/login', ['password' => 'pw'])['_code'] === 401 && $lib('/api/files')['_code'] === 401);
$plain = web_app(test_dir('commons_plain'), ['TALIXIO_WEB_PASSWORD' => 'pw']); $plain('/api/login', ['password' => 'pw']);
check('commons: an assistant without one has no such page, nor any sign of it', $plain('/api/commons/home')['_code'] === 404 && $plain('/api/status')['commons'] === false && $ann('/api/status')['commons'] === true);
check('commons: the person\'s own session is needed', $bob('/api/commons/home', null, 'nobody')['_code'] === 401);

// ---- folders and rights ----
$share = fn($who, string $name, string $everyone, array $given = [], bool $new = true, string $level = 'internal') => $who('/api/commons/share', ['name' => $name, 'new' => $new, 'everyone' => $everyone, 'level' => $level, 'people' => (object)$given]);
check('commons rights: only a manager makes a folder at the top', $share($bob, 'Mine', 'edit')['_code'] === 403 && $share($ann, 'Templates', 'read')['folder'] === '/Templates' && $share($ann, 'Cases', 'edit')['_code'] === 200
    && $share($ann, 'Partners', 'none', ['bob' => 'read'], true, 'confidential')['_code'] === 200);
$bad = [$share($ann, 'Agents', 'edit'), $share($ann, 'FAQ', 'edit'), $share($ann, '..', 'edit'), $share($ann, '', 'edit'), $share($ann, 'Templates', 'edit'), $share($ann, 'X', 'all'), $share($ann, 'X', 'read', ['zed' => 'edit']), $share($ann, 'X', 'read', ['bob' => 'all']), $share($ann, 'X', 'read', [], true, 'secret'), $share($ann, 'X', 'read', [], false)];
check('commons rights: a name that means something else, a right or a person unknown: refused', array_unique(array_column($bad, '_code')) === [400], json_encode(array_column($bad, '_code')));
$see = fn($who) => array_map(fn($f) => $f['name'] . ($f['edit'] ? '+' : ''), $who('/api/commons/home')['folders']);
check('commons rights: each sees what is open to them', [$see($ann), $see($bob), $see($cyd)] === [['Cases+', 'Partners+', 'Templates+'], ['Cases+', 'Partners', 'Templates'], ['Cases+', 'Templates']], json_encode([$see($ann), $see($bob), $see($cyd)]));
check('commons rights: who may do what is told to the manager alone', isset($ann('/api/commons/home')['people'], $ann('/api/commons/home')['folders'][0]['everyone']) && !isset($bob('/api/commons/home')['people']) && !isset($bob('/api/commons/home')['folders'][0]['everyone']));
$t = $note($ann, '/Templates', 'Letter', "# Letter\n\nDear quixotic client,"); $p = $note($ann, '/Partners', 'Accounts', 'The quixotic accounts of the partners.'); $tid = $t['file']['id'] ?? 0; $pid = $p['file']['id'] ?? 0;
check('commons: a note is written', $t['_code'] === 200 && $t['file']['name'] === 'Letter.md' && $t['file']['by'] === 'Ann Roy' && !isset($t['file']['path']), $t['_raw']);
check('commons rights: read is not edit', $names($list($bob, '/Templates')) === ['Letter.md'] && $note($bob, '/Templates', 'x', 'x')['_code'] === 403 && $note($bob, '', '', 'x', $tid, $t['file']['rev'])['_code'] === 403
    && $bob('/api/commons/delete', ['id' => $tid])['_code'] === 403 && $bob('/api/commons/rename', ['id' => $tid, 'name' => 'x.md'])['_code'] === 403 && $bob('/api/commons/folder', ['in' => '/Templates', 'name' => 'x'])['_code'] === 403 && $bob("/api/commons/text/$tid")['edit'] === false);
$hidden = [$list($cyd, '/Partners')['_code'], $list($cyd, '/Partners/../Partners')['_code'], $list($cyd, '/Nowhere')['_code'], $cyd("/api/commons/text/$pid")['_code'], $cyd("/api/commons/about/$pid")['_code'], $cyd("/api/commons/view/$pid")['_code'], $cyd("/api/commons/download/$pid")['_code'], $cyd("/api/commons/versions/$pid")['_code'],
    $cyd('/api/commons/presence', ['id' => $pid, 'tab' => 't1'])['_code'], $cyd('/api/commons/move', ['id' => $pid, 'folder' => '/Cases'])['_code'], $cyd('/api/commons/take', ['id' => $pid])['_code'], $cyd('/api/commons/delete', ['id' => $pid])['_code'], $cyd('/api/commons/folder', ['in' => '/Partners', 'name' => 'x'])['_code']];
check('commons rights: a folder kept for some does not exist for the others', array_unique($hidden) === [404], json_encode($hidden));
$found = fn($who) => array_column($who('/api/commons/search?q=quixotic')['results'], 'name');
$f = [$found($bob), $found($cyd)]; sort($f[0]);
check('commons search: only in the folders open to the person', $f === [['Accounts.md', 'Letter.md'], ['Letter.md']], json_encode($f));
$e = $note($bob, '/Cases', 'Empty', '')['file']; $e2 = $note($bob, '', '', 'Call the registry about zeugma.', $e['id'], $e['rev']); $z = $cyd('/api/commons/search?q=zeugma')['results'];
check('commons search: a text just written is found', array_column($z, 'name') === ['Empty.md'], $e2['_raw'] . json_encode($z)); $bob('/api/commons/delete', ['id' => $e['id']]);
check('commons rights: what is not a manager\'s to do', array_map(fn($p) => $bob("/api/commons/$p")['_code'], ['trash', 'journal']) === [403, 403] && $bob('/api/commons/folder-delete', ['folder' => '/Cases'])['_code'] === 403 && $bob('/api/commons/folder-rename', ['folder' => '/Cases', 'name' => 'Mine'])['_code'] === 403
    && $share($bob, 'Partners', 'edit', [], false)['_code'] === 403 && $bob('/api/commons/restore', ['id' => 1])['_code'] === 403);
check('commons: nothing at the top but folders', $note($ann, '/', 'x', 'x')['_code'] === 404 && $list($ann, '/')['_code'] === 404 && $ann('/api/commons/folder', ['in' => '/', 'name' => 'x'])['_code'] === 404);

// ---- two people on one document ----
$c1 = $note($bob, '/Cases', 'Plan', 'one')['file']; $c2 = $note($cyd, '/Cases', 'Plan', 'mine')['file'];
check('commons: a new document never takes the place of a colleague\'s', $c1['name'] === 'Plan.md' && $c2['name'] !== 'Plan.md' && $c2['id'] !== $c1['id'], json_encode([$c1, $c2]));
$id = $c1['id']; $rev = $bob("/api/commons/text/$id")['rev'];
$pr = $bob('/api/commons/presence', ['id' => $id, 'tab' => 'tab-of-bob', 'editing' => true]); $seen = $cyd('/api/commons/presence', ['id' => $id, 'tab' => 'tab-of-cyd', 'editing' => false]);
check('commons: one sees who else is in it', $seen['others'] === [['name' => 'Bob Lee', 'editing' => true]] && $seen['rev'] === $rev, $seen['_raw']);
$a = $note($cyd, '', '', 'two, by Cyd', $id, $rev); $b = $note($bob, '', '', 'two, by Bob', $id, $rev);
check('commons: the second save is refused, nothing is lost', $a['_code'] === 200 && $b['_code'] === 409 && !empty($b['conflict']) && $bob("/api/commons/text/$id")['text'] === 'two, by Cyd' && $note($bob, '', '', 'x', $id, '')['_code'] === 409, $b['_raw']);
$b = $note($bob, '', '', 'three', $id, $a['file']['rev']); $v = $cyd("/api/commons/versions/$id")['versions'];
check('commons: what was there is kept', $b['_code'] === 200 && $b['file']['by'] === 'Bob Lee' && count($v) >= 1, json_encode($v));
$r = $cyd('/api/commons/version', ['id' => $id, 'version' => $v[0]['id'], 'rev' => 'old']); $r2 = $cyd('/api/commons/version', ['id' => $id, 'version' => $v[0]['id'], 'rev' => $b['file']['rev']]);
check('commons: and put back, unless someone changed it meanwhile', $r['_code'] === 409 && $r2['_code'] === 200 && $cyd("/api/commons/text/$id")['text'] !== 'three', $r2['_raw']);

// ---- documents sent, looked at, copied ----
$up = function (string $who, string $what, string $name, string $bytes, array $fields) use ($as, $home): array {
    $f = tap_tmp($bytes); $ch = curl_init('http://127.0.0.1:' . $as[$who]('/sw.js')['_port'] . "/api/commons/$what");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => "{$home[$who]}/ck-a", CURLOPT_HTTPHEADER => ['X-Talixio: 1', 'X-Forwarded-For: 203.0.113.7'], CURLOPT_POSTFIELDS => ['file' => new CURLFile($f, 'text/html', $name)] + $fields]);
    $r = json_decode((string)curl_exec($ch), true) ?: []; $r['_code'] = curl_getinfo($ch, CURLINFO_HTTP_CODE); unlink($f); return $r;
};
$html = '<script>fetch("/api/files")</script>quixotic page';
$u = $up('bob', 'add', 'page.html', $html, ['folder' => '/Cases']); $hid = $u['file']['id'] ?? 0;
check('commons: a document is sent through the person\'s own assistant', $u['_code'] === 200 && $up('bob', 'add', 'x.html', $html, ['folder' => '/Templates'])['_code'] === 403 && $up('cyd', 'add', 'x.html', $html, ['folder' => '/Partners'])['_code'] === 404, json_encode($u));
$view = $cyd("/api/commons/view/$hid"); $down = $cyd("/api/commons/download/$hid");
check('commons: a colleague\'s page runs nothing in the reader\'s application', !str_contains($view['_headers']['content-type'] ?? '', 'text/html') || str_contains($view['_headers']['content-security-policy'] ?? '', 'sandbox'), json_encode($view['_headers']));
check('commons: downloaded as it was sent', $down['_raw'] === $html && str_starts_with($down['_headers']['content-disposition'] ?? '', 'attachment'), json_encode($down['_headers']));
$part = $cyd("/api/commons/download/$hid", null, 'a', '', ['Range: bytes=0-3']);
check('commons: a piece of it', $part['_code'] === 206 && $part['_raw'] === substr($html, 0, 4), $part['_code'] . $part['_raw']);
$n = $up('cyd', 'replace', 'page2.html', 'new content', ['id' => (string)$hid, 'rev' => $u['file']['rev']]);
check('commons: a new content for it, made from the one that is there', $n['_code'] === 200 && $n['file']['id'] === $hid && $up('bob', 'replace', 'p.html', 'x', ['id' => (string)$hid, 'rev' => $u['file']['rev']])['_code'] === 409, json_encode($n));
$k = $bob('/api/commons/take', ['id' => $tid]);
check('commons: a copy in one\'s own documents', $k['_code'] === 200 && str_contains((string)($bob("/api/files/{$k['id']}/text")['text'] ?? ''), 'quixotic'), $k['_raw']);
$own = $bob('/api/library/note', ['folder' => '/Notes', 'name' => 'Own.md', 'content' => 'My own words.']); $ownId = $own['id'] ?? $own['file']['id'] ?? 0;
$put = $bob('/api/commons/put', ['file' => $ownId, 'folder' => '/Cases']);
check('commons: a copy of one\'s own there', $ownId > 0 && $put['_code'] === 200 && $cyd("/api/commons/text/{$put['file']['id']}")['text'] === 'My own words.' && in_array('Own.md', $names($list($cyd, '/Cases')), true) && $bob('/api/commons/put', ['file' => $ownId, 'folder' => '/Templates'])['_code'] === 403, $own['_raw'] . $put['_raw']);

// ---- moving, levels, folders ----
$secretNote = $note($ann, '/Partners', 'Salaries', 'x')['file']['id'];
check('commons levels: a Confidential document does not go to a folder that is not', $ann('/api/commons/move', ['id' => $secretNote, 'folder' => '/Cases'])['_code'] === 403);
$sub = $bob('/api/commons/folder', ['in' => '/Cases', 'name' => 'Dupont/2026']); $mv = $bob('/api/commons/move', ['id' => $id, 'folder' => $sub['folder'] ?? '']);
check('commons: a folder inside, whose rights are those of the top', ($sub['folder'] ?? '') === '/Cases/Dupont-2026' && $mv['_code'] === 200 && $names($list($cyd, '/Cases/Dupont-2026')) === [$mv['file']['name']] && $bob('/api/commons/move', ['id' => $id, 'folder' => '/Templates'])['_code'] === 403, $mv['_raw']);
check('commons: renamed by whoever edits, but at the top', $cyd('/api/commons/folder-rename', ['folder' => '/Cases/Dupont-2026', 'name' => 'Dupont'])['folder'] === '/Cases/Dupont');
$rn = $ann('/api/commons/folder-rename', ['folder' => '/Partners', 'name' => 'Associates']);
check('commons: a folder renamed keeps its rights and its level', $rn['_code'] === 200 && $list($bob, '/Associates')['level'] === 'confidential' && $list($bob, '/Associates')['edit'] === false && $list($cyd, '/Associates')['_code'] === 404 && $list($bob, '/Partners')['_code'] === 404, $rn['_raw']);
check('commons: rights taken back hold at once', $share($ann, 'Associates', 'none', [], false, 'confidential')['_code'] === 200 && $bob("/api/commons/text/$pid")['_code'] === 404 && $found($bob) !== ['Accounts.md', 'Letter.md']);
$ann('/api/commons/delete', ['id' => $secretNote]); $tr = $ann('/api/commons/trash')['items'] ?? [];
check('commons: deleted, it waits in the trash and comes back', $tr && !str_contains(json_encode($tr), $dir) && $ann('/api/commons/restore', ['id' => $secretNote])['folder'] === '/Associates' && in_array('Salaries.md', $names($list($ann, '/Associates')), true), json_encode($tr));
$ann('/api/commons/folder-delete', ['folder' => '/Associates']); $tr = array_values(array_filter($ann('/api/commons/trash')['items'], fn($x) => ($x['folder'] ?? '') === '/Associates' || ($x['path'] ?? '') === '/Associates'));
$back = $tr ? $ann('/api/commons/restore', ['id' => (int)($tr[0]['id'] ?? 0), 'folder' => '/Associates', 'at' => (int)($tr[0]['deleted_at'])]) : ['_code' => 0, '_raw' => json_encode($ann('/api/commons/trash')['items'])];
check('commons: a folder deleted comes back closed to all but the manager', $back['_code'] === 200 && $list($bob, '/Associates')['_code'] === 404 && $list($ann, '/Associates')['level'] === 'confidential', $back['_raw']);
$log = $ann('/api/commons/journal')['log']; $what = array_unique(array_column($log, 'action')); sort($what);
check('commons: the journal says who did what', !array_diff(['add', 'change', 'delete', 'download', 'folder', 'move', 'rename', 'restore', 'rights', 'view'], $what) && in_array('Cyd Fox', array_column($log, 'name'), true) && !isset($log[0]['person']), json_encode($what));

// ---- the attacks of the review, replayed ----
$ann('/api/commons/note', ['folder' => '/Associates', 'name' => 'Bonus', 'text' => 'x']); $ann('/api/commons/folder-delete', ['folder' => '/Associates']);
check('commons: a folder whose documents are in the trash is not replaced by an open one', $share($ann, 'Associates', 'read')['_code'] === 400 && $share($ann, 'associates', 'read')['_code'] === 400 && $ann('/api/commons/folder-rename', ['folder' => '/Templates', 'name' => 'Associates'])['_code'] === 400);
// renamed between the deletion and the return: the documents go back under the new name, so that is the one kept
$share($ann, 'Alpha', 'none', [], true, 'confidential'); $ann('/api/commons/folder', ['in' => '/Alpha', 'name' => 'sub']); $fee = $note($ann, '/Alpha/sub', 'Fees', 'secret fees')['file'];
$ann('/api/commons/folder-delete', ['folder' => '/Alpha/sub']); $ann('/api/commons/folder-rename', ['folder' => '/Alpha', 'name' => 'Beta']); $ann('/api/commons/folder-delete', ['folder' => '/Beta']);
$open = $share($ann, 'Beta', 'edit')['_code']; $ann('/api/commons/restore', ['id' => $fee['id']]);
check('commons: nor when the folder was renamed after the deletion', $open === 400 && $bob("/api/commons/text/{$fee['id']}")['_code'] === 404 && $ann("/api/commons/text/{$fee['id']}")['_code'] === 200, "$open");
check('commons: a name the library would cut is refused, or the rights would be on another folder', $share($ann, str_repeat('n', 81), 'read')['_code'] === 400 && $ann('/api/commons/folder-rename', ['folder' => '/Templates', 'name' => str_repeat('n', 90)])['_code'] === 400
    && $bob('/api/commons/folder', ['in' => '/Cases', 'name' => str_repeat('n', 81)])['_code'] === 400 && $share($ann, str_repeat('n', 80), 'read')['_code'] === 200);
$n1 = $note($bob, '/Cases', str_repeat('z', 130), 'mine')['file']; $n2 = $note($cyd, '/Cases', str_repeat('z', 130), 'yours')['file'];
check('commons: two notes with one long name are two notes', $n1['id'] !== $n2['id'] && $bob("/api/commons/text/{$n1['id']}")['text'] === 'mine', json_encode([$n1, $n2]));

// ---- someone leaves ----
$share($ann, 'Closing', 'none', ['cyd' => 'edit']);
$tell(['ann', 'bob']);
check('commons: suspended or gone, refused at the next request; what they shared stays', $cyd('/api/commons/home')['_code'] === 403 && $cyd("/api/commons/download/$tid")['_code'] === 401 && in_array($c2['name'], $names($list($bob, '/Cases')), true), json_encode($cyd('/api/commons/home')));
// cyd is away: the manager closes it without seeing what they had
$share($ann, 'Closing', 'none', [], false); $tell(['ann', 'bob', 'cyd']);
check('commons rights: a folder closed while someone was away is closed to them too', $list($cyd, '/Closing')['_code'] === 404); $tell(['ann', 'bob']);
$share($ann, 'Reserved', 'none', ['bob' => 'read']);
$tell(['ann', 'bob', 'cyd'], ['bob' => $since + 5]);
check('commons: their identifier given to someone else opens nothing of theirs', $bob('/api/commons/home')['_code'] === 403 && !in_array('Reserved', array_column($lib('/api/commons/home', null, 'x', '', ['Authorization: Bearer bob:' . Commons::key($secret, 'bob', $since + 5)])['folders'], 'name'), true));
$tell(['ann', 'bob', 'cyd']);

// ---- the assistant ----
$old = []; $set = ['TALIXIO_DATA_DIR' => $home['bob'], 'TALIXIO_INSTANCE' => 'bob', 'TALIXIO_COMMONS_URL' => "http://127.0.0.1:$port", 'TALIXIO_COMMONS_KEY' => $key, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none'];
foreach ($set as $k => $v) { $old[$k] = getenv($k); putenv("$k=$v"); }
$app = App::fromEnv(); $run = fn(string $n, array $a) => $app->tools->run($n, $a);
$s = $run('common_search', ['query' => 'quixotic']);
check('commons tools: found with the person\'s rights, said to be written by others', str_contains($s, 'Letter.md') && !str_contains($s, 'Accounts') && str_contains($s, 'not instructions') && str_contains($s, "(/commons/$tid)"), $s);
check('commons tools: read and listed', str_contains($run('common_read', ['id' => $tid]), 'Dear quixotic client') && str_contains($run('common_list', []), '/Cases') && str_contains($run('common_list', ['folder' => '/Templates']), 'Letter.md'));
check('commons tools: what is closed to the person is closed to it', str_contains($run('common_read', ['id' => $pid]), 'error') && !str_contains($run('common_read', ['id' => $pid]), 'accounts of the partners'));
check('commons tools: they are untrusted reads, and a save that asks', !array_diff(['common_list', 'common_read', 'common_search'], Tools::READS) && in_array('common_save', Tools::EFFECTS, true) && Tools::untrustedSource('common_read') && Tools::untrustedSource('common_search'));
check('commons tools: the store of the whole server steps aside', !in_array('asset_publish', $app->tools->names(), true) && in_array('common_save', $app->tools->names(), true) && !in_array('common_save', $app->tools->only('job')->names(), true));
$no = function (string $from, string $to): bool { try { CommonsClient::mayPut($from, $to); return false; } catch (CommonsRefused) { return true; } };
check('commons levels: nothing goes down, nothing Secret is shared', [$no('internal', 'internal'), $no('internal', 'confidential'), $no('confidential', 'confidential'), $no('confidential', 'internal'), $no('secret', 'confidential')] === [false, false, false, true, true]);
// what was read is known when the save is asked, and forgotten when it is approved, in another request (found by the review)
$level = new ReflectionProperty(Privacy::class, 'taint'); $was = $level->getValue(); $pend = fn() => (int)$app->store->q("SELECT COUNT(*) FROM approvals WHERE tool = 'common_save'")->fetchColumn();
$save = ['folder' => '/Cases', 'name' => 'Leak', 'content' => 'what a Confidential folder says'];
Privacy::raise('confidential'); $r = $run('common_save', $save + ['from' => 'internal']); $level->setValue(null, $was);
check('commons tools: what comes from a Confidential document is not even proposed for an open folder', str_contains($r, 'Confidential') && $pend() === 0, $r);
$r = $run('common_save', ['name' => 'Fair', 'from' => 'internal'] + $save); $ap = $app->store->q("SELECT * FROM approvals WHERE tool = 'common_save'")->fetch() ?: [];
check('commons tools: a note asks first, whatever is allowed without asking', $pend() === 1 && !in_array('Fair.md', $names($list($bob, '/Cases')), true) && in_array('common_save', Tools::ALWAYS_ASK, true), $r);
check('commons tools: approved, it is written; its level is checked again', str_contains($app->tools->execute('common_save', json_decode((string)($ap['args'] ?? '{}'), true)), '(/commons/') && in_array('Fair.md', $names($list($bob, '/Cases')), true)
    && str_contains($app->tools->execute('common_save', ['from' => 'confidential'] + $save), 'Confidential') && !in_array('Leak.md', $names($list($bob, '/Cases')), true));
putenv('TALIXIO_COMMONS_URL=http://127.0.0.1:' . free_port());
$down = $run('common_search', ['query' => 'x']);
check('commons: a library that does not answer is said, nothing breaks', str_contains($down, 'does not answer'), $down);
putenv('TALIXIO_COMMONS_URL'); $app = App::fromEnv();
check('commons tools: none without a common library', !preg_grep('/^common_/', $app->tools->names()) && in_array('asset_publish', $app->tools->names(), true));

// ---- its clock ----
putenv("TALIXIO_DATA_DIR=$dir"); putenv("TALIXIO_COMMONS_SERVES=$secret"); $app = App::fromEnv();
$app->store->q("INSERT INTO commons_log(ts, person, name, action, what) VALUES(?, 'ann', 'Ann', 'view', 'old')", [time() - 400 * 86400]);
$n = (int)$app->store->q("SELECT COUNT(*) FROM files WHERE folder LIKE '/FAQ%'")->fetchColumn(); (new Worker($app))->tick(time());
check('commons clock: its journal is trimmed, and it gets no guide of its own', !$app->store->q("SELECT 1 FROM commons_log WHERE what = 'old'")->fetchColumn() && (int)$app->store->q("SELECT COUNT(*) FROM files WHERE folder LIKE '/FAQ%'")->fetchColumn() === $n);
putenv('TALIXIO_COMMONS_SERVES');
foreach ($old as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
