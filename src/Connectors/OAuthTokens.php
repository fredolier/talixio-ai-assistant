<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The sign-in to an outside account (Google, Microsoft, Spotify): the one-time state that guards the way back, and the
 * tokens it gives, kept in a file of their own and renewed when they expire. What differs from one service to another (its
 * addresses, what it wants with each request, its messages) stays in the service's class.
 */
final class OAuthTokens
{
    private const STATE_TTL = 900;

    /** $service names the state kept in the database, $file is where the tokens are, $ttl how long an access lasts when the service does not say. */
    public function __construct(private Store $store, private string $service, private string $file, private int $ttl = 3000) {}

    /** The tokens kept, [] when not connected. */
    public function all(): array { return JsonFile::read($this->file); } // opened when sealed (audit S22)
    public function connected(): bool { return ($this->all()['refresh_token'] ?? '') !== ''; }

    public function save(array $t): void
    {
        JsonFile::write($this->file, $t, 0600, 0, true); // sealed (audit S22), whole or not at all: a half-written token file would sign you out (audit Q12)
    }

    /** Start of a sign-in: the state to send along. $more is given back by accept(). */
    public function begin(string $redirect, array $more = []): string
    {
        $state = bin2hex(random_bytes(16));
        $this->store->set($this->service . '_state', json_encode(['state' => $state, 'ts' => time(), 'redirect' => $redirect] + $more));
        return $state;
    }

    /** The way back: what begin() kept, once. A wrong or old state throws. */
    public function accept(string $state): array
    {
        $saved = json_decode((string)$this->store->get($this->service . '_state'), true);
        // a wrong state changes nothing: anyone can call this address, and must not cancel a sign-in in progress (audit, lot 6)
        if (!is_array($saved) || !hash_equals((string)$saved['state'], $state) || $saved['ts'] < time() - self::STATE_TTL) throw new \InvalidArgumentException('This sign-in link expired. Press "Connect" again.');
        $this->store->set($this->service . '_state', '');
        return $saved;
    }

    /** Keep what the service answered to the sign-in. $more: what to remember of the account. */
    public function keep(array $answer, array $more = []): void
    {
        $this->save(['refresh_token' => $answer['refresh_token'], 'access_token' => $answer['access_token'] ?? '', 'expires' => $this->expires($answer)] + $more + ['connected' => time()]);
    }

    /** An access that works now. $renew asks the service for a new one, from the lasting token, when the last has expired. */
    public function access(callable $renew): string
    {
        $t = $this->all();
        if (($t['access_token'] ?? '') !== '' && ($t['expires'] ?? 0) > time()) return $t['access_token'];
        $n = $renew($t['refresh_token']);
        $t['access_token'] = $n['access_token'];
        $t['expires'] = $this->expires($n);
        if (!empty($n['refresh_token'])) $t['refresh_token'] = $n['refresh_token']; // Microsoft and Spotify may roll it
        $this->save($t);
        return $t['access_token'];
    }

    public function forget(): void
    {
        if (!JsonFile::forget($this->file)) throw new \RuntimeException('The account could not be disconnected: its keys could not be removed from the server.');
    }

    /** What an id_token says of the account, [] without one. It came straight from the service over https: read, not verified. */
    public static function claims(array $answer): array
    {
        $p = explode('.', (string)($answer['id_token'] ?? ''));
        return count($p) === 3 ? (json_decode((string)base64_decode(strtr($p[1], '-_', '+/')), true) ?: []) : [];
    }

    private function expires(array $answer): int { return time() + (int)($answer['expires_in'] ?? $this->ttl) - 60; } // a minute early
}
