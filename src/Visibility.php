<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Visibility figures (1.202.0, PRD J5-4c, the Business pilot's numbers): what the site and LinkedIn reach, month by month,
 * against the targets the person set, counted only from a truth outside the agents:
 *   - the site: its own figures, counted on the site's machine from Caddy's access log without cookie or stored address
 *     (the site kit's stats.py), served at GET /_stats with a read-only token, read once a day: visitors and pageviews;
 *   - LinkedIn: the person says the figure (« impressions LinkedIn : 4 200 »), since LinkedIn opens its member analytics
 *     to approved tools only; asked once a week (Monday, 09:00) when a LinkedIn target is set and nothing was said;
 *   - GitHub: the stars of the repositories named, read once a day.
 * « les chiffres de visibilité » reads them aloud without a model; the read tool visibility gives them to the model.
 */
final class Visibility
{
    public const METRICS = ['site_visitors', 'site_pageviews', 'linkedin_impressions', 'github_stars'];

    public function __construct(private App $app) {}

    private function db(): Store
    {
        $this->app->store->db->exec('CREATE TABLE IF NOT EXISTS visibility_figures(metric TEXT NOT NULL, period TEXT NOT NULL, value INTEGER NOT NULL,
            source TEXT NOT NULL, at INTEGER NOT NULL, PRIMARY KEY(metric, period))');
        return $this->app->store;
    }

    public function register(Tools $tools): void
    {
        $tools->register('visibility', 'The visibility figures of the Business pilot (site visitors and pageviews counted by the site itself, LinkedIn impressions said by the user, '
            . 'GitHub stars), this month and the months before, against the user\'s targets. Read only.', [], [], fn(array $a) => $this->text(true));
    }

    /** The targets, per month: « site_visitors=800; linkedin_impressions=20000 ». */
    public function targets(): array
    {
        $out = [];
        foreach (preg_split('/[;,\n]+/', $this->app->cfg->visibilityTargets) as $part) {
            if (preg_match('/^\s*([a-z_]+)\s*=\s*([0-9][0-9 ]{0,12})\s*$/', $part, $m) && in_array($m[1], self::METRICS, true)) $out[$m[1]] = (int)str_replace(' ', '', $m[2]);
        }
        return $out;
    }

    public function record(string $metric, string $period, int $value, string $source): void
    {
        if (!in_array($metric, self::METRICS, true) || $value < 0) throw new \InvalidArgumentException('Unknown figure.');
        $this->db()->q('INSERT OR REPLACE INTO visibility_figures(metric, period, value, source, at) VALUES(?,?,?,?,?)', [$metric, $period, $value, $source, time()]);
    }

    /** A month's figure: LinkedIn adds up the weeks said whose Monday falls in that month; the others are one value a month. */
    public function month(string $metric, string $ym): ?int
    {
        if ($metric === 'linkedin_impressions') {
            $sum = null;
            foreach ($this->db()->q("SELECT period, value FROM visibility_figures WHERE metric = 'linkedin_impressions' AND period LIKE '%-W%'")->fetchAll() as $r) {
                [$y, $w] = explode('-W', (string)$r['period']);
                if ((new \DateTimeImmutable())->setISODate((int)$y, (int)$w, 1)->format('Y-m') === $ym) $sum = ($sum ?? 0) + (int)$r['value'];
            }
            return $sum;
        }
        $v = $this->db()->q('SELECT value FROM visibility_figures WHERE metric = ? AND period = ?', [$metric, $ym])->fetchColumn();
        return $v === false ? null : (int)$v;
    }

    // ---------- said by the person ----------

    /** « impressions LinkedIn : 4 200 », « 4200 impressions LinkedIn la semaine dernière » → [value, 'last'|'this'|'']; null otherwise. */
    public static function parseSaid(string $text): ?array
    {
        $t = trim((string)preg_replace('/[\s.!]+$/u', '', str_replace(['’', "\u{202F}", "\u{00A0}"], ["'", ' ', ' '], mb_strtolower(trim($text)))));
        $t = (string)preg_replace('/^talia[\s,]*/u', '', $t);
        $when = '(?:\s+(cette semaine|this week|la semaine dernière|la semaine derniere|last week))?';
        $num = '([0-9][0-9 .]{0,12})';
        if (preg_match("/^(?:impressions? (?:sur |on )?linkedin|linkedin impressions?|linkedin)$when\\s*(?::|=|,)?\\s*$num(?:\\s+impressions?)?$when$/u", $t, $m)
            || preg_match("/^$num\\s+impressions? (?:sur |on )?linkedin$when$/u", $t, $m2)) {
            $m = $m ?: []; $m2 = $m2 ?? [];
            $value = $m ? $m[2] : $m2[1];
            $w = $m ? (($m[1] ?? '') ?: ($m[3] ?? '')) : ($m2[2] ?? '');
            $n = (int)preg_replace('/[ .]/', '', $value);
            return [$n, $w === '' ? '' : (str_contains($w, 'derni') || str_contains($w, 'last') ? 'last' : 'this')];
        }
        return null;
    }

    /** The answer to a figure said: recorded for its week. */
    public function said(int $value, string $when, ?int $now = null): string
    {
        $now ??= time();
        $last = $when === 'last' || ($when === '' && (int)date('N', $now) === 1); // said on a Monday without a week: last week's
        $week = date('o-\WW', $last ? $now - 7 * 86400 : $now);
        $this->record('linkedin_impressions', $week, $value, 'said');
        return I18n::t($this->app, 'Noted: {n} LinkedIn impressions for week {week}.', ['n' => number_format($value, 0, ',', ' '), 'week' => (int)substr($week, -2)]);
    }

    // ---------- read aloud ----------

    /** « les chiffres de visibilité », « où en est la visibilité ? » */
    public static function isAsk(string $text): bool
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", mb_strtolower(trim($text)))));
        return (bool)preg_match("/^(?:talia[\\s,]*)?(?:les |mes )?(?:chiffres de (?:la )?visibilité|chiffres de visibilite|où en est (?:la |ma )?visibilité|ou en est (?:la |ma )?visibilite|visibility figures|how is (?:my |the )?visibility(?: doing)?)$/u", $t);
    }

    public function text(bool $previous = false, ?int $now = null): string
    {
        $now ??= time();
        $ym = date('Y-m', $now);
        $targets = $this->targets();
        $words = ['site_visitors' => 'unique visitors on the site', 'site_pageviews' => 'pages viewed on the site', 'linkedin_impressions' => 'LinkedIn impressions', 'github_stars' => 'GitHub stars'];
        $parts = [];
        foreach ($words as $metric => $word) {
            $v = $this->month($metric, $ym);
            if ($v === null && !isset($targets[$metric])) continue;
            $part = $v === null ? I18n::t($this->app, 'no figure yet for {what}', ['what' => I18n::t($this->app, $word)])
                : number_format($v, 0, ',', ' ') . ' ' . I18n::t($this->app, $word);
            if (isset($targets[$metric])) $part .= ' ' . I18n::t($this->app, '(target {n})', ['n' => number_format($targets[$metric], 0, ',', ' ')]);
            if ($previous && ($p = $this->month($metric, date('Y-m', strtotime('first day of last month', $now)))) !== null) $part .= ', ' . I18n::t($this->app, 'last month {n}', ['n' => number_format($p, 0, ',', ' ')]);
            $parts[] = $part;
        }
        if (!$parts) return I18n::t($this->app, 'No visibility figure yet: connect the site\'s statistics or set targets in Settings → Connected accounts → Business figures, and say « impressions LinkedIn : … » each week.');
        $out = I18n::t($this->app, 'This month: {list}.', ['list' => implode(', ', $parts)]);
        $top = json_decode((string)$this->app->store->get('visibility.top', '[]'), true) ?: [];
        if ($previous && $top) $out .= ' ' . I18n::t($this->app, 'Most read: {list}.', ['list' => implode(', ', array_map(fn($t) => "{$t['path']} ({$t['pageviews']})", $top))]);
        return $out;
    }

    // ---------- fetched (the worker, once a day) ----------

    public function tick(?int $now = null): int
    {
        $now ??= time();
        $n = 0;
        $day = date('Y-m-d', $now);
        if ($this->app->store->get('visibility.day') !== $day) {
            $this->app->store->set('visibility.day', $day);
            try { $n += $this->fetchSite($now); } catch (\Throwable $e) { Log::info('visibility: site statistics: ' . $e->getMessage()); }
            try { $n += $this->fetchStars($now); } catch (\Throwable $e) { Log::info('visibility: GitHub stars: ' . $e->getMessage()); }
        }
        $this->askLinkedIn($now);
        return $n;
    }

    /** The site's own figures (GET <site>/_stats, a read-only token): this month's visitors and pageviews. */
    public function fetchSite(int $now): int
    {
        $c = $this->app->cfg;
        if ($c->siteStatsUrl === '' || $c->siteStatsKey === '') return 0;
        if (!preg_match('#^(https://[A-Za-z0-9.-]+|http://(127\.0\.0\.1|localhost))(:\d{1,5})?(/[A-Za-z0-9._~/-]*)?$#', $c->siteStatsUrl)) throw new \RuntimeException('the statistics address must be https (or http on this machine)');
        [$code, $body] = Http::request('GET', $c->siteStatsUrl, ['Authorization: Bearer ' . $c->siteStatsKey, 'Accept: application/json'], null, 20);
        if ($code !== 200) throw new \RuntimeException('the statistics answered ' . $code);
        $d = json_decode($body, true);
        if (!is_array($d) || !preg_match('/^\d{4}-\d\d$/', (string)($d['month'] ?? ''))) throw new \RuntimeException('unexpected answer');
        $n = 0;
        foreach (['visitors' => 'site_visitors', 'pageviews' => 'site_pageviews'] as $k => $metric) {
            if (is_int($d[$k] ?? null)) { $this->record($metric, (string)$d['month'], max(0, $d[$k]), 'site'); $n++; }
        }
        $top = array_slice(array_values(array_filter((array)($d['top'] ?? []), 'is_array')), 0, 5);
        $this->app->store->set('visibility.top', json_encode(array_map(fn($t) => ['path' => mb_substr(preg_replace('/[^\x20-\x7e]/', '', (string)($t['path'] ?? '')), 0, 120), 'pageviews' => (int)($t['pageviews'] ?? 0)], $top)));
        return $n;
    }

    /** The stars of the public repositories named (owner/repo, comma-separated), summed. */
    public function fetchStars(int $now): int
    {
        $repos = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', $this->app->cfg->visibilityGithub)), fn($r) => preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $r) === 1 && !preg_match('#(^|/)\.\.?(/|$)#', $r)));
        if (!$repos) return 0;
        $total = 0;
        foreach (array_slice($repos, 0, 20) as $repo) {
            [$code, $body] = Http::request('GET', rtrim($this->app->cfg->visibilityGithubApi, '/') . '/repos/' . $repo, ['Accept: application/vnd.github+json', 'User-Agent: talixio-assistant'], null, 20);
            if ($code !== 200) throw new \RuntimeException("$repo answered " . $code);
            $total += max(0, (int)(json_decode($body, true)['stargazers_count'] ?? 0));
        }
        $this->record('github_stars', date('Y-m', $now), $total, 'github');
        return 1;
    }

    /** Monday from 09:00, once a week: when a LinkedIn target is set and last week's figure was not said. */
    private function askLinkedIn(int $now): void
    {
        if (!isset($this->targets()['linkedin_impressions']) || (int)date('N', $now) !== 1 || (int)date('G', $now) < 9) return;
        $last = date('o-\WW', $now - 7 * 86400);
        if ($this->app->store->get('visibility.asked') === $last) return;
        $this->app->store->set('visibility.asked', $last);
        if ($this->db()->q("SELECT 1 FROM visibility_figures WHERE metric = 'linkedin_impressions' AND period = ?", [$last])->fetchColumn()) return;
        try {
            $this->app->notifier()->notify(I18n::t($this->app, 'LinkedIn: last week\'s impressions?'),
                I18n::t($this->app, 'Say or write « impressions LinkedIn : … » with the figure LinkedIn shows for last week; it counts towards this month\'s target.'), type: 'reminder');
        } catch (\Throwable $e) { Log::info('visibility: notice failed: ' . $e->getMessage()); }
    }
}
