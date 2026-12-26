<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The files table: every query on it is here, and nowhere else (tests/more/file_repository.php). No rule of the library:
 * those are in Library (folders, names, trash) and Files (content, text, versions), which call this.
 *
 * « Live » is a file that is not in the trash; the methods give live files unless they say otherwise.
 */
final class FileRepository
{
    /** The ids of the live files, as a condition for a table that refers to them. */
    public const LIVE = 'SELECT id FROM files WHERE deleted_at IS NULL';
    /** A row without its text (which can be megabytes), for lists. */
    private const BRIEF = 'id, name, folder, mime, kind, size, duration, path, note, created, changed, changed_by';
    public const HAS_TEXT = "status = 'ready' AND text IS NOT NULL AND text != ''";
    /** To read and index: never read, or saved while being typed and left alone since. */
    private const WAITING = "(status = 'pending' OR (stale > 0 AND stale < ?)) AND deleted_at IS NULL";
    /** Origins of what someone else wrote: a person invited, my agent team, a session on its machines (1.290.0). Such a file stays so when it is copied or corrected. */
    private const OUTSIDE = ['guest', 'team', 'session'];
    /** The user's own writing: a note they changed themselves, or a file they uploaded (Files::own). */
    private const OWN = "((note = 1 AND changed_by = 'you' AND origin NOT IN ('guest', 'team', 'session')) OR origin = 'upload')";

    public function __construct(private Store $store) {}

    public static function outside(array $file): bool { return in_array($file['origin'] ?? '', self::OUTSIDE, true); }

    /** The origin a copy of this file keeps. */
    public static function carried(array $file): string { return self::outside($file) ? (string)$file['origin'] : ''; }

    // ---- one file ----

    /** The whole row; one in the trash only with $trashed. */
    public function get(int $id, bool $trashed = false): ?array
    {
        return $this->store->q('SELECT * FROM files WHERE id = ?' . ($trashed ? '' : ' AND deleted_at IS NULL'), [$id])->fetch() ?: null;
    }

    /** The file this one was merged into, when its own row is gone. */
    public function mergedInto(int $id): ?int
    {
        $to = $this->store->q('SELECT file_id FROM file_aliases WHERE id = ? AND id NOT IN (SELECT id FROM files)', [$id])->fetchColumn();
        return $to ? (int)$to : null;
    }

    /** The folder of a file, in the trash or not; null when there is no such file. */
    public function folderOf(int $id): ?string
    {
        $folder = $this->store->q('SELECT folder FROM files WHERE id = ?', [$id])->fetchColumn();
        return $folder === false ? null : (string)$folder;
    }

    /** A document written by others was added (origins « guest », « team » and « session »): from now on names are looked at too (namesGuestFile). */
    public function hasGuestFiles(): void { $this->store->set('guest_files', '1'); }

    /** Whether $text names a document written by someone else, invited or an agent of my team (its name was chosen by them). */
    public function namesGuestFile(string $text): bool
    {
        if ($this->store->get('guest_files', '') === '') return false; // nobody else ever added one: the table is not read
        foreach ($this->store->q("SELECT DISTINCT name FROM files WHERE origin IN ('guest', 'team', 'session')")->fetchAll(\PDO::FETCH_COLUMN) as $n) if (str_contains($text, (string)$n)) return true;
        return false;
    }

    /** A new row. Returns its id. */
    public function add(array $row): int
    {
        $this->store->q('INSERT INTO files(' . implode(', ', self::columns($row)) . ') VALUES(' . self::marks($row) . ')', array_values($row));
        return (int)$this->store->db->lastInsertId();
    }

    /** Change columns of a file: ['name' => …, 'folder' => …]. */
    public function set(int $id, array $row): void
    {
        $this->store->q('UPDATE files SET ' . implode(', ', array_map(fn($c) => "$c = ?", self::columns($row))) . ' WHERE id = ?', [...array_values($row), $id]);
    }

    /** The row goes for good (the file on disk is the caller's). */
    public function delete(int $id): void { $this->store->q('DELETE FROM files WHERE id = ?', [$id]); }

    // ---- several files ----

    /** The live files among these ids, by id. */
    public function brief(array $ids): array
    {
        if (!$ids) return [];
        return array_column($this->store->q('SELECT ' . self::BRIEF . ' FROM files WHERE id IN (' . self::marks($ids) . ') AND deleted_at IS NULL', array_map('intval', array_values($ids)))->fetchAll(), null, 'id');
    }

    /** How many of these files are the user's own writing. */
    public function countOwn(array $ids): int
    {
        return $ids ? (int)$this->store->q('SELECT COUNT(*) FROM files WHERE id IN (' . self::marks($ids) . ') AND ' . self::OWN, array_values($ids))->fetchColumn() : 0;
    }

    /** The files with exactly this name in this folder, the newest first (before 0.28.29 a name could be used twice). */
    public function named(string $folder, string $name, bool $trashed = false): array
    {
        return $this->ids('folder = ? AND name = ?' . ($trashed ? '' : ' AND deleted_at IS NULL') . ' ORDER BY id DESC', [$folder, $name]);
    }

    /** The first file with this name in this folder, whatever its case, other than $except. */
    public function taken(string $folder, string $name, int $except = 0): ?int
    {
        return $this->ids('folder = ? AND name = ? COLLATE NOCASE AND id != ? AND deleted_at IS NULL ORDER BY id LIMIT 1', [$folder, $name, $except])[0] ?? null;
    }

    /** Names used more than once in a folder: a list of whole rows for each, the newest first. */
    public function duplicates(): array
    {
        return array_map(fn($g) => $this->store->q('SELECT * FROM files WHERE folder = ? AND name = ? COLLATE NOCASE AND deleted_at IS NULL ORDER BY created DESC, id DESC', [$g['folder'], $g['n']])->fetchAll(),
            $this->store->q('SELECT folder, name COLLATE NOCASE AS n FROM files WHERE deleted_at IS NULL GROUP BY folder, name COLLATE NOCASE HAVING COUNT(*) > 1')->fetchAll());
    }

    /** What the explorer shows of a folder; $flat: with everything under it, 2000 at most. */
    public function listing(string $folder, bool $flat): array
    {
        [$w, $a] = $flat ? Library::within($folder) : ['folder = ?', [$folder]];
        return $this->store->q("SELECT id, name, mime, kind, size, duration, created, changed, changed_by, folder, status, note, suggestion, LENGTH(text) chars FROM files
            WHERE $w AND deleted_at IS NULL ORDER BY name COLLATE NOCASE" . ($flat ? ' LIMIT 2000' : ''), $a)->fetchAll();
    }

    /** The files of a folder and everything under it, by folder and name. */
    public function below(string $folder, bool $trashed = false, bool $ignoreCase = false): array
    {
        [$w, $a] = Library::within($folder);
        return $this->store->q('SELECT ' . self::BRIEF . " FROM files WHERE $w" . ($trashed ? '' : ' AND deleted_at IS NULL') . ' ORDER BY folder, name' . ($ignoreCase ? ' COLLATE NOCASE' : ''), $a)->fetchAll();
    }

    /** The last changed of those, $limit at most. */
    public function newestBelow(string $folder, int $limit): array
    {
        [$w, $a] = Library::within($folder);
        return $this->store->q('SELECT ' . self::BRIEF . " FROM files WHERE $w AND deleted_at IS NULL ORDER BY COALESCE(changed, created) DESC LIMIT ?", [...$a, $limit])->fetchAll();
    }

    /** @return int[] */
    public function idsBelow(string $folder, bool $trashed = false): array
    {
        [$w, $a] = Library::within($folder);
        return $this->ids($w . ($trashed ? '' : ' AND deleted_at IS NULL'), $a);
    }

    public function anyBelow(string $folder, bool $trashed = false): bool
    {
        [$w, $a] = Library::within($folder);
        return $this->ids($w . ($trashed ? '' : ' AND deleted_at IS NULL') . ' LIMIT 1', $a) !== [];
    }

    /** Move everything under a folder to another (the trash too). */
    public function moveBelow(string $from, string $to): void
    {
        [$w, $a] = Library::within($from);
        $this->store->q("UPDATE files SET folder = ? || substr(folder, ?) WHERE $w", [$to, mb_strlen($from) + 1, ...$a]);
    }

    /** The folders in use: [folder, n (files directly in it), m (its last change)]. */
    public function folders(): array
    {
        return $this->store->q('SELECT folder, COUNT(*) n, MAX(COALESCE(changed, created)) m FROM files WHERE deleted_at IS NULL GROUP BY folder')->fetchAll();
    }

    /** The .zip files, those of the connectors' folders first. */
    public function zips(): array
    {
        return $this->store->q('SELECT ' . self::BRIEF . " FROM files WHERE lower(name) LIKE '%.zip' AND deleted_at IS NULL ORDER BY (folder LIKE '/Connect%') DESC, created DESC LIMIT 200")->fetchAll();
    }

    public function stats(): array
    {
        return $this->store->q("SELECT COUNT(*) n, COALESCE(SUM(size),0) bytes, SUM(status='pending') pending, SUM(status='failed') failed FROM files WHERE deleted_at IS NULL")->fetch();
    }

    // ---- recent changes ----

    /** Changed since $since outside the FAQ, the last first; $mine false: not by the user. */
    public function changedSince(int $since, bool $mine): iterable
    {
        return $this->store->q('SELECT id, name, folder, kind, changed, changed_by, change, seen FROM files WHERE deleted_at IS NULL AND changed >= ? AND folder <> ? AND NOT ' . Library::under('folder')
            . ($mine ? '' : " AND changed_by <> 'you'") . ' ORDER BY changed DESC', [$since, Library::FAQ, ...Library::underArgs(Library::FAQ)]);
    }

    /** Every change made until now counts as seen. */
    public function markAllSeen(int $now): void { $this->store->q('UPDATE files SET seen = ? WHERE seen IS NULL OR seen < changed', [$now]); }

    // ---- the trash ----

    public function trashed(): array
    {
        return $this->store->q('SELECT id, name, folder, kind, size, deleted_at, deleted_with FROM files WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC, folder, name COLLATE NOCASE')->fetchAll();
    }

    /** @return int[] the files deleted with a folder, at that time */
    public function trashedWith(string $folder, int $at): array { return $this->ids('deleted_with = ? AND deleted_at = ?', [$folder, $at]); }

    /** @return int[] */
    public function trashedBefore(int $time): array { return $this->ids('deleted_at IS NOT NULL AND deleted_at <= ?', [$time]); }

    public function trashStats(): array { return $this->store->q('SELECT COUNT(*) n, COALESCE(SUM(size),0) bytes FROM files WHERE deleted_at IS NOT NULL')->fetch(); }

    // ---- reading and indexing ----

    /** Take a file to read it, so that no one else does at the same time. False when it is already taken (or, with $waiting, no longer waiting). */
    public function claim(int $id, bool $waiting = false): bool
    {
        return $this->store->q("UPDATE files SET status = 'processing' WHERE id = ? AND status " . ($waiting ? "= 'pending'" : "!= 'processing'"), [$id])->rowCount() === 1;
    }

    /** @return int[] the files to read, $limit at most; those being typed only when their last save is before $idle */
    public function waiting(int $idle, int $limit): array { return $this->ids(self::WAITING . ' ORDER BY id LIMIT ?', [$idle, $limit]); }

    /** Forget a file's text: it will be read again (unless it is being read now). */
    public function readAgain(int $id): void { $this->store->q("UPDATE files SET status = 'pending', text = NULL WHERE id = ? AND status != 'processing'", [$id]); }

    /** Files left half-read by a restart go back to the queue. */
    public function recoverInterrupted(): void { $this->store->q("UPDATE files SET status = 'pending' WHERE status = 'processing'"); }

    /** @return int[] the documents that have pages (PDF, slides) */
    public function paged(): array { return $this->ids("status = 'ready' AND deleted_at IS NULL AND (kind = 'pdf' OR (kind = 'office' AND name LIKE '%.pptx'))"); }

    /** Every live file that has a text, with it, the newest first. */
    public function texts(): array { return $this->store->q('SELECT id, name, folder, text FROM files WHERE ' . self::HAS_TEXT . ' AND deleted_at IS NULL ORDER BY id DESC')->fetchAll(); }

    /** The files whose content is not under $dir on this server: [id, path]. */
    public function storedOutside(string $dir): array
    {
        return $this->store->q("SELECT id, path FROM files WHERE path != '' AND NOT " . Library::under('path'), Library::underArgs($dir))->fetchAll();
    }

    // ---- filing (Filing) ----

    /** @return int[] files of a folder that were read, and not looked at for filing */
    public function toFile(string $folder, int $limit): array
    {
        return $this->ids("folder = ? AND status = 'ready' AND suggestion IS NULL AND deleted_at IS NULL ORDER BY id LIMIT ?", [$folder, $limit]);
    }

    /** [folder, vector] of the filed documents, but $except and the folders in $skip. */
    public function filedVectors(string $model, int $except, array $skip): array
    {
        return $this->store->q("SELECT f.folder, e.vec FROM files f
            JOIN docs d ON d.id = (SELECT MIN(id) FROM docs WHERE kind IN ('file','transcript') AND ref = f.id)
            JOIN embeddings e ON e.doc_id = d.id AND e.model = ?
            WHERE f.id != ? AND f.deleted_at IS NULL AND f.folder NOT IN (" . self::marks($skip) . ") AND f.folder != '/FAQ' AND substr(f.folder, 1, 5) != '/FAQ/' ORDER BY f.id DESC LIMIT 5000",
            [$model, $except, ...array_values($skip)])->fetchAll(\PDO::FETCH_NUM);
    }

    // ---- pseudonymisation (Pii): pii is 0 for a real text, 1 for a masked one, 2 for a masked one to redo ----

    /** Texts still at $from (or to redo): [id, text, pii]. */
    public function toMask(int $from, int $limit): array
    {
        return $this->store->q("SELECT id, text, pii FROM files WHERE id IN (SELECT id FROM files {$this->store->indexedBy('files_masking')} WHERE pii IN (?, 2) AND " . self::HAS_TEXT . ' ORDER BY id LIMIT ?) ORDER BY id', [$from, $limit])->fetchAll();
    }

    /** [how many texts there are, how many are still at $from or to redo] */
    public function maskProgress(int $from): array
    {
        return array_map('intval', $this->store->q('SELECT COUNT(*), COALESCE(SUM(pii IN (?, 2)), 0) FROM files ' . $this->store->indexedBy('files_masking') . ' WHERE ' . self::HAS_TEXT, [$from])->fetch(\PDO::FETCH_NUM));
    }

    /** Masked texts that hold one of these strings are to redo. Returns how many. */
    public function remaskHolding(string ...$needles): int
    {
        return $this->store->q('UPDATE files SET pii = 2 WHERE pii = 1 AND (' . self::holding($needles) . ')', array_map([self::class, 'like'], $needles))->rowCount();
    }

    public function remask(int $id): void { $this->store->q('UPDATE files SET pii = 2 WHERE id = ? AND pii = 1', [$id]); }
    public function remaskAll(): void { $this->store->q('UPDATE files SET pii = 2 WHERE pii = 1'); }

    public function anyHolding(string $needle): bool { return $this->ids(self::holding([$needle]) . ' LIMIT 1', [self::like($needle)]) !== []; }

    public function countHolding(string $needle): int
    {
        return (int)$this->store->q('SELECT COUNT(*) FROM files WHERE deleted_at IS NULL AND ' . self::holding([$needle]), [self::like($needle)])->fetchColumn();
    }

    /** Masked texts the detection model has not read: [id, text]. */
    public function toDetect(int $limit): array
    {
        return $this->store->q("SELECT id, text FROM files WHERE id IN (SELECT id FROM files {$this->store->indexedBy('files_masking')} WHERE pii = 1 AND pii_deep = 0 AND " . self::HAS_TEXT . ' ORDER BY id LIMIT ?) ORDER BY id', [$limit])->fetchAll();
    }

    /** What the detection model made of a text, unless it changed state meanwhile. */
    public function detected(int $id, string $text): void { $this->store->q('UPDATE files SET text = ?, pii_deep = 1 WHERE id = ? AND pii = 1', [$text, $id]); }
    public function detectAllAgain(): void { $this->store->q('UPDATE files SET pii_deep = 0'); }

    // ---- how the queries are written ----

    /** @return int[] */
    private function ids(string $where, array $args = []): array
    {
        return array_map('intval', $this->store->q("SELECT id FROM files WHERE $where", $args)->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** The column names of a row: they go into the query as they are, so nothing but a name passes. */
    private static function columns(array $row): array
    {
        foreach ($row as $c => $_) if (!is_string($c) || !preg_match('/^[a-z_]+$/', $c)) throw new \InvalidArgumentException("not a column: $c");
        return array_keys($row);
    }

    private static function marks(array $list): string { return implode(',', array_fill(0, count($list), '?')); }
    private static function holding(array $needles): string { return implode(' OR ', array_fill(0, count($needles), "text LIKE ? ESCAPE '\\'")); }
    private static function like(string $needle): string { return '%' . addcslashes($needle, '%_\\') . '%'; }
}
