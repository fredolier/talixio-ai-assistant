<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Pseudonymisation phase 4 (docs/design/pseudonymisation.md §9): an optional local model that finds the names of persons
 * and companies the rules miss, at storage time only (the worker's pass over the library, Pii::tick), never when a text
 * is sent. The owner names an Ollama model in Settings (TALIXIO_PII_MODEL, off by default).
 *
 * The call goes through App::provider(), so through ShieldedProvider like every model call (CLAUDE.md invariant), and
 * through Http (the journal counts it as local). The address is TALIXIO_OLLAMA_URL; one that is not on this server or
 * its network (Privacy::service says local) is refused: nothing is sent outside. A local model reads real values,
 * as for any model on this server (ShieldedProvider with local = true).
 * What it finds becomes a value like the rules' ones (source "model"), then matched everywhere by its forms.
 */
final class PiiModel
{
    /** Characters per call, and calls per document at most (a local model is slow: the rest of a long text has the rules). */
    public const CHUNK = 6000;
    public const MAX_CHUNKS = 8;
    public const TYPES = ['PERSON', 'ORG'];
    private const SYSTEM = 'You find personal data in a text. List the full names of persons and the names of companies and organisations that appear in it, '
        . "each written exactly as in the text. Answer with JSON only, no other words: [{\"text\": \"Jean Dupont\", \"type\": \"PERSON\"}, {\"text\": \"Acme Industrie\", \"type\": \"ORG\"}]. "
        . 'Leave out job titles, places, products, months and ordinary words. Answer [] when there is none.';

    /** Why it did not run last ('' when it did): shown nowhere, logged. */
    public string $why = '';

    public function __construct(private App $app) {}

    public function model(): string { return trim($this->app->cfg->piiModel); }

    public function enabled(): bool { return $this->model() !== ''; }

    /** The settings of the call: the OpenAI-compatible API of the Ollama of these settings. Null when that is not local. */
    public function config(): ?Config
    {
        $c = clone $this->app->cfg;
        $c->provider = 'openai';
        $c->openaiBaseUrl = rtrim($c->ollamaUrl, '/') . '/v1';
        $c->openaiKey = '';
        return $this->app->privacy()->service($c->openaiBaseUrl)['local'] && $this->app->privacy()->modelService($c) === 'local' ? $c : null;
    }

    /**
     * The names the model finds in $text: [form, type] with each form written exactly as in the text.
     * A failure (Ollama down, an answer that is not JSON) gives [] and a warning: storing never waits on it.
     * @return list<array{0:string,1:string}>
     */
    public function find(string $text): array
    {
        $this->why = '';
        if (!$this->enabled() || trim($text) === '') return [];
        $c = $this->config();
        if ($c === null) { $this->why = 'not local'; Log::warn('pii: the detection model is not used: ' . $this->app->cfg->ollamaUrl . ' is not on this server or its network'); return []; }
        $p = $this->app->provider(new Tier('fast', $this->model(), 1), $c); // ShieldedProvider (local: real values stay on this server)
        $out = []; $chunks = 0;
        foreach (self::chunks($text) as $chunk) {
            if (++$chunks > self::MAX_CHUNKS) break;
            try {
                $answer = Privacy::as('model', fn() => $p->complete(self::SYSTEM, '', [['role' => 'user', 'content' => $chunk]], $this->app->tools->only('none'), fn() => null));
            } catch (\Throwable $e) { $this->why = $e->getMessage(); Log::warn('pii: the detection model failed: ' . $e->getMessage()); break; }
            foreach (self::parse((string)$answer) as [$form, $type]) if (str_contains($chunk, $form)) $out[$type . "\0" . $form] = [$form, $type];
        }
        return array_values($out);
    }

    /** The text cut at paragraph ends, about CHUNK characters each. @return list<string> */
    private static function chunks(string $text): array
    {
        $out = []; $cur = '';
        foreach (preg_split('/(?<=\n)/u', $text) as $para) {
            if ($cur !== '' && mb_strlen($cur) + mb_strlen($para) > self::CHUNK) { $out[] = $cur; $cur = ''; }
            $cur .= mb_strlen($para) > self::CHUNK ? mb_substr($para, 0, self::CHUNK) : $para;
        }
        if (trim($cur) !== '') $out[] = $cur;
        return $out;
    }

    /** The model's answer: a JSON list of {text, type} (thinking and fences around it are skipped). @return list<array{0:string,1:string}> */
    public static function parse(string $answer): array
    {
        $answer = (string)preg_replace('#<think>.*?</think>#s', '', $answer);
        if (!preg_match('/\[.*\]/s', $answer, $m)) return [];
        $list = json_decode($m[0], true);
        if (!is_array($list)) return [];
        $out = [];
        foreach ($list as $it) {
            if (!is_array($it)) continue;
            $form = trim((string)($it['text'] ?? $it['name'] ?? ''));
            $type = strtoupper(trim((string)($it['type'] ?? '')));
            $type = match ($type) { 'PERSON', 'PER', 'PERSONNE' => 'PERSON', 'ORG', 'ORGANIZATION', 'ORGANISATION', 'COMPANY' => 'ORG', default => '' };
            if ($type === '' || mb_strlen($form) < 3 || mb_strlen($form) > 80 || preg_match('/[\r\n<>@\/]|\d{3}/u', $form) || !preg_match('/^[\p{Lu}\d]/u', $form)) continue;
            $out[] = [$form, $type];
        }
        return $out;
    }
}
