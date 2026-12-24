<?php
declare(strict_types=1);
// 1.254.0: the manager of a firm without an authenticator app: the password, then a code by email, open the changes of their page
// (src/Web/ManagerCode.php). The attacks replayed: an open session alone, the password alone, a sign-in code used here and this one
// used at sign-in, another browser, a code too old or used twice, guesses, a password changed meanwhile.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Auth, JsonFile, MailCode, ManagerCode, Settings};

$d = test_dir('manager_code'); $pw = 'a-long-password-123'; $me = 'mia@firm.example';
$port = free_port(); $log = "$d/smtp.log";
$smtp = proc_open([PHP_BINARY, dirname(__DIR__) . '/fakes/smtp.php', (string)$port, $log, '60'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $x);
register_shutdown_function(function () use ($smtp) { proc_terminate($smtp); proc_close($smtp); });
wait_port($port);
$w = "$d/data"; mkdir($w, 0700); Settings::setPassword($w, $pw);
$web = web_app($w, ['TALIXIO_COLLEAGUES' => '1', 'TALIXIO_SMTP_HOST' => '127.0.0.1', 'TALIXIO_SMTP_PORT' => (string)$port, 'TALIXIO_SMTP_SECURITY' => 'none', 'TALIXIO_EMAIL_FROM' => 'assistant@firm.example']);
$api = fn(string $path, ?array $b = null, string $jar = 'pc') => $web($path, $b, $jar);
$subjects = function () use ($log): array { usleep(150000); preg_match_all('/^Subject: (.*)$/m', (string)@file_get_contents($log), $m); return $m[1]; };
$code = function () use ($subjects): string { $m = $subjects(); return preg_match('/\d{6}/', (string)end($m), $x) ? $x[0] : ''; };
$wrong = fn(string $c) => $c === '000000' ? '111111' : '000000';
$quiet = fn() => (new PDO("sqlite:$w/talixio.db"))->exec('DELETE FROM throttle');
$enter = function (string $jar, string $pw) use ($api, $code) { $api('/api/login', ['password' => $pw], $jar); return $api('/api/login', ['password' => $pw, 'code' => $code()], $jar)['_code'] === 200; };
/** Moves a moment kept in a browser's session into the past. */
$age = function (string $jar, string $key, int $s) use ($w) {
    preg_match('/\ttalixio\t(\S+)/', (string)file_get_contents("$w/ck-$jar"), $m); $f = "$w/sessions/sess_{$m[1]}";
    file_put_contents($f, preg_replace_callback('/"' . $key . '";i:(\d+)/', fn($x) => "\"$key\";i:" . ((int)$x[1] - $s), (string)file_get_contents($f)));
};
$file = "$w/colleagues/requests.json"; $asked = fn() => count(JsonFile::read($file));
$ann = ['do' => 'add', 'name' => 'Ann Lee', 'email' => 'ann@firm.example', 'lang' => 'fr'];
$new = fn(int $i) => ['email' => "p$i@firm.example"] + $ann;
$send = fn(string $jar = 'pc', ?string $p = null) => $api('/api/colleagues/code', ['password' => $p ?? $pw], $jar);

$api('/api/login', ['password' => $pw]);
check('manager code: with a password alone, neither the page nor its code', $api('/api/colleagues')['code'] === '' && $send()['_code'] === 403 && $api('/api/colleagues', $ann)['_code'] === 403 && $subjects() === []);
Settings::setSigninEmail($w, $me);
check('manager code: signed in with a code by email, it is asked by email here too', $enter('pc', $pw) && ($p = $api('/api/colleagues'))['code'] === 'mail' && $p['open'] === false);
$signin = $code(); $n = count($subjects());
check('manager code: an open session is not enough, nor the sign-in code just used', $api('/api/colleagues', $ann)['_code'] === 403 && $api('/api/colleagues', ['code' => $signin] + $ann)['_code'] === 403 && $asked() === 0);
check('manager code: no code leaves without the password', $send('pc', 'wrong')['_code'] === 403 && $send('pc', '')['_code'] === 403 && $send('stranger')['_code'] === 401 && count($subjects()) === $n);
$quiet(); $r = $send(); $c = $code();
check('manager code: with it, one leaves to the address on file; the page is told neither', $r['_code'] === 200 && count($subjects()) === $n + 1 && $r['sent'] === 'm•••@firm.example' && !str_contains($r['_raw'], $c), $r['_raw']);
$s = $subjects(); check('manager code: the mail says what it is for', !str_contains((string)end($s), 'sign-in') && str_contains((string)end($s), 'your people'), (string)end($s));
check('manager code: useless at sign-in and in another browser', $api('/api/login', ['password' => $pw, 'code' => $c], 'thief')['_code'] === 401 && $enter('other', $pw) && $api('/api/colleagues', ['code' => $c] + $ann, 'other')['_code'] === 403 && $asked() === 0);
$quiet();
$r = $api('/api/colleagues', ['name' => ''] + ['code' => $c] + $ann);
check('manager code: a mistake in the form does not use it', $r['_code'] === 400 && $api('/api/colleagues')['open'] === false);
check('manager code: a wrong one is refused', $api('/api/colleagues', ['code' => $wrong($c)] + $ann)['_code'] === 403 && $asked() === 0);
$r = $api('/api/colleagues', ['code' => $c] + $ann);
check('manager code: the right one is taken, and the page stays open here for the next change', $r['_code'] === 200 && $r['open'] === true && $asked() === 1 && $api('/api/colleagues', $new(1))['_code'] === 200 && $asked() === 2, $r['_raw']);
check('manager code: … in this browser only', $api('/api/colleagues', $new(2), 'other')['_code'] === 403 && $api('/api/colleagues', null, 'other')['open'] === false);
$age('pc', 'until', ManagerCode::OPEN);
check('manager code: closed after ten minutes, and the used code opens nothing', $api('/api/colleagues')['open'] === false && $api('/api/colleagues', ['code' => $c] + $new(2))['_code'] === 403 && $asked() === 2);
$quiet(); $send(); $c = $code(); $age('pc', 'sent', MailCode::TTL + 1);
check('manager code: too old, it is worth nothing', $api('/api/colleagues', ['code' => $c] + $new(2))['_code'] === 403);
$quiet(); $send(); $c = $code(); for ($i = 0; $i < Auth::MAX_FAILS; $i++) $api('/api/colleagues', ['code' => $wrong($c)] + $new(2));
check('manager code: guessing locks, as at sign-in, for the next code too', $api('/api/colleagues', ['code' => $c] + $new(2))['_code'] === 429 && $send()['_code'] === 429 && $asked() === 2);
$quiet(); $send(); $c = $code(); $r = $api('/api/colleagues', ['code' => $c] + $new(2)); $next = 'another-long-password';
$api('/api/settings/password', ['current' => $pw, 'new' => $next]);
check('manager code: a password change closes the page', $r['open'] === true && $api('/api/colleagues')['open'] === false && $api('/api/colleagues', $new(3))['_code'] === 403);

// ---- with an authenticator app, its code each time ----
$quiet(); $send('pc', $next); $api('/api/colleagues', ['code' => $code()] + $new(3)); $n = $asked();
Settings::setTotp($w, Auth::newSecret());
$quiet(); $totp = Settings::load($w)['TALIXIO_TOTP_SECRET'] ?? '';
if (($left = 30 - time() % 30) < 5) sleep($left);
$api('/api/login', ['password' => $next, 'code' => Auth::totp($totp, intdiv(time(), 30) - 1)]);
$p = $api('/api/colleagues'); $r = $send('pc', $next);
check('manager code: with an authenticator app no code by email, and no open page', $p['code'] === 'app' && $p['open'] === false && $r['_code'] === 403 && $api('/api/colleagues', $new(4))['_code'] === 403 && $asked() === $n, $r['_raw']);
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
