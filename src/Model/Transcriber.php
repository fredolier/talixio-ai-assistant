<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Speech to text: Gemini (long recordings, speaker labels), OpenAI, or local with whisper.cpp (nothing leaves the server;
 * slower, no speaker labels). Audio is compressed with ffmpeg first.
 */
final class Transcriber
{
    /** $cfg: another transcription setup than the space's (the Talia trial compares two, 1.114.0). */
    public function __construct(private App $app, private ?Config $cfg = null) {}

    /** The languages a person can say they speak (TALIXIO_SPOKEN_LANG), as the services name them; « detect » leaves it to the service. */
    public const SPOKEN = ['auto' => 'Automatic', 'detect' => 'Recognised each time', 'fr' => 'Français', 'en' => 'English', 'de' => 'Deutsch', 'es' => 'Español', 'it' => 'Italiano', 'nl' => 'Nederlands', 'pt' => 'Português'];

    /** The language given to the service; '' = it recognises it. */
    private string $lang = '';

    /**
     * 1.311.1: for the person's own words (Talia, dictation). A single word is too short for a service to recognise its
     * language: « Allô » came back in Russian. Not for a meeting or a file, which may be in any language.
     */
    public function spoken(): self
    {
        $set = $this->app->cfg->spokenLang;
        $t = clone $this;
        $t->lang = match ($set) { 'auto' => I18n::lang($this->app) === 'fr' ? 'fr' : '', 'detect' => '', default => $set };
        return $t;
    }

    private function cfg(): Config { return $this->cfg ?? $this->app->voiceCfg(); }

    public function enabled(): bool { return $this->cfg()->transcribe !== 'off'; }

    public function transcribe(array $file, bool $meeting): string
    {
        $lex = self::lexicon($this->cfg()->transcribeLexicon);
        try { return self::correct($this->raw($file, $meeting), $lex); }
        catch (\RuntimeException $first) {
            if (!(self::busy($first) || self::refused($first)) || $this->cfg !== null) throw $first; // a setup given on purpose (the trial compares two): no other one
            // 1.130.1: the service is busy (rate limit, 5xx, network): the next transcriber set up takes the recording; with
            // none, the same one once more after a short wait. Each goes through the same rules (level, outside requests).
            $tried = [$this->label($this->cfg())];
            foreach ($this->fallbacks() as $alt) {
                try {
                    $other = new self($this->app, $alt); $other->lang = $this->lang;
                    $text = $other->raw($file, $meeting);
                    Log::info('transcription: ' . $tried[0] . ' busy (' . mb_substr($first->getMessage(), 0, 120) . '), done by ' . $this->label($alt));
                    return self::correct($text, $lex);
                } catch (\Throwable $e) { $tried[] = $this->label($alt); Log::info('transcription: fallback ' . $this->label($alt) . ' failed: ' . mb_substr($e->getMessage(), 0, 160)); }
            }
            if (count($tried) === 1 && !self::refused($first)) {
                usleep(self::$retryWait * 1000);
                try { return self::correct($this->raw($file, $meeting), $lex); } catch (\RuntimeException $again) { if (!self::busy($again)) throw $again; }
            }
            throw new TranscriptionBusy($tried[0], $this->anonymous(), $first->getMessage(), self::refused($first));
        }
    }

    /**
     * What is still being said, to show it as it is spoken (1.326.0): the same words are transcribed again once the sentence is
     * over. Null when they come only then: whisper.cpp would keep this server busy, a provider without its key takes a few requests
     * a minute, and a service that is busy now is left alone.
     */
    public function live(array $file): ?string
    {
        if ($this->cfg()->transcribe === 'local' || $this->anonymous()) return null;
        try { return self::correct($this->raw($file, false), self::lexicon($this->cfg()->transcribeLexicon)); }
        catch (\RuntimeException $e) { Log::info('transcription: not shown as it is said: ' . mb_substr($e->getMessage(), 0, 160)); return null; }
    }

    /** Milliseconds before the one retry when no other transcriber is set up (tests lower it). */
    public static int $retryWait = 2000;

    /** A refusal that says « busy, not now » (rate limit, server error, unreachable), not « this recording is wrong ». */
    public static function busy(\Throwable $e): bool
    {
        return (bool)preg_match('/\((?:429|5\d\d|0)\)|rate.?limit|quota|overloaded|timed? ?out|could not resolve|connection/i', $e->getMessage());
    }

    /** The service refused the key (401, 403): it cannot be used until the key is fixed; the next one is tried. */
    public static function refused(\Throwable $e): bool
    {
        return (bool)preg_match('/\((?:401|403)\)/', $e->getMessage());
    }

    /** The service a setup transcribes with, for logs and messages. */
    public function label(Config $c): string
    {
        return match ($c->transcribe) { 'gemini' => 'Gemini', 'openai' => 'OpenAI', 'local' => 'whisper.cpp', 'sovereign' => Sovereign::info($c->sovereign)['name'] ?? $c->sovereign, default => $c->transcribe };
    }

    /** A European provider used without its key (OVHcloud allows it, with low limits). */
    private function anonymous(): bool
    {
        $c = $this->cfg();
        return $c->transcribe === 'sovereign' && $c->sovereignKey === '';
    }

    /**
     * The other transcribers set up, to take over when this one is busy: European AI accounts with a transcription model
     * (Mistral's Voxtral, OVHcloud's Whisper…), whisper.cpp on this server, then Gemini and OpenAI with the main keys.
     * @return list<Config>
     */
    public function fallbacks(): array
    {
        $cur = $this->cfg();
        $seen = [$cur->transcribe . '|' . ($cur->transcribe === 'sovereign' ? $cur->sovereign . '|' . $cur->sovereignKey : '')];
        $out = [];
        $add = function (Config $base, string $mode) use (&$out, &$seen, $cur) {
            $key = $mode . '|' . ($mode === 'sovereign' ? $base->sovereign . '|' . $base->sovereignKey : '');
            if (in_array($key, $seen, true)) return;
            $seen[] = $key;
            $c = clone $base; $c->transcribe = $mode; $c->transcribeModel = $mode === 'local' ? $this->app->cfg->transcribeModel : '';
            $c->transcribeLexicon = $cur->transcribeLexicon;
            $out[] = $c;
        };
        $main = $this->app->cfg;
        $accounts = [];
        try { $accounts = $this->app->accounts()->all(); } catch (\Throwable) {}
        foreach (array_merge([['id' => '']], $accounts) as $a) {
            $c = $this->app->accountConfig((string)$a['id']);
            if ($c && $c->sovereign !== '' && ($a['id'] === '' ? $main->provider === 'sovereign' || $main->transcribe === 'sovereign' : $c->provider === 'sovereign')
                && $c->sovereignReady() && (Sovereign::info($c->sovereign)['transcribe'] ?? '') !== '') $add($c, 'sovereign');
        }
        if (self::whisperReady()) $add($main, 'local');
        if ($main->geminiKey !== '') $add($main, 'gemini');
        if ($main->openaiKey !== '' && $main->provider === 'openai') $add($main, 'openai');
        return $out;
    }

    /**
     * 1.112.0 (Talia, J0-4): your proper names, from Settings → Documents → Names for transcription:
     * « Talia = Thalia, Tahlia; Talixio; Dolibarr; URSSAF ». Entries split by « ; » or new lines; after « = », the ways
     * it gets misheard, replaced by the name after transcription. The names (at most 100) are also given to the service
     * that hears them: Gemini's instructions, OpenAI's prompt, Mistral's context bias, whisper.cpp's prompt.
     * @return list<array{name: string, variants: list<string>}>
     */
    public static function lexicon(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[;\n]+/', $raw) ?: [] as $entry) {
            [$name, $vars] = array_pad(explode('=', $entry, 2), 2, '');
            $name = trim(preg_replace('/\s+/u', ' ', $name));
            if ($name === '' || mb_strlen($name) > 60) continue;
            $variants = array_values(array_filter(array_map(fn($v) => trim(preg_replace('/\s+/u', ' ', $v)), explode(',', $vars)),
                fn($v) => $v !== '' && mb_strlen($v) <= 60 && mb_strtolower($v) !== mb_strtolower($name)));
            $out[mb_strtolower($name)] = ['name' => $name, 'variants' => $variants];
            if (count($out) >= 100) break;
        }
        return array_values($out);
    }

    /** The names alone, for the services' hints. */
    public static function names(array $lex): array { return array_column($lex, 'name'); }

    /** Each variant, as a whole word or words in any case, becomes its name. */
    public static function correct(string $text, array $lex): string
    {
        foreach ($lex as $e) foreach ($e['variants'] as $v)
            $text = (string)preg_replace('/(?<![\p{L}\p{N}])' . str_replace(' ', '\\s+', preg_quote($v, '/')) . '(?![\p{L}\p{N}])/iu', str_replace(['\\', '$'], ['\\\\', '\\$'], $e['name']), $text);
        return $text;
    }

    private function raw(array $file, bool $meeting): string
    {
        $c = $this->cfg();
        if (!$this->enabled()) throw new \RuntimeException('transcription is off: set GEMINI_API_KEY (or TALIXIO_TRANSCRIBE=openai with an OpenAI key, or local with whisper.cpp)');
        if ($c->transcribe === 'local') { Privacy::local('Transcription (whisper.cpp)'); return $this->local($file['path'], $meeting); }
        $path = $this->compress($file['path']);
        $pieces = $this->split($path, self::$pieceSeconds[$c->transcribe] ?? 0);
        try {
            if (count($pieces) > 1) { // a long recording: in pieces, each one's times moved by where it starts, then joined
                $parts = [];
                foreach ($pieces as [$piece, $start]) $parts[] = $meeting ? self::shift($this->one($c, $piece, true), $start) : $this->one($c, $piece, false);
                return trim(implode($meeting ? "\n" : ' ', array_filter($parts, fn($p) => trim($p) !== '')));
            }
            return $this->one($c, $path, $meeting);
        } finally {
            foreach ($pieces as [$piece]) if ($piece !== $path) { @unlink($piece); @rmdir(dirname($piece)); }
            if ($path !== $file['path']) @unlink($path);
        }
    }

    /**
     * Longest piece sent at once, in seconds, per service. OpenAI's models refuse much more than 25 minutes (and 25 MB); Gemini
     * stays reliable, and within its output limit, on pieces of 40 minutes. whisper.cpp reads any length. Tests lower these.
     */
    public static array $pieceSeconds = ['gemini' => 2400, 'openai' => 1200, 'sovereign' => 1200];

    /** [[path, start in seconds], ...]: the recording itself when it is short enough (or ffmpeg is missing). */
    public function split(string $path, int $max): array
    {
        $dur = $max > 0 ? Files::duration($path) : null;
        if ($dur === null || $dur <= $max + 30) return [[$path, 0]]; // a few seconds over: not worth a piece of its own
        $dir = sys_get_temp_dir() . '/talixio-pieces-' . bin2hex(random_bytes(4)); @mkdir($dir);
        $ext = pathinfo($path, PATHINFO_EXTENSION) ?: 'ogg';
        $len = (int)ceil($dur / ceil($dur / $max)); // even pieces: no short last one cut from its context
        exec('ffmpeg -nostdin -loglevel error -y -i ' . escapeshellarg($path) . " -vn -f segment -segment_time $len -reset_timestamps 1 -c copy " . escapeshellarg("$dir/p%03d.$ext") . ' 2>&1', $o, $code);
        $files = glob("$dir/p*.$ext") ?: [];
        sort($files);
        if ($code !== 0 || count($files) < 2) { foreach ($files as $f) @unlink($f); @rmdir($dir); return [[$path, 0]]; }
        $out = []; $at = 0.0;
        foreach ($files as $f) { $out[] = [$f, (int)round($at)]; $at += Files::duration($f) ?? $len; } // cut on packets: the real lengths, not the asked ones
        return $out;
    }

    /** Moves every [mm:ss] (or [h:mm:ss]) in a piece's transcript by where the piece starts in the recording. */
    public static function shift(string $text, int $start): string
    {
        if ($start <= 0) return $text;
        return preg_replace_callback('/\[(?:(\d{1,2}):)?(\d{1,3}):(\d{2})\]/', function ($m) use ($start) {
            $s = (int)$m[1] * 3600 + (int)$m[2] * 60 + (int)$m[3] + $start;
            return $s >= 3600 ? sprintf('[%d:%02d:%02d]', intdiv($s, 3600), intdiv($s, 60) % 60, $s % 60) : sprintf('[%02d:%02d]', intdiv($s, 60), $s % 60);
        }, $text);
    }

    private function one(Config $c, string $path, bool $meeting): string
    {
        return match ($c->transcribe) {
            'gemini' => Privacy::as('transcription', fn() => $this->gemini($path, $meeting)),
            'openai' => Privacy::as('transcription', fn() => $this->openai($path, Config::OPENAI_API, $c->openaiKey, $c->transcribeModel ?: 'gpt-4o-transcribe', 'OpenAI', $this->hint('openai'))),
            'sovereign' => Privacy::as('transcription', fn() => $this->openai($path, $c->sovereignUrl, $c->sovereignKey,
                preg_match('/whisper|voxtral/i', $c->transcribeModel) ? $c->transcribeModel : Sovereign::info($c->sovereign)['transcribe'], Sovereign::info($c->sovereign)['name'], $this->hint($c->sovereign))),
            default => throw new \RuntimeException("unknown TALIXIO_TRANSCRIBE {$c->transcribe}"),
        };
    }

    /** Mono Opus at 24 kbit/s: about 11 MB per hour, accepted by both services. */
    private function compress(string $path): string
    {
        if (trim((string)shell_exec('command -v ffmpeg 2>/dev/null')) === '') return $path;
        // 1.131.0: a short clip in a format the services take (Talia's sentences) goes as it is: no re-encoding to wait for
        if (filesize($path) < 2_000_000 && preg_match('/\.(?:webm|ogg|oga|opus|mp3|m4a|mp4)$/i', $path)) return $path; // not wav: uncompressed, smaller once encoded
        $out = tempnam(sys_get_temp_dir(), 'talixio-audio') . '.ogg';
        exec('ffmpeg -nostdin -loglevel error -y -i ' . escapeshellarg($path) . ' -vn -ac 1 -ar 16000 -c:a libopus -b:a 24k ' . escapeshellarg($out) . ' 2>&1', $o, $code);
        return $code === 0 && filesize($out) > 0 ? $out : $path;
    }

    private function prompt(bool $meeting): string
    {
        $names = self::names(self::lexicon($this->cfg()->transcribeLexicon));
        return $this->instructions($meeting) . ($this->lang !== '' ? "\nThe person speaks this language (ISO 639-1): {$this->lang}." : '') . ($names ? "\nThese proper names may be said; spell them exactly so: " . implode(', ', $names) . '.' : '')
            . ($meeting && $this->context !== '' ? "\n\nThis recording continues a meeting. Its transcript so far ends like this (keep the same label for the same voice, and a name once it was said):\n" . $this->context : '');
    }

    /** 1.221.0: the end of a meeting's transcript so far, given with its next piece (labels kept from one piece to the next). */
    private string $context = '';
    public function continuing(string $tail): self { $t = clone $this; $t->context = mb_substr(trim($tail), -1500); return $t; }

    private function instructions(bool $meeting): string
    {
        return $meeting
            ? "Transcribe this recording verbatim in its original language. Start each speaker turn on a new line with [mm:ss] and the speaker: use names if they are said, otherwise Speaker 1, Speaker 2... Do not summarise. Output only the transcript."
            : "Transcribe this voice message verbatim in its original language. Output only the text, without timestamps or speaker labels.";
    }

    private function model(): string
    {
        $c = $this->cfg();
        if (str_starts_with($c->transcribeModel, 'gemini')) return $c->transcribeModel; // a whisper.cpp model name left from local transcription is not one
        return $c->provider === 'gemini' && $c->tier('standard')->model !== '' ? $c->tier('standard')->model : GeminiModels::FALLBACK['standard'];
    }

    private function gemini(string $path, bool $meeting): string
    {
        $c = $this->cfg();
        $mime = str_ends_with($path, '.ogg') ? 'audio/ogg' : ((new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'audio/mpeg');
        if ($mime === 'video/webm' || $mime === 'audio/webm') $mime = 'audio/webm';
        $key = ['x-goog-api-key: ' . $c->geminiKey];
        $uploaded = null;
        if (filesize($path) <= 14_000_000) {
            $audio = ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode((string)file_get_contents($path))]];
        } else {
            $uploaded = $this->geminiUpload($path, $mime);
            $audio = ['file_data' => ['mime_type' => $mime, 'file_uri' => $uploaded['uri']]];
        }
        try {
            $model = $this->model();
            $gen = ['maxOutputTokens' => 65536];
            // writing down what is said needs no thinking, and thinking tokens are billed as output
            if (preg_match('/^gemini-2\.5-flash/', $model)) $gen['thinkingConfig'] = ['thinkingBudget' => 0];
            elseif (preg_match('/^gemini-[3-9]/', $model)) $gen['thinkingConfig'] = ['thinkingLevel' => 'low'];
            $r = Http::json("{$c->geminiBaseUrl}/models/$model:generateContent", [
                'contents' => [['parts' => [$audio, ['text' => $this->prompt($meeting)]]]],
                'generationConfig' => $gen,
            ], $key, 900);
            $u = $r['usageMetadata'] ?? [];
            $usage = ['model' => $model, 'in' => (int)($u['promptTokenCount'] ?? 0), 'out' => (int)($u['candidatesTokenCount'] ?? 0) + (int)($u['thoughtsTokenCount'] ?? 0), 'cache_read' => 0, 'cache_write' => 0, 'cost' => null];
            $this->app->store->addUsage($usage, $this->app->pricing()->cost($usage), 'transcription', 'fast', null, '-');
            $text = trim(implode('', array_column($r['candidates'][0]['content']['parts'] ?? [], 'text')));
            if ($text === '') throw new \RuntimeException('Gemini returned no transcript (' . ($r['candidates'][0]['finishReason'] ?? 'unknown reason') . ')');
            return $text;
        } finally {
            if ($uploaded) { try { Http::request('DELETE', "{$c->geminiBaseUrl}/{$uploaded['name']}", $key, null, 20); } catch (\Throwable) {} }
        }
    }

    /** Gemini Files API resumable upload for recordings too large to send inline. */
    private function geminiUpload(string $path, string $mime): array
    {
        $c = $this->cfg();
        $size = filesize($path);
        $uploadBase = preg_replace('#/(v1\w*)$#', '/upload/$1', $c->geminiBaseUrl);
        [$code, $body, $h] = Http::request('POST', "$uploadBase/files", [
            'x-goog-api-key: ' . $c->geminiKey, 'X-Goog-Upload-Protocol: resumable', 'X-Goog-Upload-Command: start',
            "X-Goog-Upload-Header-Content-Length: $size", "X-Goog-Upload-Header-Content-Type: $mime", 'Content-Type: application/json',
        ], json_encode(['file' => ['display_name' => basename($path)]]), 60);
        $url = $h['x-goog-upload-url'] ?? throw new \RuntimeException("Gemini upload start failed ($code): " . mb_substr($body, 0, 200));
        [$code, $body] = Http::request('POST', $url, ["Content-Length: $size", 'X-Goog-Upload-Offset: 0', 'X-Goog-Upload-Command: upload, finalize'],
            (string)file_get_contents($path), 900);
        $file = json_decode($body, true)['file'] ?? throw new \RuntimeException("Gemini upload failed ($code): " . mb_substr($body, 0, 200));
        for ($i = 0; $i < 60 && ($file['state'] ?? 'ACTIVE') === 'PROCESSING'; $i++) {
            sleep(2);
            [, $b] = Http::request('GET', "{$c->geminiBaseUrl}/{$file['name']}", ['x-goog-api-key: ' . $c->geminiKey], null, 20);
            $file = json_decode($b, true) ?: $file;
        }
        if (($file['state'] ?? '') === 'FAILED') throw new \RuntimeException('Gemini could not process the audio file');
        return $file;
    }

    /**
     * What helps the service: the language spoken, when known (`language`, the same everywhere), and the names as it takes
     * them (1.112.0): OpenAI's `prompt`, Mistral's `context_bias`; none for the other European providers, whose support is not known.
     */
    private function hint(string $service): array
    {
        return ($this->lang !== '' ? ['language' => $this->lang] : []) + $this->nameHint($service);
    }

    private function nameHint(string $service): array
    {
        $names = self::names(self::lexicon($this->cfg()->transcribeLexicon));
        if (!$names) return [];
        return match ($service) {
            'openai' => ['prompt' => 'Proper names: ' . implode(', ', $names) . '.'],
            'mistral' => ['context_bias' => implode(',', array_map(fn($n) => str_replace(',', ' ', $n), $names))],
            default => [],
        };
    }

    /** The OpenAI audio API, also spoken by the European providers. $hint: the language and the names (hint()); refused, asked again without the names, then without both. */
    private function openai(string $path, string $base, string $key, string $model, string $name, array $hint = []): string
    {
        if (filesize($path) > 25_000_000) throw new \RuntimeException("recording too large for $name transcription (25 MB max); use Gemini or local transcription");
        $url = rtrim($base, '/') . '/audio/transcriptions';
        $send = fn(array $extra) => Http::raw($url, [CURLOPT_POST => true, CURLOPT_TIMEOUT => 900,
            CURLOPT_HTTPHEADER => $key !== '' ? ['Authorization: Bearer ' . $key] : [],
            CURLOPT_POSTFIELDS => ['model' => $model, 'file' => new \CURLFile($path)] + $extra], (int)filesize($path));
        [$code, $out] = $send($hint);
        $language = array_intersect_key($hint, ['language' => 1]);
        foreach ($language === $hint ? [[]] : ($language ? [$language, []] : [[]]) as $less) {
            if (!$hint || $code < 400 || $code >= 500 || in_array($code, [401, 413, 429], true)) break;
            Log::warn("transcription: $name refused a hint ($code), asked again with " . (implode(', ', array_keys($less)) ?: 'none'));
            [$code, $out] = $send($less);
        }
        $text = json_decode($out, true)['text'] ?? null;
        if ($code >= 400 || $text === null) throw new \RuntimeException("$name transcription failed ($code): " . mb_substr($out, 0, 200), $code);
        return trim($text);
    }

    /** whisper.cpp's command and model file: TALIXIO_TRANSCRIBE_MODEL is a model name (installed by install.sh --with-whisper) or a path. */
    public static function whisper(Config $c): array
    {
        $bin = trim((string)shell_exec('command -v whisper-cli 2>/dev/null')) ?: (is_file(self::WHISPER_DIR . '/build/bin/whisper-cli') ? self::WHISPER_DIR . '/build/bin/whisper-cli' : '');
        $m = $c->transcribeModel !== '' ? $c->transcribeModel : self::WHISPER_MODEL;
        $model = str_contains($m, '/') ? $m : self::WHISPER_DIR . "/models/ggml-$m.bin";
        if (!str_contains($m, '/') && !is_file($model)) $model = (glob(self::WHISPER_DIR . '/models/ggml-*.bin') ?: [$model])[0]; // another model was installed, or the admin changed it for everyone
        return [$bin, $model];
    }

    /** Whether local transcription can run: the program and a model. */
    public static function whisperReady(): bool
    {
        return is_file(self::WHISPER_DIR . '/build/bin/whisper-cli') && glob(self::WHISPER_DIR . '/models/ggml-*.bin');
    }

    /** How to install it, where this runs. */
    public static function whisperHint(): string
    {
        return getenv('TALIXIO_MANAGED') === '1' ? 'the administrator turns it on in the admin page → Services → Transcription' : 'sudo ./install.sh --with-whisper';
    }

    /** Cores this process may use: the container's CPU limit when there is one, else the machine's. */
    private static function cores(): int
    {
        $n = (int)trim((string)shell_exec('nproc 2>/dev/null')) ?: 2;
        if (preg_match('/^(\d+) (\d+)/', (string)@file_get_contents('/sys/fs/cgroup/cpu.max'), $m) && (int)$m[2] > 0) $n = min($n, (int)ceil((int)$m[1] / (int)$m[2]));
        return max(1, min(8, $n));
    }

    public const WHISPER_DIR = '/opt/whisper.cpp';
    public const WHISPER_MODEL = 'large-v3-turbo-q5_0'; // multilingual, good French, about 1 GB of memory; "small" is faster, "medium" in between

    /** On this server with whisper.cpp: 16 kHz mono WAV in, JSON segments out. Long: about a third to two thirds of the recording's length on 4 cores. */
    private function local(string $path, bool $meeting): string
    {
        [$bin, $model] = self::whisper($this->cfg());
        if ($bin === '') throw new \RuntimeException('local transcription: whisper.cpp is not installed (' . self::whisperHint() . ')');
        if (!is_file($model)) throw new \RuntimeException("local transcription: model file not found: $model (" . self::whisperHint() . ')');
        $tmp = tempnam(sys_get_temp_dir(), 'talixio-whisper');
        $wav = "$tmp.wav";
        try {
            exec('ffmpeg -nostdin -loglevel error -y -i ' . escapeshellarg($path) . ' -vn -ac 1 -ar 16000 -c:a pcm_s16le ' . escapeshellarg($wav) . ' 2>&1', $o, $code);
            if ($code !== 0 || !is_file($wav)) throw new \RuntimeException('local transcription: ffmpeg could not read the audio: ' . mb_substr(implode(' ', $o), 0, 200));
            $threads = self::cores();
            $names = self::names(self::lexicon($this->cfg()->transcribeLexicon));
            $cmd = 'nice -n 10 ' . escapeshellarg($bin) . ' -m ' . escapeshellarg($model) . ' -f ' . escapeshellarg($wav) . " -l " . escapeshellarg($this->lang ?: 'auto') . " -t $threads -np -oj -of " . escapeshellarg($tmp)
                . ($names ? ' --prompt ' . escapeshellarg(implode(', ', $names) . '.') : '') . ' 2>&1';
            $o = []; exec($cmd, $o, $code);
            $json = json_decode((string)@file_get_contents("$tmp.json"), true);
            if ($code === 137) throw new \RuntimeException('local transcription: not enough memory for the model ' . basename($model) . ' (about 1 GB): give this assistant 2 GB, or choose the model "small" in Settings');
            if ($code !== 0 || !is_array($json)) throw new \RuntimeException("local transcription failed ($code): " . mb_substr(implode(' ', array_slice($o, -5)), 0, 300));
            $lines = [];
            foreach ($json['transcription'] ?? [] as $seg) {
                $text = trim((string)($seg['text'] ?? ''));
                if ($text === '' || preg_match('/^[\[(].*[\])]$/u', $text)) continue; // [Music], (silence)
                $ms = (int)($seg['offsets']['from'] ?? 0);
                $lines[] = $meeting ? sprintf('[%02d:%02d] %s', intdiv($ms, 60000), intdiv($ms, 1000) % 60, $text) : $text;
            }
            $out = trim(implode($meeting ? "\n" : ' ', $lines));
            if ($out === '') throw new \RuntimeException('local transcription: nothing was heard in the recording');
            $this->app->store->addUsage(['model' => 'whisper.cpp ' . basename($model), 'in' => 0, 'out' => 0, 'cache_read' => 0, 'cache_write' => 0, 'cost' => 0.0], 0.0, 'transcription', 'fast', null, '-');
            return $out;
        } finally {
            foreach ([$tmp, $wav, "$tmp.json"] as $f) @unlink($f);
        }
    }
}
