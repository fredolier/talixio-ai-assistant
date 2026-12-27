<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Notices that wait before they ring (1.289.0): the news of the agents, grouped, and at night all that can wait for the
 * morning. The app's bell has each of them at once; what is read there meanwhile is not sent. Nothing is held while the
 * worker is off: it is the one that sends what waits.
 */
final class HeldNotices
{
    public const EVERY = 60;
    /** What rings at any hour: security, and the reminders, whose hour the person chose. */
    private const AT_NIGHT = ['security', 'reminder', 'test'];
    private const WORKER_OFF = 90;
    private const LINES = 8, TO_ACT = 3600;

    public function __construct(private App $app)
    {
        $app->store->db->exec('CREATE TABLE IF NOT EXISTS notices_held(id INTEGER PRIMARY KEY, notice INTEGER NOT NULL, type TEXT NOT NULL, title TEXT NOT NULL, text TEXT NOT NULL,
            url TEXT NOT NULL, space INTEGER NOT NULL, buttons TEXT NOT NULL, created INTEGER NOT NULL)');
    }

    /** $before: the hour after which the person can do nothing about it any more; it rings now when the morning would leave them less than an hour. */
    public function holds(string $type, ?int $now = null, int $before = 0): bool
    {
        $now ??= time();
        if ($now - (int)$this->app->store->get('worker_seen', '0') > self::WORKER_OFF) return false;
        if ($before > 0 && ($before - self::TO_ACT <= $now || $this->night($before - self::TO_ACT))) return false;
        return ($type === 'news' && $this->app->cfg->notifyGroup > 0) || (!in_array($type, self::AT_NIGHT, true) && $this->night($now));
    }

    /** Whether this is the quiet part of the day, « 23-8 » in the settings; the hours may cross midnight. */
    public function night(int $now): bool
    {
        if (!preg_match(Config::NIGHT, $this->app->cfg->notifyNight, $m)) return false;
        [$from, $to, $h] = [(int)$m[1], (int)$m[2], (int)date('G', $now)];
        return $from <= $to ? $h >= $from && $h < $to : $h >= $from || $h < $to;
    }

    /** $title, $text: as they may leave the app (Notifier has taken the content out of a confidential one). */
    public function add(int $notice, string $type, string $title, string $text, string $url, int $space, array $buttons): void
    {
        $this->app->store->q('INSERT INTO notices_held(notice, type, title, text, url, space, buttons, created) VALUES(?,?,?,?,?,?,?,?)',
            [$notice, $type, $title, mb_substr($text, 0, 4000), $url, $space, (string)json_encode($buttons), time()]);
    }

    /** Sends what waited long enough: as soon as something is due, all of it, one message for each set of channels. @return int messages sent */
    public function send(?int $now = null): int
    {
        $now ??= time(); $st = $this->app->store;
        $st->q('DELETE FROM notices_held WHERE notice NOT IN (SELECT id FROM notifications WHERE read_at IS NULL)'); // read in the app meanwhile
        if ($this->night($now)) return 0;
        $rows = $st->q('SELECT * FROM notices_held ORDER BY type = \'news\', id')->fetchAll(); // what waits for the person first
        $due = array_filter($rows, fn($r) => $r['type'] !== 'news' || (int)$r['created'] <= $now - 60 * $this->app->cfg->notifyGroup);
        if (!$due) return 0;
        $st->q('DELETE FROM notices_held WHERE id <= ?', [max(array_map('intval', array_column($rows, 'id')))]); // before they leave: said twice is worse than a bell not rung
        $routes = $this->app->notifier()->routes(); $sets = [];
        foreach ($rows as $r) $sets[implode('+', $routes[$r['type']] ?? $routes['system'])][] = $r;
        foreach ($sets as $set) $this->one($set);
        return count($sets);
    }

    /** Takes out of what waits the notices another message of this type stands for: those that go to the same channels. Security and the system's still ring. @return int how many */
    public function takeAs(string $type): int
    {
        $routes = $this->app->notifier()->routes();
        $types = array_values(array_filter(['approval', 'agent', 'news'], fn($k) => ($routes[$k] ?? []) === ($routes[$type] ?? null)));
        if (!$types) return 0;
        $this->app->store->q('DELETE FROM notices_held WHERE notice NOT IN (SELECT id FROM notifications WHERE read_at IS NULL)'); // read in the app meanwhile
        return $this->app->store->q('DELETE FROM notices_held WHERE type IN (' . implode(',', array_fill(0, count($types), '?')) . ')', $types)->rowCount();
    }

    private function one(array $rows): void
    {
        $r = $rows[0];
        if (count($rows) === 1) { $this->app->notifier()->deliver($r['type'], $r['title'], $r['text'], (int)$r['space'], $r['url'], json_decode($r['buttons'], true) ?: []); return; }
        // a notice without content has the assistant's name for a title: where to look says more
        $lines = array_map(fn($r) => '- ' . ($r['title'] === $this->app->cfg->name ? $r['text'] : $r['title']), array_slice($rows, 0, self::LINES));
        if (($more = count($rows) - self::LINES) > 0) $lines[] = I18n::t($this->app, '- and {n} more, in the app', ['n' => $more]);
        $asks = count(array_filter($rows, fn($r) => $r['type'] !== 'news'));
        $this->app->notifier()->deliver($r['type'], $asks ? I18n::t($this->app, '{n} notices, {asks} to look at first', ['n' => count($rows), 'asks' => $asks]) : I18n::t($this->app, '{n} news of your agents', ['n' => count($rows)]),
            implode("\n", $lines), 0, '#notifications');
    }
}
