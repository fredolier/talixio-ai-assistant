<?php
declare(strict_types=1);
// 1.68.2: the assessor's batch D, the agent board's reliability: « Work without asking » only for the sessions the board
// starts, more steps that still ask, an objective's rules that let less through, and three ways a request was lost.
require_once __DIR__ . '/../helpers.php';
use Talixio\{AgentHub, App, Pilot};

$root = dirname(__DIR__, 2);
$d = test_dir('assess-d');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_PUBLIC_URL'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
$dw = "$d/w"; @mkdir($dw, 0777, true);
$web = web_app($dw, ['TALIXIO_WEB_PASSWORD' => 'pw']);
$port = (int)(new ReflectionFunction($web))->getStaticVariables()['port'];
putenv("TALIXIO_DATA_DIR=$dw"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv("TALIXIO_PUBLIC_URL=http://127.0.0.1:$port");
$app = App::fromEnv(); $app->cfg->notify = [];
$hub = $app->agentHub();
$hub->token();
$web('/api/login', ['password' => 'pw']);
$sh = function (string $cmd, string $home, array $env = [], string $in = '') {
    $p = proc_open(['sh', '-c', $cmd], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, null, $env + ['HOME' => $home, 'PATH' => getenv('PATH')]);
    fwrite($pp[0], $in); fclose($pp[0]);
    $o = stream_get_contents($pp[1]); $e = stream_get_contents($pp[2]);
    return [proc_close($p), $o, $e];
};
$json = fn(string $f) => json_decode((string)@file_get_contents($f), true) ?: [];
$fake = "$d/bin"; @mkdir($fake);
file_put_contents("$fake/claude-auto", "#!/bin/sh\necho '  --permission-mode <mode>  (choices: \"acceptEdits\", \"auto\", \"default\", \"plan\")'\n"); chmod("$fake/claude-auto", 0755);

// ---- G4: « Work without asking » is for the sessions the board starts, not every session on the machine
$h = "$d/home-auto"; @mkdir("$h/.claude", 0777, true);
file_put_contents("$h/.claude/settings.json", json_encode(['permissions' => ['allow' => ['Bash(npm test)']]]));
[$rc, $o, $e] = $sh((string)($web('/api/agents/install-code', ['machine' => 'box', 'listener' => true, 'auto' => true])['command'] ?? 'false'), $h, ['TALIXIO_CLAUDE' => "$fake/claude-auto", 'TALIXIO_MERGE' => 'python3']);
$g = $json("$h/.claude/settings.json"); $a = $json("$h/.talixio/auto-settings.json");
check('assess G4: the machine-wide settings get the hooks, not the mode nor the asks', $rc === 0 && !isset($g['permissions']['defaultMode']) && !isset($g['permissions']['ask'])
    && ($g['permissions']['allow'] ?? []) === ['Bash(npm test)'] && isset($g['hooks']['PermissionRequest']), "$rc $o $e " . json_encode($g));
check('assess G4: the mode and the asks are kept for the listener\'s sessions', ($a['permissions']['defaultMode'] ?? '') === 'auto' && in_array('Bash(git push:*)', $a['permissions']['ask'] ?? [], true), json_encode($a));
$ask = AgentHub::AUTO_PERMISSIONS['ask'];
$want = ['Bash(rm -rf:*)', 'Bash(rm -fr:*)', 'Bash(rm -r -f:*)', 'Bash(rm --recursive:*)', 'Bash(npm install:*)', 'Bash(npm i:*)', 'Bash(pnpm install:*)', 'Bash(pnpm add:*)',
    'Bash(yarn add:*)', 'Bash(yarn install:*)', 'Bash(pip install:*)', 'Bash(pip3 install:*)', 'Bash(uv pip install:*)', 'Bash(uv add:*)', 'Bash(cargo install:*)',
    'Bash(apt install:*)', 'Bash(apt-get install:*)'];
check('assess G4: every way of writing rm -rf, and installs, still ask', !array_diff($want, $ask), implode(', ', array_diff($want, $ask)));
// the listener starts its sessions with those settings
$proj = "$h/code/shop"; @mkdir($proj, 0777, true);
file_put_contents("$fake/claude-rec", "#!/bin/sh\nprintf '%s\\n' \"\$@\" > " . escapeshellarg("$d/args.txt") . "\n"); chmod("$fake/claude-rec", 0755);
$hub->event(['hook_event_name' => 'SessionStart', 'session_id' => 'l0', 'cwd' => $proj], 'box');
$hub->next('box'); // its listener has polled once
$hub->start('box', $proj, 'Hello');
$sh('timeout 6 sh ' . escapeshellarg("$h/.talixio/agent-listen.sh"), $h, ['TALIXIO_CLAUDE' => "$fake/claude-rec"]);
for ($i = 0; $i < 30 && !is_file("$d/args.txt"); $i++) usleep(100000);
$args = array_filter(explode("\n", (string)@file_get_contents("$d/args.txt")));
check('assess G4: the listener starts claude -p with them', in_array('-p', $args, true) && ($args[array_search('--settings', $args, true) + 1] ?? '') === "$h/.talixio/auto-settings.json", implode(' ', $args));
// an older install set the mode machine-wide: it stays readable until you remove it, in one go from the board
$old = ['defaultMode' => 'auto', 'allow' => ['Bash(npm test)'], 'ask' => ['Bash(make deploy)', 'Bash(git push:*)', 'Bash(rm -rf:*)', 'Write(~/.claude/settings.json)', 'Bash(npm publish:*)']];
foreach (['python3', 'node', 'jq'] as $tool) {
    if (!need($tool, "assess G4 old machine-wide mode, with $tool")) continue;
    $h2 = "$d/home-old-$tool"; @mkdir("$h2/.claude", 0777, true);
    file_put_contents("$h2/.claude/settings.json", json_encode(['permissions' => $old]));
    [$rc, $o] = $sh($hub->installCode('box', false)['command'], $h2, ['TALIXIO_MERGE' => $tool]);
    check("assess G4 ($tool): a new install leaves an older machine-wide mode as it is, and says how to remove it", $rc === 0 && $json("$h2/.claude/settings.json")['permissions'] == $old
        && str_contains($o, 'every Claude Code session on this machine'), $o);
    $r = $web('/api/agents/install-code', ['machine' => 'box', 'unauto' => true]);
    [$rc, $o, $e] = $sh((string)($r['command'] ?? 'false'), $h2, ['TALIXIO_MERGE' => $tool]);
    $p = $json("$h2/.claude/settings.json")['permissions'] ?? [];
    check("assess G4 ($tool): « Remove it » takes the mode and the board's asks away, yours stay", $rc === 0 && !isset($p['defaultMode']) && $p['ask'] === ['Bash(make deploy)'] && $p['allow'] === ['Bash(npm test)']
        && $json("$h2/.claude/settings.json.talixio-backup")['permissions'] == $old, "$rc $o $e " . json_encode($p));
}
$html = (string)file_get_contents("$root/web/public/app.html"); $js = (string)file_get_contents("$root/web/public/app.js");
check('assess G4: the board offers it', str_contains($html, 'id="ab-unauto"') && str_contains($js, "unauto: \$('#ab-unauto').checked"));

// ---- G5: an objective's rules
$ev = fn(string $sid, array $e) => $hub->event($e + ['session_id' => $sid, 'cwd' => '/w/shop'], 'vm');
$ev('s0', ['hook_event_name' => 'SessionStart']);
$hub->next('vm');
$goal = function (array $allow, string $sid) use ($hub, $ev) {
    $g = $hub->goals()->start('vm', '/w/shop', "G $sid", 'Do it.', 'ls', $allow)['goal'];
    $hub->next('vm'); $hub->jobReport('vm', $g['job'], 'started', 99, '');
    $ev($sid, ['hook_event_name' => 'SessionStart', 'talixio_job' => $g['job']]);
    return $g;
};
// S1: agent-hook.sh sends where each word leads on the machine (talixio_paths); here, a machine without links: where it is written
$asIs = function (string $cmd) { $m = ['.' => '/w/shop']; foreach (preg_split('/\s+/', $cmd) as $w) if ($w !== '' && $w[0] !== '-') $m[$w] = $w[0] === '/' ? $w : "/w/shop/$w"; return $m; };
$perm = function (string $sid, string $cmd) use ($hub, $ev, $asIs) {
    [, $r] = $ev($sid, ['hook_event_name' => 'PermissionRequest', 'tool_name' => 'Bash', 'tool_input' => ['command' => $cmd], 'talixio_paths' => $asIs($cmd)]);
    [$code, $b] = $hub->wait('claude-code', $sid, 'permission', $r['seq'], 'vm');
    return $code === 200 ? (json_decode($b, true)['hookSpecificOutput']['decision']['behavior'] ?? '') : 'asks';
};
$goal(['git'], 'gg');
$no = array_filter(['git push origin :feat', 'git push origin --delete feat', 'git push --mirror origin', 'git push --all origin', 'git push origin +feat', 'git push origin feat && rm -rf /w/other'],
    fn($c) => $perm('gg', $c) !== 'deny');
check('assess G5: « git » never lets a push delete a branch or a tag, push everything, or force with +, nor another risk ride along', $no === [], implode(' | ', $no));
check('assess G5: a push to its branch still goes', $perm('gg', 'git push origin feat') === 'allow');
$goal(['delete'], 'gd');
$in = array_filter(['rm -rf build', 'rm -rf /w/shop/dist ./tmp', 'rm -f -- src/old.php', 'git clean -fd'], fn($c) => $perm('gd', $c) !== 'allow');
$out = array_filter(['rm -rf /tmp/x', 'rm -rf ../other', 'rm -rf ~/x', 'rm -rf build /etc', 'cd / && rm -rf etc', 'rm -rf .', 'rm -rf $HOME/x', 'rm -rf /w/shop/../other', 'git -C /w/other clean -fd'],
    fn($c) => $perm('gd', $c) !== 'deny');
check('assess G5: « delete » deletes inside the project', $in === [], implode(' | ', $in));
check('assess G5: …and nowhere else', $out === [], implode(' | ', $out));
// the assistant's reading of an objective's turn goes through the same limits as its answers on the board
$app->pilot()->setPolicy(['analyse' => true, 'daily_cap' => 1]);
$before = Pilot::$model;
$round = function (array $g, string $sid, string $msg, array $says) use ($hub, $ev) {
    Pilot::$model = fn() => json_encode($says);
    $ev($sid, ['hook_event_name' => 'Stop', 'last_assistant_message' => $msg]);
    $hub->jobReport('vm', $g['job'], 'exited', 0, '');
    $hub->next('vm');
    $hub->goals()->report('vm', $g['id'], "=== 0 1\nnope " . md5($msg) . "\n"); // a different result each time: progress
    $hub->goals()->tick(true);
    $G = $hub->goals()->get($g['id']);
    $hub->next('vm'); $hub->jobReport('vm', $g['job'], 'started', 98, ''); // what was sent reaches it
    return $G;
};
$g1 = $goal(['git'], 'gr');
$G = $round($g1, 'gr', 'The tests pass on my branch. Shall I go on?', ['situation' => 'question', 'summary' => 'Ready.', 'question' => '', 'resume' => 'Yes: push the branch and open the pull request.',
    'needs_person' => false, 'level' => 'L2', 'confidence' => 0.9]);
check('assess G5: a resume that pushes, deletes or pays is not sent by itself', $G['state'] === 'needs_you' && str_contains((string)$G['why'], 'always decide'), json_encode([$G['state'], $G['why']]));
if ($G['state'] === 'needs_you') { $hub->goals()->act($g1['id'], 'send'); $hub->next('vm'); $hub->jobReport('vm', $g1['job'], 'started', 98, ''); }
$G = $round($g1, 'gr', 'Should I split the migration? (Level: L2)', ['situation' => 'question', 'summary' => 'Split?', 'question' => 'Split?', 'resume' => 'Yes, split it in two.',
    'needs_person' => false, 'level' => 'L2', 'confidence' => 0.9]);
check('assess G5: a harmless one goes, and counts', $G['state'] === 'working', json_encode([$G['state'], $G['why']]));
$G = $round($g1, 'gr', 'Should I name it v2? (Level: L2)', ['situation' => 'question', 'summary' => 'Name?', 'question' => 'Name?', 'resume' => 'Yes, v2.',
    'needs_person' => false, 'level' => 'L2', 'confidence' => 0.9]);
check('assess G5: past the daily cap, it waits for you', $G['state'] === 'needs_you' && str_contains((string)$G['why'], 'daily cap'), json_encode([$G['state'], $G['why']]));
Pilot::$model = $before;
$app->pilot()->setPolicy(['analyse' => false, 'daily_cap' => 20]);

// ---- G7: three ways a request was lost
$hk = "$d/hook.sh"; file_put_contents($hk, $hub->script('box'));
$req = json_encode(['session_id' => 'hj', 'hook_event_name' => 'PermissionRequest', 'tool_name' => 'Bash', 'tool_input' => ['command' => 'make deploy'], 'cwd' => '/w/shop']);
$t0 = microtime(true);
[$rc, $o] = $sh('sh ' . escapeshellarg($hk) . ' permission', $d, ['TALIXIO_JOB' => '4242', 'TALIXIO_WAIT' => '1', 'TALIXIO_JOB_WAIT' => '2'], $req);
$dec = json_decode(trim($o), true)['hookSpecificOutput']['decision'] ?? [];
check('assess G7: a session the board started is told « no » when nobody answers in time, so it goes on', $rc === 0 && ($dec['behavior'] ?? '') === 'deny'
    && ($dec['message'] ?? '') === 'No answer from Talixio in time; ask again.', "$rc [$o]");
[$rc, $o] = $sh('sh ' . escapeshellarg($hk) . ' permission', $d, ['TALIXIO_WAIT' => '1'], str_replace('"hj"', '"ht"', $req));
check('assess G7: one in a terminal still falls back to its own prompt', $rc === 0 && trim($o) === '' && microtime(true) - $t0 < 30, "[$o]");
check('assess G7: the hook waits less than its own timeout', AgentHub::claudeSettings()['hooks']['PermissionRequest'][0]['hooks'][0]['timeout'] > 100
    && preg_match('/TALIXIO_JOB_WAIT:-(\d+)/', (string)file_get_contents("$root/deploy/agent-hook.sh"), $m) && (int)$m[1] < AgentHub::claudeSettings()['hooks']['PermissionRequest'][0]['hooks'][0]['timeout'] - 10);
// the resume is written once, whoever gets there first (a listener's poll, the worker)
$g2 = $goal([], 'gn');
$ev('gn', ['hook_event_name' => 'Stop', 'last_assistant_message' => 'Done a step.']);
$nudge = new ReflectionMethod(\Talixio\Goals::class, 'nudge');
$nudge->invoke($hub->goals(), $hub->goals()->get($g2['id']), 'Go on.', true); $nudge->invoke($hub->goals(), $hub->goals()->get($g2['id']), 'Go on.', true);
$n = (int)$app->store->q("SELECT COUNT(*) FROM agent_commands WHERE session = 'claude-code:gn' AND kind = 'reply' AND delivered IS NULL")->fetchColumn();
check('assess G7: two resumes of the same turn make one message and one run', $n === 1 && (int)$hub->goals()->get($g2['id'])['runs'] === 1, "$n " . $hub->goals()->get($g2['id'])['runs']);
// answered in the terminal: the card goes back to « working » as soon as the tool runs
$hub->event(['hook_event_name' => 'SessionStart', 'session_id' => 'tt', 'cwd' => '/w/shop'], 'vm');
$hub->event(['hook_event_name' => 'PermissionRequest', 'session_id' => 'tt', 'cwd' => '/w/shop', 'tool_name' => 'Bash', 'tool_input' => ['command' => 'make build']], 'vm');
[$code] = $hub->event(['hook_event_name' => 'PostToolUse', 'session_id' => 'tt', 'cwd' => '/w/shop', 'tool_name' => 'Bash', 'tool_input' => ['command' => 'make build']], 'vm');
$s = $hub->get('claude-code:tt');
check('assess G7: after an answer in the terminal, the session is working again, not « asks permission »', $code === 200 && $s['state'] === 'working' && $s['question'] === '', "$code {$s['state']}");
check('assess G7: the hooks report when a tool has run', isset(AgentHub::claudeSettings()['hooks']['PostToolUse']));

// ---- the agent factory is frozen; a stale comment
check('assess D4: the backlog records the freeze', str_contains((string)file_get_contents("$root/docs/ROADMAP.md"), 'Agent factory frozen (assessor, 2026-12-02)'));
check('assess D4: PermCheck no longer says nothing is allowed without your click', !str_contains((string)file_get_contents("$root/src/Coding/PermCheck.php"), 'nothing is allowed without your click'));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
