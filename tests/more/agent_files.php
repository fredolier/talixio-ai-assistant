<?php
declare(strict_types=1);
// 1.47.0: a coding agent sends a file it made (an HTML report, a PDF, a picture) to the board. It lands in the library
// (/Agents/<project>, by kind since 1.290.0), shows in the session's thread with Open and Download, and the assistant sees it in the thread.
// The hook script's own "send" mode is run for real against a real server.
require_once __DIR__ . '/../helpers.php';
use Talixio\{AgentFiles, AgentHub, App, FileRepository, Preview};

$d = test_dir('agent-files');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$hub = $app->agentHub();
$tmp = function (string $bytes) use ($d) { $f = tempnam($d, 'up'); file_put_contents($f, $bytes); return $f; };

[, $r] = $hub->event(['session_id' => 's1', 'hook_event_name' => 'SessionStart', 'cwd' => '/home/me/shop'], 'laptop');
[, $r] = $hub->event(['session_id' => 's1', 'hook_event_name' => 'Stop', 'cwd' => '/home/me/shop', 'last_assistant_message' => 'Report ready.'], 'laptop');
$seq = $r['seq'];

check('agent files: a file for an unknown session is refused', $hub->receiveFile('claude-code', 'nope', 'laptop', 'a.html', $tmp('<p>x</p>'))[0] === 404);
check('agent files: an empty file is refused', $hub->receiveFile('claude-code', 's1', 'laptop', 'a.html', $tmp(''))[0] === 400);
check('agent files: a file sent from another machine than the session\'s is refused', $hub->receiveFile('claude-code', 's1', 'desktop', 'a.html', $tmp('<p>x</p>'))[0] === 403);

$html = "<!doctype html><h1>Sales</h1><script>alert(1)</script>";
[$code, $out] = $hub->receiveFile('claude-code', 's1', 'laptop', 'report.html', $tmp($html));
$f = $app->files()->get((int)($out['file'] ?? 0));
check('agent files: the file is kept in the library, in /Agents/<project>/Pages, word for word', $code === 200 && $f && $f['folder'] === '/Agents/shop/Pages'
    && $f['name'] === 'report.html' && file_get_contents($f['path']) === $html, json_encode($out));
$ev = end($hub->thread('claude-code:s1')['events']);
$j = json_decode($ev['text'], true);
check('agent files: the thread shows it, from the agent', $ev['who'] === 'agent' && $ev['kind'] === 'file' && $j['file'] === (int)$f['id'] && $j['name'] === 'report.html', json_encode($ev));
check('agent files: it does not move the session on (a hook waiting for a reply keeps waiting)', $hub->get('claude-code:s1')['seq'] == $seq && $hub->wait('claude-code', 's1', 'reply', $seq, 'laptop')[0] === 204);
$tt = $hub->threadText('claude-code:s1');
check('agent files: the assistant sees the file in the thread, with its id for file_read', str_contains($tt, 'report.html') && str_contains($tt, 'file #' . $f['id']), $tt);
[, $out2] = $hub->receiveFile('claude-code', 's1', 'laptop', 'report.html', $tmp('<p>v2</p>'));
$fv = $app->files()->get((int)$out2['file']);
check('agent files: the same name again is a new version of the same file, the first one kept', $out2['file'] === (int)$f['id'] && $out2['again'] && $fv['name'] === 'report.html' && file_get_contents($fv['path']) === '<p>v2</p>'
    && count($vs = $app->files()->versions((int)$f['id'])) === 1 && file_get_contents($app->files()->version((int)$f['id'], (int)$vs[0]['id'])['path']) === $html, json_encode($out2));
$logged = fn() => count(array_filter($hub->thread('claude-code:s1')['events'], fn($e) => $e['kind'] === 'file'));
$n = $logged(); [$code, $o2] = $hub->receiveFile('claude-code', 's1', 'laptop', 'report.html', $tmp('<p>v2</p>'));
check('agent files: the same bytes again: accepted, nothing more to show', $code === 200 && $o2['new'] === false && $o2['name'] === 'report.html' && $logged() === $n);
[, $o2] = $hub->receiveFile('claude-code', 's1', 'laptop', 'Home.PNG', $tmp('png'));
check('agent files: a picture goes with the captures', $o2['folder'] === '/Agents/shop/Captures');
$app->fileRepository()->set((int)$o2['file'], ['changed_by' => 'you']);
[, $o3] = $hub->receiveFile('claude-code', 's1', 'laptop', 'Home.PNG', $tmp('png2'));
check('agent files: a file the person changed is theirs: the agent\'s goes beside', $o3['file'] !== $o2['file'] && !$o3['again'] && $o3['name'] !== 'Home.PNG', json_encode($o3));
check('agent files: no project name leaves /Agents', AgentFiles::folder('../..', 'a.md') === '/Agents/agent/Documents' && !str_contains(AgentFiles::folder('a/../../b', 'a.md'), '/../') && AgentFiles::folder('', 'x.HTM') === '/Agents/agent/Pages', AgentFiles::folder('a/../../b', 'a.md'));
// a session on my agent team's machines: read as someone else's words, its page still runs its own scripts in its sandbox
$hub->event(['session_id' => 't1', 'hook_event_name' => 'UserPromptSubmit', 'cwd' => '/fleet/shop', 'prompt' => 'Build the page', 'agent' => 'fleet'], 'fleet');
[$code, $o4] = $hub->receiveFile('fleet', 't1', 'fleet', 'maquette.html', $tmp('<p>x</p><script>1</script>'));
$f4 = $app->files()->get((int)($o4['file'] ?? 0));
check('agent files: what a session of the team makes is someone else\'s writing', $code === 200 && $f4['origin'] === 'session' && FileRepository::outside($f4) && $app->fileRepository()->namesGuestFile('see maquette.html') && !$app->files()->own((int)$f4['id']), json_encode($o4));
check('agent files: its page runs its scripts in /Agents only; a guest\'s or a mission\'s never does', Preview::scripted($f4) && !Preview::scripted(['folder' => '/Notes'] + $f4) && !Preview::scripted(['origin' => 'guest'] + $f4) && !Preview::scripted(['origin' => 'team'] + $f4));
[, $o5] = $hub->receiveFile('fleet', 't1', 'fleet', 'report.html', $tmp('<p>v3</p>'));
check('agent files: two sessions of one project share its folder', $o5['file'] === (int)$f['id'] && FileRepository::outside($app->files()->get((int)$f['id'])));
// 1.313.0: asked again for a file it had sent, the session sends the same bytes: they are seen again, once
$sent = fn(string $s, string $kind = 'file') => count(array_filter($hub->thread($s)['events'], fn($e) => $e['kind'] === $kind));
$say = function (string $s, string $prompt, string $answer, string $agent = 'fleet') use ($hub) {
    if ($prompt !== '') $hub->event(['session_id' => $s, 'hook_event_name' => 'UserPromptSubmit', 'cwd' => '/fleet/shop', 'prompt' => $prompt, 'agent' => $agent], 'fleet');
    if ($answer !== '') $hub->event(['session_id' => $s, 'hook_event_name' => 'Stop', 'cwd' => '/fleet/shop', 'last_assistant_message' => $answer, 'agent' => $agent], 'fleet');
};
$say('t3', 'Draw it', ''); $hub->receiveFile('fleet', 't3', 'fleet', 'ecran.html', $tmp('<p>e</p>')); $say('t3', '', 'Drawn.'); $say('t3', 'I did not see it, send it again', '');
$n = $sent('fleet:t3'); $hub->receiveFile('fleet', 't3', 'fleet', 'ecran.html', $tmp('<p>e</p>')); $hub->receiveFile('fleet', 't3', 'fleet', 'ecran.html', $tmp('<p>e</p>'));
check('agent files: the same file asked for again shows again, once, and is there to be looked at', $n === 1 && $sent('fleet:t3') === 2 && array_column($app->agentFiles()->toLookAt('fleet:t3'), 'name') === ['ecran.html'], (string)$sent('fleet:t3'));
$say('t3', '', "Je t'ai envoyé la maquette ecran.html.");
check('agent files: an answer whose file is here is left alone', $sent('fleet:t3', 'notice') === 0);
// 27/12: a session sent two files to the Claude app, said so, and nothing had arrived here
$say('t4', 'Envoie-moi les deux fichiers', "Je t'ai envoyé les deux fichiers : awaiting-form.html et request-states.html.");
$ev = $hub->thread('fleet:t4')['events']; $said = end($ev);
check('agent files: a file said sent that never arrived is told next to the answer', $sent('fleet:t4', 'notice') === 1 && $said['who'] === 'assistant' && str_contains($said['text'], 'none arrived here'), json_encode($said));
$say('t4', 'And now?', "Did not reach the assistant: a.html (file too large).\n\nJe t'ai envoyé le fichier a.html.");
$say('t5', 'Send it', 'I sent you the file.', 'claude-code');
check('agent files: not twice when the session says it, nor for an agent on the person\'s own computer', $sent('fleet:t4', 'notice') === 1 && $sent('claude-code:t5', 'notice') === 0);
foreach (["Je vous ai envoyé les captures.", "Je t’envoie le document.", "La page est en pièce jointe : le fichier maquette.html.", "I've sent you both files.", "The report was sent to you: q3.pdf.", 'I just attached the screenshots.'] as $yes) check("agent files: « $yes » says that a file was sent", AgentFiles::announced($yes));
foreach (["Je t'ai montré la page hier.", "Je t'enverrai le fichier demain.", "Je ne t'ai pas envoyé le fichier.", 'I will send you the file.', 'I have not sent you the file.', 'The form sent the page to the server.', "Je t'ai envoyé un message. La page marche.", 'Pushed three files.'] as $no) check("agent files: « $no » does not", !AgentFiles::announced($no));
$mine = array_values(array_filter($app->missions()->all(), fn($m) => $m['id'] === 'session-fleet:t1'))[0] ?? [];
check('agent files: the mission shows them, the newest first', array_column($mine['documents'] ?? [], 'name') === ['report.html', 'maquette.html'], json_encode($mine));
$app->missions()->file('session-fleet:t1', 'Vitrine');
[, $o6] = $hub->receiveFile('fleet', 't1', 'fleet', 'note.md', $tmp('# n'));
check('agent files: a session filed in another project puts its files there', $o6['folder'] === '/Agents/Vitrine/Documents', json_encode($o6));
$app->library()->deleteFile((int)$o6['file']);
check('agent files: one thrown away is no longer shown', !in_array('note.md', array_column($app->agentFiles()->made(['fleet:t1'])['fleet:t1'], 'name'), true) && $app->agentFiles()->made([]) === []);
[, $out3] = $hub->receiveFile('claude-code', 's1', 'laptop', '../../etc/passwd', $tmp('x'));
$f3 = $app->files()->get((int)$out3['file']);
check('agent files: a name with a path keeps only the name', $f3['folder'] === '/Agents/shop/Documents' && !str_contains($f3['name'], '/'), json_encode($f3));

// for real: the hook script's send mode, against a real server
$dw = "$d/w"; @mkdir($dw, 0777, true);
putenv("TALIXIO_DATA_DIR=$dw");
$wa = App::fromEnv(); $wa->cfg->notify = [];
$whub = $wa->agentHub();
$web = web_app($dw, ['TALIXIO_WEB_PASSWORD' => 'pw']);
$port = (int)(new ReflectionFunction($web))->getStaticVariables()['port'];
$sh = preg_replace("/^U=.*$/m", "U='http://127.0.0.1:$port'", $whub->script('laptop'));
$hookF = "$d/agent-hook.sh"; file_put_contents($hookF, $sh);
$runSh = function (array $args, string $stdin = '') use ($hookF) {
    $p = proc_open(['sh', $hookF, ...$args], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp);
    fwrite($pp[0], $stdin); fclose($pp[0]);
    $o = stream_get_contents($pp[1]); $e = stream_get_contents($pp[2]);
    return [proc_close($p), $o, $e];
};
[$rc, $o] = $runSh(['event'], json_encode(['session_id' => 'w1', 'hook_event_name' => 'SessionStart', 'cwd' => '/work/site']));
check('agent files: at session start, the hook tells the agent how to send a file, with its session id', $rc === 0 && str_contains($o, "$hookF send <file> w1"), $o);
[$rc, $o] = $runSh(['event'], json_encode(['session_id' => 'w1', 'hook_event_name' => 'UserPromptSubmit', 'prompt' => 'hi', 'cwd' => '/work/site']));
check('agent files: other events print nothing (their output would reach the agent)', $rc === 0 && $o === '', $o);
$pdf = "$d/Q3 résumé.pdf"; file_put_contents($pdf, "%PDF-1.4\n% test\n");
[$rc, $o, $e] = $runSh(['send', $pdf, 'w1']);
$sent = array_values(array_filter($wa->agentHub()->thread('claude-code:w1')['events'], fn($x) => $x['kind'] === 'file'));
$wf = $sent ? $wa->files()->get((int)json_decode($sent[0]['text'], true)['file']) : null;
check('agent files: "send" uploads the file, name and bytes kept, and says where it went', $rc === 0 && $wf && $wf['name'] === 'Q3 résumé.pdf'
    && $wf['folder'] === '/Agents/site/Documents' && file_get_contents($wf['path']) === file_get_contents($pdf) && str_contains($o, 'Q3 résumé.pdf'), "$rc $o $e");
[$rc, , $e] = $runSh(['send', "$d/missing.html", 'w1']);
check('agent files: a missing file is said, with a failing exit code', $rc !== 0 && str_contains($e, 'missing.html'), $e);
[$rc, , $e] = $runSh(['send', $pdf]);
check('agent files: without a session id it says what to give', $rc !== 0 && str_contains($e, 'session'), $e);
[$rc, , $e] = $runSh(['send', $pdf, 'nope']);
check('agent files: a refusal from Talixio is passed on, with a failing exit code', $rc !== 0 && str_contains($e, 'no such agent session'), $e);
$big = "$d/big.bin"; $h = fopen($big, 'w'); ftruncate($h, AgentHub::MAX_FILE + 1); fclose($h);
[$rc, $o, $e] = $runSh(['send', $big, 'w1']);
$kept = count(array_filter($wa->agentHub()->thread('claude-code:w1')['events'], fn($x) => $x['kind'] === 'file'));
// On FrankenPHP (CI, 1.72.13) the send exited 0: the answer was a 200 without the file's name. When it fails, the detail
// gives the answer's status line, headers and body (the same send, with curl keeping them) and the server log's last lines.
$bigOk = $rc !== 0 && str_contains($e, 'MB') && $kept === 1;
$bigWhy = "exit $rc, files $kept, out: $o, err: $e";
if (!$bigOk) {
    // 1.72.16 (the assessor): the same send twice, curl verbose (to see whether it sent Expect: 100-continue), with and
    // without that header; the server logs what it was announced and whether its output had started before the status
    foreach (['as sent' => '', 'without Expect' => "-H 'Expect:' "] as $how => $extra) {
        $dbg = "$d/agent-hook-debug.sh";
        file_put_contents($dbg, str_replace('code=$(curl -sS -m 300 -o "$out"', 'code=$(curl -v -sS -m 300 ' . $extra . '-D ' . escapeshellarg("$d/big.head") . ' -o ' . escapeshellarg("$d/big.body") . ' --stderr ' . escapeshellarg("$d/big.verbose"), $sh));
        @unlink("$d/big.head"); @unlink("$d/big.body"); @unlink("$d/big.verbose");
        $p = proc_open(['sh', $dbg, 'send', $big, 'w1'], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp);
        stream_get_contents($pp[1]); stream_get_contents($pp[2]); proc_close($p);
        $sentHead = implode(' ; ', preg_grep('/^> (POST|Expect|Content-Length|Content-Type)/i', file("$d/big.verbose", FILE_IGNORE_NEW_LINES) ?: []));
        $bigWhy .= " | $how: request: $sentHead | answer: " . trim((string)@file_get_contents("$d/big.head")) . ' | body: ' . mb_substr((string)@file_get_contents("$d/big.body"), 0, 500);
    }
    $bigWhy .= ' | server log: ' . implode(' / ', array_slice(preg_grep('/agents file|could not be sent|PHP |Warning|Fatal/i', file("$dw/web.log", FILE_IGNORE_NEW_LINES) ?: []), -12));
}
check('agent files: a file over the limit is refused, and nothing is kept', $bigOk, preg_replace('/\s*\r?\n\s*/', ' ; ', trim($bigWhy)));
// 1.72.19 (the assessor): a Log::info line reaches the server's log, on both servers (Log::warn: tests/more/servers.php)
check('agent files: the refusal is in the server log (a Log::info line)', str_contains((string)file_get_contents("$dw/web.log"), 'INFO agents file: refused, ' . (AgentHub::MAX_FILE + 1) . ' bytes announced'),
    substr((string)file_get_contents("$dw/web.log"), -400));
// 1.72.17: a 200 that does not name the file (the FrankenPHP answer above, or anything else in the way) is not a send:
// the hook says so and fails, instead of "Sent to Talixio: , in ."
$fakeDir = "$d/fake200"; @mkdir($fakeDir, 0777, true);
file_put_contents("$fakeDir/r.php", '<?php header("Content-Type: application/json"); echo "{\"ok\":true}";');
$fakePort = free_port();
$fake = proc_open([PHP_BINARY, '-S', "127.0.0.1:$fakePort", "$fakeDir/r.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $fpp);
wait_port($fakePort);
$fakeHook = "$d/agent-hook-fake.sh"; file_put_contents($fakeHook, preg_replace("/^U=.*$/m", "U='http://127.0.0.1:$fakePort'", $sh));
$p = proc_open(['sh', $fakeHook, 'send', $pdf, 'w1'], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp);
$fo = stream_get_contents($pp[1]); $fe = stream_get_contents($pp[2]); $frc = proc_close($p);
proc_terminate($fake); proc_close($fake);
check('agent files: a 200 that does not name the file is a failure, said as such', $frc !== 0 && !str_contains($fo, 'Sent to Talixio')
    && str_contains($fe, 'did not name the file'), "exit $frc, out: $fo, err: $fe");
$ch = curl_init("http://127.0.0.1:$port/api/agents/file?agent=claude-code&session=w1"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => 'x', CURLOPT_HTTPHEADER => ['X-Talixio-Name: a.txt', 'X-Talixio-Machine: laptop']]);
curl_exec($ch);
check('agent files: without the agents token, nothing is accepted', curl_getinfo($ch, CURLINFO_HTTP_CODE) === 401);
// the page: the file shows in the thread, and opens on its viewer (sandboxed for HTML)
$web('/api/login', ['password' => 'pw']);
$t = $web('/api/agents/s/' . rawurlencode('claude-code:w1') . '/thread');
check('agent files: the page gets the file in the thread', ($fe = array_values(array_filter($t['events'] ?? [], fn($x) => $x['kind'] === 'file'))) && json_decode($fe[0]['text'], true)['name'] === 'Q3 résumé.pdf', $t['_raw']);

// 1.115.1: an agent's HTML report draws its chart in JavaScript (the prd-007 burndown showed an empty chart): its page
// runs its own inline scripts, still in a sandbox of its own origin with no network; any other HTML page keeps them off
$rep = "$d/burndown.html"; file_put_contents($rep, '<!doctype html><html><head><title>b</title></head><body><svg id="s"></svg><script>document.getElementById("s").setAttribute("data-drawn","1")</script></body></html>');
$runSh(['send', $rep, 'w1']);
$rf = array_values(array_filter($wa->agentHub()->thread('claude-code:w1')['events'], fn($x) => $x['kind'] === 'file' && str_contains($x['text'], 'burndown.html')));
$rid = $rf ? (int)json_decode($rf[0]['text'], true)['file'] : 0;
$v = $web("/api/files/$rid/view");
$csp = (string)($v['_headers']['content-security-policy'] ?? '');
check('agent files: an agent\'s HTML page is served with its own scripts allowed, in a sandbox', $rid > 0 && str_contains($csp, "script-src 'unsafe-inline'") && preg_match('/sandbox[^;]*allow-scripts/', $csp) === 1, $csp);
check('agent files: that page still has its own origin, no network, no forms', !str_contains($csp, 'allow-same-origin') && str_starts_with($csp, "default-src 'none'")
    && !str_contains($csp, 'connect-src') && str_contains($csp, "form-action 'none'") && !preg_match('/script-src[^;]*(https?:|\*|\'self\')/', $csp), $csp);
check('agent files: the page\'s own policy (before all of it) allows its inline script too', preg_match('/^<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; script-src \'unsafe-inline\'/', $v['_raw']) === 1, substr($v['_raw'], 0, 300));
$pv = $web("/api/files/$rid/preview");
check('agent files: the library viewer gets the page marked as scripted, its own policy first, no selection script', ($pv['scripted'] ?? false) === true
    && str_contains($pv['html'] ?? '', 'content="default-src \'none\'; script-src \'unsafe-inline\'') && !str_contains($pv['html'] ?? '', 'selectionchange'), $pv['_raw']);
// 1.124.1: the viewer keeps the page in its srcdoc frame (a proxy in front may refuse to frame /view): the app's page policy
// carries a nonce, on app.js's tag, that the app adds to that page's inline scripts
$ap = $web('/');
$apCsp = (string)($ap['_headers']['content-security-policy'] ?? '');
check('agent files: the app\'s page allows the scripts of its nonce, and app.js carries it', preg_match("/script-src [^;]*'nonce-([A-Za-z0-9+\/=]{20,})'/", $apCsp, $nm) === 1
    && str_contains($ap['_raw'], '<script nonce="' . $nm[1] . '" src="v/'), $apCsp);
check('agent files: a new nonce for each load of the page', preg_match("/'nonce-([^']+)'/", (string)($web('/')['_headers']['content-security-policy'] ?? ''), $nm2) === 1 && $nm2[1] !== $nm[1]);
$other = $tmp('<!doctype html><html><head></head><body><script>1</script></body></html>');
$oid = $wa->files()->save($other, 'page.html', 'text/html', '/Inbox');
$ov = $web("/api/files/$oid/view");
$ocsp = (string)($ov['_headers']['content-security-policy'] ?? '');
check('agent files: any other HTML page keeps its scripts off', $ocsp !== '' && !str_contains($ocsp, 'allow-scripts') && !str_contains($ocsp, 'script-src')
    && !isset($web("/api/files/$oid/preview")['scripted']), $ocsp);

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
