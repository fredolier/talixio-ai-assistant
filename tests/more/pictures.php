<?php
declare(strict_types=1);
// 1.230.0: the pictures of a Markdown document (Preview::pictures, Files::picture), its notes, and the Word and PDF files made
// from it (Documents::export). What must not happen: a picture reaching someone who may not see it, or a file that asks another server.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Files, Markdown, Preview};

$d = test_dir('pictures');
$envKeys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$envSaved = array_combine($envKeys, array_map(fn($k) => getenv($k), $envKeys));
putenv("TALIXIO_DATA_DIR=$d/app"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv();
$files = $app->files(); $lib = $app->library();
$draw = function (string $ext, int $w, int $h) use ($d): string { $i = imagecreatetruecolor($w, $h); $p = "$d/" . bin2hex(random_bytes(4)) . ".$ext"; $ext === 'jpg' ? imagejpeg($i, $p) : imagepng($i, $p); return $p; };
$put = fn(string $path, string $name, string $folder) => $files->save($path, $name, 'image/' . (str_ends_with($name, 'jpg') ? 'jpeg' : 'png'), $folder, false, 'upload');
$near = $put($draw('png', 300, 200), 'near.png', '/Trips/Images');
$far = $put($draw('png', 300, 200), 'far.png', '/Elsewhere');
$page = fn(string $md, bool $shared = false) => (new Preview($app))->render($files->get((int)$lib->saveNote('/Trips', 'Page ' . bin2hex(random_bytes(3)) . '.md', $md)['id']), $shared);
$imgs = fn(string $html) => substr_count($html, '<img src="data:image/');

// ---- in the page, and for someone with a link ----
check('pictures: a picture of the library is put inside the page, with its size', str_contains($page("![Boat](/files/$near)\n"), 'alt="Boat" width="300" height="200">') && $imgs($page("![Boat](/files/$near)\n")) === 1);
check('pictures: a link for someone outside shows the pictures kept with the document', $imgs($page("![Boat](/files/$near)\n", true)) === 1);
check('pictures: … and not another file of the library that the text names', $imgs($page("![Boat](/files/$far)\n", true)) === 0 && str_contains($page("![Boat](/files/$far)\n", true), '[Boat]') && $imgs($page("![Boat](/files/$far)\n")) === 1);
$app->spaces()->save(['name' => 'Vault', 'folder' => '/Trips/Vault', 'privacy' => 'confidential']);
$vault = $put($draw('png', 300, 200), 'plan.png', '/Trips/Vault');
check('pictures: one of a stricter level stays out, in that folder too', $app->privacy()->folderLevel('/Trips/Vault') === 'confidential' && $imgs($page("![Plan](/files/$vault)\n")) === 0 && $imgs($page("![Plan](/files/$vault)\n", true)) === 0);
$text = $files->save(tap_tmp("not a picture\n"), 'note.png', 'image/png', '/Trips', false, 'upload');
check('pictures: a file that is not one shows its words', $imgs($page("![X](/files/$text) ![Y](/files/424242)\n")) === 0);
check('pictures: elsewhere (a mail), as before: the words alone', !str_contains(Markdown::document("![Boat](/files/$near)"), '<img'));

// ---- made smaller, turned ----
$big = $files->picture($put($draw('jpg', 3000, 1500), 'big.jpg', '/Trips'));
check('pictures: a large photo is made smaller', [$big['width'], $big['height'], $big['mime']] === [1600, 800, 'image/jpeg']);
$raw = (string)file_get_contents($draw('jpg', 400, 200)); // Orientation 6: held upright; the marker also carries a place, as a phone writes it
$tiff = "MM\0*\0\0\0\x08\0\x02" . "\x01\x0e\0\x02\0\0\0\x0c\0\0\0\x26" . "\x01\x12\0\x03\0\0\0\x01\0\x06\0\0" . "\0\0\0\0" . "HOMEADDRESS\0";
$exif = "Exif\0\0$tiff"; $photo = "$d/photo.jpg"; file_put_contents($photo, substr($raw, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($raw, 2));
$told = str_contains((string)file_get_contents($photo), 'HOMEADDRESS');
$up = $files->picture($put($photo, 'photo.jpg', '/Trips'));
if (function_exists('exif_read_data')) check('pictures: a photo held upright stays upright', [$up['width'], $up['height']] === [200, 400], json_encode($up));
check('pictures: what a phone hides in a photo does not travel with it', $told && !str_contains((string)file_get_contents($up['path']), 'HOMEADDRESS'));

// ---- the notes at the foot ----
$h = Markdown::document("One[^b], two[^1], again[^b], none[^x].\n\n[^1]: First.\n[^b]: See **this**.\n    More.\n\n```\n[^1]: in a code\n```\n[^z]: Never cited.\n");
check('notes: numbered as they are cited, at the end', str_contains($h, 'One<sup class="fn"><a href="#fn-1" target="_self">1</a></sup>, two<sup class="fn"><a href="#fn-2"') && str_contains($h, 'none[^x]')
    && preg_match('#<li id="fn-1"><p>See <strong>this</strong>\.\s+More\.</p></li><li id="fn-2"><p>First\.</p></li><li id="fn-3"><p>Never cited\.</p></li></ol></section>$#', $h), $h);
check('notes: a block of code keeps its text', str_contains($h, '<code>[^1]: in a code</code>'));
check('notes: a document without them is as before', Markdown::document("A [^1] b.\n") === '<p>A [^1] b.</p>');

// ---- Word and PDF ----
if (Files::officeBinary() === null) echo "ok   pictures: exports skipped, LibreOffice is not installed\n";
else {
    $note = $files->get((int)$lib->saveNote('/Trips', 'Report.md', "---\nowner: me\n---\n# Report\n\n![Boat](/files/$near)\n\n![Spy](https://pictures.invalid/x.png)\n\n![Plan](/files/$vault)\n\n==Seen==, once[^1].\n\n> [!TIP]\n> Take a map.\n\n- [x] Packed\n\n[^1]: The note.\n")['id']);
    $zip = function (string $path): array { $z = new ZipArchive(); $z->open($path); $o = []; for ($i = 0; $i < $z->numFiles; $i++) $o[$z->getNameIndex($i)] = $z->getFromIndex($i); return $o; };
    $docx = $app->documents()->export($note, 'docx'); $w = $zip($docx); $media = count(preg_grep('#^word/media/#', array_keys($w)));
    check('export: Word gets the picture of the library, and only it', $media === 1, implode(' ', array_keys($w)));
    check('export: nothing in it is fetched from another server when it is opened', !preg_match('#relationships/image"[^>]*TargetMode="External"#', $w['word/_rels/document.xml.rels']) && !str_contains($w['word/_rels/document.xml.rels'], 'file://'), $w['word/_rels/document.xml.rels']);
    check('export: the note is a real footnote', str_contains($w['word/footnotes.xml'] ?? '', 'The note.') && str_contains($w['word/document.xml'], 'footnoteReference'));
    $words = html_entity_decode(strip_tags($w['word/document.xml']));
    check('export: the call-out, the ticked box; not the file\'s properties', str_contains($words, 'Take a map.') && str_contains($words, '☒ Packed') && str_contains($words, '[Plan]') && !str_contains($words, 'owner'), $words);
    check('export: asked again, the same file is given', $app->documents()->export($note, 'docx') === $docx);
    $rep = $app->documents()->export($note, 'docx', 'report');
    check('export: the appearance on screen is the file\'s own', $rep !== $docx && str_contains(implode('', $zip($rep)), 'Liberation Serif') && $app->documents()->export($note, 'docx', '"><x') === $docx);
    $pdf = $app->documents()->export($note, 'pdf');
    check('export: PDF', str_starts_with((string)file_get_contents($pdf), '%PDF') && Files::pdfPages($pdf) === 1);
    $lib->saveNote('', '', "# Report\n\nOther.\n", (int)$note['id']);
    check('export: a changed text makes another file, and the earlier one goes', $app->documents()->export($files->get((int)$note['id']), 'docx') !== $docx && !is_file($docx));
    // the assistant's own documents (kb_make_document) go through the same page
    $made = fn(string $content, string $from, ?Closure $may = null) => $zip($files->get($app->documents()->make($content, 'docx', 'Made', '/Trips', $from, $may))['path']);
    $m = $made('<p>Hi</p><img src="https://pictures.invalid/x.png" alt="Spy"><img src=\'file:///etc/hostname\'>', 'html');
    check('export: a page written in HTML keeps no outside picture either', !str_contains(implode('', preg_grep('/pictures\.invalid|file:\/\//', $m)), 'External') && str_contains($m['word/document.xml'], '[Spy]'));
    $has = fn(array $z) => count(preg_grep('#^word/media/#', array_keys($z)));
    check('export: the assistant puts in only the pictures it may read', $has($made("![Boat](/files/$near)", 'markdown', fn($f) => true)) === 1 && $has($made("![Boat](/files/$near)", 'markdown', fn($f) => false)) === 0);
}
$e = null; try { $app->documents()->export($files->get($near), 'pdf'); } catch (InvalidArgumentException $x) { $e = $x; }
check('export: only a Markdown file', $e !== null);

foreach ($envSaved as $k => $v) putenv($v === false ? $k : "$k=$v");
