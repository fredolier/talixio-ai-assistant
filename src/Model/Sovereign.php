<?php
declare(strict_types=1);
namespace Talixio;

/**
 * European AI providers reached through their OpenAI-compatible APIs: Mistral (France), Scaleway (France), OVHcloud
 * (France), Infomaniak (Switzerland), AKI.IO (Germany). Data is processed in Europe under European law, by companies not
 * subject to the US CLOUD Act. One key serves the conversation model, search by meaning and transcription.
 * Tier models are picked from the models the key can use (cached for a day); explicit TALIXIO_MODEL* settings win.
 */
final class Sovereign
{
    public const SERVICES = [
        'mistral' => ['name' => 'Mistral AI', 'country' => 'France', 'url' => 'https://api.mistral.ai/v1', 'hosts' => ['api.mistral.ai'],
            'terms' => 'https://mistral.ai/terms', 'embed' => 'mistral-embed', 'transcribe' => 'voxtral-mini-latest', 'key' => true,
            'fallback' => ['fast' => 'mistral-small-latest', 'standard' => 'mistral-5-flash', 'deep' => 'mistral-large-latest'],
            'keys' => 'https://console.mistral.ai/api-keys', 'about' => 'Mistral\'s own models (Small, Mistral 5 Flash, Large), voice with Voxtral. Pay as you go.',
            'note' => 'On the free Experiment plan, Mistral may use what you send for training: turn it off in the admin console, or use a paid plan.'],
        'scaleway' => ['name' => 'Scaleway', 'country' => 'France', 'url' => 'https://api.scaleway.ai/v1', 'hosts' => ['api.scaleway.ai'],
            'terms' => 'https://www.scaleway.com/en/contracts/', 'embed' => 'qwen3-embedding-8b', 'transcribe' => 'whisper-large-v3', 'key' => true,
            'fallback' => ['fast' => 'mistral-small-3.2-24b-instruct-2506', 'standard' => 'gpt-oss-120b', 'deep' => 'qwen3-235b-a22b-instruct-2507'], 'note' => '',
            'keys' => 'https://console.scaleway.com/iam/api-keys', 'about' => 'Open models (Mistral, Qwen, gpt-oss, Llama) hosted in Paris. Pay as you go.'],
        'ovhcloud' => ['name' => 'OVHcloud AI Endpoints', 'country' => 'France', 'url' => 'https://oai.endpoints.kepler.ai.cloud.ovh.net/v1', 'hosts' => ['.endpoints.kepler.ai.cloud.ovh.net'],
            'terms' => 'https://www.ovhcloud.com/en/terms-and-conditions/contracts/', 'embed' => 'bge-m3', 'transcribe' => 'whisper-large-v3', 'key' => false, // works without a key, with lower limits
            'fallback' => ['fast' => 'Mistral-Small-3.2-24B-Instruct-2506', 'standard' => 'gpt-oss-120b', 'deep' => 'gpt-oss-120b'], 'note' => '',
            'keys' => 'https://www.ovh.com/manager/#/public-cloud/', 'about' => 'Open models (Mistral, gpt-oss, Qwen, Llama) hosted in France. Pay as you go; works without a key with low limits, to try it.'],
        'infomaniak' => ['name' => 'Infomaniak', 'country' => 'Switzerland', 'url' => '', 'hosts' => ['api.infomaniak.com'], // the address holds your product id
            'terms' => 'https://www.infomaniak.com/en/legal', 'embed' => 'bge_multilingual_gemma2', 'transcribe' => 'whisper', 'key' => true,
            'fallback' => ['fast' => 'mistral3', 'standard' => 'qwen3', 'deep' => 'qwen3'], 'note' => '',
            'keys' => 'https://manager.infomaniak.com/', 'about' => 'Open models hosted in Switzerland. Paste the address shown in your AI Tools dashboard (it holds your product id).'],
        'aki' => ['name' => 'AKI.IO', 'country' => 'Germany', 'url' => 'https://aki.io/openai/v1', 'hosts' => ['aki.io'],
            'terms' => 'https://aki.io/terms-of-use', 'embed' => 'bge-m3', 'transcribe' => 'whisper', 'key' => true, // no transcription endpoint: 'whisper' matches none of its models, so test() reports it unavailable
            'fallback' => ['fast' => 'kolibri-1-tl5', 'standard' => 'deepseek-v4.1-flash-1214-tl5', 'deep' => 'deepseek-v4.1-flash-1214-tl5'], // TL5 = processed in Germany
            'keys' => 'https://aki.io/login', 'about' => 'Open models hosted in Germany. Talixio picks the TL5 (German-resident) models for you. Pay as you go.',
            'note' => 'Only models tagged TL5 are processed in Germany, so those are the ones used by default — AKI\'s other models can be served from Alibaba Cloud in Singapore, which leaves Europe. Set a non-TL5 model only if you accept that.'],
    ];

    /**
     * Models the provider stops, with the day it stops them (provider's model pages, read on 2026-12-25). From
     * RETIRE_AHEAD days before that day, a tier set to one of them moves to the provider's fallback for that tier, and
     * an automatic pick skips it. Each rule: service, pattern on the model id, last day.
     */
    public const RETIRED = [
        ['aki', '/^(?=.*tl5).*deepseek-v4[.-]1-flash-1017/i', '2027-01-07'],   // replaced by the 1214 release (DE, TL5)
        ['aki', '/^(?=.*tl5).*gpt-oss-120b/i', '2027-01-07'],
        ['aki', '/^(?=.*tl5).*mistral-?(small-?)?4/i', '2027-01-07'],
        ['aki', '/^(?=.*tl5).*qwen-?3[.-]8-27b/i', '2027-01-07'],
        ['aki', '/^(?=.*tl5)(?!.*flash).*glm-?5[.-]3/i', '2027-01-15'],       // the German-resident GLM 5.3
        ['mistral', '/^mistral-medium-(latest|3-5|\d{4})$/', '2027-04-30'], // Medium 3.5, deprecated for Large 4
    ];
    public const RETIRE_AHEAD = 30;
    /** v3: Mistral 5 Flash and Large on Mistral, newest DeepSeek on AKI, stopped models skipped. */
    private const CACHE_V = 3;

    /** The day a model stops, when it stops within RETIRE_AHEAD days or already has ('' otherwise). */
    public static function retiring(string $service, string $model, ?int $now = null): string
    {
        $soon = date('Y-m-d', ($now ?? time()) + self::RETIRE_AHEAD * 86400);
        foreach (self::RETIRED as [$svc, $re, $end]) if ($svc === $service && $end <= $soon && preg_match($re, $model)) return $end;
        return '';
    }

    /** The model to use in place of one the provider stops (the same model otherwise). */
    public static function current(string $service, string $tier, string $model, ?int $now = null): string
    {
        return self::retiring($service, $model, $now) !== '' ? (self::info($service)['fallback'][$tier] ?? $model) : $model;
    }

    /** The order they are offered in. */
    public const ORDER = ['ovhcloud', 'mistral', 'scaleway', 'infomaniak', 'aki'];

    /** Not a chat model: vectors, audio, moderation, OCR, code-only. */
    private const NOT_CHAT = '/embed|bge|e5-|minilm|rerank|whisper|voxtral|transcri|tts|audio|speech|guard|moderation|ocr|pixtral|codestral|devstral|diffusion|flux|stable|sdxl|image/i';

    public static function info(string $service): array { return self::SERVICES[$service] ?? self::SERVICES['mistral']; }

    /** @param string[] $ids model ids as listed @return array<string,string> tier => model */
    public static function choose(string $service, array $ids, ?int $now = null): array
    {
        $fb = self::info($service)['fallback'];
        $chat = array_values(array_filter($ids, fn($i) => !preg_match(self::NOT_CHAT, $i) && self::retiring($service, $i, $now) === ''));
        // AKI: only models tagged TL5 are processed in Germany; the rest can leave Europe (Alibaba Cloud, Singapore).
        // When the key lists any TL5 model, keep the sovereign ones so an AKI assistant stays in Germany by default.
        if ($service === 'aki') { $tl5 = array_values(array_filter($chat, fn($i) => stripos($i, 'tl5') !== false)); if ($tl5) $chat = $tl5; }
        if (!$chat) return $fb;
        if ($service === 'aki') {
            // DeepSeek follows tools best of the German-resident models: its newest release (MMDD suffix) does the work,
            // Kolibri the housekeeping; the size ranking below only when the key lists neither
            $ds = array_values(array_filter($chat, fn($i) => stripos($i, 'deepseek') !== false));
            usort($ds, fn($a, $b) => strnatcasecmp($b, $a));
            $ko = array_values(array_filter($chat, fn($i) => stripos($i, 'kolibri') !== false));
            if ($ds) return ['fast' => $ko[0] ?? $ds[0], 'standard' => $ds[0], 'deep' => $ds[0]];
        }
        if ($service === 'mistral') {
            $pick = function (string $family) use ($chat): ?string {
                if (in_array("mistral-$family-latest", $chat, true)) return "mistral-$family-latest"; // Mistral's moving alias
                $c = array_filter($chat, fn($i) => preg_match('/^mistral-' . $family . '-\d{4}$/', $i));
                rsort($c);
                return $c[0] ?? null;
            };
            $small = $pick('small'); $medium = $pick('medium'); $large = $pick('large');
            $flash = array_values(array_filter($chat, fn($i) => preg_match('/^mistral-5(-\d+)?-flash/', $i)));
            usort($flash, fn($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($b, $a)); // the moving name (mistral-5-flash) first
            // Small for housekeeping, Mistral 5 Flash for everyday work (Small otherwise); Large takes over when a turn
            // needs more (Agent::escalate): Large 4 costs a third of Medium 3.5, which Mistral is retiring
            return ['fast' => $small ?? $flash[0] ?? $medium ?? $fb['fast'], 'standard' => $flash[0] ?? $small ?? $medium ?? $fb['standard'],
                'deep' => $large ?? $medium ?? $fb['deep']];
        }
        // the others serve open models: rank them by size (parameters in the name; a mixture of experts by its total)
        $sized = [];
        foreach ($chat as $id) if (preg_match('/(?<![\d.])(\d+(?:\.\d+)?)b(?![a-z])/i', $id, $m)) $sized[$id] = (float)$m[1];
        if (!$sized) return array_map(fn($m) => in_array($m, $chat, true) ? $m : $chat[0], $fb);
        asort($sized);
        $names = array_keys($sized);
        $fast = $names[0];
        foreach ($names as $n) if ($sized[$n] >= 12) { $fast = $n; break; } // the smallest that still follows instructions well
        foreach ($names as $n) if ($sized[$n] >= 12 && $sized[$n] <= 40 && stripos($n, 'mistral') !== false) { $fast = $n; break; } // Mistral writes French and other European languages best
        $deep = end($names);
        $std = null;
        foreach ($names as $n) if (preg_match('/gpt-oss-120b/i', $n)) $std = $n; // good with tools, fast for its size
        $std ??= $names[intdiv(count($names), 2)];
        return ['fast' => $fast, 'standard' => $std, 'deep' => $deep];
    }

    /** Fill in tier models that aren't set explicitly. */
    public static function apply(Config $c, Store $store, string $cacheKey = 'sovereign_models'): void
    {
        self::replaceRetired($c, $store);
        $missing = array_filter($c->tiers, fn(Tier $t) => $t->model === '');
        if (!$missing) return;
        $fb = self::info($c->sovereign)['fallback'];
        $id = $c->sovereign . '|' . $c->sovereignUrl;
        $cached = json_decode($store->get($cacheKey), true);
        if (!is_array($cached) || ($cached['id'] ?? '') !== $id || ($cached['ts'] ?? 0) < time() - 86400 || ($cached['v'] ?? 1) < self::CACHE_V) {
            try {
                if ($c->sovereignUrl === '') throw new \RuntimeException('no address');
                [$code, $body] = Http::request('GET', $c->sovereignUrl . '/models', $c->sovereignKey !== '' ? ['Authorization: Bearer ' . $c->sovereignKey] : [], null, 15);
                $ids = array_column(json_decode($body, true)['data'] ?? [], 'id');
                if ($code >= 400 || !$ids) throw new \RuntimeException("HTTP $code");
                $cached = ['id' => $id, 'ts' => time(), 'v' => self::CACHE_V, 'tiers' => self::choose($c->sovereign, $ids)];
                $store->set($cacheKey, json_encode($cached));
            } catch (\Throwable $e) {
                Log::warn("{$c->sovereign}: could not list models ({$e->getMessage()}); using " . implode(', ', $fb));
                $cached = ['tiers' => $fb];
            }
        }
        foreach ($missing as $name => $t) $t->model = $cached['tiers'][$name] ?? $fb[$name];
    }

    /** What a saved list of models is marked with, so an older one is asked again. */
    public static function cacheEntry(string $id, array $tiers): array { return ['id' => $id, 'ts' => time(), 'v' => self::CACHE_V, 'tiers' => $tiers]; }

    /** A tier set to a model the provider stops moves to its replacement; the change is written to the log once. */
    private static function replaceRetired(Config $c, Store $store): void
    {
        foreach ($c->tiers as $name => $t) {
            if ($t->model === '' || ($new = self::current($c->sovereign, $name, $t->model)) === $t->model) continue;
            $key = 'sovereign_replaced_' . md5($c->sovereign . '|' . $t->model . '|' . $new);
            if ($store->get($key) === '') { Log::warn("{$c->sovereign}: {$t->model} stops on " . self::retiring($c->sovereign, $t->model) . "; the $name tier uses $new"); $store->set($key, '1'); }
            $t->model = $new;
        }
    }


    /** What the Settings page offers. */
    public static function catalog(): array
    {
        return array_map(fn($id) => ['id' => $id] + array_intersect_key(self::SERVICES[$id], array_flip(['name', 'country', 'url', 'terms', 'keys', 'about', 'note', 'key', 'fallback'])), self::ORDER);
    }

    /**
     * Checks a key against the provider: lists its models and picks the tiers.
     * @return array{models:int, tiers:array<string,string>, embed:bool, transcribe:bool}
     */
    public static function test(string $service, string $key, string $url): array
    {
        if (!isset(self::SERVICES[$service])) throw new \InvalidArgumentException('Unknown provider.');
        $url = rtrim($url !== '' ? $url : self::SERVICES[$service]['url'], '/');
        if (!preg_match('#^https://\S+$#', $url)) throw new \InvalidArgumentException('Give the provider\'s address (https://…).');
        if ($key === '' && self::SERVICES[$service]['key']) throw new \InvalidArgumentException('Paste your API key.');
        try { [$code, $body] = Privacy::as('model', fn() => Http::request('GET', $url . '/models', $key !== '' ? ['Authorization: Bearer ' . $key] : [], null, 20)); }
        catch (\RuntimeException $e) { throw new \InvalidArgumentException('Could not reach the provider: ' . $e->getMessage()); }
        if ($code === 401 || $code === 403) throw new \InvalidArgumentException('The provider refused the key (HTTP ' . $code . ').');
        $ids = array_column(json_decode($body, true)['data'] ?? [], 'id');
        if ($code >= 400 || !$ids) throw new \InvalidArgumentException('The provider did not answer as expected (HTTP ' . $code . ').');
        $tiers = self::choose($service, $ids);
        // some providers list their models to anyone (OVHcloud): a short answer from the fast model really checks the key
        try { [$code, $body] = Privacy::as('model', fn() => Http::request('POST', $url . '/chat/completions', ['Content-Type: application/json', ...($key !== '' ? ['Authorization: Bearer ' . $key] : [])],
            json_encode(['model' => $tiers['fast'], 'messages' => [['role' => 'user', 'content' => 'Say OK.']], 'max_tokens' => 5]), 30)); }
        catch (\RuntimeException $e) { throw new \InvalidArgumentException('Could not reach the provider: ' . $e->getMessage()); }
        if ($code === 401 || $code === 403) throw new \InvalidArgumentException('The provider refused the key (HTTP ' . $code . '): make a new one in its console.');
        $info = self::SERVICES[$service];
        $has = fn(string $m) => (bool)array_filter($ids, fn($i) => strcasecmp($i, $m) === 0 || stripos($i, $m) !== false);
        return ['models' => count($ids), 'tiers' => $tiers, 'embed' => $has($info['embed']), 'transcribe' => $has($info['transcribe'])];
    }

    /**
     * What still leaves Europe with the current settings, besides the AI provider: each with why and where to change it.
     * @return list<array{name:string, why:string, href:string}>
     */
    public static function outside(App $app): array
    {
        $c = $app->cfg; $out = [];
        $eu = fn(string $x) => in_array($x, ['local', 'off', 'ollama', 'sovereign', 'searxng'], true);
        if ($c->provider !== 'sovereign' && !in_array($c->provider, ['echo'], true) && !$c->localModels()) $out[] = ['name' => 'AI model', 'why' => 'The conversation model is not a European provider.', 'href' => '#settings/model'];
        if (!$eu($app->voiceCfg()->transcribe)) $out[] = ['name' => 'Transcription', 'why' => 'Recordings go to a provider outside Europe.', 'href' => '#settings/library'];
        if (!$eu($app->embedCfg()->embeddings)) $out[] = ['name' => 'Search by meaning', 'why' => 'Your texts are indexed by a provider outside Europe.', 'href' => '#settings/library'];
        if (!$eu($c->search)) $out[] = ['name' => 'Web search', 'why' => 'Search queries go to a service outside Europe. Use your own SearXNG, or turn it off.', 'href' => '#settings/library'];
        if (in_array('telegram', $c->notify, true) && $c->telegramToken !== '') $out[] = ['name' => 'Telegram', 'why' => 'Telegram\'s servers can read the messages. Signal or email are better choices.', 'href' => '#settings/channels'];
        if ($app->google()->connected()) $out[] = ['name' => 'Google Calendar', 'why' => 'Your events are held by Google. A European calendar (Infomaniak, OVHcloud, Nextcloud…) can be added by its link instead.', 'href' => '#settings/accounts'];
        if ($app->microsoft()->connected()) $out[] = ['name' => 'Outlook calendar', 'why' => 'Your events are held by Microsoft. A European calendar (Infomaniak, OVHcloud, Nextcloud…) can be added by its link instead.', 'href' => '#settings/accounts'];
        if ($app->spotify()->connected()) $out[] = ['name' => 'Spotify', 'why' => 'What you listen to.', 'href' => '#settings/accounts'];
        foreach ($app->mcp()->servers() as $name => $srv) if (isset($srv['url']) && !Privacy::isLocalHost((string)parse_url((string)$srv['url'], PHP_URL_HOST))) $out[] = ['name' => "Connector $name", 'why' => 'A service outside: check where it is hosted.', 'href' => '#settings/accounts'];
        // own-d (the lock refuses unknown addresses by default): your own addresses the lock does not know, before a request is refused
        if ($c->sovereignOnly) foreach ($app->privacy()->euConfigured() as $u) $out[] = ['name' => $u['host'], 'href' => '#privacy', 'why' => $c->euLockMode === 'enforce'
            ? 'Not known to be in Europe: the lock refuses it. If it is in Europe, use Allow this host on the Privacy page (or list it in Europe lock: allowed addresses).'
            : 'Not known to be in Europe: it goes out and is noted on the Privacy page (observe mode). If it is in Europe, use Allow this host there.'];
        return $out;
    }

    /** The service a URL belongs to (null: not a European provider). */
    public static function serviceOf(string $url): ?string
    {
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        foreach (self::SERVICES as $id => $s) {
            foreach ($s['hosts'] as $h) if ($host === $h || (str_starts_with($h, '.') && str_ends_with($host, $h))) return $id;
        }
        return null;
    }
}
