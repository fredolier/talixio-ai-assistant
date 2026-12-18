<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The gestures only you make (1.129.0, J3-6; PRD R194): a push, a merge, a label, a deploy, a script on a machine. An agent
 * session (« sh agent-hook.sh gesture … ») or the assistant (gesture_prepare) prepares one: the exact command, the machine,
 * the pipeline's link. Nothing here runs it, by voice or otherwise: it is written down, reminded when it is due (a notice,
 * then « qu'est-ce qui m'attend ? » and the morning point), read aloud by « lis-moi le geste » (the command stays on the
 * screen), and marked done by you (« geste fait », or the button).
 */
final class Gestures
{
    public const KINDS = ['push', 'merge', 'label', 'deploy', 'script', 'other'];
    /** How long after a gesture is read « geste fait » marks it: the time to go and do it. */
    public const DONE_WINDOW = 1800;
    /** The due time of a gesture that waits for a watcher's event (1.137.0): set to now when the watcher fires. */
    public const ON_EVENT = 4102444800;
    /** Waiting gestures kept at most: an agent that loops cannot fill the list. */
    public const MAX_WAITING = 100;

    public function __construct(private App $app)
    {
        $app->store->db->exec("CREATE TABLE IF NOT EXISTS gestures(id INTEGER PRIMARY KEY, created INTEGER NOT NULL, kind TEXT NOT NULL,
            title TEXT NOT NULL, command TEXT NOT NULL DEFAULT '', machine TEXT NOT NULL DEFAULT '', link TEXT NOT NULL DEFAULT '',
            project TEXT NOT NULL DEFAULT '', source TEXT NOT NULL DEFAULT '', due INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'waiting', reminded INTEGER NOT NULL DEFAULT 0, done_at INTEGER NOT NULL DEFAULT 0)");
        // 1.137.0: a gesture can wait for a watcher's event (the pipeline green) instead of a time
        if (!in_array('watch', array_column($app->store->q('PRAGMA table_info(gestures)')->fetchAll(), 'name'), true))
            $app->store->db->exec('ALTER TABLE gestures ADD COLUMN watch INTEGER NOT NULL DEFAULT 0');
    }

    /**
     * Writes a gesture down. $g: kind, title, command, machine, link (http(s) only), project, due (a time; 0 or past: now).
     * The same command for the same machine while it waits is that gesture (its due time moves to the earlier one).
     */
    public function prepare(array $g, string $source): array
    {
        $kind = in_array($g['kind'] ?? '', self::KINDS, true) ? $g['kind'] : 'other';
        $command = trim(mb_substr(str_replace("\r", '', (string)($g['command'] ?? '')), 0, 2000));
        $title = trim(mb_substr(preg_replace('/\s+/u', ' ', (string)($g['title'] ?? '')), 0, 200));
        if ($title === '') $title = trim(mb_substr(preg_replace('/\s+/u', ' ', $command), 0, 120));
        if ($title === '') throw new \InvalidArgumentException('A gesture needs a title or a command.');
        $machine = trim(mb_substr(preg_replace('/[\x00-\x1f]/u', '', (string)($g['machine'] ?? '')), 0, 80));
        $link = trim((string)($g['link'] ?? ''));
        if ($link !== '' && !preg_match('~^https?://[^\s<>"]{1,2000}$~i', $link)) $link = ''; // a link, never javascript: or data:
        $project = trim(mb_substr(preg_replace('/[\x00-\x1f]/u', '', (string)($g['project'] ?? '')), 0, 120));
        $due = max(0, (int)($g['due'] ?? 0));
        $watch = 0;
        if (($on = trim((string)($g['on'] ?? ''))) !== '') { // « when the pipeline is green »: due when that watcher fires
            $w = $this->app->watchers()->find($on) ?? throw new \InvalidArgumentException(I18n::t($this->app, 'No watcher named « {name} » (Automations → Watchers).', ['name' => mb_substr($on, 0, 80)]));
            $watch = $w['id']; $due = self::ON_EVENT;
        }
        $st = $this->app->store;
        $same = $st->q("SELECT * FROM gestures WHERE status = 'waiting' AND command = ? AND machine = ? AND title = ? ORDER BY id DESC LIMIT 1", [$command, $machine, $title])->fetch();
        if ($same) {
            if ($due < (int)$same['due']) $st->q('UPDATE gestures SET due = ? WHERE id = ?', [$due, $same['id']]);
            return $this->get((int)$same['id']);
        }
        if ((int)$st->q("SELECT COUNT(*) FROM gestures WHERE status = 'waiting'")->fetchColumn() >= self::MAX_WAITING)
            throw new \InvalidArgumentException('Too many gestures wait already: mark some done first.');
        $st->q('INSERT INTO gestures(created, kind, title, command, machine, link, project, source, due, watch) VALUES(?,?,?,?,?,?,?,?,?,?)',
            [time(), $kind, $title, $command, $machine, $link, $project, mb_substr($source, 0, 120), $due, $watch]);
        $id = (int)$st->db->lastInsertId();
        $this->remind(); // due now: the notice goes at once
        return $this->get($id);
    }

    public function get(int $id): ?array
    {
        $g = $this->app->store->q('SELECT * FROM gestures WHERE id = ?', [$id])->fetch();
        return $g ? $this->named(self::row($g)) : null;
    }

    /** The name of the watcher a gesture waits for, shown on its card. */
    private function named(array $g): array
    {
        $g['on'] = $g['watch'] ? (string)($this->app->store->q('SELECT name FROM watchers WHERE id = ?', [$g['watch']])->fetchColumn() ?: '') : '';
        return $g;
    }

    /** A watcher fired (1.137.0): the gestures that wait for it are due now, and reminded. */
    public function onEvent(int $watcher): int
    {
        $n = $this->app->store->q("UPDATE gestures SET due = ? WHERE watch = ? AND status = 'waiting' AND due > ?", [time(), $watcher, time()])->rowCount();
        if ($n) $this->remind();
        return $n;
    }

    private static function row(array $g): array
    {
        return ['id' => (int)$g['id'], 'created' => (int)$g['created'], 'kind' => $g['kind'], 'title' => $g['title'], 'command' => $g['command'],
            'machine' => $g['machine'], 'link' => $g['link'], 'project' => $g['project'], 'source' => $g['source'], 'due' => (int)$g['due'],
            'status' => $g['status'], 'reminded' => (int)$g['reminded'], 'done_at' => (int)$g['done_at'], 'watch' => (int)($g['watch'] ?? 0)];
    }

    /** The gestures that wait and are due (or all that wait, with $all), the earliest first. */
    public function waiting(bool $all = false): array
    {
        $rows = $this->app->store->q("SELECT * FROM gestures WHERE status = 'waiting'" . ($all ? '' : ' AND due <= ?') . ' ORDER BY due, id', $all ? [] : [time()])->fetchAll();
        return array_map(fn($r) => $this->named(self::row($r)), $rows);
    }

    /** The last ones done or dropped, for the list on Talia's screen. */
    public function recent(int $n = 10): array
    {
        return array_map([self::class, 'row'], $this->app->store->q("SELECT * FROM gestures WHERE status != 'waiting' ORDER BY done_at DESC, id DESC LIMIT " . max(1, min(50, $n)))->fetchAll());
    }

    /** Marks a gesture done (you did it) or dropped (not to be done). */
    public function close(int $id, bool $done = true): ?array
    {
        $this->app->store->q("UPDATE gestures SET status = ?, done_at = ? WHERE id = ? AND status = 'waiting'", [$done ? 'done' : 'dropped', time(), $id]);
        return $this->get($id);
    }

    /** One notice for each gesture that has come due and was not reminded yet (the worker, and each new gesture). */
    public function remind(): int
    {
        $n = 0;
        foreach ($this->app->store->q("SELECT * FROM gestures WHERE status = 'waiting' AND reminded = 0 AND due <= ? ORDER BY due, id LIMIT 20", [time()])->fetchAll() as $g) {
            $this->app->store->q('UPDATE gestures SET reminded = ? WHERE id = ?', [time(), $g['id']]);
            $where = trim(($g['machine'] !== '' ? I18n::t($this->app, 'on {machine}', ['machine' => $g['machine']]) : '') . ($g['project'] !== '' ? " ({$g['project']})" : ''));
            $text = trim($where . "\n" . $g['command'] . ($g['link'] !== '' ? "\n" . $g['link'] : ''));
            try { $this->app->notifier()->notify(I18n::t($this->app, 'Only you can do this: {title}', ['title' => $g['title']]), $text, type: 'reminder'); $n++; }
            catch (\Throwable $e) { Log::info('gestures: notice failed: ' . $e->getMessage()); }
        }
        return $n;
    }

    /** « lis-moi le geste »: the earliest due gesture in one sentence; the command stays on the screen. */
    public function readNext(string $channel): array
    {
        $all = $this->waiting();
        if (!$all) return ['say' => I18n::t($this->app, 'No gesture waits for you.'), 'card' => null];
        $g = $all[0];
        $this->app->store->set("talia.gesture.$channel", $g['id'] . ':' . time());
        $kind = match ($g['kind']) { 'push' => I18n::t($this->app, 'a push'), 'merge' => I18n::t($this->app, 'a merge'), 'label' => I18n::t($this->app, 'a label'),
            'deploy' => I18n::t($this->app, 'a deploy'), 'script' => I18n::t($this->app, 'a script to run'), default => I18n::t($this->app, 'a gesture') };
        $say = I18n::t($this->app, 'Only you can do this: {title}. It is {kind}', ['title' => rtrim($g['title'], ' .'), 'kind' => $kind])
            . ($g['machine'] !== '' ? ' ' . I18n::t($this->app, 'on {machine}', ['machine' => $g['machine']]) : '') . '. '
            . ($g['command'] !== '' ? I18n::t($this->app, 'The command is on the screen.') . ' ' : '')
            . I18n::t($this->app, 'Say « gesture done » once it is done.');
        $more = count($all) - 1;
        if ($more > 0) $say .= ' ' . I18n::t($this->app, '({n} more after this one.)', ['n' => $more]);
        return ['say' => $say, 'card' => $g];
    }

    /** « geste fait »: marks the gesture read last on this channel, if read within DONE_WINDOW. */
    public function doneSaid(string $channel): string
    {
        [$id, $at] = array_map('intval', explode(':', $this->app->store->get("talia.gesture.$channel", '0:0')) + [1 => 0]);
        $g = $id ? $this->get($id) : null;
        if (!$g || $g['status'] !== 'waiting' || $at < time() - self::DONE_WINDOW) return I18n::t($this->app, 'Which gesture? Say « read me the gesture » first.');
        $this->close($id);
        $this->app->store->set("talia.gesture.$channel", '');
        $left = count($this->waiting());
        return I18n::t($this->app, 'Marked done: {title}.', ['title' => rtrim($g['title'], ' .')]) . ($left ? ' ' . I18n::t($this->app, '{n} gesture(s) left.', ['n' => $left]) : '');
    }
}
