<?php
declare(strict_types=1);
namespace Talixio;

/**
 * One development given to my agent team (1.264.0): what the person asked, checked, and the mission's text made from it.
 * Two ways to code it, chosen by the person: Claude Code sessions led by `code/lead`, or the team's own agent
 * (`code/worker`, agent-network 0.64.0) with one of the team's models. Both are asked for the same report, so that the
 * same work given to both can be compared.
 */
final class DevTask
{
    public const CLAUDE = 'claude';
    public const WORKER = 'worker';
    /** Asked for only: the same work given to each of the two. */
    public const BOTH = 'both';
    public const MAX_SESSIONS = 6;
    public const SESSIONS = 3;
    private const TITLE = '/^[\p{L}\p{N}][\p{L}\p{N} ._\'’-]{0,59}$/u';

    private function __construct(public readonly string $project, public readonly string $title, public readonly string $objective, public readonly string $doneWhen,
        public readonly int $sessions, public readonly string $by, public readonly string $model) {}

    /**
     * What was asked, checked; « both » gives two tasks, named after who codes.
     * @param array<string, mixed> $in project, title, objective, done_when, and optionally sessions, by, model
     * @return list<self>
     */
    public static function from(array $in): array
    {
        $text = fn(string $k): string => is_scalar($in[$k] ?? '') ? trim((string)($in[$k] ?? '')) : '';
        [$project, $title, $objective, $doneWhen, $by, $model] = array_map($text, ['project', 'title', 'objective', 'done_when', 'by', 'model']);
        $by = $by === '' ? self::CLAUDE : $by;
        if (!preg_match(AgentNetwork::PROJECT, $project)) throw new \InvalidArgumentException('A project is a name from the team\'s code projects (letters, digits, . _ -).');
        if (!preg_match(self::TITLE, $title)) throw new \InvalidArgumentException('Give the objective a short name, the one you will say (letters, digits, spaces).');
        if ($objective === '' || $doneWhen === '') throw new \InvalidArgumentException('A development objective needs what to do and how to tell it is done.');
        if (!in_array($by, [self::CLAUDE, self::WORKER, self::BOTH], true)) throw new \InvalidArgumentException('Who codes is « claude » (Claude Code), « worker » (the team\'s own agent) or « both ».');
        if ($model !== '' && $by === self::CLAUDE) throw new \InvalidArgumentException('A model is chosen for the team\'s own agent only: Claude Code uses its own.');
        if ($model !== '' && !preg_match(AgentNetwork::MODEL, $model)) throw new \InvalidArgumentException('A model is one of the team\'s names for its models.');
        $sessions = max(1, min(self::MAX_SESSIONS, (int)($text('sessions') ?: self::SESSIONS)));
        $task = fn(string $by, string $title) => new self($project, $title, AgentNetwork::fenced($objective, 5000, 'The objective'), AgentNetwork::fenced($doneWhen, 1000, 'Done when'),
            $sessions, $by, $by === self::WORKER ? $model : '');
        return $by !== self::BOTH ? [$task($by, $title)]
            : [$task(self::CLAUDE, "$title (Claude Code)"), $task(self::WORKER, "$title (" . ($model !== '' ? $model : 'Fleet') . ')')];
    }

    /** Who codes, as an approval says it. */
    public static function who(string $by, string $model): string
    {
        $own = 'my team\'s own agent' . ($model !== '' ? " with the model $model" : '');
        return match ($by) { self::WORKER => $own, self::BOTH => "Claude Code, and $own (the same work twice, to compare)", default => 'Claude Code' };
    }

    /** The mission's objective; $lang is the language of the paragraph read aloud. */
    public function mission(string $lang): string
    {
        return "Development objective « $this->title » on the code project \"$this->project\": " . ($this->by === self::WORKER ? $this->toWorker() : 'give it to the role code/lead (the code pack), and nothing else.') . "\n"
            . "What to do, exactly as written between the lines:\n-----\n$this->objective\n-----\n"
            . 'Done when: ' . str_replace("\n", ' ', $this->doneWhen) . "\n"
            . ($this->by === self::WORKER ? $this->workerRounds() : $this->claudeSessions())
            . "Your result: the branch, the pull request address (the line « pull request: … » of the last push), whether it is done by its criterion, what a reviewer should look at first; "
            . "then a last paragraph that starts with « Aloud: » and holds three short sentences in $lang, without addresses or code, to be read aloud to the person.";
    }

    public function criterion(): string
    {
        return "Done by its criterion, or $this->sessions sessions spent; the branch, the pull request and the « Aloud: » paragraph are reported.";
    }

    private function claudeSessions(): string
    {
        return "At most $this->sessions Claude Code sessions, all on one branch fleet/<topic>-<date> (code-start, then code-start $this->project <that branch> <brief> to go on). "
            . "When code-start answers that too many sessions run already, wait for one to end and ask again: it is not a failure. "
            . "Each session pushes the branch and its pull request is opened or updated by the session; never merge.\n";
    }

    private function toWorker(): string
    {
        return 'give it to one child with the role code/worker (the code pack)' . ($this->model !== '' ? ", on the model \"$this->model\"" : '') . ', and nothing else. '
            . 'It codes itself: no Claude Code session. If that role' . ($this->model !== '' ? ' or that model' : '') . ' is not available to you, or the project is not open to it, stop and report it: never give the work to another role or model.';
    }

    private function workerRounds(): string
    {
        return "At most $this->sessions rounds, all on one branch fleet/<topic>-<date>: when a round falls short of the criterion, give the next one that branch and what is missing. "
            . "Each round pushes the branch with code-send, which opens or updates its pull request; never merge.\n";
    }
}
