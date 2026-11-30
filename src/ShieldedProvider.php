<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Pseudonymisation (1.65.0): wraps the configured provider. What it sends is masked (Pii::forModel), what it says is
 * restored for the user, and the tools it calls get their arguments restored and their results masked (Tools::run).
 */
final class ShieldedProvider implements Provider
{
    public const NOTE = "\n\nPersonal data in this conversation may be replaced by placeholders such as <PERSON_12>, <ORG_3a> or <EMAIL_7>. "
        . "Each stands for one real value, restored for the user when they read your answer. Write them exactly as they are (brackets included); "
        . "don't guess the real value, don't invent new ones. You can pass them to tools as they are: Talixio puts the real value back. "
        . "In French, agree with the civility or the context (M. <PERSON_12a> → il).";

    public function __construct(private Provider $inner, private App $app, private bool $local) {}

    public function complete(string $system, string $context, array $messages, Tools $tools, callable $onUsage, ?callable $onEvent = null): string
    {
        $pii = $this->app->pii();
        if (!$pii->enabled()) return $this->inner->complete($system, $context, $messages, $tools, $onUsage, $onEvent);
        $pii->reload(); // a long-running process (the worker) gets the choices made since it started: a value just set to "Always mask" is masked
        $level = fn() => $this->app->privacy()->effective();
        $mask = fn(string $t) => $pii->forModel($t, $level(), $this->local);
        $system = $mask($system) . ($this->local ? '' : self::NOTE);
        $context = $mask($context);
        $messages = Content::messages($messages, fn($c) => is_string($c) ? $mask($c)
            : array_map(fn($p) => ($p['type'] ?? '') === 'text' ? ['type' => 'text', 'text' => $mask((string)$p['text'])] + $p : $p, $c));
        $events = null; $hold = '';
        if ($onEvent) $events = function (array $e) use ($onEvent, $pii, &$hold) {
            if (($e['type'] ?? '') === 'text') {
                $hold .= (string)$e['text'];
                // keep back the end that may be the start of a placeholder ("<PER", "<PERSON_1"): it is restored once complete
                $cut = preg_match('/(?:<|\[)?[A-Z]{0,7}(?:_\d*[a-z]{0,3})?$/', $hold, $m, PREG_OFFSET_CAPTURE) && $m[0][0] !== '' ? $m[0][1] : strlen($hold);
                $out = substr($hold, 0, $cut); $hold = substr($hold, $cut);
                if ($out !== '') $onEvent(['type' => 'text', 'text' => $pii->restore($out, null, true)] + $e);
                return;
            }
            if ($hold !== '') { $onEvent(['type' => 'text', 'text' => $pii->restore($hold, null, true)]); $hold = ''; }
            if (($e['type'] ?? '') === 'tool' && isset($e['input']) && is_array($e['input'])) $e['input'] = $pii->toolArgs('', $e['input'], 'secret', true);
            $onEvent($e);
        };
        $before = $tools->shield;
        $tools->shield = ['local' => $this->local];
        try {
            $text = $this->inner->complete($system, $context, $messages, $tools, $onUsage, $events);
        } finally {
            $tools->shield = $before;
        }
        if ($onEvent && $hold !== '') $onEvent(['type' => 'text', 'text' => $pii->restore($hold, null, true)]);
        return $pii->restore($text, null, true);
    }
}
