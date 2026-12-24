<?php
declare(strict_types=1);
// 1.249.0: the code sent by email after the password, the browsers that are not asked again, and how long a sign-in lasts.
// The attacks replayed: a password alone, a code guessed, a code used in another browser, twice, too late, or after a password
// change; a stolen session turning the code off; a lost device; the cookie of a known browser beside an authenticator app.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Auth, KnownBrowsers, MailCode, Settings, Store, Welcome};

$d = test_dir('signin_mail'); $pw = 'a-long-password-123'; $me = 'mia@firm.example';
$port = free_port(); $log = "$d/smtp.log";
$smtp = proc_open([PHP_BINARY, dirname(__DIR__) . '/fakes/smtp.php', (string)$port, $log, '60'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $x);
register_shutdown_function(function () use ($smtp) { proc_terminate($smtp); proc_close($smtp); });
wait_port($port);
$mailEnv = ['TALIXIO_SMTP_HOST' => '127.0.0.1', 'TALIXIO_SMTP_PORT' => (string)$port, 'TALIXIO_SMTP_SECURITY' => 'none', 'TALIXIO_EMAIL_FROM' => 'assistant@firm.example'];
$w = "$d/data"; mkdir($w, 0700);
$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => $pw] + $mailEnv);
$ip = 10; $from = function () use (&$ip) { return ['X-Forwarded-For: 203.0.113.' . $ip]; };
$api = fn(string $path, ?array $b = null, string $jar = 'pc') => $web($path, $b, $jar, '', $from());
$db = fn() => new PDO("sqlite:$w/talixio.db");
$quiet = fn() => $db()->exec("DELETE FROM throttle"); // so that one check's failures do not lock the next one out
/** The last code sent, read in the mail; how many mails left. */
$mails = function () use ($log): array { usleep(150000); preg_match_all('/^Subject: (.*)$/m', (string)@file_get_contents($log), $m); return $m[1]; };
$code = function () use ($mails): string { $m = $mails(); return preg_match('/\d{6}/', (string)end($m), $x) ? $x[0] : ''; };
$wrong = fn(string $c) => $c === '000000' ? '111111' : '000000';
$login = fn(string $jar, array $more = []) => $api('/api/login', ['password' => $pw] + $more, $jar);
$in = fn(string $jar) => $api('/api/status', null, $jar)['_code'] === 200;

// ---- turning it on ----
check('signin mail: off by default, the password signs in', $login('pc')['_code'] === 200 && $api('/api/security')['mail']['on'] === false && $api('/api/security')['mail']['can_send'] === true && $mails() === []);
$login('other'); // a second device, signed in before
check('signin mail: an address that is not one is refused', $api('/api/security/mail/setup', ['email' => "x\r\nBcc: y@z.example"])['_code'] === 400 && $mails() === []);
$r = $api('/api/security/mail/setup', ['email' => $me]); $c = $code();
check('signin mail: setup sends a code there, and changes nothing yet', $r['_code'] === 200 && strlen($c) === 6 && str_contains((string)file_get_contents($log), "RCPT TO:<$me>") && $api('/api/security')['mail']['on'] === false, $r['_raw']);
check('signin mail: … not with a wrong code, nor without the password (a stolen session)', $api('/api/security/mail/enable', ['code' => $wrong($c), 'password' => $pw])['_code'] === 400
    && $api('/api/security/mail/enable', ['code' => $c])['_code'] === 403 && $api('/api/security')['mail']['on'] === false);
check('signin mail: … nor from another device with the code', $api('/api/security/mail/enable', ['code' => $c, 'password' => $pw], 'other')['_code'] === 400);
$r = $api('/api/security/mail/enable', ['code' => $c, 'password' => $pw]);
check('signin mail: on with both; this device stays in, the others sign in again', $r['_code'] === 200 && $r['mail']['on'] && $r['mail']['email'] === $me && $in('pc') && !$in('other'), $r['_raw']);
$ck = strtolower((string)@file_get_contents("$w/ck-pc"));
check('signin mail: this browser is known from then on, by a cookie no script reads', str_contains($ck, 'talixio_known') && preg_match('/#httponly_\S+\s.*talixio_known/', $ck) === 1, $ck);
$api('/api/logout', []);
$n = count($mails()); $r = $login('pc');
check('signin mail: signed out, it comes back with the password alone', $r['_code'] === 200 && count($mails()) === $n, $r['_raw']);

// ---- a browser nobody knows ----
$quiet();
$r = $api('/api/login', ['password' => 'wrong'], 'new');
check('signin mail: a wrong password sends nothing and says nothing of a code', $r['_code'] === 401 && !isset($r['need_code']) && count($mails()) === $n);
$r = $login('new'); $c = $code();
check('signin mail: the right one alone does not sign in: a code leaves', $r['_code'] === 401 && $r['need_code'] === true && count($mails()) === $n + 1 && !$in('new'), $r['_raw']);
check('signin mail: … the page is not told the address, nor the code', $r['by_mail'] === 'm•••@firm.example' && !str_contains($r['_raw'], 'mia') && !str_contains($r['_raw'], $c), $r['_raw']);
check('signin mail: … and nothing holds the code as it is', !array_filter(array_merge(glob("$w/sessions/*"), ["$w/talixio.db"]), fn($f) => str_contains((string)file_get_contents($f), ":\"$c\"")));
$login('new'); check('signin mail: asked again at once, no second mail', count($mails()) === $n + 1);
check('signin mail: the code of one browser does nothing in another', (function () use ($login, $c, $in) { $r = $login('thief', ['code' => $c]); return $r['_code'] === 401 && !$in('thief'); })());
$r = $login('new', ['code' => $wrong($c)]);
check('signin mail: a wrong code is refused', $r['_code'] === 401 && !empty($r['by_mail']) && !$in('new'));
$r = $login('new', ['code' => substr($c, 0, 3) . ' ' . substr($c, 3), 'remember' => false]);
check('signin mail: the right one signs in, typed with a space', $r['_code'] === 200 && $in('new'), $r['_raw']);
check('signin mail: « do not remember » leaves no cookie', !str_contains((string)file_get_contents("$w/ck-new"), 'talixio_known'));
$api('/api/logout', [], 'new');
check('signin mail: … and a used code does not serve twice', $login('new', ['code' => $c])['_code'] === 401 && !$in('new'));

// ---- guessing, waiting, asking without end ----
$quiet(); $ip++; $login('guess'); $c = $code(); $last = [];
for ($i = 0; $i < MailCode::MAX_TRIES; $i++) { $last = $login('guess', ['code' => $wrong($c)]); $quiet(); } // even without the address's own limit
$r = $login('guess', ['code' => $c]);
check('signin mail: five wrong answers end a code, the right one included', $r['_code'] === 401 && !$in('guess'), $r['_raw']);
$quiet(); $ip++; $login('lock'); $c = $code(); for ($i = 0; $i < Auth::MAX_FAILS; $i++) $login('lock', ['code' => $wrong($c)]);
check('signin mail: wrong codes lock the address as wrong passwords do', $login('lock', ['code' => $c])['_code'] === 429);
$quiet(); $ip++; $login('late'); $c = $code();
$age = function (string $jar, int $s) use ($w) { preg_match('/\ttalixio\t(\S+)/', (string)file_get_contents("$w/ck-$jar"), $m); $f = "$w/sessions/sess_{$m[1]}"; file_put_contents($f, preg_replace_callback('/s:4:"sent";i:(\d+)/', fn($x) => 's:4:"sent";i:' . ($x[1] - $s), (string)file_get_contents($f))); };
$age('late', MailCode::TTL + 1);
check('signin mail: after ten minutes the code is worth nothing', $login('late', ['code' => $c])['_code'] === 401 && !$in('late'));
$n = count($mails()); $r = $login('late', ['resend' => true]);
check('signin mail: another one can be asked for', $r['_code'] === 401 && count($mails()) === $n + 1 && $code() !== $c && $login('late', ['code' => $code()])['_code'] === 200 && $in('late'));
$quiet(); $ip++; $codes = [];
for ($i = 0; $i < MailCode::MAX_SENT_HOUR + 1; $i++) $codes[] = $login("many$i")['_code'];
check('signin mail: an address gets so many codes an hour, no more', end($codes) === 429 && !in_array(429, array_slice($codes, 0, -1), true), json_encode($codes));

// ---- a device lost, a password changed ----
$quiet(); $ip++; $login('phone'); $login('phone', ['code' => $code()]); $dev = $api('/api/devices', null, 'phone')['current'];
$api('/api/logout', [], 'phone'); $login('phone'); $dev2 = $api('/api/devices', null, 'phone')['current'];
check('signin mail: a known browser signed in again is a new device', $dev2 !== '' && $dev2 !== $dev);
$api("/api/devices/$dev2/revoke", []); $r = $login('phone');
check('signin mail: a lost phone signed out from the list is asked for a code again', $r['_code'] === 401 && !empty($r['need_code']), $r['_raw']);
$login('phone', ['code' => $code()]); $api('/api/devices/revoke-others', []); $r = $login('phone');
check('signin mail: … so are the others with « Sign out the other devices »', $r['_code'] === 401 && $in('pc'));
$c = $code(); $new = 'another-long-password'; $api('/api/settings/password', ['current' => $pw, 'new' => $new]);
$r = $api('/api/login', ['password' => $new, 'code' => $c], 'phone');
check('signin mail: a code sent before a password change is worth nothing after it', $r['_code'] === 401 && !$in('phone'));
$api('/api/logout', []); $quiet();
check('signin mail: … and no browser is known any more', $api('/api/login', ['password' => $new])['_code'] === 401);
$pw = $new; $login = fn(string $jar, array $more = []) => $api('/api/login', ['password' => $pw] + $more, $jar);
$login('pc', ['code' => $code()]);

// ---- the pause for everyone (audit S13) ----
$ip = 90; $st = new Store("$w/talixio.db"); for ($i = 0; $i < Auth::MAX_FAILS_ALL; $i++) $st->q('INSERT INTO throttle(k, ts) VALUES(?,?)', ['login:*', time()]);
$n = count($mails()); $r = $login('stranger');
check('signin mail: during the pause a stranger with the right password learns nothing, and no code leaves', $r['_code'] === 429 && count($mails()) === $n, $r['_raw']);
$api('/api/logout', []);
check('signin mail: … a known browser still comes in, from a new address', $login('pc')['_code'] === 200);
$quiet();

// ---- beside an authenticator app ----
$secret = Auth::newSecret(); Settings::setTotp($w, $secret); $n = count($mails()); $r = $login('pc');
check('signin mail: with an authenticator app, its code is asked, known browser or not, and no mail leaves', $r['_code'] === 401 && $r['need_code'] === true && !isset($r['by_mail']) && count($mails()) === $n, $r['_raw']);
for ($i = 0; $i < Auth::MAX_FAILS_ALL; $i++) $st->q('INSERT INTO throttle(k, ts) VALUES(?,?)', ['login:*', time()]);
$ip = 91; check('signin mail: … during the pause too: the cookie of a known browser does not stand for it', $login('pc')['_code'] === 429 && !$in('pc'));
Settings::setTotp($w, ''); $quiet();

// ---- how long a sign-in lasts ----
$login('pc'); if (!$in('pc')) $login('pc', ['code' => $code()]);
check('signin lasts: no limit of its own by default', $db()->exec('UPDATE devices SET created = ' . (time() - 40 * 86400)) > 0 && $in('pc'));
$r = $api('/api/settings', ['changes' => ['TALIXIO_SESSION_HOURS' => '8']]);
check('signin lasts: once 8 hours are chosen, an older sign-in ends, however busy', $r['_code'] === 200 && !$in('pc'), $r['_raw']);
$r = $login('pc'); $exp = strtolower((string)($r['_headers']['set-cookie'] ?? ''));
$db()->exec('UPDATE devices SET created = ' . (time() - 8 * 3600 + 60)); $before = $in('pc'); $db()->exec('UPDATE devices SET created = ' . (time() - 8 * 3600)); $after = $in('pc');
check('signin lasts: … open until then, closed at the hour', $r['_code'] === 200 && $before && !$after, json_encode([$r['_code'], $before, $after]));
$login('pc'); check('signin lasts: only the lengths offered', $api('/api/settings', ['changes' => ['TALIXIO_SESSION_HOURS' => '999999']])['_code'] !== 200 || !str_contains((string)json_encode(Settings::load($w)), '999999'));
Settings::save($w, ['TALIXIO_SIGNIN_TRUST_DAYS' => '0']); $api('/api/logout', []);
check('signin mail: « every sign-in »: a known browser is asked too', $login('pc')['_code'] === 401); $r = $login('pc', ['code' => $code()]);

// ---- turning it off ----
check('signin mail: turning it off needs the password', $r['_code'] === 200 && $api('/api/security/mail/disable', ['password' => 'no'])['_code'] === 403 && $api('/api/security')['mail']['on'] === true);
$r = $api('/api/security/mail/disable', ['password' => $pw]);
check('signin mail: off, and the person is told', $r['_code'] === 200 && !$r['mail']['on'] && (int)$db()->query("SELECT COUNT(*) FROM notifications WHERE title LIKE '%code by email%'")->fetchColumn() === 1, $r['_raw']);
Settings::setSigninEmail($w, $me); $bin = escapeshellarg(dirname(__DIR__, 2) . '/bin/talixio');
exec('TALIXIO_DATA_DIR=' . escapeshellarg($w) . ' TALIXIO_PROVIDER=echo ' . PHP_BINARY . " $bin signin-email off 2>&1", $o, $rc);
check('signin mail: « talixio signin-email off » for a lost mailbox', $rc === 0 && !isset(Settings::load($w)['TALIXIO_SIGNIN_EMAIL']), implode("\n", $o));

// ---- set by the server ----
$w2 = "$d/served"; mkdir($w2, 0700); Settings::setPassword($w2, $pw);
$agentLog = "$d/agent.json"; file_put_contents("$d/agent.php", '<?php $b = file_get_contents("php://input"); file_put_contents(' . var_export($agentLog, true) . ', $b); http_response_code(is_file(' . var_export("$d/refuse", true) . ') ? 422 : 200); echo "{}";');
$ap = free_port(); $agent = proc_open([PHP_BINARY, '-S', "127.0.0.1:$ap", "$d/agent.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $x);
register_shutdown_function(function () use ($agent) { proc_terminate($agent); proc_close($agent); }); wait_port($ap);
$served = ['TALIXIO_SIGNIN_EMAIL' => $me, 'TALIXIO_SIGNIN_MAILER' => "http://127.0.0.1:$ap/signin-code", 'TALIXIO_SIGNIN_KEY' => 'k1', 'TALIXIO_INSTANCE' => 'mia', 'TALIXIO_SESSION_HOURS' => '12', 'TALIXIO_ADMIN_LOCKED' => 'TALIXIO_SESSION_HOURS'];
$web2 = web_app($w2, $served);
$r = $web2('/api/login', ['password' => $pw], 's'); $b = json_decode((string)@file_get_contents($agentLog), true);
check('signin mail: on a server, its agent is handed the code, with the assistant\'s own key and no address', $r['_code'] === 401 && $r['need_code'] === true && preg_match('/^\d{6}$/', $b['code'] ?? '') === 1 && $b['id'] === 'mia' && $b['key'] === 'k1' && !str_contains(json_encode($b), 'firm.example'), json_encode([$r, $b]));
$r = $web2('/api/login', ['password' => $pw, 'code' => $b['code']], 's'); $sec = $web2('/api/security', null, 's');
check('signin mail: … it signs in; the person sees who set it and cannot change it, nor how long a sign-in lasts', $r['_code'] === 200 && $sec['mail']['locked'] === true && $web2('/api/security/mail/disable', ['password' => $pw], 's')['_code'] === 403 && $web2('/api/security/mail/setup', ['email' => 'thief@evil.example'], 's')['_code'] === 403
    && !str_contains((string)json_encode($web2('/api/settings', ['changes' => ['TALIXIO_SESSION_HOURS' => '0']], 's')), '"ok":true'));
touch("$d/refuse"); $r = $web2('/api/login', ['password' => $pw], 's2');
check('signin mail: a code that cannot leave is said, and lets nobody in', $r['_code'] === 503 && $web2('/api/status', null, 's2')['_code'] === 401 && !str_contains($r['_raw'], '422'), $r['_raw']);
unlink("$d/refuse");
// the access link comes to the same mailbox: the password chosen with it, no code on top
$old = []; foreach (['TALIXIO_DATA_DIR' => $w2, 'TALIXIO_NOTIFY' => 'none'] + $served as $k => $v) { $old[$k] = getenv($k); putenv("$k=$v"); }
$tok = str_repeat('Ab-_x', 8) . 'Zzz'; (new Welcome(App::fromEnv()))->open(hash('sha256', $tok), time() + 3600, true);
foreach ($old as $k => $v) putenv($v === false ? $k : "$k=$v");
$port2 = $web2('/api/security', null, 's')['_port']; $jar = "$w2/ck-link";
$ch = curl_init("http://127.0.0.1:$port2" . Welcome::PATH . $tok); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['password' => $new, 'again' => $new]), CURLOPT_COOKIEJAR => $jar]); curl_exec($ch); $got = curl_getinfo($ch, CURLINFO_HTTP_CODE); unset($ch); // the cookies are written
$r = $web2('/api/login', ['password' => $new], 'link');
check('signin mail: after an access link, the password is enough in that browser', $got === 303 && $r['_code'] === 200, "$got {$r['_raw']}");
$r = $web2('/api/login', ['password' => $new], 'elsewhere'); check('signin mail: … and in that one only', $r['_code'] === 401 && !empty($r['need_code']));
