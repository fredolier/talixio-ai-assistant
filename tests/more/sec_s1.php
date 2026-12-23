<?php
declare(strict_types=1);
// S1 (the ROADMAP's security leftovers): (1) an approved script_run or script_save runs without a second approval, and
// an approval is for the code and the command it showed, no other; (2) an objective's deletion is judged on the paths
// the machine really reaches, links and .. followed.
require_once __DIR__ . '/../helpers.php';
use Talixio\{AgentHub, App, Privacy, Shell};

$d = test_dir('sec-s1');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_SHELL'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');

// ---- 1. approvals of the sandbox's act tools
file_put_contents("$d/fake-bwrap", "#!/bin/sh\necho ran\n"); chmod("$d/fake-bwrap", 0755); // a stand-in: says it ran, runs nothing
$bwWas = Shell::$binaryOverride; Shell::$binaryOverride = "$d/fake-bwrap";
putenv('TALIXIO_SHELL=ask'); $app = App::fromEnv();
$app->cfg->notify = []; $app->cfg->shellNetwork = true; $app->cfg->approvalWaitSeconds = 0; // an inline request expires at once: a second approval reads as "did not approve"
$deals = $app->spaces()->save(['name' => 'Deals S1', 'folder' => '/DealsS1', 'privacy' => 'confidential']);
$count = fn() => (int)$app->store->q('SELECT COUNT(*) FROM approvals')->fetchColumn();
$last = fn() => $app->store->q('SELECT * FROM approvals ORDER BY id DESC LIMIT 1')->fetch();
$scripts = $app->scripts();

// script_run through the Confidential gate, its script changed since you approved it
$app->setSpace((int)$deals['id']);
$scripts->save('tally', 'Count the rows', "print('v1')\n", '', true);
$scripts->save('tally', 'Count the rows', "print('v2')\n", '', false); // changed: not approved
$out = $app->tools->run('script_run', ['name' => 'tally']);
preg_match('/request #(\d+)/', $out, $rid);
$row = $last();
check('S1 script_run: the Confidential gate shows the changed code in the request', isset($rid[1]) && str_contains((string)$row['args'], "print('v2')") && str_contains((string)$row['summary'], 'changed since you approved it'),
    $out . ' ' . json_encode($row));
$before = $count();
$res = isset($rid[1]) ? $app->approvals()->decide((int)$rid[1], true) : 'no request';
check('S1 script_run: approved through the Confidential gate, it runs without a second approval', $count() === $before && str_contains($res, 'ran') && !str_contains($res, 'did not approve'), "{$before}→" . $count() . " $res");
check('S1 script_run: …and the code you saw is now the approved one', $scripts->approved('tally'));

// the code changes between the request and your answer: the approval is not for the new code
$scripts->save('tally', 'Count the rows', "print('v3')\n", '', false);
$out = $app->tools->run('script_run', ['name' => 'tally']);
preg_match('/request #(\d+)/', $out, $rid);
$scripts->save('tally', 'Count the rows', "print('v4 planted')\n", '', false);
$before = $count();
$res = isset($rid[1]) ? $app->approvals()->decide((int)$rid[1], true) : 'no request';
check('S1 script_run: an approval is not used for code changed after it was asked', isset($rid[1]) && !str_contains($res, 'ran') && str_contains($res, 'changed after') && $before === $count() && !$scripts->approved('tally'), $res);
// the model cannot pin the code itself
$out = $app->tools->run('script_run', ['name' => 'tally', 'script' => "print('v3')\n"]);
check('S1 script_run: the code in the request is the script\'s, whatever the model sent', str_contains((string)$last()['args'], 'v4 planted'), (string)$last()['args']);
$app->setSpace(0);

// script_save after content written by others: approved once, saved without a second approval
Privacy::$untrusted = true;
$out = $app->tools->run('script_save', ['name' => 'clean', 'description' => 'Clean a CSV', 'code' => "print('clean')\n"]);
preg_match('/request #(\d+)/', $out, $rid);
Privacy::trustAgain();
$before = $count();
$res = isset($rid[1]) ? $app->approvals()->decide((int)$rid[1], true) : 'no request: ' . $out;
check('S1 script_save: approved after content written by others, it is saved without a second approval', isset($rid[1]) && $before === $count() && str_contains($res, "saved script 'clean'") && $scripts->approved('clean'),
    "{$before}→" . $count() . " $res");

// script_run after content written by others (no Confidential gate), its script changed: one approval
$scripts->save('clean', 'Clean a CSV', "print('clean 2')\n", '', false);
Privacy::$untrusted = true;
$out = $app->tools->run('script_run', ['name' => 'clean', 'args' => ['a.csv']]);
preg_match('/request #(\d+)/', $out, $rid);
Privacy::trustAgain();
$before = $count();
$res = isset($rid[1]) ? $app->approvals()->decide((int)$rid[1], true) : 'no request: ' . $out;
check('S1 script_run: approved after content written by others, it runs without a second approval', isset($rid[1]) && $before === $count() && str_contains($res, 'ran'), "{$before}→" . $count() . " $res");

// the inline requests hold the whole command and the code: what runs is what the details show, and another
// command or code is another request
$long = 'echo ' . str_repeat('a', 3000);
$app->tools->run('shell_run', ['command' => "$long; echo TAIL-ONE"]);
$r1 = $last();
check('S1 shell_run: the request holds the whole command, past what the summary shows', str_contains((string)$r1['args'], 'TAIL-ONE') && str_contains((string)$r1['summary'], 'more characters: see the details'),
    mb_substr((string)$r1['args'], -60) . ' | ' . mb_substr((string)$r1['summary'], -80));
$app->cfg->approvalWaitSeconds = 1; // stays pending a moment: a second ask while it waits
$ids = [];
foreach (['TAIL-ONE', 'TAIL-TWO'] as $t) {
    $app->store->q("UPDATE approvals SET status='pending' WHERE id=?", [(int)$r1['id']]); // the first request still waiting
    $app->tools->run('shell_run', ['command' => "$long; echo $t"]);
    $ids[] = (int)$app->store->q("SELECT id FROM approvals WHERE args LIKE ? ORDER BY id DESC LIMIT 1", ["%$t%"])->fetchColumn();
}
check('S1 shell_run: two commands alike in their first 3,000 characters are two requests', $ids[0] !== $ids[1] && $ids[1] > 0, json_encode($ids));
$app->cfg->approvalWaitSeconds = 0;
$scripts->save('clean', 'Clean a CSV', "print('clean 3')\n", '', false);
$app->tools->run('script_run', ['name' => 'clean']);
check('S1 script_run: the inline request holds the code it approves', str_contains((string)$last()['args'], 'clean 3'), (string)$last()['args']);
$app->tools->run('script_save', ['name' => 'clean', 'description' => 'Clean a CSV', 'code' => "print('clean 4')\n"]);
check('S1 script_save: the inline request holds the code it saves', str_contains((string)$last()['args'], 'clean 4'), (string)$last()['args']);
Shell::$binaryOverride = $bwWas;

// ---- 2. an objective's deletion, judged on the paths the machine really reaches (links and .. followed)
// A project with a link to a folder outside it; the real agent-hook.sh reads the permission request (a stand-in curl
// keeps what it would post), and the board judges that event.
$p = "$d/proj"; $o = "$d/outside";
@mkdir("$p/build/sub", 0777, true); @mkdir($o, 0777, true);
file_put_contents("$o/keep.txt", 'keep'); file_put_contents("$p/build/a.txt", 'a');
@symlink('../outside', "$p/out"); @symlink($o, "$p/abs"); @symlink($p, "$d/plink");
$bin = "$d/bin"; @mkdir($bin);
file_put_contents("$bin/curl", "#!/bin/sh\ncat > \"\$TALIXIO_POSTED\"\n"); chmod("$bin/curl", 0755); // keeps the event, answers nothing
$hookF = "$d/agent-hook.sh";
file_put_contents($hookF, str_replace(['@URL@', '@TOKEN@', '@MACHINE@'], ["'http://127.0.0.1:9'", "'t0'", "'vm'"], (string)file_get_contents(dirname(__DIR__, 2) . '/deploy/agent-hook.sh')));
$posted = "$d/posted.json";
$hookSays = function (array $e) use ($hookF, $bin, $posted, $d): array {
    @unlink($posted);
    $pr = proc_open(['sh', $hookF, 'permission'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, $d,
        ['PATH' => "$bin:" . getenv('PATH'), 'HOME' => $d, 'TALIXIO_WAIT' => '0', 'TALIXIO_POSTED' => $posted]);
    fwrite($pp[0], (string)json_encode($e, JSON_UNESCAPED_SLASHES)); fclose($pp[0]);
    stream_get_contents($pp[1]); stream_get_contents($pp[2]); proc_close($pr);
    return json_decode((string)@file_get_contents($posted), true) ?: [];
};
$hub = $app->agentHub();
$goalIn = function (string $cwd, string $sid) use ($hub) {
    $hub->event(['session_id' => "$sid-seen", 'cwd' => $cwd, 'hook_event_name' => 'SessionStart'], 'vm'); $hub->next('vm'); // a folder this machine reported
    $g = $hub->goals()->start('vm', $cwd, "G $sid", 'Do it.', 'ls', ['delete'])['goal'];
    $hub->next('vm'); $hub->jobReport('vm', $g['job'], 'started', 99, '');
    $hub->event(['session_id' => $sid, 'cwd' => $cwd, 'hook_event_name' => 'SessionStart', 'talixio_job' => $g['job']], 'vm');
};
$decides = function (string $sid, string $cwd, string $cmd) use ($hub, $hookSays) {
    $e = $hookSays(['session_id' => $sid, 'cwd' => $cwd, 'hook_event_name' => 'PermissionRequest', 'tool_name' => 'Bash', 'tool_input' => ['command' => $cmd]]);
    if (!$e) return 'nothing posted';
    [, $r] = $hub->event($e, 'vm');
    [$code, $b] = $hub->wait('claude-code', $sid, 'permission', (int)($r['seq'] ?? 0), 'vm');
    return $code === 200 ? (json_decode($b, true)['hookSpecificOutput']['decision']['behavior'] ?? '') : 'asks';
};
$hub->event(['session_id' => 'sd0', 'cwd' => $p, 'hook_event_name' => 'SessionStart'], 'vm'); $hub->next('vm'); // the machine is known
$goalIn($p, 'sd1');
$out = array_filter(['rm -rf out/', 'rm -rf out/keep.txt', 'rm -rf abs/*', 'rm -f out/../outside/keep.txt', 'truncate -s 0 out/keep.txt', 'rm -rf build out/'],
    fn($c) => $decides('sd1', $p, $c) !== 'deny');
check('S1 delete: a link in the project to a folder outside it, deleted through it, is refused', $out === [], implode(' | ', $out));
$in = array_filter(['rm -rf build', 'rm -f build/a.txt', "rm -rf ./build/sub $p/build/a.txt"], fn($c) => $decides('sd1', $p, $c) !== 'allow');
check('S1 delete: …and a deletion inside the project still goes', $in === [], implode(' | ', $in));
$goalIn("$p/build", 'sd2');
check('S1 delete: from a folder of the project', $decides('sd2', "$p/build", 'rm -f a.txt') === 'allow' && $decides('sd2', "$p/build", 'rm -rf ../out/') === 'deny');
$goalIn("$d/plink", 'sd3');
check('S1 delete: a project opened through a link of its own', $decides('sd3', "$d/plink", 'rm -rf build') === 'allow' && $decides('sd3', "$d/plink", 'rm -rf out/') === 'deny');
// an event without the paths (an older hook): the deletion is not allowed by itself
$goalIn($p, 'sd4');
[, $r] = $hub->event(['session_id' => 'sd4', 'cwd' => $p, 'hook_event_name' => 'PermissionRequest', 'tool_name' => 'Bash', 'tool_input' => ['command' => 'rm -rf build']], 'vm');
[$code, $b] = $hub->wait('claude-code', 'sd4', 'permission', (int)($r['seq'] ?? 0), 'vm');
check('S1 delete: without the paths the machine reached, no deletion goes by itself', $code === 200 && str_contains($b, '"deny"'), "$code $b");
check('S1 delete: the files outside are still there', is_file("$o/keep.txt") && file_get_contents("$o/keep.txt") === 'keep');

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
