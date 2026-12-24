<?php
declare(strict_types=1);
namespace Talixio;

/** OpenAI, Gemini, or any OpenAI-compatible server (Ollama, vLLM, OpenRouter...) via the base URL. */
final class OpenAIProvider implements Provider
{
    /** @param bool $plainStream the server refuses stream_options (Mistral): usage still comes in the last chunk */
    public function __construct(private string $key, private Tier $tier, private string $baseUrl, private bool $plainStream = false) {}

    public function complete(string $system, string $context, array $messages, Tools $tools, callable $onUsage, ?callable $onEvent = null): string
    {
        // the context goes with the last user message so that the instructions and the history stay a cacheable prefix
        $turn = Content::withContext($messages, $context);
        $msgs = array_merge([['role' => 'system', 'content' => trim($turn === null ? "$system\n\n$context" : $system)]],
            Content::messages($turn ?? $messages, [Content::class, 'openai']));
        $payload = ['model' => $this->tier->model];
        if ($this->tier->reasoningEffort !== '') $payload['reasoning_effort'] = in_array($this->tier->reasoningEffort, ['xhigh', 'max'], true) ? 'high' : $this->tier->reasoningEffort;
        for ($i = 0; $i < $this->tier->maxSteps; $i++) {
            // read each step: tools_more can add some
            if ($specs = array_map(fn($t) => ['type' => 'function', 'function' => $t], $tools->schemas())) $payload['tools'] = $specs;
            try {
                $r = $onEvent ? $this->stream($payload + ['messages' => $msgs], $onEvent)
                    : Http::json("{$this->baseUrl}/chat/completions", $payload + ['messages' => $msgs], ['Authorization: Bearer ' . ($this->key ?: 'none')], 300, 3);
            } catch (\RuntimeException $e) {
                // a model that refuses this effort (Mistral: none|high only, plain chat models: none at all): its default instead
                if (!isset($payload['reasoning_effort']) || !preg_match('/^API error 4\d\d\b.*reasoning_effort/s', $e->getMessage())) throw $e;
                unset($payload['reasoning_effort']); $i--;
                continue;
            }
            $m = $r['choices'][0]['message'] ?? [];
            $usage = $r['usage'] ?? null;
            if ($usage === null) { // some compatible servers don't report usage when streaming: estimate (~4 chars per token)
                $usage = ['prompt_tokens' => (int)(strlen(json_encode($msgs)) / 4), 'completion_tokens' => (int)(strlen(json_encode($m)) / 4)];
            }
            $cached = (int)($usage['prompt_tokens_details']['cached_tokens'] ?? 0);
            $onUsage(['model' => $this->tier->model, 'in' => (int)($usage['prompt_tokens'] ?? 0) - $cached,
                'out' => (int)($usage['completion_tokens'] ?? 0), 'cache_read' => $cached, 'cache_write' => 0, 'cost' => null]);
            if (empty($m['tool_calls']) && ($calls = self::textToolCalls(self::text($m['content'] ?? ''), $tools->names()))) { $m['tool_calls'] = $calls; $m['content'] = null; } // 1.248.0
            if (empty($m['tool_calls'])) {
                $text = self::text($m['content'] ?? '');
                // 1.47.1: after its tools, gpt-oss (and other reasoning models) can end with nothing but reasoning: asked once for the answer
                // 1.63.1: why a first step came back empty, for the logs (the agent asks once more)
                if (trim($text) === '' && $i === 0) {
                    self::$emptyWhy = 'finish_reason ' . ($r['choices'][0]['finish_reason'] ?? '?') . ', ' . (int)($usage['completion_tokens'] ?? 0) . ' tokens out'
                        . (!empty($r['reasoned']) || !empty($m['reasoning_content']) || is_array($m['content'] ?? null) ? ', reasoning only' : '');
                    Log::warn("openai: {$this->tier->model} answered nothing (" . self::$emptyWhy . ')');
                }
                if (trim($text) !== '' || $i === 0) return $text;
                return $this->finalAnswer($payload, [...$msgs, ['role' => 'user', 'content' => 'You ended without a word to the user. Tell them now, in their language and in a few lines, what you did with your tools (and what is left, if anything). No more tools.']], $onUsage, $onEvent);
            }
            $msgs[] = $m;
            $images = [];
            foreach ($m['tool_calls'] as $c) {
                $args = self::args($c['function']['arguments'] ?? '');
                if (is_string($args)) { $msgs[] = ['role' => 'tool', 'tool_call_id' => $c['id'], 'content' => $args]; continue; } // 1.248.0: said to the model, not run with nothing
                if ($onEvent) $onEvent(['type' => 'tool', 'name' => $c['function']['name'], 'input' => $args]);
                [$out, $imgs] = Content::toolImages($tools->run($c['function']['name'], $args));
                array_push($images, ...$imgs);
                $msgs[] = ['role' => 'tool', 'tool_call_id' => $c['id'], 'content' => $out];
            }
            // tool messages are text-only: images (screenshots) follow as a user message
            if ($images) $msgs[] = ['role' => 'user', 'content' => Content::openai(array_merge([['type' => 'text', 'text' => 'Screenshot(s) from the tool call above:']], $images))];
        }
        // out of steps: one last answer without tools says where things stand (instead of a bare "stopped")
        $msgs[] = ['role' => 'user', 'content' => 'Tool step limit reached: no more tools. Answer the user now, in their language: what is done, what is not, and what you need from them to finish.'];
        $last = $payload + ['messages' => $msgs] + (isset($payload['tools']) ? ['tool_choice' => 'none'] : []);
        $r = $onEvent ? $this->stream($last, $onEvent) : Http::json("{$this->baseUrl}/chat/completions", $last, ['Authorization: Bearer ' . ($this->key ?: 'none')], 300, 3);
        $u = $r['usage'] ?? ['prompt_tokens' => (int)(strlen(json_encode($msgs)) / 4), 'completion_tokens' => 0];
        $onUsage(['model' => $this->tier->model, 'in' => (int)($u['prompt_tokens'] ?? 0), 'out' => (int)($u['completion_tokens'] ?? 0), 'cache_read' => 0, 'cache_write' => 0, 'cost' => null]);
        return self::text($r['choices'][0]['message']['content'] ?? '') ?: '(stopped after too many tool steps)';
    }

    /** 1.64.0: why the last first step came back empty (finish_reason, tokens out, reasoning only), for the model problems list. */
    public static string $emptyWhy = '';

    /** One more request, tools off: the answer the model owes after its tool steps. */
    private function finalAnswer(array $payload, array $msgs, callable $onUsage, ?callable $onEvent): string
    {
        $last = $payload + ['messages' => $msgs] + (isset($payload['tools']) ? ['tool_choice' => 'none'] : []);
        $r = $onEvent ? $this->stream($last, $onEvent) : Http::json("{$this->baseUrl}/chat/completions", $last, ['Authorization: Bearer ' . ($this->key ?: 'none')], 300, 3);
        $u = $r['usage'] ?? ['prompt_tokens' => (int)(strlen(json_encode($msgs)) / 4), 'completion_tokens' => 0];
        $onUsage(['model' => $this->tier->model, 'in' => (int)($u['prompt_tokens'] ?? 0), 'out' => (int)($u['completion_tokens'] ?? 0), 'cache_read' => 0, 'cache_write' => 0, 'cost' => null]);
        return self::text($r['choices'][0]['message']['content'] ?? '');
    }

    /**
     * 1.248.0: a tool call's arguments as an array. Some models (open-weight ones behind vLLM, some European endpoints) send
     * them fenced in ```json, with a trailing comma, or already decoded: repaired when that is all. Otherwise the error is
     * returned as a string, for the model to call again: before, the tool ran with no arguments and failed further away.
     */
    public static function args(mixed $raw): array|string
    {
        if (is_array($raw)) return $raw;
        $raw = trim((string)$raw);
        if ($raw === '') return [];
        $try = [$raw, preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $raw)];
        $try[] = preg_replace('/,\s*([}\]])/', '$1', (string)$try[1]);
        foreach ($try as $t) {
            $v = json_decode((string)$t, true);
            if (is_string($v)) $v = json_decode($v, true); // an object encoded twice
            if (is_array($v)) return $v;
            if ($v === null && strtolower(trim((string)$t)) === 'null') return []; // « null » for a tool without arguments
        }
        $why = json_last_error() === JSON_ERROR_NONE ? 'not a JSON object' : 'not valid JSON (' . json_last_error_msg() . ')';
        return "error: the arguments of this call are $why. Call the tool again with its arguments as one JSON object.";
    }

    /**
     * 1.248.0: a tool call written in the text instead of the API's tool_calls, as some open-weight models do: the whole
     * answer is `<tool_call>{"name": …, "arguments": {…}}</tool_call>` (one or more), or one such JSON object, fenced or
     * not. Only names of tools offered to this answer count; a tool call quoted inside prose is left as text.
     * @param string[] $known @return array the calls in the API's shape ([] when the text is not only calls)
     */
    public static function textToolCalls(string $text, array $known): array
    {
        $text = trim($text);
        if ($text === '' || !str_contains($text, '"name"')) return [];
        $blocks = [];
        if (preg_match_all('#<tool_call>\s*(.*?)\s*</tool_call>#s', $text, $mm)) {
            if (trim((string)preg_replace('#<tool_call>.*?</tool_call>#s', '', $text)) !== '') return [];
            $blocks = $mm[1];
        } else $blocks = [preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text)];
        $calls = [];
        foreach ($blocks as $i => $b) {
            $v = json_decode((string)$b, true);
            if (!is_array($v) || !is_string($v['name'] ?? null) || !in_array($v['name'], $known, true)) return [];
            $a = $v['arguments'] ?? $v['parameters'] ?? [];
            $calls[] = ['id' => 'text-' . ($i + 1), 'type' => 'function', 'function' => ['name' => $v['name'], 'arguments' => is_string($a) ? $a : json_encode((object)$a)]];
        }
        return $calls;
    }

    /** Message content as text: some servers (Mistral's reasoning models) send a list of chunks, thinking included. */
    public static function text(mixed $content): string
    {
        if (!is_array($content)) return (string)$content;
        $out = '';
        foreach ($content as $c) $out .= is_string($c) ? $c : (($c['type'] ?? '') === 'text' ? (string)($c['text'] ?? '') : '');
        return $out;
    }

    /** Streamed chat completion reassembled into a normal response (tool call fragments merged, extra fields kept). */
    private function stream(array $payload, callable $onEvent): array
    {
        $msg = ['role' => 'assistant', 'content' => '']; $calls = []; $usage = null; $finish = null; $reasoned = false;
        Http::sse("{$this->baseUrl}/chat/completions", $payload + ['stream' => true] + ($this->plainStream ? [] : ['stream_options' => ['include_usage' => true]]),
            ['Authorization: Bearer ' . ($this->key ?: 'none')], function (string $ev, array $d) use (&$msg, &$calls, &$usage, &$finish, &$reasoned, $onEvent) {
                if (isset($d['usage'])) $usage = $d['usage'];
                if (isset($d['error'])) throw new \RuntimeException('API error: ' . ($d['error']['message'] ?? json_encode($d['error'])));
                $delta = $d['choices'][0]['delta'] ?? [];
                if (isset($d['choices'][0]['finish_reason'])) $finish = $d['choices'][0]['finish_reason'];
                if (!empty($delta['reasoning_content']) || !empty($delta['reasoning']) || (is_array($delta['content'] ?? null) && ($delta['content'] ?? []) !== [])) $reasoned = true;
                if (($text = self::text($delta['content'] ?? '')) !== '') { $msg['content'] .= $text; $onEvent(['type' => 'text', 'text' => $text]); }
                foreach ($delta['tool_calls'] ?? [] as $k => $tc) {
                    $idx = $tc['index'] ?? $k;
                    $cur = $calls[$idx] ?? ['id' => '', 'type' => 'function', 'function' => ['name' => '', 'arguments' => '']];
                    if (isset($tc['id'])) $cur['id'] = $tc['id'];
                    if (isset($tc['function']['name'])) $cur['function']['name'] .= $tc['function']['name'];
                    if (isset($tc['function']['arguments'])) $cur['function']['arguments'] .= $tc['function']['arguments'];
                    foreach ($tc as $key => $v) if (!in_array($key, ['index', 'id', 'function', 'type'], true)) $cur[$key] = $v; // e.g. Gemini thought signatures
                    $calls[$idx] = $cur;
                }
            }, 600, 3); // tried again only before the first event (Http::sse)
        if ($calls) { ksort($calls); $msg['tool_calls'] = array_values($calls); if ($msg['content'] === '') $msg['content'] = null; }
        return ['choices' => [['message' => $msg, 'finish_reason' => $finish]], 'usage' => $usage, 'reasoned' => $reasoned];
    }
}
