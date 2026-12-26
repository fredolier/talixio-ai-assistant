<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The git tokens of my agent team, one per forge (1.277.0, agent-network 0.77.0, decision 99): typed by the person in a masked
 * field, passed at once to the master over its pinned connection, and kept there alone. Nothing here stores, logs or shows
 * one; the model has no tool for it. The master tries it at its forge first, and says whose it is.
 */
final class CodeTokens
{
    private const TOKEN = '/^[A-Za-z0-9_.-]{20,255}$/D';
    private const FORGE = '/^[A-Za-z0-9.-]{1,200}(?::[0-9]{1,5})?$/D';
    private const DAY = '/^\d{4}-\d\d-\d\d$/D';
    /** The master asks each forge before it answers. */
    private const WAIT = 120;
    private const PATH = '/api/sessions/tokens';

    public function __construct(private App $app) {}

    /** @return list<array{forge:string, project:string, who:string, until:string, scopes:string, fault:string, given:bool}> each token, and each forge without one */
    public function all(): array
    {
        return array_values(array_filter(array_map(self::row(...), (array)($this->call('GET', self::PATH)['tokens'] ?? []))));
    }

    /** Gives the token of a forge, in the place of the one it had. */
    public function give(string $forge, #[\SensitiveParameter] string $token): array
    {
        $forge = $this->forge($forge); $token = trim($token);
        if (!preg_match(self::TOKEN, $token)) throw new \InvalidArgumentException($this->t('This is not a git token: copy it whole, without a space.'));
        try { $row = self::row($this->call('POST', self::PATH, ['forge' => $forge, 'token' => $token])); }
        catch (\RuntimeException $e) { throw new \RuntimeException(str_replace($token, '…', $e->getMessage())); } // whatever answered may have repeated it
        if ($row === null) throw new \RuntimeException($this->t('My agent team did not say whether it kept the token.'));
        $this->tell($this->t('Git token changed'), $this->t('My agent team now uses a new token for {forge} (account {who}). If it was not you, remove it: Pilotage → Agents, « + Git repository ».', $row));
        return $row;
    }

    /** Forgets the token given from here: the one in the team's own settings, if any, serves again. */
    public function remove(string $forge): void
    {
        $forge = $this->forge($forge);
        $this->call('POST', self::PATH . '/remove', ['forge' => $forge]);
        $this->tell($this->t('Git token removed'), $this->t('My agent team no longer uses the token given from here for {forge}.', ['forge' => $forge]));
    }

    private function forge(string $forge): string
    {
        if (!preg_match(self::FORGE, $forge)) throw new \InvalidArgumentException($this->t('« {name} » is not the name of a forge.', ['name' => mb_substr($forge, 0, 100)]));
        return $forge;
    }

    private function tell(string $title, string $text): void
    {
        try { $this->app->notifier()->notify($title, $text, level: 'internal', type: 'security'); }
        catch (\Throwable $e) { Log::info('git token: notice failed: ' . $e->getMessage()); }
    }

    private static function row(mixed $r): ?array
    {
        if (!is_array($r) || !preg_match(self::FORGE, (string)($r['forge'] ?? ''))) return null;
        $until = (string)($r['until'] ?? '');
        return ['forge' => (string)$r['forge'], 'project' => AgentNetwork::clean($r['project'] ?? '', 60), 'who' => AgentNetwork::clean($r['who'] ?? '', 120), 'until' => preg_match(self::DAY, $until) ? $until : '',
            'scopes' => AgentNetwork::clean($r['scopes'] ?? '', 120), 'fault' => AgentNetwork::clean($r['fault'] ?? '', 300), 'given' => !empty($r['given'])];
    }

    private function call(string $method, string $path, #[\SensitiveParameter] ?array $body = null): array
    {
        try { return $this->app->team()->call($method, $path, $body, self::WAIT); }
        catch (\RuntimeException $e) {
            // a master before 0.77.0 has no such route
            if ($e->getCode() === 404 || $e->getCode() === 405) throw new \RuntimeException($this->t('Update my agent team first: its version 0.77.0 takes git tokens from here.'));
            throw $e;
        }
    }

    private function t(string $text, array $vars = []): string { return I18n::t($this->app, $text, $vars); }
}
