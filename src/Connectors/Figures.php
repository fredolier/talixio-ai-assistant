<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The figures a dashboard can show (1.238.0): a closed list of read-only blocks, each made here from what the assistant is
 * already connected to (invoices, machines, tasks, agents, costs). An app reads one through a source of type « figures »;
 * Dashboard lays several out. A block says how it is drawn: stats, table, list, bar or line, in the person's language.
 */
final class Figures
{
    /** name => [title, what it shows (for the model), minutes kept: 0 = read each time] */
    public const ALL = [
        'invoices' => ['Invoices', 'left to collect, late, open quotes, invoiced this month (Dolibarr)', 10],
        'late_invoices' => ['Late invoices', 'the late invoices, customer, amount and days (Dolibarr)', 10],
        'invoiced_months' => ['Invoiced per month', 'bars, the last six months, before tax (Dolibarr)', 60],
        'machines' => ['Your machines', 'the machines, their health and last report (talixio-monit)', 5],
        'machines_cve' => ['Known vulnerabilities (CVEs)', 'how many, how many with a fix, how many high (talixio-monit)', 30],
        'tasks' => ['Tasks', 'open, in progress, late, done in 7 days', 0],
        'tasks_next' => ['Late and coming tasks', 'the late tasks and those of the next 7 days', 0],
        'tasks_done' => ['Tasks done per day', 'bars, the last 14 days', 0],
        'agents' => ['Agents at work', 'the coding sessions and missions at work, and those waiting for an answer', 0],
        'claude_plan' => ['Claude plan', 'the share of the 5 hours and of the week used', 0],
        'spending' => ['AI spending', 'today and this month, with the limits', 0],
        'spending_days' => ['AI spending per day', 'curve, the last 30 days', 0],
        'routines' => ['Next routines', 'the routines that run next', 0],
    ];

    public function __construct(private App $app) {}

    /** What each block shows, for the tool's description. */
    public static function describe(): string
    {
        return implode('; ', array_map(fn($k, $f) => "$k: {$f[1]}", array_keys(self::ALL), self::ALL));
    }

    /** The blocks that have something behind them here: Dolibarr's and the machines' only once connected. */
    public function available(): array
    {
        $doli = $this->app->dolibarr()->configured(); $infra = $this->app->infra()->configured();
        return array_values(array_filter(array_keys(self::ALL), fn($k) => match (true) {
            str_contains($k, 'invoice') => $doli, str_starts_with($k, 'machines') => $infra, default => true }));
    }

    /** @return array{title:string, kind:string} and what the kind needs: items, columns and rows, or labels and series */
    public function read(string $what, ?int $now = null): array
    {
        if (!isset(self::ALL[$what])) throw new \InvalidArgumentException("no figures named '$what'");
        $now ??= time();
        $block = match ($what) {
            'invoices' => $this->invoices($now),
            'late_invoices' => $this->lateInvoices($now),
            'invoiced_months' => $this->invoicedMonths($now),
            'machines' => $this->machines(),
            'machines_cve' => $this->cve(),
            'tasks' => $this->tasks($now),
            'tasks_next' => $this->tasksNext($now),
            'tasks_done' => $this->tasksDone($now),
            'agents' => $this->agents(),
            'claude_plan' => $this->plan(),
            'spending' => $this->spending(),
            'spending_days' => $this->spendingDays($now),
            'routines' => $this->routines($now),
        };
        return ['title' => $this->t(self::ALL[$what][0])] + $block;
    }

    private function t(string $s, array $v = []): string { return I18n::t($this->app, $s, $v); }

    /** Whole euros from 1 000 up: an amount read at a glance, on one line of a phone. */
    private static function money(float $v): string { return number_format($v, abs($v) >= 1000 ? 0 : 2, ',', "\u{a0}") . "\u{a0}€"; }

    private static function usd(float $v): string { return number_format($v, 2, ',', "\u{a0}") . "\u{a0}$"; }

    private function stat(string $label, string|int $value, string $note = '', string $tone = ''): array
    {
        return array_filter(['label' => $this->t($label), 'value' => (string)$value, 'note' => $note, 'tone' => $tone], fn($x) => $x !== '');
    }

    // ---------- invoices ----------

    private function dolibarr(): Dolibarr
    {
        $d = $this->app->dolibarr();
        if (!$d->configured()) throw new \RuntimeException($this->t('Dolibarr is not connected: set its address and an API key in Settings → Connected accounts → Dolibarr.'));
        return $d;
    }

    private function invoices(int $now): array
    {
        $s = $this->dolibarr()->summary($now);
        $n = fn(int $c) => $this->t('{n} invoice(s)', ['n' => $c]);
        return ['kind' => 'stats', 'items' => [
            $this->stat('Left to collect', self::money($s['unpaid']['total']), $n($s['unpaid']['count'])),
            $this->stat('Late payments', self::money($s['overdue']['total']), $n($s['overdue']['count']), $s['overdue']['count'] ? 'bad' : 'ok'),
            $this->stat('Open quotes', self::money($s['quotes']['total']), $this->t('{n} quote(s)', ['n' => $s['quotes']['count']])),
            $this->stat('Invoiced this month', self::money($s['month']['total']), $n($s['month']['count']))]];
    }

    private function lateInvoices(int $now): array
    {
        $late = array_filter($this->dolibarr()->unpaid(), fn($i) => $i['due'] > 0 && $i['due'] < $now);
        return ['kind' => 'table', 'columns' => [$this->t('Customer name'), $this->t('Invoice number'), $this->t('Left (€)'), $this->t('Days late')],
            'rows' => array_map(fn($i) => [$i['customer'], $i['ref'], round($i['left'], 2), intdiv($now - $i['due'], 86400)], array_slice(array_values($late), 0, 50)), 'empty' => $this->t('No late invoice.')];
    }

    private function invoicedMonths(int $now): array
    {
        $d = $this->dolibarr(); $labels = $values = [];
        for ($i = 5; $i >= 0; $i--) {
            $from = strtotime(date('Y-m-01', $now) . " -$i months");
            $labels[] = date('m/Y', $from);
            $values[] = $d->invoiced($from, strtotime('+1 month', $from) - 1)['ht'];
        }
        return ['kind' => 'bar', 'labels' => $labels, 'series' => [['name' => '€', 'values' => $values]]];
    }

    // ---------- machines ----------

    private function machines(): array
    {
        $m = $this->app->infra()->machines();
        $bad = count($m['bad']);
        return ['kind' => 'table', 'columns' => $m['columns'], 'rows' => array_slice($m['rows'], 0, 60), 'empty' => $this->t('No machine reports to the collector yet.'),
            'note' => $bad ? $this->t('{n} machine(s), {bad} needing attention.', ['n' => count($m['rows']), 'bad' => $bad]) : $this->t('{n} machine(s), all fine.', ['n' => count($m['rows'])]), 'tone' => $bad ? 'bad' : 'ok'];
    }

    private function cve(): array
    {
        $c = $this->app->infra()->cveTotals() ?? throw new \RuntimeException($this->t('The collector does not say the vulnerabilities.'));
        return ['kind' => 'stats', 'items' => [$this->stat('Known vulnerabilities', $c['total']), $this->stat('With a fix available', $c['fixable'], '', $c['fixable'] ? 'warn' : 'ok'),
            $this->stat('High vulnerabilities', $c['high'], '', $c['high'] ? 'bad' : 'ok')]];
    }

    // ---------- tasks and agents ----------

    private function cards(int $days = 14): array { return $this->app->board()->list(['space' => $this->app->space ?: null, 'done_days' => $days]); }

    private function tasks(int $now): array
    {
        $c = $this->cards(7); $day = date('Y-m-d', $now);
        $open = array_filter($c, fn($x) => !in_array($x['status'], ['done', 'idea'], true));
        $late = count(array_filter($open, fn($x) => $x['due_date'] !== null && $x['due_date'] < $day));
        return ['kind' => 'stats', 'items' => [$this->stat('Open tasks', count($open)), $this->stat('Tasks in progress', count(array_filter($open, fn($x) => $x['status'] === 'doing'))),
            $this->stat('Late tasks', $late, '', $late ? 'bad' : 'ok'), $this->stat('Done in 7 days', count($c) - count(array_filter($c, fn($x) => $x['status'] !== 'done')))]];
    }

    private function tasksNext(int $now): array
    {
        $day = date('Y-m-d', $now); $end = date('Y-m-d', $now + 7 * 86400);
        $l = array_filter($this->cards(), fn($x) => !in_array($x['status'], ['done', 'idea'], true) && $x['due_date'] !== null && $x['due_date'] <= $end);
        usort($l, fn($a, $b) => [$a['due_date'], $a['priority']] <=> [$b['due_date'], $b['priority']]);
        return ['kind' => 'list', 'items' => array_map(fn($x) => ['title' => $x['title'], 'meta' => date('d/m', (int)strtotime($x['due_date'])), 'icon' => $x['due_date'] < $day ? '!' : '·', 'tone' => $x['due_date'] < $day ? 'bad' : 'info', 'open' => '#board'],
            array_slice($l, 0, 20)), 'empty' => $this->t('Nothing late, nothing in the next 7 days.')];
    }

    private function tasksDone(int $now): array
    {
        $by = array_count_values(array_map(fn($x) => date('Y-m-d', (int)$x['done_at']), array_filter($this->cards(15), fn($x) => $x['status'] === 'done')));
        return $this->perDay($by, 14, $now) + ['kind' => 'bar'];
    }

    private function agents(): array
    {
        $rows = [];
        foreach ($this->app->agentHub()->board()['sessions'] as $s) {
            if (!in_array($s['column'], ['working', 'need'], true)) continue;
            $need = $s['column'] === 'need';
            $rows[] = ['title' => $s['project'] ?: $s['agent'], 'note' => $need ? $this->t('Waits for your answer') : mb_substr((string)$s['doing'], 0, 140), 'meta' => $s['machine'], 'icon' => $need ? '?' : '●', 'tone' => $need ? 'warn' : 'ok', 'open' => '#pilotage'];
        }
        foreach ($this->app->store->jobsWithStatus('running') as $j) $rows[] = ['title' => $j['title'], 'note' => $this->t('Mission'), 'icon' => '●', 'tone' => 'ok', 'open' => '#jobs'];
        return ['kind' => 'list', 'items' => array_slice($rows, 0, 30), 'empty' => $this->t('No agent is working right now.')];
    }

    private function plan(): array
    {
        $u = $this->app->agentHub()->usageNow();
        if (!$u) return ['kind' => 'list', 'items' => [], 'empty' => $this->t('No session has reported the plan yet.')];
        $pc = fn(?float $v) => $v === null ? '–' : round($v) . ' %';
        return ['kind' => 'stats', 'items' => [$this->stat('Used over 5 hours', $pc($u['five'])),
            $this->stat('Used this week', $pc($u['week']), $u['elapsed'] === null ? '' : $this->t('{pct} of the week gone', ['pct' => $u['elapsed'] . ' %']), $u['ahead'] ? 'warn' : 'ok')]];
    }

    // ---------- costs and routines ----------

    private function spending(): array
    {
        $b = $this->app->budget()->status();
        $of = fn(float $l) => $l > 0 ? $this->t('of {max}', ['max' => self::usd($l)]) : '';
        $tone = ['blocked' => 'bad', 'low' => 'warn'][$b['state']] ?? 'ok';
        return ['kind' => 'stats', 'items' => [$this->stat('Spent today', self::usd($b['today']), $of($b['daily_limit']), $tone), $this->stat('Spent this month', self::usd($b['month']), $of($b['monthly_limit']), $tone)]];
    }

    private function spendingDays(int $now): array
    {
        $f = $this->app->budget()->status()['factor'];
        $by = array_map(fn($v) => round((float)$v * $f, 4), array_column($this->app->store->usageByDay(31), 'cost', 'day'));
        return $this->perDay($by, 30, $now) + ['kind' => 'line'];
    }

    /** One value per day, the days without any at zero. */
    private function perDay(array $by, int $days, int $now): array
    {
        $labels = $values = [];
        for ($i = $days - 1; $i >= 0; $i--) { $t = strtotime("-$i days", $now); $labels[] = date('d/m', $t); $values[] = $by[date('Y-m-d', $t)] ?? 0; }
        return ['labels' => $labels, 'series' => [['name' => '', 'values' => $values]]];
    }

    private function routines(int $now): array
    {
        $l = $this->app->store->q('SELECT title, prompt, next_run FROM tasks WHERE enabled = 1 AND next_run >= ? ORDER BY next_run LIMIT 10', [$now])->fetchAll();
        return ['kind' => 'list', 'items' => array_map(fn($r) => ['title' => (string)($r['title'] ?: mb_substr((string)$r['prompt'], 0, 80)), 'meta' => date('d/m H:i', (int)$r['next_run']), 'open' => '#tasks'], $l), 'empty' => $this->t('No routine is planned.')];
    }
}
