<?php
declare(strict_types=1);
namespace Talixio;

/** The model's tools over the sessions my agent team keeps open (1.271.0, CodeSessions): opening and stopping are asked first. */
final class CodeSessionTools
{
    /** What the words of a call were found to name, for its request: the request shows it, and only that is carried out. */
    private array $found = [];

    public function __construct(private Tools $tools, private App $app) {}

    public function register(): void
    {
        $this->tools->register('team_session_open', 'Open a Claude Code session that stays open on one of my agent team\'s repositories, which the user then talks to in the Claude app (Remote Control) or in Agents: '
            . '« lance-moi une session sur le projet X », « ouvre une session pour X en remote ». As many as wanted, several per project, each with its name and its own branch fleet/<name>. '
            . 'To have it led to an objective (« mène … jusqu\'au bout sur le projet X », « fais en sorte que … »), say in done what must be true for it to be finished: the assistant then follows it, answers what is technical, and comes to the user only for what is theirs. One approval for both. goal_follow is for a session already open. '
            . 'For a piece of work to do alone and hand over as a branch, use team_code_session instead. The project may be said loosely: the team\'s list is searched. The user approves first.',
            ['project' => ['type' => 'string', 'description' => 'the repository, as the user said it'], 'name' => ['type' => 'string', 'description' => 'optional: a short name for the session, its subject; the same name again takes up that session\'s conversation'],
             'branch' => ['type' => 'string', 'description' => 'optional: the branch its work starts from'], 'task' => ['type' => 'string', 'description' => 'optional: what it should do, self-contained: the whole goal and where to stop, not a first small step'],
             'done' => ['type' => 'string', 'description' => 'optional: what must be true and shown for it to be finished, in the user\'s words'],
             'agent' => ['type' => 'string', 'enum' => ['claude', CodeSessions::GEMINI], 'description' => 'optional: gemini when the user asks for Gemini. It works alone on task, which it then needs, on public repositories; done, branch and another do not apply'],
             'another' => ['type' => 'boolean', 'description' => 'optional: one more beside the session already open under that name']], ['project'],
            function (array $a) {
                if (($g = $this->tools->outsideRuntime('Open a Claude Code session on my agent team')) !== null) return $g;
                if (self::byGemini($a)) return $this->said(fn($s) => $s->gemini($this->same($s, (string)$a['project']), (string)($a['name'] ?? ''), (string)($a['task'] ?? '')));
                return $this->said(fn($s) => $s->open($this->same($s, (string)$a['project']), (string)($a['name'] ?? ''), (string)($a['branch'] ?? ''), (string)($a['task'] ?? ''), !empty($a['another']), (string)($a['done'] ?? '')));
            },
            fn(array $a) => self::byGemini($a) ? 'Give a task to Gemini, on ' . $this->shown((string)$a['project']) . " (its code goes to Google, on your plan):\n" . AgentNetwork::shown((string)($a['task'] ?? ''), 1200)
                : 'Open a Claude Code session on ' . $this->shown((string)$a['project']) . (trim((string)($a['name'] ?? '')) !== '' ? ', named ' . mb_substr((string)$a['name'], 0, 60) : '')
                . (trim((string)($a['branch'] ?? '')) !== '' ? ', from the branch ' . mb_substr((string)$a['branch'], 0, 100) : '') . (trim((string)($a['task'] ?? '')) !== '' ? ":\n" . AgentNetwork::shown((string)$a['task'], trim((string)($a['done'] ?? '')) !== '' ? Goals::MAX_GUIDE : 1200) : '')
                . (trim((string)($a['done'] ?? '')) !== '' ? "\nThe assistant follows it for " . Goals::FOLLOW_HOURS . " h at most, until: " . AgentNetwork::shown((string)$a['done'], Goals::MAX_DONE) . "\nWhen a session of that name is already open, it is the one given this objective." : ''),
            fn(array $a) => ['project' => $this->pinned($this->app->codeSessions()->project((string)($a['project'] ?? '')), (string)($a['project'] ?? ''))] + $a);
        $this->tools->register('team_session_list', 'The Claude Code sessions my agent team keeps open, each with its project and its link in the Claude app; with projects, the repositories one can be opened on.',
            ['projects' => ['type' => 'boolean', 'description' => 'optional: the repositories instead']], [],
            fn(array $a) => $this->said(fn($s) => empty($a['projects']) ? $s->listed()
                : ['say' => 'Projects a session can stay open on: ' . (implode(', ', array_column(array_filter($s->projects(), fn($p) => $p['open']), 'name')) ?: 'none') . '.', 'links' => []]));
        $this->tools->register('team_session_stop', 'Stop one of the Claude Code sessions my agent team keeps open (its name, its project, or « name on project »): its work is pushed first, and opened again under the same name it takes up its conversation. The user approves first.',
            ['session' => ['type' => 'string']], ['session'],
            fn(array $a) => $this->said(fn($s) => ['say' => $s->stop(trim((string)($a['session'] ?? ''))), 'links' => []]),
            fn(array $a) => 'Stop the Claude Code session ' . $this->shown((string)$a['session']) . ' of my agent team (its work is pushed)',
            function (array $a) {
                $s = $this->app->codeSessions()->session(trim((string)($a['session'] ?? '')));
                return ['session' => $this->pinned($s['id'], "{$s['name']} on {$s['project']}")] + $a;
            });
        $this->tools->register(MergeAsks::TOOL, 'Show again the request of a merge that waits for the user: « fusionne », « vas-y, fusionne le travail de X », « accepte la fusion ». Only what my agent team already checked and asked for can be accepted; the user says yes on the request itself.',
            ['session' => ['type' => 'string', 'description' => 'the session or its project, as the user said it'], 'commit' => ['type' => 'string', 'description' => 'leave it out: it is filled in']], ['session'],
            fn(array $a) => $this->told(fn() => $this->app->mergeAsks()->accept($a)),
            fn(array $a) => $this->app->mergeAsks()->summary($a),
            fn(array $a) => $this->app->mergeAsks()->named(trim((string)($a['session'] ?? ''))));
        $this->tools->register('team_repository_list', 'The git repositories (GitHub, GitLab) my agent team can reach, and whether Claude Code sessions may be opened on each: open, closed, a client\'s, or not decided yet.', [], [],
            fn(array $a) => $this->told(function () {
                $all = $this->app->codeRepositories()->all();
                return implode("\n", array_map(fn($r) => "{$r['path']} ({$r['forge']}): " . ($r['state'] === 'new' ? 'not open' : $r['state']), $all['repositories']))
                    . implode('', array_map(fn($s) => "\n{$s['forge']} did not answer.", $all['silent']));
            }));
        $this->tools->register('team_repository_set', 'Open one of the user\'s git repositories to my agent team\'s Claude Code sessions, close it, or mark it as a client\'s (never opened to Claude): « ajoute le dépôt X », « ouvre X aux sessions », « ferme X aux sessions », « X est à un client ». The user approves first. Never ask for a git token, nor take one: it is typed on the team\'s machine.',
            ['repository' => ['type' => 'string', 'description' => 'its name, or group/name when several share it'], 'state' => ['type' => 'string', 'enum' => CodeRepositories::STATES]], ['repository', 'state'],
            function (array $a) {
                if (($g = $this->tools->outsideRuntime('Choose the repositories of my agent team')) !== null) return $g;
                return $this->told(function () use ($a) {
                    $r = $this->app->codeRepositories()->set((string)$a['repository'], (string)$a['state']);
                    return "{$a['repository']}: {$a['state']}." . ($r['warning'] === '' ? '' : " Tell the user: {$r['warning']}");
                });
            },
            fn(array $a) => match ((string)($a['state'] ?? '')) { 'open' => 'Open to Claude Code sessions: ', 'client' => 'Mark as a client\'s, closed to Claude: ', default => 'Close to Claude Code sessions: ' } . $this->shown((string)$a['repository'])
                . (($a['state'] ?? '') === 'open' ? "\nIts CI runs on the sessions' branches with its secrets, and their work is public if the repository is." : ''),
            function (array $a) {
                $r = $this->app->codeRepositories()->named((string)($a['repository'] ?? ''));
                return ['repository' => $this->pinned($r['address'], CodeRepositories::full($r) . ($r['via'] !== '' ? ", with the token given for {$r['via']}" : '') . ($r['state'] === 'client' ? ', marked as a client\'s until now' : ''))] + $a;
            });
    }

    private static function byGemini(array $a): bool { return ($a['agent'] ?? '') === CodeSessions::GEMINI; }

    /** Keeps how to tell what was found, and gives it back as the argument. */
    private function pinned(string $found, string $told): string
    {
        $this->found[$found] = $told;
        return $found;
    }

    /** What was found, with the words that led to it when they are others. */
    private function shown(string $found): string
    {
        $told = $this->found[$found] ?? $found;
        return preg_match(AgentNetwork::PROJECT, $found) && $told !== $found && !preg_match(CodeSessions::ID, $found) ? "$found (« " . mb_substr($told, 0, 60) . ' »)' : $told;
    }

    /** The project that was approved, under that very name: never another one that looks like it since. */
    private function same(CodeSessions $sessions, string $project): string
    {
        if ($sessions->project($project) !== $project) throw new \InvalidArgumentException("The project « $project » is no longer there: nothing was opened.");
        return $project;
    }

    private function told(callable $do): string
    {
        try { return $do(); }
        catch (\InvalidArgumentException | \RuntimeException $e) { return 'error: ' . $e->getMessage(); }
    }

    private function said(callable $do): string
    {
        try { $r = $do($this->app->codeSessions()); }
        catch (\InvalidArgumentException | \RuntimeException $e) { return 'error: ' . $e->getMessage(); }
        return $r['say'] . ($r['links'] ? "\n" . implode("\n", $r['links']) : '');
    }
}
