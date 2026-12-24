<?php
declare(strict_types=1);
// A coding session run as a detached `claude` (src/Coding/ShellClaudeCli.php), with a stand-in for the binary: the command
// it is given, its result, its error, its crash, and its stop.
require_once __DIR__ . '/../helpers.php';
use Talixio\{ShellClaudeCli, Tier};

$dir = test_dir('claude');
file_put_contents("$dir/claude", <<<'SH'
#!/bin/sh
pwd > "$0.cwd"
printf '%s\n' "$@" > "$0.args"
for last; do :; done
case "$last" in
  ok*) echo 'not json'; echo '{"type":"assistant"}'; echo '{"type":"result","result":"done","total_cost_usd":0.25}' ;;
  error*) echo '{"type":"result","is_error":true,"subtype":"error_max_turns"}' ;;
  wait*) exec sleep 30 ;;
esac
SH);
chmod("$dir/claude", 0755);
$cli = new ShellClaudeCli("$dir/claude", "$dir/logs");
$tier = new Tier('code', model: 'claude-test', maxSteps: 7, reasoningEffort: 'high');
$wait = function (string $h) use ($cli): array {
    for ($i = 0; $i < 100 && !($r = $cli->poll($h))['done']; $i++) usleep(50000);
    return $r;
};
$ok = $wait($cli->start("ok; touch $dir/injected", $tier, "$dir/project"));
check('claude session: its result and its cost', $ok === ['done' => true, 'ok' => true, 'result' => 'done', 'cost' => 0.25], json_encode($ok));
$args = file("$dir/claude.args", FILE_IGNORE_NEW_LINES);
check('claude session: model, effort and turns are passed', str_contains(implode(' ', $args), '--max-turns 7 --effort high --model claude-test'), implode(' ', $args));
check('claude session: the text of the task never reaches a shell', end($args) === "ok; touch $dir/injected" && !file_exists("$dir/injected"));
check('claude session: it works in its own folder', trim((string)file_get_contents("$dir/claude.cwd")) === realpath("$dir/project"));
$bad = $wait($cli->start('error', $tier, "$dir/project"));
check('claude session: an error says which', $bad['done'] && !$bad['ok'] && $bad['result'] === 'error_max_turns');
$gone = $wait($cli->start('crash', $tier, "$dir/project"));
check('claude session: one that ends without a result has failed', $gone['done'] && !$gone['ok'] && str_contains($gone['result'], 'without a result'));
$long = $cli->start('wait', $tier, "$dir/project");
check('claude session: one that runs is not done', $cli->poll($long)['done'] === false);
$cli->stop($long);
check('claude session: ... until it is stopped', $wait($long)['done'] === true);
check('claude session: a handle that is not one', $cli->poll('nothing')['result'] === 'bad session handle' && $cli->poll('{"error":"no binary"}')['result'] === 'no binary');
$cli->stop('nothing');
