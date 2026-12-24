<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.249.0: the browsers that answered an emailed code and are not asked again for a while. Each holds a random token in its
 * own cookie, kept here as a hash. One is forgotten with the device it belongs to, and all of them when the password or the
 * address the codes go to changes ($for, see Auth::mailStepFor()).
 */
final class KnownBrowsers
{
    private Store $store;

    public function __construct(private App $app, private Auth $auth)
    {
        $this->store = $app->store;
        $this->store->q("CREATE TABLE IF NOT EXISTS known_browsers(hash TEXT PRIMARY KEY, good_for TEXT NOT NULL, dev TEXT NOT NULL DEFAULT '', expires INTEGER NOT NULL)");
    }

    /** Did this browser give an emailed code lately? Never when an authenticator app is asked for: that code is asked every time. */
    public function known(): bool
    {
        $token = $this->token(); $email = $this->auth->signinEmail();
        return $token !== '' && $email !== '' && !$this->auth->totpEnabled() && $this->app->cfg->signinTrustDays > 0
            && $this->store->q('SELECT 1 FROM known_browsers WHERE hash = ? AND good_for = ? AND expires >= ?', [self::hash($token), $this->auth->mailStepFor($email), time()])->fetchColumn() !== false;
    }

    /** This browser just proved it reads the person's mail: not asked again for the days set. $dev: its device ('' = not signed in yet). */
    public function remember(string $dev): void
    {
        $email = $this->auth->signinEmail(); $days = $this->app->cfg->signinTrustDays;
        if ($email === '' || $this->auth->totpEnabled() || $days === 0) return;
        $for = $this->auth->mailStepFor($email); $until = time() + $days * 86400; $token = bin2hex(random_bytes(32));
        $this->store->q('DELETE FROM known_browsers WHERE expires < ? OR good_for != ?', [time(), $for]);
        $this->store->q('INSERT INTO known_browsers(hash, good_for, dev, expires) VALUES(?,?,?,?)', [self::hash($token), $for, $dev, $until]);
        setcookie(self::cookie(), $token, ['expires' => $until, 'path' => Config::basePath() . '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => Auth::secureCookies($this->app->cfg->publicUrl)]);
    }

    /** Signed in again: this browser is now $dev in the list of devices. */
    public function moved(string $dev): void { $this->store->q('UPDATE known_browsers SET dev = ? WHERE hash = ?', [$dev, self::hash($this->token())]); }

    public function forget(string $dev): void { $this->store->q('DELETE FROM known_browsers WHERE dev = ?', [$dev]); }

    public function forgetOthers(string $dev): void { $this->store->q('DELETE FROM known_browsers WHERE dev != ?', [$dev]); }

    private function token(): string { return is_string($_COOKIE[self::cookie()] ?? null) ? $_COOKIE[self::cookie()] : ''; }

    private static function cookie(): string { return Web::cookie('talixio_known'); }

    private static function hash(string $token): string { return hash('sha256', $token); }
}
