<?php
declare(strict_types=1);
namespace Talixio;

/** TALIXIO_PROVIDER=echo: no model, repeats your message. For checking an install before adding an API key. */
final class EchoProvider implements Provider
{
    public function complete(string $system, string $context, array $messages, Tools $tools, callable $onUsage, ?callable $onEvent = null): string
    {
        $last = Content::text(end($messages)['content'] ?? '');
        if (str_contains($last, 'Reply with exactly: pong') || $last === 'ping') return 'pong';
        if (str_contains($last, 'HEARTBEAT_OK')) return 'HEARTBEAT_OK';
        // 1.98.0, a document to change (DocEdit): « replace A with B » done, any other request added as a last line; so a test sees a diff
        if (str_starts_with($system, DocEdit::SYSTEM_PASSAGE) && preg_match('/^Change to make: (.*?)\n\n<document.*<passage>\n(.*)\n<\/passage>$/s', $last, $m)) // 1.232.0: the words selected only
            return preg_match('/^replace (.+) with (.*)$/i', trim($m[1]), $r) ? str_replace($r[1], $r[2], $m[2]) : mb_strtoupper($m[2]);
        if (str_starts_with($system, DocEdit::SYSTEM) && preg_match('/^Change to make: (.*?)\n\n<document[^>]*>\n(.*)\n<\/document>$/s', $last, $m)) {
            if (preg_match('/^replace (.+) with (.*)$/i', trim($m[1]), $r)) return str_replace($r[1], $r[2], $m[2]);
            return rtrim($m[2], "\n") . "\n" . trim($m[1]);
        }
        $reply = "Echo mode (no AI model configured yet): \"$last\"\n\nSet TALIXIO_PROVIDER and an API key in /etc/talixio/talixio.env, then restart.";
        if (str_contains($context, '## The meeting being recorded now') && str_contains($context, 'Speaker')) $reply .= "\n\n(The meeting so far was given with the question.)"; // 1.221.0: so a test sees it
        // TALIXIO_ECHO_DELAY_MS: a pause between words, so a test can see a stream arrive word by word (1.72.6)
        $pause = max(0, min(10_000, (int)getenv('TALIXIO_ECHO_DELAY_MS')));
        if ($onEvent) foreach (preg_split('/(?<= )/', $reply) as $w) { $onEvent(['type' => 'text', 'text' => $w]); if ($pause) usleep($pause * 1000); }
        return $reply;
    }
}
