<?php
declare(strict_types=1);
// 1.102.1: a Collabora that is set up but does not answer (its container stopped, starting, or out of memory) made
// every opening of a Word file wait for its discovery (10 s), then showed no Edit tab and no reason. Now the wait is
// short, the failure is kept for a few minutes, and the reader says what went wrong.
require_once __DIR__ . '/../helpers.php';

$d = test_dir('collabora-down');
$w = "$d/data"; mkdir($w, 0700);
// a Collabora that takes the connection and never answers
$hport = free_port();
file_put_contents("$d/hang.php", '<?php sleep(30);');
$hp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$hport", "$d/hang.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
register_shutdown_function(function () use ($hp) { proc_terminate($hp); proc_close($hp); });
wait_port($hport);

$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123', 'TALIXIO_COLLABORA_URL' => "http://127.0.0.1:$hport"]);
$web('/api/login', ['password' => 'a-long-password-123']);
$port = (new \ReflectionFunction($web))->getStaticVariables()['port'];
$z = new \ZipArchive(); $f = "$d/Plan.docx"; $z->open($f, \ZipArchive::CREATE);
$z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
$z->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Plan</w:t></w:r></w:p></w:body></w:document>');
$z->close();
$ch = curl_init("http://127.0.0.1:$port/api/files");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => "$w/ck-a", CURLOPT_HTTPHEADER => ['X-Talixio: 1', 'X-Forwarded-For: 203.0.113.7'], CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => ['file' => new \CURLFile($f, 'application/octet-stream', 'Plan.docx'), 'folder' => '/Docs']]);
$id = (int)(json_decode((string)curl_exec($ch), true)['file']['id'] ?? 0);
check('collabora down: a Word file uploaded', $id > 0);

$t0 = microtime(true); $r = $web("/api/files/$id/text"); $first = microtime(true) - $t0;
check('collabora down: opening a Word file waits a few seconds at most', $r['_code'] === 200 && $first < 6, sprintf('%.1f s', $first));
check('collabora down: … no Edit tab, and the reason is given', ($r['office'] ?? null) === false && str_contains((string)($r['office_problem'] ?? ''), "127.0.0.1:$hport"), $r['_raw']);
$t0 = microtime(true); $r = $web("/api/files/$id/text"); $again = microtime(true) - $t0;
check('collabora down: the next opening does not wait again', $again < 1.5 && ($r['office_problem'] ?? '') !== '', sprintf('%.1f s', $again));
check('collabora down: the failure is kept a few minutes, not one', (new \ReflectionClassConstant(\Talixio\Collabora::class, 'FAIL_TTL'))->getValue() >= 300);
