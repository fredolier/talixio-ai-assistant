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
$app->store->set('collabora_discovery:' . sha1('https://office.example.com|https://office.example.com'), json_encode(['at' => time(), 'map' => ['docx' => ['edit' => 'https://office.example.com/cool.html?']]]));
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

// 3.1 the Docker stack: install-stack.sh --with-office adds Collabora (profile office); Caddy serves it under
// /collabora on the main address, and gives the assistants a door to its discovery only
$fl = new \Talixio\Fleet("$d/fleet", "$d/no-docker.sock");
$fs = $fl->state(); $fs['settings']['domain'] = 'assistant.example.com';
$fs['instances']['ana'] = ['name' => 'Ana', 'timezone' => 'Europe/Paris', 'memory_mb' => 1024, 'cpus' => 1];
$cf0 = $fl->caddyfile($fs); $env0 = $fl->spec('ana', $fs)['Env'] ?? [];
putenv('TALIXIO_OFFICE=1');
$cf1 = $fl->caddyfile($fs); $env1 = $fl->spec('ana', $fs)['Env'] ?? [];
check('stack: with --with-office Caddy serves Collabora under /collabora on the main address', \Talixio\Fleet::officeOn() && str_contains($cf1, "\thandle /collabora/* {\n\t\treverse_proxy talixio-collabora:9980\n\t}\n"), $cf1);
check('stack: … and to the assistants only its discovery', str_contains($cf1, "http://:9980 {\n\t@disc path /collabora/hosting/discovery\n\thandle @disc {\n\t\treverse_proxy talixio-collabora:9980\n\t}\n\trespond 403\n}\n"), $cf1);
check('stack: each assistant gets its addresses', in_array('TALIXIO_COLLABORA_URL=https://assistant.example.com/collabora', $env1, true) && in_array('TALIXIO_COLLABORA_INTERNAL_URL=http://talixio-caddy:9980/collabora', $env1, true), json_encode($env1));
putenv('TALIXIO_OFFICE');
check('stack: without it, nothing', !\Talixio\Fleet::officeOn() && !str_contains($cf0, 'collabora') && !preg_grep('/COLLABORA/', $env0));
check('stack: an assistant cannot be called « collabora »', in_array('collabora', \Talixio\Fleet::RESERVED, true));
$compose = (string)file_get_contents(dirname(__DIR__, 2) . '/deploy/docker/compose.yml');
$inst = (string)file_get_contents(dirname(__DIR__, 2) . '/deploy/docker/install-stack.sh');
check('stack: compose has the collabora service in the office profile, no port of its own, its service root /collabora', preg_match('/\n  collabora:.*?profiles: \["office"\].*?net\.service_root=\/collabora.*?\n\n/s', $compose) && !preg_match('/\n  collabora:(?:(?!\n\n).)*ports:/s', $compose)
    && str_contains($compose, 'TALIXIO_OFFICE: ${WITH_OFFICE:-0}'));
check('stack: install-stack.sh --with-office keeps both profiles when models are on too', str_contains($inst, '--with-office) WITH_OFFICE=1') && str_contains($inst, 'COMPOSE_PROFILES=') && str_contains($inst, 'WITH_OFFICE=1'));
// 3.3: the stack's Collabora is reached at its address on this server: not an outside request, whatever the level
putenv("TALIXIO_DATA_DIR=$w"); putenv('TALIXIO_COLLABORA_URL=https://office.example.com'); putenv("TALIXIO_COLLABORA_INTERNAL_URL=$coll");
$app = App::fromEnv(); $app->setSpace((int)$vault['id']);
$err = ''; try { $app->collabora()->open($id, 'https://me.example.com'); } catch (PrivacyBlocked $e) { $err = $e->getMessage(); }
check('stack: a secret space opens the file in the Collabora of this server', $err === '', $err);
putenv('TALIXIO_COLLABORA_URL='); putenv('TALIXIO_COLLABORA_INTERNAL_URL=');
