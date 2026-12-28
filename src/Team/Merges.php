<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Agents that merge their own pull requests (1.286.0, agent-network 0.85.0, docs/design/agent-rules.md): one rule for each
 * repository, off until the person turns it on, and what was merged or refused. The team checks and merges, never a model and
 * never this assistant: it keeps the rule, reads the checks at the forge, and tells the board what came of it.
 */
final class Merges
{
    /** Why the team lets nobody turn it on, and how it is said. 'closed' and 'new' take no session: they are not listed. */
    private const LOCKED = ['client' => 'A client\'s repository', 'europe' => 'Kept for European models', 'fleet' => 'It installs itself after a merge', 'settings' => 'My agent team'];
    private const UNLISTED = ['closed', 'new'];
    private const LOG = 'agents.merges', LOG_CAP = 50, SHOWN = 5;
    /** The addresses the team gave last: what a session says is compared with them, without asking the forges again. */
    private const KNOWN = 'agents.merge_known';

    public function __construct(private App $app) {}

    /** @return list<array{address:string, name:string, forge:string, on:bool, locked:string}> locked: who holds it, '' when it can be changed */
    public function repositories(): array
    {
        $out = []; $all = $this->app->codeRepositories()->all()['repositories'];
        $this->app->store->set(self::KNOWN, (string)json_encode(array_column($all, 'address'), JSON_UNESCAPED_SLASHES));
        foreach ($all as $r) {
            if ($r['merge'] === null) throw new \RuntimeException(I18n::t($this->app, 'Update my agent team first: from version 0.85.0, it can merge what its agents finished.'));
            if (in_array($r['merge_locked'], self::UNLISTED, true)) continue;
            $out[] = ['address' => $r['address'], 'name' => $r['path'], 'forge' => (string)preg_replace('#^https://([^/]+)/.*$#D', '$1', $r['address']), 'on' => $r['merge'],
                'locked' => $r['merge_locked'] === '' ? '' : (self::LOCKED[$r['merge_locked']] ?? self::LOCKED['settings'])];
        }
        return $out;
    }

    /** @return string what the team warns of: an open session that could not be told */
    public function set(string $address, bool $on): string
    {
        if ($on) HouseRules::refuse('approvals');
        return $this->app->codeRepositories()->setMerge($address, $on);
    }

    /** An organisation that wants every action asked: what was allowed before its rule is turned off at the team. Run by the worker. */
    public function enforce(): void
    {
        if (!HouseRules::on('approvals') || !$this->app->team()->configured()) return;
        foreach ($this->app->codeRepositories()->all()['repositories'] as $r) {
            if (!$r['merge']) continue;
            try { if (($warning = $this->set($r['address'], false)) !== '') Log::info("merges: {$r['path']}: $warning"); } catch (\RuntimeException $e) { Log::info("merges: {$r['path']} stays on: " . $e->getMessage()); } // the others are still turned off
        }
    }

    /**
     * What a session says of a merge, kept for the page; the person is told when one was made. Any session can say it: an address
     * outside the team's repositories is left out, and the notice then says that it is only what the agent says. $label: its name.
     */
    public function said(string $type, array $merge, string $label): void
    {
        $text = fn(string $k, int $max) => is_string($merge[$k] ?? null) ? AgentNetwork::clean($merge[$k], $max) : '';
        $done = $type === 'merged'; $url = $this->known($text('url', 500)); $commit = $text('commit', 64);
        $one = ['ts' => time(), 'done' => $done, 'session' => AgentNetwork::clean($label, 100), 'url' => $url, 'commit' => preg_match('/^[0-9a-f]{7,64}$/D', $commit) ? $commit : '', 'branch' => $text('branch', 100), 'reason' => $text('reason', 300)];
        $log = $this->log($done);
        $others = array_values(array_filter($log, fn($l) => array_diff_key($l, ['ts' => 1]) !== array_diff_key($one, ['ts' => 1]))); // said again: once in the list, at its new date
        $this->app->store->set(self::LOG . ($done ? '' : '.refused'), (string)json_encode(array_slice([$one, ...$others], 0, self::LOG_CAP), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        if (!$done || count($others) < count($log) || $this->app->agentHub()->notifyMode() === 'off') return;
        $vars = ['session' => $one['session'], 'branch' => $one['branch'], 'url' => $url];
        $this->app->notifier()->notify(I18n::t($this->app, $url !== '' ? 'An agent merged its work' : 'An agent says it merged its work'),
            I18n::t($this->app, $url !== '' ? '{session}, into {branch}. To take it back, open its pull request: {url}' : '{session}, into {branch}. Its address is not one of your agent team\'s repositories: check it there.', $vars), type: 'news', url: '#rules');
    }

    /** The last merges and the last refusals, the newest first: kept apart, so that many refusals never push a merge out. */
    public function last(): array
    {
        $all = [...array_slice($this->log(true), 0, self::SHOWN), ...array_slice($this->log(false), 0, self::SHOWN)];
        usort($all, fn($a, $b) => $b['ts'] <=> $a['ts']);
        return $all;
    }

    private function log(bool $done): array { return json_decode((string)$this->app->store->get(self::LOG . ($done ? '' : '.refused')), true) ?: []; }

    /** The address, when it is a page of a repository the team reaches; else ''. */
    public function known(string $url): string
    {
        foreach (json_decode((string)$this->app->store->get(self::KNOWN), true) ?: [] as $address) if (self::page($url, (string)$address)) return $url;
        return '';
    }

    /** Is it the address of a page of this repository? */
    public static function page(string $url, string $repository): bool
    {
        return preg_match('#^https://[A-Za-z0-9.-]+(?::\d{1,5})?(?:/[A-Za-z0-9_-][\w.-]*)+$#D', $url) && str_starts_with($url, preg_replace('/\.git$/D', '', $repository) . '/');
    }
}
