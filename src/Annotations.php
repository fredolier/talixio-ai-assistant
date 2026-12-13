<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.94.0 (docs/design/explorateur.md, tasks 2.2 and 2.3): annotations on a PDF, kept beside the file and never written
 * into it: a highlight (rectangles over the text, with the words it covers), a note (a point on the page) or a drawing
 * (strokes). Each has a thread of comments. An annotation belongs to the content it was made on (the SHA-1 of the file):
 * when the PDF is replaced, the new content starts bare and the earlier annotations come back if that content is
 * restored. Coordinates are fractions of the page (0 to 1, from its top left corner), so they hold at any zoom.
 */
final class Annotations
{
    public const TYPES = ['highlight', 'note', 'ink'];
    public const COLORS = ['yellow', 'green', 'blue', 'pink', 'red'];
    public const MAX_RECTS = 500;
    public const MAX_PATHS = 200;
    public const MAX_POINTS = 4000; // in all the strokes of a drawing
    public const MAX_COMMENT = 10000;
    public const MAX_QUOTE = 2000;
    public const MAX_PER_FILE = 2000;

    /** The connections whose tables are made (one process can open several databases: the tests do). */
    private static ?\WeakMap $ready = null;

    public function __construct(private App $app) {}

    private function schema(): void
    {
        self::$ready ??= new \WeakMap();
        $db = $this->app->store->db;
        if (isset(self::$ready[$db])) return;
        $this->app->store->db->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS annotations(id INTEGER PRIMARY KEY, file_id INTEGER NOT NULL, hash TEXT NOT NULL, page INTEGER NOT NULL,
                type TEXT NOT NULL, color TEXT NOT NULL, data TEXT NOT NULL, quote TEXT NOT NULL DEFAULT '', created INTEGER NOT NULL,
                changed INTEGER NOT NULL, resolved INTEGER);
            CREATE INDEX IF NOT EXISTS annotations_file ON annotations(file_id, hash);
            CREATE TABLE IF NOT EXISTS annotation_comments(id INTEGER PRIMARY KEY, annotation_id INTEGER NOT NULL, author TEXT NOT NULL,
                body TEXT NOT NULL, created INTEGER NOT NULL);
            CREATE INDEX IF NOT EXISTS annotation_comments_a ON annotation_comments(annotation_id);
            SQL);
        // 1.104.0: when a comment was last edited (null: never)
        if (!in_array('edited', array_column($db->query('PRAGMA table_info(annotation_comments)')->fetchAll(), 'name'), true))
            $db->exec('ALTER TABLE annotation_comments ADD COLUMN edited INTEGER');
        self::$ready[$db] = true;
    }

    /** The PDF $id (not in the trash), or an error the router turns into 404 / 400. */
    private function pdf(int $id, bool $write = false): array
    {
        $f = $this->app->files()->get($id) ?? throw new NotFound('not found');
        if ($f['kind'] !== 'pdf') throw new \InvalidArgumentException('Only a PDF takes annotations.');
        if ($write) Library::guard((string)$f['folder']);
        return $f;
    }

    /** The SHA-1 of the file's current content, kept while the file on disk stays the same (inode, size, time). */
    public function hash(array $f): string
    {
        $path = (string)$f['path'];
        clearstatcache(true, $path);
        $st = @stat($path) ?: throw new \RuntimeException('The file is missing on the server.');
        $sig = "{$st['ino']}:{$st['size']}:{$st['mtime']}";
        $k = 'annot_hash:' . (int)$f['id'];
        [$was, $h] = array_pad(explode('=', $this->app->store->get($k), 2), 2, '');
        if ($was === $sig && strlen($h) === 40) return $h;
        $h = (string)sha1_file($path);
        $this->app->store->set($k, "$sig=$h");
        return $h;
    }

    /** The annotations of the file's current content, by page then oldest first; older: how many wait with other versions. */
    public function list(int $id): array
    {
        $this->schema();
        $f = $this->pdf($id);
        $h = $this->hash($f);
        $rows = $this->app->store->q('SELECT * FROM annotations WHERE file_id = ? AND hash = ? ORDER BY page, id', [$id, $h])->fetchAll();
        $older = (int)$this->app->store->q('SELECT COUNT(*) FROM annotations WHERE file_id = ? AND hash <> ?', [$id, $h])->fetchColumn();
        return ['hash' => $h, 'items' => $this->withComments($rows), 'older' => $older];
    }

    public function add(int $id, array $b): array
    {
        $this->schema();
        $f = $this->pdf($id, true);
        $h = $this->hash($f);
        $type = (string)($b['type'] ?? '');
        if (!in_array($type, self::TYPES, true)) throw new \InvalidArgumentException('Unknown kind of annotation.');
        $page = (int)($b['page'] ?? 0);
        if ($page < 1 || $page > 100000) throw new \InvalidArgumentException('No such page.');
        $data = $this->data($type, is_array($b['data'] ?? null) ? $b['data'] : []);
        $comment = $this->body($b['comment'] ?? '', false);
        if ((int)$this->app->store->q('SELECT COUNT(*) FROM annotations WHERE file_id = ?', [$id])->fetchColumn() >= self::MAX_PER_FILE)
            throw new \InvalidArgumentException('This file has too many annotations.');
        $now = time();
        $this->app->store->q('INSERT INTO annotations(file_id, hash, page, type, color, data, quote, created, changed) VALUES(?,?,?,?,?,?,?,?,?)',
            [$id, $h, $page, $type, $this->color($b['color'] ?? ''), json_encode($data), $type === 'highlight' ? $this->quote($b['quote'] ?? '') : '', $now, $now]);
        $aid = (int)$this->app->store->db->lastInsertId();
        if ($comment !== '') $this->app->store->q('INSERT INTO annotation_comments(annotation_id, author, body, created) VALUES(?,?,?,?)', [$aid, 'you', $comment, $now]);
        return ['item' => $this->one($id, $aid)];
    }

    /** Colour, resolved (true / false), or new coordinates of the same kind. */
    public function update(int $id, int $aid, array $b): array
    {
        $this->schema();
        $this->pdf($id, true);
        $a = $this->row($id, $aid);
        $set = ['changed = ?']; $args = [time()];
        if (array_key_exists('color', $b)) { $set[] = 'color = ?'; $args[] = $this->color($b['color']); }
        if (array_key_exists('resolved', $b)) { $set[] = 'resolved = ?'; $args[] = $b['resolved'] ? time() : null; }
        if (isset($b['data']) && is_array($b['data'])) { $set[] = 'data = ?'; $args[] = json_encode($this->data((string)$a['type'], $b['data'])); }
        if (isset($b['page'])) { $p = (int)$b['page']; if ($p < 1 || $p > 100000) throw new \InvalidArgumentException('No such page.'); $set[] = 'page = ?'; $args[] = $p; }
        $this->app->store->q('UPDATE annotations SET ' . implode(', ', $set) . ' WHERE id = ?', [...$args, $aid]);
        return ['item' => $this->one($id, $aid)];
    }

    public function delete(int $id, int $aid): array
    {
        $this->schema();
        $this->pdf($id, true);
        $this->row($id, $aid);
        $this->app->store->q('DELETE FROM annotation_comments WHERE annotation_id = ?', [$aid]);
        $this->app->store->q('DELETE FROM annotations WHERE id = ?', [$aid]);
        return ['ok' => true];
    }

    public function comment(int $id, int $aid, array $b): array
    {
        $this->schema();
        $this->pdf($id, true);
        $this->row($id, $aid);
        $body = $this->body($b['body'] ?? '', true);
        $this->app->store->q('INSERT INTO annotation_comments(annotation_id, author, body, created) VALUES(?,?,?,?)', [$aid, 'you', $body, time()]);
        $this->app->store->q('UPDATE annotations SET changed = ? WHERE id = ?', [time(), $aid]);
        return ['item' => $this->one($id, $aid)];
    }

    /** 1.104.0: a comment's new text, through its own annotation; it keeps its place and is marked edited. */
    public function editComment(int $id, int $aid, int $cid, array $b): array
    {
        $this->schema();
        $this->pdf($id, true);
        $this->row($id, $aid);
        $body = $this->body($b['body'] ?? '', true);
        $this->app->store->q('SELECT id FROM annotation_comments WHERE id = ? AND annotation_id = ?', [$cid, $aid])->fetch() ?: throw new NotFound('not found');
        $this->app->store->q('UPDATE annotation_comments SET body = ?, edited = ? WHERE id = ?', [$body, time(), $cid]);
        $this->app->store->q('UPDATE annotations SET changed = ? WHERE id = ?', [time(), $aid]);
        return ['item' => $this->one($id, $aid)];
    }

    public function uncomment(int $id, int $aid, int $cid): array
    {
        $this->schema();
        $this->pdf($id, true);
        $this->row($id, $aid);
        $this->app->store->q('DELETE FROM annotation_comments WHERE id = ? AND annotation_id = ?', [$cid, $aid]);
        return ['item' => $this->one($id, $aid)];
    }

    /** A file erased for good: its annotations and their comments go with it. */
    public function forget(int $id): void
    {
        $this->schema();
        $this->app->store->q('DELETE FROM annotation_comments WHERE annotation_id IN (SELECT id FROM annotations WHERE file_id = ?)', [$id]);
        $this->app->store->q('DELETE FROM annotations WHERE file_id = ?', [$id]);
        $this->app->store->q('DELETE FROM kv WHERE k = ?', ['annot_hash:' . $id]);
    }

    /** A file merged into another (same name, Library::absorb): its annotations follow it. */
    public function move(int $from, int $to): void
    {
        $this->schema();
        $this->app->store->q('UPDATE annotations SET file_id = ? WHERE file_id = ?', [$to, $from]);
    }

    /**
     * 1.95.0: the PDF saved with its pages changed (the reader's Pages): the annotations of the content $from follow
     * their pages into the current content. $map has one entry per new page: the earlier page it is, and the quarter
     * turns (clockwise) added to it, or null for a page from elsewhere (another PDF). A page left out takes its
     * annotations nowhere: they stay with the earlier version, as all of them do when they were drawn into the pages.
     * Nothing is carried onto a content that already has annotations (an earlier content saved back). The number carried.
     */
    public function carry(int $id, string $from, array $map): int
    {
        $this->schema();
        $f = $this->pdf($id, true);
        $to = $this->hash($f);
        $st = $this->app->store;
        if ($to === $from || $st->q('SELECT 1 FROM annotations WHERE file_id = ? AND hash = ? LIMIT 1', [$id, $to])->fetch()) return 0;
        $n = 0; $now = time();
        foreach (array_values($map) as $i => $e) {
            if (!is_array($e)) continue;
            $rot = (int)$e['rotate'];
            foreach ($st->q('SELECT * FROM annotations WHERE file_id = ? AND hash = ? AND page = ? ORDER BY id', [$id, $from, (int)$e['page']])->fetchAll() as $a) {
                if ($n >= self::MAX_PER_FILE) return $n;
                $data = json_decode((string)$a['data'], true) ?: [];
                if ($rot) $data = self::turnData((string)$a['type'], $data, $rot);
                $st->q('INSERT INTO annotations(file_id, hash, page, type, color, data, quote, created, changed, resolved) VALUES(?,?,?,?,?,?,?,?,?,?)',
                    [$id, $to, $i + 1, $a['type'], $a['color'], json_encode($data), $a['quote'], (int)$a['created'], $now, $a['resolved']]);
                $new = (int)$st->db->lastInsertId();
                $st->q('INSERT INTO annotation_comments(annotation_id, author, body, created) SELECT ?, author, body, created FROM annotation_comments WHERE annotation_id = ? ORDER BY id', [$new, (int)$a['id']]);
                $n++;
            }
        }
        return $n;
    }

    /** An annotation's data on a page turned by $rot degrees clockwise (90, 180, 270). */
    public static function turnData(string $type, array $data, int $rot): array
    {
        if ($type === 'highlight') $data['rects'] = array_map(fn($r) => self::turnRect($r, $rot), $data['rects'] ?? []);
        elseif ($type === 'note') [$data['x'], $data['y']] = self::turnPoint([$data['x'] ?? 0, $data['y'] ?? 0], $rot);
        elseif ($type === 'ink') $data['paths'] = array_map(fn($p) => array_map(fn($q) => self::turnPoint($q, $rot), $p), $data['paths'] ?? []);
        return $data;
    }

    /** A point (fractions of the page from its top left) on the page turned $rot degrees clockwise. */
    public static function turnPoint(array $p, int $rot): array
    {
        [$x, $y] = [(float)($p[0] ?? 0), (float)($p[1] ?? 0)];
        [$x, $y] = match ((($rot % 360) + 360) % 360) { 90 => [1 - $y, $x], 180 => [1 - $x, 1 - $y], 270 => [$y, 1 - $x], default => [$x, $y] };
        return [self::f($x), self::f($y)];
    }

    /** A rectangle [x, y, width, height] on the page turned: its two corners turned, then put back in order. */
    public static function turnRect(array $r, int $rot): array
    {
        [$x, $y, $w, $h] = array_map('floatval', array_pad($r, 4, 0));
        [$ax, $ay] = self::turnPoint([$x, $y], $rot); [$bx, $by] = self::turnPoint([$x + $w, $y + $h], $rot);
        return [self::f(min($ax, $bx)), self::f(min($ay, $by)), self::f(abs($bx - $ax)), self::f(abs($by - $ay))];
    }

    private function row(int $id, int $aid): array
    {
        return $this->app->store->q('SELECT * FROM annotations WHERE id = ? AND file_id = ?', [$aid, $id])->fetch() ?: throw new NotFound('not found');
    }

    private function one(int $id, int $aid): array
    {
        return $this->withComments([$this->row($id, $aid)])[0];
    }

    private function withComments(array $rows): array
    {
        if (!$rows) return [];
        $ids = array_map(fn($r) => (int)$r['id'], $rows);
        $by = [];
        foreach ($this->app->store->q('SELECT * FROM annotation_comments WHERE annotation_id IN (' . implode(',', $ids) . ') ORDER BY id')->fetchAll() as $c)
            $by[(int)$c['annotation_id']][] = ['id' => (int)$c['id'], 'author' => $c['author'], 'body' => $c['body'], 'created' => (int)$c['created'], 'edited' => $c['edited'] === null ? null : (int)$c['edited']];
        return array_map(fn($r) => ['id' => (int)$r['id'], 'page' => (int)$r['page'], 'type' => $r['type'], 'color' => $r['color'],
            'data' => json_decode((string)$r['data'], true), 'quote' => $r['quote'], 'created' => (int)$r['created'], 'changed' => (int)$r['changed'],
            'resolved' => $r['resolved'] === null ? null : (int)$r['resolved'], 'comments' => $by[(int)$r['id']] ?? []], $rows);
    }

    private function color(mixed $c): string { return in_array($c, self::COLORS, true) ? $c : 'yellow'; }

    private static function f(mixed $v): float|int
    {
        $x = round(max(0.0, min(1.0, is_numeric($v) ? (float)$v : 0.0)), 4);
        return $x == (int)$x ? (int)$x : $x;
    }

    private function quote(mixed $q): string
    {
        $q = trim(preg_replace('/\s+/u', ' ', is_string($q) ? $q : '') ?? '');
        return mb_substr($q, 0, self::MAX_QUOTE);
    }

    private function body(mixed $t, bool $required): string
    {
        $t = trim(is_string($t) ? str_replace("\r", '', $t) : '');
        if ($required && $t === '') throw new \InvalidArgumentException('The comment is empty.');
        if (mb_strlen($t) > self::MAX_COMMENT) throw new \InvalidArgumentException('The comment is too long (10,000 characters at most).');
        return $t;
    }

    /** What is stored for each kind, checked and brought inside the page. */
    private function data(string $type, array $d): array
    {
        if ($type === 'note') return ['x' => self::f($d['x'] ?? 0), 'y' => self::f($d['y'] ?? 0)];
        if ($type === 'highlight') {
            $rects = array_values(array_filter((array)($d['rects'] ?? []), 'is_array'));
            if (!$rects) throw new \InvalidArgumentException('A highlight needs the text it covers.');
            if (count($rects) > self::MAX_RECTS) throw new \InvalidArgumentException('This highlight is too long.');
            return ['rects' => array_map(function ($r) {
                [$x, $y, $w, $h] = array_map(fn($v) => self::f($v), array_pad(array_values($r), 4, 0));
                return [$x, $y, self::f(min((float)$w, 1 - (float)$x)), self::f(min((float)$h, 1 - (float)$y))];
            }, $rects)];
        }
        $paths = array_values(array_filter((array)($d['paths'] ?? []), fn($p) => is_array($p) && count($p) >= 1));
        if (!$paths) throw new \InvalidArgumentException('A drawing needs at least one stroke.');
        if (count($paths) > self::MAX_PATHS || array_sum(array_map('count', $paths)) > self::MAX_POINTS) throw new \InvalidArgumentException('This drawing is too big.');
        $width = is_numeric($d['width'] ?? null) ? max(0.5, min(12.0, (float)$d['width'])) : 2;
        return ['width' => $width == (int)$width ? (int)$width : $width,
            'paths' => array_map(fn($p) => array_map(fn($pt) => is_array($pt) ? [self::f(array_values($pt)[0] ?? 0), self::f(array_values($pt)[1] ?? 0)] : [0, 0], $p), $paths)];
    }
}
