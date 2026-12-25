<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The models that stop. Once a day the assistant sends its list of models (names and prices, nothing else) to a model
 * inventory (the check route of Talixio Cloud Inventory) and keeps the answer: prices, end dates, replacements.
 *
 * A model in use that is about to stop is replaced by itself when the inventory says the replacement is equivalent
 * (`auto`: same provider, same region, same abilities, a close price) and its day has come; otherwise the person is asked,
 * with a choice suggested; without an answer, the suggestion is used the day after the old model has stopped. Either way
 * they are told, and can go back. An embedding model is never changed: every vector would have to be computed again.
 *
 * Without an inventory, the short list written in the code (`Sovereign::RETIRED`) decides; with one, that list only serves
 * once a model has stopped and nothing else replaced it.
 *
 * The answer comes from outside: it only names models of the provider asked about, never an address, and what it proposes
 * is checked again here (`fits`). When the inventory cannot be reached, the last answer stays in use.
 */
final class ModelUpdates
{
    private const ANSWER = 'model_updates';
    private const SWITCHES = 'model_switches';
    private const ASKED = 'model_asked';
    private const CHECK = '/api/v1/models/check';
    /** Asked about only this many days before the end: earlier, the answer may still change. */
    private const ASK_DAYS = 30;
    /** Seconds the person has to answer about a model that has stopped already. */
    private const ANSWER_WITHIN = 86400;
    /** Days after its end when the list in the code replaces a model that the inventory or the person was to decide about. */
    private const LAST_RESORT = -2;
    /** A replacement may itself be replaced; past this many steps the list goes round in circles. */
    private const STEPS = 5;
    /** The catalogue's types the inventory follows. */
    private const KINDS = ['LLM', 'Vision', 'Voice', 'Image', 'Embedding', 'Decision'];

    public function __construct(private App $app) {}

    public function enabled(): bool { return $this->app->mainCfg->inventoryUrl !== ''; }

    // ---- reading the inventory ----

    /** Ask the inventory again. @throws \RuntimeException when it does not answer; what was known stays */
    public function refresh(int $now): array
    {
        $c = $this->app->mainCfg;
        if (!$this->enabled()) throw new \RuntimeException('no model inventory is set (Settings → Model and budget → Models that stop)');
        $sent = $this->toCheck();
        try {
            $r = Privacy::as('inventory', fn() => Http::json($c->inventoryUrl . self::CHECK, ['models' => array_values($sent)], $c->inventoryKey !== '' ? ["Authorization: Bearer {$c->inventoryKey}"] : [], 30));
            if (!is_array($r['data']['findings'] ?? null)) throw new \RuntimeException('unexpected answer');
        } catch (\RuntimeException $e) {
            $this->app->store->set(self::ANSWER, json_encode(['error' => mb_substr($e->getMessage(), 0, 200), 'tried' => $now] + $this->answer()));
            throw $e;
        }
        $found = [];
        foreach ($r['data']['findings'] as $f) {
            $k = is_array($f) && is_string($f['provider'] ?? null) && is_string($f['model'] ?? null) ? self::key($f['provider'], $f['model']) : '';
            if (isset($sent[$k])) $found[$k] = self::finding($f); // only about what was asked
        }
        $this->app->store->set(self::ANSWER, json_encode(['at' => $now, 'tried' => $now, 'found' => $found]));
        return $found;
    }

    /** The catalogue's models and those in use, each once. @return array<string,array> */
    private function toCheck(): array
    {
        $out = [];
        foreach ($this->app->catalogue()->catalogue()['models'] as $m) {
            if (!empty($m['live']) || $m['prov'] === 'local' || !in_array($m['type'], self::KINDS, true)) continue;
            $out[self::key($m['prov'], $m['id'])] = array_filter(['provider' => $m['prov'], 'model' => $m['id'], 'kind' => $m['type'], 'price_in' => $m['pin'] ?? null, 'price_out' => $m['pout'] ?? null], fn($v) => $v !== null);
        }
        foreach ($this->used() as $u) $out[self::key($u['provider'], $u['model'])] ??= ['provider' => $u['provider'], 'model' => $u['model']];
        return $out;
    }

    /** One finding, with only what is used here and in the shape expected. */
    private static function finding(array $f): array
    {
        $day = fn(mixed $v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        $price = function (mixed $v): ?array {
            if (!is_array($v) || !is_numeric($v['price_in'] ?? null) || !is_numeric($v['price_out'] ?? null) || $v['price_in'] < 0 || $v['price_out'] < 0) return null;
            return ['in' => (float)$v['price_in'], 'out' => (float)$v['price_out']];
        };
        $r = is_array($f['replacement'] ?? null) ? $f['replacement'] : null;
        $choices = [];
        foreach ([$r, ...array_values((array)($r['alternatives'] ?? []))] as $c)
            if (is_array($c) && self::isName($c['model'] ?? null)) $choices[$c['model']] = $price($c['usd'] ?? null);
        return ['verdict' => (string)($f['verdict'] ?? ''), 'provider' => $f['provider'], 'model' => $f['model'], 'ends' => $day($f['ends_on'] ?? null), 'price' => $price($f['usd'] ?? null),
            'to' => $r !== null && self::isName($r['model'] ?? null) ? $r['model'] : null, 'auto' => ($r['auto'] ?? null) === true, 'from' => $day($r['switch_on'] ?? null), 'choices' => $choices];
    }

    private static function isName(mixed $v): bool { return is_string($v) && preg_match('#^[\w][\w./:-]{0,119}$#', $v) === 1; }
    private static function key(string $provider, string $model): string { return $provider . '/' . strtolower($model); }
    private function answer(): array { return json_decode($this->app->store->get(self::ANSWER, ''), true) ?: []; }

    // ---- what is in use ----

    /** The models this assistant answers with: the main settings, the AI accounts, the model chosen for a use. @return list<array{provider:string,model:string}> */
    public function used(): array
    {
        $out = [];
        $add = function (?Config $c, string $model) use (&$out): void {
            $p = $c === null ? null : ModelCatalog::providerOf($c);
            if ($p !== null && $p !== 'local' && $c->provider !== 'claude-code' && $model !== '') $out[self::key($p, $model)] = ['provider' => $p, 'model' => $model];
        };
        foreach (['', ...array_column($this->app->accounts()->all(), 'id')] as $id)
            foreach (($c = $this->app->accountConfig((string)$id))?->tiers ?? [] as $t) $add($c, $t->asked ?: $t->model);
        $map = $this->app->routing()->all();
        foreach ([$map['global'], ...array_values($map['spaces'])] as $box)
            foreach ($box as $b) $add($this->app->accountConfig($b['account']), $b['model']);
        return array_values($out);
    }

    // ---- replacing ----

    /** The model to call for this one: itself, unless it was replaced. */
    public function current(string $provider, string $model): string
    {
        $all = $this->switches();
        for ($n = 0; $n < self::STEPS && ($to = $all[self::key($provider, $model)]['to'] ?? null) !== null; $n++) $model = $to;
        return $model;
    }

    /** `current`, then the list in the code when nothing was decided. */
    private function inUse(string $provider, string $tier, string $set, int $now): string
    {
        $model = $this->current($provider, $set);
        $decided = $this->enabled() || isset($this->switches()[self::key($provider, $model)]);
        $new = Sovereign::current($provider, $tier, $model, $now, $decided ? self::LAST_RESORT : Sovereign::RETIRE_AHEAD);
        $noted = 'sovereign_replaced_' . md5("$provider|$model|$new");
        if ($new !== $model && $this->app->store->get($noted) === '') {
            Log::warn("$provider: $model stops on " . Sovereign::retiring($provider, $model, $now) . "; the $tier tier uses $new");
            $this->app->store->set($noted, '1');
        }
        return $new;
    }

    /** Put the replacements in a configuration's three models; `asked` keeps the name that was set. */
    public function apply(Config $c, ?int $now = null): void
    {
        $p = ModelCatalog::providerOf($c);
        if ($p === null || $p === 'local' || $c->provider === 'claude-code') return; // Claude Code's names (haiku, sonnet, opus) follow its own versions
        foreach ($c->tiers as $name => $t) {
            $set = $t->asked ?: $t->model;
            $t->model = $this->inUse($p, $name, $set, $now ?? time()); $t->asked = $t->model === $set ? '' : $set;
        }
    }

    /** `current` for a model called through this configuration. */
    public function currentFor(Config $c, string $model): string
    {
        $p = ModelCatalog::providerOf($c);
        return $p === null || $p === 'local' ? $model : $this->inUse($p, 'standard', $model, time());
    }

    /** @return array<string,array{to:?string,at:int,by:string}> to null: the person keeps the old one */
    private function switches(): array { return json_decode($this->app->store->get(self::SWITCHES, ''), true) ?: []; }

    /**
     * Once a day: read the inventory, then replace or ask, once per model.
     * @return array{switched:list<string>, asked:list<string>}
     */
    public function tick(int $now): array
    {
        try { $this->refresh($now); }
        catch (\RuntimeException $e) { Log::warn('model inventory: ' . $e->getMessage() . '; the last answer stays in use'); }
        $done = ['switched' => [], 'asked' => []];
        $a = $this->answer(); $found = $a['found'] ?? []; $today = date('Y-m-d', $now); $read = date('Y-m-d', $a['at'] ?? 0);
        foreach ($this->used() as $u) {
            $f = $found[self::key($u['provider'], $this->current($u['provider'], $u['model']))] ?? null;
            if ($f === null || !in_array($f['verdict'], ['ended', 'retiring'], true)) continue;
            $over = $f['verdict'] === 'ended' || ($f['ends'] !== null && $f['ends'] > $read && $f['ends'] <= $today); // it stopped since the inventory last answered
            $k = self::key($f['provider'], $f['model']);
            if (isset($this->switches()[$k])) continue; // decided already, by the assistant or by the person
            if ($f['auto'] && $this->app->mainCfg->modelSwitch === 'auto' && self::fits($f, (string)$f['to'])) {
                if ($f['from'] === null || $f['from'] > $today) continue;
                $this->write($k, $f['to'], 'auto', $now);
                $done['switched'][] = $k;
                $this->tell('An AI model stops: replaced', '{model} stops on {date}. Your assistant now uses {to}, equivalent and from the same provider. To go back: Model and budget.', $f, false);
                continue;
            }
            $asked = $this->asked()[$k] ?? null;
            if ($asked === null && !HouseRules::on('ai') && ($f['ends'] === null || $f['ends'] <= date('Y-m-d', $now + self::ASK_DAYS * 86400))) {
                $this->app->store->set(self::ASKED, json_encode($this->asked() + [$k => $now]));
                $done['asked'][] = $k;
                $this->tell('An AI model stops: choose the next one', $f['choices'] ? '{model} stops on {date}. Suggested: {to}. Answer in Model and budget.'
                    : '{model} stops on {date}, and its provider has nothing equivalent. Choose another model in Model and budget.', $f, true);
            } elseif ($over && ($asked === null || $asked <= $now - self::ANSWER_WITHIN) && self::fits($f, (string)$f['to'])) {
                $this->write($k, $f['to'], 'stopped', $now); // no answer, and the old one answers no more: better the suggestion than an assistant that is silent
                $done['switched'][] = $k;
                $this->tell('An AI model stopped: replaced', '{model} stopped on {date}, and nobody had chosen. Your assistant now uses {to}. To choose another: Model and budget.', $f, false);
            }
        }
        return $done;
    }

    /** The person's choice: a proposed model, or null to keep (or take back) the old one. */
    public function decide(string $provider, string $model, ?string $to, int $now): void
    {
        HouseRules::refuse('ai');
        $k = self::key($provider, $model);
        $f = ($this->answer()['found'] ?? [])[$k] ?? null;
        if ($to !== null && ($f === null || !self::fits($f, $to))) throw new \InvalidArgumentException('Choose one of the models proposed.');
        if ($to === null && $f === null && !isset($this->switches()[$k])) throw new \InvalidArgumentException('This model was not replaced.');
        $this->write($k, $to, 'you', $now);
    }

    /**
     * What the inventory proposes, checked here: one of its choices, never for an embedding model, and at AKI.IO only a model
     * processed in Germany (Sovereign).
     */
    private static function fits(array $f, string $to): bool
    {
        return array_key_exists($to, $f['choices']) && ModelCatalog::typeOf($f['provider'], $f['model']) !== 'Embedding' && Sovereign::stays($f['provider'], $to);
    }

    private function write(string $k, ?string $to, string $by, int $now): void
    {
        $this->app->store->set(self::SWITCHES, json_encode([$k => ['to' => $to, 'at' => $now, 'by' => $by]] + $this->switches(), JSON_UNESCAPED_SLASHES));
        Log::info("model $k: " . ($to === null ? 'kept' : "replaced by $to") . " ($by)");
        $this->app->modelsChanged();
    }

    /** @return array<string,int> model => when the person was asked */
    private function asked(): array { return json_decode($this->app->store->get(self::ASKED, ''), true) ?: []; }

    /** Says it: a question to answer (approval) or something done (system). */
    private function tell(string $title, string $text, array $f, bool $question): void
    {
        $title = I18n::t($this->app, $title);
        $text = I18n::t($this->app, $text, ['model' => $f['model'], 'to' => $f['to'] ?? '', 'date' => $f['ends'] === null ? I18n::t($this->app, 'an unknown date') : date('d/m/Y', (int)strtotime($f['ends']))]);
        if ($question) $this->app->notifier()->notify($title, $text, level: 'internal', type: 'approval');
        else $this->app->notifier()->notify($title, $text, level: 'internal', type: 'system');
    }

    // ---- for the page and the prices ----

    /** The inventory's price of a model of this provider, in dollars per million tokens; null when the catalogue's is right, or it is not known. @return array{in:float,out:float}|null */
    public function price(?string $provider, string $model): ?array
    {
        foreach ($this->answer()['found'] ?? [] as $k => $f) {
            if ($f['provider'] !== $provider) continue;
            if ($k === self::key($provider, $model) && $f['price'] !== null) return $f['price'];
            foreach ($f['choices'] as $name => $p) if (strcasecmp((string)$name, $model) === 0 && $p !== null) return $p;
        }
        return null;
    }

    /** The catalogue as the page shows it: with the inventory's prices, and the day a model stops. */
    public function mark(array $catalogue): array
    {
        $found = $this->answer()['found'] ?? [];
        foreach ($catalogue['models'] as &$m) {
            $f = $found[self::key($m['prov'], $m['id'])] ?? null;
            if ($f === null) continue;
            if ($f['price'] !== null && isset($m['pin'])) $m = ['pin' => $f['price']['in'], 'pout' => $f['price']['out'], 'est' => false] + $m;
            if (in_array($f['verdict'], ['ended', 'retiring'], true)) $m = ['deprecated' => true, 'ends' => $f['ends']] + $m;
        }
        return $catalogue;
    }

    /** @return array{on:bool,at:int,error:string,items:list<array>} the models in use that stop, and those replaced */
    public function view(): array
    {
        $a = $this->answer(); $items = []; $switches = $this->switches();
        $keys = array_map(fn($u) => self::key($u['provider'], $u['model']), $this->used());
        foreach ($keys as $k) for ($n = 0; $n < self::STEPS && isset($switches[$k]['to']); $n++) $keys[] = $k = self::key(explode('/', $k, 2)[0], $switches[$k]['to']);
        foreach (array_unique($keys) as $k) {
            $f = ($a['found'] ?? [])[$k] ?? null; $s = $switches[$k] ?? null;
            if ($s === null && !in_array($f['verdict'] ?? '', ['ended', 'retiring'], true)) continue;
            [$provider, $model] = explode('/', $k, 2);
            $fits = $f === null ? [] : array_filter($f['choices'], fn($name) => self::fits($f, (string)$name), ARRAY_FILTER_USE_KEY);
            $items[] = ['provider' => $provider, 'model' => $f['model'] ?? $model, 'ends' => $f['ends'] ?? null, 'suggested' => $f['to'] ?? null, 'auto' => $f['auto'] ?? false, 'from' => $f['from'] ?? null,
                'choices' => array_map(fn($name) => ['model' => (string)$name, 'price' => $fits[$name]], array_keys($fits)), 'to' => $s['to'] ?? null, 'by' => $s['by'] ?? null, 'at' => $s['at'] ?? null];
        }
        return ['on' => $this->enabled(), 'at' => (int)($a['at'] ?? 0), 'error' => (string)($a['error'] ?? ''), 'items' => $items];
    }
}
