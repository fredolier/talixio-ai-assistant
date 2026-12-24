<?php
declare(strict_types=1);
namespace Talixio;

/**
 * How much AI is left, in one gauge (1.244.0, docs/design/trades.md): a share of what is allowed, when it comes back, and about how
 * many questions that is. It adds nothing up itself: the figures are those of Budget (which stops the models) and, with the
 * Claude plan and no budget, of the plan's week.
 *
 * kind: included (the server's admin gives an allowance: the monthly budget, which the person cannot change), limit (a budget the
 * person set), plan (the Claude plan's week), open (their own key, no limit).
 */
final class AiGauge
{
    private const MONTH = 30 * 86400;

    public function __construct(private App $app) {}

    /** The AI is given with the assistant, within an allowance set on the admin page. */
    public static function included(): bool
    {
        return in_array('TALIXIO_BUDGET_MONTHLY_USD', Settings::locked(), true) && (float)getenv('TALIXIO_BUDGET_MONTHLY_USD') > 0;
    }

    /**
     * used: share of the allowance (0 to 1 and over), null when nothing is counted; period: day, week or month; resets: when it
     * starts again; ends: when it runs out at this pace, only if that is before; questions: about how many are left, null when
     * there are too few to tell.
     */
    public function data(?int $now = null): array
    {
        $now ??= time();
        $b = $this->app->budget()->status($now);
        $out = ['kind' => self::included() ? 'included' : 'open', 'used' => null, 'state' => 'ok', 'period' => 'month', 'resets' => null, 'ends' => null, 'questions' => null];
        if ($b['daily_limit'] > 0 || $b['monthly_limit'] > 0) {
            if ($out['kind'] === 'open') $out['kind'] = 'limit';
            $day = $b['daily_limit'] > 0 ? $b['today'] / $b['daily_limit'] : -1.0; $month = $b['monthly_limit'] > 0 ? $b['month'] / $b['monthly_limit'] : -1.0;
            $byDay = $day > $month; // the one that stops first
            $start = $byDay ? strtotime('today', $now) : strtotime('first day of this month 00:00', $now);
            $out = ['used' => round(max($day, $month), 4), 'state' => ['blocked' => 'over', 'low' => 'low'][$b['state']] ?? 'ok', 'period' => $byDay ? 'day' : 'month',
                'resets' => strtotime($byDay ? 'tomorrow' : 'first day of next month 00:00', $now)] + $out;
            if (!$byDay && $now - $start >= 3 * 86400) $out['ends'] = self::ends($month, $start, $now, $out['resets']);
            $left = min($b['daily_limit'] > 0 ? $b['daily_limit'] - $b['today'] : INF, $b['monthly_limit'] > 0 ? $b['monthly_limit'] - $b['month'] : INF);
            $out['questions'] = $this->questions(max(0.0, $left), $b['factor'], $now);
        } elseif ($this->app->cfg->provider === 'claude-code' && ($u = $this->app->agentHub()->usageNow()) && $u['week'] !== null && $u['week_reset'] > $now) {
            $used = $u['week'] / 100;
            $out = ['kind' => 'plan', 'used' => round($used, 4), 'state' => $used >= 1 ? 'over' : ($used >= 0.8 ? 'low' : 'ok'), 'period' => 'week', 'resets' => $u['week_reset'],
                'ends' => ($u['elapsed'] ?? 0) >= 15 ? self::ends($used, $u['week_reset'] - 7 * 86400, $now, $u['week_reset']) : null] + $out;
        }
        return $out;
    }

    /** When the allowance runs out if the pace since $start goes on; null when it lasts, or is used up already. */
    private static function ends(float $used, int $start, int $now, int $resets): ?int
    {
        if ($used < 0.05 || $used >= 1) return null;
        $end = (int)($start + ($now - $start) / $used);
        return $end < $resets ? $end : null;
    }

    /** What is left, counted in questions like those of the last 30 days, all other work included; rounded, it is an estimate. */
    private function questions(float $left, float $factor, int $now): ?int
    {
        $from = $now - self::MONTH;
        $asked = (int)$this->app->store->q("SELECT COUNT(*) FROM messages WHERE role = 'user' AND ts >= ?", [$from])->fetchColumn();
        $each = $asked >= 10 ? $this->app->store->spentSince($from) * $factor / $asked : 0.0;
        if ($each <= 0) return null;
        $n = $left / $each;
        return (int)($n < 20 ? floor($n) : ($n < 1000 ? floor($n / 10) * 10 : min(99000, floor($n / 100) * 100)));
    }

    /** With an allowance given by the server: one notice at 80 %, one when it is used up, each month. Returns whether one went. */
    public function check(?int $now = null): bool
    {
        $now ??= time();
        if (!self::included()) return false;
        $b = $this->app->budget()->status($now); $r = $b['month'] / $b['monthly_limit'];
        if ($r < 0.8) return false;
        $mark = date('Y-m', $now) . ':' . ($r >= 1 ? 100 : 80); $was = $this->app->store->get('gauge.alert', '');
        if ($was === $mark || $was === date('Y-m', $now) . ':100') return false;
        $this->app->store->set('gauge.alert', $mark);
        $vars = ['date' => date('d/m', (int)strtotime('first day of next month', $now))];
        $this->app->notifier()->notify(I18n::t($this->app, $r >= 1 ? 'Your AI allowance is used up' : 'Your AI allowance: 80 % used'),
            I18n::t($this->app, $r >= 1 ? 'The assistant answers again on {date}. Your documents, tasks and searches still work.' : 'It starts again on {date}. Until then the assistant uses its lighter model, to make it last.', $vars), type: 'system');
        return true;
    }
}
