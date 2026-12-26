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
    private const LOCKED = ['client' => 'A client\'s repository', 'europe' => 'Kept for European models', 'settings' => 'My agent team'];
    private const UNLISTED = ['closed', 'new'];
    private const LOG = 'agents.merges', LOG_CAP = 50, SHOWN = 10;

    public function __construct(private App $app) {}

    /** @return list<array{address:string, name:string, forge:string, on:bool, locked:string}> locked: who holds it, '' when it can be changed */
    public function repositories(): array
    {
        $out = [];
        foreach ($this->app->codeRepositories()->all()['repositories'] as $r) {
            if ($r['merge'] === null) throw new \RuntimeException(I18n::t($this->app, 'Update my agent team first: from version 0.85.0, it can merge what its agents finished.'));
            if (in_array($r['merge_locked'], self::UNLISTED, true)) continue;
            $out[] = ['address' => $r['address'], 'name' => $r['path'], 'forge' => $r['forge'], 'on' => $r['merge'], 'locked' => $r['merge_locked'] === '' ? '' : (self::LOCKED[$r['merge_locked']] ?? self::LOCKED['settings'])];
        }
        return $out;
    }

    public function set(string $address, bool $on): void
    {
        if ($on) HouseRules::refuse('approvals');
        $this->app->codeRepositories()->setMerge($address, $on);
    }

    /** What a session says of a merge, kept for the page; the person is told when one was made. $label: the session's name. */
    public function said(string $type, array $merge, string $label): void
    {
        $url = (string)($merge['url'] ?? ''); $done = $type === 'merged';
        $one = ['ts' => time(), 'done' => $done, 'session' => AgentNetwork::clean($label, 100), 'url' => preg_match('#^https://[A-Za-z0-9.-]+(?::\d{1,5})?/[\w./-]+$#D', $url) ? $url : '',
            'commit' => preg_match('/^[0-9a-f]{7,64}$/D', (string)($merge['commit'] ?? '')) ? (string)$merge['commit'] : '', 'branch' => AgentNetwork::clean($merge['branch'] ?? '', 100), 'reason' => AgentNetwork::clean($merge['reason'] ?? '', 300)];
        $this->app->store->set(self::LOG, (string)json_encode(array_slice([$one, ...$this->log()], 0, self::LOG_CAP), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        if (!$done || $this->app->agentHub()->notifyMode() === 'off') return;
        $this->app->notifier()->notify(I18n::t($this->app, 'An agent merged its work'), I18n::t($this->app, '{session}, into {branch}. To take it back, open its pull request: {url}', ['session' => $one['session'], 'branch' => $one['branch'], 'url' => $one['url']]), type: 'agent', url: '#rules');
    }

    /** The last ones, the newest first. */
    public function last(): array { return array_slice($this->log(), 0, self::SHOWN); }

    private function log(): array { return json_decode((string)$this->app->store->get(self::LOG), true) ?: []; }
}
