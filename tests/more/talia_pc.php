<?php
declare(strict_types=1);
// 1.205.0 (J4-1): Talia's ears on a PC (desktop/talia_pc.py): paired as a device with the code the app shows (no
// password kept), one spoken turn against the real server, and a wrong or used code refused.
require_once __DIR__ . '/../helpers.php';

if (!need('python3', 'Talia on the PC')) return;
$d = test_dir('talia-pc');
$web = web_app($d, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$web('/api/login', ['password' => 'a-long-password-123']);
$pc = function (array $args, array $env = []) use ($d): array {
    $p = proc_open(array_merge(['python3', '-I', dirname(__DIR__, 2) . '/desktop/talia_pc.py'], $args), [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null,
        $env + ['APPDATA' => "$d/pc", 'PATH' => getenv('PATH'), 'HOME' => "$d/pc"]);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    return [proc_close($p), $out];
};
@mkdir("$d/pc", 0700, true);
$base = 'http://127.0.0.1:' . $web('/api/status')['_port'];
[$code, $out] = $pc(['--say', 'bonjour']);
check('talia pc: not paired, it says how to pair', $code !== 0 && str_contains($out, 'talia-pc pair'), $out);
// 1.265.0: a wrong address is told, before the code is sent, and nothing of it is kept
$wrong = test_dir('talia-pc-wrong'); file_put_contents("$wrong/r.php", '<?php file_put_contents(__DIR__ . "/hits.txt", $_SERVER["REQUEST_METHOD"] . " " . $_SERVER["REQUEST_URI"] . "\n", FILE_APPEND); echo "<!doctype html><title>Talixio</title>";');
$wport = free_port(); $wp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$wport", "$wrong/r.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $wpp); wait_port($wport);
[$code, $out] = $pc(['pair', "http://127.0.0.1:$wport", 'a-one-use-code']);
$hits = (string)file_get_contents("$wrong/hits.txt");
check('talia pc: an address that is no assistant is refused, the code not sent', $code !== 0 && str_contains($out, 'not a Talixio assistant') && str_contains($hits, 'GET /manifest.json') && !str_contains($hits, 'POST'), $out . $hits);
proc_terminate($wp); proc_close($wp);
[$code, $out] = $pc(['pair', "http://127.0.0.1:$wport", 'a-one-use-code']);
check('talia pc: nothing answers there: said in words, no traceback, and no address kept', $code !== 0 && str_contains($out, 'does not answer') && !str_contains($out, 'Traceback') && !is_file("$d/pc/Talia/config.json"), $out);
$devs = new Talixio\Devices(new Talixio\Store(test_dir('talia-pc-codes') . '/t.db'));
$codes = array_map(fn() => $devs->pair('', 'x')['token'], range(1, 400));
check('talia pc: no code begins with « - », which would be read as an option', !preg_grep('/^-/', $codes));
$code1 = $web('/api/devices/pair', [])['token'] ?? '';
[$code, $out] = $pc(['pair', " $base/#talia", $code1]); // copied with what follows it
check('talia pc: paired with the code the app shows', $code === 0 && str_contains($out, 'connected to'), $out);
check('talia pc: the session is kept in the profile folder, readable by its owner only, and no password', is_file("$d/pc/Talia/cookies.txt")
    && (fileperms("$d/pc/Talia/cookies.txt") & 0o077) === 0 && !str_contains((string)file_get_contents("$d/pc/Talia/config.json"), 'password'));
$devs = $web('/api/devices')['devices'] ?? [];
check('talia pc: it shows among the devices (and can be signed out there)', count($devs) >= 2 && (bool)array_filter($devs, fn($x) => ($x['via'] ?? '') === 'pair'), json_encode($devs));
[$code, $out] = $pc(['--say', 'bonjour Talia']);
check('talia pc: one spoken turn: the answer comes back and its time is shown', $code === 0 && str_contains($out, '« bonjour Talia »') && str_contains($out, 'answered in'), $out);
// 1.309.0: a terminal that is no Windows console (MobaXterm) takes cp1252: « → » or an emoji stopped the program
$old = proc_open(['python3', '-I', '-c', 'import runpy, sys; sys.stdout.reconfigure(encoding="cp1252", errors="strict"); sys.argv = ["talia-pc", "--say", "vers → 🎤"]; runpy.run_path("' . dirname(__DIR__, 2) . '/desktop/talia_pc.py", run_name="__main__")'],
    [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $op, null, ['APPDATA' => "$d/pc", 'PATH' => getenv('PATH'), 'HOME' => "$d/pc"]);
$out = stream_get_contents($op[1]) . stream_get_contents($op[2]);
check('talia pc: what the terminal cannot show is replaced, and the program goes on', proc_close($old) === 0 && str_contains($out, 'vers -> >') && str_contains($out, 'answered in'), $out);
[$code, $out] = $pc(['pair', $base, $code1]);
check('talia pc: a used code is refused', $code !== 0 && str_contains($out, 'already used'), $out);

// 1.309.0: in French on a French PC; signed out, it says so; nobody to type an address: it ends, without a traceback
$fr = $pc(['--say', 'bonjour'], ['LANG' => 'fr_FR.UTF-8']);
$id = array_values(array_filter($web('/api/devices')['devices'], fn($x) => ($x['via'] ?? '') === 'pair'))[0]['id'];
$web("/api/devices/$id/revoke", []);
[$code, $out] = $pc(['--say', 'bonjour'], ['LANG' => 'fr_FR.UTF-8']);
check('talia pc: in French, and signed out from the devices it says how to connect again', $fr[0] === 0 && $code === 1 && str_contains($out, 'a été déconnecté de votre assistant') && str_contains($out, 'talia-pc pair'), $out);
@unlink("$d/pc/Talia/config.json");
[$code, $out] = $pc([], ['LANG' => 'fr_FR.UTF-8']);
check('talia pc: the first time it asks for the address in words, not with a usage line', $code === 1 && str_contains($out, 'Adresse de votre assistant') && !str_contains($out, 'usage') && !str_contains($out, 'Traceback'), $out);

// « --check »: what works on this PC, one line each, whatever fails before
[$code, $out] = $pc(['--check'], ['LANG' => 'fr_FR.UTF-8']);
check('talia pc: --check says line by line what is missing, without a traceback', $code === 1 && str_contains($out, '✗ Assistant: pas connecté') && str_contains($out, 'Voix: OK') && !str_contains($out, 'Traceback'), $out);
file_put_contents("$d/pc/Talia/config.json", '{broken');
[$code, $out] = $pc([], ['LANG' => 'fr_FR.UTF-8']);
check('talia pc: whatever stops it is said in words', $code === 1 && str_contains($out, 'Erreur') && !str_contains($out, 'Traceback'), $out);

// 1.311.1: what the microphone gives, sentence by sentence
exec('LANG=C.UTF-8 python3 ' . escapeshellarg(dirname(__DIR__) . '/talia_pc_listen.py') . ' 2>&1', $lines, $code);
$listened = array_filter($lines, fn($l) => str_starts_with($l, 'ok   ') || str_starts_with($l, 'FAIL '));
foreach ($listened as $l) check(substr($l, 5), str_starts_with($l, 'ok'), $l);
check('talia pc: the listening tests ran to the end', $code === 0 && count($listened) === 12, implode("\n", $lines));
