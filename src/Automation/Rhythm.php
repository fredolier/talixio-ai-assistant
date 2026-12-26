<?php
declare(strict_types=1);
namespace Talixio;

/**
 * When an automation runs, as the fields of its form (1.280.0, docs/design/automations.md) and as the scheduler keeps it
 * (a cron expression, or a date): « every: week, days: 1-5, time: 08:00 » ↔ « 0 8 * * 1-5 ». A cron expression with no such
 * reading stays as it is written (every = cron). No service here: both ways are pure.
 */
final class Rhythm
{
    /** once; every day; every week on days; the N-th of the month; the month's first such weekday; every N minutes; every N hours; a cron. */
    public const EVERY = ['once', 'day', 'week', 'month', 'first', 'minutes', 'hours', 'cron'];
    public const FIELDS = ['every', 'days', 'dom', 'time', 'date', 'n', 'cron'];
    private const TIME = '09:00';
    /** Days 29 to 31 are missing from some months. */
    private const LAST_DOM = 28;

    /** @return array{every:string,days:string,dom:int,time:string,date:string,n:int,cron:string} */
    public static function of(?string $cron, ?int $next): array
    {
        $r = ['every' => 'once', 'days' => '1', 'dom' => 1, 'time' => self::TIME, 'date' => '', 'n' => 30, 'cron' => (string)$cron];
        if (!$cron) return $next ? ['time' => date('H:i', $next), 'date' => date('Y-m-d', $next)] + $r : $r;
        $at = fn(array $m) => sprintf('%02d:%02d', $m[2], $m[1]);
        return match (true) {
            (bool)preg_match('/^(\d+) (\d+) \* \* \*$/', $cron, $m) => ['every' => 'day', 'time' => $at($m)] + $r,
            (bool)preg_match('/^(\d+) (\d+) \* \* ([0-7](?:[,-][0-7])*)$/', $cron, $m) => ['every' => 'week', 'time' => $at($m), 'days' => $m[3]] + $r,
            (bool)preg_match('/^(\d+) (\d+) \* \* ([0-7])#1$/', $cron, $m) => ['every' => 'first', 'time' => $at($m), 'days' => $m[3]] + $r,
            (bool)preg_match('/^(\d+) (\d+) (\d+) \* \*$/', $cron, $m) => ['every' => 'month', 'time' => $at($m), 'dom' => (int)$m[3]] + $r,
            (bool)preg_match('/^\*\/(\d+) \* \* \* \*$/', $cron, $m) => ['every' => 'minutes', 'n' => (int)$m[1]] + $r,
            (bool)preg_match('/^0 \*(?:\/(\d+))? \* \* \*$/', $cron, $m) => ['every' => 'hours', 'n' => (int)($m[1] ?? 1)] + $r,
            default => ['every' => 'cron'] + $r,
        };
    }

    /**
     * What the scheduler keeps of the form's fields.
     * @return array{cron:?string, next:int}
     * @throws \InvalidArgumentException what is missing, in a sentence
     */
    public static function plan(array $f, int $now): array
    {
        $every = (string)($f['every'] ?? '');
        if (!in_array($every, self::EVERY, true)) throw new \InvalidArgumentException('Say when it runs.');
        $n = (int)($f['n'] ?? 0); $days = (string)($f['days'] ?? ''); $dom = (int)($f['dom'] ?? 0);
        $needs = fn(bool $ok, string $why) => $ok ?: throw new \InvalidArgumentException($why);
        if ($every === 'minutes') $needs($n >= 5 && $n <= 59, 'A repeat in minutes goes from 5 to 59.');
        if ($every === 'hours') $needs($n >= 1 && $n <= 23, 'A repeat in hours goes from 1 to 23.');
        if ($every === 'week') $needs((bool)preg_match('/^[0-7]([,-][0-7])*$/', $days), 'Choose the day.');
        if ($every === 'first') $needs((bool)preg_match('/^[0-7]$/', $days), 'Choose the day.');
        if ($every === 'month') $needs($dom >= 1 && $dom <= self::LAST_DOM, 'Choose a day of the month from 1 to 28.');
        if (in_array($every, ['minutes', 'hours', 'cron'], true)) $at = '';
        else { [$h, $m] = self::time((string)($f['time'] ?? '')); $at = "$m $h"; }
        if ($every === 'once') {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)($f['date'] ?? ''));
            $needs($d && $d->format('Y-m-d') === $f['date'], 'Choose the date.');
            $next = $d->setTime($h, $m)->getTimestamp();
            $needs($next > $now, 'This date is in the past.');
            return ['cron' => null, 'next' => $next];
        }
        $cron = match ($every) {
            'day' => "$at * * *", 'week' => "$at * * $days", 'first' => "$at * * $days#1", 'month' => "$at $dom * *",
            'minutes' => "*/$n * * * *", 'hours' => '0 ' . ($n === 1 ? '*' : "*/$n") . ' * * *', 'cron' => trim((string)($f['cron'] ?? '')),
        };
        return ['cron' => $cron, 'next' => Cron::next($cron, $now)];
    }

    /** "07:30" → [7, 30]. */
    public static function time(string $t): array
    {
        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($t), $m)) throw new \InvalidArgumentException('Give a time like 07:30.');
        return [(int)$m[1], (int)$m[2]];
    }
}
