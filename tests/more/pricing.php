<?php
declare(strict_types=1);
// 1.234.1: one price per model. The budget (Pricing) had its own table, matched by a piece of the name, beside the models
// page's (ModelCatalog): the two disagreed for some twenty models, and a model no pattern knew was not counted at all.
require_once __DIR__ . '/../helpers.php';
use Talixio\{ModelCatalog, Pricing};

$p = new Pricing();
$rows = (new ReflectionClass(ModelCatalog::class))->getConstant('MODELS');
$seen = $off = [];
foreach ($rows as $m) {
    if ($m['type'] !== 'LLM' || !isset($m['pin'], $m['pout'])) continue;
    $id = strtolower($m['id'] ?? $m['name']);
    if (isset($seen[$id])) continue; // the same model at a second provider: the first row's price
    $seen[$id] = true;
    if ($p->priceFor($id) != [(float)$m['pin'], (float)$m['pout']]) $off[] = $id;
}
check('pricing: every chat model of the models page costs in the budget what that page shows', count($seen) > 20 && $off === [], count($seen) . ' / ' . implode(', ', $off));
check('pricing: a dated name is its model', $p->priceFor('claude-opus-5-5-20261001') === $p->priceFor('claude-opus-5-5') && $p->priceFor('claude-opus-5-5') !== null);
check('pricing: a version the page does not list falls back to its family', $p->priceFor('claude-fable-9') === [10.0, 50.0] && $p->priceFor('claude-opus-9') === [5.0, 25.0]);
check('pricing: your own prices win over the page', (new Pricing('claude-opus=1/2'))->priceFor('claude-opus-5-5') === [1.0, 2.0]);

// a model that costs more past a length: the whole request is at the higher price, what the cache read is part of its length
$haiku = fn(int $in, int $cached = 0) => $p->cost(['model' => 'claude-haiku-5-5', 'in' => $in, 'out' => 0, 'cache_read' => $cached]);
check('pricing: Haiku 5.5 up to 100,000 input tokens', abs($haiku(100_000) - 0.01) < 1e-9, (string)$haiku(100_000));
check('pricing: ... and past them', abs($haiku(200_000) - 0.10) < 1e-9 && abs($haiku(50_000, 100_000) - 0.03) < 1e-9, $haiku(200_000) . ' ' . $haiku(50_000, 100_000));

$none = $p->cost(['model' => 'mystery-7b', 'in' => 1, 'out' => 1]);
check('pricing: a model without a price is not counted, and a local one is free', $none === null && (new Pricing('', true))->cost(['model' => 'mystery-7b', 'in' => 1, 'out' => 1]) === 0.0);
