<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The Automations page (1.280.0, docs/design/automations.md): what the assistant does without being asked again, in one list,
 * whatever runs it: the routines (t12), the watchers (w3) and the regular check of HEARTBEAT.md (checks). One vocabulary:
 * when (Rhythm, or an event), what, its last times, what it costs. The engines keep their rules; this class reads them, saves
 * one form into the engine concerned, and keeps what each run of a routine gave (automation_runs).
 *
 * State: on, off (paused), done (it was due once and it ran).
 */
final class Automations
{
    public const CHECKS = 'checks';
    /** Set when the regular checks are paused from the page; their minutes stay as they are. */
    public const CHECKS_PAUSED = 'heartbeat.paused';
    /** What a routine that speaks only when there is something new answers otherwise: never shown. */
    private const NOTHING = 'NOTHING_NEW';
    private const RUNS = 10;
    private const KEEP = 100;
    private const LINE = 160;
    private const MODELS = [Routines::BRIEFING => 'briefing', Routines::WEEKLY => 'weekly'];

    public function __construct(private App $app) {}

    // ---------- reading ----------

    /** @return array{items:array[],now:int,models:string[]} what runs next first, then what waits for an event, what is paused, what is over */
    public function page(): array
    {
        $items = $this->all();
        usort($items, fn($a, $b) => [['on' => 0, 'off' => 1, 'done' => 2][$a['state']], $a['next'] ?? PHP_INT_MAX, $a['title']] <=> [['on' => 0, 'off' => 1, 'done' => 2][$b['state']], $b['next'] ?? PHP_INT_MAX, $b['title']]);
        $have = array_column($items, 'type');
        return ['items' => $items, 'now' => time(), 'models' => array_values(array_diff(['briefing', 'weekly', 'watch', self::CHECKS], array_diff($have, ['watch'])))];
    }

    private function all(): array
    {
        $watches = array_column($this->app->routines()->watches(), null, 'id'); $last = $this->lastRuns();
        $out = array_map(fn($t) => $this->routine($t, $watches, $last[(int)$t['id']] ?? null), $this->app->store->tasks());
        foreach ($this->app->watchers()->all() as $w) $out[] = $this->watcher($w);
        if ($this->app->ws->hasContent('HEARTBEAT.md')) $out[] = $this->checks();
        return $out;
    }

    /** One of them, with what its form needs, its last times and its cost. */
    public function one(string $id): array
    {
        $kind = $id[0] ?? ''; $n = (int)substr($id, 1);
        if ($id === self::CHECKS) return $this->checks() + ['runs' => $this->checkRuns()];
        if ($kind === 't' && ($t = $this->app->store->task($n))) return $this->oneRoutine($t);
        if ($kind === 'w' && ($w = $this->app->watchers()->get($n))) {
            $runs = array_map(fn($e) => ['at' => $e['at'], 'outcome' => 'sent', 'text' => $e['summary'], 'new' => !$e['seen']], $this->app->watchers()->events($n, self::RUNS));
            return $this->watcher($w) + ['runs' => $runs, 'cost' => 0.0];
        }
        throw new NotFound('No such automation.');
    }

    private function routine(array $t, array $watches, ?array $run): array
    {
        $id = (int)$t['id']; $next = $t['enabled'] ? (int)$t['next_run'] : 0;
        $type = isset($watches[$id]) ? 'watch' : (!empty($t['job']) ? 'job' : (self::MODELS[$t['title']] ?? 'task'));
        return ['id' => "t$id", 'type' => $type, 'title' => $t['title'], 'what' => $type === 'watch' ? $watches[$id]['topics'] : $t['prompt'], 'rhythm' => Rhythm::of($t['cron'], (int)$t['next_run'] ?: (int)$t['last_run']),
            'state' => $t['enabled'] ? 'on' : ($t['cron'] || !$t['last_run'] ? 'off' : 'done'), 'next' => $next ?: null, 'last' => $run ?? ($t['last_run'] ? ['at' => (int)$t['last_run'], 'outcome' => 'ran', 'text' => ''] : null),
            'quiet' => (bool)$t['quiet'], 'space' => (int)$t['space'], 'space_name' => (int)$t['space'] ? ($this->app->spaces()->get((int)$t['space'])['name'] ?? null) : null];
    }

    private function oneRoutine(array $t): array
    {
        $id = (int)$t['id']; $r = $this->app->routines(); $watches = array_column($r->watches(), null, 'id'); $runs = $this->runs($id);
        $paid = array_filter(array_column($runs, 'cost'), 'is_float');
        return $this->routine($t, $watches, $runs[0] ?? null) + ['runs' => $runs, 'cost' => $paid ? array_sum($paid) / count($paid) : null, 'tier' => (string)$t['tier'],
            'allow' => $r->grants($id), 'feedback' => $r->feedbackCount($id), 'job' => (int)$t['job'], 'settings' => $watches[$id] ?? $this->settings($t)];
    }

    /** The settings of a ready-made one, read back from its instructions; null when these were rewritten: they are then edited as they are. */
    private function settings(array $t): ?array
    {
        $p = (string)$t['prompt'];
        if ($t['title'] === Routines::BRIEFING) { $extra = preg_match('/\nAlso: (.*)$/s', $p, $m) ? $m[1] : ''; return $p === Routines::briefingPrompt($extra) ? ['extra' => $extra] : null; }
        if ($t['title'] === Routines::WEEKLY && preg_match('/kb_save_note \(folder "([^"]+)"/', $p, $m)) return $p === Routines::weeklyPrompt($m[1]) ? ['folder' => $m[1]] : null;
        return null;
    }

    private function watcher(array $w): array
    {
        $on = $w['enabled'];
        return ['id' => 'w' . $w['id'], 'type' => $w['kind'], 'title' => $w['name'], 'what' => '', 'url' => $w['url'], 'each' => $w['every'], 'days_left' => $w['days'], 'filter' => $w['filter'], 'notify' => $w['notify'],
            'then' => $w['task'] ? "t{$w['task']}" : '', 'rhythm' => $w['kind'] === 'date' ? Rhythm::of(null, $w['at']) : null, 'state' => $w['kind'] === 'date' && $w['state'] === 'done' ? 'done' : ($on ? 'on' : 'off'),
            'next' => $on && $w['kind'] === 'date' && $w['state'] !== 'done' ? $w['at'] : null, // the others are watched all the time
            'last' => $w['last_fired'] ? ['at' => $w['last_fired'], 'outcome' => 'sent', 'text' => ''] : null, 'status' => $w['state'], 'checked' => $w['checked'], 'fired' => $w['fired'], 'new' => $w['new'],
            'refused' => $w['refused'], 'path' => $w['path'], 'space' => $w['space'], 'space_name' => null];
    }

    private function checks(): array
    {
        $min = $this->app->cfg->heartbeatMinutes; $on = $min > 0 && !$this->checksPaused();
        $runs = $this->checkRuns();
        return ['id' => self::CHECKS, 'type' => self::CHECKS, 'title' => 'Regular check', 'what' => $this->app->ws->read('HEARTBEAT.md'), 'rhythm' => null, 'each' => $min ?: 30, 'state' => $on ? 'on' : 'off',
            'next' => $on ? max(time(), (int)$this->app->store->get('heartbeat_last', '0') + 60 * $min) : null, 'last' => $runs[0] ?? null, 'cost' => $this->mean($runs), 'space' => 0, 'space_name' => null];
    }

    public function checksPaused(): bool { return $this->app->store->get(self::CHECKS_PAUSED, '') !== ''; }

    private function checkRuns(): array
    {
        return array_map(fn($h) => ['at' => (int)$h['ts'], 'outcome' => $h['outcome'], 'text' => self::line((string)$h['note']), 'cost' => $h['cost'] === null ? null : (float)$h['cost']], $this->app->store->heartbeats(self::RUNS));
    }

    private function mean(array $runs): ?float { $paid = array_filter(array_column($runs, 'cost'), 'is_float'); return $paid ? array_sum($paid) / count($paid) : null; }

    /** The last times of a routine, the newest first; the text of a message is read where it is kept, never copied. */
    private function runs(int $task, int $n = self::RUNS): array
    {
        return array_map($this->run1(...), $this->app->store->q('SELECT * FROM automation_runs WHERE task = ? ORDER BY id DESC LIMIT ?', [$task, $n])->fetchAll());
    }

    private function run1(array $r): array
    {
        $m = $r['message'] ? $this->app->store->message((int)$r['message']) : null;
        return ['at' => (int)$r['ts'], 'outcome' => $r['outcome'], 'text' => self::line($m ? (string)$m['content'] : (string)$r['note']), 'cost' => $r['cost'] === null ? null : (float)$r['cost'], 'job' => (int)$r['job']];
    }

    /** @return array<int,array> the last run of each routine */
    private function lastRuns(): array
    {
        $out = [];
        foreach ($this->app->store->q('SELECT * FROM automation_runs WHERE id IN (SELECT MAX(id) FROM automation_runs GROUP BY task)')->fetchAll() as $r) $out[(int)$r['task']] = $this->run1($r);
        return $out;
    }

    /** The first line of a Markdown text, as one line of plain words. */
    private static function line(string $text): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', (string)preg_replace(['/\[([^\]]*)\]\([^)]*\)/u', '/^\s*(?:#+|[-•])\s+/u', '/[*`>|]+/u'], ['$1', '', ''], (string)strtok(trim($text), "\n"))));
        return mb_strlen($t) > self::LINE ? rtrim(mb_substr($t, 0, self::LINE)) . '…' : $t;
    }

    // ---------- the form ----------

    /** Saves the form of a new automation, or of $id. Returns it as one() does, with a webhook's secret, shown this once. */
    public function save(array $f, string $id = ''): array
    {
        $type = (string)($f['type'] ?? '');
        if ($id !== '') { // what it is does not change; a ready-made one whose instructions were rewritten is edited as they are
            $was = $this->one($id); $type = $was['type'];
            if (isset(array_flip(self::MODELS)[$type]) && $was['settings'] === null) $type = 'task';
        }
        return match (true) {
            $type === self::CHECKS => $this->saveChecks($f),
            in_array($type, Watchers::KINDS, true) => $this->saveWatcher($type, $f, $id),
            in_array($type, ['task', 'job', 'watch', 'briefing', 'weekly'], true) => $this->saveRoutine($type, $f, $id),
            default => throw new \InvalidArgumentException('Unknown kind of automation.'),
        };
    }

    private function saveRoutine(string $type, array $f, string $id): array
    {
        $r = $this->app->routines(); $st = $this->app->store; $n = $id === '' ? 0 : (int)substr($id, 1);
        $paused = $n && ($old = $st->task($n)) && !$old['enabled'] && $old['cron'];
        $plan = Rhythm::plan($f, time()); $time = (string)($f['time'] ?? ''); $days = (string)($f['days'] ?? '1');
        if ($type === 'watch') {
            $every = ['day' => 'daily', 'week' => 'weekly', 'first' => 'monthly'][$f['every']] ?? throw new \InvalidArgumentException('Say when it runs.');
            if ($every !== 'daily' && !preg_match('/^[0-6]$/', $days)) throw new \InvalidArgumentException('Choose the day.');
            $n = (int)$r->setupWatch(['name' => $f['title'] ?? '', 'every' => $every, 'day' => (int)$days] + $f, $n ?: null)['id'];
        } elseif ($type === 'briefing') $n = (int)$r->setupBriefing($time, '1-5', (string)($f['extra'] ?? ''))['id'];
        elseif ($type === 'weekly') $n = (int)$r->setupWeekly($time, 0, (string)($f['folder'] ?? ''))['id'];
        else {
            $title = trim(mb_substr(preg_replace('/\s+/u', ' ', (string)($f['title'] ?? '')), 0, 120)); $what = trim((string)($f['what'] ?? ''));
            if ($type === 'task' && $what === '') throw new \InvalidArgumentException('Say what it does.');
            if ($title === '') $title = Sentence::title($what) ?: throw new \InvalidArgumentException('Give it a name.');
            $space = (int)($f['space'] ?? 0);
            if ($space && !$this->app->spaces()->get($space)) throw new \InvalidArgumentException('No such space.');
            if (!$n) $n = $st->addTask($title, $what, $plan['cron'], $plan['next'], 'standard', $space);
            else $st->updateTask($n, ['title' => $title, 'space' => $space] + ($type === 'task' ? ['prompt' => $what] : []));
        }
        $st->updateTask($n, ['cron' => $plan['cron'], 'next_run' => $plan['next'], 'enabled' => $paused ? 0 : 1, 'quiet' => empty($f['quiet']) || $type !== 'task' ? 0 : 1]);
        return $this->one("t$n");
    }

    private function saveWatcher(string $kind, array $f, string $id): array
    {
        $ws = $this->app->watchers(); $url = trim((string)($f['url'] ?? ''));
        if ($url !== '' && !preg_match('~^https?://~i', $url)) $url = "https://$url";
        $name = trim((string)($f['title'] ?? '')) ?: (string)parse_url($url, PHP_URL_HOST);
        $in = ['name' => $name, 'kind' => $kind, 'url' => $url, 'every' => (int)($f['each'] ?? 15), 'days' => (int)($f['days_left'] ?? 14), 'filter' => (string)($f['filter'] ?? ''),
            'notify' => !empty($f['notify'] ?? true), 'task' => (int)ltrim((string)($f['then'] ?? ''), 't'), 'at' => $kind === 'date' ? Rhythm::plan(['every' => 'once'] + $f, time())['next'] : 0];
        $w = $id === '' ? $ws->create($in) : $ws->update((int)substr($id, 1), $in);
        return $this->one('w' . $w['id']) + (empty($w['secret']) ? [] : ['secret' => $w['secret']]);
    }

    private function saveChecks(array $f): array
    {
        $what = trim((string)($f['what'] ?? '')); $each = (int)($f['each'] ?? 30);
        if ($what === '') throw new \InvalidArgumentException('Say what to look at.');
        if ($each < 5 || $each > 1440) throw new \InvalidArgumentException('Between 5 minutes and a day.');
        if ($each !== $this->app->cfg->heartbeatMinutes) {
            $errors = Settings::save($this->app->cfg->dataDir, ['TALIXIO_HEARTBEAT_MINUTES' => $each]);
            if ($errors) throw new \InvalidArgumentException(implode(' ', $errors));
            $this->app->cfg->heartbeatMinutes = $each;
        }
        $this->app->ws->write('HEARTBEAT.md', $what . "\n");
        $this->app->store->set(self::CHECKS_PAUSED, '');
        return $this->one(self::CHECKS);
    }

    // ---------- what the person decides ----------

    public function toggle(string $id): array
    {
        $a = $this->one($id); $n = (int)substr($id, 1); $st = $this->app->store;
        if ($id === self::CHECKS) {
            if (!$this->app->cfg->heartbeatMinutes) return $this->saveChecks(['what' => $a['what'], 'each' => $a['each']]);
            $st->set(self::CHECKS_PAUSED, $a['state'] === 'on' ? '1' : '');
        } elseif ($id[0] === 'w') $this->app->watchers()->update($n, ['enabled' => $a['state'] !== 'on']);
        elseif ($a['state'] === 'on') $st->updateTask($n, ['enabled' => 0]);
        else {
            $t = $st->task($n); $next = $t['cron'] ? Cron::next($t['cron'], time()) : (int)$t['next_run'];
            if ($next < time()) throw new \InvalidArgumentException('Its date is past: change it to run it again.');
            $st->updateTask($n, ['enabled' => 1, 'next_run' => $next]);
        }
        return $this->one($id);
    }

    public function delete(string $id): void
    {
        $this->one($id); $n = (int)substr($id, 1);
        if ($id === self::CHECKS) { $this->app->ws->write('HEARTBEAT.md', ''); return; }
        $id[0] === 'w' ? $this->app->watchers()->delete($n) : $this->app->store->deleteTask($n);
    }

    /** Runs it now, for the person who asks. */
    public function now(string $id): array
    {
        $a = $this->one($id);
        if ($id === self::CHECKS) {
            $msg = $this->app->agent()->heartbeat();
            if ($msg !== null) $this->app->notifier()->notify($this->app->cfg->name, $msg, type: 'reminder');
        } elseif ($id[0] === 't') $this->run($this->app->store->task((int)substr($id, 1)));
        elseif (!$this->app->watchers()->look((int)substr($id, 1))) throw new \InvalidArgumentException('This one waits for an event: there is nothing to run.');
        return ['space' => $a['space']] + $this->one($id);
    }

    // ---------- running a routine ----------

    /** Runs a routine and keeps what it gave. Returns the message to notify, '' when there is nothing to say (or a job reports later). */
    public function run(array $t): string
    {
        $id = (int)$t['id']; $st = $this->app->store;
        try {
            if (!empty($t['job'])) { $this->ran($id, 'job', ['job' => $this->app->jobs()->rerun((int)$t['job'])]); return ''; }
            $before = $st->lastMessageId();
            $quiet = $t['quiet'] ? "\nThe user is told only when there is something new or something to do. If there is nothing, answer exactly " . self::NOTHING . ': then one short line, in their language, saying what you looked at.' : '';
            $reply = $this->app->agent()->runTask($t['title'], $t['prompt'] . $quiet, (string)$t['tier'], (int)$t['space'], $id);
        } catch (\Throwable $e) { $this->ran($id, 'error', ['note' => $e->getMessage()]); throw $e; }
        $m = $st->routineMessage($id, $before); $meta = json_decode((string)($m['meta'] ?? ''), true) ?: [];
        $cost = !empty($meta['cost_known']) ? (float)$meta['cost'] : null;
        if ($quiet !== '' && preg_match('/^\W*' . self::NOTHING . '\b[\s:.*_–—-]*(.*)$/su', $reply, $x)) {
            if ($m) $st->deleteMessages($st->routineTurn((int)$m['id'], (int)$t['space'])); // nothing to read in the chat
            $this->ran($id, 'quiet', ['note' => trim($x[1]), 'cost' => $cost]);
            return '';
        }
        $this->ran($id, isset($meta['model']) ? 'sent' : 'error', ['message' => (int)($m['id'] ?? 0), 'cost' => $cost]);
        return $reply;
    }

    private function ran(int $task, string $outcome, array $r): void
    {
        $st = $this->app->store;
        $st->q('INSERT INTO automation_runs(task, ts, outcome, message, job, note, cost) VALUES(?, ?, ?, ?, ?, ?, ?)', [$task, time(), $outcome, $r['message'] ?? 0, $r['job'] ?? 0, mb_substr($r['note'] ?? '', 0, 500), $r['cost'] ?? null]);
        $st->q('DELETE FROM automation_runs WHERE task = ? AND id NOT IN (SELECT id FROM automation_runs WHERE task = ? ORDER BY id DESC LIMIT ' . self::KEEP . ')', [$task, $task]);
    }
}
