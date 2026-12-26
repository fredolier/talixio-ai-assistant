<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.274.0: what Claude Code writes to itself in place of a prompt: a <task-notification> block when a command it left
 * running in the background ends. Its hook reports it like something typed, so the board showed it as the person's words.
 */
final class HarnessNote
{
    /** How a background task ended, by the kind of event the thread shows. */
    public const KINDS = ['completed' => 'task_done', 'failed' => 'task_failed'];
    public const STOPPED = 'task_stopped';
    /** Only a block that names its task, as Claude Code writes it; its end is missing when the text was cut. */
    private const BLOCK = '#<task-notification>\s*<task-id>.*?(?:</task-notification>|\z)#s';

    /**
     * A prompt apart: ['words' => what the person wrote ('' when nothing), 'notes' => [['kind', 'text'], ...]].
     * @return array{words: string, notes: list<array{kind: string, text: string}>}
     */
    public static function split(string $prompt): array
    {
        if (!preg_match_all(self::BLOCK, $prompt, $m)) return ['words' => $prompt, 'notes' => []];
        $notes = array_map(fn($b) => ['kind' => self::KINDS[self::field($b, 'status')] ?? self::STOPPED, 'text' => self::field($b, 'summary')], $m[0]);
        return ['words' => trim((string)preg_replace(self::BLOCK, '', $prompt)), 'notes' => $notes];
    }

    /** The thread's events with the blocks kept as prompts before 1.274.0 shown for what they are. */
    public static function reread(array $events): array
    {
        $out = [];
        foreach ($events as $e) {
            $p = $e['kind'] === 'prompt' ? self::split((string)$e['text']) : ['notes' => []];
            if (!$p['notes']) { $out[] = $e; continue; }
            foreach ($p['notes'] as $n) $out[] = ['who' => 'agent'] + $n + $e;
            if ($p['words'] !== '') $out[] = ['text' => $p['words']] + $e;
        }
        return $out;
    }

    private static function field(string $block, string $name): string
    {
        return preg_match("#<$name>(.*?)(?:</$name>|\\z)#s", $block, $m) ? trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5)) : '';
    }
}
