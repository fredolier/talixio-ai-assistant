<?php
declare(strict_types=1);
// 1.96.0 (docs/design/explorateur.md, tasks 3.1 to 3.4): Word, Excel and PowerPoint in Collabora Online through WOPI.
// A stand-in Collabora (tests/fakes/collabora.php) gives its discovery and calls back like the real one. Checked: the
// address the browser's form is posted to, the page allowed to frame it, the WOPI calls (file details, content, locks,
// save as a new version), the token (unknown, another file, expired, read only), and the confidentiality gate: a
// Collabora outside this server is an outside request, refused where the space's level refuses it, and written in the
// journal.
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, Collabora, PrivacyBlocked};

$d = test_dir('collabora');
$w = "$d/data"; mkdir($w, 0700);
foreach (['TALIXIO_DATA_DIR' => $w, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_INSTANCE' => '', 'TALIXIO_PII' => '', 'TALIXIO_COLLABORA_URL' => '', 'TALIXIO_COLLABORA_INTERNAL_URL' => ''] as $k => $v) putenv("$k=$v");

// the stand-in Collabora
$cport = free_port();
$cp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$cport", dirname(__DIR__) . '/fakes/collabora.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', "$d/collabora.log", 'w'], 2 => ['file', "$d/collabora.log", 'a']], $pp);
register_shutdown_function(function () use ($cp) { proc_terminate($cp); proc_close($cp); });
wait_port($cport);
$coll = "http://127.0.0.1:$cport";

// unit: the discovery read, the internal address given back on the browser's one, odd entries left out
$xml = (string)file_get_contents("$coll/hosting/discovery");
$map = Collabora::parse($xml, $coll, 'https://office.example.com');
check('collabora: the discovery gives the actions by extension', isset($map['docx']['edit'], $map['xlsx']['edit'], $map['pdf']['view']) && !isset($map['pdf']['edit']), json_encode($map));
check('collabora: its addresses are given back on the browser\'s address', str_starts_with($map['docx']['edit'], 'https://office.example.com/browser/f4ke/cool.html?'), $map['docx']['edit']);
check('collabora: an odd extension or a script address is left out', !isset($map['../x']) && !isset($map['rtf']), json_encode(array_keys($map)));
// 1.102.3: the stack asks its discovery on http://talixio-caddy:9980, and Collabora (ssl.termination) answers with
// https:// addresses on that same host and port: they must still be given back on the public address, or the browser
// is sent to talixio-caddy, which the page's rules refuse (a blocked frame where the editor should be).
$tm = Collabora::parse('<wopi-discovery><net-zone><app name="writer"><action ext="docx" name="edit" urlsrc="https://talixio-caddy:9980/collabora/browser/abc/cool.html?"/></app></net-zone></wopi-discovery>',
    'http://talixio-caddy:9980/collabora', 'https://assistant.example.com/collabora');
check('collabora: an https address on the internal host is given back on the public one (ssl.termination)', ($tm['docx']['edit'] ?? '') === 'https://assistant.example.com/collabora/browser/abc/cool.html?');
check('collabora: an unreadable discovery gives nothing', Collabora::parse('<not xml') === [] && Collabora::parse('<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><wopi-discovery><app><action ext="docx" name="edit" urlsrc="&e;"/></app></wopi-discovery>') === []);

// off: nothing changes
mkdir("$d/off", 0700, true);
$web0 = web_app("$d/off", ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$web0('/api/login', ['password' => 'a-long-password-123']);
$r = $web0('/api/files/1/office', []);
check('collabora: not set up, opening says so', $r['_code'] >= 400 && $r['_code'] < 500, $r['_raw']);

$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123', 'TALIXIO_COLLABORA_URL' => $coll]);
$web('/api/login', ['password' => 'a-long-password-123']);
$port = (new \ReflectionFunction($web))->getStaticVariables()['port'];
$up = function (string $name, string $body) use ($d, $port, $w): int {
    $tmp = "$d/up-" . bin2hex(random_bytes(3)); file_put_contents($tmp, $body);
    $ch = curl_init("http://127.0.0.1:$port/api/files");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => "$w/ck-a", CURLOPT_HTTPHEADER => ['X-Talixio: 1', 'X-Forwarded-For: 203.0.113.7'], CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => ['file' => new \CURLFile($tmp, 'application/octet-stream', $name), 'folder' => '/Docs']]);
    return (int)(json_decode((string)curl_exec($ch), true)['file']['id'] ?? 0);
};
$docx = function (string $text): string {
    $z = new \ZipArchive(); $f = tempnam(sys_get_temp_dir(), 'dx'); $z->open($f, \ZipArchive::OVERWRITE);
    $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
    $z->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>' . htmlspecialchars($text) . '</w:t></w:r></w:p></w:body></w:document>');
    $z->close(); $b = (string)file_get_contents($f); unlink($f); return $b;
};
$orig = $docx('The budget plan for spring.');
$id = $up('Plan.docx', $orig); $other = $up('Other.docx', $docx('Another file.'));
$txt = $up('notes.txt', "plain text\n");
check('collabora: two Word files and a text file uploaded', $id > 0 && $other > 0 && $txt > 0);

$t = $web("/api/files/$id/text");
check('collabora: a Word file says Collabora opens it, a text file does not', ($t['office'] ?? null) === true && ($web("/api/files/$txt/text")['office'] ?? null) === false, json_encode($t['office'] ?? null));
$page = $web('/');
$csp = (string)($page['_headers']['content-security-policy'] ?? '');
check('collabora: the app\'s page may frame Collabora and post the form to it, nothing else', str_contains($csp, "frame-src 'self' $coll;") && str_contains($csp, "form-action 'self' $coll;") && str_contains($csp, "frame-ancestors 'self'"), $csp);

$o = $web("/api/files/$id/office", []);
$src = "http://127.0.0.1:$port/wopi/files/$id";
check('collabora: opening gives the address from the discovery, with the file\'s WOPI address and the language', ($o['_code'] ?? 0) === 200
    && str_starts_with((string)$o['url'], "$coll/browser/f4ke/cool.html?") && str_contains((string)$o['url'], 'WOPISrc=' . rawurlencode($src)) && !str_contains((string)$o['url'], '<')
    && str_contains((string)$o['url'], '&lang='), $o['_raw']);
// 1.102.5: the Docker stack behind another proxy gives Collabora the assistant's address on Caddy, in plain HTTP
// (TALIXIO_COLLABORA_WOPI_URL): from the server itself the public address may not answer at all
$webW = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123', 'TALIXIO_COLLABORA_URL' => $coll, 'TALIXIO_COLLABORA_WOPI_URL' => 'http://assistant.example.com/ana']);
$oW = $webW("/api/files/$id/office", []);
check('collabora: TALIXIO_COLLABORA_WOPI_URL is the WOPI address given to Collabora', str_contains((string)($oW['url'] ?? ''), 'WOPISrc=' . rawurlencode("http://assistant.example.com/ana/wopi/files/$id") . '&'), $oW['_raw'] ?? '');
check('collabora: … a token of its own, for 4 hours, to edit', strlen((string)($o['token'] ?? '')) >= 40 && abs((int)$o['ttl'] - (time() + 4 * 3600) * 1000) < 10000 && $o['mode'] === 'edit', $o['_raw']);
$r = $web("/api/files/$txt/office", []);
check('collabora: a kind it does not open is refused', $r['_code'] === 400, $r['_raw']);
$r = $web('/api/files/999999/office', []);
check('collabora: an unknown file is a 404', $r['_code'] === 404, $r['_raw']);

$call = function (string $method, string $url, array $headers = [], ?string $body = null): array {
    $ch = curl_init($url); $h = [];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 20,
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$h) { if (str_contains($l, ':')) { [$k, $v] = explode(':', $l, 2); $h[strtolower(trim($k))] = trim($v); } return strlen($l); }]
        + ($body !== null ? [CURLOPT_POSTFIELDS => $body] : []));
    $out = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$code, $out, $h];
};
$q = '?access_token=' . rawurlencode((string)$o['token']);
[$c, $b] = $call('GET', $src . $q);
$info = json_decode($b, true) ?: [];
check('collabora: CheckFileInfo gives the name, size, version, that it may be changed, locks', $c === 200 && $info['BaseFileName'] === 'Plan.docx' && $info['Size'] === strlen($orig)
    && $info['UserCanWrite'] === true && $info['SupportsLocks'] === true && $info['UserCanNotWriteRelative'] === true && preg_match('/^\d{4}-\d\d-\d\dT/', (string)$info['LastModifiedTime']), $b);
// 1.107.0: the page that opened the editor is named, so Collabora tells it what happens (the document loaded, unsaved changes)
check('collabora: CheckFileInfo names the page that opened it (PostMessageOrigin), the address the app is opened with', (bool)preg_match('#^http://127\.0\.0\.1:\d+$#', (string)($info['PostMessageOrigin'] ?? '')), $b);
// 1.99.0 (task 4.2): one person, but each device named in the editor, so two windows editing together are told apart
$o2 = $web("/api/files/$id/office", ['device' => "Firefox on Linux<script>\n"]);
[, $b2] = $call('GET', $src . '?access_token=' . rawurlencode((string)($o2['token'] ?? '')));
$i2 = json_decode($b2, true) ?: [];
check('collabora: a device\'s name follows the person\'s, cleaned, with an id of its own; without one, the name alone', ($i2['UserFriendlyName'] ?? '') === $info['UserFriendlyName'] . ' (Firefox on Linux script)'
    && str_starts_with((string)($i2['UserId'] ?? ''), 'talixio-user-') && $i2['UserId'] !== $info['UserId'] && $info['UserId'] === 'talixio-user' && !str_contains((string)$info['UserFriendlyName'], '('), $b2);
[$c, $b, $h] = $call('GET', "$src/contents$q");
check('collabora: GetFile gives the content as stored', $c === 200 && $b === $orig && ($h['x-wopi-itemversion'] ?? '') === $info['Version']);

// the token: missing, wrong, another file's, a replay on another file, expired
[$c1] = $call('GET', $src);
[$c2] = $call('GET', "$src?access_token=nottherighttoken0123456789");
[$c3] = $call('GET', "http://127.0.0.1:$port/wopi/files/$other$q");
[$c4] = $call('GET', "http://127.0.0.1:$port/wopi/files/$other/contents$q");
check('collabora: no token, a wrong one, or this token on another file: refused (401)', [$c1, $c2, $c3, $c4] === [401, 401, 401, 401], json_encode([$c1, $c2, $c3, $c4]));
putenv("TALIXIO_DATA_DIR=$w"); putenv("TALIXIO_COLLABORA_URL=$coll");
$app = App::fromEnv();
$k = 'wopi_tok:' . hash('sha256', (string)$o['token']);
$g = json_decode($app->store->get($k), true);
check('collabora: only the token\'s hash is kept on the server', is_array($g) && $g['f'] === $id && !str_contains((string)json_encode($app->store->q("SELECT * FROM kv WHERE k LIKE 'wopi_tok:%'")->fetchAll()), (string)$o['token']));
$o2 = $web("/api/files/$id/office", []);
$k2 = 'wopi_tok:' . hash('sha256', (string)$o2['token']);
$g2 = json_decode($app->store->get($k2), true); $g2['exp'] = time() - 1; $app->store->set($k2, json_encode($g2));
[$c] = $call('GET', "$src?access_token=" . rawurlencode((string)$o2['token']));
check('collabora: an expired token is refused', $c === 401);
$ro = 'readonly-token-' . bin2hex(random_bytes(16));
$app->store->set('wopi_tok:' . hash('sha256', $ro), json_encode(['f' => $id, 'w' => false, 'exp' => time() + 600, 'space' => 0]));
$qr = '?access_token=' . $ro;
[, $b] = $call('GET', $src . $qr);
[$cp1] = $call('POST', "$src/contents$qr", ['X-WOPI-Override: PUT'], 'overwritten');
[$cl1] = $call('POST', $src . $qr, ['X-WOPI-Override: LOCK', 'X-WOPI-Lock: x']);
check('collabora: a read-only token cannot save nor lock, and says so', (json_decode($b, true)['UserCanWrite'] ?? null) === false && $cp1 === 401 && $cl1 === 409
    && file_get_contents((string)$app->files()->get($id)['path']) === $orig, json_encode([$b, $cp1, $cl1]));

// locks and saving
[$c, , $h] = $call('POST', $src . $q, ['X-WOPI-Override: LOCK', 'X-WOPI-Lock: L1']);
[$c2, , $h2] = $call('POST', $src . $q, ['X-WOPI-Override: LOCK', 'X-WOPI-Lock: L2']);
check('collabora: a lock is taken; another one is refused and told the current lock', $c === 200 && $c2 === 409 && ($h2['x-wopi-lock'] ?? '') === 'L1', json_encode([$c, $c2, $h2]));
[$c, , $h] = $call('POST', $src . $q, ['X-WOPI-Override: GET_LOCK']);
check('collabora: GET_LOCK gives it', $c === 200 && ($h['x-wopi-lock'] ?? '') === 'L1');
$new = $docx('The budget plan for summer.');
[$c] = $call('POST', "$src/contents$q", ['X-WOPI-Override: PUT', 'X-WOPI-Lock: L2'], $new);
check('collabora: saving under another lock is refused (409)', $c === 409);
[$c, $b] = $call('POST', "$src/contents$q", ['X-WOPI-Override: PUT', 'X-WOPI-Lock: L1', 'X-COOL-WOPI-Timestamp: 2001-01-01T00:00:00.000Z'], $new);
check('collabora: a file changed since Collabora read it is not overwritten (1010)', $c === 409 && (json_decode($b, true)['COOLStatusCode'] ?? 0) === 1010 && file_get_contents((string)$app->files()->get($id)['path']) === $orig, $b);
[$c, $b, $h] = $call('POST', "$src/contents$q", ['X-WOPI-Override: PUT', 'X-WOPI-Lock: L1', 'X-COOL-WOPI-Timestamp: ' . $info['LastModifiedTime']], $new);
$f = $app->files()->get($id);
check('collabora: PutFile saves the new content', $c === 200 && file_get_contents((string)$f['path']) === $new && isset(json_decode($b, true)['LastModifiedTime']) && ($h['x-wopi-itemversion'] ?? '') !== $info['Version'], $b);
check('collabora: … the earlier content kept as a version, the new one to be read and indexed again', count($web("/api/files/$id/versions")['versions'] ?? []) === 1 && $f['status'] === 'pending' && $f['text'] === null);
$app->files()->processPending(10);
$s = $web('/api/library/search?q=summer&folder=%2F&mode=quick');
check('collabora: the saved words are found', in_array($id, array_column($s['results'] ?? [], 'id'), true), json_encode($s['results'] ?? null));
[$c] = $call('POST', $src . $q, ['X-WOPI-Override: REFRESH_LOCK', 'X-WOPI-Lock: L1']);
[$c2] = $call('POST', $src . $q, ['X-WOPI-Override: UNLOCK', 'X-WOPI-Lock: L2']);
[$c3] = $call('POST', $src . $q, ['X-WOPI-Override: UNLOCK', 'X-WOPI-Lock: L1']);
[$c4] = $call('POST', $src . $q, ['X-WOPI-Override: PUT_RELATIVE']);
check('collabora: refresh, unlock with the right lock only; save-as is not offered', [$c, $c2, $c3, $c4] === [200, 409, 200, 501], json_encode([$c, $c2, $c3, $c4]));
// 1.99.1: a read-only token neither sees nor breaks the editor's lock
$call('POST', $src . $q, ['X-WOPI-Override: LOCK', 'X-WOPI-Lock: L9']);
[$c, , $h] = $call('POST', $src . $qr, ['X-WOPI-Override: GET_LOCK']);
[$c2] = $call('POST', $src . $qr, ['X-WOPI-Override: UNLOCK', 'X-WOPI-Lock: L9']);
[$c3] = $call('POST', $src . $qr, ['X-WOPI-Override: REFRESH_LOCK', 'X-WOPI-Lock: L9']);
[, , $h4] = $call('POST', $src . $q, ['X-WOPI-Override: GET_LOCK']);
check('collabora: a read-only token is not given the lock, cannot unlock nor refresh it; it stays', $c === 200 && ($h['x-wopi-lock'] ?? 'x') === '' && $c2 === 409 && $c3 === 409 && ($h4['x-wopi-lock'] ?? '') === 'L9', json_encode([$h, $c2, $c3, $h4]));
$call('POST', $src . $q, ['X-WOPI-Override: UNLOCK', 'X-WOPI-Lock: L9']);

// 1.99.1: a file erased for good takes its tokens and lock with it; its id given to a new file opens nothing with them
$gone = $up('Gone.docx', $docx('Gone soon.'));
$og = $web("/api/files/$gone/office", []);
$qg = '?access_token=' . rawurlencode((string)($og['token'] ?? ''));
$call('POST', "http://127.0.0.1:$port/wopi/files/$gone$qg", ['X-WOPI-Override: LOCK', 'X-WOPI-Lock: G1']);
$appG = App::fromEnv(); $appG->library()->deleteFile($gone); $appG->library()->purgeFile($gone);
$left = (int)$appG->store->q("SELECT COUNT(*) FROM kv WHERE k = ? OR (k LIKE 'wopi_tok:%' AND v LIKE ?)", ["wopi_lock:$gone", '%"f":' . $gone . ',%'])->fetchColumn();
$reused = $up('Unrelated.docx', $docx('Someone else.'));
[$cg] = $call('GET', "http://127.0.0.1:$port/wopi/files/$reused$qg");
check('collabora: an erased file\'s token and lock are gone; its id reused, the old token opens nothing', $left === 0 && $cg !== 200, json_encode([$gone, $reused, $left, $cg]));
$appG->store->set('wopi_tok:' . hash('sha256', 'stale-created-token-0123456789'), json_encode(['f' => $reused, 'w' => true, 'exp' => time() + 600, 'space' => 0, 'c' => 1]));
[$cg] = $call('GET', "http://127.0.0.1:$port/wopi/files/$reused?access_token=stale-created-token-0123456789");
check('collabora: a token given for another file under the same id is refused', $cg === 404, (string)$cg);

// the whole round as Collabora does it: the browser's form, then a save from Collabora's side
$ch = curl_init((string)$o['url']);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['access_token' => $o['token'], 'access_token_ttl' => $o['ttl']])]);
$html = (string)curl_exec($ch);
check('collabora: the stand-in, opened by the form, reads the file over WOPI', str_contains($html, '<h1 id="name">Plan.docx</h1>') && str_contains($html, 'info 200, content 200') && str_contains($html, 'write yes'), $html);
preg_match('/name="ts" value="([^"]*)"/', $html, $tm);
$ch = curl_init("$coll/save");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['src' => $src, 't' => $o['token'], 'ts' => $tm[1] ?? ''])]);
$res = (string)curl_exec($ch);
check('collabora: … and saves it (lock, save, unlock): a second version', str_contains($res, 'lock 200 put 200 unlock 200') && count($web("/api/files/$id/versions")['versions'] ?? []) === 2, $res);

// 3.3 confidentiality: a Collabora outside this server, opened from a secret space
putenv('TALIXIO_COLLABORA_URL=https://office.example.com');
$app = App::fromEnv();
$vault = $app->spaces()->save(['name' => 'Vault', 'folder' => '/Vault', 'privacy' => 'secret']);
$app->setSpace((int)$vault['id']);
$app->store->set('collabora_discovery2:' . sha1('https://office.example.com|https://office.example.com'), json_encode(['at' => time(), 'map' => ['docx' => ['edit' => 'https://office.example.com/cool.html?']]]));
$err = '';
try { $app->collabora()->open($id, 'https://me.example.com'); } catch (PrivacyBlocked $e) { $err = $e->getMessage(); }
$row = $app->store->q("SELECT * FROM egress WHERE purpose = 'office' ORDER BY id DESC LIMIT 1")->fetch();
check('collabora: outside this server, a secret space refuses to send the file there', $err !== '', $err);
check('collabora: … and the refusal is in the journal of outside requests', $row && (int)$row['blocked'] === 1 && $row['host'] === 'office.example.com' && (int)$row['bytes'] === (int)$app->files()->get($id)['size'], json_encode($row));
check('collabora: no token was given', (int)$app->store->q("SELECT COUNT(*) FROM kv WHERE k LIKE 'wopi_tok:%' AND v LIKE ?", ['%"space":' . (int)$vault['id'] . '%'])->fetchColumn() === 0);
$app->setSpace(0);
$o3 = $app->collabora()->open($id, 'https://me.example.com');
$row = $app->store->q("SELECT * FROM egress WHERE purpose = 'office' ORDER BY id DESC LIMIT 1")->fetch();
check('collabora: from an internal space it opens, and the journal says the file went there', str_starts_with($o3['url'], 'https://office.example.com/cool.html?WOPISrc=' . rawurlencode('https://me.example.com/wopi/files/' . $id)) && (int)$row['blocked'] === 0, json_encode($row));
putenv('TALIXIO_COLLABORA_URL=http://127.0.0.1:' . $cport);
$app = App::fromEnv();
$app->collabora()->open($id, 'https://me.example.com');
$row = $app->store->q("SELECT * FROM egress WHERE purpose = 'office' ORDER BY id DESC LIMIT 1")->fetch();
check('collabora: a Collabora on this server is not an outside request', !$row || $row['host'] !== '127.0.0.1');
putenv('TALIXIO_COLLABORA_URL=');

// 3.1 the Docker stack: install-stack.sh --with-collabora adds Collabora (profile collabora); Caddy serves it under
// /collabora on the main address, and gives the assistants a door to its discovery only
$fl = new \Talixio\Fleet("$d/fleet", "$d/no-docker.sock");
$fs = $fl->state(); $fs['settings']['domain'] = 'assistant.example.com';
$fs['instances']['ana'] = ['name' => 'Ana', 'timezone' => 'Europe/Paris', 'memory_mb' => 1024, 'cpus' => 1];
$cf0 = $fl->caddyfile($fs); $env0 = $fl->spec('ana', $fs)['Env'] ?? [];
putenv('TALIXIO_COLLABORA=1');
$cf1 = $fl->caddyfile($fs); $env1 = $fl->spec('ana', $fs)['Env'] ?? [];
check('stack: with --with-collabora Caddy serves Collabora under /collabora on the main address', \Talixio\Fleet::collaboraOn() && str_contains($cf1, "\thandle /collabora/* {\n\t\treverse_proxy talixio-collabora:9980\n\t}\n"), $cf1);
check('stack: … and to the assistants only its discovery', str_contains($cf1, "http://:9980 {\n\t@disc path /collabora/hosting/discovery\n\thandle @disc {\n\t\treverse_proxy talixio-collabora:9980\n\t}\n\trespond 403\n}\n"), $cf1);
check('stack: each assistant gets its addresses', in_array('TALIXIO_COLLABORA_URL=https://assistant.example.com/collabora', $env1, true) && in_array('TALIXIO_COLLABORA_INTERNAL_URL=http://talixio-caddy:9980/collabora', $env1, true), json_encode($env1));
putenv('TALIXIO_BEHIND_PROXY=1'); $env2 = $fl->spec('ana', $fs)['Env'] ?? [];
$fs2 = $fs; $fs2['settings']['mode'] = 'subdomain'; $env3 = $fl->spec('ana', $fs2)['Env'] ?? []; putenv('TALIXIO_BEHIND_PROXY');
check('stack: behind another proxy, Collabora reaches the assistant on Caddy in plain HTTP (1.102.5)', in_array('TALIXIO_COLLABORA_WOPI_URL=http://assistant.example.com/ana', $env2, true)
    && !preg_grep('/COLLABORA_WOPI_URL/', $env3) && !preg_grep('/COLLABORA_WOPI_URL/', $env1), json_encode($env2));
putenv('TALIXIO_COLLABORA');
check('stack: without it, nothing', !\Talixio\Fleet::collaboraOn() && !str_contains($cf0, 'collabora') && !preg_grep('/COLLABORA/', $env0));
check('stack: an assistant cannot be called « collabora »', in_array('collabora', \Talixio\Fleet::RESERVED, true));
$compose = (string)file_get_contents(dirname(__DIR__, 2) . '/deploy/docker/compose.yml');
$inst = (string)file_get_contents(dirname(__DIR__, 2) . '/deploy/docker/install-stack.sh');
check('stack: compose has the collabora service in the collabora profile, no port of its own, its service root /collabora', preg_match('/\n  collabora:.*?profiles: \["collabora"\].*?net\.service_root=\/collabora.*?\n\n/s', $compose) && !preg_match('/\n  collabora:(?:(?!\n\n).)*ports:/s', $compose)
    && str_contains($compose, 'TALIXIO_COLLABORA: ${WITH_COLLABORA:-0}'));
// 1.102.2: Docker's default seccomp refuses its user namespaces, so Collabora builds its jails with coolforkit-caps,
// a file-capability helper: no-new-privileges (or dropping CHOWN, FOWNER, SYS_CHROOT) stops it, and Collabora waits
// for a child forever ("Waiting for a new child"), answering nothing, not even its discovery.
preg_match('/\n  collabora:.*?\n\n/s', $compose, $cb);
check('stack: Collabora may start its jail helper (no no-new-privileges, CHOWN/FOWNER/SYS_CHROOT not dropped)', isset($cb[0])
    && !str_contains($cb[0], 'no-new-privileges') && !preg_match('/cap_drop:.*\b(ALL|CHOWN|FOWNER|SYS_CHROOT)\b/', $cb[0]));
// 1.102.4: Collabora reaches the assistants' address (WOPI) on Caddy directly, by the domain name on the network they
// share, not through the host: a host firewall dropping containers → host:443 left every opening on "WOPI host not
// authorised" (seen on a real stack: CheckFileInfo timed out). Behind another proxy, the name stays the public one.
$stack = (string)file_get_contents(dirname(__DIR__, 2) . '/deploy/docker/install-stack.sh');
preg_match('/\n  caddy:.*?\n\n/s', $compose, $kb);
check('stack: Collabora finds the domain on Caddy on their shared network, not through the host', isset($cb[0], $kb[0])
    && !str_contains($cb[0], 'extra_hosts') && !str_contains($cb[0], 'host-gateway')
    && preg_match('/ollama:\s*\{\s*aliases:\s*\["\$\{DOMAIN\}"\]/', $kb[0]) && !str_contains($compose, 'CADDY_DOMAIN_ALIAS')
    && str_contains($stack, "/^CADDY_DOMAIN_ALIAS=/d") // 1.102.4 wrote it behind a proxy: the public name does not answer from the server (1.102.5)
    && str_contains($cb[0], 'aliasgroup1: https://${DOMAIN}:443,https://.*\\.${DOMAIN}:443,http://${DOMAIN}:80,http://.*\\.${DOMAIN}:80'));
check('stack: install-stack.sh --with-collabora keeps both profiles when models are on too', str_contains($inst, '--with-collabora) WITH_COLLABORA=1') && str_contains($inst, 'COMPOSE_PROFILES=') && str_contains($inst, 'WITH_COLLABORA=1'));
// 1.254.0: "--scale ollama=0" started nothing but compose downloaded its image all the same: 3.5 GB for a server that never asked for it
preg_match('/^PROFILES=.*$/m', $inst, $pl);
$profiles = function (string $env, string $var = '') use ($w, $pl): string { file_put_contents("$w/stack.env", $env); return (string)shell_exec('WITHOUT_SEARCH=' . $var . ' ENV=' . escapeshellarg("$w/stack.env") . ' bash -euo pipefail -c ' . escapeshellarg($pl[0] . '; printf %s "$PROFILES"')); };
check('stack: the search engine is there unless left out, and then its image is not even downloaded', preg_match('/\n  ollama:.*?profiles: \["search"\].*?\n\n/s', $compose) && !str_contains($inst, '--scale')
    && $profiles('') === 'search,' && $profiles('', '1') === '' && $profiles("WITH_MODELS=1\nWITH_COLLABORA=1\n") === 'models,collabora,search,', $profiles(''));
// 3.3: the stack's Collabora is reached at its address on this server: not an outside request, whatever the level
putenv("TALIXIO_DATA_DIR=$w"); putenv('TALIXIO_COLLABORA_URL=https://office.example.com'); putenv("TALIXIO_COLLABORA_INTERNAL_URL=$coll");
$app = App::fromEnv(); $app->setSpace((int)$vault['id']);
$err = ''; try { $app->collabora()->open($id, 'https://me.example.com'); } catch (PrivacyBlocked $e) { $err = $e->getMessage(); }
check('stack: a secret space opens the file in the Collabora of this server', $err === '', $err);
putenv('TALIXIO_COLLABORA_URL='); putenv('TALIXIO_COLLABORA_INTERNAL_URL=');

// ---------------- 1.97.0 (tasks 3.5 to 3.7) ----------------
// 3.5: a save without the lock, over a file that is not empty, is refused (WOPI: only an empty file may be written unlocked)
$o4 = $web("/api/files/$id/office", []); $q4 = '?access_token=' . rawurlencode((string)$o4['token']);
[$c] = $call('POST', "$src/contents$q4", ['X-WOPI-Override: PUT'], 'overwritten without a lock');
check('wopi: a save without the lock over a file with content is refused (409)', $c === 409 && !str_contains((string)file_get_contents((string)App::fromEnv()->files()->get($id)['path']), 'overwritten'));
// a lock left by a Collabora that stopped expires after 30 minutes: another one can then be taken
[$c] = $call('POST', $src . $q4, ['X-WOPI-Override: LOCK', 'X-WOPI-Lock: stale']);
putenv("TALIXIO_DATA_DIR=$w"); $app = App::fromEnv();
$l = json_decode($app->store->get("wopi_lock:$id"), true); $l['exp'] = time() - 1; $app->store->set("wopi_lock:$id", json_encode($l));
[$c2] = $call('POST', $src . $q4, ['X-WOPI-Override: LOCK', 'X-WOPI-Lock: fresh']);
check('wopi: a lock past its 30 minutes no longer holds the file', $c === 200 && $c2 === 200);
// masked again: an address written in the editor is masked in what is stored, as at the first reading
[$c, $b] = $call('POST', "$src/contents$q4", ['X-WOPI-Override: PUT', 'X-WOPI-Lock: fresh'], $docx('Write to jeanne.martin@example.org about the plan.'));
$call('POST', $src . $q4, ['X-WOPI-Override: UNLOCK', 'X-WOPI-Lock: fresh']);
$app->files()->processPending(10);
$stored = (string)$app->store->q('SELECT text FROM files WHERE id = ?', [$id])->fetchColumn();
check('wopi: what the editor saved is masked again when it is read', $c === 200 && $stored !== '' && !str_contains($stored, 'jeanne.martin@example.org') && str_contains((string)$app->files()->text($id), 'jeanne.martin@example.org'), $stored);

// 3.6: a new Word, Excel or PowerPoint file, from a blank one
$st = $web('/api/status');
check('new office file: the status says Collabora is set up', ($st['office'] ?? null) === true);
$n = $web('/api/files/office-new', ['folder' => '/Docs', 'name' => 'Budget', 'kind' => 'xlsx']);
$nf = $n['file'] ?? [];
$zip = new \ZipArchive(); $okz = isset($nf['id']) && $zip->open((string)$app->files()->get((int)$nf['id'])['path']) === true;
check('new office file: a blank Excel file named as asked, in the folder', ($n['_code'] ?? 0) === 200 && ($nf['name'] ?? '') === 'Budget.xlsx' && ($nf['folder'] ?? '') === '/Docs'
    && ($nf['kind'] ?? '') === 'office' && $okz && $zip->locateName('xl/workbook.xml') !== false, $n['_raw'] ?? '');
$n2 = $web('/api/files/office-new', ['folder' => '/Docs', 'name' => 'Budget.xlsx', 'kind' => 'xlsx']);
check('new office file: the same name again gets a free one, nothing is overwritten', ($n2['file']['name'] ?? 'Budget.xlsx') !== 'Budget.xlsx' && str_ends_with((string)($n2['file']['name'] ?? ''), '.xlsx'), $n2['_raw'] ?? '');
$n3 = $web('/api/files/office-new', ['folder' => '/Docs', 'name' => '', 'kind' => 'docx']);
$n4 = $web('/api/files/office-new', ['folder' => '/Docs', 'name' => 'Slides', 'kind' => 'pptx']);
$z3 = new \ZipArchive(); $z4 = new \ZipArchive();
check('new office file: Word (a default name) and PowerPoint too', str_ends_with((string)($n3['file']['name'] ?? ''), '.docx') && $z3->open((string)$app->files()->get((int)$n3['file']['id'])['path']) === true && $z3->locateName('word/document.xml') !== false
    && ($n4['file']['name'] ?? '') === 'Slides.pptx' && $z4->open((string)$app->files()->get((int)$n4['file']['id'])['path']) === true && $z4->locateName('ppt/presentation.xml') !== false);
check('new office file: it opens in the editor', ($web('/api/files/' . (int)$n3['file']['id'] . '/office', [])['mode'] ?? '') === 'edit');
$bad = [$web('/api/files/office-new', ['folder' => '/Docs', 'name' => 'x', 'kind' => 'exe'])['_code'], $web('/api/files/office-new', ['folder' => '/FAQ', 'name' => 'x', 'kind' => 'docx'])['_code'],
    $web0('/api/files/office-new', ['folder' => '/Docs', 'name' => 'x', 'kind' => 'docx'])['_code']];
check('new office file: another kind, a read-only folder, or no Collabora: refused (400)', $bad === [400, 400, 400], json_encode($bad));
check('new office file: the blanks carry no name nor date of their own', (function () {
    foreach (glob(dirname(__DIR__, 2) . '/src/templates/office/blank.*') as $t) { $z = new \ZipArchive(); $z->open($t); $core = (string)$z->getFromName('docProps/core.xml');
        if (preg_match('#<dc:creator>[^<]|<cp:lastModifiedBy>[^<]|<dcterms:(created|modified)#', $core)) return false; }
    return count(glob(dirname(__DIR__, 2) . '/src/templates/office/blank.*')) === 3;
})());

// 3.7: the level of the file's folder counts, not only the space it is opened from: a file of a secret space's folder
// opened from General does not go to a Collabora elsewhere, at opening nor with a token given before
\Talixio\Privacy::begin();
putenv('TALIXIO_COLLABORA_URL=https://office.example.com'); putenv('TALIXIO_COLLABORA_INTERNAL_URL=');
$app = App::fromEnv(); $app->setSpace(0);
$app->store->set('collabora_discovery2:' . sha1('https://office.example.com|https://office.example.com'), json_encode(['at' => time(), 'map' => ['docx' => ['edit' => 'https://office.example.com/cool.html?']]]));
@mkdir("$d/v", 0700); file_put_contents("$d/v/s.docx", $docx('Vault content.'));
\Talixio\Library::$system = true; $sid = $app->files()->save("$d/v/s.docx", 'Secret.docx', '', '/Vault'); \Talixio\Library::$system = false;
$err = ''; try { $app->collabora()->open($sid, 'https://me.example.com'); } catch (PrivacyBlocked $e) { $err = $e->getMessage(); }
check('wopi security: a file of a secret folder is not sent to a Collabora elsewhere, even opened from General', $err !== '', 'opened');
\Talixio\Privacy::begin();
$tk = 'given-before-' . bin2hex(random_bytes(16));
$app->store->set('wopi_tok:' . hash('sha256', $tk), json_encode(['f' => $sid, 'w' => true, 'exp' => time() + 600, 'space' => 0]));
$_GET['access_token'] = $tk; $_SERVER['HTTP_X_WOPI_OVERRIDE'] = '';
[$c, , $body] = $app->collabora()->wopi('GET', "/$sid/contents");
check('wopi security: … nor read with a token given from General before', $c === 403 && $body === '', (string)$c);
\Talixio\Privacy::begin();
// a file put in the trash: its tokens stop working
$app->library()->deleteFile($sid);
[$c] = $app->collabora()->wopi('GET', "/$sid");
check('wopi security: a file in the trash cannot be read nor saved with its token', $c === 404, (string)$c);
unset($_GET['access_token'], $_SERVER['HTTP_X_WOPI_OVERRIDE']);
// the address the token is read from: never a header nor the body, only access_token (what Collabora sends)
[$c] = $call('GET', $src, ['Authorization: Bearer ' . $o4['token']]);
check('wopi security: a token in a header instead of access_token is not read', $c === 401);
putenv('TALIXIO_COLLABORA_URL=');
