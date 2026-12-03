<?php
declare(strict_types=1);
// 1.72.3: one agent token per machine, issued at install and revocable one by one on the board. Before, every machine
// shared one token (kv agents.token): a leaked script from one machine spoke for all of them, and the only way out was
// a new token for every machine at once. The hook and the listener also put the token on curl's command line
// (-H "Authorization: Bearer $T"), where ps shows it to every user of the machine. Now it is read from a file of its
// own (mode 600) and handed to curl as -H @file. The old shared token keeps working until the owner revokes it, and
// the board shows which machines still use it. An install command is refused over plain http, except on loopback.
require_once __DIR__ . '/../helpers.php';
use Talixio\{AgentHub, App};

$d = test_dir('agent-tokens');
$dw = "$d/w"; @mkdir($dw, 0777, true);
$web = web_app($dw, ['TALIXIO_WEB_PASSWORD' => 'pw']);
$port = (int)(new ReflectionFunction($web))->getStaticVariables()['port'];
putenv("TALIXIO_DATA_DIR=$dw"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv("TALIXIO_PUBLIC_URL=http://127.0.0.1:$port");
$app = App::fromEnv(); $app->cfg->notify = [];
$hub = $app->agentHub();
$web('/api/login', ['password' => 'pw']);

$sh = function (string $cmd, string $home, array $env = []) {
    $p = proc_open(['sh', '-c', $cmd], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, null,
        $env + ['HOME' => $home, 'PATH' => getenv('PATH')]);
    $o = stream_get_contents($pp[1]); $e = stream_get_contents($pp[2]);
    return [proc_close($p), $o, $e];
};
$hook = fn(string $bearer, string $sid, string $machine = 'box') => $web('/api/agents/hook?agent=claude-code', ['session_id' => $sid, 'hook_event_name' => 'SessionStart', 'cwd' => '/w'],
    'm', '', ['Authorization: Bearer ' . $bearer, 'X-Talixio-Machine: ' . $machine]);

// the old shared token, as an install from before 1.72.3 left it: it keeps working, and the board sees who still uses it
$shared = $hub->token();
check('agent tokens: the old shared token still works until it is revoked', ($hook($shared, 'old1', 'old-box')['_code'] ?? 0) === 200 && $hub->get('claude-code:old1') !== null);
$b = $web('/api/agents');
check('agent tokens: the board shows the shared token and the machines still using it', ($b['shared']['active'] ?? null) === true
    && in_array('old-box', array_column($b['shared']['machines'] ?? [], 'machine'), true), json_encode($b['shared'] ?? null));

// a machine installed now gets a token of its own, in a file only it can read
$r = $web('/api/agents/install-code', ['machine' => 'alpha', 'listener' => true]);
$home = "$d/home"; @mkdir($home, 0777, true);
[$rc, $o, $e] = $sh($r['command'] ?? 'false', $home, ['TALIXIO_MERGE' => 'python3']);
$auth = (string)@file_get_contents("$home/.talixio/agent.auth");
$tok = preg_match('/^Authorization: Bearer ([0-9a-f]{48})\n$/', $auth, $mm) ? $mm[1] : '';
check('agent tokens: the install saves a token of its own in ~/.talixio/agent.auth, yours only', $rc === 0 && $tok !== '' && $tok !== $shared
    && (fileperms("$home/.talixio/agent.auth") & 0777) === 0600 && !is_file("$home/.talixio/agent.env"), "$rc $o $e $auth");
check('agent tokens: the token is in neither script', $tok !== '' && !str_contains((string)file_get_contents("$home/.talixio/agent-hook.sh"), $tok)
    && !str_contains((string)file_get_contents("$home/.talixio/agent-listen.sh"), $tok));
check('agent tokens: a machine token works, and names the machine whatever the header says', ($hook($tok, 'new1', 'someone-else')['_code'] ?? 0) === 200
    && ($hub->get('claude-code:new1')['machine'] ?? '') === 'alpha');
// the installed hook reaches the board, and curl never sees the token on its command line: a curl that records its arguments
$bin = "$d/bin"; @mkdir($bin);
file_put_contents("$bin/curl", "#!/bin/sh\nprintf '%s\\n' \"\$@\" >> \"$d/argv.txt\"\nfor a in \"\$@\"; do case \"\$a\" in @/*) cat \"\${a#@}\" >> \"$d/headers.txt\" ;; esac; done\nexec " . trim((string)shell_exec('command -v curl')) . " \"\$@\"\n");
chmod("$bin/curl", 0755);
$sh("printf '%s' '{\"session_id\":\"inst2\",\"hook_event_name\":\"Stop\",\"cwd\":\"/w\",\"last_assistant_message\":\"done\"}' | TALIXIO_WAIT=1 sh \"\$HOME/.talixio/agent-hook.sh\" event", $home, ['PATH' => "$bin:" . getenv('PATH')]);
$argv = (string)@file_get_contents("$d/argv.txt");
check('agent tokens: the installed hook reaches the board with its token, read from the file', $hub->get('claude-code:inst2') !== null && str_contains((string)@file_get_contents("$d/headers.txt"), $tok), $argv);
check('agent tokens: the token is never on curl\'s command line (ps shows it)', $argv !== '' && !str_contains($argv, $tok) && !str_contains($argv, 'Bearer'), $argv);
// a script downloaded by hand carries a token of its own; it hands it to curl through a private file too
@unlink("$d/argv.txt"); @unlink("$d/headers.txt");
$dl = $web('/api/agents/hook.sh?machine=beta');
file_put_contents("$d/hand-hook.sh", $dl['_raw']);
$tokB = preg_match("/^T='([0-9a-f]{48})'$/m", $dl['_raw'], $mm) ? $mm[1] : '';
$sh("printf '%s' '{\"session_id\":\"hand1\",\"hook_event_name\":\"SessionStart\",\"cwd\":\"/w\"}' | sh \"$d/hand-hook.sh\" event", "$d/home-empty", ['PATH' => "$bin:" . getenv('PATH')]);
$argv = (string)@file_get_contents("$d/argv.txt");
check('agent tokens: a script downloaded by hand has a machine token of its own, kept off the command line', $tokB !== '' && $tokB !== $tok && $tokB !== $shared
    && ($hub->get('claude-code:hand1')['machine'] ?? '') === 'beta' && $argv !== '' && !str_contains($argv, $tokB), $argv);
// the script text: every curl reads the header from a file, none names the token
foreach (['agent-hook.sh', 'agent-listen.sh'] as $f) {
    $txt = (string)file_get_contents(dirname(__DIR__, 2) . "/deploy/$f");
    $curls = array_filter(explode("\n", $txt), fn($l) => preg_match('/\bcurl\s/', $l) && !preg_match('/^\s*#/', $l));
    check("agent tokens: $f gives curl the header from a file, never the token itself", count($curls) >= 3
        && !preg_match('/Bearer \$|\$T\b|\$\{T\}|\$TALIXIO_TOKEN/', implode("\n", $curls)) && count(array_filter($curls, fn($l) => str_contains($l, '-H @"$AUTH"'))) === count($curls), implode("\n", $curls));
}

// revoked one by one on the board: that machine is refused, the others go on
$b = $web('/api/agents');
$row = array_values(array_filter($b['tokens'] ?? [], fn($t) => $t['machine'] === 'alpha'))[0] ?? null;
check('agent tokens: the board lists each machine token, never the token itself', $row !== null && !str_contains($b['_raw'], $tok) && !str_contains($b['_raw'], $tokB)
    && in_array('beta', array_column($b['tokens'], 'machine'), true), json_encode($b['tokens'] ?? null));
$rv = $web('/api/agents/tokens/revoke', ['id' => $row['id'] ?? 0]);
check('agent tokens: a revoked machine token is refused', ($rv['_code'] ?? 0) === 200 && ($hook($tok, 'new2')['_code'] ?? 0) === 401 && $hub->get('claude-code:new2') === null);
check('agent tokens: the other machines go on', ($hook($tokB, 'hand2')['_code'] ?? 0) === 200 && ($hook($shared, 'old2', 'old-box')['_code'] ?? 0) === 200);
check('agent tokens: a revoked token is gone from the list', !in_array('alpha', array_column($web('/api/agents')['tokens'] ?? [], 'machine'), true));

// the shared token, revoked by the owner: refused from then on, and never made again
$rv = $web('/api/agents/shared/revoke', []);
$b = $web('/api/agents');
check('agent tokens: once revoked, the shared token is refused', ($rv['_code'] ?? 0) === 200 && ($hook($shared, 'old3', 'old-box')['_code'] ?? 0) === 401
    && ($b['shared']['active'] ?? null) === false && $b['connected'] === true, json_encode($b['shared'] ?? null));
$app2 = App::fromEnv(); $app2->agentHub()->board(); $app2->agentHub()->installCode('gamma', false);
check('agent tokens: the shared token is not made again', $app2->agentHub()->token() === '' && !$app2->agentHub()->authorized('')
    && ($hook($shared, 'old4', 'old-box')['_code'] ?? 0) === 401);
check('agent tokens: the old route that renewed the shared token is gone', ($web('/api/agents/token', [])['_code'] ?? 0) === 404);

// over plain http, no install command (the token would cross the network in clear); loopback is fine
$app->cfg->publicUrl = 'http://talixio.example.com';
$err = '';
try { $hub->installCode('delta', false); } catch (\InvalidArgumentException $x) { $err = $x->getMessage(); }
check('agent tokens: no install command over plain http', str_contains($err, 'https'), $err);
$err = '';
try { $hub->script('delta'); } catch (\InvalidArgumentException $x) { $err = $x->getMessage(); }
check('agent tokens: no script with a token over plain http either', str_contains($err, 'https'), $err);
foreach (['ftp://talixio.example.com' => false, 'https://talixio.example.com' => true, 'http://localhost:8080' => true, 'http://[::1]:8080' => true, 'http://127.0.0.1' => true, 'http://127.0.0.1.example.com' => false] as $u => $ok) {
    $app->cfg->publicUrl = $u; $c = '';
    try { $c = $hub->installCode('delta', false)['command']; } catch (\InvalidArgumentException) {}
    check("agent tokens: install command for $u: " . ($ok ? 'given' : 'refused'), ($c !== '') === $ok, $c);
    if ($u === 'https://talixio.example.com') check('agent tokens: the https command keeps curl on https', str_contains($c, "--proto '=https'"), $c);
}
@mkdir("$d/w2", 0777, true);
$web2 = web_app("$d/w2", ['TALIXIO_WEB_PASSWORD' => 'pw', 'TALIXIO_PUBLIC_URL' => 'http://talixio.example.com']);
$web2('/api/login', ['password' => 'pw']);
$r = $web2('/api/agents/install-code', ['machine' => 'delta', 'listener' => false]);
check('agent tokens: the board says why there is no command over http', ($r['_code'] ?? 0) === 400 && !isset($r['command']) && str_contains((string)($r['error'] ?? ''), 'https'), $r['_raw']);

// what the owner reads
$v = (string)file_get_contents(dirname(__DIR__, 2) . '/CHANGELOG.md');
check('agent tokens: the version note tells the owner to reinstall each machine, then revoke the shared token', str_contains($v, '## 1.72.3 (')
    && preg_match('/## 1\.72\.3 .*?reinstall.*?Revoke the shared token/s', $v) === 1);
foreach (['English/Using Talixio/Pilotage.md' => ['token of its own', 'Revoke the shared token'], 'Français/Utilisation/Pilotage.md' => ['jeton à elle', 'Révoquer le jeton partagé']] as $f => $words) {
    $t = (string)@file_get_contents(dirname(__DIR__, 2) . "/docs/faq/$f");
    check("agent tokens: the FAQ ($f) explains it", $t !== '' && !array_filter($words, fn($w) => !str_contains($t, $w)), $f);
}
