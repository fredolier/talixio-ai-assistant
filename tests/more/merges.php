<?php
declare(strict_types=1);
// 1.286.0: agents that merge their own work: one rule for each repository, kept by the agent team; what cannot be turned on; the
// same by talking, after a yes; and what a session says of a merge.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Privacy, Tools};

if (!function_exists('openssl_pkey_new')) { echo "  (merges: no openssl extension, skipped)\n"; return; }
$d = test_dir('merges');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_TEAM_URL', 'TALIXIO_TEAM_TOKEN', 'TALIXIO_TEAM_FINGERPRINT', 'TALIXIO_RULES'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$alone = App::fromEnv();
check('merges: without an agent team, no such rule', $alone->agentRules()->merging() === [] && $alone->agentRules()->page()['team'] === false && !str_contains($alone->agentRules()->text(), 'merge.'));

[$port, $fp, $log] = team_master($d);
putenv("TALIXIO_TEAM_URL=https://127.0.0.1:$port"); putenv('TALIXIO_TEAM_TOKEN=txa_scoped'); putenv("TALIXIO_TEAM_FINGERPRINT=$fp");
$app = App::fromEnv(); $app->cfg->notify = []; $rules = $app->agentRules();
$posts = fn() => array_values(array_map(fn($r) => json_decode($r['body'], true), array_filter(array_map(fn($l) => json_decode($l, true), array_filter(explode("\n", (string)file_get_contents($log)))), fn($r) => $r['method'] === 'POST')));
$why = function (callable $fn): string { try { $fn(); } catch (\InvalidArgumentException | \RuntimeException $e) { return $e->getMessage(); } return ''; };
$row = fn(string $name, array $more = []) => $more + ['name' => $name, 'address' => "https://gitlab.com/acme/$name", 'state' => 'open', 'active' => '', 'via' => '', 'locked' => false];
$team = fn(array $rows) => file_put_contents("$log.sessions", json_encode(['sessions' => [], 'projects' => [], 'repositories' => $rows]));

$team([$row('site')]);
check('merges: a team too old for it: update it, and nothing is offered', str_contains($why(fn() => $rules->merging()), '0.85.0') && str_contains($app->agentRules()->text(), 'by repository: not known now'));

$free = ['merge' => false, 'merge_locked' => ''];
$team([$row('site', $free), $row('cards', ['merge' => true] + $free), $row('theirs', ['merge_locked' => 'client'] + $free), $row('eu', ['merge_locked' => 'europe'] + $free),
    $row('fixed', ['merge_locked' => 'something-new'] + $free), $row('shut', ['merge_locked' => 'closed'] + $free), $row('unknown', ['merge_locked' => 'new'] + $free), $row('text', ['merge' => 'yes'] + $free)]);
$by = fn() => array_column($app->agentRules()->merging(), null, 'name');
$all = $by();
check('merges: one rule for each repository its sessions work on, off unless the team says true', array_map(fn($r) => $r['value'], $all) === ['acme/site' => 'ask', 'acme/cards' => 'allow', 'acme/theirs' => 'ask', 'acme/eu' => 'ask', 'acme/fixed' => 'ask', 'acme/text' => 'ask'], json_encode($all));
check('merges: who holds it is said, and there is no choice', array_map(fn($r) => [$r['from'], $r['options'] === []], array_slice($all, 2, 3)) === ['acme/theirs' => ['A client\'s repository', true], 'acme/eu' => ['Kept for European models', true], 'acme/fixed' => ['My agent team', true]]);

$n = count($posts());
$app->agentRules()->set($all['acme/site']['id'], 'allow');
check('merges: turned on at the team, this repository only, and written down', array_slice($posts(), $n) === [['address' => 'https://gitlab.com/acme/site', 'merge' => true]] && $by()['acme/site']['value'] === 'allow'
    && $app->agentRules()->page()['log'][0]['name'] === 'acme/site');
$app->agentRules()->set($all['acme/site']['id'], 'ask');
check('merges: ... and off again', $by()['acme/site']['value'] === 'ask');
$n = count($posts());
check('merges: a client\'s repository is refused here, nothing is sent', $why(fn() => $app->agentRules()->set($all['acme/theirs']['id'], 'allow')) !== '' && $why(fn() => $app->agentRules()->set('merge.0123456789abcdef', 'allow')) !== ''
    && $why(fn() => $app->codeRepositories()->setMerge("https://gitlab.com/acme/site\n", true)) !== '' && count($posts()) === $n);

// ---- by talking ----
$T = new Tools($app); $id = $all['acme/site']['id'];
check('merges: the assistant reads them', str_contains($T->run('agents_rules', []), "[$id] gitlab.com: acme/site"));
Privacy::$untrusted = false;
$T->run('agents_rules_change', ['changes' => [['id' => $id, 'value' => 'allow']]]);
$p = $app->approvals()->pending();
check('merges: it asks first, on a request that names the repository and says what follows a merge', count($posts()) === $n && count($p) === 1 && str_contains($p[0]['summary'], 'gitlab.com: acme/site') && str_contains($p[0]['summary'], '(1)') && str_contains($p[0]['summary'], 'will then start without you'), json_encode($p));
$app->approvals()->decide((int)$p[0]['id'], true, 'web');
check('merges: ... then changes it', $by()['acme/site']['value'] === 'allow');

// ---- what a session says of a merge ----
$hub = $app->agentHub(); $e = ['session_id' => 'cs-merge', 'cwd' => '/work/site'];
$hub->event($e + ['hook_event_name' => 'SessionStart'], 'box');
$says = fn(string $type, array $merge) => $hub->event($e + ['hook_event_name' => 'Notification', 'notification_type' => $type, 'message' => 'x', 'merge' => $merge], 'box');
$says('merged', ['url' => 'https://gitlab.com/acme/site/-/merge_requests/4', 'commit' => 'abcdef1234', 'branch' => 'main', 'reason' => '']);
$says('merge_refused', ['url' => 'javascript:alert(1)', 'commit' => '"><b>', 'branch' => "ma\u{202e}in", 'reason' => 'a check failed']);
$last = $app->merges()->last();
check('merges: the last ones are kept, the newest first, an odd address or commit left out', count($last) === 2 && !$last[0]['done'] && $last[0]['url'] === '' && $last[0]['commit'] === '' && $last[0]['branch'] === 'main' && $last[0]['reason'] === 'a check failed'
    && $last[1]['done'] && $last[1]['url'] === 'https://gitlab.com/acme/site/-/merge_requests/4', json_encode($last));
$hub->event($e + ['hook_event_name' => 'Notification', 'notification_type' => 'merged', 'merge' => 'junk'], 'box'); $hub->event($e + ['hook_event_name' => 'Notification', 'notification_type' => 'idle_prompt', 'message' => 'y'], 'box');
check('merges: said badly, nothing breaks; another notice is not a merge; no rule moved', count($app->merges()->last()) === 3 && $by()['acme/cards']['value'] === 'allow' && $by()['acme/eu']['value'] === 'ask');

// ---- an organisation that wants every action asked ----
putenv('TALIXIO_RULES=approvals');
check('merges: under « always ask », no choice, and turning it on is refused', $by()['acme/site']['options'] === [] && $by()['acme/site']['from'] === 'Your organisation' && $why(fn() => $app->merges()->set('https://gitlab.com/acme/eu', true)) !== '');

Privacy::$untrusted = false;
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
