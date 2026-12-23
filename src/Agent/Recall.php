<?php
declare(strict_types=1);
namespace Talixio;

/** Hybrid search over past conversations and summaries: SQLite FTS5 keywords + embeddings, merged by reciprocal rank fusion. */
final class Recall
{
    private const STOP = ['the','and','for','you','that','this','with','what','are','was','have','not','but','can','des','les','une','est','que','qui','pour','dans','pas','sur','vous','avec','mais','nous','mes','tes','ses'];

    public function __construct(private Store $store, private Embeddings $emb, private ?App $app = null) {}

    /** Seconds an answer waits for the search by meaning before it goes on with the words alone (Ollama may be loading its model). */
    private const ANSWER_WAIT = 4;
    /** Ollama keeps the model an hour after its last use (Embeddings::ollama): used less than this ago, it is there. */
    private const WARM = 3000;

    /**
     * Has Ollama load its model ahead, in the background, when it has not been used for a while: called when a conversation
     * is opened, so that the first message does not wait for it.
     */
    public function warm(): void
    {
        if (!$this->emb->loads() || (int)$this->store->get('embed_used', '0') > time() - self::WARM) return;
        $this->store->set('embed_used', (string)time());
        try { Background::start([PHP_BINARY, dirname(__DIR__, 2) . '/bin/talixio', 'embeddings-warm'], '/dev/null'); }
        catch (\Throwable $e) { Log::warn("embeddings: {$e->getMessage()}"); }
    }

    /** The query's vector; the model it took is noted as in use. */
    private function vector(string $query, int $within): string
    {
        try { $v = $this->emb->embed([$query], 'query', $within)[0]; }
        catch (\Throwable $e) { if ($within === self::ANSWER_WAIT) { $this->store->set('embed_used', '0'); $this->warm(); } throw $e; } // ready for the next message
        if ($this->emb->loads() && (int)$this->store->get('embed_used', '0') < time() - 300) $this->store->set('embed_used', (string)time());
        return $v;
    }

    /** Build a safe FTS5 query: significant words OR-ed together. */
    public static function ftsQuery(string $q): string
    {
        preg_match_all('/[\p{L}\p{N}]{3,}/u', mb_strtolower($q), $m);
        $words = array_values(array_unique(array_diff($m[0], self::STOP)));
        return implode(' OR ', array_map(fn($w) => '"' . $w . '"', array_slice($words, 0, 12)));
    }

    /**
     * @param int $beforeMessageId ignore messages with id >= this (they are already in the prompt)
     * @return array<array{kind:string,ref:int,ts:int,label:string,text:string,score:float,sim:?float,keyword:bool}>
     */
    /** @param int|null $space conversations of this space only (documents are shared); null = every space */
    public function search(string $query, int $limit = 8, int $beforeMessageId = PHP_INT_MAX, ?array $kinds = null, ?array $refs = null, ?int $space = null, bool $meaning = true, int $within = 300): array
    {
        $refSet = $refs !== null ? array_flip($refs) : null;
        $exclude = fn(array $d) => ($d['kind'] === 'message' && (int)$d['ref'] >= $beforeMessageId) || ($space !== null && in_array($d['kind'], ['message', 'summary'], true) && (int)$d['space'] !== $space)
            || ($kinds !== null && !in_array($d['kind'], $kinds, true)) || ($refSet !== null && !isset($refSet[(int)$d['ref']]));
        if ($refs === []) return [];
        // when restricted to some sources, filter inside SQL so other documents do not crowd them out
        $only = ''; $onlyArgs = [];
        if ($kinds !== null) { $only .= ' AND d.kind IN (' . implode(',', array_fill(0, count($kinds), '?')) . ')'; $onlyArgs = $kinds; }
        if ($refs !== null && count($refs) <= 900) { $only .= ' AND d.ref IN (' . implode(',', array_map('intval', $refs)) . ')'; }
        if ($space !== null) { $only .= " AND (d.kind NOT IN ('message','summary') OR d.space = ?)"; $onlyArgs[] = $space; }
        $hits = [];
        $fq = self::ftsQuery($query);
        $embedQuery = $query;
        if ($this->app && $this->app->pii()->enabled()) { // documents are stored masked: their names are searched by placeholder
            [$phrases, $embedQuery] = $this->app->pii()->searchTerms($query);
            if ($phrases) $fq = implode(' OR ', array_filter([$fq, ...array_map(fn($p) => '"' . $p . '"', $phrases)]));
        }
        if ($fq !== '') {
            // the 40 best first, from the index alone (docs_meta); then only their texts are read, not those of every match
            $rows = $this->store->q("SELECT d.* FROM (SELECT f.rowid AS i, bm25(docs_fts) AS r FROM docs_fts f JOIN docs d {$this->store->indexedBy('docs_meta')} ON d.id = f.rowid
                WHERE docs_fts MATCH ?$only ORDER BY r LIMIT 40) best JOIN docs d ON d.id = best.i ORDER BY best.r", [$fq, ...$onlyArgs])->fetchAll();
            $rank = 0;
            foreach ($rows as $d) {
                if ($exclude($d)) continue;
                $hits[$d['id']] = $d + ['score' => 1 / (60 + ++$rank), 'sim' => null, 'keyword' => true];
            }
        }
        if ($meaning && $this->emb->enabled()) { // without it: keywords only, instant (the library shows those first)
            try {
                $q = $this->vector($embedQuery, $within);
                $sims = $this->similarities($q, $only, $onlyArgs);
                $rank = 0;
                foreach (array_slice($sims, 0, 60, true) as $id => $sim) {
                    $d = $hits[$id] ?? $this->store->q('SELECT * FROM docs WHERE id=?', [$id])->fetch();
                    if (!$d || $exclude($d)) continue;
                    $hits[$id] = ($hits[$id] ?? $d + ['score' => 0.0, 'keyword' => false]);
                    $hits[$id]['score'] += 1 / (60 + ++$rank);
                    $hits[$id]['sim'] = $sim;
                    if ($rank >= 40) break;
                }
            } catch (\Throwable $e) {
                Log::warn("embeddings search: {$e->getMessage()}");
            }
        }
        uasort($hits, fn($a, $b) => $b['score'] <=> $a['score']);
        if ($this->app) { // secret spaces are only searched from inside; the rest of the work follows the level of what it found
            $p = $this->app->privacy(); $kept = [];
            foreach ($hits as $id => $h) {
                $lvl = $p->docLevel($h);
                if (!$p->mayRead($lvl, in_array($h['kind'], ['message', 'summary'], true) ? (int)$h['space'] : null, null)) continue;
                $kept[$id] = $h + ['level' => $lvl];
                if (count($kept) >= $limit) break;
            }
            $hits = $kept;
            foreach ($hits as $h) Privacy::raise($h['level']);
        }
        return array_values(array_slice($hits, 0, $limit));
    }

    /**
     * Similarity of the query to every stored vector, best first (at most 60). With sqlite-vec (in the Docker image) SQLite
     * compares them in C: about 6 times faster than PHP (20 000 vectors: 0.15 s instead of 0.95 s).
     * @return array<int,float> doc id => similarity
     */
    public function similarities(string $q, string $only = '', array $onlyArgs = []): array
    {
        $join = $only === '' ? '' : " JOIN docs d {$this->store->indexedBy('docs_meta')} ON d.id = e.doc_id";
        if ($vec = self::vec($this->store->path)) {
            try {
                $small = $this->smallReady();
                [$table, $dist] = $small ? ['embeddings_small', 'vec_distance_cosine(vec_int8(CAST(e.vec AS BLOB)), vec_int8(?))'] : ['embeddings', 'vec_distance_cosine(CAST(e.vec AS BLOB), ?)'];
                $st = $vec->prepare("SELECT e.doc_id, 1 - $dist AS sim FROM $table e$join WHERE e.model = ?$only ORDER BY sim DESC LIMIT 60");
                $st->bindValue(1, $small ? Embeddings::small($q) : $q, SQLITE3_BLOB);
                foreach ([$this->emb->model(), ...$onlyArgs] as $i => $v) $st->bindValue($i + 2, $v, is_int($v) ? SQLITE3_INTEGER : SQLITE3_TEXT);
                $res = $st->execute(); $sims = [];
                while ($r = $res->fetchArray(SQLITE3_ASSOC)) $sims[(int)$r['doc_id']] = (float)$r['sim'];
                return $sims;
            } catch (\Throwable $e) {
                Log::warn("sqlite-vec: {$e->getMessage()}; comparing in PHP this time");
            }
        }
        $sims = [];
        $rows = $this->store->q("SELECT e.doc_id, e.vec FROM embeddings e$join WHERE e.model = ?$only ORDER BY e.doc_id DESC LIMIT 20000", [$this->emb->model(), ...$onlyArgs])->fetchAll();
        foreach ($rows as $r) $sims[$r['doc_id']] = Embeddings::dot($q, $r['vec']);
        arsort($sims);
        return array_slice($sims, 0, 60, true);
    }

    /** A passage's vector, and its small copy. */
    public function keep(int $doc, string $model, string $vec): void
    {
        $this->store->q('INSERT OR REPLACE INTO embeddings(doc_id, model, vec) VALUES(?,?,?)', [$doc, $model, $vec]); // drops the old small copy (Store: embeddings_small_old)
        $this->store->q('INSERT OR REPLACE INTO embeddings_small(doc_id, model, vec) VALUES(?,?,?)', [$doc, $model, Embeddings::small($vec)]);
    }

    /** Every vector has its small copy (a copy never outlives its vector: the triggers in Store): two counts, from indexes. */
    private function smallReady(): bool
    {
        $m = $this->emb->model();
        return (bool)$this->store->q('SELECT (SELECT COUNT(*) FROM embeddings WHERE model = ?) = (SELECT COUNT(*) FROM embeddings_small WHERE model = ?)', [$m, $m])->fetchColumn();
    }

    /** The small copies missing after an update, or after a return to an older version (called by the worker). Returns how many were made. */
    public function shrinkPending(float $seconds = 8.0): int
    {
        if (!$this->emb->enabled() || $this->smallReady()) return 0;
        $until = microtime(true) + $seconds; $n = 0; $after = (int)$this->store->get('embed_small_after', '0');
        do {
            $rows = $this->store->q('SELECT e.doc_id, e.model, e.vec FROM embeddings e WHERE e.doc_id > ? AND NOT EXISTS (SELECT 1 FROM embeddings_small s WHERE s.doc_id = e.doc_id) ORDER BY e.doc_id LIMIT 500', [$after])->fetchAll();
            $this->store->db->beginTransaction();
            try {
                // only if the vector is still the one read
                foreach ($rows as $r) $this->store->q('INSERT OR REPLACE INTO embeddings_small(doc_id, model, vec) SELECT doc_id, model, ? FROM embeddings WHERE doc_id = ? AND CAST(vec AS BLOB) = CAST(? AS BLOB)', [Embeddings::small($r['vec']), $r['doc_id'], $r['vec']]);
                $this->store->db->commit();
            } catch (\Throwable $e) { $this->store->db->rollBack(); throw $e; }
            $n += count($rows);
            $after = count($rows) === 500 ? (int)end($rows)['doc_id'] : 0; // the end: from the start again next time, if some are still missing
        } while ($after > 0 && microtime(true) < $until);
        $this->store->set('embed_small_after', (string)$after);
        return $n;
    }

    private static array $vecDb = [];
    private static bool $vecOff = false;

    /** A read-only SQLite3 connection with sqlite-vec loaded (sqlite3.extension_dir holds vec0.so), or null. */
    public static function vec(string $path): ?\SQLite3
    {
        if (self::$vecOff || $path === ':memory:' || getenv('TALIXIO_SQLITE_VEC') === '0' || !class_exists(\SQLite3::class)) return null;
        if (isset(self::$vecDb[$path])) return self::$vecDb[$path];
        $dir = (string)ini_get('sqlite3.extension_dir');
        if ($dir === '' || !is_file("$dir/vec0.so")) { self::$vecOff = true; return null; }
        try {
            $db = new \SQLite3($path, SQLITE3_OPEN_READONLY);
            $db->busyTimeout(15000);
            $db->enableExceptions(true);
            $db->loadExtension('vec0.so');
            return self::$vecDb[$path] = $db;
        } catch (\Throwable $e) {
            Log::warn("sqlite-vec not loaded: {$e->getMessage()}");
            self::$vecOff = true;
            return null;
        }
    }

    /** 'sqlite-vec v0.1.9' or 'php'. */
    public static function vecEngine(string $path): string
    {
        $v = self::vec($path);
        try { return $v ? 'sqlite-vec ' . $v->querySingle('SELECT vec_version()') : 'php'; } catch (\Throwable) { return 'php'; }
    }

    public function meaningEnabled(): bool { return $this->emb->enabled(); }

    /** Snippets worth adding to the prompt automatically: keyword matches or clearly similar meaning. */
    public function autoRecall(string $query, int $beforeMessageId, float $minSim, int $space = 0): string
    {
        // only the user's own writing comes by itself (1.41.2): a document or recording written by others, recalled into
        // a turn that counts as the user's, could give orders there with nothing marking it; the model can still look
        // it up with search_memory or kb_search, which mark what they find
        $hits = array_filter($this->search($query, 8, $beforeMessageId, null, null, $space, true, self::ANSWER_WAIT), fn($h) => ($h['keyword'] || ($h['sim'] ?? 0) >= $minSim) && !$this->byOthers($h));
        return self::format(array_slice($hits, 0, 4), 500);
    }

    /** A hit written by someone else: a library document or recording that is not the user's own note, a meeting summary, a message that carried such content. */
    public function byOthers(array $h): bool
    {
        return match ($h['kind']) {
            'file', 'transcript' => (new FileRepository($this->store))->countOwn([(int)$h['ref']]) === 0,
            'summary' => str_starts_with((string)$h['label'], 'meeting summary'),
            'message' => str_contains((string)$this->store->q('SELECT meta FROM messages WHERE id = ?', [(int)$h['ref']])->fetchColumn(), '"trust"'),
            default => true,
        };
    }

    /** What search_memory found that others wrote makes the work untrusted, like kb_search (1.41.2). */
    public function markOthers(array $hits): void
    {
        foreach ($hits as $h) {
            if (!$this->byOthers($h)) continue;
            Privacy::$untrusted = true; Privacy::$privateRead = true;
            preg_match_all('#https?://[^\s<>"\'`)\]]+#i', (string)$h['text'], $um);
            foreach ($um[0] as $u) Privacy::$links[rtrim($u, '.,;:!?')] = true;
        }
    }

    public static function format(array $hits, int $chars = 800): string
    {
        return implode("\n", array_map(fn($h) => sprintf('- [%s, %s] %s', date('Y-m-d H:i', (int)$h['ts']), $h['label'],
            preg_replace('/\s+/', ' ', mb_substr($h['text'], 0, $chars))), $hits));
    }

    /**
     * Compute missing embeddings, newest first (called by the worker). Also re-indexes everything after a
     * model change. Stops after $seconds so a slow local model never blocks the worker for long.
     */
    public function embedPending(int $batch = 8, float $seconds = 8.0, int $max = 10000): int
    {
        if (!$this->emb->enabled()) return 0;
        $model = $this->emb->model();
        $done = 0; $until = microtime(true) + $seconds;
        // confidential and secret content is only indexed by meaning on this server (Ollama), never by a service outside
        $skip = $this->app && !$this->emb->local($this->app) ? $this->app->privacy()->noOutsideEmbedding() : [];
        $not = $skip ? ' AND d.id NOT IN (' . implode(',', $skip) . ')' : '';
        do {
            // found in the two indexes alone: read from the tables, this went through every text and every vector, each time the worker looked
            $docs = $this->store->q("SELECT d.id, d.text FROM (SELECT d.id FROM docs d {$this->store->indexedBy('docs_meta')} WHERE NOT EXISTS (SELECT 1 FROM embeddings e {$this->store->indexedBy('embeddings_model')} WHERE e.doc_id = d.id AND e.model = ?)$not
                ORDER BY d.id DESC LIMIT ?) missing JOIN docs d ON d.id = missing.id ORDER BY d.id DESC", [$model, $batch])->fetchAll();
            if (!$docs) break;
            $vecs = $this->emb->embed(array_column($docs, 'text'), 'document');
            foreach ($docs as $i => $d) {
                if (isset($vecs[$i])) $this->keep((int)$d['id'], $model, $vecs[$i]);
            }
            $done += count($docs);
        } while (microtime(true) < $until && $done < $max);
        return $done;
    }

    /** [indexed for the current model, total] */
    public function coverage(): array
    {
        return [(int)$this->store->q('SELECT COUNT(*) FROM embeddings WHERE model = ?', [$this->emb->model()])->fetchColumn(),
            (int)$this->store->q('SELECT COUNT(*) FROM docs')->fetchColumn()];
    }
}
