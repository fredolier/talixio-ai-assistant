<?php
declare(strict_types=1);
// 1.108.0: passkeys. A signed-in device creates one (the fingerprint or face on the phone, Chrome keeps the key); signing in
// with it proves the key by a signature over a fresh challenge, and stands for the password and the authenticator code.
// Played here by a software authenticator (an ES256 or RS256 key made by openssl), with the attacks it must refuse:
// replay, another address (phishing, a forged Host), another RP ID, no fingerprint check, a wrong signature, a copied key,
// a key left behind by a stolen session after a password change.
require_once __DIR__ . '/../helpers.php';
use Talixio\Auth;
use Talixio\Cbor;
use Talixio\Passkeys;

/** A CBOR encoder, the little the authenticator writes. */
function pk_cbor(mixed $v): string
{
    $head = function (int $major, int $n): string {
        if ($n < 24) return chr(($major << 5) | $n);
        if ($n < 256) return chr(($major << 5) | 24) . chr($n);
        if ($n < 65536) return chr(($major << 5) | 25) . pack('n', $n);
        return chr(($major << 5) | 26) . pack('N', $n);
    };
    if (is_int($v)) return $v >= 0 ? $head(0, $v) : $head(1, -1 - $v);
    if ($v instanceof PkText) return $head(3, strlen($v->s)) . $v->s;
    if (is_string($v)) return $head(2, strlen($v)) . $v;
    if (is_array($v) && array_is_list($v) && $v !== []) return $head(4, count($v)) . implode('', array_map('pk_cbor', $v));
    if (is_array($v)) { $o = $head(5, count($v)); foreach ($v as $k => $x) $o .= pk_cbor(is_int($k) ? $k : new PkText($k)) . pk_cbor($x); return $o; }
    throw new RuntimeException('pk_cbor');
}
final class PkText { public function __construct(public string $s) {} }

/** A software authenticator: one key, its credential id, its counter. */
final class PkAuthenticator
{
    public $key; public string $id; public int $count = 0; public bool $counts;
    public function __construct(public string $alg = 'ES256', bool $counts = false)
    {
        $this->counts = $counts;
        $this->key = $alg === 'ES256' ? openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC])
            : openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->id = random_bytes(32);
    }
    public function cose(): array
    {
        $d = openssl_pkey_get_details($this->key);
        return $this->alg === 'ES256' ? [1 => 2, 3 => -7, -1 => 1, -2 => str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT), -3 => str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT)] // OpenSSL drops leading zero bytes (1 key in ~64); an authenticator always sends 32
            : [1 => 3, 3 => -257, -1 => $d['rsa']['n'], -2 => $d['rsa']['e']];
    }
    public function create(array $opt, string $origin, array $o = []): array
    {
        $cd = json_encode(['type' => $o['type'] ?? 'webauthn.create', 'challenge' => $o['challenge'] ?? $opt['challenge'], 'origin' => $o['origin'] ?? $origin, 'crossOrigin' => false]);
        $ad = hash('sha256', $o['rp'] ?? $opt['rp']['id'], true) . chr($o['flags'] ?? 0x45) . pack('N', 0) . str_repeat("\0", 16)
            . pack('n', strlen($this->id)) . $this->id . pk_cbor($o['cose'] ?? $this->cose());
        return ['id' => Passkeys::b64($this->id), 'clientDataJSON' => Passkeys::b64($cd),
            'attestationObject' => Passkeys::b64(pk_cbor(['fmt' => new PkText('none'), 'attStmt' => [], 'authData' => $ad]))];
    }
    public function get(array $opt, string $origin, array $o = []): array
    {
        if ($this->counts) $this->count++;
        $cd = json_encode(['type' => $o['type'] ?? 'webauthn.get', 'challenge' => $o['challenge'] ?? $opt['challenge'], 'origin' => $o['origin'] ?? $origin]);
        $ad = hash('sha256', $o['rp'] ?? $opt['rpId'], true) . chr($o['flags'] ?? 0x05) . pack('N', $o['count'] ?? $this->count);
        openssl_sign($ad . hash('sha256', $cd, true), $sig, $o['key'] ?? $this->key, OPENSSL_ALGO_SHA256);
        return ['id' => Passkeys::b64($this->id), 'clientDataJSON' => Passkeys::b64($cd), 'authenticatorData' => Passkeys::b64($ad), 'signature' => Passkeys::b64($sig)];
    }
}

// --- the pieces ---
check('passkeys: CBOR reads maps, negative keys, byte and text strings', Cbor::decode(pk_cbor([1 => 2, -2 => "\x01\x02", 'fmt' => new PkText('none'), 'l' => [1, -300]])) === [1 => 2, -2 => "\x01\x02", 'fmt' => 'none', 'l' => [1, -300]]);
$bad = 0;
foreach (["\x5f", "\x9f", "\x59\xff\xff", "\xa1\x01", "\xa2\x01\x01\x01\x02", str_repeat("\x81", 20) . "\x01", "\xf9\x00\x00"] as $junk) { try { Cbor::decode($junk); } catch (InvalidArgumentException) { $bad++; } }
check('passkeys: CBOR refuses indefinite lengths, truncation, duplicate keys, deep nesting, floats', $bad === 7, (string)$bad);
check('passkeys: no RP ID for an IP address', Passkeys::rpId('http://127.0.0.1:8080') === '' && Passkeys::rpId('https://a.example.org:8443') === 'a.example.org' && Passkeys::rpId('http://localhost:9') === 'localhost');
[$pem] = Passkeys::coseToPem((new PkAuthenticator('RS256'))->cose());
check('passkeys: an RS256 key becomes a PEM openssl reads', openssl_pkey_get_details(openssl_pkey_get_public($pem))['bits'] === 2048);

// --- through the web ---
$w = test_dir('passkeys');
$A = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'pw-passkeys-123']);
$origin = 'http://assistant.test';
$H = ['Host: assistant.test', 'User-Agent: Mozilla/5.0 (Linux; Android 15; SM-S938B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36'];
$phone = new PkAuthenticator();

check('passkeys: none can be made without signing in', $A('/api/passkeys/options', [], 'anon', '', $H)['_code'] === 401);
check('passkeys: … and none offered to sign in yet', $A('/api/passkey/options', [], 'anon', '', $H)['_code'] === 404);
$A('/api/login', ['password' => 'pw-passkeys-123'], 'pc', '', $H);
$o = $A('/api/passkeys/options', [], 'pc', '', $H);
check('passkeys: options for this address, the person\'s check required, ES256 and RS256', $o['_code'] === 200 && ($o['rp']['id'] ?? '') === 'assistant.test'
    && ($o['authenticatorSelection']['userVerification'] ?? '') === 'required' && array_column($o['pubKeyCredParams'] ?? [], 'alg') === [-7, -257]
    && strlen((string)($o['challenge'] ?? '')) >= 43 && ($o['user']['id'] ?? '') !== '', $o['_raw']);
$A('/api/login', ['password' => 'pw-passkeys-123'], 'ip', '', ['Host: 127.0.0.1:8080']);
$ip = $A('/api/passkeys/options', [], 'ip', '', ['Host: 127.0.0.1:8080']);
check('passkeys: at an IP address, none (browsers refuse it too)', $ip['_code'] === 400, $ip['_raw']);

// creating: the attacks first
$try = fn(array $att) => $A('/api/passkeys', $att, 'pc', '', $H)['_code'];
$o = $A('/api/passkeys/options', [], 'pc', '', $H);
check('passkeys: made from another page (phishing): refused', $try($phone->create($o, 'https://assistant-test.evil')) === 400);
$o = $A('/api/passkeys/options', [], 'pc', '', $H);
check('passkeys: for another RP ID: refused', $try($phone->create($o, $origin, ['rp' => 'evil.test'])) === 400);
$o = $A('/api/passkeys/options', [], 'pc', '', $H);
check('passkeys: without the fingerprint check (UV): refused', $try($phone->create($o, $origin, ['flags' => 0x41])) === 400);
$o = $A('/api/passkeys/options', [], 'pc', '', $H);
check('passkeys: an unknown key type: refused', $try($phone->create($o, $origin, ['cose' => [1 => 1, 3 => -8, -1 => 6, -2 => str_repeat('a', 32)]])) === 400);
$o = $A('/api/passkeys/options', [], 'pc', '', $H);
check('passkeys: a challenge we did not give: refused', $try($phone->create($o, $origin, ['challenge' => Passkeys::b64(random_bytes(32))])) === 400);
$o = $A('/api/passkeys/options', [], 'pc', '', $H);
$att = $phone->create($o, $origin);
$r = $A('/api/passkeys', $att, 'pc', '', $H);
check('passkeys: the phone\'s passkey is saved', $r['_code'] === 200 && ($r['id'] ?? '') === Passkeys::b64($phone->id), $r['_raw']);
check('passkeys: … its answer works once', $try($att) === 400);
$l = $A('/api/passkeys', null, 'pc', '', $H);
check('passkeys: listed, named after the browser, at this address', count($l['passkeys'] ?? []) === 1 && ($l['passkeys'][0]['browser'] ?? '') === 'Chrome'
    && ($l['passkeys'][0]['os'] ?? '') === 'Android' && ($l['passkeys'][0]['origin'] ?? '') === $origin, $l['_raw']);
check('passkeys: the public key only is kept', !str_contains((string)@file_get_contents("$w/talixio.db"), 'PRIVATE'));

// signing in
$in = function (array $o, array $as, string $jar, array $h = []) use ($A, $H) { return $A('/api/passkey/login', $as, $jar, '', $h ?: $H); };
$o = $A('/api/passkey/options', [], 'ph', '', $H);
check('passkeys: offered to sign in at this address, the person\'s check required', $o['_code'] === 200 && ($o['rpId'] ?? '') === 'assistant.test'
    && ($o['userVerification'] ?? '') === 'required' && array_column($o['allowCredentials'] ?? [], 'id') === [Passkeys::b64($phone->id)], $o['_raw']);
$as = $phone->get($o, $origin);
$r = $in($o, $as, 'ph');
check('passkeys: signed in with it, no password', $r['_code'] === 200 && $A('/api/status', null, 'ph', '', $H)['_code'] === 200, $r['_raw']);
$dev = $A('/api/devices', null, 'ph', '', $H);
$me = current(array_filter($dev['devices'] ?? [], fn($d) => $d['id'] === ($dev['current'] ?? ''))) ?: [];
check('passkeys: … a device of the list, signed in with a passkey', ($me['via'] ?? '') === 'passkey', $dev['_raw']);
check('passkeys: the same answer again (replay): refused', $in($o, $as, 'thief')['_code'] === 401 && $A('/api/status', null, 'thief', '', $H)['_code'] === 401);

$db = new PDO("sqlite:$w/talixio.db");
$attack = function (string $label, callable $make, array $h = []) use ($A, $H, $in, $db) {
    $db->exec('DELETE FROM throttle'); // each attack on its own: the lock after five is checked at the end
    $o = $A('/api/passkey/options', [], 'x', '', $H);
    if ($o['_code'] !== 200) { check("passkeys: $label: options", false, $o['_raw']); return; }
    $r = $in($o, $make($o), 'x', $h);
    check("passkeys: $label: refused", $r['_code'] === 401 && $A('/api/status', null, 'x', '', $H)['_code'] === 401, $r['_raw']);
};
$attack('asked from another page (phishing)', fn($o) => $phone->get($o, 'https://assistant-test.evil'));
$attack('a forged Host naming the phishing page', fn($o) => $phone->get($o, 'http://evil.test', ['rp' => 'evil.test']), ['Host: evil.test']);
$attack('for another RP ID', fn($o) => $phone->get($o, $origin, ['rp' => 'evil.test']));
$attack('without the fingerprint check (UV)', fn($o) => $phone->get($o, $origin, ['flags' => 0x01]));
$attack('signed by another key', fn($o) => $phone->get($o, $origin, ['key' => openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC])]));
$attack('a create answer used to sign in', fn($o) => $phone->get($o, $origin, ['type' => 'webauthn.create']));
$attack('an unknown passkey', fn($o) => ['id' => Passkeys::b64(random_bytes(32))] + $phone->get($o, $origin));
$attack('no challenge asked first', fn($o) => $phone->get(['challenge' => Passkeys::b64(random_bytes(32)), 'rpId' => 'assistant.test'], $origin));
check('passkeys: no passkey offered for a forged Host', $A('/api/passkey/options', [], 'y', '', ['Host: evil.test'])['_code'] === 404);

// a key that counts: a copy shows by its counter
$pc2 = new PkAuthenticator('RS256', true);
$o = $A('/api/passkeys/options', [], 'pc', '', $H);
check('passkeys: an RS256 passkey too (a computer\'s)', $A('/api/passkeys', $pc2->create($o, $origin), 'pc', '', $H)['_code'] === 200);
$o = $A('/api/passkey/options', [], 'c1', '', $H);
check('passkeys: … signs in, its counter at 1', $in($o, $pc2->get($o, $origin), 'c1')['_code'] === 200);
$attack('a copied key (its counter does not go up)', fn($o) => $pc2->get($o, $origin, ['count' => 1]));

// the authenticator code does not stand in the way: the passkey is both factors
$s = $A('/api/security/totp/setup', [], 'pc', '', $H);
$A('/api/security/totp/enable', ['code' => Auth::totp($s['secret'], intdiv(time(), 30)), 'password' => 'pw-passkeys-123'], 'pc', '', $H);
check('passkeys: two-step sign-in on (the password alone is not enough)', ($A('/api/login', ['password' => 'pw-passkeys-123'], 'z', '', $H)['need_code'] ?? false) === true);
$o = $A('/api/passkey/options', [], 't1', '', $H);
check('passkeys: … a passkey still signs in alone, and the passkeys stay', $in($o, $phone->get($o, $origin), 't1')['_code'] === 200
    && count($A('/api/passkeys', null, 't1', '', $H)['passkeys'] ?? []) === 2);

// deleting one
$A('/api/passkeys/' . Passkeys::b64($pc2->id) . '/delete', [], 't1', '', $H);
$attack('a deleted passkey', fn($o) => ['id' => Passkeys::b64($pc2->id)] + $pc2->get(['challenge' => $o['challenge'], 'rpId' => 'assistant.test'], $origin));

// a stolen session left a passkey behind: changing the password drops them all
$thief = new PkAuthenticator();
$o = $A('/api/passkeys/options', [], 't1', '', $H);
$A('/api/passkeys', $thief->create($o, $origin), 't1', '', $H);
$A('/api/settings/password', ['current' => 'pw-passkeys-123', 'new' => 'a-brand-new-password'], 't1', '', $H);
check('passkeys: after a password change, none is left', ($A('/api/passkeys', null, 't1', '', $H)['passkeys'] ?? null) === [] && $A('/api/passkey/options', [], 'th', '', $H)['_code'] === 404);
$o = $A('/api/passkeys/options', [], 't1', '', $H);
$A('/api/passkeys', (new PkAuthenticator())->create($o, $origin), 't1', '', $H); // the owner makes a new one: a challenge can be asked again
$attack('a passkey made before the password change', fn($o) => ['id' => Passkeys::b64($thief->id)] + $thief->get($o, $origin));

// 1.249.0: a lost phone holds a passkey, a session open and the notifications. « Turn off two-step sign-in (lost phone) » on the admin
// page took the authenticator away and left all three.
$lost = new PkAuthenticator(); $db->exec('DELETE FROM throttle');
$o = $A('/api/passkeys/options', [], 't1', '', $H); $A('/api/passkeys', $lost->create($o, $origin), 't1', '', $H);
$o = $A('/api/passkey/options', [], 'lost', '', $H); $in($o, $lost->get($o, $origin), 'lost');
$db->exec("INSERT INTO push_subs(endpoint, p256dh, auth, ua, created) VALUES('https://push.example/lost', 'k', 'a', 'phone', 1)");
$was = $A('/api/status', null, 'lost', '', $H)['_code'];
$run = function (array $args, array $env = []) use ($w) {
    $p = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/bin/talixio', ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, null, ['TALIXIO_DATA_DIR' => $w, 'PATH' => getenv('PATH'), 'TALIXIO_NOTIFY' => 'none'] + $env);
    $out = stream_get_contents($pp[1]) . stream_get_contents($pp[2]); proc_close($p); return $out;
};
$run(['boot'], ['TALIXIO_RESET' => 'lost1:totp']);
check('passkeys: a lost phone, reset by the administrator: its open session is refused', $was === 200 && $A('/api/status', null, 'lost', '', $H)['_code'] === 401);
check('passkeys: … no passkey is offered any more, no notification goes to it', $A('/api/passkey/options', [], 'lost', '', $H)['_code'] === 404 && (int)$db->query('SELECT COUNT(*) FROM push_subs')->fetchColumn() === 0);
check('passkeys: … the owner comes back with the password', $A('/api/login', ['password' => 'a-brand-new-password'], 'back', '', $H)['_code'] === 200 && count($A('/api/devices', null, 'back', '', $H)['devices']) === 1);
$o = $A('/api/passkeys/options', [], 'back', '', $H); $A('/api/passkeys', (new PkAuthenticator())->create($o, $origin), 'back', '', $H);
$attack('the lost phone\'s passkey, once the owner made a new one', fn($o) => ['id' => Passkeys::b64($lost->id)] + $lost->get($o, $origin));
$told = fn() => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE title = 'Two-step sign-in was turned off'")->fetchColumn();
$e = ['TALIXIO_DATA_DIR' => $w, 'TALIXIO_NOTIFY' => 'none']; $old = array_map(getenv(...), array_combine(array_keys($e), array_keys($e)));
foreach ($e as $k => $v) putenv("$k=$v");
$n0 = $told(); (new Auth(\Talixio\App::fromEnv()))->tellReset(); $n1 = $told(); (new Auth(\Talixio\App::fromEnv()))->tellReset(); $n2 = $told();
foreach ($old as $k => $v) putenv($v === false ? $k : "$k=$v");
check('passkeys: … and is told, once, that the administrator did it', [$n0, $n1, $n2] === [0, 1, 1], json_encode([$n0, $n1, $n2]));
$run(['boot'], ['TALIXIO_RESET' => 'lost1:totp']);
check('passkeys: … the container started again signs nobody out', $A('/api/status', null, 'back', '', $H)['_code'] === 200);
$run(['totp', 'off']);
check('passkeys: « talixio totp off » does the same', $A('/api/status', null, 'back', '', $H)['_code'] === 401 && $A('/api/passkey/options', [], 'back', '', $H)['_code'] === 404);

// wrong passkeys count like wrong passwords
$w2 = test_dir('passkeys-lock');
$B = web_app($w2, ['TALIXIO_WEB_PASSWORD' => 'pw-passkeys-123']);
$B('/api/login', ['password' => 'pw-passkeys-123'], 'pc', '', $H);
$k = new PkAuthenticator();
$o = $B('/api/passkeys/options', [], 'pc', '', $H);
$B('/api/passkeys', $k->create($o, $origin), 'pc', '', $H);
for ($i = 0; $i < 12; $i++) { $o = $B('/api/passkey/options', [], 'l', '', $H); if ($o['_code'] !== 200) break; $B('/api/passkey/login', $k->get($o, $origin, ['flags' => 0x01]), 'l', '', $H); }
check('passkeys: wrong answers lock the address like wrong passwords', $B('/api/passkey/options', [], 'l', '', $H)['_code'] === 429);
