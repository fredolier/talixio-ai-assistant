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
    /** At most this many lines of each kind. */
    private const EACH = 5;

    public function __construct(private App $app) {}

    /** @return list<array{kind:string, title:string, age:int, id:int|string}> the oldest first in each kind */
    public function find(int $now = 0): array
    {
        $now = $now ?: time();
        $st = $this->app->store;
        $day = 86400;
        $out = [];
        $hub = $this->app->agentHub();
        foreach ($hub->goals() as $g) {
            if (in_array($g['state'], ['needs_you', 'paused'], true)) { if ($g['updated'] < $now - $day) $out[] = ['kind' => 'objective_waits', 'title' => $g['title'], 'age' => intdiv($now - $g['updated'], $day), 'id' => $g['id']]; }
            elseif ($g['active'] && $g['updated'] < $now - self::STALE * $day) $out[] = ['kind' => 'objective', 'title' => $g['title'], 'age' => intdiv($now - $g['updated'], $day), 'id' => $g['id']];
        }
        foreach ($this->app->gestures()->waiting() as $g)
            if (max($g['due'], $g['created']) < $now - self::STALE * $day) $out[] = ['kind' => 'gesture', 'title' => $g['title'], 'age' => intdiv($now - max($g['due'], $g['created']), $day), 'id' => $g['id']];
        foreach ($this->app->approvals()->pending() as $a) {
            $at = (int)$a['created'];
            if ($at < $now - $day) $out[] = ['kind' => 'approval', 'title' => mb_substr((string)$a['summary'], 0, 120), 'age' => intdiv($now - $at, $day), 'id' => (int)$a['id']];
        }
        foreach ($st->q("SELECT uid, sender, subject, ts FROM mail_triage WHERE status = 'open' AND label = 'reply' AND ts < ? ORDER BY ts LIMIT " . self::EACH, [$now - self::STALE * $day])->fetchAll() as $m)
            $out[] = ['kind' => 'email', 'title' => trim("{$m['sender']} : {$m['subject']}"), 'age' => intdiv($now - (int)$m['ts'], $day), 'id' => (int)$m['uid']];
        $today = date('Y-m-d', $now);
        try {
            foreach ($st->q("SELECT id, code, title, due_date FROM cards WHERE deleted_at IS NULL AND status NOT IN ('done', 'cancelled') AND due_date IS NOT NULL AND due_date <> '' AND due_date < ? ORDER BY due_date LIMIT " . self::EACH, [$today])->fetchAll() as $c)
                $out[] = ['kind' => 'task', 'title' => "{$c['code']} {$c['title']}", 'age' => max(1, intdiv($now - (int)strtotime($c['due_date']), $day)), 'id' => (int)$c['id']];
        } catch (\PDOException) { /* no board yet */ }
        foreach ($this->studies($now) as $s) $out[] = $s;
        // each kind: the oldest first, EACH at most
        $by = [];
        foreach ($out as $o) $by[$o['kind']][] = $o;
        $res = [];
        foreach ($by as $list) { usort($list, fn($a, $b) => $b['age'] <=> $a['age']); array_push($res, ...array_slice($list, 0, self::EACH)); }
        return $res;
    }

    /** A finished study older than a month whose subject came up in your messages this week. */
    private function studies(int $now): array
    {
        $st = $this->app->store;
        $said = mb_strtolower(implode("\n", $st->q("SELECT content FROM messages WHERE role = 'user' AND ts > ? ORDER BY id DESC LIMIT 300", [$now - 7 * 86400])->fetchAll(\PDO::FETCH_COLUMN)));
        if ($said === '') return [];
        $out = [];
        $rows = $st->q("SELECT id, title, finished FROM jobs WHERE status = 'done' AND COALESCE(archived, 0) = 0 AND report_file IS NOT NULL AND finished < ? AND finished > ? AND kind = 'agent' ORDER BY finished DESC LIMIT 100",
            [$now - self::STUDY_AGE * 86400, $now - 365 * 86400])->fetchAll();
        $again = array_map('intval', $st->q('SELECT job FROM tasks WHERE job IS NOT NULL AND enabled = 1')->fetchAll(\PDO::FETCH_COLUMN));
        foreach ($rows as $j) {
            if (in_array((int)$j['id'], $again, true)) continue; // a routine runs it again already
            $words = array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($j['title'])), fn($w) => mb_strlen($w) >= 5);
            $hits = array_filter($words, fn($w) => preg_match('/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '/u', $said));
            if (count($hits) >= min(2, count($words)) && $hits) $out[] = ['kind' => 'study', 'title' => $j['title'], 'age' => intdiv($now - (int)$j['finished'], 86400), 'id' => (int)$j['id']];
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
        ]);
        return I18n::t($this->app, 'Left hanging: {list}.', ['list' => implode(', ', $parts)]) . ' ' . I18n::t($this->app, 'Say « what is left hanging? » for the list.');
    }

    /** The list, one line each, for « qu'est-ce qui traîne ? » and the tool. */
    public function text(int $now = 0): string
    {
        $items = $this->find($now);
        if (!$items) return I18n::t($this->app, 'Nothing is left hanging.');
        $label = ['objective' => 'Objective without news', 'objective_waits' => 'Objective waiting for you', 'email' => 'Email to answer', 'task' => 'Task past its date',
            'gesture' => 'Your gesture', 'approval' => 'Request to approve', 'study' => 'Study to relaunch'];
        $lines = [];
        foreach ($items as $i) $lines[] = '- ' . I18n::t($this->app, $label[$i['kind']]) . ' : ' . $i['title'] . ' (' . I18n::t($this->app, '{n} day(s)', ['n' => $i['age']]) . ')';
        return I18n::t($this->app, 'Left hanging:') . "\n" . implode("\n", $lines);
    }

    /** « qu'est-ce qui traîne ? », « qu'est-ce que j'ai oublié ? », « what is left hanging? » */
    public static function isAsk(string $text): bool
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", mb_strtolower(trim($text)))));
        return (bool)preg_match("/^(?:talia[\\s,]*)?(?:qu'est-ce qui tra[îi]ne|qu'est-ce que j'ai oubli[ée]|qu'est-ce qui reste en plan|les fils qui pendent|ce qui tra[îi]ne|what(?: is|'s) left hanging|what have i forgotten|loose ends)$/u", $t);
    }
}
