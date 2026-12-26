<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The repositories my agent team may open Claude Code sessions on (1.273.0, agent-network 0.75.0, decision 97): every one its git
 * tokens reach, on GitHub and GitLab, opened, closed or marked as a client's from Pilotage → Agents or by a sentence. The
 * master keeps the choice and its rules; no address and no token is typed here.
 */
final class CodeRepositories
{
    public const STATES = ['open', 'closed', 'client'];
    /** As the master says them: 'listed' takes sessions that end with their task only, 'new' is what nobody decided anything about. */
    private const SHOWN = ['open', 'closed', 'client', 'europe', 'listed', 'new'];
    private const ADDRESS = '#^https://[A-Za-z0-9.-]+(?::[0-9]{1,5})?(?:/[A-Za-z0-9._-]+)+$#D';
    /** The master asks each forge before it answers. */
    private const WAIT = 120;
    private const PATH = '/api/sessions/repositories';

    public function __construct(private App $app) {}

    /**
     * @return array{repositories:list<array{name:string, path:string, address:string, forge:string, state:string, via:string, locked:bool, active:string, merge:?bool, merge_locked:string}>, silent:list<array{forge:string, reason:string}>}
     */
    public function all(): array
    {
        $said = $this->call('GET');
        $list = [];
        foreach ((array)($said['repositories'] ?? []) as $r) {
            $address = is_array($r) ? (string)($r['address'] ?? '') : '';
            if (!preg_match(self::ADDRESS, $address) || !preg_match(AgentNetwork::PROJECT, (string)($r['name'] ?? ''))) continue;
            $state = (string)($r['state'] ?? '');
            $list[] = ['name' => (string)$r['name'], 'path' => (string)preg_replace('/\.git$/D', '', trim((string)parse_url($address, PHP_URL_PATH), '/')), 'address' => $address,
                'forge' => (string)parse_url($address, PHP_URL_HOST), 'state' => in_array($state, self::SHOWN, true) ? $state : 'closed', 'via' => AgentNetwork::clean($r['via'] ?? '', 60),
                'locked' => !empty($r['locked']), 'active' => AgentNetwork::clean($r['active'] ?? '', 30),
                'merge' => isset($r['merge']) ? $r['merge'] === true : null, 'merge_locked' => AgentNetwork::clean($r['merge_locked'] ?? '', 30)]; // null: a master before 0.85.0
        }
        $silent = array_map(fn($s) => ['forge' => AgentNetwork::clean($s['forge'] ?? '', 100), 'reason' => AgentNetwork::clean($s['reason'] ?? '', 300)], array_values(array_filter((array)($said['silent'] ?? []), 'is_array')));
        return ['repositories' => $list, 'silent' => $silent];
    }

    /** Opens the repository at this address, closes it, or marks it as a client's. */
    public function set(string $address, string $state): array
    {
        if (!in_array($state, self::STATES, true)) throw new \InvalidArgumentException('state: ' . implode(', ', self::STATES));
        $this->address($address);
        $r = $this->call('POST', ['address' => $address, 'state' => $state]);
        return ['name' => AgentNetwork::clean($r['name'] ?? '', 60), 'address' => $address, 'state' => $state, 'warning' => self::warning($r)];
    }

    /** May the sessions on this repository merge their own pull request? The team refuses it on some (1.286.0, agent-network 0.85.0). @return string what the team warns of */
    public function setMerge(string $address, bool $on): string
    {
        $this->address($address);
        return self::warning($this->call('POST', ['address' => $address, 'merge' => $on]));
    }

    /** The choice is kept, but an open session could not be told: said as the team says it. */
    private static function warning(array $said): string { return AgentNetwork::clean($said['warning'] ?? '', 300); }

    private function address(string $said): void
    {
        if (!preg_match(self::ADDRESS, $said)) throw new \InvalidArgumentException($this->t('« {name} » is not the address of a repository.', ['name' => mb_substr($said, 0, 100)]));
    }

    /** The one repository these words name (« anki », « talixio/site »); an InvalidArgumentException says why there is none. */
    public function named(string $said): array
    {
        $all = $this->all()['repositories'];
        $words = trim($said, " /");
        $exact = array_values(array_filter($all, fn($r) => array_filter([$r['path'], $r['address'], "{$r['forge']}/{$r['path']}", self::full($r)], fn($way) => strcasecmp($way, $words) === 0)));
        $names = CodeSessions::closest($said, array_column($all, 'name'));
        $fits = $exact ?: array_values(array_filter($all, fn($r) => in_array($r['name'], $names, true)));
        if (count($fits) === 1) return $fits[0];
        throw new \InvalidArgumentException($fits
            ? $this->t('Several repositories match « {name} »: {list}. Say which.', ['name' => $said, 'list' => implode(', ', array_slice(array_map(self::full(...), $fits), 0, 6))])
            : $this->t('My agent team reaches no repository « {name} ».', ['name' => $said]));
    }

    /** A repository as it is told to a person: two forges may hold the same path. */
    public static function full(array $r): string { return "{$r['path']} ({$r['forge']})"; }

    private function call(string $method, ?array $body = null): array
    {
        try { return $this->app->team()->call($method, self::PATH, $body, self::WAIT); }
        catch (\RuntimeException $e) {
            // a master before 0.75.0 has no such route
            if ($e->getCode() === 404 || $e->getCode() === 405) throw new \RuntimeException($this->t('Update my agent team first: its version 0.75.0 lets you choose the repositories from here.'));
            throw $e;
        }
    }

    private function t(string $text, array $vars = []): string { return I18n::t($this->app, $text, $vars); }
}
