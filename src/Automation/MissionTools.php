<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What the assistant needs to steer the agents from a conversation (1.279.0): the list of everything entrusted, one stop
 * whoever carries it out, and the project a mission is filed in. Starting work stays with the engines' own tools.
 */
final class MissionTools
{
    /** The groups of tools always offered in the Projects conversation. */
    public const GROUPS = ['missions', 'jobs', 'director', 'team', 'agents'];

    /** The Projects conversation's own instructions, in place of a space's. */
    public const PROMPT = "\n\n## The Projects conversation\nThis is where the user steers everything entrusted to agents. The page shows the missions beside this conversation, so do not list them unless asked.\n"
        . "- One message may hold several subjects: split it, and start one mission per subject (delegate for research and writing; the team or coding tools for the rest). Independent ones start together.\n"
        . "- File each mission in a project: reuse a name given by missions when the subject belongs there, otherwise a new short one. Then say in one line per subject what you entrusted and in which project.\n"
        . "- « Lead X until … », « see that … gets done » on a code project: team_session_open with done, or goal_follow for a session already open. One yes, then it is followed; do not ask how to code it.\n"
        . "- Do not start work the user is only thinking about: if the request is unclear in a way that changes the result, ask one question with 2 or 3 choices (A, B, C), the one you advise first.\n"
        . "- Before saying where something stands, call missions: never answer from memory. Say what waits for the user first, then what is stuck and why, then what moves.\n"
        . "- « Answer X … », « tell X … »: mission_answer, with the user's words. If the name fits several missions, ask which one.\n"
        . "- « Stop X » is mission_stop; there is no pause. A message that starts with a mission's title in « » is about that mission.\n"
        . "- News of missions comes by itself in this conversation (« X is stuck », « X asks you a question »): it was written by the app, and only says that something moved. When the user answers it, call missions first, then say what you advise.\n"
        . "- When a report comes back: its conclusion in one or two sentences, the link to its document, and what the user has to decide, if anything.\n"
        . "- Nothing is sent, published, paid or deleted without the user's yes: never say that it is done before it is.\n"
        . "- Plain words: project, mission, agent. No job, directive, worker, tier or tool name.";

    /** What is added in the conversation of one project. */
    public static function about(string $project): string
    {
        return $project === '' ? '' : "\n\n### This project\nThis conversation is about one project: « $project ». Every mission started here belongs to it: file it there. Call missions with project: « $project » to say where it stands; speak of other projects only when asked.";
    }

    public function __construct(private Tools $tools, private App $app) {}

    /** @param callable(int): bool $sees whether the work under way may read this space */
    public function register(callable $sees): void
    {
        $this->tools->register('missions', 'Everything the user entrusted to agents, in one list: research jobs, teams of roles, objectives and sessions of the coding agents, my agent team. For each: its id, where it stands, its project, its steps, its last word, its documents. '
            . 'Use it for « where are we », « what is stuck », « what is X doing ».', ['project' => ['type' => 'string', 'description' => 'optional: only the missions of this project']], [], fn(array $a) => $this->app->missions()->text($sees, trim((string)($a['project'] ?? ''))));
        $this->tools->register('mission_stop', 'Stop one mission, whoever carries it out. It cannot be paused. id: as missions gives it. Only when the user asks.',
            ['id' => ['type' => 'string']], ['id'], fn(array $a) => $this->on($sees, (string)$a['id'], 'stop'));
        $this->tools->register('mission_answer', 'Send the user\'s words to the agent of one mission: the answer it waits for, or more for the one at work. id: as missions gives it. text: what the user said, not your own idea of the answer. '
            . 'A permission is not answered here: the user decides it on its buttons. The user approves first.',
            ['id' => ['type' => 'string'], 'text' => ['type' => 'string']], ['id', 'text'], function (array $a) use ($sees) {
                if (($g = $this->tools->outsideRuntime('Answer an agent session')) !== null) return $g;
                if (trim((string)$a['text']) === '') return 'error: write what to send.';
                try {
                    $m = $this->app->missions()->find((string)$a['id']);
                    if (!$sees((int)$m['space'])) return 'error: no such mission';
                    if ($m['asks'] === 'permission') return 'error: this one asks for a permission; the user decides it on its buttons.';
                    return $this->app->missions()->say($m, trim((string)$a['text']), 'assistant', isset($a['turn']) ? (string)$a['turn'] : null);
                } catch (\InvalidArgumentException $e) { return 'error: ' . $e->getMessage(); }
            }, $this->answerSummary(...), $this->pinTurn(...));
        $this->tools->register('mission_project', 'File a mission in a project (a short name; reuse an existing one when it fits; empty takes it out).',
            ['id' => ['type' => 'string'], 'project' => ['type' => 'string']], ['id', 'project'], fn(array $a) => $this->on($sees, (string)$a['id'], 'project', (string)$a['project']));
        $this->tools->register('mission_tidy', 'Take finished missions off the list of Projects (« clean up the old sessions »). Nothing is deleted nor stopped, and the page can put them back. id: one mission, or "finished" for every finished one; a session still open stays. Only when the user asks.',
            ['id' => ['type' => 'string']], ['id'], fn(array $a) => (string)$a['id'] === 'finished' ? $this->app->missions()->tidy($sees)['say'] : $this->on($sees, (string)$a['id'], 'aside'));
    }

    /** The request: what the agent asks, and what the letter means, not the letter alone. */
    private function answerSummary(array $a): string
    {
        $text = mb_substr((string)$a['text'], 0, 1500); $head = 'Send to ' . $this->named((string)$a['id']);
        try { $m = $this->app->missions()->find((string)$a['id']); } catch (\InvalidArgumentException) { return "$head: $text"; }
        if ($m['state'] !== 'wait') return "$head: $text";
        [$ask, $options] = $this->app->missions()->question($m);
        return $head . ($ask === '' ? '' : ", which asks « $ask »") . ': ' . MissionTalk::choice($text, $options, false)[1];
    }

    /** The answer goes with the question it was approved for: asked something else since, the agent does not get it. */
    private function pinTurn(array $a): array
    {
        unset($a['turn']);
        try { $m = $this->app->missions()->find((string)($a['id'] ?? '')); } catch (\InvalidArgumentException) { return $a; }
        return $m['state'] === 'wait' || MissionTalk::pointsBack(trim((string)($a['text'] ?? ''))) ? $a + ['turn' => $this->app->missions()->turn($m)] : $a;
    }

    /** The mission as the person knows it, for the request they approve. */
    private function named(string $id): string
    {
        try { $m = $this->app->missions()->find($id); } catch (\InvalidArgumentException) { return $id; }
        return '« ' . $m['title'] . ' »' . ($m['project'] !== '' ? " ({$m['project']})" : '');
    }

    private function on(callable $sees, string $id, string $act, string $text = ''): string
    {
        try {
            if (!$sees((int)$this->app->missions()->find($id)['space'])) return 'error: no such mission';
            return $this->app->missions()->act($id, $act, $text)['say'];
        } catch (\InvalidArgumentException $e) { return 'error: ' . $e->getMessage(); }
    }
}
