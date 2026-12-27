<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The morning point (1.302.0, docs/design/projects.md): once a day, one notification says what waits for the person and
 * what their agents did alone since the evening before; it opens Projects, where each question is answered on the spot.
 * No model is called. The notification holds numbers only: it is read on a locked phone. The notices the night held that
 * it stands for do not ring beside it; they stay in the app's bell, and it says so.
 */
final class MorningPoint
{
    /** What was done « alone »: since this hour, the evening before. */
    public const EVENING = 19;
    /** Shown on the page until this hour. */
    public const NOON = 12;
    /** A server switched on later than this after the hour asked for says nothing: the day has begun without it. */
    private const LATE = 3 * 3600;
    private const TOLD = 'morning.told';
    private const WORDS = 280;

    public function __construct(private App $app) {}

    /** @return bool whether the point was sent */
    public function tick(?int $now = null): bool
    {
        $now ??= time(); $at = $this->app->cfg->morningAt; $day = date('Y-m-d', $now); $st = $this->app->store;
        if ($at === '' || $st->get(self::TOLD) === $day || !$this->agents()) return false;
        $due = (int)strtotime("$day $at");
        if ($now < $due || $this->app->heldNotices()->night($now)) return false;
        $st->set(self::TOLD, $day); // before it leaves: said twice is worse than once missed
        if ($now > $due + self::LATE) return false;
        $waits = $this->waits($now); $night = $this->nightText($now);
        if (!$waits && $night === '') return false;
        $held = $this->app->heldNotices()->takeAs('agent');
        $text = implode(' ', array_filter([$night, $held ? $this->t($held === 1 ? '1 notice of the night is in the bell.' : '{n} notices of the night are in the bell.', ['n' => $held]) : '']));
        $this->app->notifier()->notify($this->t(match (true) { !$waits => 'Your morning point: nothing waits for you', $waits === 1 => 'Your morning point: 1 thing waits for you', default => 'Your morning point: {n} things wait for you' }, ['n' => $waits]),
            $text ?: $this->t('Open it to answer on the spot.'), type: 'agent', url: '#projects');
        return true;
    }

    /** What the page shows in the morning, null the rest of the day. */
    public function page(?int $now = null): ?array
    {
        $now ??= time();
        return (int)date('G', $now) < self::NOON && $this->agents() ? $this->night($now) : null;
    }

    /**
     * What went on without the person since the evening before, the newest first: the missions that ended well, the
     * questions the assistant answered for them, the merges the agent team made.
     * @return array{since: int, done: list<array>, answered: list<array>, merged: list<array>}
     */
    public function night(?int $now = null): array
    {
        $now ??= time(); $since = (int)strtotime(self::EVENING . ':00', $now - 86400);
        $in = fn(int $ts) => $ts >= $since && $ts <= $now;
        $done = array_filter($this->app->missions()->all($now), fn($m) => in_array($m['state'], ['read', 'done'], true) && $in((int)$m['ended']));
        $sent = array_filter($this->app->pilot()->state()['predictions'], fn($p) => ($p['action'] ?? '') === 'sent' && $in((int)($p['ts'] ?? 0)));
        $merged = array_filter($this->app->merges()->last(), fn($m) => $m['done'] && $in((int)$m['ts']));
        $cut = fn(string $s) => mb_strimwidth(trim((string)preg_replace('/\s+/u', ' ', $s)), 0, self::WORDS, '…');
        $newest = function (array $list): array { usort($list, fn($a, $b) => $b['ts'] <=> $a['ts']); return $list; };
        return ['since' => $since,
            'done' => $newest(array_map(fn($m) => ['ts' => (int)$m['ended'], 'id' => $m['id'], 'title' => $m['title'], 'project' => $m['project']], $done)),
            'answered' => $newest(array_map(fn($p) => ['ts' => (int)$p['ts'], 'session' => (string)$p['agent'], 'name' => (string)$p['name'], 'question' => PlainAsk::technical($q = (string)($p['summary'] ?: $p['question'])) ? $this->t('A technical point') : $cut($q), 'answer' => $cut((string)$p['answer'])], $sent)),
            'merged' => $newest(array_map(fn($m) => ['ts' => (int)$m['ts'], 'session' => $m['session'], 'branch' => $m['branch'], 'url' => $m['url']], $merged))];
    }

    /** The night in one sentence, numbers only ('' when nothing went on): the notification, and what Talia says. */
    public function nightText(?int $now = null): string
    {
        $n = array_map('count', array_filter($this->night($now), 'is_array'));
        $parts = array_filter([$this->n('1 mission finished', '{n} missions finished', $n['done']), $this->n('1 question settled for you', '{n} questions settled for you', $n['answered']), $this->n('1 merge made', '{n} merges made', $n['merged'])]);
        return $parts ? $this->t('Since yesterday evening: {list}.', ['list' => implode(', ', $parts)]) : '';
    }

    /** What the page has buttons for: the questions of the missions, and the requests to approve. */
    private function waits(int $now): int
    {
        return count(array_filter($this->app->missions()->all($now), fn($m) => $m['state'] === 'wait')) + count($this->app->approvals()->pending());
    }

    /** A profession without agents has no such page to open. */
    private function agents(): bool { return array_diff(['pilotage', 'team'], $this->app->cfg->featuresOff) !== []; }

    private function n(string $one, string $many, int $n): string { return $n ? $this->t($n === 1 ? $one : $many, ['n' => $n]) : ''; }

    private function t(string $text, array $values = []): string { return I18n::t($this->app, $text, $values); }
}
