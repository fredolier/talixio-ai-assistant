<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The loose ends (1.136.0, J3-9; PRD: « l'analyse proactive ... objectifs sans point depuis longtemps, promesses sans
 * suite, mails sans réponse, études à relancer »). Found without a model, from what the assistant already holds:
 *   - an objective still running with no news for STALE days, or one stopped where it waits for you;
 *   - a gesture of yours that waits for days, a request to approve that waits for a day (promises without follow-up);
 *   - an email that waits for your answer for days (the mail sorting's « To answer »);
 *   - a task of the board past its date;
 *   - a study (a finished background job's report) older than a month on a subject you spoke of this week.
 * Said in the morning point and by « qu'est-ce qui traîne ? »; the read tool loose_ends gives it to a routine. It only
 * proposes: nothing is relaunched or answered by it.
 */
final class LooseEnds
{
    /** Days without news before an objective, a gesture or an email counts. */
    public const STALE = 2;
    /** A study is worth relaunching after this many days. */
    public const STUDY_AGE = 30;
    /** A team mission still open after this many days. */
    public const MISSION_AGE = 3;
    /** Something already said comes back in the daily point after this many days. */
    public const AGAIN = 7;
    /** At most this many lines of each kind. */
    private const EACH = 5;

    public function __construct(private App $app) {}

    /** @return list<array{kind:string, title:string, age:int, id:int|string}> the oldest first in each kind */
    public function find(int $now = 0, bool $team = false): array
    {
        $now = $now ?: time();
        $st = $this->app->store;
        $day = 86400;
        $out = [];
        $hub = $this->app->agentHub();
        foreach ($hub->goals()->all() as $g) {
            if (in_array($g['state'], ['needs_you', 'paused'], true)) { if ($g['updated'] < $now - $day) $out[] = ['kind' => 'objective_waits', 'title' => $g['title'], 'age' => intdiv($now - $g['updated'], $day), 'id' => $g['id']]; }
            elseif ($g['active'] && $g['updated'] < $now - self::STALE * $day) $out[] = ['kind' => 'objective', 'title' => $g['title'], 'age' => intdiv($now - $g['updated'], $day), 'id' => $g['id']];
        }
        foreach ($this->app->gestures()->waiting() as $g)
            if (max($g['due'], $g['created']) < $now - self::STALE * $day) $out[] = ['kind' => 'gesture', 'title' => $g['title'], 'age' => intdiv($now - max($g['due'], $g['created']), $day), 'id' => $g['id']];
        foreach ($this->app->approvals()->pending() as $a) {
            $at = (int)$a['created'];
            if ($at < $now - $day) $out[] = ['kind' => 'approval', 'title' => mb_substr((string)$a['summary'], 0, 120), 'age' => intdiv($now - $at, $day), 'id' => (int)$a['id'], 'space' => (int)($a['space'] ?? 0)];
        }
        foreach ($st->q("SELECT uid, sender, subject, ts FROM mail_triage WHERE status = 'open' AND label = 'reply' AND ts < ? ORDER BY ts LIMIT " . self::EACH, [$now - self::STALE * $day])->fetchAll() as $m)
            $out[] = ['kind' => 'email', 'title' => trim("{$m['sender']} : {$m['subject']}"), 'age' => intdiv($now - (int)$m['ts'], $day), 'id' => (int)$m['uid']];
        $today = date('Y-m-d', $now);
        try {
            foreach ($st->q("SELECT id, code, title, due_date, space FROM cards WHERE deleted_at IS NULL AND status NOT IN ('done', 'cancelled') AND due_date IS NOT NULL AND due_date <> '' AND due_date < ? ORDER BY due_date LIMIT " . self::EACH, [$today])->fetchAll() as $c)
                $out[] = ['kind' => 'task', 'title' => "{$c['code']} {$c['title']}", 'age' => max(1, intdiv($now - (int)strtotime($c['due_date']), $day)), 'id' => (int)$c['id'], 'space' => (int)$c['space']];
        } catch (\PDOException) { /* no board yet */ }
        foreach ($this->studies($now) as $s) $out[] = $s;
        foreach ($this->app->business()->looseEnds($now) as $b) $out[] = $b; // 1.210.0: prospects to follow up, deadlines this week
        if ($team && $this->app->team()->configured()) { // 1.172.0: the agent team's missions still open after days (a network call: the nudge and the list only)
            try {
                foreach ($this->app->team()->missions() as $m)
                    if (!in_array($m['state'], ['achieved', 'impossible', 'done', 'cancelled', 'stopped', 'failed', 'refused'], true) && $m['created'] > 0 && $m['created'] < $now - self::MISSION_AGE * $day)
                        $out[] = ['kind' => 'mission', 'title' => mb_substr($m['objective'], 0, 120), 'age' => intdiv($now - $m['created'], $day), 'id' => $m['id']];
            } catch (\Throwable $e) { Log::info('loose ends: the team cannot be read: ' . $e->getMessage()); }
        }
        // each kind: the oldest first, EACH at most
        $by = [];
        foreach ($out as $o) $by[$o['kind']][] = $o;
        $res = [];
        foreach ($by as $kind => $list) { usort($list, fn($a, $b) => $kind === 'deadline' ? $a['age'] <=> $b['age'] : $b['age'] <=> $a['age']); array_push($res, ...array_slice($list, 0, self::EACH)); }
        return $res;
    }

    /** A finished study older than a month whose subject came up in your messages this week. */
    private function studies(int $now): array
    {
        $st = $this->app->store;
        $said = mb_strtolower(implode("\n", $st->q("SELECT content FROM messages WHERE role = 'user' AND ts > ? ORDER BY id DESC LIMIT 300", [$now - 7 * 86400])->fetchAll(\PDO::FETCH_COLUMN)));
        if ($said === '') return [];
        $out = [];
        $rows = $st->q("SELECT id, title, finished, space FROM jobs WHERE status = 'done' AND COALESCE(archived, 0) = 0 AND report_file IS NOT NULL AND finished < ? AND finished > ? AND kind = 'agent' ORDER BY finished DESC LIMIT 100",
            [$now - self::STUDY_AGE * 86400, $now - 365 * 86400])->fetchAll();
        $again = array_map('intval', $st->q('SELECT job FROM tasks WHERE job IS NOT NULL AND enabled = 1')->fetchAll(\PDO::FETCH_COLUMN));
        foreach ($rows as $j) {
            if (in_array((int)$j['id'], $again, true)) continue; // a routine runs it again already
            $words = array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($j['title'])), fn($w) => mb_strlen($w) >= 5);
            $hits = array_filter($words, fn($w) => preg_match('/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '/u', $said));
            if (count($hits) >= min(2, count($words)) && $hits) $out[] = ['kind' => 'study', 'title' => $j['title'], 'age' => intdiv($now - (int)$j['finished'], 86400), 'id' => (int)$j['id'], 'space' => (int)$j['space']];
        }
        return $out;
    }

    /** One short spoken sentence for the morning point ('' when nothing hangs). */
    public function brief(int $now = 0): string
    {
        $items = $this->find($now);
        if (!$items) return '';
        $n = array_count_values(array_column($items, 'kind'));
        $parts = array_filter([
            ($n['objective'] ?? 0) ? I18n::t($this->app, '{n} objective(s) without news for days', ['n' => $n['objective']]) : '',
            ($n['objective_waits'] ?? 0) ? I18n::t($this->app, '{n} objective(s) stopped, waiting for you', ['n' => $n['objective_waits']]) : '',
            ($n['email'] ?? 0) ? I18n::t($this->app, '{n} email(s) waiting for your answer', ['n' => $n['email']]) : '',
            ($n['task'] ?? 0) ? I18n::t($this->app, '{n} task(s) past their date', ['n' => $n['task']]) : '',
            ($n['gesture'] ?? 0) ? I18n::t($this->app, '{n} gesture(s) of yours waiting for days', ['n' => $n['gesture']]) : '',
            ($n['approval'] ?? 0) ? I18n::t($this->app, '{n} request(s) waiting since yesterday or before', ['n' => $n['approval']]) : '',
            ($n['study'] ?? 0) ? I18n::t($this->app, '{n} study(ies) to relaunch', ['n' => $n['study']]) : '',
            ($n['prospect'] ?? 0) ? I18n::t($this->app, '{n} prospect(s) to follow up', ['n' => $n['prospect']]) : '',
            ($n['deadline'] ?? 0) ? I18n::t($this->app, '{n} deadline(s) this week', ['n' => $n['deadline']]) : '',
        ]);
        return I18n::t($this->app, 'Left hanging: {list}.', ['list' => implode(', ', $parts)]) . ' ' . I18n::t($this->app, 'Say « what is left hanging? » for the list.');
    }

    /** The list, one line each, for « qu'est-ce qui traîne ? » and the tool. */
    public function text(int $now = 0): string
    {
        $items = $this->find($now, true);
        if (!$items) return I18n::t($this->app, 'Nothing is left hanging.');
        return I18n::t($this->app, 'Left hanging:') . "\n" . implode("\n", array_map(fn($i) => $this->line($i), $items));
    }

    private function line(array $i): string
    {
        $label = ['objective' => 'Objective without news', 'objective_waits' => 'Objective waiting for you', 'email' => 'Email to answer', 'task' => 'Task past its date',
            'gesture' => 'Your gesture', 'approval' => 'Request to approve', 'study' => 'Study to relaunch', 'mission' => 'Team mission open for days',
            'prospect' => 'Prospect to follow up', 'deadline' => 'Deadline to declare yourself'];
        $when = $i['kind'] === 'deadline' ? ($i['age'] === 0 ? I18n::t($this->app, 'the last day is today') : I18n::t($this->app, '{n} day(s) left', ['n' => $i['age']])) : I18n::t($this->app, '{n} day(s)', ['n' => $i['age']]);
        return '- ' . I18n::t($this->app, $label[$i['kind']]) . ' : ' . $i['title'] . ' (' . $when . ')';
    }

    /**
     * 1.172.0 (PRD Fleet, proactive analyses): once a day at TALIXIO_LOOSE_ENDS_AT, without a model, a notification with
     * what newly hangs; what was already said comes back after a week. Nothing new: nothing sent. Returns how many lines.
     */
    public function nudge(int $now): int
    {
        $at = $this->app->cfg->looseEndsAt;
        if ($at === '' || date('H:i', $now) < str_pad($at, 5, '0', STR_PAD_LEFT)) return 0;
        $st = $this->app->store;
        $key = 'loose_ends.nudged.' . date('Y-m-d', $now);
        if ($st->get($key) !== '') return 0;
        $st->set($key, '1');
        $said = json_decode((string)$st->get('loose_ends.said', '{}'), true) ?: [];
        $said = array_filter($said, fn($ts) => (int)$ts > $now - 30 * 86400);
        $fresh = [];
        foreach ($this->find($now, true) as $i) {
            $k = $i['kind'] . ':' . $i['id'];
            if (isset($said[$k]) && (int)$said[$k] > $now - self::AGAIN * 86400) continue;
            $fresh[] = $i + ['again' => isset($said[$k])];
            $said[$k] = $now;
        }
        $st->set('loose_ends.said', json_encode($said));
        if (!$fresh) return 0;
        $lines = array_map(fn($i) => $this->line($i) . ($i['again'] ? ' ' . I18n::t($this->app, '(still, after a week)') : ''), array_slice($fresh, 0, 12));
        $text = implode("\n", $lines) . (count($fresh) > 12 ? "\n…" : '') . "\n" . I18n::t($this->app, 'Say « what is left hanging? » for the list.');
        $level = Privacy::LEVELS[max(array_map(fn($i) => Privacy::rank($this->app->privacy()->spaceLevel((int)($i['space'] ?? 0))), $fresh))]; // the strictest space a line comes from
        try { $this->app->notifier()->notify(I18n::t($this->app, 'Left hanging: {n} to look at', ['n' => count($fresh)]), $text, level: $level, type: 'reminder'); }
        catch (\Throwable $e) { Log::warn("loose ends: {$e->getMessage()}"); }
        return count($fresh);
    }

    /** « qu'est-ce qui traîne ? », « qu'est-ce que j'ai oublié ? », « what is left hanging? » */
    public static function isAsk(string $text): bool
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", mb_strtolower(trim($text)))));
        return (bool)preg_match("/^(?:talia[\\s,]*)?(?:qu'est-ce qui tra[îi]ne|qu'est-ce que j'ai oubli[ée]|qu'est-ce qui reste en plan|les fils qui pendent|ce qui tra[îi]ne|what(?: is|'s) left hanging|what have i forgotten|loose ends)$/u", $t);
    }
}
