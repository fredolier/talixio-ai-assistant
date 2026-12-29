<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What the assistant asks of a PC where Talia is open (1.330.0). The PC calls the assistant, never the other way round: it
 * comes for its orders every two seconds, while the person lets it (a switch on the PC) and the session is unlocked. An order
 * is taken once, by the one device it is for, and is never carried out late: past TTL it is over. The PC keeps its own list of
 * what it accepts (desktop/, Gestures.kt) and refuses the rest, whatever this server asks.
 */
final class PcOrders
{
    /** A PC heard this many seconds ago is there: it comes every two seconds. */
    private const READY = 10;
    /** Its visits are written this often, not at each one. */
    private const TOUCH = 4;
    /** An order nobody took within this many seconds is over. */
    private const TTL = 10;
    private const WAIT_MS = 8000;
    private const LOOK_MS = 150;
    private const KEEP = 86400;
    public const MOST_NAMES = 5;
    private const NAME_LENGTH = 120;
    /** What a PC may answer. */
    private const STATES = ['done', 'refused', 'missing', 'several', 'failed'];

    public function __construct(private Store $store, private int $waitMs = self::WAIT_MS)
    {
        $store->q("CREATE TABLE IF NOT EXISTS pc_ready(dev TEXT PRIMARY KEY, name TEXT NOT NULL, seen INTEGER NOT NULL)");
        $store->q("CREATE TABLE IF NOT EXISTS pc_orders(id INTEGER PRIMARY KEY AUTOINCREMENT, dev TEXT NOT NULL, gesture TEXT NOT NULL,
            state TEXT NOT NULL DEFAULT 'waiting', names TEXT NOT NULL DEFAULT '[]', created INTEGER NOT NULL)");
    }

    /** The PC $dev comes: it says what became of its orders, and takes the new ones, unless it says it takes none ($takes: turned off, or locked). */
    public function visit(string $dev, string $userAgent, array $results, bool $takes): array
    {
        foreach (array_slice($results, 0, self::MOST_NAMES) as $r) if (is_array($r)) $this->answered($dev, $r);
        if (!$takes) { $this->store->q('DELETE FROM pc_ready WHERE dev = ?', [$dev]); return []; }
        $this->here($dev, self::nameIn($userAgent));
        $orders = [];
        foreach ($this->store->q("SELECT id, gesture FROM pc_orders WHERE dev = ? AND state = 'waiting' AND created > ? ORDER BY id", [$dev, time() - self::TTL])->fetchAll() as $o) {
            if ($this->store->q("UPDATE pc_orders SET state = 'taken' WHERE id = ? AND state = 'waiting'", [$o['id']])->rowCount() === 1)
                $orders[] = ['id' => (int)$o['id']] + (array)json_decode((string)$o['gesture'], true);
        }
        return $orders;
    }

    private function here(string $dev, string $name): void
    {
        $was = $this->store->q('SELECT name, seen FROM pc_ready WHERE dev = ?', [$dev])->fetch();
        if ($was && $was['name'] === $name && (int)$was['seen'] > time() - self::TOUCH) return;
        $this->store->q('INSERT OR REPLACE INTO pc_ready(dev, name, seen) VALUES(?,?,?)', [$dev, $name, time()]);
    }

    /** Only for an order this device took, once. */
    private function answered(string $dev, array $r): void
    {
        $state = in_array($r['state'] ?? null, self::STATES, true) ? $r['state'] : 'failed';
        $names = array_map(fn($n) => str_replace("\n", ' ', AgentNetwork::clean($n, self::NAME_LENGTH)), array_filter(array_slice((array)($r['names'] ?? []), 0, self::MOST_NAMES), 'is_string'));
        $this->store->q("UPDATE pc_orders SET state = ?, names = ? WHERE id = ? AND dev = ? AND state = 'taken'",
            [$state, json_encode(array_values($names), JSON_UNESCAPED_UNICODE), (int)($r['id'] ?? 0), $dev]);
    }

    /** Is a PC with Talia signed in? The tools exist only then. */
    public function known(): bool { return $this->devices() !== []; }

    /** @return array<string,string> the PCs that take orders now: device => name, the last heard first */
    public function ready(): array
    {
        $names = array_column($this->store->q('SELECT dev, name FROM pc_ready WHERE seen > ? ORDER BY seen DESC', [time() - self::READY])->fetchAll(), 'name', 'dev');
        return array_intersect_key($names, array_flip($this->devices()));
    }

    /** @return string[] the devices signed in that are Talia for Windows */
    private function devices(): array { return (new Devices($this->store))->ids('Talia', 'Windows'); }

    /** Asks this PC for a gesture and waits for its answer: [state, names]. « late »: it did not come for it; « silent »: it took it and said nothing. */
    public function ask(string $dev, array $gesture): array
    {
        $this->store->q('DELETE FROM pc_orders WHERE created < ?', [time() - self::KEEP]);
        $this->store->q('INSERT INTO pc_orders(dev, gesture, created) VALUES(?,?,?)', [$dev, json_encode($gesture, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), time()]);
        $id = (int)$this->store->db->lastInsertId();
        for ($left = $this->waitMs; $left > 0; $left -= self::LOOK_MS) {
            usleep(self::LOOK_MS * 1000);
            $o = $this->store->q('SELECT state, names FROM pc_orders WHERE id = ?', [$id])->fetch();
            if (in_array($o['state'] ?? '', self::STATES, true)) return [$o['state'], json_decode((string)$o['names'], true)];
        }
        $over = $this->store->q("UPDATE pc_orders SET state = 'late' WHERE id = ? AND state = 'waiting'", [$id])->rowCount() === 1; // it can no longer be taken
        return [$over ? 'late' : 'silent', []];
    }

    /** The PC's name, as Talia gives it: « Talia/1.330.0 (Windows 11; OFFICE) ». */
    private static function nameIn(string $userAgent): string
    {
        return preg_match('/^Talia\/\S+ \(Windows[^;)]*; ([^)]{1,60})\)/', $userAgent, $m) ? trim($m[1]) : 'PC';
    }
}
