<?php
declare(strict_types=1);
// 1.94.0 (docs/design/explorateur.md, tasks 2.2 and 2.3): annotations on a PDF (a highlight, a note, a drawing) are kept
// beside the file, never written into it, each with its thread of comments. They belong to the content they were made
// on: a PDF replaced by a new content starts bare, its earlier annotations wait with the earlier version and come back
// when it is restored. What is stored is checked (type, page, colour, coordinates kept between 0 and 1, sizes capped),
// only a PDF takes them, the read-only FAQ takes none, and a file erased for good takes its annotations with it.
require_once __DIR__ . '/../helpers.php';

use Talixio\App;

$d = test_dir('pdf-annotations');
$w = "$d/data"; mkdir($w, 0700);
$keep = [];
foreach (['TALIXIO_DATA_DIR' => $w, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_INSTANCE' => ''] as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$web('/api/login', ['password' => 'a-long-password-123']);
$port = (new \ReflectionFunction($web))->getStaticVariables()['port'];
$upload = function (string $name, string $bytes, string $folder = '/Docs', bool $replace = false) use ($d, $w, $port): int {
    $tmp = "$d/up-" . bin2hex(random_bytes(3)); file_put_contents($tmp, $bytes);
    $ch = curl_init("http://127.0.0.1:$port/api/files");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => "$w/ck-a", CURLOPT_COOKIEJAR => "$w/ck-a", CURLOPT_HTTPHEADER => ['X-Talixio: 1', 'X-Forwarded-For: 203.0.113.7'],
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => ['file' => new \CURLFile($tmp, 'application/pdf', $name), 'folder' => $folder] + ($replace ? ['replace' => '1'] : [])]);
    $r = json_decode((string)curl_exec($ch), true);
    return (int)($r['file']['id'] ?? 0);
};
$pdf = fn(string $title) => "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\n% $title\ntrailer<</Root 1 0 R>>\n%%EOF\n";

$id = $upload('Contract.pdf', $pdf('first'));
check('pdf annotations: a PDF uploaded', $id > 0);
$base = "/api/files/$id/annotations";
$r = $web($base);
check('pdf annotations: none at first, the content named by its hash', $r['_code'] === 200 && ($r['items'] ?? null) === [] && preg_match('/^[0-9a-f]{40}$/', (string)($r['hash'] ?? '')) && ($r['older'] ?? null) === 0, $r['_raw']);

// a highlight with its first comment
$r = $web($base, ['type' => 'highlight', 'page' => 1, 'color' => 'green', 'quote' => 'the price is fixed', 'comment' => 'Check this clause.',
    'data' => ['rects' => [[0.1, 0.2, 0.5, 0.03], [-0.5, 0.25, 2, 0.03]]]]);
$h = $r['item'] ?? [];
check('pdf annotations: a highlight is added with its quote and its first comment', $r['_code'] === 200 && ($h['type'] ?? '') === 'highlight' && ($h['page'] ?? 0) === 1
    && ($h['color'] ?? '') === 'green' && ($h['quote'] ?? '') === 'the price is fixed' && count($h['comments'] ?? []) === 1 && ($h['comments'][0]['body'] ?? '') === 'Check this clause.'
    && ($h['comments'][0]['author'] ?? '') === 'you', $r['_raw']);
check('pdf annotations: coordinates are kept inside the page (0 to 1)', ($h['data']['rects'][1] ?? null) === [0, 0.25, 1, 0.03], json_encode($h['data'] ?? null));

// a note and a drawing
$r = $web($base, ['type' => 'note', 'page' => 1, 'data' => ['x' => 0.8, 'y' => 0.1], 'comment' => 'Ask the lawyer', 'color' => 'purple-ish']);
$n = $r['item'] ?? [];
check('pdf annotations: a note is added at its place; an unknown colour becomes yellow', ($n['type'] ?? '') === 'note' && ($n['data'] ?? null) == ['x' => 0.8, 'y' => 0.1]
    && ($n['color'] ?? '') === 'yellow' && ($n['comments'][0]['body'] ?? '') === 'Ask the lawyer', $r['_raw']);
$r = $web($base, ['type' => 'ink', 'page' => 1, 'color' => 'red', 'data' => ['width' => 2, 'paths' => [[[0.1, 0.1], [0.2, 0.15], [0.3, 0.1]]]]]);
$k = $r['item'] ?? [];
check('pdf annotations: a drawing is added with its strokes', ($k['type'] ?? '') === 'ink' && count($k['data']['paths'][0] ?? []) === 3 && ($k['comments'] ?? null) === [], $r['_raw']);

// what is refused
foreach ([
    'an unknown type' => ['type' => 'stamp', 'page' => 1, 'data' => []],
    'page 0' => ['type' => 'note', 'page' => 0, 'data' => ['x' => 0.1, 'y' => 0.1]],
    'a highlight with no rectangle' => ['type' => 'highlight', 'page' => 1, 'data' => ['rects' => []]],
    'too many rectangles' => ['type' => 'highlight', 'page' => 1, 'data' => ['rects' => array_fill(0, 501, [0.1, 0.1, 0.1, 0.1])]],
    'a drawing with no stroke' => ['type' => 'ink', 'page' => 1, 'data' => ['paths' => []]],
    'a comment too long' => ['type' => 'note', 'page' => 1, 'data' => ['x' => 0.1, 'y' => 0.1], 'comment' => str_repeat('a', 10001)],
] as $what => $body) {
    $r = $web($base, $body);
    check("pdf annotations: $what is refused", $r['_code'] === 400 && !empty($r['error']), $r['_raw']);
}

// the thread, the colour, resolved, deleted
$r = $web("$base/{$h['id']}/comments", ['body' => 'Done, it is fixed for three years.']);
$c2 = $r['item']['comments'][1] ?? [];
check('pdf annotations: a reply joins the thread', count($r['item']['comments'] ?? []) === 2 && ($c2['body'] ?? '') === 'Done, it is fixed for three years.', $r['_raw']);
// 1.104.0: a comment can be edited (marked edited), not emptied, and only through its own annotation
$r = $web("$base/{$h['id']}/comments/{$c2['id']}", ['body' => "Done, fixed for three years.\nSigned."]);
$e2 = $r['item']['comments'][1] ?? [];
check('pdf annotations: a comment edited keeps its place, marked edited', ($e2['id'] ?? 0) === $c2['id'] && ($e2['body'] ?? '') === "Done, fixed for three years.\nSigned." && !empty($e2['edited']) && empty($r['item']['comments'][0]['edited']), $r['_raw']);
$r = $web("$base/{$h['id']}/comments/{$c2['id']}", ['body' => ' ']);
check('pdf annotations: an edit that empties the comment is refused', $r['_code'] === 400, $r['_raw']);
$r = $web("$base/{$n['id']}/comments/{$c2['id']}", ['body' => 'Hijacked']);
check('pdf annotations: a comment is edited only through its own annotation', $r['_code'] === 404 && ($web($base)['items'][0]['comments'][1]['body'] ?? '') === "Done, fixed for three years.\nSigned.", $r['_raw']);
$r = $web("$base/{$h['id']}/comments/999999", ['body' => 'Nobody']);
check('pdf annotations: a comment that does not exist gives 404', $r['_code'] === 404, $r['_raw']);
$r = $web("$base/{$h['id']}/comments", ['body' => '   ']);
check('pdf annotations: an empty reply is refused', $r['_code'] === 400, $r['_raw']);
$r = $web("$base/{$h['id']}/comments/{$c2['id']}/delete", []);
check('pdf annotations: a reply deleted', count($r['item']['comments'] ?? []) === 1, $r['_raw']);
$r = $web("$base/{$h['id']}", ['color' => 'blue', 'resolved' => true]);
check('pdf annotations: colour changed and marked resolved', ($r['item']['color'] ?? '') === 'blue' && !empty($r['item']['resolved']), $r['_raw']);
$r = $web("$base/{$h['id']}", ['resolved' => false]);
check('pdf annotations: and open again', array_key_exists('resolved', $r['item'] ?? []) && $r['item']['resolved'] === null, $r['_raw']);
$r = $web("$base/{$k['id']}/delete", []);
$r = $web($base);
check('pdf annotations: a drawing deleted; the list is by page, oldest first', array_column($r['items'] ?? [], 'id') === [$h['id'], $n['id']], $r['_raw']);
$r = $web("/api/files/$id/annotations/999999", ['color' => 'red']);
check('pdf annotations: an annotation that does not exist gives 404', $r['_code'] === 404, $r['_raw']);

// another file's annotation cannot be reached through this one
$other = $upload('Other.pdf', $pdf('other'));
$r = $web("/api/files/$other/annotations/{$h['id']}", ['color' => 'red']);
check('pdf annotations: an annotation is reached only through its own file', $r['_code'] === 404, $r['_raw']);

// only PDFs
$md = (int)($web('/api/library/note', ['folder' => '/Docs', 'name' => 'Plain.md', 'content' => "# Plain\n"])['file']['id'] ?? 0);
$r = $web("/api/files/$md/annotations", ['type' => 'note', 'page' => 1, 'data' => ['x' => 0.1, 'y' => 0.1]]);
check('pdf annotations: a file that is not a PDF takes none', $r['_code'] === 400, $r['_raw']);

// versions: a new content starts bare, the old annotations come back with the old content
$hash1 = $web($base)['hash'] ?? '';
$same = $upload('Contract.pdf', $pdf('second'), '/Docs', true);
$r = $web($base);
check('pdf annotations: the PDF replaced (same file), its new content has no annotation', $same === $id && ($r['items'] ?? null) === [] && ($r['hash'] ?? '') !== $hash1 && ($r['older'] ?? 0) === 2, $r['_raw']);
$web($base, ['type' => 'note', 'page' => 1, 'data' => ['x' => 0.5, 'y' => 0.5], 'comment' => 'On the new version']);
$v = $web("/api/files/$id/versions")['versions'][0]['id'] ?? 0;
$web("/api/files/$id/versions/$v/restore", []);
$r = $web($base);
check('pdf annotations: the earlier version restored, its annotations are back', array_column($r['items'] ?? [], 'id') === [$h['id'], $n['id']] && ($r['hash'] ?? '') === $hash1 && ($r['older'] ?? 0) === 1, $r['_raw']);

// erased for good: the annotations go too
$web("/api/files/$id/delete", []);
$web('/api/library/trash/empty', []);
$app = App::fromEnv();
$left = (int)$app->store->q('SELECT COUNT(*) FROM annotations WHERE file_id = ?', [$id])->fetchColumn()
    + (int)$app->store->q('SELECT COUNT(*) FROM annotation_comments WHERE annotation_id IN (?, ?)', [$h['id'], $n['id']])->fetchColumn();
check('pdf annotations: a file erased for good leaves no annotation nor comment', $left === 0, (string)$left);

// two databases in one process (the PHP suite runs many): the second one gets its tables too, even when the first
// already made them, so forgetting a file there does not fail on a missing table
$app->annotations()->forget(0); // the first database makes its tables in this process
$w2 = "$d/data2"; mkdir($w2, 0700);
putenv("TALIXIO_DATA_DIR=$w2");
$app2 = App::fromEnv();
try { $app2->annotations()->forget(1); $app2->annotations()->move(1, 2); $ok = true; } catch (\Throwable $e) { $ok = $e->getMessage(); }
check('pdf annotations: a second database in the same process gets its own tables', $ok === true, is_string($ok) ? $ok : '');

foreach ($keep as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
