<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The objectives of the agent board (1.57.0; a class of its own since 1.234.3): a session kept going, turn after turn, until
 * the commands that say it is met pass, then asked for its report. AgentHub knows the sessions and the machines and tells
 * this class what happens to them; this class decides what an objective does next and speaks to its session through it.
 *
 * A row of agent_goals goes: starting → working → checking (its listener runs the checks) → checked → working again, or
 * reporting → done; one without checks (follow) goes working → checked → working or done; it may stop at needs_you, paused, stopped or failed. The table is created with the board's (AgentHub).
 */
final class Goals
{
    /** How long a check handed to the listener may run before it is offered again. */
    private const CHECK_WAIT = 1800;
    /** The states in which the board keeps an objective going. */
    private const ACTIVE = ['starting', 'working', 'checking', 'checked', 'needs_you', 'reporting', 'reviewing', 'merging'];
    /** What « Check first » an objective may allow when you tick it; the rest is never allowed by an objective. */
    public const ALLOW = ['git', 'delete', 'install', 'network', 'script'];
    /** A check: one command, plain words only (no quotes, $, ;, |, &, >, <, *, ~): the listener runs exactly that. */
    private const CHECK_RE = '#^[A-Za-z0-9_./:=,@+-]+( [A-Za-z0-9_./:=,@+-]+)*$#';

    public function __construct(private App $app, private AgentHub $hub) {}

    /**
     * Start an objective: a session in a folder of a listening machine, kept going until every check passes, then asked
     * for its report. $checks: one per line, "command" (passes on exit code 0) or "command => text" (passes when its
     * output holds the text). $allow: the « Check first » kinds it may do (ALLOW), and 'ask' to send you the rest
     * instead of refusing it.
     */
    public function start(string $machine, string $cwd, string $title, string $prompt, string $checks, array $allow = [], string $report = '', int $maxRuns = 20, int $hours = 12, string $by = 'you', string $guide = ''): array
    {
        $guide = mb_substr(trim($guide), 0, 3000);
        $title = mb_substr(trim(preg_replace('/\s+/', ' ', $title)), 0, 200);
        if ($title === '') throw new \InvalidArgumentException('Give the objective a name.');
        $list = [];
        foreach (preg_split('/\r?\n/', $checks) as $line) {
            if (trim($line) === '') continue;
            [$cmd, $expect] = array_map('trim', explode('=>', $line, 2) + [1 => '']);
            $cmd = preg_replace('/\s+/', ' ', $cmd);
            if (strlen($cmd) > 300 || !preg_match(self::CHECK_RE, $cmd)) throw new \InvalidArgumentException(I18n::t($this->app, 'A check is one command in plain words (no quotes, $, ;, |, &, >, < or *): {cmd}', ['cmd' => mb_substr($cmd, 0, 80)]));
            if (PermCheck::bash($cmd)['level'] === 'risk') throw new \InvalidArgumentException(I18n::t($this->app, 'A check must not change anything risky: {cmd}', ['cmd' => $cmd]));
            $list[] = ['cmd' => $cmd, 'expect' => mb_substr($expect, 0, 200)];
        }
        if (!$list) throw new \InvalidArgumentException('Give at least one check: the command that says the objective is met.');
        if (count($list) > 5) throw new \InvalidArgumentException('At most 5 checks.');
        $allow = array_values(array_intersect([...self::ALLOW, 'ask'], $allow));
        $maxRuns = max(1, min(100, $maxRuns)); $hours = max(1, min(72, $hours));
        $report = mb_substr(trim($report), 0, 2000) ?: 'Write the final status report: what was done, what each check shows now, what is left for people and who owns it, and the CI status. Say "not read" for anything a command did not answer.';
        $lines = implode("\n", array_map(fn($c) => '- `' . $c['cmd'] . '`' . ($c['expect'] !== '' ? ' (its output shows "' . $c['expect'] . '")' : ' (exit code 0)'), $list));
        $full = trim($prompt) . "\n\n" . "Objective, set on the Talixio board: $title.\nIt is met when every one of these checks passes, run from the project folder:\n$lines\n\n"
            . "Work through it on your own, step after step, without waiting for a confirmation: you have it. Ask only for a decision that is not yours to take "
            . "(product direction, values, anything irreversible). " . self::ALONE . " End each turn with a short status: what you did, and what comes next. "
            . "After each of your turns the board runs the checks and tells you what is still missing."
            . ($guide !== '' ? "\n\nThe user's guidelines for this objective:\n$guide" : '');
        $job = $this->hub->start($machine, $cwd, $full, $by)['job'];
        $now = time();
        $this->app->store->q("INSERT INTO agent_goals(machine, cwd, title, prompt, guide, checks, report, allow, job, state, max_runs, deadline, created, updated) VALUES(?,?,?,?,?,?,?,?,?,'starting',?,?,?,?)",
            [$machine, $cwd, $title, trim($prompt), $guide, (string)json_encode($list, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $report, implode(',', $allow), $job['id'], $maxRuns, $now + $hours * 3600, $now, $now]);
        $gid = (int)$this->app->store->db->lastInsertId();
        $this->hub->touch();
        return ['goal' => $this->shape($this->get($gid))];
    }

    /** 1.304.0: how an agent goes far without the person, said the same way wherever the assistant gives it work. */
    public const ALONE = 'Keep the questions that do not stop all the work for the end, each with what you recommend; until then do what you recommend, when it can be undone, and write it down.';

    /** The agents whose open sessions can be given an objective: those my agent team keeps open, which take their replies from the board. */
    public const FOLLOWS = ['fleet'];
    public const FOLLOW_HOURS = 24, MAX_HOURS = 72, MAX_DONE = 2000, MAX_GUIDE = 3000;
    private const FOLLOW_RUNS = 20;
    /** How long a session being opened with an objective has to report (seconds): its image may have to be prepared. */
    private const OPEN_WAIT = 1800;

    /**
     * 1.288.0: gives an open session of my agent team an objective. No listener runs checks there: after each turn the assistant reads
     * what the session wrote, says whether what was asked is reached, and if not answers it or sends it on (Pilot::goalResume).
     */
    public function follow(string $session, string $title, string $done, string $guide = '', int $hours = self::FOLLOW_HOURS): array
    {
        $s = $this->hub->get($session) ?? throw new \InvalidArgumentException('no such agent session');
        if (!in_array($s['agent'], self::FOLLOWS, true)) throw new \InvalidArgumentException('Only a session my agent team keeps open can be given an objective this way.');
        if (in_array($s['state'], ['ended', 'stopped'], true)) throw new \InvalidArgumentException('This session has ended.');
        if ($this->covers($session)) throw new \InvalidArgumentException('This session already has an objective: stop it first.');
        $o = $this->asked($title, $done, $guide);
        $goal = $this->followed($o, $session, $s['machine'], $s['cwd'], 'working', $hours);
        $this->hub->log($session, 'you', 'notice', I18n::t($this->app, 'Objective given: {title}.', ['title' => $o['title']]));
        $this->hub->say($s, $this->told($o), once: false);
        return ['goal' => $goal];
    }

    /** What an objective to follow must say, checked before anything is opened or sent. @return array{title:string, done:string, guide:string} */
    public function asked(string $title, string $done, string $guide = ''): array
    {
        $o = ['title' => mb_substr(trim((string)preg_replace('/\s+/', ' ', $title)), 0, 200), 'done' => trim($done), 'guide' => trim($guide)];
        // refused, never cut: what was approved is what is followed
        if (mb_strlen($o['done']) > self::MAX_DONE || mb_strlen($o['guide']) > self::MAX_GUIDE) throw new \InvalidArgumentException(I18n::t($this->app, 'Too long for an objective: at most {done} characters for what must be true, {guide} for the guidelines.', ['done' => self::MAX_DONE, 'guide' => self::MAX_GUIDE]));
        if ($o['title'] === '') throw new \InvalidArgumentException('Give the objective a name.');
        if ($o['done'] === '') throw new \InvalidArgumentException('Say how you will know the objective is reached.');
        if (!$this->app->pilot()->goalReads()) throw new \InvalidArgumentException('The assistant does not read the agents\' turns now (Agents → Autonomy, or your budget is used): it could not follow an objective.');
        return $o;
    }

    /** The objective as its session is told it. */
    public function told(array $o): string
    {
        return "Your objective from now on: {$o['title']}.\nIt is reached when: {$o['done']}\n\nWork through it on your own, step after step, within the rules you started with. Ask only for a decision that is not yours to take. " . self::ALONE . ' '
            . 'End each turn with what you did, how you checked it, and what is left of the objective.' . ($this->app->cfg->teamReview ? ' Do not ask for the merge of your work by yourself: another session reads it first, then you are told.' : '') . ($o['guide'] !== '' ? "\n\nGuidelines for this objective:\n{$o['guide']}" : '');
    }

    /** A session of my agent team is being opened with this objective in its first task: it is followed from its first answer. */
    public function opening(array $o, string $session, string $project): array
    {
        return $this->followed($o, "fleet:$session", 'fleet', $project, 'starting', self::FOLLOW_HOURS);
    }

    public static function hours(int $asked): int { return max(1, min(self::MAX_HOURS, $asked)); }

    private function followed(array $o, string $session, string $machine, string $cwd, string $state, int $hours): array
    {
        $now = time();
        $this->app->store->q("INSERT INTO agent_goals(machine, cwd, title, prompt, guide, checks, report, allow, job, session, state, max_runs, deadline, created, updated) VALUES(?,?,?,?,?,'[]','','',0,?,?,?,?,?,?)",
            [$machine, $cwd, $o['title'], $o['done'], $o['guide'], $session, $state, self::FOLLOW_RUNS, $now + self::hours($hours) * 3600, $now, $now]);
        $gid = (int)$this->app->store->db->lastInsertId();
        $this->hub->touch();
        return $this->shape($this->get($gid));
    }

    /** Is this objective judged by reading the session (follow), not by checks? */
    public static function read(array $g): bool { return ($g['checks'] ?? '') === '[]'; }

    /** Does an objective keep this session going? */
    public function covers(string $session): bool { return $this->of($session) !== null || $this->reviews($session); }

    /** Is this the session that reviews one (GoalReview)? It is no work of its own: nobody answers it, and no list shows it. */
    public function reviews(string $session): bool { return (bool)$this->app->store->q('SELECT 1 FROM agent_goals WHERE reviewer = ?', [$session])->fetchColumn(); }

    /** @return list<string> */
    public function reviewers(): array { return $this->app->store->q("SELECT reviewer FROM agent_goals WHERE reviewer != ''")->fetchAll(\PDO::FETCH_COLUMN); }

    private function review(): GoalReview { return new GoalReview($this->app, $this->hub, $this); }

    /** What its review found, for the session that did the work: a run more. */
    public function remarks(array $g, string $text): void
    {
        $this->set((int)$g['id'], ['runs' => (int)$g['runs'] + 1]);
        $this->nudge($g, $text); // beside an answer that already waits: they would be lost otherwise
    }

    /** Its review is over, with nothing to change: it is reached. */
    public function reviewed(array $g, string $said): void { $this->finish($g, $said); }

    private function merge(): GoalMerge { return new GoalMerge($this->app, $this->hub, $this); }

    /** Reached, and reviewed when it is to be: merged where the person allowed it, then it ends. */
    private function finish(array $g, string $said): void { if (!$this->merge()->begin($g, $said)) $this->met($g, $said); }

    public function mergeSaid(string $session, bool $done, string $url, string $why): void { $this->merge()->said($session, $done, $url, $why); }

    public function merged(array $g, string $said): void { $this->met($g, $said); }

    /**
     * 1.292.0: once installed, does what a reached objective made work there? Its session looks, from outside, and changes nothing.
     * @return array{goal:array}
     */
    public function check(int $id, string $at): array
    {
        $g = $this->get($id); $at = trim($at);
        if (!$g || !self::read($g) || $g['state'] !== 'done') throw new \InvalidArgumentException('no such objective');
        if (!preg_match('#^https?://[^\s<>"\'`]{3,300}$#Di', $at)) throw new \InvalidArgumentException(I18n::t($this->app, 'Give the address where it can be seen, starting with https://.'));
        $made = $this->follow((string)$g['session'], I18n::t($this->app, 'Check what is installed: {title}', ['title' => $g['title']]), "on what is installed at $at, you saw each part of this work, and said for each what you saw: " . mb_substr((string)$g['prompt'], 0, self::MAX_DONE - 400),
            'Look from outside, as a visitor would, with a real browser where it is a page, and show a capture. Change nothing: no code, no commit, no form sent, nothing created or deleted there. Never type a password: past a sign-in page, say what could not be seen. '
            . 'If it cannot be reached, or an older version answers, say it plainly: that is a result too, not something to repair.');
        $this->set($made['goal']['id'], ['review' => (string)json_encode(['state' => GoalReview::CHECK])]);
        return $made;
    }

    public function get(int $id): ?array { $g = $this->app->store->q('SELECT * FROM agent_goals WHERE id = ?', [$id])->fetch(); return $g ?: null; }

    /** The objectives on the board, the active ones first. */
    public function all(): array
    {
        return array_map(fn($g) => $this->shape($g), $this->app->store->q("SELECT * FROM agent_goals ORDER BY CASE WHEN state IN ('" . implode("','", self::ACTIVE) . "') THEN 0 ELSE 1 END, updated DESC LIMIT 30")->fetchAll());
    }

    private function shape(array $g): array
    {
        return ['id' => (int)$g['id'], 'machine' => $g['machine'], 'cwd' => $g['cwd'], 'project' => basename((string)$g['cwd']), 'title' => $g['title'], 'guide' => (string)($g['guide'] ?? ''),
            'ask' => json_decode((string)($g['ask'] ?? ''), true) ?: null,
            'checks' => json_decode($g['checks'], true) ?: [], 'read' => self::read($g), 'allow' => array_values(array_filter(explode(',', (string)$g['allow']))), 'session' => $g['session'],
            'job' => (int)$g['job'], 'state' => $g['state'], 'active' => in_array($g['state'], self::ACTIVE, true), 'runs' => (int)$g['runs'],
            'max_runs' => (int)$g['max_runs'], 'deadline' => (int)$g['deadline'], 'result' => json_decode((string)$g['result'], true) ?: [], 'checked' => (int)$g['checked'],
            'why' => $g['why'], 'stages' => self::read($g) ? $this->stages($g) : [], 'created' => (int)$g['created'], 'updated' => (int)$g['updated']];
    }

    /** Where a followed objective stands, in the order things happen: [name, state (done, now, todo, bad)]. */
    private function stages(array $g): array
    {
        $r = GoalReview::of($g)['state'] ?? ''; $m = GoalMerge::of($g)['state'] ?? ''; $done = $g['state'] === 'done';
        if ($r === GoalReview::CHECK) return [];
        $out = [['Written', $done || in_array($g['state'], ['reviewing', 'merging'], true) ? 'done' : 'now']];
        if ($r !== '' || !$done) $out[] = ['Reviewed by another session', match (true) { $g['state'] === 'reviewing' => 'now', in_array($r, ['ok', 'remarks'], true) => $done || $m !== '' ? 'done' : 'todo', $r === 'none' => 'bad', default => 'todo' }];
        if ($m !== '') $out[] = ['Merged into the project', ['asked' => 'now', 'done' => 'done'][$m] ?? 'bad'];
        return $out;
    }

    public function set(int $id, array $set): void
    {
        $set['updated'] = time();
        $this->app->store->q('UPDATE agent_goals SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($set))) . ' WHERE id = ?', [...array_values($set), $id]);
        $this->hub->touch();
    }

    /** The objective that keeps this session going. */
    public function of(string $session): ?array
    {
        $g = $this->app->store->q("SELECT * FROM agent_goals WHERE session = ? AND state IN ('" . implode("','", self::ACTIVE) . "') ORDER BY id DESC LIMIT 1", [$session])->fetch();
        return $g ?: null;
    }

    /**
     * A permission request from an objective's session, in its folder: null (not for the objective: the usual rules), else
     * 'goal' (allowed) or 'goal-deny:<why>'. Allowed: what reads or changes things in the project, and the « Check first »
     * kinds you ticked; never pushing to main or master or forcing a push, its own settings, the system, a deploy or
     * code it cannot show. The rest is refused (the agent is told to do it another way), or sent to you when you said so.
     */
    public function permission(string $session, string $tool, array $in, array $safe, string $cwd, array $real = []): ?string
    {
        $g = $this->of($session);
        if (!$g || ($cwd !== $g['cwd'] && !str_starts_with($cwd, rtrim($g['cwd'], '/') . '/'))) return null;
        $allow = array_filter(explode(',', (string)$g['allow']));
        $no = fn(string $why) => in_array('ask', $allow, true) ? null : "goal-deny:$why";
        if (str_starts_with($tool, 'mcp__')) return $no('a tool outside the project');
        if (in_array($tool, ['Edit', 'Write', 'MultiEdit', 'NotebookEdit'], true)) {
            $p = (string)($in['file_path'] ?? $in['notebook_path'] ?? '');
            if ($safe['level'] === 'risk') return 'goal-deny:settings';
            return str_starts_with($p, rtrim($g['cwd'], '/') . '/') ? 'goal' : $no('a file outside the project');
        }
        if (in_array($tool, ['WebFetch', 'WebSearch'], true)) return in_array('network', $allow, true) ? 'goal' : $no('network');
        if ($safe['level'] !== 'risk') return 'goal';
        $why = (string)$safe['why'];
        if ($tool === 'Bash') { // 1.68.2: every risk of the command, not only its first
            $cmd = (string)($in['command'] ?? '');
            if ($this->hub->ownBranch() && PermCheck::ownBranch($cmd, $cwd)) return 'goal'; // 1.284.0: your rule for every agent
            foreach (PermCheck::risks($cmd) ?? [$why] as $w) {
                if ($w === 'git' && preg_match(self::PUSH_NEVER, $cmd)) return 'goal-deny:git';
                if (!in_array($w, self::ALLOW, true)) return "goal-deny:$w";
                if (!in_array($w, $allow, true)) return $no($w);
                // S1: on the paths the machine really reaches (links and .. followed), which agent-hook.sh sends; none sent: a no
                if ($w === 'delete' && !PermCheck::deletesInside($cmd, $cwd, (string)$g['cwd'], $real)) return $no('a deletion outside the project');
            }
            return 'goal';
        }
        if (in_array($why, self::ALLOW, true) && in_array($why, $allow, true)) return 'goal';
        return in_array($why, self::ALLOW, true) ? $no($why) : "goal-deny:$why";
    }

    /**
     * A push an objective never makes, even with « git » ticked: forced (-f, --force…, a +ref), to main or master, or one
     * that deletes a branch or a tag (--delete, -d, :ref, --prune) or pushes them all (--mirror, --all) (1.68.2).
     */
    private const PUSH_NEVER = '/\bgit\b.*\bpush\b.*(\s(-f|--force\S*|--mirror|--all|--prune|--delete|-d)\b|\s[:+]\S|[\s:+](main|master)\b)/';

    /** A turn of an objective's session ended: the checks run next (on its listener). */
    public function turnEnded(string $session, string $crash = ''): void
    {
        $g = $this->of($session);
        if (!$g || in_array($g['state'], ['needs_you', 'reviewing', 'merging'], true)) return; // a turn the person did not start (woken, a note to itself): what waits for them still does (answered)
        if ($g['state'] === 'reporting') { // its report: the objective is done
            $this->met($g, trim((string)($this->hub->get($session)['last_message'] ?? '')));
            return;
        }
        if (self::read($g)) { // its answer is all there is to judge from: the worker reads it next
            $fp = sha1((string)($this->hub->get($session)['last_message'] ?? ''));
            $this->set((int)$g['id'], ['state' => 'checked', 'checked' => time(), 'ask' => '', 'crash' => '', 'wait_until' => 0, 'fp' => $fp, 'same' => $fp === $g['fp'] ? (int)$g['same'] + 1 : 0]);
            return;
        }
        $this->set((int)$g['id'], ['state' => 'checking', 'sent' => 0, 'ask' => '', 'crash' => mb_substr($crash, -3000), 'wait_until' => 0]);
    }

    private function met(array $g, string $said): void
    {
        $this->set((int)$g['id'], ['state' => 'done', 'why' => '']);
        $review = trim($this->review()->word($g) . ' ' . $this->merge()->word($g)); $said = trim($said . "\n$review");
        $this->hub->log($g['session'], 'assistant', 'notice', I18n::t($this->app, 'Objective met: {title}.', ['title' => $g['title']]) . (self::read($g) ? ' ' . I18n::t($this->app, 'According to its answer: no check was run.') : '') . rtrim(" $review"));
        if ($this->hub->notifyMode() !== 'off') $this->app->notifier()->notify(I18n::t($this->app, 'Objective met: {title}', ['title' => $g['title']]), mb_substr($said, 0, 1500), type: 'news');
    }

    /** What only you can settle: the objective waits, and you are told. $ask: the assistant's reading, with the reply it proposes. */
    private function needsYou(array $g, string $why, ?array $ask, string $text): void
    {
        $this->set((int)$g['id'], ['state' => 'needs_you', 'why' => $why, 'ask' => $ask ? (string)json_encode($ask, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '']);
        if ($this->hub->notifyMode() !== 'off') $this->app->notifier()->notify(I18n::t($this->app, 'An objective waits for you: {title}', ['title' => $g['title']]), $text, type: 'agent');
    }

    /**
     * The listener's check results: "=== <n> <exit code>" then that check's output, for each check. Met: every check
     * passes; the session is then asked for its report. Not met: it is told what is missing and goes on, unless the
     * assistant answers it or proposes you an answer first, it made no progress (the same results 3 times), or it ran
     * out of runs or time.
     */
    public function report(string $machine, int $gid, string $body): array
    {
        $g = $this->get($gid);
        $machine = mb_substr(trim(preg_replace('/[^\w .@-]+/u', '', $machine)), 0, 40);
        if (!$g || $g['machine'] !== $machine) return [404, ['error' => 'no such objective']];
        if ($g['state'] !== 'checking') return [200, ['ok' => true]]; // stopped meanwhile, or a late copy
        $checks = json_decode($g['checks'], true) ?: [];
        // 1.59.1: after the checks, the listener adds a fingerprint of the project's git state (HEAD, status, diff): a
        // workflow that takes its steps changes the project even while the final check still shows the same
        $git = '';
        if (preg_match('/^=== git\n(.*)\z/ms', $body, $gm, PREG_OFFSET_CAPTURE)) { $git = trim($gm[1][0]); $body = substr($body, 0, $gm[0][1]); }
        $parts = preg_split('/^=== (\d+) (\d+)\n?/m', $body, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = [];
        for ($i = 1; $i + 1 < count($parts); $i += 3) $out[(int)$parts[$i]] = ['code' => (int)$parts[$i + 1], 'out' => mb_substr(rtrim((string)($parts[$i + 2] ?? '')), -2500)];
        $res = []; $met = true;
        foreach ($checks as $n => $c) {
            $r = $out[$n] ?? ['code' => -1, 'out' => '(no result)'];
            $ok = $r['code'] >= 0 && ($c['expect'] !== '' ? str_contains($r['out'], $c['expect']) : $r['code'] === 0);
            $met = $met && $ok;
            $res[] = ['cmd' => $c['cmd'], 'expect' => $c['expect'], 'code' => $r['code'], 'ok' => $ok, 'out' => $r['out']];
        }
        $fp = sha1(json_encode([array_map(fn($r) => [$r['code'], $r['out']], $res), $git]));
        $same = $fp === $g['fp'] ? (int)$g['same'] + 1 : 0;
        $this->set($gid, ['state' => $met ? 'reporting' : 'checked', 'checked' => time(), 'result' => (string)json_encode($res, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'fp' => $fp, 'same' => $same]);
        if ($met) {
            $this->hub->log($g['session'], 'assistant', 'notice', I18n::t($this->app, 'Every check of the objective passes: the agent is asked for its report.'));
            $this->nudge($this->get($gid), "The objective is met: every check passes.\n\n" . $g['report'] . "\nDo not start new work.");
            return [200, ['ok' => true]];
        }
        $this->decide($this->get($gid));
        return [200, ['ok' => true]];
    }

    /** Worker tick: the objectives whose checks came back while the assistant was still reading the turn. */
    public function tick(bool $worker = false): void
    {
        $this->sync();
        foreach ($this->app->store->q("SELECT * FROM agent_goals WHERE state = 'checked'")->fetchAll() as $g) $this->decide($g, $worker);
        if ($worker) { $this->review()->tick(); $this->merge()->tick(); }
    }

    /** How long a turn waits for the worker's reading before it goes on with the board's plain word (1.59.0). */
    public const READ_WAIT = 300;
    private const SITUATION = ['question' => 'a question', 'blocked' => 'it is blocked', 'stage_done' => 'a step is done', 'error' => 'an error',
        'claims_done' => 'it says it is done', 'other' => 'other'];

    /** What follows a check that did not pass (see report). */
    private function decide(array $g, bool $worker = false): void
    {
        $s = $this->hub->get((string)$g['session']);
        if (!$s) return;
        $gid = (int)$g['id'];
        if ($this->hub->replyPending($s['id'])) { $this->set($gid, ['state' => 'working']); return; } // an answer already goes to it (yours, or the assistant's)
        if ($s['state'] === 'working') { $this->set($gid, ['state' => 'working']); return; } // it goes on already (you typed in its terminal)
        // 1.59.1: Claude Code hit its usage limit: retrying now fails the same way and spends the runs; it goes on once it resets
        $until = (int)($g['wait_until'] ?? 0);
        if ($until > time()) return;
        if ($until > 0 && (int)$g['checked'] < $until) { $this->set($gid, ['checked' => time(), 'why' => '']); $g['checked'] = time(); } // it reset: the reading starts now
        if ($until === 0 && ($reset = self::limitReset((string)$g['crash'], (string)$s['last_message'])) !== null) {
            $this->set($gid, ['wait_until' => $reset, 'why' => 'it waits for its usage limit to reset']);
            $this->hub->log($s['id'], 'assistant', 'notice', I18n::t($this->app, 'Claude Code hit its usage limit: the objective goes on at {time}.', ['time' => date('H:i', $reset)]));
            return;
        }
        // 1.128.0 (S-13; PRD: spending smoothed over the week, background work slows first): the plan's use reported by the
        // machines (Z-1) is ahead of the week's share: the objective waits until the share catches up (6 h at most), then goes on
        if (($wait = $this->hub->smoothWait()) > 0) {
            $this->set($gid, ['wait_until' => time() + $wait, 'why' => 'the plan is ahead of the week: it waits so the use stays even']);
            $this->hub->log($s['id'], 'assistant', 'notice', I18n::t($this->app, 'The plan is used ahead of the week: the objective waits until {time} so the use stays even.', ['time' => date('H:i', time() + $wait)]));
            return;
        }
        // 1.130.0 (S-5): objectives have their share of the plan's week (Activity → Quotas); the rest is kept for you
        if (($wait = $this->hub->shareWait()) > 0) {
            $this->set($gid, ['wait_until' => time() + $wait, 'why' => "the objectives' share of the plan's week is used: the rest is kept for you"]);
            $this->hub->log($s['id'], 'assistant', 'notice', I18n::t($this->app, "The objectives' share of the plan is used: the objective waits until {time}.", ['time' => date('H:i', time() + $wait)]));
            return;
        }
        $why = match (true) {
            (int)$g['same'] >= 2 && self::read($g) => 'no progress: it gave the same answer 3 times in a row',
            (int)$g['same'] >= 2 => 'no progress: the checks gave the same results 3 times in a row, and the project did not change',
            (int)$g['runs'] >= (int)$g['max_runs'] => 'it used all its runs',
            time() > (int)$g['deadline'] => 'it ran out of time',
            default => '',
        };
        if ($why !== '') {
            $this->set($gid, ['state' => 'paused', 'why' => $why]);
            $this->hub->log($s['id'], 'assistant', 'notice', I18n::t($this->app, 'Objective paused: {why}.', ['why' => I18n::t($this->app, $why)]));
            if ($this->hub->notifyMode() !== 'off') $this->app->notifier()->notify(I18n::t($this->app, 'Objective paused: {title}', ['title' => $g['title']]), I18n::t($this->app, $why), type: 'agent');
            return;
        }
        // 1.59.0: the assistant reads why it stopped (a question, a blocker, a stage done, an error) and writes the next run;
        // only what is not the objective's to decide waits for you. The model call is the worker's: a request does not wait for it.
        $pilot = $this->app->pilot();
        if ($pilot->goalReads() && time() - (int)$g['checked'] < self::READ_WAIT) { // after that, the board's plain word: no worker ran
            if (!$worker) return;
            $r = $pilot->goalResume($g, $s); // null: the model did not answer, the board's plain word goes
            if ($r === null && self::read($g)) return; // nothing else says where it stands: read again until READ_WAIT
            if ($r !== null) {
                if ($r['met']) {
                    $said = trim($r['summary'] . "\n" . I18n::t($this->app, 'According to its answer: no check was run.'));
                    if (!$this->review()->begin($g, $said)) $this->finish($this->get($gid), $said);
                    return;
                }
                if ($r['send']) {
                    $this->hub->log($s['id'], 'assistant', 'notice', I18n::t($this->app, 'The assistant read the turn ({situation}): {summary}', ['situation' => I18n::t($this->app, self::SITUATION[$r['situation']] ?? 'other'), 'summary' => $r['summary']]));
                    $this->nudge($g, $this->nextRun($g, $r['text']), true);
                    return;
                }
                $this->hub->log($s['id'], 'assistant', 'notice', I18n::t($this->app, 'This waits for you ({level}): {summary}', ['level' => $r['level'], 'summary' => $r['summary']]));
                $this->needsYou($g, $r['why'] !== '' ? $r['why'] : 'the agent asked something only you can answer', $r,
                    ($r['question'] !== '' ? $r['question'] : $r['summary']) . "\n" . I18n::t($this->app, 'Proposed:') . ' ' . mb_substr($r['text'], 0, 300));
                return;
            }
        }
        if (self::read($g)) { $why = 'the assistant could not read where the session stands: look at it, then answer it'; $this->needsYou($g, $why, null, I18n::t($this->app, $why)); return; }
        $miss = [];
        foreach (json_decode((string)$g['result'], true) ?: [] as $r) if (!$r['ok']) $miss[] = '$ ' . $r['cmd'] . ' → ' . self::checkMiss($r) . "\n" . mb_substr($r['out'], -1500);
        $text = 'The objective is not met yet (run ' . ((int)$g['runs'] + 1) . ' of ' . $g['max_runs'] . "). What the checks show:\n\n" . implode("\n\n", $miss)
            . "\n\nCarry on with the next step towards the objective.";
        $this->nudge($g, $text, true);
    }

    /**
     * 1.59.1: when Claude Code's usage limit resets (a time), if this run ended on it: its output after a crash, or a last
     * message that is only that error. The reset time it gives, else in an hour (5 minutes for a rate limit). null: not a limit.
     */
    public static function limitReset(string $crash, string $last = ''): ?int
    {
        $last = trim($last);
        $t = trim($crash) !== '' ? mb_substr($crash, -2000) : (mb_strlen($last) <= 400 && preg_match('/^(API Error|Claude AI usage limit|[^\n]{0,40}limit reached|You.ve hit your limit)/i', $last) ? $last : '');
        if ($t === '') return null;
        if (preg_match('/usage limit reached\|(\d{10})/i', $t, $m)) return max(time() + 60, (int)$m[1] + 60);
        if (preg_match('/usage limit|limit reached|hit your limit|limit will reset|resets? (at )?\d/i', $t)) return time() + 3600;
        if (preg_match('/\b429\b|rate.?limit/i', $t)) return time() + 300;
        return null;
    }

    /** 1.59.1: why a check does not pass, in words: its output lacks the text it needs, or its exit code. */
    public static function checkMiss(array $r): string
    {
        return ($r['expect'] ?? '') !== '' && (int)$r['code'] === 0 ? 'its output does not show "' . $r['expect'] . '"' : 'exit ' . $r['code'];
    }

    /** 1.59.0: the next run, as the assistant wrote it, then where the objective stands. */
    private function nextRun(array $g, string $text): string
    {
        $fail = [];
        foreach (json_decode((string)$g['result'], true) ?: [] as $r) if (!$r['ok']) $fail[] = '`' . $r['cmd'] . '` (' . self::checkMiss($r) . ')';
        return trim($text) . "\n\nObjective: {$g['title']} (run " . ((int)$g['runs'] + 1) . ' of ' . $g['max_runs'] . '). '
            . ($fail ? 'Checks not passing yet: ' . implode(', ', $fail) . '.' : '');
    }

    /** Send the session the board's word (not an answer of yours: it teaches nothing), and resume it. */
    private function nudge(array $g, string $text, bool $run = false): void
    {
        $s = $this->hub->get((string)$g['session']);
        if (!$s || !in_array($s['state'], ['waiting', 'working', 'ready'], true)) { $this->set((int)$g['id'], ['state' => 'stopped', 'why' => 'its session is not running']); return; }
        if (!$this->hub->say($s, $text, once: $run)) return;
        $this->set((int)$g['id'], ($g['state'] === 'reporting' ? [] : ['state' => 'working']) + ($run ? ['runs' => (int)$g['runs'] + 1] : []) + ['why' => '', 'ask' => '']);
    }

    /** An objective whose session ended or was stopped is stopped too; one whose session never started has failed. */
    public function sync(): void
    {
        foreach ($this->app->store->q("SELECT * FROM agent_goals WHERE state IN ('" . implode("','", self::ACTIVE) . "')")->fetchAll() as $g) {
            if ($g['session'] === '') {
                $j = $this->hub->job((int)$g['job']);
                if (!$j || in_array($j['state'], ['failed', 'cancelled'], true)) $this->set((int)$g['id'], ['state' => 'failed', 'why' => $j ? mb_substr((string)$j['log'], -300) : 'its session is gone']);
                continue;
            }
            $s = $this->hub->get($g['session']);
            if ($g['state'] === 'starting' && self::read($g)) { // opened with it (opening): its session has not reported yet
                if ($s) $this->set((int)$g['id'], ['state' => 'working']);
                elseif (time() - (int)$g['created'] > self::OPEN_WAIT) $this->set((int)$g['id'], ['state' => 'failed', 'why' => 'its session did not open']);
                continue;
            }
            if (!$s || in_array($s['state'], ['ended', 'stopped'], true)) $this->set((int)$g['id'], ['state' => 'stopped', 'why' => 'its session ended or was stopped']);
        }
    }

    public static function fold(string $x): string
    {
        return mb_strtolower(trim((string)preg_replace('/\s+/', ' ', strtr($x, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a', 'î' => 'i', 'ô' => 'o', 'û' => 'u', 'ù' => 'u', 'ç' => 'c', 'É' => 'e']))));
    }

    /** The objectives whose title or project holds these words: [all considered, the matches]. Live ones only, or all. */
    private function named(string $name, bool $live): array
    {
        $want = self::fold($name);
        $states = array_merge(self::ACTIVE, ['paused']);
        $all = $live ? $this->app->store->q('SELECT * FROM agent_goals WHERE state IN (' . implode(',', array_fill(0, count($states), '?')) . ') ORDER BY id', $states)->fetchAll()
            : $this->app->store->q('SELECT * FROM agent_goals ORDER BY updated DESC, id DESC LIMIT 50')->fetchAll();
        return [$all, array_values(array_filter($all, fn($g) => $want !== '' && (str_contains(self::fold((string)$g['title']), $want) || str_contains(self::fold(AgentHub::projectOf((string)$g['cwd'])), $want))))];
    }

    /**
     * The objectives without a repository (1.165.0, J3-1; PRD R160): the director's directives, a team of roles that works
     * without a folder. Same answer: [all considered, the matches], live ones only (running, finalizing) or the 20 latest.
     */
    private function teamsNamed(string $name, bool $live): array
    {
        $space = (int)$this->app->space;
        $all = $live ? $this->app->store->q("SELECT * FROM directives WHERE status IN ('running','finalizing') AND space = ? ORDER BY id", [$space])->fetchAll()
            : $this->app->store->directives(20, $space);
        $want = self::fold($name);
        return [$all, array_values(array_filter($all, fn($d) => $want !== '' && str_contains(self::fold((string)$d['title']), $want)))];
    }

    /** One objective without a repository, in a sentence: its state, its parts done, how old; done, the start of its result. */
    private function teamLine(array $d, bool $full): string
    {
        $app = $this->app;
        $w = $app->store->directiveWorkers((int)$d['id']);
        $done = count(array_filter($w, fn($x) => in_array($x['status'], ['done', 'failed', 'cancelled'], true)));
        $state = I18n::t($app, match ((string)$d['status']) { 'running' => 'working', 'finalizing' => 'writing its report', 'done' => 'done', 'cancelled' => 'stopped', 'failed' => 'failed', default => (string)$d['status'] });
        $text = I18n::t($app, '« {title} »: {state}, {done} of {n} parts done, no repository', ['title' => $d['title'], 'state' => $state, 'done' => $done, 'n' => count($w)])
            . ' (' . AgentHub::ago($app, time() - (int)($d['finished'] ?: $d['ts'])) . ').';
        if ($d['status'] === 'done') {
            $result = trim((string)preg_replace('/\s+/', ' ', str_replace(['**', '#', '`'], '', (string)$d['result'])));
            if (!$full) $text .= ' ' . I18n::t($app, 'Open the app to read its report.');
            elseif ($result !== '') $text .= ' ' . I18n::t($app, 'Its report: {start}', ['start' => mb_substr($result, 0, 300)]);
        }
        return $text;
    }

    /**
     * « où en est l'objectif migration ? », « compte rendu de l'objectif migration » (1.121.0, B-1): one objective's state in
     * one or two sentences, without the model: its state, turns, checks passed, how old; done, the start of its report (in
     * the app only: $full). With no name, every objective running, one line each.
     */
    public function statusText(string $name, bool $full = true): string
    {
        $app = $this->app;
        $word = fn(string $st) => I18n::t($app, match ($st) { 'starting' => 'starting', 'working' => 'working', 'checking', 'checked' => 'checking its work',
            'needs_you' => 'waiting for you', 'reporting' => 'writing its report', 'reviewing' => 'reviewed by another session', 'merging' => 'waiting for its merge', 'done' => 'done', 'stopped' => 'stopped', 'paused' => 'paused', 'failed' => 'failed', default => $st });
        $line = function (array $g) use ($app, $word, $full): string {
            $res = json_decode((string)$g['result'], true) ?: [];
            $ok = count(array_filter($res, fn($r) => !empty($r['ok'])));
            $text = I18n::t($app, '« {title} »: {state}, turn {runs} of {max}', ['title' => $g['title'], 'state' => $word((string)$g['state']), 'runs' => (int)$g['runs'], 'max' => (int)$g['max_runs']])
                . ($res ? ', ' . I18n::t($app, '{ok} of {n} checks pass', ['ok' => $ok, 'n' => count($res)]) : '')
                . ' (' . AgentHub::ago($app, time() - (int)$g['updated']) . ').';
            if ($g['state'] === 'needs_you') $text .= ' ' . I18n::t($app, 'Read its question with « lis-moi la question ».');
            if ($g['state'] === 'done') {
                $s = $g['session'] !== '' ? $this->hub->get((string)$g['session']) : null;
                $report = trim((string)preg_replace('/\s+/', ' ', str_replace(['**', '#', '`'], '', (string)($s['last_message'] ?? ''))));
                if (!$full) $text .= ' ' . I18n::t($app, 'Open the app to read its report.');
                elseif ($report !== '') { // its first sentences, about 60 characters at least, 400 at most
                    $start = '';
                    foreach (preg_split('/(?<=[.!?])\s+/u', $report) as $sent) { $start = trim("$start $sent"); if (mb_strlen($start) >= 60) break; }
                    $text .= ' ' . I18n::t($app, 'Its report: {start}', ['start' => mb_substr($start, 0, 400)]);
                }
            }
            return $text;
        };
        $team = fn(array $d) => $this->teamLine($d, $full);
        if (trim($name) === '') {
            [$all] = $this->named('', true);
            [$teams] = $this->teamsNamed('', true);
            $dev = $app->teamDev()->named(''); // 1.173.0: the development objectives given to the team
            $vis = $app->teamVisibility()->named(''); // the visibility objective given to the team
            $lines = [...array_map($line, $all), ...array_map($team, $teams), ...array_map(fn($o) => $app->teamDev()->line($o, false), $dev), ...array_map(fn($o) => $app->teamVisibility()->line($o, false), $vis)];
            return $lines ? implode(' ', array_slice($lines, 0, 5)) . (count($lines) > 5 ? ' ' . I18n::t($app, '({n} more after this one.)', ['n' => count($lines) - 5]) : '')
                : I18n::t($app, 'No objective is running.');
        }
        [$all, $hit] = $this->named($name, false);
        if (!$hit) {
            [, $teams] = $this->teamsNamed($name, false);
            if (!$teams && ($dev = $app->teamDev()->named($name))) return $app->teamDev()->line($dev[0], $full);
            if (!$teams && ($vis = $app->teamVisibility()->named($name))) return $app->teamVisibility()->line($vis[0], $full);
            if (!$teams) return I18n::t($app, 'No objective matches « {name} ».', ['name' => $name]);
            $live = array_values(array_filter($teams, fn($d) => in_array($d['status'], ['running', 'finalizing'], true)));
            return $team(($live ?: $teams)[0]);
        }
        $live = array_values(array_filter($hit, fn($g) => in_array($g['state'], [...self::ACTIVE, 'paused'], true)));
        return $line(($live ?: $hit)[0]); // the running one, else the latest
    }

    /**
     * « arrête l'objectif migration » (1.120.0, B-2; PRD R105): the running or paused objectives whose title or project holds
     * these words (case and accents aside). Exactly one is stopped; returns what to say.
     */
    public function stopNamed(string $name): string
    {
        [$all, $hit] = $this->named($name, true);
        [$teams, $teamHit] = $this->teamsNamed($name, true); // 1.165.0: the objectives without a repository too
        $titles = fn(array $l) => implode(', ', array_map(fn($g) => $g['title'], $l));
        if (!$hit && !$teamHit) { // 1.173.0: a development objective given to my agent team
            $dev = array_values(array_filter($this->app->teamDev()->named($name), fn($o) => $o['state'] === 'running' && trim($name) !== ''));
            if (count($dev) === 1) { try { return $this->app->teamDev()->stop($dev[0]); } catch (\RuntimeException $e) { return $e->getMessage(); } }
            $vis = array_values(array_filter($this->app->teamVisibility()->named($name), fn($o) => $o['state'] === 'running' && trim($name) !== ''));
            if (count($vis) === 1) return $this->app->teamVisibility()->stop($vis[0]);
        }
        if (!$hit && !$teamHit) return $all || $teams ? I18n::t($this->app, 'No running objective matches « {name} ». Running: {list}.', ['name' => $name, 'list' => $titles([...$all, ...$teams])])
            : I18n::t($this->app, 'No objective is running.');
        if (count($hit) + count($teamHit) > 1) return I18n::t($this->app, 'Several objectives match « {name} »: {list}. Say which.', ['name' => $name, 'list' => $titles([...$hit, ...$teamHit])]);
        if ($teamHit) {
            $this->app->director()->steer((int)$teamHit[0]['id'], 'cancel');
            return I18n::t($this->app, 'Stopped the objective « {title} »: its team is stopped.', ['title' => $teamHit[0]['title']]);
        }
        $this->act((int)$hit[0]['id'], 'stop');
        return I18n::t($this->app, 'Stopped the objective « {title} »: its agent is stopped.', ['title' => $hit[0]['title']]);
    }

    /** Stop an objective (and its session), or let a paused one go on: more runs and time, its checks again. */
    public function act(int $gid, string $act, string $text = ''): array
    {
        $g = $this->get($gid) ?? throw new \InvalidArgumentException('no such objective');
        if ($act === 'stop') {
            if (!in_array($g['state'], self::ACTIVE, true) && $g['state'] !== 'paused') throw new \InvalidArgumentException('This objective is not running.');
            $this->set($gid, ['state' => 'stopped', 'why' => 'stopped by you']);
            if (self::read($g)) $this->merge()->stop($g);
            if (self::read($g)) $this->hub->log($g['session'], 'you', 'notice', I18n::t($this->app, 'Objective stopped: the session stays open.'));
            elseif ($g['session'] !== '') { try { $this->hub->stop($g['session']); } catch (\InvalidArgumentException) {} }
            elseif ($g['job']) { try { $this->hub->stop('job:' . $g['job']); } catch (\InvalidArgumentException) {} }
        } elseif ($act === 'resume') {
            if (!in_array($g['state'], ['paused', 'needs_you'], true)) throw new \InvalidArgumentException('Only a paused objective can go on.');
            $this->set($gid, ['state' => self::read($g) ? 'checked' : 'checking', 'checked' => time(), 'sent' => 0, 'same' => 0, 'fp' => '', 'ask' => '', 'max_runs' => max((int)$g['max_runs'], (int)$g['runs'] + 10),
                'deadline' => max((int)$g['deadline'], time() + 4 * 3600), 'why' => '']);
        } elseif ($act === 'send') { // 1.59.0: what waited for you, answered: the proposal, or your words
            if ($g['state'] !== 'needs_you') throw new \InvalidArgumentException('Nothing of this objective waits for you.');
            $text = trim($text) !== '' ? trim($text) : (string)((json_decode((string)$g['ask'], true) ?: [])['text'] ?? '');
            if ($text === '') throw new \InvalidArgumentException('Write the reply.');
            $this->set($gid, ['ask' => '']);
            $this->hub->log((string)$g['session'], 'you', 'notice', I18n::t($this->app, 'Your answer goes to the objective.'));
            $this->nudge($this->get($gid), $this->nextRun($g, $text), true);
        } elseif ($act === 'forget') {
            if (in_array($g['state'], self::ACTIVE, true) || $g['state'] === 'paused') throw new \InvalidArgumentException('Stop it first.');
            $this->app->store->q('DELETE FROM agent_goals WHERE id = ?', [$gid]); $this->hub->touch();
            return ['ok' => true];
        } else throw new \InvalidArgumentException('stop, resume, send or forget');
        return ['goal' => $this->shape($this->get($gid))];
    }

    /** The session of an objective reported for the first time: job $job of the board runs it. */
    public function sessionStarted(int $job, string $session): void
    {
        $this->app->store->q("UPDATE agent_goals SET session = ?, state = CASE WHEN state = 'starting' THEN 'working' ELSE state END, updated = ? WHERE job = ? AND session = ''", [$session, time(), $job]);
    }

    /** You answered in the session itself: the objective goes on (1.59.1). */
    public function answered(string $session): void
    {
        if (($g = $this->of($session)) && $g['state'] === 'needs_you') $this->set((int)$g['id'], ['state' => 'working', 'ask' => '', 'why' => '']);
    }

    /** The objective whose checks this machine's listener should run now, null when none; not offered again before CHECK_WAIT. */
    public function toCheck(string $machine): ?array
    {
        $g = $this->app->store->q("SELECT * FROM agent_goals WHERE machine = ? AND state = 'checking' AND sent < ? ORDER BY id LIMIT 1", [$machine, time() - self::CHECK_WAIT])->fetch();
        if (!$g) return null;
        $this->app->store->q('UPDATE agent_goals SET sent = ?, updated = ? WHERE id = ?', [time(), time(), $g['id']]);
        return ['id' => (int)$g['id'], 'cwd' => $g['cwd'], 'commands' => array_column(json_decode($g['checks'], true) ?: [], 'cmd')];
    }
}
