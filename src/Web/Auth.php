<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Signing in to the web app: hashed password, limits on failed attempts (per address, no sleeping
 * request holding a server worker), and optional two-step sign-in with an authenticator app (TOTP).
 */
final class Auth
{
    public const MAX_FAILS = 5;         // per address within WINDOW
    public const WINDOW = 900;
    public const MAX_FAILS_DAY = 20;    // per address within a day
    public const MAX_SHARES_HOUR = 10;  // unauthenticated share-target posts per address
    public const MAX_FAILS_ALL = 60;    // from all addresses together within an hour (many addresses, or forged ones)

    public function __construct(private App $app)
    {
        $app->store->db->exec('CREATE TABLE IF NOT EXISTS throttle(k TEXT NOT NULL, ts INTEGER NOT NULL);
            CREATE INDEX IF NOT EXISTS throttle_k ON throttle(k, ts);');
    }

    /**
     * The visitor's address. Behind trusted reverse proxies (TALIXIO_TRUSTED_PROXIES; by default only one on this
     * machine), X-Forwarded-For is read from the right: each trusted proxy's entry names who it got the request from,
     * so the first address that is not one of ours is the visitor (1.68.3: front proxy → Caddy → the app gave the front
     * proxy, and one lockout for everyone). Entries left of it can be forged by the client; anyone else's header is ignored.
     */
    public static function clientIp(): string
    {
        $ip = self::walk()[0];
        return $ip !== '' ? $ip : 'unknown';
    }

    /** 1.69.5: the trusted proxies this request came through, nearest first (REMOTE_ADDR, then each X-Forwarded-For
     *  hop clientIp() walked past), without the address it settled on. Empty when no forwarded header was believed. */
    public static function proxyHops(): array { return self::walk()[1]; }

    /** [the address settled on, the trusted hops walked past to reach it] */
    private static function walk(): array
    {
        $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $fwd = trim((string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        $ip = $remote; $hops = [];
        if ($fwd !== '' && self::trustedProxy($remote)) {
            $hops[] = $remote;
            foreach (array_reverse(array_map('trim', explode(',', $fwd))) as $hop) {
                if (!filter_var($hop, FILTER_VALIDATE_IP)) break; // a broken entry: the last proxy we trust is all we know
                $ip = $hop;
                if (!self::trustedProxy($hop)) break;
                $hops[] = $hop;
            }
            if (end($hops) === $ip) array_pop($hops); // settled on a trusted hop (the list ran out): it is the visitor
        }
        return [$ip, $hops];
    }

    /** Is this the address of a proxy whose X-Forwarded-* headers we believe? "loopback", "private" or addresses/CIDR, comma-separated. */
    public static function trustedProxy(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) return false;
        $list = trim((string)getenv('TALIXIO_TRUSTED_PROXIES')) ?: 'loopback';
        foreach (preg_split('/[\s,]+/', strtolower($list), -1, PREG_SPLIT_NO_EMPTY) as $p) {
            if ($p === 'loopback' ? str_starts_with($ip, '127.') || $ip === '::1'
                : ($p === 'private' ? !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) : AdminWeb::ipAllowed($ip, [$p]))) return true;
        }
        return false;
    }

    /** The host the visitor asked for: X-Forwarded-Host only from a trusted proxy. */
    public static function host(): string
    {
        $fwd = self::trustedProxy((string)($_SERVER['REMOTE_ADDR'] ?? '')) ? (string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? '') : '';
        return (string)preg_replace('/[^A-Za-z0-9.:\[\]-]/', '', trim(explode(',', $fwd ?: (string)($_SERVER['HTTP_HOST'] ?? ''))[0]));
    }

    /** The page's origin (scheme, host, port) as the visitor asked for it; '' when the host is not a plain name. */
    public static function origin(): string
    {
        $host = self::host();
        return $host !== '' && preg_match('/^[A-Za-z0-9.-]+(:\d{1,5})?$|^\[[0-9A-Fa-f:.]+\](:\d{1,5})?$/', $host) ? (self::https() ? 'https' : 'http') . '://' . $host : '';
    }

    /** Was the request made over HTTPS (X-Forwarded-Proto only from a trusted proxy)? */
    public static function https(): bool
    {
        return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
            || self::trustedProxy((string)($_SERVER['REMOTE_ADDR'] ?? '')) && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }

    /** Cookies only travel over https when the request came that way, or the app's public address is https (a proxy that forgot X-Forwarded-Proto). */
    public static function secureCookies(string $publicUrl): bool { return self::https() || str_starts_with($publicUrl, 'https://'); }

    // --- password ---
    public function hasPassword(): bool { return $this->hash() !== '' || $this->app->cfg->webPassword !== ''; }

    private function hash(): string { return (string)(Settings::load($this->app->cfg->dataDir)['TALIXIO_WEB_PASSWORD_HASH'] ?? ''); }

    /** Checks the password. A password still stored in plain text is replaced by its hash on the first success. */
    public function checkPassword(string $password): bool
    {
        $hash = $this->hash();
        if ($hash !== '') return password_verify($password, $hash);
        $plain = $this->app->cfg->webPassword;
        if ($plain === '' || !hash_equals($plain, $password)) return false;
        Settings::setPassword($this->app->cfg->dataDir, $password);
        return true;
    }

    /** Changes with the password and the two-step secret (1.67.4): sessions opened before either changed stop working. */
    /** 1.108.0: the password's own generation (not the authenticator's): passkeys are made under it, and a password change
     *  drops them. Turning the authenticator code on or off keeps them. */
    public function passwordGeneration(): string { return substr(hash('sha256', 'passkeys|' . $this->hash() . '|' . $this->app->cfg->webPassword . $this->epoch()), 0, 16); }

    /** Changed when a phone is lost (Settings::lostPhone, 1.249.0); nothing for who never lost one, whose generations stay as they were. */
    private function epoch(): string
    {
        $e = (string)(Settings::load($this->app->cfg->dataDir)['TALIXIO_SIGNIN_EPOCH'] ?? '');
        return $e !== '' ? "|epoch:$e" : '';
    }

    /** What boot leaves for the worker to say: a reset asked from the admin page ("password" or "totp"). */
    private const RESET = 'signin_reset';

    /** After a reset asked by the administrator: the devices are signed out, and the worker tells the person. */
    public function afterReset(string $what): void
    {
        $this->signOutAll($what === 'totp');
        $this->app->store->set(self::RESET, $what);
    }

    /** Every device off the list; with a phone lost, no notification shows on it any more either (turned on again on each device). */
    public function signOutAll(bool $phoneLost): void
    {
        (new Devices($this->app->store))->revokeOthers('');
        if ($phoneLost) $this->app->store->q('DELETE FROM push_subs');
    }

    /** Says once, in the inbox and by the security channels, that the administrator changed how one signs in: it may not be what the person asked. */
    public function tellReset(): void
    {
        $what = (string)$this->app->store->get(self::RESET);
        if ($what === '') return;
        $this->app->store->set(self::RESET, '');
        $this->app->notifier()->notify(I18n::t($this->app, $what === 'password' ? 'Your password was reset' : 'Two-step sign-in was turned off'),
            I18n::t($this->app, 'Your administrator did this from the server\'s admin page, and every device was signed out. If you did not ask for it, tell them.'), type: 'security');
    }

    public function generation(): string
    {
        $mail = $this->signinEmail(); // 1.249.0: sessions opened before the emailed code was asked for, or with another address, sign in again
        return substr(hash('sha256', $this->hash() . '|' . $this->app->cfg->webPassword . '|' . $this->totpSecret() . ($mail !== '' ? "|mail:$mail" : '') . $this->epoch()), 0, 16);
    }

    /** Does signing in with the password ask for something more: the authenticator app's code, or one sent by email? */
    public function twoSteps(): bool { return $this->totpEnabled() || $this->signinEmail() !== ''; }

    // --- a code by email (1.249.0) ---
    /** The address the sign-in codes go to: the server's when it set one, else the person's; '' = no code by email. */
    public function signinEmail(): string { return $this->app->cfg->signinEmail ?: (string)(Settings::load($this->app->cfg->dataDir)['TALIXIO_SIGNIN_EMAIL'] ?? ''); }

    public function signinEmailLocked(): bool { return $this->app->cfg->signinEmail !== ''; }

    /** What a code sent to $email, and a browser that gave it, are good for: this password and this address. */
    public function mailStepFor(string $email): string { return hash('sha256', $this->passwordGeneration() . '|' . strtolower($email)); }

    // --- failed attempts ---
    public function hit(string $key): void { $this->app->store->q('INSERT INTO throttle(k, ts) VALUES(?,?)', [$key, time()]); }

    public function count(string $key, int $seconds): int
    {
        return (int)$this->app->store->q('SELECT COUNT(*) FROM throttle WHERE k = ? AND ts > ?', [$key, time() - $seconds])->fetchColumn();
    }

    public function clear(string $key): void { $this->app->store->q('DELETE FROM throttle WHERE k = ?', [$key]); }

    /**
     * Seconds to wait before this address may try again (0 = allowed). $everyone: also the pause for all addresses
     * (too many failures from many addresses); without it, only this address's own limits (audit S13).
     */
    public function lockedFor(string $ip, bool $everyone = true): int
    {
        $this->app->store->q('DELETE FROM throttle WHERE ts < ?', [time() - 86400]);
        $rules = [["login:$ip", self::WINDOW, self::MAX_FAILS], ["login:$ip", 86400, self::MAX_FAILS_DAY]];
        if ($everyone) $rules[] = ['login:*', 3600, self::MAX_FAILS_ALL];
        foreach ($rules as [$key, $window, $max]) {
            if ($this->count($key, $window) >= $max) {
                $oldest = (int)$this->app->store->q('SELECT ts FROM throttle WHERE k = ? AND ts > ? ORDER BY ts LIMIT 1 OFFSET ?',
                    [$key, time() - $window, $this->count($key, $window) - $max])->fetchColumn();
                return max(1, $oldest + $window - time());
            }
        }
        return 0;
    }

    /** An address the person signed in from, kept 30 days: during a pause for everyone, it may still sign in (audit S13). */
    public function rememberGood(string $ip): void
    {
        $known = array_filter(json_decode($this->app->store->get('login_good', ''), true) ?: [], fn($ts) => $ts > time() - 30 * 86400);
        $known[hash('sha256', $ip)] = time();
        arsort($known);
        $this->app->store->set('login_good', json_encode(array_slice($known, 0, 20, true)));
    }

    public function knownGood(string $ip): bool
    {
        $ts = (json_decode($this->app->store->get('login_good', ''), true) ?: [])[hash('sha256', $ip)] ?? 0;
        return $ts > time() - 30 * 86400;
    }

    /** A form sent from another site, or from a neighbouring one, by what the browser says of it (the plain pages, without the app's header). */
    public static function fromOtherSite(): bool
    {
        return !in_array(strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')), ['', 'same-origin', 'none'], true);
    }

    /** Record a failed sign-in; tells the user once when an address gets locked out. */
    public function failed(string $ip): void
    {
        $this->hit("login:$ip");
        $this->hit('login:*');
        if ($this->count('login:*', 3600) === self::MAX_FAILS_ALL) Log::warn('web: sign-in paused for everyone after ' . self::MAX_FAILS_ALL . ' failed attempts within an hour');
        if ($this->count("login:$ip", self::WINDOW) === self::MAX_FAILS) {
            Log::warn("web: sign-in locked for $ip after " . self::MAX_FAILS . ' failed attempts');
            try { $this->app->notifier()->notify('Failed sign-ins', "Someone failed to sign in to {$this->app->cfg->name} " . self::MAX_FAILS . " times from $ip. That address is blocked for a while. If it wasn't you, consider turning on two-step sign-in.", type: 'security'); }
            catch (\Throwable $e) { Log::warn("notify: {$e->getMessage()}"); }
        }
    }

    // --- two-step sign-in (TOTP, RFC 6238: 30 s, 6 digits, SHA-1, as in every authenticator app) ---
    public function totpSecret(): string { return (string)(Settings::load($this->app->cfg->dataDir)['TALIXIO_TOTP_SECRET'] ?? ''); }
    public function totpEnabled(): bool { return $this->totpSecret() !== ''; }

    public static function newSecret(): string { return self::base32(random_bytes(20)); }

    public function otpauthUri(string $secret): string
    {
        $label = rawurlencode($this->app->cfg->name) . ':' . rawurlencode(parse_url((string)($_SERVER['HTTP_HOST'] ?? 'web'), PHP_URL_HOST) ?: 'web');
        return "otpauth://totp/$label?secret=$secret&issuer=" . rawurlencode($this->app->cfg->name) . '&period=30&digits=6&algorithm=SHA1';
    }

    /** Checks a code for this secret (one step of clock drift either way). Each code works only once. */
    public function checkCode(string $secret, string $code, bool $remember = true): bool
    {
        $code = preg_replace('/\s+/', '', $code);
        if (!preg_match('/^\d{6}$/', $code) || $secret === '') return false;
        $now = intdiv(time(), 30);
        $last = (int)$this->app->store->get('totp_last_step', '0');
        foreach ([0, -1, 1] as $d) {
            $step = $now + $d;
            if ($step <= $last || !hash_equals(self::totp($secret, $step), $code)) continue;
            if ($remember) $this->app->store->set('totp_last_step', (string)$step);
            return true;
        }
        return false;
    }

    public static function totp(string $secret, int $step): string
    {
        $h = hash_hmac('sha1', pack('J', $step), self::base32Decode($secret), true);
        $o = ord($h[19]) & 0xf;
        $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
        return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function base32(string $bin): string
    {
        $abc = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $out = '';
        foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        foreach (str_split($bits, 5) as $chunk) $out .= $abc[bindec(str_pad($chunk, 5, '0'))];
        return $out;
    }

    public static function base32Decode(string $s): string
    {
        $abc = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $out = '';
        foreach (str_split(strtoupper(preg_replace('/[\s=]+/', '', $s))) as $c) {
            $i = strpos($abc, $c);
            if ($i !== false) $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
        }
        foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
        return $out;
    }
}
