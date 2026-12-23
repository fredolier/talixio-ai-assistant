<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The quota register (1.130.0, S-5; PRD R244–R246): what each provider costs this month, by call type, against the limits you
 * set over the budget. Call types: conversation (what you ask, typed), voice (what you ask aloud, Talia), background
 * (routines, jobs, the heartbeat, indexing, transcription, the director…). The Claude plan (Max) is counted in its own unit,
 * the share of the week its status line reports (Z-1), and objectives get a share of it: the rest stays yours.
 * A limit warns at 80 % and 100 % (one notice each, each month); at 100 % background work on it stops for the month. What
 * you ask is never stopped by a quota: only the budget (Budget) does that.
 */
final class Quotas
{
    public const TYPES = ['conversation', 'voice', 'background'];
    /** Sources that are someone asking (the chat apps and the screen); anything else runs on its own. */
    private const ASKED = ['web', 'telegram', 'signal', 'whatsapp', 'email', 'phone', 'sms', 'api', 'mcp', 'cli', ''];

    public function __construct(private App $app) {}

    public static function typeOf(string $source): string
    {
        if ($source === 'voice') return 'voice';
        return in_array($source, self::ASKED, true) ? 'conversation' : 'background';
    }

    /** The provider a usage row was paid to: the account's settings, else the model's name. 'max' is the Claude plan. */
    public function providerOf(string $model, string $account): string
    {
        $cfg = $account === '-' ? null : $this->app->accountConfig($account);
        if ($cfg && $cfg->provider === 'claude-code') return 'max';
        $p = $cfg ? ModelCatalog::providerOf($cfg) : null;
        if ($p !== null) return $p;
        $m = strtolower($model);
        return match (true) {
            str_contains($m, 'whisper.cpp'), str_contains($m, 'local') => 'local',
            (bool)preg_match('/voxtral|mistral|magistral|codestral|devstral/', $m) => 'mistral',
            (bool)preg_match('/claude|opus|sonnet|haiku|fable/', $m) => 'anthropic',
            (bool)preg_match('/gemini/', $m) => 'google',
            (bool)preg_match('/deepseek/', $m) => 'deepseek',
            (bool)preg_match('/^(gpt|o\d|whisper-1|text-embedding)/', $m) => 'openai',
            default => 'other',
        };
    }

    /** ['provider' => [id => usd], 'type' => [id => usd], 'cross' => [provider => [type => usd]]] since $from. */
    public function spend(int $from): array
    {
        $out = ['provider' => [], 'type' => array_fill_keys(self::TYPES, 0.0), 'cross' => []];
        $rows = $this->app->store->q('SELECT model, source, account, SUM(COALESCE(cost_usd, 0)) AS c FROM usage WHERE ts >= ? GROUP BY model, source, account', [$from])->fetchAll();
        foreach ($rows as $r) {
            $p = $this->providerOf((string)$r['model'], (string)$r['account']);
            $src = (string)preg_replace('/ \(batch\)$/', '', (string)$r['source']);
            $t = self::typeOf($src);
            $c = (float)$r['c'];
            $out['provider'][$p] = ($out['provider'][$p] ?? 0.0) + $c;
            $out['type'][$t] += $c;
            $out['cross'][$p][$t] = ($out['cross'][$p][$t] ?? 0.0) + $c;
        }
        arsort($out['provider']);
        return $out;
    }

    /** ['provider' => [id => usd/month], 'type' => [id => usd/month], 'objectives_week' => % of the plan's week (0: no share)]. */
    public function limits(): array
    {
        $l = json_decode($this->app->store->get('quotas.limits', '{}'), true);
        $l = is_array($l) ? $l : [];
        $clean = fn($a) => is_array($a) ? array_filter(array_map(fn($v) => is_numeric($v) ? round(max(0.0, (float)$v), 2) : 0.0, $a), fn($v) => $v > 0) : [];
        return ['provider' => $clean($l['provider'] ?? []), 'type' => array_intersect_key($clean($l['type'] ?? []), array_flip(self::TYPES)),
            'objectives_week' => max(0, min(100, (int)($l['objectives_week'] ?? 0)))];
    }

    /** Sets the limits (an empty or zero value removes one). Provider ids are the catalogue's, plus max and other. */
    public function setLimits(array $l): array
    {
        $ids = array_merge(ModelCatalog::providerIds(), ['max', 'other']);
        $num = fn($v) => is_numeric($v) ? round(max(0.0, min(100000.0, (float)$v)), 2) : 0.0;
        $prov = [];
        foreach ((array)($l['provider'] ?? []) as $k => $v) if (in_array($k, $ids, true) && $num($v) > 0) $prov[$k] = $num($v);
        $type = [];
        foreach ((array)($l['type'] ?? []) as $k => $v) if (in_array($k, self::TYPES, true) && $num($v) > 0) $type[$k] = $num($v);
        $this->app->store->set('quotas.limits', json_encode(['provider' => $prov, 'type' => $type, 'objectives_week' => max(0, min(100, (int)($l['objectives_week'] ?? 0)))]));
        return $this->limits();
    }

    private static function monthFrom(?int $now = null): int { return strtotime('first day of this month 00:00', $now ?? time()); }

    /** The register for the page and the assistant: each provider and type this month against its limit, and the plan's week. */
    public function register(): array
    {
        $s = $this->spend(self::monthFrom());
        $l = $this->limits();
        $line = fn(string $id, float $spent, ?float $limit) => ['id' => $id, 'spent' => round($spent, 4), 'limit' => $limit, 'ratio' => $limit ? round($spent / $limit, 3) : null];
        $providers = [];
        foreach (array_unique(array_merge(array_keys($s['provider']), array_keys($l['provider']))) as $p)
            $providers[] = $line($p, $s['provider'][$p] ?? 0.0, $l['provider'][$p] ?? null) + ['types' => array_map(fn($v) => round($v, 4), $s['cross'][$p] ?? [])];
        $types = array_map(fn($t) => $line($t, $s['type'][$t], $l['type'][$t] ?? null), self::TYPES);
        $u = $this->app->agentHub()->usageNow();
        $max = $u ? ['week' => $u['week'], 'elapsed' => $u['elapsed'], 'week_reset' => $u['week_reset'], 'ts' => $u['ts']] : null;
        return ['from' => self::monthFrom(), 'providers' => $providers, 'types' => $types, 'limits' => $l, 'max' => $max];
    }

    /** One notice per limit and level (80 %, 100 %) each month. Returns how many went. */
    public function check(): int
    {
        $r = $this->register();
        $month = date('Y-m', $r['from']);
        $n = 0;
        foreach ([['provider', $r['providers']], ['type', $r['types']]] as [$kind, $lines]) foreach ($lines as $x) {
            if (!$x['limit'] || $x['ratio'] < 0.8) continue;
            $level = $x['ratio'] >= 1 ? 100 : 80;
            $key = "quotas.alert.$kind.{$x['id']}";
            $was = $this->app->store->get($key);
            if ($was === "$month:100" || $was === "$month:$level") continue;
            $this->app->store->set($key, "$month:$level");
            $name = $kind === 'type' ? match ($x['id']) { 'voice' => I18n::t($this->app, 'Voice'), 'background' => I18n::t($this->app, 'Background'), default => I18n::t($this->app, 'Conversation') } : self::providerName($x['id']);
            $title = $level >= 100 ? I18n::t($this->app, 'Quota reached: {name}', ['name' => $name]) : I18n::t($this->app, 'Quota at 80 %: {name}', ['name' => $name]);
            $text = I18n::t($this->app, '{spent} of {limit} this month.', ['spent' => '$' . number_format($x['spent'], 2), 'limit' => '$' . number_format((float)$x['limit'], 2)])
                . ($level >= 100 ? ' ' . I18n::t($this->app, 'Background work on it stops until the 1st; what you ask still goes.') : '');
            try { $this->app->notifier()->notify($title, $text, type: 'system'); $n++; } catch (\Throwable $e) { Log::info('quotas: notice failed: ' . $e->getMessage()); }
        }
        return $n;
    }

    /** Why a model call from $source on this provider may not go (null: it may). Only background work is ever stopped. */
    public function blocks(string $source, string $provider): ?string
    {
        if (self::typeOf(preg_replace('/ \(batch\)$/', '', $source)) !== 'background') return null;
        $l = $this->limits();
        if (!$l['provider'] && !isset($l['type']['background'])) return null;
        $s = $this->spend(self::monthFrom());
        if (isset($l['type']['background']) && $s['type']['background'] >= $l['type']['background']) return 'the background quota of the month is used';
        if (isset($l['provider'][$provider]) && ($s['provider'][$provider] ?? 0.0) >= $l['provider'][$provider]) return "the month's quota for " . self::providerName($provider) . ' is used';
        return null;
    }

    public static function providerName(string $id): string
    {
        if ($id === 'max') return 'Claude (plan)';
        if ($id === 'other') return 'Other';
        return ModelCatalog::providerName($id);
    }

    /** Spoken or typed: « combien reste-t-il de quota ? » in a few sentences. */
    public function text(): string
    {
        $r = $this->register();
        $parts = [];
        foreach ($r['providers'] as $p) {
            if ($p['spent'] < 0.005 && !$p['limit']) continue;
            $parts[] = $p['limit'] ? I18n::t($this->app, '{name}: {spent} of {limit}', ['name' => self::providerName($p['id']), 'spent' => '$' . number_format($p['spent'], 2), 'limit' => '$' . number_format((float)$p['limit'], 2)])
                : I18n::t($this->app, '{name}: {spent}', ['name' => self::providerName($p['id']), 'spent' => '$' . number_format($p['spent'], 2)]);
        }
        $out = $parts ? I18n::t($this->app, 'This month: {list}.', ['list' => implode(', ', $parts)]) : I18n::t($this->app, 'Nothing spent on models this month.');
        if ($r['max'] && $r['max']['week'] !== null) {
            $out .= ' ' . I18n::t($this->app, 'Claude plan: {used}% of the week used, {elapsed}% of the week gone.', ['used' => (int)round((float)$r['max']['week']), 'elapsed' => (int)$r['max']['elapsed']]);
            if ($r['limits']['objectives_week']) $out .= ' ' . I18n::t($this->app, 'Objectives stop at {share}%.', ['share' => $r['limits']['objectives_week']]);
        }
        return $out;
    }
}
