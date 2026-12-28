<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The tools that give my agent team developments: one (1.173.0), or several with one approval (1.264.0). Who codes is
 * chosen each time: Claude Code sessions, the team's own agent with one of its models, or both to compare.
 */
final class TeamDevTools
{
    /** How much of each text the approval shows: less when there are several to read. */
    private const SHOWN = 1200;
    private const SHOWN_IN_GROUP = 700;

    public function __construct(private Tools $tools, private App $app) {}

    public function register(): void
    {
        $this->tools->register('team_dev_objective', 'Give my agent team a development objective on one of its code projects (« lance un objectif de dev sur le projet X »): it works '
            . 'on one branch fleet/<topic>-<date>, in at most the number of sessions given, until the objective is done by its criterion, and opens the pull request; merging stays the user\'s. '
            . 'By default its lead runs Claude Code sessions; by says otherwise. '
            . 'The user is told when it ends, with a few sentences read aloud and the pull request; « où en est l\'objectif … » and « arrête l\'objectif … » work on it. '
            . 'Use it for a project of the team; goal_start is for a folder on one of the user\'s own machines. For several at once, team_dev_group. The user approves first.',
            self::fields(), self::REQUIRED,
            fn(array $a) => $this->give('Give my agent team a development objective', [$a]),
            fn(array $a) => 'Give my agent team the development objective ' . self::shown($a, self::SHOWN));
        $this->tools->register('team_dev_group', 'Give my agent team several developments at once, in parallel, with one approval (« lance ces trois développements », « fais coder la même chose par Claude Code '
            . 'et par notre agent pour comparer »): each like team_dev_objective, with its own project, name, objective and criterion. They must not touch the same files of a project: '
            . 'put what depends on another in one development. At most ' . TeamDev::MAX_GROUP . ' (« both » counts for two). They show in Projects. The user approves first.',
            ['developments' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => self::fields(), 'required' => self::REQUIRED]]], ['developments'],
            fn(array $a) => $this->give('Give my agent team several developments', (array)($a['developments'] ?? [])),
            function (array $a) {
                $list = array_values(array_filter((array)($a['developments'] ?? []), 'is_array'));
                return 'Give my agent team ' . count($list) . " developments, in parallel:\n\n"
                    . implode("\n\n", array_map(fn($d, $i) => ($i + 1) . '. ' . self::shown($d, self::SHOWN_IN_GROUP), $list, array_keys($list)));
            });
        $this->tools->register('team_project_point', 'Have my agent team say what is left to code in one of its code projects (« fais le point de ce qui reste à coder dans X », « où en est vraiment X ? »): '
            . 'it reads the code without changing anything, checks what the documents claim, orders what is missing by what it costs the user and advises what to start with. The frame of the mission is written '
            . 'already: use it rather than team_mission_start for such an ask. The user approves first.',
            ['project' => ['type' => 'string', 'description' => 'a project name from the team\'s code projects'],
             'asked' => ['type' => 'string', 'description' => 'what the user asked, in their own words, questions included'],
             'goal' => ['type' => 'string', 'description' => 'optional: what the user wants the project for, and by when, only if they said it']], ['project', 'asked'],
            function (array $a) {
                if (($g = $this->tools->outsideRuntime('Have my agent team say what is left to code')) !== null) return $g;
                try { return $this->app->projectPoint()->start((string)$a['project'], (string)$a['asked'], (string)($a['goal'] ?? '')); }
                catch (\InvalidArgumentException | \RuntimeException $e) { return 'error: ' . $e->getMessage(); }
            },
            fn(array $a) => 'Have my agent team say what is left to code in ' . mb_substr((string)($a['project'] ?? ''), 0, 60) . ', reading only: « ' . AgentNetwork::shown((string)($a['asked'] ?? ''), 600) . ' »'
                . (trim((string)($a['goal'] ?? '')) !== '' ? "\nWhat for: " . AgentNetwork::shown((string)$a['goal'], 600) : ''));
    }

    private const REQUIRED = ['project', 'title', 'objective', 'done_when'];

    private static function fields(): array
    {
        return ['project' => ['type' => 'string', 'description' => 'a project name from the team\'s code projects'],
            'title' => ['type' => 'string', 'description' => 'a short name, the one the user will say (« où en est l\'objectif … »)'],
            'objective' => ['type' => 'string', 'description' => 'what to do, self-contained: the team does not see this conversation'],
            'done_when' => ['type' => 'string', 'description' => 'how to tell it is done, checkable (tests that pass, a behaviour)'],
            'sessions' => ['type' => 'integer', 'description' => 'optional: at most this many sessions, 1 to ' . DevTask::MAX_SESSIONS . ', default ' . DevTask::SESSIONS],
            'by' => ['type' => 'string', 'enum' => [DevTask::CLAUDE, DevTask::WORKER, DevTask::BOTH], 'description' => 'optional: who codes. claude (default): Claude Code sessions, on the user\'s plan; '
                . 'worker: the team\'s own agent, with one of the team\'s models, paid at that model\'s price; both: the same work given to each, to compare. Only when the user asks for it'],
            'model' => ['type' => 'string', 'description' => 'optional, with worker or both: the team\'s name for the model (e.g. mistral-5-flash); without it, the team\'s default']];
    }

    /** One development as the approval shows it: nothing the person would not see is started. */
    private static function shown(array $a, int $max): string
    {
        $s = fn(string $k, int $n) => mb_substr(is_scalar($a[$k] ?? '') ? (string)($a[$k] ?? '') : '', 0, $n);
        $sessions = max(1, min(DevTask::MAX_SESSIONS, (int)$s('sessions', 4) ?: DevTask::SESSIONS));
        return '« ' . $s('title', 60) . ' » on ' . $s('project', 60) . ", at most $sessions sessions, coded by " . DevTask::who($s('by', 10), $s('model', 60)) . ":\n"
            . AgentNetwork::shown($s('objective', 20000), $max) . "\nDone when: " . AgentNetwork::shown($s('done_when', 20000), 600);
    }

    private function give(string $label, array $asked): string
    {
        if (($g = $this->tools->outsideRuntime($label)) !== null) return $g;
        try { $r = $this->app->teamDev()->startAll($asked); }
        catch (\InvalidArgumentException | \RuntimeException $e) { return 'error: ' . $e->getMessage(); }
        $lines = array_map(fn($o) => "development objective « {$o['title']} » given to the team as mission {$o['id']}; « où en est l'objectif {$o['title']} » follows it.", $r['started']);
        foreach ($r['refused'] as $x) $lines[] = "NOT started: « {$x['title']} »: {$x['why']}";
        return implode("\n", $lines) . "\nThe user is told when each one ends; they show in Projects.";
    }
}
