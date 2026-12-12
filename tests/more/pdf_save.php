<?php
declare(strict_types=1);
// 1.95.0 (docs/design/explorateur.md, tasks 2.4 to 2.6): the PDF reader saves a PDF rebuilt in the browser (pages turned,
// removed, put in another order, pages of another PDF added, annotations drawn into the pages when asked) as a new
// version of the file. The server checks it is a PDF it can read and that the map of its pages matches it; the earlier
// content is kept as a version; the new one is read, indexed and masked again; the annotations follow their pages (turned
// with them, dropped with a removed page, left on the earlier version when they were drawn into the pages).
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, Annotations};

$d = test_dir('pdf-save');
$w = "$d/data"; mkdir($w, 0700);
$keep = [];
foreach (['TALIXIO_DATA_DIR' => $w, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_INSTANCE' => '', 'TALIXIO_PII' => ''] as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$web('/api/login', ['password' => 'a-long-password-123']);
$port = (new \ReflectionFunction($web))->getStaticVariables()['port'];

/** A real PDF: one page per text, each page [width, height, rotate]. */
$pdf = function (array $pages): string {
    $objs = ['<< /Type /Catalog /Pages 2 0 R >>', null, '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
    $kids = [];
    foreach ($pages as [$txt, $rot]) {
        $s = "BT /F1 14 Tf 20 100 Td ($txt) Tj ET";
        $objs[] = "<< /Length " . strlen($s) . " >>\nstream\n$s\nendstream";
        $c = count($objs);
        $objs[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Rotate $rot /Contents $c 0 R /Resources << /Font << /F1 3 0 R >> >> >>";
        $kids[] = count($objs) . ' 0 R';
    }
    $objs[1] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    $out = "%PDF-1.4\n"; $off = [];
    foreach ($objs as $i => $o) { $off[] = strlen($out); $out .= ($i + 1) . " 0 obj\n$o\nendobj\n"; }
    $x = strlen($out);
    return $out . "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n" . implode('', array_map(fn($o) => sprintf("%010d 00000 n \n", $o), $off))
        . "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n$x\n%%EOF\n";
};
$send = function (string $url, array $fields) use ($d, $w, $port): array {
    $ch = curl_init("http://127.0.0.1:$port$url");
    foreach ($fields as $k => $v) if (is_array($v)) { $tmp = "$d/up-" . bin2hex(random_bytes(3)); file_put_contents($tmp, $v[1]); $fields[$k] = new \CURLFile($tmp, $v[2] ?? 'application/pdf', $v[0]); }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => "$w/ck-a", CURLOPT_COOKIEJAR => "$w/ck-a", CURLOPT_HTTPHEADER => ['X-Talixio: 1', 'X-Forwarded-For: 203.0.113.7'],
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields]);
    $raw = (string)curl_exec($ch);
    return (json_decode($raw, true) ?: []) + ['_status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), '_raw' => substr($raw, 0, 300)];
};
$app = App::fromEnv();
$process = function () use (&$app) { $app = App::fromEnv(); $app->files()->processPending(10); };

$orig = $pdf([['Alpha page one', 0], ['Beta page two', 0], ['Gamma page three', 0]]);
$id = (int)($send('/api/files', ['file' => ['Report.pdf', $orig], 'folder' => '/Docs'])['file']['id'] ?? 0);
check('pdf save: a PDF of three pages uploaded', $id > 0);
$process();
$base = "/api/files/$id/annotations";
$h = $web($base, ['type' => 'highlight', 'page' => 1, 'color' => 'yellow', 'quote' => 'Alpha', 'data' => ['rects' => [[0.1, 0.2, 0.3, 0.05]]], 'comment' => 'Check alpha'])['item'] ?? [];
$n = $web($base, ['type' => 'note', 'page' => 2, 'data' => ['x' => 0.5, 'y' => 0.5], 'comment' => 'On beta'])['item'] ?? [];
$k = $web($base, ['type' => 'ink', 'page' => 3, 'color' => 'red', 'data' => ['width' => 2, 'paths' => [[[0.1, 0.2], [0.4, 0.3]]]]])['item'] ?? [];
check('pdf save: three annotations made', ($h['id'] ?? 0) && ($n['id'] ?? 0) && ($k['id'] ?? 0));

// what is refused
$r = $send("/api/files/$id/pdf-save", ['file' => ['Report.pdf', "hello, not a PDF\n", 'text/plain'], 'map' => '[{"page":1,"rotate":0}]']);
check('pdf save: content that is not a PDF is refused', $r['_status'] === 400 && str_contains($r['error'] ?? '', 'not a PDF'), $r['_raw']);
$r = $send("/api/files/$id/pdf-save", ['file' => ['Report.pdf', "%PDF-1.4\nbroken\n%%EOF\n"], 'map' => '[{"page":1,"rotate":0}]']);
check('pdf save: a PDF that cannot be read is refused', $r['_status'] === 400 && str_contains($r['error'] ?? '', 'cannot be read'), $r['_raw']);
$two = $pdf([['Gamma page three', 90], ['Alpha page one', 0]]);
$r = $send("/api/files/$id/pdf-save", ['file' => ['Report.pdf', $two], 'map' => '[{"page":3,"rotate":90}]']);
check('pdf save: a map that does not match the pages sent is refused', $r['_status'] === 400 && str_contains($r['error'] ?? '', 'do not match'), $r['_raw']);
$r = $send("/api/files/$id/pdf-save", ['file' => ['Report.pdf', $two], 'map' => '[{"page":3,"rotate":45},{"page":1,"rotate":0}]']);
check('pdf save: a page turned by something else than a quarter turn is refused', $r['_status'] === 400, $r['_raw']);
$r = $send("/api/files/$id/pdf-save", ['file' => ['Report.pdf', $two], 'map' => '[{"page":7,"rotate":0},{"page":1,"rotate":0}]']);
check('pdf save: a page the file does not have is refused', $r['_status'] === 400, $r['_raw']);
$txt = (int)($send('/api/files', ['file' => ['notes.txt', "plain words\n", 'text/plain'], 'folder' => '/Docs'])['file']['id'] ?? 0);
$r = $send("/api/files/$txt/pdf-save", ['file' => ['notes.txt', $two], 'map' => '[{"page":3,"rotate":90},{"page":1,"rotate":0}]']);
check('pdf save: only a PDF file takes a PDF', $r['_status'] === 400 && str_contains($r['error'] ?? '', 'Only a PDF'), $r['_raw']);
$r = $send('/api/files/999999/pdf-save', ['file' => ['x.pdf', $two], 'map' => '[]']);
check('pdf save: an unknown file answers 404', $r['_status'] === 404, $r['_raw']);
$r = $send("/api/files/$id/pdf-save", ['file' => ['Report.pdf', $two], 'map' => '[{"page":3,"rotate":90},{"page":1,"rotate":0}]', 'from' => 'another-content-0123']);
check('pdf save (1.99.1): pages organised from content changed since are refused (409)', $r['_status'] === 409 && str_contains($r['error'] ?? '', 'changed elsewhere'), $r['_raw']);
check('pdf save: nothing refused changed the file', ($web("/api/files/$id/versions")['versions'] ?? null) === [], json_encode($web("/api/files/$id/versions")));

// pages 3 (turned a quarter right) and 1; page 2 removed
$r = $send("/api/files/$id/pdf-save", ['file' => ['Report.pdf', $two], 'map' => '[{"page":3,"rotate":90},{"page":1,"rotate":0}]', 'from' => (string)($web($base)['hash'] ?? '')]);
check('pdf save: the rebuilt PDF is saved (from the content it was organised from)', $r['_status'] === 200 && ($r['file']['id'] ?? 0) === $id && ($r['pages'] ?? 0) === 2 && ($r['carried'] ?? -1) === 2, $r['_raw']);
check('pdf save: the earlier content is kept as a version', count($web("/api/files/$id/versions")['versions'] ?? []) === 1);
$l = $web($base);
$byType = array_column($l['items'] ?? [], null, 'type');
check('pdf save: the annotations of the pages kept follow them, the removed page\'s stay behind', count($l['items'] ?? []) === 2
    && ($byType['ink']['page'] ?? 0) === 1 && ($byType['highlight']['page'] ?? 0) === 2 && !isset($byType['note']) && ($l['older'] ?? 0) === 3, json_encode($l));
check('pdf save: a page turned a quarter right turns its drawing with it', ($byType['ink']['data']['paths'][0] ?? null) === [[0.8, 0.1], [0.7, 0.4]], json_encode($byType['ink']['data'] ?? null));
check('pdf save: a page not turned keeps its highlight where it was', ($byType['highlight']['data']['rects'][0] ?? null) === [0.1, 0.2, 0.3, 0.05], json_encode($byType['highlight']['data'] ?? null));
check('pdf save: an annotation carried keeps its thread', array_column($byType['highlight']['comments'] ?? [], 'body') === ['Check alpha'] && ($byType['highlight']['quote'] ?? '') === 'Alpha');
$process();
$t = $web("/api/files/$id/text");
check('pdf save: the new content is read again, in its new order', ($t['pages'] ?? 0) === 2 && strpos($t['text'] ?? '', 'Gamma') !== false && strpos($t['text'] ?? '', 'Gamma') < strpos($t['text'] ?? '', 'Alpha') && !str_contains($t['text'] ?? '', 'Beta'), json_encode($t));
$s = $web('/api/library/search?q=' . urlencode('Beta') . '&folder=%2F');
check('pdf save: the removed page is no longer found by the search', !in_array($id, array_column($s['results'] ?? [], 'id'), true), json_encode($s['results'] ?? []));

// masking again: an address on a page saved is masked in what is stored, as at the first reading
$three = $pdf([['Gamma page three', 90], ['Alpha page one', 0], ['Write to jeanne.martin@example.org', 0]]);
$r = $send("/api/files/$id/pdf-save", ['file' => ['Report.pdf', $three], 'map' => '[{"page":1,"rotate":0},{"page":2,"rotate":0},null]']);
check('pdf save: pages of another PDF are added (null in the map)', $r['_status'] === 200 && ($r['pages'] ?? 0) === 3 && ($r['carried'] ?? -1) === 2, $r['_raw']);
$process();
$stored = (string)$app->store->q('SELECT text FROM files WHERE id = ?', [$id])->fetchColumn();
check('pdf save: the new content is masked again when it is read', $stored !== '' && !str_contains($stored, 'jeanne.martin@example.org') && str_contains($app->files()->text($id), 'jeanne.martin@example.org'), $stored);

// drawn into the pages: the annotations stay on the earlier version
$four = $pdf([['Gamma page three', 90], ['Alpha page one', 0], ['Write to jeanne.martin@example.org', 0], ['Annotated', 0]]);
$r = $send("/api/files/$id/pdf-save", ['file' => ['Report.pdf', $four], 'map' => '[{"page":1,"rotate":0},{"page":2,"rotate":0},{"page":3,"rotate":0},null]', 'burn' => '1']);
$l = $web($base);
check('pdf save: annotations written into the pages are not carried again', $r['_status'] === 200 && ($r['carried'] ?? -1) === 0 && ($l['items'] ?? null) === [] && ($l['older'] ?? 0) >= 2, json_encode($l) . $r['_raw']);
$r = $send("/api/files/$id/pdf-save", ['file' => ['Report.pdf', $four], 'map' => '[{"page":1,"rotate":0},{"page":2,"rotate":0},{"page":3,"rotate":0},{"page":4,"rotate":0}]']);
check('pdf save: the same content again changes nothing', $r['_status'] === 200 && ($r['unchanged'] ?? false) === true && count($web("/api/files/$id/versions")['versions'] ?? []) === 3, $r['_raw']);

// the transforms, one by one
check('pdf save: a point turned by each quarter', Annotations::turnPoint([0.1, 0.2], 90) === [0.8, 0.1] && Annotations::turnPoint([0.1, 0.2], 180) === [0.9, 0.8]
    && Annotations::turnPoint([0.1, 0.2], 270) === [0.2, 0.9] && Annotations::turnPoint([0.1, 0.2], 0) === [0.1, 0.2]);
check('pdf save: a rectangle turned stays a rectangle of the same size, sides swapped', Annotations::turnRect([0.1, 0.2, 0.3, 0.05], 90) === [0.75, 0.1, 0.05, 0.3]
    && Annotations::turnRect([0.1, 0.2, 0.3, 0.05], 180) === [0.6, 0.75, 0.3, 0.05] && Annotations::turnRect([0.1, 0.2, 0.3, 0.05], 270) === [0.2, 0.6, 0.05, 0.3]);

foreach ($keep as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
