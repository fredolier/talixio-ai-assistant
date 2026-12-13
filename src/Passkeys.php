<?php
declare(strict_types=1);
namespace Talixio;

/** 1.108.0: passkeys (WebAuthn): sign in with the phone's fingerprint or face, or the computer's, instead of the password.
 *  A signed-in device creates one; the browser keeps its private key (Google Password Manager on Android, iCloud
 *  Keychain…), the server keeps its public key. Signing in proves the key with a signature over a fresh challenge.
 *
 *  - Only ES256 and RS256 keys, attestation « none » (no vendor certificate is checked: what counts is the key).
 *  - The person's check (fingerprint, face, the phone's PIN) is required: UV, as well as UP. A passkey therefore stands
 *    for the password and the authenticator code at once.
 *  - Each passkey keeps the address it was made on (its origin and RP ID). An assertion is accepted only for that address,
 *    whatever Host the request names.
 *  - A passkey belongs to the password it was made under: changing the password drops them all (a session stolen before
 *    cannot leave a key behind that outlives the change). */
final class Passkeys
{
    public const TTL = 120;         // seconds to answer a challenge
    public const ALGS = [-7, -257]; // ES256, RS256

    public function __construct(private Store $store)
    {
        $store->q('CREATE TABLE IF NOT EXISTS passkeys(id TEXT PRIMARY KEY, pem TEXT NOT NULL, alg INTEGER NOT NULL, counter INTEGER NOT NULL DEFAULT 0,
            rp TEXT NOT NULL, origin TEXT NOT NULL, browser TEXT NOT NULL, os TEXT NOT NULL, dev TEXT NOT NULL DEFAULT \'\', gen TEXT NOT NULL,
            created INTEGER NOT NULL, last INTEGER NOT NULL DEFAULT 0)');
        $store->q('CREATE TABLE IF NOT EXISTS passkey_user(k TEXT PRIMARY KEY, v TEXT NOT NULL)');
    }

    // ---- the address --------------------------------------------------------------------------------------------------

    /** The RP ID: the origin's host name, without its port. Browsers refuse an IP address; so does this. */
    public static function rpId(string $origin): string
    {
        $h = (string)parse_url($origin, PHP_URL_HOST);
        return preg_match('/^[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*$/', $h) && !preg_match('/^[\d.]+$/', $h) ? strtolower($h) : '';
    }

    /** The user handle the authenticator keeps with the key: one per assistant, random, made once. */
    private function userId(): string
    {
        $v = $this->store->q("SELECT v FROM passkey_user WHERE k = 'id'")->fetchColumn();
        if ($v === false) { $v = self::b64(random_bytes(16)); $this->store->q("INSERT OR IGNORE INTO passkey_user(k, v) VALUES('id', ?)", [$v]); $v = $this->store->q("SELECT v FROM passkey_user WHERE k = 'id'")->fetchColumn(); }
        return (string)$v;
    }

    // ---- the list -----------------------------------------------------------------------------------------------------

    /** The passkeys made under this password, the most recently used first (the others are dropped on the way). */
    public function list(string $gen): array
    {
        $this->store->q('DELETE FROM passkeys WHERE gen != ?', [$gen]);
        return array_map(fn($p) => ['id' => $p['id'], 'browser' => $p['browser'], 'os' => $p['os'], 'origin' => $p['origin'], 'dev' => $p['dev'],
            'created' => (int)$p['created'], 'last' => (int)$p['last']],
            $this->store->q('SELECT * FROM passkeys ORDER BY last DESC, created DESC')->fetchAll());
    }

    public function delete(string $id): bool { return $this->store->q('DELETE FROM passkeys WHERE id = ?', [$id])->rowCount() > 0; }

    // ---- creating one (signed in) -------------------------------------------------------------------------------------

    /** What navigator.credentials.create() needs, and the challenge to keep (in the session) until the answer. */
    public function createOptions(string $origin, string $gen, string $name): array
    {
        $rp = self::rpId($origin);
        if ($rp === '') throw new \InvalidArgumentException('Passkeys need the app opened at its name (an address such as https://assistant.example.org), not at an IP address.');
        $challenge = self::b64(random_bytes(32));
        $exclude = array_map(fn($p) => ['type' => 'public-key', 'id' => $p['id']], array_values(array_filter($this->list($gen), fn($p) => $p['origin'] === $origin)));
        return ['challenge' => $challenge, 'options' => [
            'challenge' => $challenge,
            'rp' => ['id' => $rp, 'name' => 'Talixio'],
            'user' => ['id' => $this->userId(), 'name' => $name, 'displayName' => $name],
            'pubKeyCredParams' => array_map(fn($a) => ['type' => 'public-key', 'alg' => $a], self::ALGS),
            'authenticatorSelection' => ['residentKey' => 'preferred', 'requireResidentKey' => false, 'userVerification' => 'required'],
            'attestation' => 'none', 'timeout' => self::TTL * 1000, 'excludeCredentials' => $exclude,
        ]];
    }

    /** The browser's answer to create(): checked, then kept. Returns the new passkey's id. */
    public function register(array $a, array $pending, string $origin, string $gen, string $ua, string $dev): string
    {
        $cd = self::unb64((string)($a['clientDataJSON'] ?? ''));
        self::checkClient($cd, 'webauthn.create', $pending, $origin);
        $att = Cbor::decode(self::unb64((string)($a['attestationObject'] ?? '')));
        if (!is_array($att) || !is_string($att['authData'] ?? null)) throw new \InvalidArgumentException('The passkey could not be read.');
        $ad = self::authData($att['authData'], self::rpId($origin));
        if (!($ad['flags'] & 0x40) || $ad['cred'] === null) throw new \InvalidArgumentException('The passkey could not be read.');
        [$credId, $cose] = $ad['cred'];
        [$pem, $alg] = self::coseToPem($cose);
        $id = self::b64($credId);
        if ($id !== (string)($a['id'] ?? $id)) throw new \InvalidArgumentException('The passkey could not be read.');
        if ($this->store->q('SELECT 1 FROM passkeys WHERE id = ?', [$id])->fetchColumn() !== false) throw new \InvalidArgumentException('This passkey is already saved.');
        [$browser, $os] = Devices::describe($ua);
        $this->store->q('INSERT INTO passkeys(id, pem, alg, counter, rp, origin, browser, os, dev, gen, created) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
            [$id, $pem, $alg, $ad['count'], self::rpId($origin), $origin, $browser, $os, $dev, $gen, time()]);
        return $id;
    }

    // ---- signing in (not signed in) -----------------------------------------------------------------------------------

    /** What navigator.credentials.get() needs: the passkeys made at this address under this password. */
    public function getOptions(string $origin, string $gen): array
    {
        $rp = self::rpId($origin);
        $mine = array_values(array_filter($this->list($gen), fn($p) => $p['origin'] === $origin));
        if ($rp === '' || !$mine) throw new \InvalidArgumentException('No passkey for this assistant at this address yet. Sign in with the password, then create one in Settings → Security.');
        $challenge = self::b64(random_bytes(32));
        return ['challenge' => $challenge, 'options' => ['challenge' => $challenge, 'rpId' => $rp, 'timeout' => self::TTL * 1000, 'userVerification' => 'required',
            'allowCredentials' => array_map(fn($p) => ['type' => 'public-key', 'id' => $p['id']], $mine)]];
    }

    /** The browser's answer to get(): the passkey's id when the signature is right, else an exception. */
    public function verify(array $a, array $pending, string $gen): string
    {
        $id = (string)($a['id'] ?? '');
        $p = $id !== '' && strlen($id) <= 1400 ? $this->store->q('SELECT * FROM passkeys WHERE id = ? AND gen = ?', [$id, $gen])->fetch() : false;
        if (!$p) throw new \InvalidArgumentException('This passkey is not known here (deleted, or made before a password change).');
        $cd = self::unb64((string)($a['clientDataJSON'] ?? ''));
        self::checkClient($cd, 'webauthn.get', $pending, (string)$p['origin']);
        $raw = self::unb64((string)($a['authenticatorData'] ?? ''));
        $ad = self::authData($raw, (string)$p['rp']);
        $sig = self::unb64((string)($a['signature'] ?? ''));
        if ($sig === '' || openssl_verify($raw . hash('sha256', $cd, true), $sig, (string)$p['pem'], OPENSSL_ALGO_SHA256) !== 1) throw new \InvalidArgumentException('The passkey\'s signature is wrong.');
        // a counter that does not go up, from a key that counts, is a copied key
        if (($ad['count'] > 0 || (int)$p['counter'] > 0) && $ad['count'] <= (int)$p['counter']) throw new \InvalidArgumentException('This passkey looks copied: it is refused. Delete it and create a new one.');
        $this->store->q('UPDATE passkeys SET counter = ?, last = ? WHERE id = ?', [$ad['count'], time(), $id]);
        return $id;
    }

    // ---- checks -------------------------------------------------------------------------------------------------------

    /** clientDataJSON: the right ceremony, the challenge we gave (unused, not expired), the page's own origin. */
    private static function checkClient(string $cd, string $type, array $pending, string $origin): void
    {
        $c = json_decode($cd, true);
        if (!is_array($c) || ($c['type'] ?? '') !== $type) throw new \InvalidArgumentException('The passkey could not be read.');
        if (($pending['c'] ?? '') === '' || !hash_equals((string)$pending['c'], (string)($c['challenge'] ?? '')) || ($pending['k'] ?? '') !== $type
            || (int)($pending['t'] ?? 0) < time() - self::TTL) throw new \InvalidArgumentException('This passkey request has expired. Try again.');
        if ($origin === '' || ($c['origin'] ?? '') !== $origin) throw new \InvalidArgumentException('This passkey was asked from another address.');
        if (!empty($c['crossOrigin'])) throw new \InvalidArgumentException('This passkey was asked from another address.');
    }

    /** authenticatorData: the RP ID's hash, the person present and verified, the counter, and the new key when there is one. */
    public static function authData(string $d, string $rp): array
    {
        if (strlen($d) < 37 || $rp === '' || !hash_equals(hash('sha256', $rp, true), substr($d, 0, 32))) throw new \InvalidArgumentException('This passkey belongs to another address.');
        $flags = ord($d[32]);
        if (($flags & 0x05) !== 0x05) throw new \InvalidArgumentException('The passkey needs your fingerprint, face or the device\'s PIN.');
        $count = unpack('N', substr($d, 33, 4))[1];
        $cred = null;
        if ($flags & 0x40) {
            if (strlen($d) < 55) throw new \InvalidArgumentException('The passkey could not be read.');
            $len = unpack('n', substr($d, 53, 2))[1];
            if ($len < 16 || $len > 1023 || strlen($d) < 55 + $len + 1) throw new \InvalidArgumentException('The passkey could not be read.');
            $off = 55 + $len;
            $cose = Cbor::decode(substr($d, $off), $used);
            $cred = [substr($d, 55, $len), $cose];
        }
        return ['flags' => $flags, 'count' => $count, 'cred' => $cred];
    }

    /** A COSE public key (ES256 on P-256, or RS256) as PEM, with its algorithm. */
    public static function coseToPem(mixed $k): array
    {
        if (!is_array($k)) throw new \InvalidArgumentException('The passkey\'s key could not be read.');
        $kty = $k[1] ?? null; $alg = $k[3] ?? null;
        if ($kty === 2 && $alg === -7 && ($k[-1] ?? null) === 1 && is_string($k[-2] ?? null) && is_string($k[-3] ?? null) && strlen($k[-2]) === 32 && strlen($k[-3]) === 32) {
            $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $k[-2] . $k[-3];
        } elseif ($kty === 3 && $alg === -257 && is_string($k[-1] ?? null) && is_string($k[-2] ?? null) && strlen($k[-1]) >= 256) {
            $rsa = self::derInt($k[-1]) . self::derInt($k[-2]);
            $rsa = "\x30" . self::len(strlen($rsa)) . $rsa;
            $bits = "\x03" . self::len(strlen($rsa) + 1) . "\x00" . $rsa;
            $algo = hex2bin('300d06092a864886f70d0101010500');
            $der = "\x30" . self::len(strlen($algo . $bits)) . $algo . $bits;
        } else throw new \InvalidArgumentException('This kind of passkey is not supported (ES256 or RS256 only).');
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        if (openssl_pkey_get_public($pem) === false) throw new \InvalidArgumentException('The passkey\'s key could not be read.');
        return [$pem, $alg];
    }

    private static function derInt(string $b): string
    {
        $b = ltrim($b, "\x00");
        if ($b === '' || ord($b[0]) & 0x80) $b = "\x00" . $b;
        return "\x02" . self::len(strlen($b)) . $b;
    }

    private static function len(int $n): string
    {
        if ($n < 0x80) return chr($n);
        $b = ltrim(pack('N', $n), "\x00");
        return chr(0x80 | strlen($b)) . $b;
    }

    public static function b64(string $bin): string { return rtrim(strtr(base64_encode($bin), '+/', '-_'), '='); }
    public static function unb64(string $s): string { return strlen($s) > 20000 ? '' : (string)base64_decode(strtr($s, '-_', '+/'), false); }
}
