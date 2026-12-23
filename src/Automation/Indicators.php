<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The indicators (1.139.0, J3-10; PRD R089: « un indicateur ne compte que s'il a une vérité extérieure »): what the
 * agents' work gave, counted without a model and only from a truth that is not theirs:
 *   - your decisions on their requests (approved, refused, « oui, mais », left to expire, stopped by « stop »);
 *   - the objectives' checks, run by the listener: met, stopped, failed;
 *   - your votes on the routines' messages (👍 / 👎);
 *   - the gestures prepared for you: done, or « not to do »;
 *   - the watchers: events that passed their filter, deliveries refused for a bad signature.
 * Over the last 7 days, with the 7 before to compare. Read on the Activity page, by « les indicateurs », and by the read
 * tool indicators.
 */
final class Indicators
{
    public function __construct(private App $app) {}

    /** The figures of [$from, $to). */
    private function window(int $from, int $to): array
    {
        $this->app->agentHub(); $this->app->gestures(); $this->app->watchers(); // their tables
        $st = $this->app->store;
        $count = fn(string $sql, array $args) => (int)$st->q($sql, $args)->fetchColumn();
        $appr = [];
        foreach ($st->q('SELECT status, COUNT(*) n FROM approvals WHERE decided >= ? AND decided < ? GROUP BY status', [$from, $to])->fetchAll() as $r) $appr[$r['status']] = (int)$r['n'];
        $goals = [];
        foreach ($st->q("SELECT state, COUNT(*) n FROM agent_goals WHERE updated >= ? AND updated < ? AND state IN ('done', 'stopped', 'failed') GROUP BY state", [$from, $to])->fetchAll() as $r) $goals[$r['state']] = (int)$r['n'];
        $votes = ['up' => 0, 'down' => 0];
        foreach ($st->q('SELECT vote, COUNT(*) n FROM routine_feedback WHERE ts >= ? AND ts < ? GROUP BY vote', [$from, $to])->fetchAll() as $r) $votes[(int)$r['vote'] > 0 ? 'up' : 'down'] += (int)$r['n'];
        $gest = [];
        foreach ($st->q("SELECT status, COUNT(*) n FROM gestures WHERE done_at >= ? AND done_at < ? AND status IN ('done', 'dropped') GROUP BY status", [$from, $to])->fetchAll() as $r) $gest[$r['status']] = (int)$r['n'];
        return [
            'approved' => ($appr['approved'] ?? 0), 'refused' => ($appr['rejected'] ?? 0), 'revised' => ($appr['revised'] ?? 0),
            'expired' => ($appr['expired'] ?? 0), 'stopped' => ($appr['stopped'] ?? 0),
            'goals_met' => $goals['done'] ?? 0, 'goals_stopped' => $goals['stopped'] ?? 0, 'goals_failed' => $goals['failed'] ?? 0,
            'votes_up' => $votes['up'], 'votes_down' => $votes['down'],
            'gestures_done' => $gest['done'] ?? 0, 'gestures_dropped' => $gest['dropped'] ?? 0,
            'watch_events' => $count('SELECT COUNT(*) FROM watcher_events WHERE matched = 1 AND at >= ? AND at < ?', [$from, $to]),
        ];
    }

    /** A rate in %, or null when there is nothing to divide. */
    private static function rate(int $good, int $all): ?int { return $all > 0 ? (int)round(100 * $good / $all) : null; }

    /** This week and the one before, with the rates that matter. */
    public function report(int $now = 0): array
    {
        $now = $now ?: time();
        $week = 7 * 86400;
        $cur = $this->window($now - $week, $now + 1);
        $prev = $this->window($now - 2 * $week, $now - $week);
        $rates = function (array $w): array {
            $asked = $w['approved'] + $w['refused'] + $w['revised'] + $w['expired'] + $w['stopped'];
            return ['accepted' => self::rate($w['approved'], $asked), 'goals' => self::rate($w['goals_met'], $w['goals_met'] + $w['goals_stopped'] + $w['goals_failed']),
                'votes' => self::rate($w['votes_up'], $w['votes_up'] + $w['votes_down']), 'gestures' => self::rate($w['gestures_done'], $w['gestures_done'] + $w['gestures_dropped']), 'asked' => $asked];
        };
        $refused = (int)$this->app->store->q('SELECT COALESCE(SUM(refused), 0) FROM watchers')->fetchColumn();
        return ['week' => $cur + $rates($cur), 'before' => $prev + $rates($prev), 'watch_refused' => $refused, 'loose_ends' => count($this->app->looseEnds()->find($now))];
    }

    /** Spoken: the rates of the week, with the week before when it differs. */
    public function text(int $now = 0): string
    {
        $r = $this->report($now);
        $w = $r['week']; $b = $r['before'];
        $parts = [];
        $cmp = fn(?int $x, ?int $y) => $y === null || $x === null || $x === $y ? '' : ' ' . I18n::t($this->app, '(last week {n} %)', ['n' => $y]);
        if ($w['accepted'] !== null) $parts[] = I18n::t($this->app, 'you approved {p} % of the {n} request(s)', ['p' => $w['accepted'], 'n' => $w['asked']]) . $cmp($w['accepted'], $b['accepted']);
        if ($w['goals'] !== null) $parts[] = I18n::t($this->app, '{p} % of the objectives ended met ({n})', ['p' => $w['goals'], 'n' => $w['goals_met']]) . $cmp($w['goals'], $b['goals']);
        if ($w['votes'] !== null) $parts[] = I18n::t($this->app, '{p} % of your votes on the routines are 👍', ['p' => $w['votes']]) . $cmp($w['votes'], $b['votes']);
        if ($w['gestures'] !== null) $parts[] = I18n::t($this->app, '{p} % of the gestures prepared for you were done', ['p' => $w['gestures']]);
        if ($w['watch_events']) $parts[] = I18n::t($this->app, '{n} watcher event(s)', ['n' => $w['watch_events']]);
        if (!$parts) return I18n::t($this->app, 'No indicator this week yet: nothing was decided, met or rated.');
        return I18n::t($this->app, 'This week: {list}.', ['list' => implode(', ', $parts)]);
    }

    /** « les indicateurs », « comment vont les agents ? », « indicators » */
    public static function isAsk(string $text): bool
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", mb_strtolower(trim($text)))));
        return (bool)preg_match("/^(?:talia[\\s,]*)?(?:les indicateurs|indicateurs|les indicateurs de la semaine|comment vont (?:les|mes) agents|the indicators|indicators|how are (?:the|my) agents doing)$/u", $t);
    }
}
