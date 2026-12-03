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
        $reply = "Echo mode (no AI model configured yet): \"$last\"\n\nSet TALIXIO_PROVIDER and an API key in /etc/talixio/talixio.env, then restart.";
        // TALIXIO_ECHO_DELAY_MS: a pause between words, so a test can see a stream arrive word by word (1.72.6)
        $pause = max(0, min(10_000, (int)getenv('TALIXIO_ECHO_DELAY_MS')));
        if ($onEvent) foreach (preg_split('/(?<= )/', $reply) as $w) { $onEvent(['type' => 'text', 'text' => $w]); if ($pause) usleep($pause * 1000); }
        return $reply;
    }
}
