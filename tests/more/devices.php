<?php
declare(strict_types=1);
// 1.102.0: a phone paired by QR code, and the list of the devices signed in, each one signed out on its own. A signed-in
// device asks for a pairing code (one use, 2 minutes); the phone that opens it is signed in without the password or the
// authenticator code (it inherits the trust of the device that showed the code). Each sign-in is a device with its own
// name and last activity; a device signed out from the list is refused at its next request.
require_once __DIR__ . '/../helpers.php';
use Talixio\Devices;

$w = test_dir('devices');
$A = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'pw-devices-123']);
$ff = ['User-Agent: Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0'];
$android = ['User-Agent: Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36'];
$iphone = ['User-Agent: Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1'];

check('devices: names from the browser', Devices::describe($ff[0]) === ['Firefox', 'Linux'] && Devices::describe($android[0]) === ['Chrome', 'Android']
    && Devices::describe($iphone[0]) === ['Safari', 'iPhone'] && Devices::describe('User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0') === ['Edge', 'Windows']
    && Devices::describe('') === ['', ''], json_encode([Devices::describe($ff[0]), Devices::describe($android[0]), Devices::describe($iphone[0])]));

// the pairing needs a signed-in device
check('devices: no pairing code without signing in', $A('/api/devices/pair', [], 'x')['_code'] === 401);
$r = $A('/api/login', ['password' => 'pw-devices-123'], 'pc', '', $ff);
check('devices: signed in with the password', $r['_code'] === 200, $r['_raw']);
$l = $A('/api/devices', null, 'pc', '', $ff);
$pc = $l['current'] ?? '';
check('devices: the computer is listed, named, as the current device', $l['_code'] === 200 && count($l['devices'] ?? []) === 1 && $pc !== ''
    && ($l['devices'][0]['id'] ?? '') === $pc && ($l['devices'][0]['browser'] ?? '') === 'Firefox' && ($l['devices'][0]['os'] ?? '') === 'Linux'
    && ($l['devices'][0]['via'] ?? '') === 'password' && ($l['devices'][0]['last'] ?? 0) > 0, $l['_raw']);

$p = $A('/api/devices/pair', [], 'pc', '', $ff);
$tok = (string)($p['token'] ?? '');
check('devices: a pairing code, long and random, for 2 minutes', $p['_code'] === 200 && strlen($tok) >= 40 && preg_match('/^[A-Za-z0-9_-]+$/', $tok)
    && ($p['expires'] ?? 0) > time() + 100 && ($p['expires'] ?? 0) <= time() + 121 && ($p['id'] ?? '') !== '', $p['_raw']);
check('devices: … kept hashed, not as it is', !str_contains((string)@file_get_contents("$w/talixio.db"), $tok));
$s = $A('/api/devices/pair/' . $p['id'], null, 'pc', '', $ff);
check('devices: the computer waits for the phone', $s['_code'] === 200 && ($s['state'] ?? '') === 'waiting', $s['_raw']);

check('devices: a wrong code opens nothing', $A('/api/pair', ['token' => str_repeat('A', 43)], 'bad', '', $android)['_code'] === 401
    && $A('/api/status', null, 'bad')['_code'] === 401);
$ph = $A('/api/pair', ['token' => $tok], 'phone', '', $android);
check('devices: the phone that opens the code is signed in', $ph['_code'] === 200 && $A('/api/status', null, 'phone', '', $android)['_code'] === 200, $ph['_raw']);
check('devices: … the code works once', $A('/api/pair', ['token' => $tok], 'thief', '', $android)['_code'] === 401 && $A('/api/status', null, 'thief')['_code'] === 401);
$s = $A('/api/devices/pair/' . $p['id'], null, 'pc', '', $ff);
check('devices: the computer sees which phone came in', ($s['state'] ?? '') === 'done' && ($s['device']['browser'] ?? '') === 'Chrome' && ($s['device']['os'] ?? '') === 'Android', $s['_raw']);
$l = $A('/api/devices', null, 'phone', '', $android);
$phone = $l['current'] ?? '';
$row = current(array_filter($l['devices'] ?? [], fn($d) => $d['id'] === $phone)) ?: [];
check('devices: the list has both, the phone paired by the computer', count($l['devices'] ?? []) === 2 && ($row['via'] ?? '') === 'pair' && ($row['by'] ?? '') === $pc, $l['_raw']);

// 1.266.0: the short code written under the QR code, typed in Talia's Android app
$talia = ['User-Agent: Talia/1.266.0 (Android 16; SM-S938B)'];
check('devices: Talia\'s Android app has its own name', Devices::describe(substr($talia[0], 12)) === ['Talia', 'Android']);
$ds = new Devices(new Talixio\Store(test_dir('devices-short') . '/t.db'));
$me = $ds->add('', 'password');
$c = $ds->pair($me, 'g');
check('devices: a short code of six clear signs comes with the long one', preg_match('/^[2-9A-HJKMNP-Z]{6}$/', $c['short']) === 1, $c['short']);
check('devices: … kept hashed', !in_array($c['short'], $ds->pairState($c['id'], $me) ?? [], true));
$wrong = $c['short'] === 'AAAAAA' ? 'BBBBBB' : 'AAAAAA';
check('devices: … a wrong one opens nothing, the right one signs in, once', $ds->claim($wrong, 'g', '') === null && $ds->claim(strtolower($c['short']), 'g', substr($talia[0], 12)) !== null
    && $ds->claim($c['short'], 'g', '') === null && $ds->claim($c['token'], 'g', '') === null);
$c = $ds->pair($me, 'g');
check('devices: … not after a password change', $ds->claim($c['short'], 'other', '') === null);
for ($i = 0; $i < Devices::SHORT_TRIES; $i++) $ds->claim($wrong, 'g', '');
check('devices: … tried at random, it stops working for everyone; the QR code still does', $ds->claim($c['short'], 'g', '') === null && $ds->claim($c['token'], 'g', '') !== null);
$c = $ds->pair($me, 'g'); $ds->revoke($me);
check('devices: … nor from a device signed out since', $ds->claim($c['short'], 'g', '') === null);

// signing a device out from another one
$o = $A("/api/devices/$phone/revoke", [], 'pc', '', $ff);
check('devices: the computer signs the phone out', $o['_code'] === 200 && count($A('/api/devices', null, 'pc', '', $ff)['devices'] ?? []) === 1, $o['_raw']);
check('devices: … the phone is refused at its next request', $A('/api/status', null, 'phone', '', $android)['_code'] === 401);
check('devices: an unknown device cannot be signed out', $A('/api/devices/nope/revoke', [], 'pc', '', $ff)['_code'] === 404);

// an expired code, and a code from a device signed out since
$p2 = $A('/api/devices/pair', [], 'pc', '', $ff);
$db = new PDO("sqlite:$w/talixio.db");
$db->exec('UPDATE pairings SET expires = ' . (time() - 1));
check('devices: an expired code opens nothing', $A('/api/pair', ['token' => $p2['token']], 'late', '', $android)['_code'] === 401);
$s = $A('/api/devices/pair/' . $p2['id'], null, 'pc', '', $ff);
check('devices: … and the computer says it expired', ($s['state'] ?? '') === 'expired', $s['_raw']);

// sign out the other devices
$A('/api/login', ['password' => 'pw-devices-123'], 'pc2', '', $iphone);
$A('/api/login', ['password' => 'pw-devices-123'], 'pc3', '', $android);
$o = $A('/api/devices/revoke-others', [], 'pc', '', $ff);
check('devices: sign out the other devices', $o['_code'] === 200 && ($o['count'] ?? 0) === 2 && $A('/api/status', null, 'pc2')['_code'] === 401
    && $A('/api/status', null, 'pc3')['_code'] === 401 && $A('/api/status', null, 'pc', '', $ff)['_code'] === 200, $o['_raw']);

// signing out removes the device from the list; a session from before 1.102.0 (no device) is listed at its next request
$A('/api/login', ['password' => 'pw-devices-123'], 'pc4', '', $iphone);
$before = count($A('/api/devices', null, 'pc', '', $ff)['devices'] ?? []);
$A('/api/logout', [], 'pc4', '', $iphone);
check('devices: signing out takes the device off the list', $before === 2 && count($A('/api/devices', null, 'pc', '', $ff)['devices'] ?? []) === 1);
$sid = 'old' . bin2hex(random_bytes(12));
$gen = ''; foreach (glob("$w/sessions/sess_*") as $f) if (preg_match('/gen\|s:16:"([0-9a-f]{16})"/', (string)file_get_contents($f), $gm)) $gen = $gm[1]; // the password generation
file_put_contents("$w/sessions/sess_$sid", 'ok|b:1;gen|s:16:"' . $gen . '";');
$jar = "$w/ck-old"; file_put_contents($jar, "127.0.0.1\tFALSE\t/\tFALSE\t0\ttalixio\t$sid\n");
check('devices: a session from before is still signed in', $A('/api/status', null, 'old', '', $iphone)['_code'] === 200);
check('devices: … and listed from then on', count($A('/api/devices', null, 'pc', '', $ff)['devices'] ?? []) === 2);

// a code shown before a password change opens nothing after it
$p3 = $A('/api/devices/pair', [], 'pc', '', $ff);
$c = $A('/api/settings/password', ['current' => 'pw-devices-123', 'new' => 'pw-devices-456789'], 'pc', '', $ff);
check('devices: the password changes', $c['_code'] === 200, $c['_raw']);
check('devices: … a code shown before opens nothing', $A('/api/pair', ['token' => $p3['token']], 'after', '', $android)['_code'] === 401);
check('devices: … and only this device stays listed', count($A('/api/devices', null, 'pc', '', $ff)['devices'] ?? []) === 1);

// the two-step sign-in is not asked of a paired phone, and failures count like failed sign-ins
// (the wrong codes above, from the same address, count too)
$codes = []; for ($i = 0; $i < 6; $i++) $codes[] = $A('/api/pair', ['token' => bin2hex(random_bytes(20))], 'brute', '', $android)['_code'];
$good = $A('/api/devices/pair', [], 'pc', '', $ff)['token'] ?? '';
check('devices: wrong codes lock the address like wrong passwords', in_array(429, $codes, true) && $A('/api/pair', ['token' => $good], 'brute', '', $android)['_code'] === 429
    && $A('/api/status', null, 'brute')['_code'] === 401, json_encode($codes));
