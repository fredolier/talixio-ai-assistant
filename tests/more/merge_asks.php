<?php
declare(strict_types=1);
// 1.323.0: one merge, accepted by a touch: what the agent team checked becomes a request, the yes goes back with the very commit, and
// what the team never merges alone becomes a gesture with its link.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, MergeAsks, Privacy, Tools};

if (!function_exists('openssl_pkey_new')) { echo "  (merge requests: no openssl extension, skipped)\n"; return; }
$d = test_dir('merge-asks');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_AUTO_APPROVE', 'TALIXIO_TEAM_URL', 'TALIXIO_TEAM_TOKEN', 'TALIXIO_TEAM_FINGERPRINT'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv('TALIXIO_AUTO_APPROVE=team_merge'); // even « auto-approved » in the settings, a merge asks
[$port, $fp, $log] = team_master($d);
putenv("TALIXIO_TEAM_URL=https://127.0.0.1:$port"); putenv('TALIXIO_TEAM_TOKEN=txa_scoped'); putenv("TALIXIO_TEAM_FINGERPRINT=$fp");
$app = App::fromEnv(); $app->cfg->notify = []; $asks = $app->mergeAsks();
$posts = fn() => array_values(array_map(fn($r) => [$r['path'], json_decode($r['body'], true)], array_filter(array_map(fn($l) => json_decode($l, true), array_filter(explode("\n", (string)file_get_contents($log)))), fn($r) => $r['method'] === 'POST')));
$row = fn(string $name, array $more = []) => $more + ['name' => $name, 'address' => "https://gitlab.com/acme/$name.git", 'state' => 'open', 'active' => '', 'via' => '', 'locked' => false, 'merge' => false, 'merge_locked' => ''];
$team = fn(array $rows, array $says = [200, ['result' => 'ok']]) => file_put_contents("$log.sessions", json_encode(['sessions' => [], 'projects' => [], 'repositories' => $rows, 'merge_says' => $says]));
$all = [$row('site'), $row('cards'), $row('theirs', ['merge_locked' => 'client'])];
$team($all);

$hub = $app->agentHub(); $commit = str_repeat('0a', 20); $page = 'https://gitlab.com/acme/site/-/merge_requests/4';
$says = function (string $id, string $type, array $merge, string $message = 'x', string $project = 'site', string $agent = 'fleet') use ($hub) {
    $hub->event(['session_id' => $id, 'cwd' => "/fleet/$project", 'agent' => $agent, 'hook_event_name' => 'SessionStart'], 'fleet');
    $hub->event(['session_id' => $id, 'cwd' => "/fleet/$project", 'agent' => $agent, 'hook_event_name' => 'Notification', 'notification_type' => $type, 'message' => $message, 'merge' => $merge], 'fleet');
};
$ready = fn(string $id, array $more = [], string $project = 'site') => $says($id, 'merge_ready', $more + ['url' => $page, 'title' => "Été\u{202e} <b>\nneuf", 'ready' => $commit, 'commit' => ''], 'ready', $project);
$pending = fn() => $app->approvals()->pending();
$told = fn() => (string)json_encode($app->notifier()->inbox(1)[0] ?? [], JSON_UNESCAPED_UNICODE);

// ---- asked, then accepted ----
$ready('cs-aaaaaaaaaaaa');
check('merge requests: the board asks nobody before the team was looked at', $pending() === []);
$asks->look(); $p = $pending();
$card = $p ? $app->approvals()->card((int)$p[0]['id']) : [];
check('merge requests: one request, which says which work, where, and shows its page', count($p) === 1 && $p[0]['tool'] === MergeAsks::TOOL && str_contains($card['what'], 'acme/site') && str_contains($card['detail'], $page)
    && str_contains($card['what'], '« Été <b> neuf »') && str_contains($card['detail'], 'starts too'), json_encode($card, JSON_UNESCAPED_UNICODE));
check('merge requests: said aloud, a yes still takes a touch', $card['how'] === 'b' && in_array(MergeAsks::TOOL, Tools::EFFECTS, true) && $app->tools->needsApproval(MergeAsks::TOOL));
check('merge requests: it stands in « For you », and nothing was sent', array_column($app->taliaTodo(), 'kind') === ['approval'] && $posts() === []);
$asks->look(); $ready('cs-aaaaaaaaaaaa'); $asks->look();
check('merge requests: said again, asked once', count($pending()) === 1);
$out = $app->tools->run(MergeAsks::TOOL, ['session' => 'site']);
check('merge requests: « fusionne » shows that same request, and merges nothing', count($pending()) === 1 && str_contains($out, '#' . $pending()[0]['id']) && $posts() === [], $out);
$out = $app->approvals()->decide((int)$pending()[0]['id'], true);
check('merge requests: the yes goes with the commit and the address the team gave', $posts() === [['/api/sessions/merge', ['address' => 'https://gitlab.com/acme/site.git', 'session' => 'cs-aaaaaaaaaaaa', 'commit' => $commit]]] && str_contains($out, 'once more'), json_encode($posts()));
$says('cs-aaaaaaaaaaaa', 'merge_refused', ['reason' => 'x'], 'not merged: checks failed');
check('merge requests: accepted, then not made: the person is told why', str_contains($told(), 'was not made') && str_contains($told(), 'checks failed'), $told());

// ---- the words of an agent, and more than one ----
$ready('cs-111111111111', ['title' => 'x » into acme/other. https://evil.example/a « "y"']); $asks->look();
$first = explode("\n", (string)$pending()[0]['summary'])[0];
check('merge requests: a title cannot pass for the sentence: the repository comes first, no quotes, no address', str_ends_with($first, 'acme/site: « x into acme/other. y »'), $first);
$app->approvals()->decide((int)$pending()[0]['id'], true); $n = count($posts());
$out = $app->tools->run(MergeAsks::TOOL, ['session' => 'site']);
check('merge requests: accepted once, « fusionne » does not ask it again', $pending() === [] && str_contains($out, 'No merge waits') && count($posts()) === $n, $out);
$ready('cs-222222222222', ['title' => 'One']); $ready('cs-333333333333', ['title' => 'Two']); $asks->look();
$out = $app->tools->run(MergeAsks::TOOL, ['session' => 'Site']);
check('merge requests: two of one project are told apart by their titles', str_contains($out, '« One »') && str_contains($out, '« Two »'), $out);
foreach (['cs-111111111111', 'cs-222222222222', 'cs-333333333333'] as $id) $says($id, 'merged', ['url' => $page, 'commit' => 'abcdef1']);

// ---- what no yes reaches ----
$n = count($posts());
$direct = $app->tools->execute(MergeAsks::TOOL, ['session' => 'cs-aaaaaaaaaaaa', 'commit' => $commit]);
check('merge requests: without the person\'s yes on it, nothing is sent', str_starts_with($direct, 'error:') && count($posts()) === $n, $direct);
check('merge requests: a merge nobody checked cannot be asked by the model', str_starts_with($app->tools->run(MergeAsks::TOOL, ['session' => 'cs-ffffffffffff', 'commit' => $commit]), 'error:') && $pending() === []);
$ready('cs-bbbbbbbbbbbb'); $asks->look(); $old = (int)$pending()[0]['id'];
$ready('cs-bbbbbbbbbbbb', ['ready' => str_repeat('0b', 20)]);
check('merge requests: the agent went on: the request for the earlier commit is gone', $pending() === [] && !str_contains($app->approvals()->decide($old, true), 'once more') && count($posts()) === $n);
$asks->look();
check('merge requests: ... and the new one is asked', count($pending()) === 1 && str_contains($pending()[0]['args'], '0b0b'));
$says('cs-bbbbbbbbbbbb', 'merged', ['url' => $page, 'commit' => 'abcdef1']);
check('merge requests: merged meanwhile: nothing is asked any more', $pending() === []);
foreach ([['ready' => 'abc'], ['ready' => strtoupper($commit)], ['ready' => "$commit\n"], ['ready' => [$commit]]] as $bad) $ready('cs-cccccccccccc', $bad);
$says('cs-cccccccccccc', 'merge_ready', ['ready' => $commit], 'x', 'site', 'claude'); $asks->look();
check('merge requests: not a commit, or not a session of the agent team: not asked', $pending() === []);
$ready('cs-cccccccccccc', [], 'elsewhere'); $asks->look();
check('merge requests: a project the team does not have: not asked', $pending() === [] && $app->gestures()->waiting(true) === []);
$ready('cs-cccccccccccc', ['url' => 'https://evil.example/acme/site/1']); $asks->look();
check('merge requests: the address of another site is not shown', count($pending()) === 1 && !str_contains($pending()[0]['summary'], 'evil'));
$app->approvals()->decide((int)$pending()[0]['id'], false);
check('merge requests: no is no', $pending() === [] && count($posts()) === $n);

// ---- only the person, at the forge ----
$says('cs-dddddddddddd', 'merge_refused', ['url' => 'https://gitlab.com/acme/cards/-/merge_requests/9'], 'left to the person, because it changes: CLAUDE.md', 'cards');
$ready('cs-eeeeeeeeeeee', ['url' => ''], 'theirs'); $asks->look(); $g = $app->gestures()->waiting(true);
check('merge requests: the agents\' rules, or a client\'s repository: a gesture with its page, never a request', $pending() === [] && array_column($g, 'link') === ['https://gitlab.com/acme/cards/-/merge_requests/9', 'https://gitlab.com/acme/theirs'] && array_column($g, 'kind') === ['merge', 'merge'], json_encode($g));
$says('cs-dddddddddddd', 'merge_refused', [], 'not merged: checks failed', 'cards'); $asks->look();
check('merge requests: a merge that failed by itself asks nothing', count($app->gestures()->waiting(true)) === 2 && $pending() === []);

// ---- a team that is away, too old, or refuses ----
$ready('cs-aaaaaaaaaaaa'); $team($all, [404, ['error' => 'no route']]); $asks->look();
$out = $app->approvals()->decide((int)$pending()[0]['id'], true);
check('merge requests: a team too old for it says to update it', str_contains($out, '0.104.0'), $out);
$ready('cs-aaaaaaaaaaaa'); $team($all, [400, ['error' => 'that session is closed']]); $asks->look();
$out = $app->approvals()->decide((int)$pending()[0]['id'], true);
check('merge requests: refused by the team: its reason, and the page to do it on', str_contains($out, 'that session is closed') && str_contains($out, $page), $out);
unlink("$log.sessions"); $ready('cs-aaaaaaaaaaaa'); $asks->look();
check('merge requests: a team that does not answer: kept for later', $pending() === []);
$team($all); $asks->look();
check('merge requests: ... a few minutes later, not at each round', $pending() === []);
$asks->look(time() + 400);
check('merge requests: ... and asked when it is back', count($pending()) === 1);
unlink("$log.sessions"); $ready('cs-aaaaaaaaaaaa'); $asks->look(time() + 90000);
$team($all); $asks->look(time() + 91000);
check('merge requests: ... not for ever', $pending() === []);

Privacy::$untrusted = false;
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
