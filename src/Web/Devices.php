<?php
declare(strict_types=1);
namespace Talixio;

/** 1.102.0: the devices signed in, and the pairing of a phone by QR code. Each sign-in (password, pairing, a ticket from
 *  another assistant) is a device with its own name and last activity; its session carries the device's id, and a device
 *  signed out from the list is refused at its next request. A pairing code is shown by a signed-in device: one use, for
 *  PAIR_TTL seconds, kept as its hash; the phone that presents it becomes a device paired by that one. */
final class Devices
{
    public const PAIR_TTL = 120;
    public const IDLE = 60 * 60 * 24 * 30; // the session cookie's lifetime: a device unseen for longer has no session left
    /** The code written under the QR code, typed on a phone that cannot scan it: no 0/O, 1/I/L. */
    public const SHORT_LENGTH = 6;
    private const SHORT_SIGNS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
    /** Wrong short codes, from anywhere, before those shown stop working: 1 chance in 170 million to guess one. */
    public const SHORT_TRIES = 5;
    private const TOUCH = 300;            // the last activity is written at most every 5 minutes

    /** @param int $lasts seconds a sign-in lasts, whatever the activity (1.249.0, TALIXIO_SESSION_HOURS); 0 = no such limit */
    public function __construct(private Store $store, private int $lasts = 0)
    {
        $store->q('CREATE TABLE IF NOT EXISTS devices(id TEXT PRIMARY KEY, browser TEXT NOT NULL, os TEXT NOT NULL, via TEXT NOT NULL,
            by_dev TEXT NOT NULL DEFAULT \'\', created INTEGER NOT NULL, last INTEGER NOT NULL, ip TEXT NOT NULL DEFAULT \'\')');
        $store->q('CREATE TABLE IF NOT EXISTS pairings(id TEXT PRIMARY KEY, hash TEXT NOT NULL UNIQUE, by_dev TEXT NOT NULL, gen TEXT NOT NULL,
            expires INTEGER NOT NULL, used_by TEXT NOT NULL DEFAULT \'\')');
        $store->addColumn('pairings', 'short', "TEXT NOT NULL DEFAULT ''");
        $store->addColumn('pairings', 'tries', 'INTEGER NOT NULL DEFAULT 0');
    }

    /** A new device: $via is password, pair, link (a ticket from another assistant) or earlier (a session from before 1.102.0). */
    public function add(string $ua, string $via, string $by = '', string $ip = ''): string
    {
        $id = bin2hex(random_bytes(8));
        [$browser, $os] = self::describe($ua);
        $this->store->q('INSERT INTO devices(id, browser, os, via, by_dev, created, last, ip) VALUES(?,?,?,?,?,?,?,?)', [$id, $browser, $os, $via, $by, time(), time(), $ip]);
        return $id;
    }

    /** Is this device still signed in? Its last activity is noted on the way (at most every TOUCH seconds). */
    public function seen(string $id, string $ip = ''): bool
    {
        $d = $this->store->q('SELECT created, last FROM devices WHERE id = ?', [$id])->fetch();
        if (!$d) return false;
        if ($this->lasts > 0 && (int)$d['created'] <= time() - $this->lasts) { $this->revoke($id); return false; }
        if ((int)$d['last'] < time() - self::TOUCH) $this->store->q('UPDATE devices SET last = ?, ip = ? WHERE id = ?', [time(), $ip, $id]);
        return true;
    }

    /** The devices, the most recently active first; the ones unseen for longer than a session lasts are dropped. */
    public function list(): array
    {
        $this->store->q('DELETE FROM devices WHERE last < ?', [time() - max(self::IDLE, $this->lasts)]);
        if ($this->lasts > 0) $this->store->q('DELETE FROM devices WHERE created <= ?', [time() - $this->lasts]);
        return array_map(fn($d) => ['id' => $d['id'], 'browser' => $d['browser'], 'os' => $d['os'], 'via' => $d['via'], 'by' => $d['by_dev'],
            'created' => (int)$d['created'], 'last' => (int)$d['last'], 'ip' => $d['ip']],
            $this->store->q('SELECT * FROM devices ORDER BY last DESC, created DESC')->fetchAll());
    }

    public function get(string $id): ?array
    {
        foreach ($this->list() as $d) if ($d['id'] === $id) return $d;
        return null;
    }

    /** @return string[] the devices of this browser and system, whatever they are called */
    public function ids(string $browser, string $os): array
    {
        return array_column($this->store->q('SELECT id FROM devices WHERE browser = ? AND os = ? AND last >= ?', [$browser, $os, time() - self::IDLE])->fetchAll(), 'id');
    }

    public function revoke(string $id): bool
    {
        $this->store->q("DELETE FROM pairings WHERE by_dev = ? AND used_by = ''", [$id]); // its codes not used yet go with it
        return $this->store->q('DELETE FROM devices WHERE id = ?', [$id])->rowCount() > 0;
    }

    /** Signs out every device but this one; how many went. */
    public function revokeOthers(string $keep): int
    {
        $this->store->q("DELETE FROM pairings WHERE by_dev != ? AND used_by = ''", [$keep]);
        return $this->store->q('DELETE FROM devices WHERE id != ?', [$keep])->rowCount();
    }

    /** A pairing code shown by device $by, valid for this password generation only. */
    public function pair(string $by, string $gen): array
    {
        $this->store->q('DELETE FROM pairings WHERE expires < ?', [time() - 3600]);
        do $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); while ($token[0] === '-'); // pasted in a command, it would be read as an option
        $id = bin2hex(random_bytes(8)); $expires = time() + self::PAIR_TTL;
        $short = '';
        for ($i = 0; $i < self::SHORT_LENGTH; $i++) $short .= self::SHORT_SIGNS[random_int(0, strlen(self::SHORT_SIGNS) - 1)];
        $this->store->q('INSERT INTO pairings(id, hash, short, by_dev, gen, expires) VALUES(?,?,?,?,?,?)', [$id, hash('sha256', $token), hash('sha256', $short), $by, $gen, $expires]);
        return ['id' => $id, 'token' => $token, 'short' => $short, 'expires' => $expires];
    }

    /** The pairing a code opens. A wrong short code counts against every one that is shown: SHORT_TRIES, then they only scan. */
    private function pairing(string $code): array|false
    {
        if (strlen($code) !== self::SHORT_LENGTH) return $this->store->q('SELECT id, by_dev FROM pairings WHERE hash = ?', [hash('sha256', $code)])->fetch();
        $p = $this->store->q("SELECT id, by_dev FROM pairings WHERE short = ? AND used_by = '' AND expires >= ? AND tries < ? ORDER BY expires DESC LIMIT 1",
            [hash('sha256', strtoupper($code)), time(), self::SHORT_TRIES])->fetch();
        if (!$p) $this->store->q("UPDATE pairings SET tries = tries + 1 WHERE used_by = '' AND expires >= ?", [time()]);
        return $p;
    }

    /** The phone presents the code: a new device paired by the one that showed it, or null (unknown, used, expired, from a
     *  device signed out since, or from before a password change). The code is taken in one statement: it works once. */
    public function claim(string $token, string $gen, string $ua, string $ip = ''): ?string
    {
        if ($token === '' || strlen($token) > 200) return null;
        $p = $this->pairing($token);
        if (!$p || $this->store->q('SELECT 1 FROM devices WHERE id = ?', [$p['by_dev']])->fetchColumn() === false) return null;
        $dev = bin2hex(random_bytes(8));
        $won = $this->store->q("UPDATE pairings SET used_by = ? WHERE id = ? AND used_by = '' AND expires >= ? AND gen = ?", [$dev, $p['id'], time(), $gen])->rowCount() === 1;
        if (!$won) return null;
        [$browser, $os] = self::describe($ua);
        $this->store->q('INSERT INTO devices(id, browser, os, via, by_dev, created, last, ip) VALUES(?,?,?,?,?,?,?,?)', [$dev, $browser, $os, 'pair', $p['by_dev'], time(), time(), $ip]);
        return $dev;
    }

    /** What became of a code, as seen by the device that showed it: waiting, done (with the phone) or expired. */
    public function pairState(string $id, string $by): ?array
    {
        $p = $this->store->q('SELECT * FROM pairings WHERE id = ? AND by_dev = ?', [$id, $by])->fetch();
        if (!$p) return null;
        if ($p['used_by'] !== '') return ['state' => 'done', 'device' => $this->get($p['used_by'])];
        return ['state' => (int)$p['expires'] < time() ? 'expired' : 'waiting', 'expires' => (int)$p['expires']];
    }

    /** [browser, system] read from a User-Agent, for a name such as « Chrome on Android »; empty when unknown. */
    public static function describe(string $ua): array
    {
        $browser = match (true) {
            str_starts_with($ua, 'Talia/') => 'Talia', // the Android app (android/)
            str_contains($ua, 'Edg/') || str_contains($ua, 'EdgA/') || str_contains($ua, 'EdgiOS/') => 'Edge',
            str_contains($ua, 'SamsungBrowser/') => 'Samsung Internet',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS/') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => '',
        };
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'Mac',
            str_contains($ua, 'Linux') => 'Linux',
            default => '',
        };
        return [$browser, $os];
    }
}
