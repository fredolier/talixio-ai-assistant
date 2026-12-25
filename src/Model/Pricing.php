<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Estimated cost per call in USD, per million tokens. Looked for in this order: TALIXIO_PRICES="pattern=in/out,…" (your
 * own), the price read in the model inventory (ModelUpdates, passed as $inventory), the models page's price for that exact model (ModelCatalog), then the first pattern below contained in the name,
 * for the models that page does not list. List prices as known when this was written: check your provider's page.
 */
final class Pricing
{
    public const DEFAULTS = [
        'haiku' => [1.0, 5.0], 'sonnet' => [3.0, 15.0], 'opus' => [5.0, 25.0], 'fable' => [10.0, 50.0], // a version not in the catalogue
        // Gemini 2.5 from Google's pricing page; newer Gemini models from third-party listings (Oct 2026), check them
        'gemini-2.5-flash-lite' => [0.1, 0.4], 'gemini-2.5-flash' => [0.3, 2.5], 'gemini-2.5-pro' => [1.25, 10.0],
        'flash-lite' => [0.25, 1.5], 'gemini-flash' => [0.75, 3.75], 'flash' => [0.75, 3.75], 'gemini' => [2.0, 12.0],
        'gpt-4.1-nano' => [0.1, 0.4], 'gpt-4.1-mini' => [0.4, 1.6], 'gpt-4.1' => [2.0, 8.0],
        'gpt-4o-mini' => [0.15, 0.6], 'gpt-4o' => [2.5, 10.0],
        // European providers (Mistral, OVHcloud, Scaleway, Infomaniak, AKI.IO): approximate list prices (Oct 2026), check them
        // Mistral's -latest aliases: Small 4, Medium 3.5 (retiring), Large 4; Small 3.x is
        // the older open model; Mistral 5 Flash from third-party listings (Dec 2026)
        'mistral-5-flash' => [0.21, 0.6], 'mistral-5-0-flash' => [0.21, 0.6], 'mistral-small-3' => [0.1, 0.3], 'mistral-small' => [0.15, 0.6], 'mistral-medium' => [1.5, 7.5], 'mistral-large' => [0.7, 2.1], 'ministral' => [0.1, 0.1], 'magistral' => [2.0, 5.0],
        'gpt-oss-120b' => [0.09, 0.47], 'gpt-oss-20b' => [0.05, 0.2], 'qwen3.5-397b' => [0.71, 4.25], 'deepseek' => [0.45, 0.9], 'glm' => [2.0, 6.0], 'qwen3-235b' => [0.75, 2.25], 'qwen3-32b' => [0.09, 0.25], 'qwen3' => [0.1, 0.3], 'llama-3.3-70b' => [0.79, 0.79],
    ];

    /** @var array<string,array{0:float,1:float}> */
    private array $custom;
    /** @var array<string,true> models without a price, said once in the log */
    private static array $unknown = [];

    public function __construct(string $overrides = '', private bool $localModels = false, private ?\Closure $inventory = null)
    {
        $custom = [];
        foreach (array_filter(array_map('trim', explode(',', $overrides))) as $item) {
            if (preg_match('#^([^=]+)=([\d.]+)/([\d.]+)$#', $item, $m)) $custom[strtolower(trim($m[1]))] = [(float)$m[2], (float)$m[3]];
        }
        $this->custom = $custom;
    }

    /** @return array{0:float,1:float}|null in and out; $input: the request's input tokens (some models cost more past a length) */
    public function priceFor(string $model, int $input = 0): ?array
    {
        $m = strtolower($model);
        foreach ($this->custom as $pattern => $p) if (str_contains($m, (string)$pattern)) return $p;
        if ($this->inventory !== null && $p = ($this->inventory)($m)) return [$p['in'], $p['out']];
        if ($p = ModelCatalog::price($m)) return $p['long'] && $input > $p['long'][0] ? [$p['long'][1], $p['long'][2]] : [$p['pin'], $p['pout']];
        foreach (self::DEFAULTS as $pattern => $p) if (str_contains($m, $pattern)) return $p;
        return $this->localModels ? [0.0, 0.0] : null;
    }

    /** Anthropic cache: reads cost 10% of input, writes 125%. Null when no price is known: the budget cannot count it. */
    public function cost(array $u): ?float
    {
        if (isset($u['cost']) && $u['cost'] !== null) return (float)$u['cost'];
        $read = $u['cache_read'] ?? 0; $write = $u['cache_write'] ?? 0;
        $p = $this->priceFor($u['model'], (int)($u['in'] + $read + $write));
        if ($p === null) {
            if (!isset(self::$unknown[$u['model']])) Log::warn("pricing: no price known for {$u['model']}, so its cost is not counted in the budget (TALIXIO_PRICES can give one)");
            self::$unknown[$u['model']] = true;
            return null;
        }
        return ($u['in'] * $p[0] + $read * $p[0] * 0.1 + $write * $p[0] * 1.25 + $u['out'] * $p[1]) / 1e6;
    }
}
