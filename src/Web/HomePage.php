<?php
declare(strict_types=1);
namespace Talixio;

/**
 * « Today » (1.236.0): what the page needs besides the requests and the coding sessions, which have their own routes. One
 * answer read from the database only, never from the network, so that the page opens at once: the agent team and the
 * calendar are asked for afterwards. Read only.
 */
final class HomePage
{
    private const LATE = 3, DONE = 5, NEXT = 3;

    public function __construct(private App $app) {}

    public function data(?int $now = null): array
    {
        $now ??= time();
        $midnight = strtotime('today', $now);
        return ['tasks' => $this->tasks($now, $midnight), 'jobs' => $this->jobs(), 'finished' => $this->finished($midnight), 'routines' => $this->routines($now),
            'budget' => array_intersect_key($this->app->budget()->status(), array_flip(['today', 'daily_limit', 'state'])),
            'changed' => Privacy::forPerson(fn() => count(array_filter($this->app->library()->recent(168, false), fn($r) => $r['unseen'])))];
    }

    /** Today's tasks (dated today, or in progress), those late (the first few and their number), and what was done today. */
    private function tasks(int $now, int $midnight): array
    {
        $day = date('Y-m-d', $now);
        $board = $this->app->board();
        $all = $board->list(['global' => true, 'done_days' => 1]);
        $done = array_filter($all, fn($c) => $c['status'] === 'done');
        $open = array_filter($all, fn($c) => !in_array($c['status'], ['done', 'idea'], true));
        $on = fn($c) => $c['due_date'] === $day || ($c['start_date'] ?? null) === $day;
        $late = array_values(array_filter($open, fn($c) => $c['due_date'] !== null && $c['due_date'] < $day && !$on($c)));
        $today = array_values(array_filter($open, fn($c) => $on($c) || ($c['status'] === 'doing' && !in_array($c, $late, true))));
        $brief = fn($c) => $board->brief($c) + ['start_time' => $c['start_time'] ?? null, 'end_time' => $c['end_time'] ?? null];
        return ['today' => array_map($brief, $today), 'late' => array_map($brief, array_slice($late, 0, self::LATE)), 'late_count' => count($late),
            'done' => count(array_filter($done, fn($c) => (int)$c['done_at'] >= $midnight))];
    }

    /** The assistant's own background work, running first. */
    private function jobs(): array
    {
        return $this->app->store->q("SELECT id, title, status, created, started FROM jobs WHERE status IN ('running', 'queued') AND archived = 0 ORDER BY status = 'queued', id LIMIT 12")->fetchAll();
    }

    private function finished(int $midnight): array
    {
        return $this->app->store->q("SELECT id, title, status, finished FROM jobs WHERE status IN ('done', 'failed') AND finished >= ? AND archived = 0 ORDER BY finished DESC LIMIT ?", [$midnight, self::DONE])->fetchAll();
    }

    /** The routines that run next, within a day. */
    private function routines(int $now): array
    {
        return $this->app->store->q('SELECT id, title, prompt, next_run FROM tasks WHERE enabled = 1 AND next_run BETWEEN ? AND ? ORDER BY next_run LIMIT ?', [$now, $now + 86400, self::NEXT])->fetchAll();
    }
}
