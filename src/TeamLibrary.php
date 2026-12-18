<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.170.0 (PRD Talia/Fleet: Fleet uses the assistant's base as its memory): my agent team reads the library, from its
 * own side, with a token made for it here. Read only, and narrow on purpose:
 *
 * - One folder of the library (Settings → My agent team), never above it; only what is Internal (a Confidential or Secret
 *   space's folder inside it stays out), as for another person's assistant (Privacy::confined).
 * - Keyword search and the text of one file, both as stored: masked when pseudonymisation is on (the team's models may be
 *   outside Europe), never restored. Nothing else: no chat, no mail, no memory notes, no writing.
 * - Every read is counted for the person (Settings shows the last one), and a wrong token is refused in constant time.
 *
 * 1.200.0 (PRD J3-4, the assistant's read gate for Fleet): besides that one token, a table of grants made by the person
 * (To handle → My agent team): one token per agent or role of the team, each with its own folders and its mode: « read »
 * (served at once) or « ask » (each file the agent has not read yet waits for the person's yes, which holds 7 days). Each
 * request is journaled (who, what, how many results, served, refused or waiting) and a grant is revoked in one click.
 * The Internal-only rule holds for every grant: a Confidential or Secret space stays out even when a grant names it.
 */
final class TeamLibrary
{
    public const MAX_TEXT = 20000;

    public function __construct(private App $app) {}

    public const MODES = ['read', 'ask'];
    public const ASK_HOLDS = 7 * 86400;
    private bool $made;

    private function db(): Store
    {
        if (!isset($this->made)) { // once per instance: CREATE IF NOT EXISTS is cheap, and each test app has its own base
            $this->app->store->db->exec('CREATE TABLE IF NOT EXISTS team_grants(id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, token_hash TEXT NOT NULL UNIQUE,
                folders TEXT NOT NULL, mode TEXT NOT NULL, created INTEGER NOT NULL, used INTEGER NOT NULL DEFAULT 0, reads INTEGER NOT NULL DEFAULT 0, revoked INTEGER NOT NULL DEFAULT 0)');
            $this->app->store->db->exec('CREATE TABLE IF NOT EXISTS team_reads(id INTEGER PRIMARY KEY AUTOINCREMENT, grant_id INTEGER NOT NULL, at INTEGER NOT NULL, kind TEXT NOT NULL,
                what TEXT NOT NULL, file INTEGER NOT NULL DEFAULT 0, n INTEGER NOT NULL DEFAULT 0, state TEXT NOT NULL, decided INTEGER NOT NULL DEFAULT 0)');
            $this->made = true;
        }
        return $this->app->store;
    }

    /** Open to the team at all: the settings' token, or one grant not revoked. */
    public function enabled(): bool
    {
        return strlen($this->app->cfg->teamLibraryToken) >= 32 || (int)$this->db()->q('SELECT COUNT(*) FROM team_grants WHERE revoked = 0')->fetchColumn() > 0;
    }

    private function legacy(): bool { return strlen($this->app->cfg->teamLibraryToken) >= 32; }

    /** The folder the team may read, normalised; '/' for the whole library. */
    public function folder(): string { return Library::normalize($this->app->cfg->teamLibraryFolder !== '' ? $this->app->cfg->teamLibraryFolder : '/'); }

    public function allowed(string $bearer): bool { return $this->grantFor($bearer) !== null; }

    /** The grant a token opens: id 0 for the settings' token; null for none (the lookup is by the token's hash). */
    public function grantFor(string $bearer): ?array
    {
        if ($bearer === '' || strlen($bearer) > 200) return null;
        $h = hash('sha256', $bearer);
        if ($this->legacy() && hash_equals(hash('sha256', $this->app->cfg->teamLibraryToken), $h)) return ['id' => 0, 'name' => 'team', 'folders' => [$this->folder()], 'mode' => 'read'];
        $g = $this->db()->q('SELECT * FROM team_grants WHERE token_hash = ? AND revoked = 0', [$h])->fetch();
        if (!$g || !hash_equals((string)$g['token_hash'], $h)) return null;
        return ['id' => (int)$g['id'], 'name' => (string)$g['name'], 'folders' => json_decode((string)$g['folders'], true) ?: ['/'], 'mode' => (string)$g['mode']];
    }

    /** [code, body] for GET /api/team/library?q=… and GET /api/team/library?file=N. */
    public function serve(array $q, string $bearer): array
    {
        if (!$this->enabled()) return [404, ['error' => 'The library is not open to the agent team.']];
        $g = $this->grantFor($bearer);
        if ($g === null) return [401, ['error' => 'unauthorized']];
        if (isset($q['file'])) return $this->file((int)$q['file'], $g);
        $query = trim(mb_substr((string)($q['q'] ?? ''), 0, 300));
        if ($query === '') return [400, ['error' => 'q: what to look for']];
        $limit = max(1, min(20, (int)($q['limit'] ?? 8)));
        $hits = [];
        foreach ($g['folders'] as $root) { // each folder of the grant, confined to it, Internal only
            $found = Privacy::confined($root, fn() => $this->app->privacy()->readable($this->app->library()->search($query, $root, $limit, false)));
            foreach ($found as $h) $hits[$h['id'] . ':' . $h['page']] ??= $h;
        }
        $hits = array_slice(array_values($hits), 0, $limit);
        $this->count('search');
        $this->journal($g, 'search', $query, 0, count($hits), 'served');
        // 1.210.0: in « ask » mode a search names the files but gives no text of a file the person has not allowed to this
        // agent: up to 20 snippets of 400 characters a call would otherwise read the folder without asking.
        return [200, ['folder' => $g['folders'][0], 'folders' => $g['folders'], 'results' => array_map(fn($h) => ['file' => $h['id'], 'path' => Library::join($h['folder'], $h['name']), 'page' => $h['page'],
            'snippet' => $g['mode'] !== 'ask' || $this->allowedFile($g, (int)$h['id']) ? $h['snippet'] : null], $hits)]];
    }

    private static function inside(string $folder, string $root): bool
    {
        return $root === '/' || $folder === $root || str_starts_with($folder, rtrim($root, '/') . '/');
    }

    private function file(int $id, array $g): array
    {
        $f = $id > 0 ? $this->app->files()->get($id) : null;
        $root = null;
        if ($f) foreach ($g['folders'] as $r) if (self::inside((string)$f['folder'], $r)) { $root = $r; break; }
        $ok = $root !== null && Privacy::confined($root, fn() => (bool)$this->app->privacy()->readable([['folder' => (string)$f['folder']]]));
        if (!$ok) { $this->journal($g, 'file', '#' . $id, $id, 0, 'refused'); return [404, ['error' => 'no such file in the folder open to the team']]; }
        $path = Library::join((string)$f['folder'], (string)$f['name']);
        if ($g['mode'] === 'ask' && ($wait = $this->asked($g, (int)$f['id'], $path)) !== null) return $wait;
        if ($f['status'] !== 'ready' || $f['text'] === null) return [409, ['error' => 'this file is not read yet: try again later']];
        $text = (string)$f['text']; // as stored: masked when pseudonymisation is on, never restored for the team
        $this->count('file');
        $this->journal($g, 'file', $path, (int)$f['id'], 1, 'served');
        return [200, ['file' => (int)$f['id'], 'path' => $path, 'truncated' => mb_strlen($text) > self::MAX_TEXT, 'text' => mb_substr($text, 0, self::MAX_TEXT)]];
    }

    /** « ask » mode: the person said yes to this file for this grant in the last 7 days. */
    private function allowedFile(array $g, int $file): bool
    {
        $last = $this->db()->q('SELECT state, decided FROM team_reads WHERE grant_id = ? AND file = ? AND state IN (\'pending\', \'approved\', \'denied\') ORDER BY id DESC LIMIT 1', [$g['id'], $file])->fetch();
        return $last && $last['state'] === 'approved' && time() - (int)$last['decided'] < self::ASK_HOLDS;
    }

    /** « ask » mode: null when the person said yes to this file for this grant in the last 7 days; otherwise the answer to give. */
    private function asked(array $g, int $file, string $path): ?array
    {
        $last = $this->db()->q('SELECT id, state, decided FROM team_reads WHERE grant_id = ? AND file = ? AND state IN (\'pending\', \'approved\', \'denied\') ORDER BY id DESC LIMIT 1', [$g['id'], $file])->fetch();
        if ($last && $last['state'] === 'approved' && time() - (int)$last['decided'] < self::ASK_HOLDS) return null;
        if ($last && $last['state'] === 'denied' && time() - (int)$last['decided'] < self::ASK_HOLDS) return [403, ['error' => 'the person refused this file to this agent']];
        if ($last && $last['state'] === 'pending') return [202, ['pending' => (int)$last['id'], 'message' => 'waiting for the person\'s answer: ask again later']];
        $id = $this->journal($g, 'file', $path, $file, 0, 'pending');
        try {
            $this->app->notifier()->notify(I18n::t($this->app, 'My agent team asks to read a file'),
                I18n::t($this->app, '{agent} asks to read {path}. Answer in To handle → My agent team.', ['agent' => $g['name'], 'path' => $path]), type: 'approval');
        } catch (\Throwable $e) { Log::info('team library: notice failed: ' . $e->getMessage()); }
        return [202, ['pending' => $id, 'message' => 'asked the person: ask again after their answer']];
    }

    private function journal(array $g, string $kind, string $what, int $file, int $n, string $state): int
    {
        $db = $this->db();
        $db->q('INSERT INTO team_reads(grant_id, at, kind, what, file, n, state) VALUES(?,?,?,?,?,?,?)', [$g['id'], time(), $kind, mb_substr($what, 0, 300), $file, $n, $state]);
        $id = (int)$db->db->lastInsertId();
        if ($g['id'] > 0 && $state !== 'refused') $db->q('UPDATE team_grants SET used = ?, reads = reads + 1 WHERE id = ?', [time(), $g['id']]);
        $db->q('DELETE FROM team_reads WHERE at < ? AND state <> \'pending\'', [time() - 90 * 86400]);
        return $id;
    }

    // ---------- the person's side (To handle → My agent team) ----------

    /** A new grant: its token is returned once, only its hash is kept. */
    public function grant(string $name, string $folders, string $mode): array
    {
        $name = trim($name);
        if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._\/-]{0,59}$/u', $name)) throw new \InvalidArgumentException('Name the agent or role (letters, digits, spaces, . _ / -).');
        if (!in_array($mode, self::MODES, true)) throw new \InvalidArgumentException('The mode is read or ask.');
        $list = [];
        foreach (preg_split('/[\n,;]+/', $folders) as $f) {
            $f = trim($f); if ($f === '') continue;
            if (str_contains($f, '..')) throw new \InvalidArgumentException('A folder is a library path such as /Talixio.');
            $list[Library::normalize($f)] = true;
        }
        if (!$list) throw new \InvalidArgumentException('Give at least one library folder (/ for the whole library).');
        if (count($list) > 10) throw new \InvalidArgumentException('Ten folders at most.');
        $token = 'tlg_' . bin2hex(random_bytes(24));
        $this->db()->q('INSERT INTO team_grants(name, token_hash, folders, mode, created) VALUES(?,?,?,?,?)', [$name, hash('sha256', $token), json_encode(array_keys($list)), $mode, time()]);
        return ['grant' => $this->grantRow((int)$this->db()->db->lastInsertId()), 'token' => $token];
    }

    public function revoke(int $id): array
    {
        if (!$this->grantRow($id)) throw new \InvalidArgumentException('No such grant.');
        $this->db()->q('UPDATE team_grants SET revoked = ? WHERE id = ? AND revoked = 0', [time(), $id]);
        $this->db()->q('UPDATE team_reads SET state = \'denied\', decided = ? WHERE grant_id = ? AND state = \'pending\'', [time(), $id]);
        return $this->grantRow($id);
    }

    /** The person's answer to a waiting read. */
    public function decide(int $id, bool $approve): array
    {
        $r = $this->db()->q('SELECT * FROM team_reads WHERE id = ?', [$id])->fetch();
        if (!$r || $r['state'] !== 'pending') throw new \InvalidArgumentException('This request is no longer waiting.');
        $this->db()->q('UPDATE team_reads SET state = ?, decided = ? WHERE id = ?', [$approve ? 'approved' : 'denied', time(), $id]);
        return ['id' => $id, 'state' => $approve ? 'approved' : 'denied'];
    }

    private function grantRow(int $id): ?array
    {
        $g = $this->db()->q('SELECT * FROM team_grants WHERE id = ?', [$id])->fetch();
        return $g ? ['id' => (int)$g['id'], 'name' => (string)$g['name'], 'folders' => json_decode((string)$g['folders'], true) ?: [], 'mode' => (string)$g['mode'],
            'created' => (int)$g['created'], 'used' => (int)$g['used'], 'reads' => (int)$g['reads'], 'revoked' => (int)$g['revoked']] : null;
    }

    /** For the page: the grants, the requests waiting for the person, the last reads. */
    public function gate(): array
    {
        $db = $this->db();
        $names = [0 => 'team'];
        $grants = [];
        foreach ($db->q('SELECT id FROM team_grants ORDER BY revoked > 0, id DESC LIMIT 100')->fetchAll() as $r) { $g = $this->grantRow((int)$r['id']); $grants[] = $g; $names[$g['id']] = $g['name']; }
        $row = fn($r) => ['id' => (int)$r['id'], 'agent' => $names[(int)$r['grant_id']] ?? '?', 'at' => (int)$r['at'], 'kind' => (string)$r['kind'], 'what' => (string)$r['what'], 'n' => (int)$r['n'], 'state' => (string)$r['state']];
        return ['grants' => $grants, 'pending' => array_map($row, $db->q('SELECT * FROM team_reads WHERE state = \'pending\' ORDER BY id LIMIT 50')->fetchAll()),
            'reads' => array_map($row, $db->q('SELECT * FROM team_reads WHERE state <> \'pending\' ORDER BY id DESC LIMIT 50')->fetchAll())];
    }

    private function count(string $what): void
    {
        $db = $this->app->store;
        $db->set('team.library.last', time() . ' ' . $what);
        $db->set('team.library.reads', (string)((int)$db->get('team.library.reads') + 1));
    }

    /** For the settings page: how often the team read, and when last. */
    public function stats(): array
    {
        $last = explode(' ', (string)$this->app->store->get('team.library.last')) + [0 => 0, 1 => ''];
        return ['enabled' => $this->enabled(), 'legacy' => $this->legacy(), 'folder' => $this->folder(), 'pending' => (int)$this->db()->q('SELECT COUNT(*) FROM team_reads WHERE state = \'pending\'')->fetchColumn(), 'reads' => (int)$this->app->store->get('team.library.reads'), 'last' => (int)$last[0], 'last_kind' => (string)$last[1]];
    }
}
