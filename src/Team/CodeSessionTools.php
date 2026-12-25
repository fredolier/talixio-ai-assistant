<?php
declare(strict_types=1);
namespace Talixio;

/** The model's tools over the sessions my agent team keeps open (1.271.0, CodeSessions): opening and stopping are asked first. */
final class CodeSessionTools
{
    public function __construct(private Tools $tools, private App $app) {}

    public function register(): void
    {
        $this->tools->register('team_session_open', 'Open a Claude Code session that stays open on one of my agent team\'s repositories, which the user then talks to in the Claude app (Remote Control) or on Pilotage → Agents: '
            . '« lance-moi une session sur le projet X », « ouvre une session pour X en remote ». As many as wanted, several per project, each with its name and its own branch fleet/<name>. '
            . 'For a piece of work to do alone and hand over as a branch, use team_code_session instead. The project may be said loosely: the team\'s list is searched. The user approves first.',
            ['project' => ['type' => 'string', 'description' => 'the repository, as the user said it'], 'name' => ['type' => 'string', 'description' => 'optional: a short name for the session, its subject; the same name again takes up that session\'s conversation'],
             'branch' => ['type' => 'string', 'description' => 'optional: the branch its work starts from'], 'task' => ['type' => 'string', 'description' => 'optional: what it should do first, self-contained'],
             'another' => ['type' => 'boolean', 'description' => 'optional: one more beside the session already open under that name']], ['project'],
            function (array $a) {
                if (($g = $this->tools->outsideRuntime('Open a Claude Code session on my agent team')) !== null) return $g;
                return $this->said(fn($s) => $s->open((string)$a['project'], (string)($a['name'] ?? ''), (string)($a['branch'] ?? ''), (string)($a['task'] ?? ''), !empty($a['another'])));
            },
            fn(array $a) => 'Open a Claude Code session on ' . $this->project((string)($a['project'] ?? '')) . (trim((string)($a['name'] ?? '')) !== '' ? ', named ' . mb_substr((string)$a['name'], 0, 60) : '')
                . (trim((string)($a['branch'] ?? '')) !== '' ? ', from the branch ' . mb_substr((string)$a['branch'], 0, 100) : '') . (trim((string)($a['task'] ?? '')) !== '' ? ":\n" . AgentNetwork::shown((string)$a['task'], 1200) : ''));
        $this->tools->register('team_session_list', 'The Claude Code sessions my agent team keeps open, each with its project and its link in the Claude app; with projects, the repositories one can be opened on.',
            ['projects' => ['type' => 'boolean', 'description' => 'optional: the repositories instead']], [],
            fn(array $a) => $this->said(fn($s) => empty($a['projects']) ? $s->listed()
                : ['say' => 'Projects a session can stay open on: ' . (implode(', ', array_column(array_filter($s->projects(), fn($p) => $p['open']), 'name')) ?: 'none') . '.', 'links' => []]));
        $this->tools->register('team_session_stop', 'Stop one of the Claude Code sessions my agent team keeps open (its name, its project, or « name on project »): its work is pushed first, and opened again under the same name it takes up its conversation. The user approves first.',
            ['session' => ['type' => 'string']], ['session'],
            fn(array $a) => $this->said(fn($s) => ['say' => $s->stop(trim((string)$a['session'])), 'links' => []]),
            fn(array $a) => 'Stop the Claude Code session ' . mb_substr((string)($a['session'] ?? ''), 0, 80) . ' of my agent team (its work is pushed)');
    }

    /** The project that will be opened, for the person to approve: the one found, with the words that led to it when they differ. */
    private function project(string $said): string
    {
        $shown = mb_substr($said, 0, 60);
        try { $found = $this->app->codeSessions()->project($said); }
        catch (\InvalidArgumentException | \RuntimeException) { return $shown; } // said again, in full, when it is carried out
        return $found === $said ? $found : "$found (« $shown »)";
    }

    private function said(callable $do): string
    {
        try { $r = $do($this->app->codeSessions()); }
        catch (\InvalidArgumentException | \RuntimeException $e) { return 'error: ' . $e->getMessage(); }
        return $r['say'] . ($r['links'] ? "\n" . implode("\n", $r['links']) : '');
    }
}
