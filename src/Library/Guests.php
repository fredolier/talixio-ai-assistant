<?php
declare(strict_types=1);
namespace Talixio;

/**
 * People invited to the library (docs/design/guests.md): a colleague or a client with their own account, who sees the
 * folders opened to them and nothing else. Off unless TALIXIO_GUESTS is on.
 *
 * - Only the person invites, from the app: no tool of the assistant does it.
 * - A folder is opened to read, or to read and add; nobody invited replaces, renames or deletes anything.
 * - Every request asks again: account active, not ended, folder still open, level of the folder (Secret never,
 *   Confidential with an authenticator code only). Stopping an access works at once.
 * - An account invited never reaches the assistant, the search or a model; what it adds counts as written by others.
 * The pages: GuestPages (/guest).
 */
final class Guests
{
    public const DAYS = [30, 90, 365, 0];      // 0 = no end date
    public const MIN_PASSWORD = 12;
    private const INVITE_DAYS = 7;
    private const SESSION_IDLE = 12 * 3600;
    private const SESSION_MAX = 7 * 86400;
    private const LOG_DAYS = 365;
    public const FILES_DAY = 200;              // files one person may add in a day
    public const BYTES_DAY = 2_000_000_000;    // and their size
    private const TRIES_IP = 10;               // wrong sign-ins per address and 15 minutes
    private const TRIES_EMAIL = 30;            // per account and hour, from all addresses
    private const TRIES_ALL = 200;             // for all the accounts and an hour
    /** A hash no password opens: an unknown address takes the same time as a known one. */
    private const COST = 12;
    private const NO_HASH = '$2y$12$xWxkCd82kyejWgFyo.csMe69Plymosj8YEBJyMLRu5vDtvwRDuaPC';

    public function __construct(private App $app)
    {
        $app->store->db->exec("CREATE TABLE IF NOT EXISTS guests(id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NOT NULL, created INTEGER NOT NULL, ends INTEGER,
                status TEXT NOT NULL DEFAULT 'active', password TEXT NOT NULL DEFAULT '', invite TEXT NOT NULL DEFAULT '', invite_until INTEGER NOT NULL DEFAULT 0,
                totp TEXT NOT NULL DEFAULT '', totp_step INTEGER NOT NULL DEFAULT 0, last_in INTEGER);
            CREATE UNIQUE INDEX IF NOT EXISTS guests_email ON guests(email) WHERE status != 'removed';
            CREATE TABLE IF NOT EXISTS guest_folders(id INTEGER PRIMARY KEY, guest INTEGER NOT NULL, folder TEXT NOT NULL, can_add INTEGER NOT NULL DEFAULT 0, UNIQUE(guest, folder));
            CREATE TABLE IF NOT EXISTS guest_sessions(token TEXT PRIMARY KEY, guest INTEGER NOT NULL, created INTEGER NOT NULL, seen INTEGER NOT NULL, pending TEXT NOT NULL DEFAULT '');
            CREATE TABLE IF NOT EXISTS guest_log(id INTEGER PRIMARY KEY, guest INTEGER NOT NULL, ts INTEGER NOT NULL, ip TEXT NOT NULL, action TEXT NOT NULL, what TEXT NOT NULL DEFAULT '', bytes INTEGER NOT NULL DEFAULT 0);
            CREATE INDEX IF NOT EXISTS guest_log_guest ON guest_log(guest, ts);");
    }

    public function on(): bool { return $this->app->cfg->guests; }

    // ---- the owner's side ----

    /** Everyone invited, the removed ones left out, each with the folders opened to them. */
    public function all(): array
    {
        return array_map(fn($g) => $this->info($g), $this->q("SELECT * FROM guests WHERE status != 'removed' ORDER BY name COLLATE NOCASE, id")->fetchAll());
    }

    public function get(int $id): array
    {
        return $this->info($this->row($id));
    }

    private function row(int $id): array
    {
        return $this->q("SELECT * FROM guests WHERE id = ? AND status != 'removed'", [$id])->fetch() ?: throw new NotFound('No such person.');
    }

    /** An account as the app shows it: never a hash or a secret. */
    private function info(array $g): array
    {
        $ended = $g['ends'] !== null && (int)$g['ends'] < time();
        $state = $g['status'] === 'paused' ? 'paused' : ($ended ? 'ended' : ($g['password'] === '' ? 'invited' : 'active'));
        return ['id' => (int)$g['id'], 'name' => $g['name'], 'email' => $g['email'], 'created' => (int)$g['created'], 'ends' => $g['ends'] === null ? null : (int)$g['ends'], 'state' => $state,
            'code' => $g['totp'] !== '', 'invite_until' => $g['invite'] !== '' && (int)$g['invite_until'] > time() ? (int)$g['invite_until'] : null, 'last_in' => $g['last_in'] === null ? null : (int)$g['last_in'],
            'folders' => array_map(fn($f) => ['folder' => $f['folder'], 'add' => (bool)$f['can_add'], 'level' => $this->app->privacy()->folderLevel($f['folder'])], $this->folders((int)$g['id']))];
    }

    /** Invite someone to a folder. Returns the account and the link that opens it once (shown now, never again). */
    public function invite(string $name, string $email, string $folder, bool $add, int $days): array
    {
        $this->need();
        $name = mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/', ' ', $name)), 0, 80);
        if ($name === '') throw new \InvalidArgumentException('Give the person\'s name.');
        $email = mb_strtolower(trim($email));
        if (strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new \InvalidArgumentException('Give their email address: they sign in with it.');
        if ($this->q("SELECT 1 FROM guests WHERE email = ? AND status != 'removed'", [$email])->fetchColumn()) throw new \InvalidArgumentException('This address is already invited: open the folder to them from the list.');
        $ends = $this->ends($days);
        $folder = $this->openable($folder, $ends);
        $this->q('INSERT INTO guests(name, email, created, ends) VALUES(?,?,?,?)', [$name, $email, time(), $ends]);
        $id = (int)$this->app->store->db->lastInsertId();
        $this->q('INSERT INTO guest_folders(guest, folder, can_add) VALUES(?,?,?)', [$id, $folder, $add ? 1 : 0]);
        $this->log($id, 'invited', $folder . ($add ? ' (+)' : ''));
        return ['link' => $this->link($id), 'guest' => $this->get($id)];
    }

    /** A new link to choose a password: the first one lost or ended, the password or the phone lost. The old one stops working. */
    public function newLink(int $id): string
    {
        $this->need();
        $this->row($id);
        $this->q("UPDATE guests SET password = '' WHERE id = ?", [$id]); // lost may be stolen: what was lost opens nothing from now on
        $this->signOut($id);
        $this->log($id, 'link');
        return $this->link($id);
    }

    private function link(int $id): string
    {
        $token = self::token();
        $this->q('UPDATE guests SET invite = ?, invite_until = ? WHERE id = ?', [self::h($token), time() + self::INVITE_DAYS * 86400, $id]);
        return rtrim($this->app->shares()->baseUrl(), '/') . '/guest/join/' . $token;
    }

    /** Open a folder to someone, change what they may do in it, or close it ($add null). */
    public function setFolder(int $id, string $folder, ?bool $add): array
    {
        $this->need();
        $g = $this->row($id);
        if ($add === null) {
            $folder = Library::normalize($folder);
            if ($this->q('DELETE FROM guest_folders WHERE guest = ? AND folder = ?', [$id, $folder])->rowCount()) $this->log($id, 'closed', $folder);
            return $this->get($id);
        }
        // taking a right back always works, whatever the folder has become
        if ($add || !$this->q('SELECT 1 FROM guest_folders WHERE guest = ? AND folder = ?', [$id, Library::normalize($folder)])->fetchColumn()) $folder = $this->openable($folder, $g['ends'] === null ? null : (int)$g['ends']);
        else $folder = Library::normalize($folder);
        $this->q('INSERT INTO guest_folders(guest, folder, can_add) VALUES(?,?,?) ON CONFLICT(guest, folder) DO UPDATE SET can_add = excluded.can_add', [$id, $folder, $add ? 1 : 0]);
        $this->log($id, 'opened', $folder . ($add ? ' (+)' : ''));
        return $this->get($id);
    }

    /** Until when: $days from today, 0 = no end. */
    public function setEnd(int $id, int $days): array
    {
        $this->need();
        $this->row($id);
        $ends = $this->ends($days);
        if ($ends === null) foreach ($this->folders($id) as $f) $this->openable($f['folder'], null); // a date can always be set
        $this->q('UPDATE guests SET ends = ? WHERE id = ?', [$ends, $id]);
        $this->log($id, 'until', $ends ? date('Y-m-d', $ends) : '-');
        return $this->get($id);
    }

    /** Stop an access for now (signed out everywhere, at once), or give it back. */
    public function pause(int $id, bool $on): array
    {
        $this->row($id);
        $this->q('UPDATE guests SET status = ? WHERE id = ?', [$on ? 'paused' : 'active', $id]);
        if ($on) $this->signOut($id);
        $this->log($id, $on ? 'paused' : 'resumed');
        return $this->get($id);
    }

    /** End an access for good: the account, its folders and its sessions go; what it did stays in the journal, what it added in the library. */
    public function remove(int $id): void
    {
        $this->row($id);
        $this->q("UPDATE guests SET status = 'removed', password = '', invite = '', invite_until = 0, totp = '' WHERE id = ?", [$id]);
        $this->q('DELETE FROM guest_folders WHERE guest = ?', [$id]);
        $this->signOut($id);
        $this->log($id, 'removed');
    }

    /** What happened, newest first: one person's, or everyone's (the removed ones too). */
    public function journal(?int $id = null, int $limit = 200): array
    {
        return array_map(fn($r) => ['ts' => (int)$r['ts'], 'name' => $r['name'] ?? '?', 'email' => $r['email'] ?? '', 'ip' => $r['ip'], 'action' => $r['action'], 'what' => $r['what']],
            $this->q('SELECT l.*, g.name, g.email FROM guest_log l LEFT JOIN guests g ON g.id = l.guest' . ($id === null ? '' : ' WHERE l.guest = ?') . ' ORDER BY l.id DESC LIMIT ?', $id === null ? [$limit] : [$id, $limit])->fetchAll());
    }

    /** The folders someone invited can open now: what is written there is read outside. Always [] when the setting is off. */
    public function openFolders(): array
    {
        if (!$this->on()) return [];
        return array_column($this->q("SELECT DISTINCT f.folder FROM guest_folders f JOIN guests g ON g.id = f.guest WHERE g.status = 'active' AND (g.ends IS NULL OR g.ends > ?)", [time()])->fetchAll(), 'folder');
    }

    /** Whether someone invited reads this folder. */
    public function reads(string $folder): bool
    {
        foreach ($this->openFolders() as $f) if (self::inside($folder, $f)) return true;
        return false;
    }

    /** A folder renamed or moved: its openings follow. Inside Library::moveFolder's transaction. */
    public function folderMoved(string $from, string $to): void
    {
        [$w, $a] = Library::within($from);
        $this->q("UPDATE guest_folders SET folder = ? || substr(folder, ?) WHERE $w", [$to, mb_strlen($from) + 1, ...$a]);
    }

    /** A folder deleted: a new one of the same name is not opened to anyone. */
    public function folderDeleted(string $path): void
    {
        [$w, $a] = Library::within($path);
        $this->q("DELETE FROM guest_folders WHERE $w", $a);
    }

    /** Old sessions, and the journal after a year (with the removed accounts it no longer names). */
    public function purge(): void
    {
        $this->q('DELETE FROM guest_sessions WHERE seen < ? OR created < ?', [time() - self::SESSION_IDLE, time() - self::SESSION_MAX]);
        $this->q('DELETE FROM guest_log WHERE ts < ?', [time() - self::LOG_DAYS * 86400]);
        $this->q("DELETE FROM throttle WHERE k LIKE 'guest%' AND ts < ?", [time() - 86400]);
        $this->q("DELETE FROM guests WHERE status = 'removed' AND id NOT IN (SELECT guest FROM guest_log)");
    }

    /** Seal again the authenticator secrets not sealed with this server's key (Secrets::migrate). */
    public function reseal(): int
    {
        $n = 0;
        foreach ($this->q("SELECT id, totp FROM guests WHERE totp != ''")->fetchAll() as $r) {
            if (!Secrets::stale((string)$r['totp'])) continue;
            $this->q('UPDATE guests SET totp = ? WHERE id = ?', [Secrets::seal(Secrets::open((string)$r['totp'])), (int)$r['id']]); $n = 1;
        }
        return $n;
    }

    // ---- the invited person's side ----

    /** The account a link opens, while it can be used. */
    public function byInvite(string $token): ?array
    {
        if (!$this->on() || !preg_match('/^[A-Za-z0-9_-]{40,64}$/', $token)) return null;
        $g = $this->q("SELECT * FROM guests WHERE invite = ? AND invite_until > ? AND status = 'active'", [self::h($token), time()])->fetch();
        return $g && !self::over($g) ? $g : null;
    }

    /** Choose the password with the link, which then stops working. The authenticator is asked again if it is needed. Returns a session. */
    public function join(string $token, string $password): string
    {
        $g = $this->byInvite($token) ?? throw new \InvalidArgumentException('This invitation has ended or was already used. Ask for a new one.');
        if (mb_strlen($password) < self::MIN_PASSWORD) throw new \InvalidArgumentException('The password needs at least 12 characters.');
        if (strlen($password) > 1000 || str_contains(mb_strtolower($password), (string)$g['email'])) throw new \InvalidArgumentException('Choose another password.');
        $id = (int)$g['id'];
        $n = $this->q("UPDATE guests SET password = ?, invite = '', invite_until = 0, totp = '', totp_step = 0, last_in = ? WHERE id = ? AND invite = ? AND status = 'active'", [self::hash($password), time(), $id, self::h($token)])->rowCount();
        if ($n !== 1) throw new \InvalidArgumentException('This invitation has ended or was already used. Ask for a new one.');
        $this->signOut($id);
        $this->log($id, 'joined');
        $this->tell('{name} opened their invitation', $g);
        return $this->session($id);
    }

    /** Sign in. Returns a session; the same message whatever is wrong, until the password is right. */
    public function signIn(string $email, string $password, string $code): string
    {
        if (!$this->on()) throw new \InvalidArgumentException('Wrong address or password.');
        $email = mb_strtolower(trim($email));
        $auth = new Auth($this->app);
        $ip = 'guest-ip:' . Auth::clientIp(); $who = 'guest:' . hash('sha256', $email);
        $held = fn() => throw new \InvalidArgumentException('Too many attempts. Try again in a while.');
        $auth->hit($ip); // counted first: many tries at once are all counted
        if ($auth->count($ip, 900) > self::TRIES_IP) $held(); // and one address held back adds nothing to what holds the others
        $g = $this->q("SELECT * FROM guests WHERE email = ? AND status != 'removed'", [$email])->fetch() ?: null;
        $auth->hit($who); $auth->hit('guest:*');
        // an address this person signed in from lately is not held back by what others try
        $known = $g && $this->q("SELECT 1 FROM guest_log WHERE guest = ? AND ip = ? AND action IN ('in', 'joined') AND ts > ? LIMIT 1", [(int)$g['id'], Auth::clientIp(), time() - 30 * 86400])->fetchColumn();
        if (!$known && ($auth->count($who, 3600) > self::TRIES_EMAIL || $auth->count('guest:*', 3600) > self::TRIES_ALL)) $held();
        $ok = password_verify(self::pre($password), $g && $g['password'] !== '' ? (string)$g['password'] : self::NO_HASH);
        if (!$ok || !$g || $g['password'] === '') throw new \InvalidArgumentException('Wrong address or password.');
        if ($g['status'] !== 'active' || self::over($g)) throw new \InvalidArgumentException('This access has ended. Ask the person who invited you.');
        if ($g['totp'] !== '' && !$this->codeOk($g, Secrets::open((string)$g['totp']), $code)) throw new \InvalidArgumentException(trim($code) === '' ? 'Type the 6-digit code of your authenticator app too.' : 'Wrong code. Wait for the next one.');
        $auth->clear($ip); $auth->clear($who);
        $this->q('UPDATE guests SET last_in = ? WHERE id = ?', [time(), (int)$g['id']]);
        $this->log((int)$g['id'], 'in');
        return $this->session((int)$g['id']);
    }

    /** Who a session belongs to, asked at every request; null when it ended, or when the access did. */
    public function current(string $token): ?array
    {
        if (!$this->on() || !preg_match('/^[A-Za-z0-9_-]{40,64}$/', $token)) return null;
        $now = time();
        $g = $this->q("SELECT g.*, s.seen AS s_seen, s.pending AS s_pending FROM guest_sessions s JOIN guests g ON g.id = s.guest WHERE s.token = ? AND s.seen > ? AND s.created > ? AND g.status = 'active'",
            [self::h($token), $now - self::SESSION_IDLE, $now - self::SESSION_MAX])->fetch();
        if (!$g || self::over($g)) return null;
        if ($now - (int)$g['s_seen'] > 60) $this->q('UPDATE guest_sessions SET seen = ? WHERE token = ?', [$now, self::h($token)]);
        return $g;
    }

    public function leave(string $token): void { $this->q('DELETE FROM guest_sessions WHERE token = ?', [self::h($token)]); }

    /** What a form of the pages carries, tied to the session: another site cannot know it. */
    public static function formKey(string $token): string { return hash_hmac('sha256', 'guest-form', $token); }

    /** The secret to scan for the authenticator app, kept with the session until a code proves it works. */
    public function pendingCode(string $token, array $g): string
    {
        if ($g['totp'] !== '') throw new \InvalidArgumentException('The code is already on. If you lost your phone, ask for a new invitation.');
        if ($g['s_pending'] !== '') return Secrets::open((string)$g['s_pending']);
        $s = Auth::newSecret();
        $this->q('UPDATE guest_sessions SET pending = ? WHERE token = ?', [Secrets::seal($s), self::h($token)]);
        return $s;
    }

    /** Turn the code on. The other sessions of the account end: from now on each one passed it. */
    public function turnCodeOn(string $token, array $g, string $code): void
    {
        $secret = $this->pendingCode($token, $g); $id = (int)$g['id'];
        $auth = new Auth($this->app);
        $auth->hit("guest-code:$id");
        if ($auth->count("guest-code:$id", 900) > self::TRIES_IP) throw new \InvalidArgumentException('Too many attempts. Try again in a while.');
        if (!$this->codeOk($g, $secret, $code)) throw new \InvalidArgumentException('Wrong code. Wait for the next one.');
        if ($this->q("UPDATE guests SET totp = ? WHERE id = ? AND totp = ''", [Secrets::seal($secret), $id])->rowCount() !== 1) throw new \InvalidArgumentException('The code is already on. If you lost your phone, ask for a new invitation.');
        $this->q('DELETE FROM guest_sessions WHERE guest = ? AND token != ?', [$id, self::h($token)]);
        $this->q("UPDATE guest_sessions SET pending = '' WHERE token = ?", [self::h($token)]);
        $this->log($id, 'code');
        $this->tell('{name} turned on the sign-in code', $g);
    }

    /** The folders opened to someone: [{id, folder, can_add}]. */
    public function folders(int $guest): array
    {
        return $this->q('SELECT id, folder, can_add FROM guest_folders WHERE guest = ? ORDER BY folder COLLATE NOCASE', [$guest])->fetchAll();
    }

    /** Whether this person may see what is in this folder of the library now, by its level. */
    public function levelOk(array $g, string $folder): bool
    {
        return match ($this->app->privacy()->folderLevel($folder)) { 'internal' => true, 'confidential' => $g['totp'] !== '' && $g['ends'] !== null, default => false };
    }

    /**
     * A folder opened to this person ($opening: its id in folders()), or one below it. ['folder', 'root', 'add'], or null: not
     * theirs, not there any more, or at a level closed to them.
     */
    public function place(array $g, int $opening, string $sub = ''): ?array
    {
        $o = $this->q('SELECT folder, can_add FROM guest_folders WHERE id = ? AND guest = ?', [$opening, (int)$g['id']])->fetch();
        if (!$o) return null;
        $folder = Library::normalize($o['folder'] . '/' . $sub);
        if (!self::inside($folder, $o['folder']) || !$this->app->library()->exists($folder) || !$this->levelOk($g, $folder)) return null;
        return ['folder' => $folder, 'root' => $o['folder'], 'add' => (bool)$o['can_add'] && !Library::readonly($folder)];
    }

    /** A file, if it is in a folder opened to this person; null otherwise, as when it does not exist. */
    public function file(array $g, int $id): ?array
    {
        $f = $this->app->files()->get($id);
        if (!$f || !$this->levelOk($g, (string)$f['folder'])) return null;
        foreach ($this->folders((int)$g['id']) as $o) if (self::inside((string)$f['folder'], $o['folder'])) return $f;
        return null;
    }

    /** The files of a place and below it this person may see, as [id => size]. */
    public function below(array $g, string $folder): array
    {
        $out = []; $ok = [];
        foreach ($this->app->fileRepository()->below($folder) as $f) {
            if ($ok[$f['folder']] ??= $this->levelOk($g, (string)$f['folder'])) $out[(int)$f['id']] = (int)$f['size'];
        }
        return $out;
    }

    /** A file added by this person: always a new file, never the new content of one that is there; read as written by others. */
    public function add(array $g, array $place, string $tmp, string $name, string $type): int
    {
        if (!$place['add']) throw new \InvalidArgumentException('You can read this folder, not add to it.');
        $id = (int)$g['id']; $bytes = (int)filesize($tmp);
        $day = $this->q("SELECT COUNT(*) n, COALESCE(SUM(bytes), 0) b FROM guest_log WHERE guest = ? AND action = 'add' AND ts > ?", [$id, time() - 86400])->fetch();
        if ((int)$day['n'] >= self::FILES_DAY || (int)$day['b'] + $bytes > self::BYTES_DAY) throw new \InvalidArgumentException('Too many files for one day. Try again tomorrow.');
        $this->app->fileRepository()->hasGuestFiles();
        $quiet = (bool)$this->q("SELECT 1 FROM guest_log WHERE guest = ? AND action = 'add' AND ts > ? LIMIT 1", [$id, time() - 900])->fetchColumn();
        $was = Library::$by;
        Library::$by = 'guest: ' . $g['name'];
        try { $file = $this->app->files()->save($tmp, $name, $type, $place['folder'], false, 'guest'); } finally { Library::$by = $was; }
        $f = $this->app->files()->get($file);
        $this->log($id, 'add', Library::join($place['folder'], (string)($f['name'] ?? $name)), $bytes);
        if (!$quiet) $this->tell('{name} added a document', $g, Library::join($place['folder'], (string)($f['name'] ?? $name)), $this->app->privacy()->folderLevel($place['folder'])); // one notice for a batch
        return $file;
    }

    public function log(int $guest, string $action, string $what = '', int $bytes = 0): void
    {
        $this->q('INSERT INTO guest_log(guest, ts, ip, action, what, bytes) VALUES(?,?,?,?,?,?)', [$guest, time(), PHP_SAPI === 'cli' ? '' : Auth::clientIp(), $action, mb_substr($what, 0, 1000), $bytes]);
    }

    /** One heavy piece of work at a time for each person (a conversion, a zip): null while another runs. Released with the request. */
    public function turn(int $guest)
    {
        $h = fopen($this->app->cfg->dataDir . "/guest-$guest.lock", 'c');
        return $h && flock($h, LOCK_EX | LOCK_NB) ? $h : null;
    }

    /** What was opened; a player asks for a recording in many pieces, noted once in ten minutes. */
    public function opened(array $g, string $how, string $what, bool $piece): void
    {
        if ($piece && $this->q('SELECT 1 FROM guest_log WHERE guest = ? AND action = ? AND what = ? AND ts > ? LIMIT 1', [(int)$g['id'], $how, mb_substr($what, 0, 1000), time() - 600])->fetchColumn()) return;
        $this->log((int)$g['id'], $how, $what);
    }

    // ---- inside ----

    private function need(): void { if (!$this->on()) throw new \InvalidArgumentException('Inviting people is off: turn it on in Settings → Library.'); }

    private static function token(): string { return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); }
    private static function h(string $token): string { return hash('sha256', $token); }
    /** bcrypt reads 72 bytes and stops at a zero byte: the password goes through SHA-256 first, so that all of it counts. */
    private static function pre(string $password): string { return base64_encode(hash('sha256', $password, true)); }
    private static function hash(string $password): string { return password_hash(self::pre($password), PASSWORD_BCRYPT, ['cost' => self::COST]); }
    private static function over(array $g): bool { return $g['ends'] !== null && (int)$g['ends'] < time(); }
    private static function inside(string $folder, string $root): bool { return $folder === $root || str_starts_with($folder, rtrim($root, '/') . '/'); }

    private function ends(int $days): ?int
    {
        if (!in_array($days, self::DAYS, true)) throw new \InvalidArgumentException('days: 30, 90, 365 or 0 (no end)');
        return $days ? time() + $days * 86400 : null;
    }

    /** A folder that may be opened to someone until $ends, or why not. */
    private function openable(string $folder, ?int $ends): string
    {
        $folder = Library::normalize($folder);
        if ($folder === '/') throw new \InvalidArgumentException('The whole library cannot be opened: choose a folder.');
        if (!$this->app->library()->exists($folder)) throw new \InvalidArgumentException("No folder $folder.");
        $p = $this->app->privacy(); $strict = [$p->folderLevel($folder)];
        foreach ($p->strictSpaces() as $s) if ($s['folder'] !== '' && self::inside($s['folder'], $folder)) $strict[] = $s['privacy'];
        if (in_array('secret', $strict, true)) throw new \InvalidArgumentException('This folder is, or holds, a Secret space: it is not opened to anyone.');
        if ($ends === null && in_array('confidential', $strict, true)) throw new \InvalidArgumentException('This folder belongs to a Confidential space: choose an end date.');
        return $folder;
    }

    private function session(int $guest): string
    {
        $t = self::token();
        $this->q('INSERT INTO guest_sessions(token, guest, created, seen) VALUES(?,?,?,?)', [self::h($t), $guest, time(), time()]);
        return $t;
    }

    private function signOut(int $guest): void { $this->q('DELETE FROM guest_sessions WHERE guest = ?', [$guest]); }

    /** A code of the authenticator app, once each, one step of clock drift either way. */
    private function codeOk(array $g, string $secret, string $code): bool
    {
        $code = (string)preg_replace('/\s+/', '', $code);
        if ($secret === '' || !preg_match('/^\d{6}$/', $code)) return false;
        $now = intdiv(time(), 30);
        foreach ([0, -1, 1] as $d) {
            if (hash_equals(Auth::totp($secret, $now + $d), $code)) return $this->q('UPDATE guests SET totp_step = ? WHERE id = ? AND totp_step < ?', [$now + $d, (int)$g['id'], $now + $d])->rowCount() === 1;
        }
        return false;
    }

    private function tell(string $title, array $g, string $text = '', string $level = 'internal'): void
    {
        try { $this->app->notifier()->notify(I18n::t($this->app, $title, ['name' => $g['name']]), $text !== '' ? $text : (string)$g['email'], level: $level, type: 'security'); }
        catch (\Throwable $e) { Log::warn("guest notice: {$e->getMessage()}"); }
    }

    private function q(string $sql, array $args = []): \PDOStatement { return $this->app->store->q($sql, $args); }
}
