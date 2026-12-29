<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The Claude Code sessions my agent team keeps open (1.271.0, agent-network 0.71.0, decision 93): opened on a repository by its
 * name, as many as wanted, each on its own branch, then talked to in the Claude app or from Agents. The master
 * runs its commands directly, without a model, so an answer takes seconds. The address in the Claude app comes about half a
 * minute after the start: it is sent as a notice (follow()).
 */
final class CodeSessions
{
    public const ID = '/^cs-[0-9a-f]{12}$/D';
    /** The rules of a project (code pack) that let a session of it be talked to. */
    private const RULES = ['companion', 'live'];
    /** The name of a project's session when none is said: the master's own. */
    private const NAME = 'companion';
    private const BRANCH = '#^[A-Za-z0-9][A-Za-z0-9._/-]{0,99}$#D';
    private const MAX_NAME = 40;
    private const MAX_TASK = 8000;
    private const MAX_TITLE = 120;
    /** The master prepares a container, or waits for a session to push its work, before it answers. */
    private const OPEN_WAIT = 120;
    private const STOP_WAIT = 150;
    private const MAX_RESULT = 400;
    /** How code-stop says that everything the session did is on its branch. */
    private const PUSHED = '/; (?:pushed to fleet\/|no commit: nothing to push)/';
    private const OPENING = 'team.sessions.opening';
    /** Without an address after that long, the person is told so. */
    private const ADDRESS_WAIT = 300;
    /** The other coder: alone on a task, on the person's Google plan; nobody talks to it on the way. */
    public const GEMINI = 'gemini';
    public const FOLLOW_EVERY = 10;
    private const TOOL = 'team_session_open';

    private ?array $projects = null;

    public function __construct(private App $app) {}

    /** The team is connected, and this assistant's offer holds it. */
    public function available(): bool
    {
        return $this->app->team()->configured() && !Trade::hides(Trade::withheld(), self::TOOL);
    }

    // ---------- the master ----------

    /** @return list<array{id:string, project:string, name:string, branch:string, started:int, running:bool, address:string}> those that can be talked to */
    public function all(): array
    {
        $out = [];
        foreach ((array)($this->app->team()->call('GET', '/api/sessions')['sessions'] ?? []) as $s) {
            if (!is_array($s) || !preg_match(self::ID, (string)($s['id'] ?? '')) || empty($s['live'])) continue;
            $address = (string)($s['address'] ?? '');
            $out[] = ['id' => (string)$s['id'], 'project' => AgentNetwork::clean($s['project'] ?? '', 60), 'name' => AgentNetwork::clean($s['name'] ?? '', 80), 'branch' => AgentNetwork::clean($s['branch'] ?? '', 100),
                'started' => (int)($s['started'] ?? 0), 'running' => ($s['state'] ?? '') === 'running', 'address' => preg_match('#^https://claude\.ai/[A-Za-z0-9/_-]{1,200}$#D', $address) ? $address : ''];
        }
        return $out;
    }

    /** @return list<array{id:string, project:string, name:string, branch:string, started:int, running:bool, address:string}> */
    public function running(): array { return array_values(array_filter($this->all(), fn($s) => $s['running'])); }

    /** @return list<array{name:string, open:bool}> the team's projects, and whether a session of them can be kept open */
    public function projects(): array
    {
        if ($this->projects !== null) return $this->projects;
        $out = [];
        foreach ((array)($this->app->team()->call('GET', '/api/sessions/projects', null, self::OPEN_WAIT)['projects'] ?? []) as $p) {
            if (!is_array($p) || !preg_match(AgentNetwork::PROJECT, (string)($p['name'] ?? ''))) continue;
            $rules = array_map(fn($r) => explode('=', (string)$r)[0], (array)($p['rules'] ?? []));
            $out[] = ['name' => (string)$p['name'], 'open' => (bool)array_intersect($rules, self::RULES) && !array_intersect($rules, ['client', 'europe'])];
        }
        return $this->projects = $out;
    }

    // ---------- names, as they are said ----------

    /** A name without what a voice does not say: case, accents, spaces and dashes. */
    private static function key(string $name): string { return (string)preg_replace('/[^a-z0-9]+/', '', Goals::fold($name)); }

    /**
     * The names this one may be: the same, else those that hold it, else those a letter or two away.
     * @param list<string> $names @return list<string>
     */
    public static function closest(string $said, array $names): array
    {
        $want = self::key($said);
        if ($want === '') return [];
        $pick = fn(callable $fits) => array_values(array_unique(array_filter($names, $fits)));
        return $pick(fn($n) => self::key($n) === $want)
            ?: (strlen($want) < 3 ? [] : ($pick(fn($n) => str_contains(self::key($n), $want))
            ?: $pick(fn($n) => levenshtein(self::key($n), $want) <= max(1, intdiv(strlen($want), 5)))));
    }

    /** A session's name, from the words said: it also ends its branch, fleet/<name>. */
    private static function slug(string $said): string
    {
        return trim(substr(trim((string)preg_replace('/[^a-z0-9]+/', '-', Goals::fold($said)), '-'), 0, self::MAX_NAME), '-');
    }

    // ---------- open, list, stop: what to do, and what to say ----------

    /** The one project these words name, that takes sessions which stay open; an InvalidArgumentException says why there is none. */
    public function project(string $said): string
    {
        $projects = array_column($this->projects(), 'open', 'name');
        $fits = self::closest($said, array_map('strval', array_keys($projects)));
        if (count($fits) > 1) throw new \InvalidArgumentException($this->t('Several projects match « {name} »: {list}. Say which.', ['name' => $said, 'list' => implode(', ', array_slice($fits, 0, 6))]));
        if (!$fits) throw new \InvalidArgumentException($this->t('My agent team has no project « {name} ». It has: {list}. To add one: Agents, Options, « Git repositories ».', ['name' => $said, 'list' => implode(', ', array_slice(array_keys($projects), 0, 12)) ?: '-']));
        if (!$projects[$fits[0]]) throw new \InvalidArgumentException($this->t('« {name} » does not take sessions that stay open: it is closed, a client\'s, or not open yet. See Agents, Options, « Git repositories ».', ['name' => $fits[0]]));
        return $fits[0];
    }

    /** Whether these words name that project for sure: its name, or whole words of it (« anki » for talixio-anki). A letter away is not. */
    public function sure(string $said): bool
    {
        $words = self::slug($said);
        return str_contains('-' . self::slug($this->project($said)) . '-', "-$words-") || self::key($said) === self::key($this->project($said));
    }

    /**
     * Opens a session. $another: beside the one already there. $done: what must be true for its task to be finished, and the
     * assistant follows it until then (1.288.0, Goals). An error of the person's words is an InvalidArgumentException.
     * @return array{say:string, links:list<string>, id:string}
     */
    public function open(string $project, string $name = '', string $branch = '', string $task = '', bool $another = false, string $done = ''): array
    {
        $project = $this->project($project);
        if ($branch !== '' && !preg_match(self::BRANCH, $branch)) throw new \InvalidArgumentException($this->t('« {name} » is not a branch name.', ['name' => $branch]));
        $name = self::slug($name !== '' ? $name : basename($branch)) ?: self::NAME;
        $goals = $this->app->agentHub()->goals();
        $objective = trim($done) !== '' ? $goals->asked(MissionSources::line($task !== '' ? $task : $name, self::MAX_TITLE), $done) : null;
        $first = $objective ? trim($task . "\n\n" . $goals->told($objective)) : $task;
        if (mb_strlen($first) > self::MAX_TASK) throw new \InvalidArgumentException($this->t('The task is too long for a session: at most {n} characters.', ['n' => self::MAX_TASK]));
        if ($another) $name = $this->free($project, $name);
        $body = array_filter(['project' => $project, 'name' => $name, 'branch' => $branch, 'task' => $first], fn($v) => $v !== '');
        $s = $this->app->team()->call('POST', '/api/sessions', $body, self::OPEN_WAIT);
        if (!preg_match(self::ID, (string)($s['id'] ?? ''))) throw new \RuntimeException('The agent team opened nothing it could name.');
        $who = ['name' => $name, 'project' => $project];
        if (!empty($s['already'])) {
            $links = array_values(array_filter(array_column(array_filter($this->running(), fn($r) => $r['id'] === $s['id']), 'address')));
            if ($objective) {
                $goals->follow('fleet:' . $s['id'], $objective['title'], $objective['done'], $task);
                return ['say' => $this->t('The session {name} on {project} was already open: I gave it the objective, and I follow it until it is reached.', $who), 'links' => $links, 'id' => (string)$s['id']];
            }
            return ['say' => $this->t('The session {name} on {project} is already open. For one more, say « another session on {project} ».', $who), 'links' => $links, 'id' => (string)$s['id']];
        }
        $this->app->store->set(self::OPENING, json_encode([...$this->opening(), $who + ['id' => (string)$s['id'], 'at' => time()]], JSON_UNESCAPED_UNICODE));
        if ($objective) {
            $goals->opening($objective, (string)$s['id'], $project);
            return ['say' => $this->t('I open the session {name} on {project} and follow it until it is reached. You will find it in Projects, and I come to you only for a decision that is yours.', $who), 'links' => [], 'id' => (string)$s['id']];
        }
        return ['say' => $this->t('I open the session {name} on {project}, on its own branch. You will find it in the Claude app, tab Code; I send you its link in about half a minute.', $who), 'links' => [], 'id' => (string)$s['id']];
    }

    /**
     * Gives a task to Gemini (1.303.0, agent-network 0.90.0): the team refuses a repository that is not public, unless its settings allow it.
     * @return array{say:string, links:list<string>}
     */
    public function gemini(string $project, string $name, string $task): array
    {
        $project = $this->project($project);
        if (trim($task) === '') throw new \InvalidArgumentException($this->t('Say what Gemini should do on {project}: it works alone on a task, nobody talks to it on the way.', ['project' => $project]));
        if (mb_strlen($task) > self::MAX_TASK) throw new \InvalidArgumentException($this->t('The task is too long for a session: at most {n} characters.', ['n' => self::MAX_TASK]));
        $s = $this->app->team()->call('POST', '/api/sessions', ['project' => $project, 'name' => self::slug($name) ?: self::GEMINI, 'task' => $task, 'agent' => self::GEMINI], self::OPEN_WAIT);
        if (!preg_match(self::ID, (string)($s['id'] ?? ''))) throw new \RuntimeException('The agent team opened nothing it could name.');
        return ['say' => $this->t('Gemini works on {project}, on the branch {branch}. Follow it in Agents: its result comes there.', ['project' => $project, 'branch' => AgentNetwork::clean($s['branch'] ?? '', 100)]), 'links' => []];
    }

    /**
     * Opens the session that reads the work of another (GoalReview, 1.291.0), from the branch that one works on.
     * @param callable(string): string $task its task, given that branch. @return string its id
     */
    public function review(string $id, int $goal, callable $task): string
    {
        $of = array_column($this->running(), null, 'id')[$id] ?? throw new \InvalidArgumentException('its session is not open at the team');
        $s = $this->app->team()->call('POST', '/api/sessions', ['project' => $of['project'], 'name' => "review-$goal", 'branch' => $of['branch'], 'task' => mb_substr($task($of['branch']), 0, self::MAX_TASK)], self::OPEN_WAIT);
        if (!preg_match(self::ID, (string)($s['id'] ?? ''))) throw new \RuntimeException('The agent team opened nothing it could name.');
        return (string)$s['id'];
    }

    public function close(string $id): void { $this->app->team()->call('POST', "/api/sessions/$id/stop", [], self::STOP_WAIT); }

    /** This name, or the first one free after it on that project: export, export-2, export-3… */
    private function free(string $project, string $name): string
    {
        $taken = array_column(array_filter($this->all(), fn($s) => $s['project'] === $project), 'name');
        for ($i = 1, $try = $name; in_array($try, $taken, true); $try = ($name === self::NAME ? 'session' : $name) . '-' . ++$i);
        return $try;
    }

    /** @return array{say:string, links:list<string>} */
    public function listed(): array
    {
        $open = $this->running();
        if (!$open) return ['say' => $this->t('My agent team has no session open.'), 'links' => []];
        $lines = array_map(fn($s) => $this->t('{name} on {project}', $s) . ($s['started'] > 0 ? ' (' . AgentHub::ago($this->app, time() - $s['started']) . ')' : ''), $open);
        return ['say' => $this->t('Sessions open: {n}.', ['n' => count($open)]) . ' ' . implode(', ', $lines) . '.',
            'links' => array_values(array_map(fn($s) => "[{$s['name']}, {$s['project']}]({$s['address']})", array_filter($open, fn($s) => $s['address'] !== '')))];
    }

    /** The one open session these words name (its name, its project, or both); with none said, the only one there. */
    public function session(string $said): array
    {
        $open = $this->running();
        $label = fn(array $s) => $this->t('{name} on {project}', $s);
        $all = implode(', ', array_map($label, $open));
        if (!$open) throw new \InvalidArgumentException($this->t('My agent team has no session open.'));
        $hit = $said === '' ? $open : $this->named($said, $open);
        if (!$hit) throw new \InvalidArgumentException($this->t('No open session matches « {name} ». Open: {list}.', ['name' => $said, 'list' => $all]));
        if (count($hit) > 1) throw new \InvalidArgumentException($this->t('Several sessions are open: {list}. Say which.', ['list' => implode(', ', array_map($label, $hit))]));
        return $hit[0];
    }

    /** Stops the session these words name. */
    public function stop(string $said): string
    {
        $s = $this->session($said);
        $result = AgentNetwork::clean($this->app->team()->call('POST', "/api/sessions/{$s['id']}/stop", [], self::STOP_WAIT)['result'] ?? '', self::MAX_RESULT);
        // the master answers the same way when the session was cut or its push refused: what it says is what is told
        if (!preg_match(self::PUSHED, $result)) return $this->t('The session {name} on {project} is stopped, but nothing says that all its work is on the branch {branch}. The team says: {why}', $s + ['why' => $result !== '' ? $result : '-']);
        return $this->t('The session {name} on {project} is stopped, and its work is pushed on the branch {branch}. Opened again under this name, it takes up its conversation.', $s);
    }

    private function named(string $said, array $open): array
    {
        if (preg_match(self::ID, $said)) return array_values(array_filter($open, fn($s) => $s['id'] === $said));
        $by = fn(array $sessions, string $field, string $word) => array_values(array_filter($sessions, fn($s) => in_array($s[$field], self::closest($word, array_column($sessions, $field)), true)));
        if (preg_match('/^(.+?)\s+(?:sur|de|du|dans|on|of|in)\s+(.+)$/iu', $said, $m)) return $by($by($open, 'project', $m[2]), 'name', $m[1]);
        return $by($open, 'name', $said) ?: $by($open, 'project', $said);
    }

    // ---------- its link, once it has one ----------

    private function opening(): array
    {
        $list = json_decode($this->app->store->get(self::OPENING, '[]'), true);
        return is_array($list) ? array_values(array_filter($list, 'is_array')) : [];
    }

    /** The worker's: the address of each session just opened, or why it has none, said once. Returns how many were said. */
    public function follow(?int $now = null): int
    {
        $now ??= time();
        if (!($wait = $this->opening()) || !$this->available()) return 0;
        $byId = array_column($this->all(), null, 'id');
        $left = []; $told = 0;
        foreach ($wait as $o) {
            $s = $byId[$o['id'] ?? ''] ?? null;
            $gone = $s !== null && !$s['running'];
            $late = $now - (int)($o['at'] ?? 0) > self::ADDRESS_WAIT;
            if (($s['address'] ?? '') === '' && !$gone && !$late) { $left[] = $o; continue; }
            [$title, $text] = ($s['address'] ?? '') !== '' && !$gone ? [$this->t('The session {name} on {project} is open', $o), $s['address']]
                : [$this->t('The session {name} on {project} did not open', $o), $this->t('It may be that the team\'s Claude sign-in has expired: renew it in Agents, Options, « AI sign-ins ».')];
            try { $this->app->notifier()->notify($title, $text, level: 'internal', type: 'agent'); $told++; }
            catch (\Throwable $e) { Log::info('team sessions: notice failed: ' . $e->getMessage()); }
        }
        // read again: one may have been opened meanwhile
        $seen = array_column($wait, 'id'); $kept = array_column($left, 'id');
        $this->app->store->set(self::OPENING, json_encode(array_values(array_filter($this->opening(), fn($o) => !in_array($o['id'] ?? '', $seen, true) || in_array($o['id'] ?? '', $kept, true))), JSON_UNESCAPED_UNICODE));
        return $told;
    }

    private function t(string $text, array $vars = []): string { return I18n::t($this->app, $text, $vars); }
}
