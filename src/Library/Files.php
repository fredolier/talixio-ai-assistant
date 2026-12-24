<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Files (uploads, attachments, recordings, notes): stored on disk, organised in folders (see Library),
 * text extracted for the model and for search: PDF (OCR for scans), Office/OpenDocument, HTML, email,
 * text, audio (transcribed) and images (described). Extraction runs in the background for library uploads.
 */
final class Files
{
    public function __construct(private App $app) {}

    public static function kind(string $mime, string $name): string
    {
        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            $mime === 'application/pdf' || str_ends_with(strtolower($name), '.pdf') => 'pdf',
            str_starts_with($mime, 'audio/') || str_starts_with($mime, 'video/') || (bool)preg_match('/\.(m4a|mp3|ogg|oga|opus|wav|webm|aac|flac|amr|3gp|mp4|mov)$/i', $name) => 'audio',
            (bool)preg_match('/\.(docx|xlsx|pptx|odt|ods|odp|doc|xls|ppt|rtf|odg|pps|ppsx)$/i', $name) || str_contains($mime, 'officedocument') || str_contains($mime, 'opendocument')
                || in_array($mime, ['application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-powerpoint', 'application/rtf', 'text/rtf'], true) => 'office',
            str_starts_with($mime, 'text/') || in_array($mime, ['application/json', 'application/xml', 'message/rfc822'], true)
                || (bool)preg_match('/\.(md|txt|csv|json|html?|eml|xml|log)$/i', $name) => 'text',
            default => 'other',
        };
    }

    /**
     * The type kept for a new file (audit S8): what its content is. The sender's type is kept only where the content says
     * little (plain text, a zip that is an Office file, unknown bytes), and never when it claims a page, a script or an SVG
     * the content is not.
     */
    public static function storedType(string $declared, string $real): string
    {
        $declared = strtolower(trim(preg_replace('/;.*/', '', $declared))); $real = strtolower($real);
        $generic = in_array($real, ['application/octet-stream', 'text/plain', 'application/zip', 'inode/x-empty', 'application/x-empty', 'application/x-ole-storage', 'application/cdfv2'], true);
        if ($declared === '' || !$generic) return $real ?: ($declared ?: 'application/octet-stream');
        if (preg_match('/html|svg|xml|javascript|ecmascript/', $declared)) return $real;
        return $declared;
    }

    /** Seconds without a save after which a file edited as it is typed is read and indexed again (1.229.0). */
    public const DRAFT_IDLE = 90;

    public const VERSIONS_MAX = 20; // earlier contents kept per file (and each for Library::TRASH_DAYS days)

    /**
     * Store a file (moved from $tmp) in a library folder. Returns its id. A name is never used twice in a folder:
     * with $replace, a file of that name gets the new content (same id and links; what it held becomes a version),
     * otherwise the new file is named "name (2).ext".
     */
    public function save(string $tmp, string $name, string $mime = '', string $folder = '/Inbox', bool $replace = false, string $origin = ''): int
    {
        $folder = Library::normalize($folder);
        Library::guard($folder);
        $c = $this->app->cfg;
        $name = Library::cleanName($name);
        if ($name === '' || $name === '.' || $name === '..') $name = 'file';
        $lib = $this->app->library();
        if (($same = $lib->taken($folder, $name)) !== null) {
            if ($replace) { $this->replace($same, $tmp, $mime, false, $origin); return $same; }
            $name = $lib->freeName($folder, $name);
        }
        $mime = self::storedType($mime, (string)((new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: 'application/octet-stream'));
        $dir = $c->filesDir() . '/' . date('Y/m');
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        $kind = self::kind($mime, $name);
        $rows = $this->app->fileRepository();
        $lib->ensureFolder($folder);
        $id = $rows->add(['name' => $name, 'mime' => $mime, 'kind' => $kind, 'size' => filesize($tmp), 'path' => '', 'created' => time(), 'folder' => $folder,
            'status' => $kind === 'other' ? 'ready' : 'pending', 'origin' => $origin]);
        $path = "$dir/$id" . (preg_match('/\.([A-Za-z0-9]{1,10})$/', $name, $x) ? '.' . strtolower($x[1]) : ''); // the name lives in the database
        if (!@rename($tmp, $path) && !copy($tmp, $path)) throw new \RuntimeException('could not store the file');
        chmod($path, 0640);
        $duration = $kind === 'audio' ? self::duration($path) : null;
        $rows->set($id, ['path' => $path, 'duration' => $duration]);
        $lib->touch($id, 'created');
        return $id;
    }

    /**
     * New content for a file (moved from $tmp): read and indexed again in the background, same id, folder and name.
     * What it held is kept as a version (none when the content is the same). $quiet: a burst of saves (a note being
     * edited) keeps only the content from before the burst.
     */
    /** $draft (1.229.0): saved while being typed. null: not so; true: the first save of an editing session, the content it
     *  replaces is kept as a version; false: the next ones, no version. The text and the index stay as they are, marked
     *  stale, until the editing pauses (reading and indexing at every pause in the typing would cost for nothing). */
    public function replace(int $id, string $tmp, string $mime = '', bool $quiet = false, string $origin = '', ?bool $draft = null): array
    {
        $f = $this->get($id) ?? throw new \InvalidArgumentException("no file $id");
        Library::guard((string)$f['folder']);
        if (FileRepository::outside($f)) $origin = (string)$f['origin']; // written by someone else (invited, or my agent team): correcting a word does not make it yours
        $path = (string)$f['path'];
        if (is_file($path) && filesize($path) === filesize($tmp) && sha1_file($path) === sha1_file($tmp)) { @unlink($tmp); return $f; } // nothing new
        if (is_file($path) && ($draft ?? !($quiet && $this->recentVersion($id)))) $this->keepVersion($f);
        if (!@rename($tmp, $path) && !copy($tmp, $path)) throw new \RuntimeException('could not store the file');
        @chmod($path, 0640);
        clearstatcache(true, $path);
        if ($mime === '' || $mime === 'application/octet-stream') $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: $f['mime'];
        if ($mime === 'application/octet-stream' || $mime === 'text/plain' || $mime === 'application/x-empty') $mime = $f['mime']; // a guess no better than the one kept
        $kind = self::kind($mime, (string)$f['name']);
        if ($draft !== null && $f['status'] === 'ready' && $f['text'] !== null) {
            $this->app->fileRepository()->set($id, ['size' => filesize($path), 'mime' => $mime, 'origin' => $origin, 'stale' => time()]);
            $this->dropPreviews($id);
            $this->app->library()->touch($id, 'changed');
            return $this->get($id);
        }
        $this->app->store->deleteDocs(['file', 'transcript'], $id);
        $this->app->fileRepository()->set($id, ['size' => filesize($path), 'mime' => $mime, 'kind' => $kind, 'text' => null, 'status' => $kind === 'other' ? 'ready' : 'pending',
            'duration' => $kind === 'audio' ? self::duration($path) : null, 'origin' => $origin, 'stale' => 0]); // new content: its origin is the new one's
        $this->dropPreviews($id);
        $this->app->library()->touch($id, 'changed');
        return $this->get($id);
    }

    private function recentVersion(int $id): bool
    {
        return (bool)$this->app->store->q('SELECT 1 FROM file_versions WHERE file_id = ? AND replaced > ?', [$id, time() - 600])->fetch();
    }

    /** The content of $f (or of $from, a file whose rows go away) kept as a version of $f. */
    public function keepVersion(array $f, ?array $from = null): void
    {
        $src = $from ?? $f;
        $path = (string)$src['path'];
        if ($path === '' || !is_file($path)) return;
        $dir = $this->app->cfg->filesDir() . '/versions';
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        $ext = preg_match('/\.([A-Za-z0-9]{1,10})$/', $path, $x) ? '.' . strtolower($x[1]) : '';
        $dest = "$dir/{$f['id']}-" . time() . '-' . bin2hex(random_bytes(4)) . $ext;
        $created = (int)(@filemtime($path) ?: $src['created']);
        if ($from === null ? !copy($path, $dest) : (!@rename($path, $dest) && !copy($path, $dest))) return;
        @chmod($dest, 0640);
        $this->app->store->q('INSERT INTO file_versions(file_id, path, size, mime, created, replaced) VALUES(?,?,?,?,?,?)',
            [(int)$f['id'], $dest, filesize($dest), (string)$src['mime'], $created, time()]);
        $old = $this->app->store->q('SELECT id FROM file_versions WHERE file_id = ? ORDER BY replaced DESC, id DESC LIMIT -1 OFFSET ?', [(int)$f['id'], self::VERSIONS_MAX])->fetchAll();
        foreach ($old as $v) $this->dropVersion((int)$v['id']);
    }

    /** Earlier contents of a file, newest first. */
    public function versions(int $id): array
    {
        return array_map(fn($v) => ['id' => (int)$v['id'], 'size' => (int)$v['size'], 'mime' => $v['mime'], 'created' => (int)$v['created'], 'replaced' => (int)$v['replaced']],
            $this->app->store->q('SELECT * FROM file_versions WHERE file_id = ? ORDER BY replaced DESC, id DESC', [$id])->fetchAll());
    }

    public function version(int $id, int $vid): ?array
    {
        return $this->app->store->q('SELECT * FROM file_versions WHERE id = ? AND file_id = ?', [$vid, $id])->fetch() ?: null;
    }

    /** Back to an earlier content; the current one becomes a version in turn. */
    public function restoreVersion(int $id, int $vid): array
    {
        $v = $this->version($id, $vid) ?? throw new \InvalidArgumentException('This version is no longer kept.');
        if (!is_file($v['path'])) { $this->dropVersion($vid); throw new \InvalidArgumentException('This version is missing on the server.'); }
        $tmp = tempnam(sys_get_temp_dir(), 'ver');
        copy($v['path'], $tmp);
        try { $f = $this->replace($id, $tmp, (string)$v['mime']); }
        finally { if (is_file($tmp)) @unlink($tmp); }
        $this->dropVersion($vid);
        return $f;
    }

    public function dropVersion(int $vid): void
    {
        $v = $this->app->store->q('SELECT path FROM file_versions WHERE id = ?', [$vid])->fetch();
        if (!$v) return;
        if (is_file($v['path'])) @unlink($v['path']);
        $this->app->store->q('DELETE FROM file_versions WHERE id = ?', [$vid]);
    }

    /** Forget versions: of one file, or those replaced before $before. Returns how many. */
    public function purgeVersions(?int $fileId = null, ?int $before = null): int
    {
        $rows = $fileId !== null ? $this->app->store->q('SELECT id FROM file_versions WHERE file_id = ?', [$fileId])->fetchAll()
            : $this->app->store->q('SELECT id FROM file_versions WHERE replaced < ?', [$before ?? PHP_INT_MAX])->fetchAll();
        foreach ($rows as $r) $this->dropVersion((int)$r['id']);
        return count($rows);
    }

    /**
     * Whether all these files are the person's own writing: notes they wrote in the app and last changed, or documents
     * they uploaded from the app (1.72.2). Anything else is written by others for the guard.
     */
    public function own(int ...$ids): bool
    {
        $ids = array_unique($ids);
        return $this->app->fileRepository()->countOwn($ids) === count($ids);
    }

    /** A file; one in the trash only with $trashed (otherwise it is as if it were gone). The id of a file merged into another leads to that one. */
    public function get(int $id, bool $trashed = false): ?array
    {
        $rows = $this->app->fileRepository();
        $f = $rows->get($id, $trashed);
        return $f === null && !$trashed && ($to = $rows->mergedInto($id)) ? $rows->get($to) : $f;
    }

    public static function duration(string $path): ?float
    {
        $out = @shell_exec('ffprobe -v error -show_entries format=duration -of csv=p=0 ' . escapeshellarg($path) . ' 2>/dev/null');
        return is_numeric(trim((string)$out)) ? round((float)$out, 1) : null;
    }

    /** Readable text of a document, transcript or image description (cached; indexed for search once). */
    public function text(int $id): string
    {
        $f = $this->get($id) ?? throw new \RuntimeException("no file $id");
        if ($f['text'] !== null && $f['status'] === 'ready' && !$f['stale']) return $this->app->pii()->restore((string)$f['text']); // stored masked (pseudonymisation): the caller gets the real text
        // claim it, so the worker and a chat request never read (and pay for) the same file twice
        $rows = $this->app->fileRepository();
        if (!$rows->claim($id)) {
            $until = time() + 900;
            while (time() < $until) {
                usleep(500_000);
                $f = $this->get($id);
                if (!$f || $f['status'] !== 'processing') break;
            }
            if ($f && $f['status'] === 'ready') return $this->app->pii()->restore((string)$f['text']);
            if ($f && $f['status'] === 'failed') throw new \RuntimeException((string)$f['text']);
            $rows->set($id, ['status' => 'processing']); // stale claim (crashed reader): take over
        }
        $taint = Privacy::$taint;
        Privacy::raise($this->app->privacy()->folderLevel((string)$f['folder'])); // transcription, image reading: by the rules of its folder
        try {
            $rows->set($id, ['stale' => 0]); // a save made while it is read marks it again
            $text = $this->extract($f);
            if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8, ISO-8859-1');
            [$stored, $masked] = $this->app->pii()->storeText($id, $text); // pseudonymisation: what Talixio keeps of it is masked
            $rows->set($id, ['text' => $stored, 'status' => 'ready', 'pii' => $masked]);
            $this->index($id);
            return $text; // the real text
        } catch (\Throwable $e) {
            $rows->set($id, ['status' => 'failed', 'text' => '(could not read this file: ' . $e->getMessage() . ')']);
            Log::warn("reading file #$id ({$f['kind']}): {$e->getMessage()}");
            throw $e;
        } finally {
            Privacy::$taint = $taint;
        }
    }

    /**
     * 1.221.0: a file whose text is already known (a meeting transcribed as it went): stored like a read text (masked,
     * indexed), unless a reader already took it. True when it was stored.
     */
    public function knownText(int $id, string $text): bool
    {
        $rows = $this->app->fileRepository();
        if (!$rows->claim($id, waiting: true)) return false;
        if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8, ISO-8859-1');
        [$stored, $masked] = $this->app->pii()->storeText($id, $text);
        $rows->set($id, ['text' => $stored, 'status' => 'ready', 'pii' => $masked]);
        $this->index($id);
        return true;
    }

    private function extract(array $f): string
    {
        $path = $f['path']; $name = strtolower($f['name']);
        switch ($f['kind']) {
            case 'pdf':
                $text = trim((string)shell_exec('pdftotext -layout -l 300 ' . escapeshellarg($path) . ' - 2>/dev/null'));
                if (mb_strlen(preg_replace('/\s+/', '', $text)) < 20) $text = $this->ocrPdf($f) ?: '(No text found in this PDF: it seems to be a scan and image reading is off or unavailable.)';
                return $text;
            case 'office':
                if (preg_match('/\.(docx|xlsx|pptx|odt|ods|odp)$/', $name)) return self::officeText($path, $name);
                // older formats (.doc, .xls, .ppt, .rtf...): through LibreOffice's PDF
                if (!self::officeBinary()) throw new \RuntimeException('this older Office format needs LibreOffice: run install.sh --with-office');
                return trim((string)shell_exec('pdftotext -layout -l 300 ' . escapeshellarg($this->officePdf($f)) . ' - 2>/dev/null'));
            case 'audio': return $this->app->transcriber()->transcribe($f, ($f['duration'] ?? 0) > $this->app->cfg->voiceNoteMaxSeconds);
            case 'image': return $this->describeImage($f);
            case 'text':
                $raw = (string)file_get_contents($path, false, null, 0, 5_000_000);
                if (preg_match('/\.html?$/', $name) || str_contains($f['mime'], 'html')) return Http::htmlToText($raw);
                if (str_ends_with($name, '.eml') || $f['mime'] === 'message/rfc822') {
                    $m = Mime::parse($raw); $h = $m['headers'];
                    return 'From: ' . Mime::decodeHeader($h['from'] ?? '') . "\nTo: " . Mime::decodeHeader($h['to'] ?? '') . "\nDate: " . ($h['date'] ?? '')
                        . "\nSubject: " . Mime::decodeHeader($h['subject'] ?? '') . "\n\n" . $m['text'];
                }
                return $raw;
            default: return '';
        }
    }

    /** Text of .docx/.xlsx/.pptx and OpenDocument files (they are zip archives of XML). */
    /** Unpacked, a part of an Office file larger than this is not read: a small file can hold gigabytes. */
    private const PART_MAX = 100_000_000;

    /** A part of an Office file; false when it is not there. */
    public static function part(\ZipArchive $zip, string $name): string|false
    {
        $st = $zip->statName($name);
        if ($st === false) return false;
        if ($st['size'] > self::PART_MAX) throw new \RuntimeException('this Office file is too large to read once unpacked');
        return $zip->getFromName($name);
    }

    public static function officeText(string $path, string $name): string
    {
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('Office files need php-zip: run sudo ./install.sh again (or apt install php-zip)');
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) throw new \RuntimeException('not a valid Office/OpenDocument file');
        $xmlText = fn(string $xml) => trim(html_entity_decode(strip_tags(preg_replace(['#</w:p>|</a:p>|</text:p>|</text:h>|<text:line-break/>#', '#<w:tab/>|</table:table-cell>#'], ["\n", "\t"], $xml)), ENT_QUOTES | ENT_XML1, 'UTF-8'));
        $out = [];
        if (str_ends_with($name, '.docx')) {
            $out[] = $xmlText((string)self::part($zip, 'word/document.xml'));
        } elseif (str_ends_with($name, '.pptx')) {
            for ($i = 1; ($x = self::part($zip, "ppt/slides/slide$i.xml")) !== false; $i++) $out[] = "--- Slide $i\n" . $xmlText($x);
        } elseif (str_ends_with($name, '.xlsx')) {
            $shared = [];
            if (($ss = self::part($zip, 'xl/sharedStrings.xml')) !== false) {
                preg_match_all('#<si>(.*?)</si>#s', $ss, $m);
                foreach ($m[1] as $si) $shared[] = html_entity_decode(strip_tags($si), ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
            for ($i = 1; ($x = self::part($zip, "xl/worksheets/sheet$i.xml")) !== false && $i <= 30; $i++) {
                $rows = [];
                preg_match_all('#<row[^>]*>(.*?)</row>#s', $x, $rm);
                foreach (array_slice($rm[1], 0, 5000) as $row) {
                    preg_match_all('#<c ([^>]*)>(?:<f>.*?</f>)?(?:<v>(.*?)</v>|<is>(.*?)</is>)?</c>#s', $row, $cm, PREG_SET_ORDER);
                    $cells = array_map(fn($c) => str_contains($c[1], 't="s"') ? ($shared[(int)($c[2] ?? 0)] ?? '') : html_entity_decode(strip_tags($c[3] ?? $c[2] ?? ''), ENT_QUOTES | ENT_XML1, 'UTF-8'), $cm);
                    if (array_filter($cells, 'strlen')) $rows[] = implode("\t", $cells);
                }
                $out[] = "--- Sheet $i\n" . implode("\n", $rows);
            }
        } else { // OpenDocument
            $out[] = $xmlText((string)self::part($zip, 'content.xml'));
        }
        $zip->close();
        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n\n", $out)));
    }

    /** One short vision call when allowed and affordable (the vision binding's model, else the fast tier); null otherwise. */
    private function vision(array $parts, string $instruction): ?string
    {
        if (!$this->app->cfg->visionIndex || $this->app->cfg->provider === 'echo' || $this->app->budget()->status()['state'] !== 'ok') return null;
        [$c, $tier] = $this->app->tierFor('vision');
        $p = $this->app->privacy();
        if ($p->modelBlocked($p->effective(), $c) !== null) return null; // the image stays unread rather than go to a model its level forbids (1.41.2)
        $wasCfg = Privacy::$modelCfg; Privacy::$modelCfg = $c;
        try {
            $text = $this->app->provider($tier, $c)->complete($instruction, '', [['role' => 'user', 'content' => $parts]], $this->app->tools->only('none'),
                function (array $u) use ($tier, $c) { $this->app->store->addUsage($u, $this->app->pricingFor($c)->cost($u), 'indexing', $tier->name, null, $c->account); });
        } catch (Abort $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warn("image reading: {$e->getMessage()}");
            return null;
        } finally { Privacy::$modelCfg = $wasCfg; }
        return trim($text) ?: null;
    }

    private function describeImage(array $f): string
    {
        $d = $this->vision([['type' => 'text', 'text' => 'Describe this image for a search index.'], $this->imagePart((int)$f['id'])],
            'You index images for a personal knowledge base. Transcribe all readable text exactly (documents, receipts, whiteboards, screenshots), '
            . 'then describe what the image shows in 2-4 factual sentences (objects, people, places, dates, amounts). No commentary.');
        return $d !== null ? "Image description:\n$d" : '';
    }

    /** Scanned PDF: render the first pages and read them with the model. */
    private function ocrPdf(array $f): string
    {
        if (!$this->app->cfg->visionIndex || trim((string)shell_exec('command -v pdftoppm 2>/dev/null')) === '') return '';
        $tmp = sys_get_temp_dir() . '/talixio-ocr-' . bin2hex(random_bytes(4));
        mkdir($tmp);
        try {
            exec('pdftoppm -r 110 -l 15 -jpeg ' . escapeshellarg($f['path']) . ' ' . escapeshellarg("$tmp/p"));
            $pages = glob("$tmp/p*.jpg") ?: [];
            sort($pages, SORT_NATURAL);
            $out = [];
            foreach ($pages as $i => $pg) {
                $t = $this->vision([['type' => 'text', 'text' => 'Transcribe this page.'], ['type' => 'image', 'mime' => 'image/jpeg', 'data' => base64_encode((string)file_get_contents($pg))]],
                    'You transcribe scanned document pages exactly, keeping the reading order and line breaks. Output only the text of the page.');
                if ($t === null) break;
                $out[] = $t;
            }
            return implode("\f", $out); // form feeds separate pages, like pdftotext
        } finally {
            exec('rm -rf ' . escapeshellarg($tmp));
        }
    }

    /** (Re)build the search index entries for a file, labelled with its library path. */
    public function index(int $id): void
    {
        $f = $this->get($id);
        if (!$f) return;
        $this->app->store->deleteDocs(['file', 'transcript'], $id);
        $text = (string)$f['text'];
        if (trim($text) === '' || str_starts_with($text, '(could not read') || str_starts_with($text, '(No text found')) return;
        $text = mb_substr($text, 0, 800000);
        $pages = self::pages($text);
        if ($pages) $this->app->store->addPagedDoc('file', $id, Library::label($f), $pages, (int)$f['created']); // passages know their page (citations)
        else $this->app->store->addDoc($f['kind'] === 'audio' ? 'transcript' : 'file', $id, Library::label($f), $text, (int)$f['created']);
        if ($f['kind'] === 'office' && self::officeBinary() && App::$inWorker === false && PHP_SAPI === 'cli') { // background indexer: prepare the page view
            try { $this->officePdf($f); } catch (\Throwable $e) { Log::warn("office preview #$id: {$e->getMessage()}"); }
        }
    }

    /** Pages of a PDF's text (form feeds) or a presentation's slides; null when the text has no pages. */
    public static function pages(string $text): ?array
    {
        if (str_contains($text, "\f")) return explode("\f", rtrim($text, "\f"));
        if (preg_match('/^--- Slide 1\n/', $text)) return array_values(array_filter(preg_split('/^--- Slide \d+\n/m', $text), fn($p) => $p !== ''));
        return null;
    }

    /** The text with visible page marks, for reading with file_read. */
    public static function withPageMarks(string $text): string
    {
        $pages = str_contains($text, "\f") ? explode("\f", rtrim($text, "\f")) : null;
        if (!$pages) return $text;
        return implode("\n\n", array_map(fn($p, $i) => '[page ' . ($i + 1) . "]\n" . trim($p), $pages, array_keys($pages)));
    }

    // ---- LibreOffice: faithful pages for Office files (install.sh --with-office) ----

    public static function officeBinary(): ?string
    {
        static $bin = false;
        if ($bin === false) {
            $bin = null;
            foreach (['/usr/bin/soffice', '/usr/local/bin/soffice', '/usr/lib/libreoffice/program/soffice', '/opt/libreoffice/program/soffice'] as $b) if (is_executable($b)) { $bin = $b; break; }
        }
        return $bin;
    }

    /** The file converted to PDF by LibreOffice (cached with the previews). */
    public function officePdf(array $f): string
    {
        $out = substr($this->previewPath($f, 'pdf'), 0, -4) . '.pdf';
        if (is_file($out)) return $out;
        $bin = self::officeBinary() ?? throw new \RuntimeException('LibreOffice is not installed (install.sh --with-office)');
        $tmp = sys_get_temp_dir() . '/talixio-lo-' . bin2hex(random_bytes(6));
        mkdir("$tmp/out", 0700, true); mkdir("$tmp/profile/user", 0700, true);
        // a document's links to other files or addresses are not followed: they would put them in the PDF
        file_put_contents("$tmp/profile/user/registrymodifications.xcu", '<?xml version="1.0" encoding="UTF-8"?><oor:items xmlns:oor="http://openoffice.org/2001/registry" xmlns:xs="http://www.w3.org/2001/XMLSchema">'
            . '<item oor:path="/org.openoffice.Office.Common/Security/Scripting"><prop oor:name="BlockUntrustedRefererLinks" oor:op="fuse"><value>true</value></prop></item></oor:items>');
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) ?: 'docx';
        copy($f['path'], "$tmp/in.$ext"); // a plain name: LibreOffice names its output after the input
        // its own profile each time: two conversions at once must not share one
        $cmd = 'HOME=' . escapeshellarg($tmp) . ' timeout 180 ' . escapeshellarg($bin) . ' --headless --norestore --nolockcheck -env:UserInstallation=file://' . $tmp . '/profile'
            . ' --convert-to pdf --outdir ' . escapeshellarg("$tmp/out") . ' ' . escapeshellarg("$tmp/in.$ext") . ' 2>&1';
        $log = (string)shell_exec($cmd);
        $ok = is_file("$tmp/out/in.pdf") && rename("$tmp/out/in.pdf", $out);
        exec('rm -rf ' . escapeshellarg($tmp));
        if (!$ok) throw new \RuntimeException('LibreOffice could not convert this file: ' . mb_substr(trim($log), -300));
        return $out;
    }

    /** The PDF whose pages are shown: the file itself, or an Office file's PDF when LibreOffice is installed. */
    public function pagesSource(array $f): ?string
    {
        if ($f['kind'] === 'pdf') return $f['path'];
        if ($f['kind'] === 'office' && self::officeBinary()) return $this->officePdf($f);
        return null;
    }

    /** @var resource|null background `talixio index` process started by the worker */
    private static $indexer = null;

    /** Worker: start one background indexer when files wait (transcription and OCR can take minutes). */
    public function startIndexer(): void
    {
        if (self::$indexer !== null) {
            if (proc_get_status(self::$indexer)['running']) return;
            proc_close(self::$indexer);
            self::$indexer = null;
        }
        $work = $this->app->fileRepository()->waiting(time() - self::DRAFT_IDLE, 1)
            || ($this->app->cfg->autoFile !== 'off' && (new Filing($this->app))->pending());
        if (!$work) return;
        $p = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/bin/talixio', 'index'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', 'php://stderr', 'w'], 2 => ['file', 'php://stderr', 'w']], $pipes);
        if (is_resource($p)) self::$indexer = $p;
    }

    /** 1.229.0: the editing of a file ends (its window closes): its text and its index catch up with what was typed. */
    public function settle(int $id): void
    {
        $f = $this->get($id);
        if (!$f || !$f['stale']) return;
        try { $this->text($id); } catch (\Throwable $e) { Log::warn("indexing file $id: {$e->getMessage()}"); }
    }

    /** Files left half-read by a restart go back to the queue. */
    public function recoverInterrupted(): void { $this->app->fileRepository()->recoverInterrupted(); }

    /** Read and index waiting files (runs in the `talixio index` process; time-boxed). */
    public function processPending(float $seconds = 20): int
    {
        $n = 0; $until = microtime(true) + $seconds;
        foreach ($this->app->fileRepository()->waiting(time() - self::DRAFT_IDLE, 20) as $id) {
            if (microtime(true) > $until) break;
            try { $this->text($id); } catch (\Throwable $e) { Log::warn("indexing file $id: {$e->getMessage()}"); }
            $n++;
        }
        if ($this->app->cfg->autoFile !== 'off') { // then: where should the new ones go?
            $filing = new Filing($this->app);
            foreach ($filing->pending() as $id) {
                if (microtime(true) > $until) break;
                try { $filing->suggest($id); } catch (\Throwable $e) { Log::warn("filing #$id: {$e->getMessage()}"); }
            }
        }
        return $n;
    }

    /** Image as base64, downscaled if large (providers limit image size). */
    public function imagePart(int $id): array
    {
        $f = $this->get($id) ?? throw new \RuntimeException("no file $id");
        $data = (string)file_get_contents($f['path']);
        $mime = in_array($f['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true) ? $f['mime'] : 'image/jpeg';
        $info = @getimagesizefromstring($data);
        if (function_exists('imagecreatefromstring') && ($info === false || max($info[0], $info[1]) > 1600 || strlen($data) > 3_500_000 || $mime !== $f['mime'])) {
            $img = @imagecreatefromstring($data);
            if ($img) {
                $w = imagesx($img); $h = imagesy($img); $scale = min(1, 1600 / max($w, $h));
                $dst = imagescale($img, max(1, (int)($w * $scale)), max(1, (int)($h * $scale)));
                ob_start(); imagejpeg($dst, null, 85); $data = (string)ob_get_clean();
                $mime = 'image/jpeg';
            }
        }
        return ['type' => 'image', 'mime' => $mime, 'data' => base64_encode($data)];
    }

    /** A picture as it goes inside a document (a page, a Word or PDF file): 1600 px at most, turned the right way up. Null when it is not one. */
    public function picture(int $id): ?array
    {
        $f = $this->get($id);
        if (!$f || $f['kind'] !== 'image' || !is_file($f['path']) || (int)$f['size'] > 40_000_000) return null;
        $info = @getimagesize($f['path']);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > 60_000_000) return null;
        $out = $this->previewPath($f, 'doc');
        if (!is_file($out)) {
            $data = (string)file_get_contents($f['path']);
            $small = max($info[0], $info[1]) <= 1600 && strlen($data) <= 1_500_000;
            if ($small && $info[2] === IMAGETYPE_PNG || !function_exists('imagecreatefromstring')) copy($f['path'], $out);
            else { // written again: a photo's hidden data (where it was taken) does not travel with the document
                $img = @imagecreatefromstring($data);
                if (!$img) return null;
                $turn = $info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? (int)((@exif_read_data($f['path']) ?: [])['Orientation'] ?? 1) : 1;
                if ($deg = [3 => 180, 6 => 270, 8 => 90][$turn] ?? 0) $img = imagerotate($img, $deg, 0);
                $w = imagesx($img); $h = imagesy($img); $scale = min(1, 1600 / max($w, $h));
                if ($scale < 1) $img = imagescale($img, max(1, (int)($w * $scale)), max(1, (int)($h * $scale)));
                if ($info[2] === IMAGETYPE_JPEG) imagejpeg($img, $out, 85); else { imagepalettetotruecolor($img); imagesavealpha($img, true); imagepng($img, $out); }
            }
        }
        $done = @getimagesize($out);
        return $done ? ['path' => $out, 'mime' => $done['mime'], 'width' => $done[0], 'height' => $done[1]] : null;
    }

    // ---- previews (cached in data/previews; rebuilt when the file changes) ----

    private function previewPath(array $f, string $what): string
    {
        $dir = $this->app->cfg->dataDir . '/previews';
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        return "$dir/{$f['id']}-$what-" . substr(md5($f['size'] . '|' . @filemtime($f['path'])), 0, 8) . '.jpg';
    }

    /** Where a file made from this one is kept (with its previews, and dropped with them); $of: what it was made from. */
    public function madePath(int $id, string $of, string $ext): string
    {
        $dir = $this->app->cfg->dataDir . '/previews';
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        return "$dir/$id-made-" . substr(sha1($of), 0, 16) . ".$ext";
    }

    public function dropPreviews(int $id): void
    {
        foreach (glob($this->app->cfg->dataDir . "/previews/$id-*") ?: [] as $p) @unlink($p);
    }

    /** Small JPEG for lists (images and the first page of PDFs); null when there is none. */
    public function thumb(int $id): ?string
    {
        $f = $this->get($id);
        if (!$f || !is_file($f['path'])) return null;
        $out = $this->previewPath($f, 'thumb');
        if (is_file($out)) return $out;
        $src = null;
        if ($f['kind'] === 'image') $src = (string)file_get_contents($f['path']);
        elseif ($f['kind'] === 'pdf' || ($f['kind'] === 'office' && self::officeBinary())) {
            try { $src = (string)file_get_contents($this->pdfPage($id, 1)); } catch (\Throwable) { $src = null; }
        }
        if ($src === null || !function_exists('imagecreatefromstring') || !($img = @imagecreatefromstring($src))) return null;
        $w = imagesx($img); $h = imagesy($img); $scale = min(1, 160 / max($w, $h));
        $t = imagescale($img, max(1, (int)($w * $scale)), max(1, (int)($h * $scale)));
        imagejpeg($t, $out, 80);
        return $out;
    }

    public function pdfPageCount(int $id): int
    {
        $f = $this->get($id);
        if (!$f || !in_array($f['kind'], ['pdf', 'office'], true)) return 0;
        try { $src = $this->pagesSource($f); } catch (\Throwable $e) { Log::warn("pages #$id: {$e->getMessage()}"); return 0; }
        if ($src === null) return 0;
        return self::pdfPages($src);
    }

    /** The number of pages of a PDF on disk, 0 when pdfinfo cannot read it. */
    public static function pdfPages(string $path): int
    {
        preg_match('/^Pages:\s+(\d+)/m', (string)shell_exec('pdfinfo ' . escapeshellarg($path) . ' 2>/dev/null'), $m);
        return (int)($m[1] ?? 0);
    }

    /** One PDF page as a JPEG (works on every device, unlike embedded PDF viewers). */
    public function pdfPage(int $id, int $page): string
    {
        $f = $this->get($id);
        $src = $f ? $this->pagesSource($f) : null;
        if ($src === null) throw new \InvalidArgumentException('no pages for this file');
        $page = max(1, $page);
        $out = $this->previewPath($f, "p$page");
        if (!is_file($out)) {
            $base = substr($out, 0, -4);
            exec('pdftoppm -jpeg -jpegopt quality=80 -r 110 -singlefile -f ' . $page . ' -l ' . $page . ' ' . escapeshellarg($src) . ' ' . escapeshellarg($base) . ' 2>/dev/null', $o, $code);
            if ($code !== 0 || !is_file($out)) throw new \RuntimeException('could not render this page');
        }
        return $out;
    }

    /** Zip of a folder and its subfolders, keeping the tree; $only: just these file ids (a shared link's). Returns a temporary file path. */
    public function zipFolder(string $folder, ?array $only = null, ?array $paths = null): string
    {
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('Downloading folders needs php-zip: run sudo ./install.sh again');
        $folder = Library::normalize($folder);
        $rows = $this->app->fileRepository()->below($folder);
        if ($paths !== null) { // a selection of folders (and of files): their content, whole
            $paths = array_map([Library::class, 'normalize'], $paths);
            $rows = array_values(array_filter($rows, function ($r) use ($only, $paths) {
                if ($only !== null && in_array((int)$r['id'], $only, true)) return true;
                foreach ($paths as $p) if ($r['folder'] === $p || str_starts_with($r['folder'], rtrim($p, '/') . '/')) return true;
                return false;
            }));
        } elseif ($only !== null) $rows = array_values(array_filter($rows, fn($r) => in_array((int)$r['id'], $only, true)));
        if (array_sum(array_column($rows, 'size')) > 4_000_000_000) throw new \InvalidArgumentException('This folder is too large to download at once (over 4 GB): download its subfolders.');
        $tmp = tempnam(sys_get_temp_dir(), 'talixio-zip');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::OVERWRITE);
        $used = [];
        foreach ($rows as $r) {
            if (!is_file($r['path'])) continue;
            $rel = ltrim(substr($r['folder'], strlen(rtrim($folder, '/'))) . '/', '/') . $r['name'];
            if (isset($used[mb_strtolower($rel)])) $rel = preg_replace('/(\.[^.\/]+)?$/', " ({$r['id']})$1", $rel, 1);
            $used[mb_strtolower($rel)] = true;
            $zip->addFile($r['path'], $rel);
            if (preg_match('/\.(jpe?g|png|gif|webp|zip|docx|xlsx|pptx|mp3|m4a|mp4|mov|ogg|opus|webm)$/i', $r['name'])) $zip->setCompressionName($rel, \ZipArchive::CM_STORE);
        }
        if (!$rows) $zip->addEmptyDir(basename($folder) ?: 'Library');
        $zip->close();
        return $tmp;
    }

    /** Content parts for a message with attachments. */
    public function parts(string $text, array $ids): array
    {
        $parts = $text !== '' ? [['type' => 'text', 'text' => $text]] : [];
        foreach ($ids as $id) {
            $f = $this->get((int)$id);
            if (!$f) continue;
            if ($f['kind'] === 'image') { $parts[] = ['type' => 'text', 'text' => "[Attached image #{$f['id']}: {$f['name']}]"]; $parts[] = $this->imagePart((int)$id); continue; }
            $body = in_array($f['kind'], ['pdf', 'text', 'audio', 'office'], true) ? $this->text((int)$id) : '(binary file, cannot be read)';
            $label = $f['kind'] === 'audio' ? 'Transcript of attached audio' : 'Attached document';
            $parts[] = ['type' => 'text', 'text' => "[$label #{$f['id']}: {$f['name']}]\n" . mb_substr($body, 0, 40000)
                . (mb_strlen($body) > 40000 ? "\n[... truncated; use file_read with id {$f['id']} and offset to read more]" : '')];
        }
        return $parts;
    }

    /** One-line reference kept in the conversation history. */
    public function reference(array $ids, int $editing = 0): string
    {
        $refs = [];
        foreach ($ids as $id) {
            $f = $this->get((int)$id);
            if ($f) $refs[] = "[attached {$f['kind']} #{$f['id']}: {$f['name']}" . ($f['duration'] ? ', ' . gmdate($f['duration'] >= 3600 ? 'G:i:s' : 'i:s', (int)$f['duration']) : '')
                // 1.105.0: asked from the assistant beside the file being edited: a change goes into this file
                . ((int)$f['id'] === $editing ? '; open in the editor beside this chat: to change or fill it, write the result as a new version of this same file (shell_run with version_of ' . $f['id'] . ' changes its copy in /work/in in place; or shell_save with file_id ' . $f['id'] . '), not as a new file, unless a new file is asked for' : '') . ']';
        }
        return implode("\n", $refs);
    }
}
