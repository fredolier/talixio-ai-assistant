<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Uses the official Claude Code CLI in headless mode (`claude -p`), so a Claude Pro/Max
 * subscription can power the assistant. Talixio's tools are exposed through `talixio mcp`
 * (only the ones in the given toolset are allowed); Claude Code's WebSearch is allowed when
 * search is on (pages are read with Talixio's fetch_url, which refuses local addresses, never
 * with Claude Code's WebFetch), and Read only inside a private temporary folder holding the
 * images attached to this turn. Shell, file editing and Claude Code's own sub-agents stay
 * off: Talixio runs its own sub-agents with budgets.
 */
final class ClaudeCodeProvider implements Provider
{
    public function __construct(private string $bin, private Tier $tier, private bool $webSearch, private string $talixioBin, private string $token = '') {}

    public function complete(string $system, string $context, array $messages, Tools $tools, callable $onUsage, ?callable $onEvent = null): string
    {
        $work = sys_get_temp_dir() . '/talixio-cc-' . bin2hex(random_bytes(6));
        mkdir($work, 0700);
        try {
            $last = array_pop($messages);
            $prompt = $this->lastMessage($last['content'] ?? '', $work);
            $transcript = '';
            foreach ($messages as $m) {
                $transcript .= ($m['role'] === 'user' ? 'User' : 'Assistant') . ":\n" . Content::text($m['content']) . "\n\n";
            }
            $sys = trim("$system\n\n$context") . ($transcript !== '' ? "\n\n# Conversation so far\n\n$transcript" : '');

            // Talixio's tools run in another process (talixio mcp): what this answer has read, and what they read, is shared through this file
            $trust = "$work/.trust";
            Privacy::sync($trust);
            $allowed = array_map(fn($n) => "mcp__talixio__$n", $tools->names());
            if ($this->webSearch && $tools->allowsWeb()) $allowed[] = 'WebSearch'; // pages are read with Talixio's fetch_url, which refuses local addresses
            if (glob("$work/*")) $allowed[] = 'Read(./*)'; // the images of this turn, nothing else on the machine
            $cmd = [$this->bin, '-p', '--output-format', 'stream-json', '--verbose', '--include-partial-messages', '--max-turns', (string)$this->tier->maxSteps,
                '--disallowedTools', 'Bash,Edit,Write,MultiEdit,NotebookEdit,Task,Agent,Glob,Grep,WebFetch',
                '--append-system-prompt', $sys];
            if ($tools->names()) {
                JsonFile::write("$work/.mcp.json", ['mcpServers' => ['talixio' => ['command' => PHP_BINARY, 'args' => [$this->talixioBin, 'mcp'], 'env' => $tools->env() + ['TALIXIO_TRUST_FILE' => $trust]]]]); // its env holds the tool token: private
                array_push($cmd, '--mcp-config', "$work/.mcp.json", '--strict-mcp-config');
            }
            if ($allowed) array_push($cmd, '--allowedTools', implode(',', $allowed));
            if ($this->tier->reasoningEffort !== '') array_push($cmd, '--effort', $this->tier->reasoningEffort);
            if ($this->tier->model !== '') array_push($cmd, '--model', $this->tier->model);

            $errFile = "$work/.stderr";
            $cmd = array_map(fn($a) => str_replace("\0", '', (string)$a), $cmd); // a stray null byte (e.g. from fetched binary in the context) would make proc_open reject the whole command
            Privacy::note('anthropic', 'model', strlen($prompt) + strlen($sys)); // 1.68.3: Claude Code sends the turn to Anthropic (refused before under the Europe lock)
            $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $errFile, 'w']], $pipes, $work, $this->env());
            if (!is_resource($proc)) throw new \RuntimeException("cannot run {$this->bin}");
            fwrite($pipes[0], $prompt);
            fclose($pipes[0]);
            $result = null; $raw = ''; $web = []; $streamed = false;
            try {
                while (($line = fgets($pipes[1])) !== false) {
                    $ev = json_decode($line, true);
                    if (($ev['type'] ?? '') === 'stream_event') { // the text as it is written, not once the whole answer is
                        $d = $ev['event']['delta'] ?? [];
                        if (($d['type'] ?? '') === 'text_delta' && ($d['text'] ?? '') !== '' && $onEvent) { $streamed = true; $onEvent(['type' => 'text', 'text' => $d['text']]); }
                        continue;
                    }
                    $raw .= $line;
                    if (!is_array($ev)) continue;
                    $this->markWeb($ev, $web, $trust);
                    if (($ev['type'] ?? '') === 'assistant' && $onEvent) {
                        foreach ($ev['message']['content'] ?? [] as $b) {
                            if (($b['type'] ?? '') === 'tool_use') $onEvent(['type' => 'tool', 'name' => preg_replace('/^mcp__talixio__/', '', $b['name']), 'input' => (array)($b['input'] ?? [])]);
                            elseif (($b['type'] ?? '') === 'text') { // whole again once written: said only if its pieces were not
                                if (!$streamed && $b['text'] !== '') $onEvent(['type' => 'text', 'text' => $b['text']]);
                                $streamed = false;
                            }
                        }
                    }
                    if (($ev['type'] ?? '') === 'result') $result = $ev;
                }
            } catch (\Throwable $e) { // stopped by the user: end the claude process too
                proc_terminate($proc); proc_close($proc);
                throw $e;
            }
            $code = proc_close($proc);
            Privacy::sync($trust); // what the tools read in their process counts for this answer too
            if (!$result) $result = json_decode(trim($raw), true); // plain json output (older CLIs or fakes)
            if (!is_array($result)) throw new \RuntimeException("claude exited $code: " . mb_substr(trim((string)@file_get_contents($errFile) ?: $raw), 0, 400));
            $u = $result['usage'] ?? [];
            $onUsage(['model' => 'claude-code:' . ($this->tier->model ?: 'default'), 'in' => (int)($u['input_tokens'] ?? 0),
                'out' => (int)($u['output_tokens'] ?? 0), 'cache_read' => (int)($u['cache_read_input_tokens'] ?? 0),
                'cache_write' => (int)($u['cache_creation_input_tokens'] ?? 0),
                'cost' => isset($result['total_cost_usd']) ? (float)$result['total_cost_usd'] : null]);
            if (!empty($result['is_error'])) throw new \RuntimeException('claude: ' . ($result['result'] ?? $result['subtype'] ?? 'error'));
            return (string)($result['result'] ?? '');
        } finally {
            foreach (glob("$work/{,.}*", GLOB_BRACE) ?: [] as $f) if (is_file($f)) @unlink($f);
            @rmdir($work);
        }
    }

    /**
     * Claude Code's own web search runs out of Tools::run: once it is called the answer has read web pages (untrusted),
     * and the addresses it found may be opened without asking, as after Talixio's web_search. Told to the tool process
     * at once, before its next tool call.
     */
    private function markWeb(array $ev, array &$web, string $trust): void
    {
        $changed = false;
        foreach ((array)($ev['message']['content'] ?? []) as $b) {
            if (!is_array($b)) continue;
            if (($ev['type'] ?? '') === 'assistant' && ($b['type'] ?? '') === 'tool_use' && in_array($b['name'] ?? '', ['WebSearch', 'WebFetch'], true)) {
                $web[(string)($b['id'] ?? '')] = true; Privacy::$untrusted = true; $changed = true;
            } elseif (($ev['type'] ?? '') === 'user' && ($b['type'] ?? '') === 'tool_result' && isset($web[(string)($b['tool_use_id'] ?? '')])) {
                preg_match_all('#https?://[^\s<>"\'`)\]\\\\]+#i', (string)json_encode($b['content'] ?? '', JSON_UNESCAPED_SLASHES), $m);
                foreach ($m[0] as $u) Privacy::$links[rtrim($u, '.,;:!?')] = true;
                $changed = true;
            }
        }
        if ($changed) Privacy::sync($trust);
    }

    /**
     * The CLI's environment: as this server's, or with another subscription's token (an AI account), which the CLI uses
     * instead of its saved login; an API key would win over it, so none is passed then.
     */
    public function env(): ?array { return self::childEnv($this->token); }

    /** The environment a Claude Code CLI gets, here and in a delegated session (ShellClaudeCli): the keys saved in the app
     *  too (1.72.4: they are no longer in the process environment), never a billing key, and an AI account's subscription
     *  token instead of the API key. */
    public static function childEnv(string $token): array
    {
        $env = Env::all();
        unset($env['ANTHROPIC_ADMIN_KEY'], $env['OPENAI_ADMIN_KEY']); // billing keys stay with the server
        if ($token === '') return $env;
        unset($env['ANTHROPIC_API_KEY'], $env['ANTHROPIC_AUTH_TOKEN']);
        $env['CLAUDE_CODE_OAUTH_TOKEN'] = $token;
        return $env;
    }

    /** Text of the new message; attached images are written next to Claude Code and referenced by path. */
    private function lastMessage(string|array $content, string $work): string
    {
        if (is_string($content)) return $content;
        $out = []; $n = 0;
        foreach ($content as $p) {
            if ($p['type'] === 'image') {
                $ext = ['image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'][$p['mime']] ?? 'jpg';
                $file = 'image-' . (++$n) . ".$ext";
                file_put_contents("$work/$file", base64_decode($p['data']));
                $out[] = "[Image attached: ./$file — open it with the Read tool to see it]";
            } else {
                $out[] = $p['text'];
            }
        }
        return implode("\n\n", $out);
    }
}
