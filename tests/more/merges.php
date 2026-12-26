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
    && $app->agentRules()->page()['log'][0]['detail'] === 'gitlab.com/acme/site');
$app->agentRules()->set($all['acme/site']['id'], 'ask');
check('merges: ... and off again', $by()['acme/site']['value'] === 'ask');
$n = count($posts());
check('merges: a client\'s repository is refused here, nothing is sent', $why(fn() => $app->agentRules()->set($all['acme/theirs']['id'], 'allow')) !== '' && $why(fn() => $app->agentRules()->set('merge.0123456789abcdef', 'allow')) !== ''
    && $why(fn() => $app->codeRepositories()->setMerge("https://gitlab.com/acme/site\n", true)) !== '' && count($posts()) === $n);

file_put_contents("$log.sessions", json_encode(['warning' => "stop « menu »\u{202e}"] + json_decode((string)file_get_contents("$log.sessions"), true)));
check('merges: an open session that could not be told: the team\'s warning is given back', $app->agentRules()->set($all['acme/site']['id'], 'allow')['warning'] === 'stop « menu »' && $app->agentRules()->set($all['acme/site']['id'], 'ask')['warning'] === 'stop « menu »'
    && $app->codeRepositories()->set('https://gitlab.com/acme/text', 'open')['warning'] === 'stop « menu »');
file_put_contents("$log.sessions", json_encode(['warning' => ''] + json_decode((string)file_get_contents("$log.sessions"), true)));

// ---- by talking ----
$T = new Tools($app); $id = $all['acme/site']['id'];
check('merges: the assistant reads them', str_contains($T->run('agents_rules', []), "[$id] gitlab.com: acme/site"));
Privacy::$untrusted = false; $n = count($posts());
$T->run('agents_rules_change', ['changes' => [['id' => $id, 'value' => 'allow']]]);
$p = $app->approvals()->pending();
check('merges: it asks first, on a request that names the repository and says what follows a merge', count($posts()) === $n && count($p) === 1 && str_contains($p[0]['summary'], 'gitlab.com/acme/site') && !str_contains($p[0]['summary'], "\n") && str_contains($p[0]['summary'], 'will then start without you'), json_encode($p));
$app->approvals()->decide((int)$p[0]['id'], true, 'web');
check('merges: ... then changes it', $by()['acme/site']['value'] === 'allow');

$long = 'group/' . str_repeat('part-', 20);
$team([$row('site', $free), $row('cards', ['merge' => true] + $free), $row('a', ['address' => "https://gitlab.com/{$long}test"] + $free), $row('b', ['address' => "https://gitlab.com/{$long}production"] + $free),
    $row('c', ['address' => 'https://gitlab.com:8443/acme/site'] + $free), $row('eu', ['merge' => true, 'merge_locked' => 'europe']), $row('crew', ['merge_locked' => 'fleet'] + $free)]);
$ids = array_column($app->agentRules()->merging(), 'id'); $read = array_map(fn($i) => $app->agentRules()->preview([['id' => $i, 'value' => 'allow']]), [$ids[0], $ids[2], $ids[3], $ids[4]]);
check('merges: two repositories never read alike in what the person agrees to: the end of a long name, the port', count(array_unique($read)) === 4 && str_contains($read[2], 'production') && str_contains($read[3], 'gitlab.com:8443/acme/site'), json_encode($read));
check('merges: a merge is allowed alone, never behind other changes', str_starts_with($T->run('agents_rules_change', ['changes' => [['id' => 'level.L1', 'value' => 'tell'], ['id' => $ids[0], 'value' => 'allow']]]), 'error:') && $app->approvals()->pending() === []);
check('merges: a repository held by another rule can still be turned off, not on', array_keys($by()['acme/eu']['options']) === ['ask'] && $why(fn() => $app->agentRules()->set($by()['acme/eu']['id'], 'ask')) === '' && $by()['acme/eu']['value'] === 'ask' && $by()['acme/eu']['options'] === []);
check('merges: the team\'s own repository has no choice', $by()['acme/crew']['options'] === [] && $by()['acme/crew']['from'] === 'It installs itself after a merge');

// ---- what a session says of a merge ----
$hub = $app->agentHub(); $e = ['session_id' => 'cs-merge', 'cwd' => '/work/site'];
$hub->event($e + ['hook_event_name' => 'SessionStart'], 'box');
$says = fn(string $type, array $merge) => $hub->event($e + ['hook_event_name' => 'Notification', 'notification_type' => $type, 'message' => 'x', 'merge' => $merge], 'box');
$says('merged', ['url' => 'https://gitlab.com/acme/site/-/merge_requests/4', 'commit' => 'abcdef1234', 'branch' => 'main', 'reason' => '']);
$says('merge_refused', ['url' => 'javascript:alert(1)', 'commit' => '"><b>', 'branch' => "ma\u{202e}in", 'reason' => 'a check failed']);
$last = $app->merges()->last();
check('merges: merges and refusals are kept, an odd address or commit left out', count($last) === 2 && !$last[1]['done'] && $last[1]['url'] === '' && $last[1]['commit'] === '' && $last[1]['branch'] === 'main' && $last[1]['reason'] === 'a check failed'
    && $last[0]['done'] && $last[0]['url'] === 'https://gitlab.com/acme/site/-/merge_requests/4', json_encode($last));
$told = fn() => $app->notifier()->inbox(1)[0] ?? [];
$says('merged', ['url' => 'https://gitlab.com/acme/site/-/merge_requests/4', 'commit' => 'abcdef1234', 'branch' => 'main', 'reason' => '']);
check('merges: said twice, written once; the person was told', count($app->merges()->last()) === 2 && str_contains((string)json_encode($told()), 'An agent merged its work'), json_encode($told()));
foreach (['https://evil.example/login', 'https://gitlab.com/acme/site-evil/login', 'https://gitlab.com/acme/site/../../evil/x', 'https://gitlab.com/acme/site@evil.example/x'] as $bad) {
    $says('merged', ['url' => $bad, 'commit' => substr(sha1($bad), 0, 10), 'branch' => 'main']);
    check("merges: an address outside the team's repositories is not passed on: $bad", $app->merges()->last()[0]['url'] === '' && !str_contains((string)json_encode($told()), 'evil') && str_contains((string)json_encode($told()), 'says it merged'));
}
$says('merge_refused', ['url' => '', 'commit' => '', 'branch' => 'main', 'reason' => '']);
check('merges: refused before the forge was asked, the reason is the message', in_array('x', array_column($app->merges()->last(), 'reason'), true));
$app->store->set('agents.merges.refused', json_encode([['ts' => 5] + array_values(array_filter($app->merges()->last(), fn($l) => $l['reason'] === 'x'))[0]]));
$says('merge_refused', ['branch' => 'main']);
$again = array_values(array_filter($app->merges()->last(), fn($l) => !$l['done']));
check('merges: the same refusal another day is shown at its new date, once', count($again) === 1 && $again[0]['ts'] > 5, json_encode($again));
for ($i = 0; $i < 60; $i++) $says('merge_refused', ['reason' => "no $i"]);
check('merges: many refusals never push a merge out', count(array_filter($app->merges()->last(), fn($l) => $l['done'])) === 5);
$errors = []; set_error_handler(function (int $n, string $m) use (&$errors) { $errors[] = $m; return true; });
$says('merged', ['url' => ['x'], 'commit' => ['x'], 'branch' => ['x'], 'reason' => ['x']]); restore_error_handler();
check('merges: a list in place of a text is left out', $errors === [] && !str_contains((string)json_encode($app->merges()->last()), 'Array'), json_encode($errors));
$hub->event($e + ['hook_event_name' => 'Notification', 'notification_type' => 'merged', 'merge' => 'junk'], 'box'); $hub->event($e + ['hook_event_name' => 'Notification', 'notification_type' => 'idle_prompt', 'message' => 'y'], 'box');
check('merges: said badly, nothing breaks; another notice is not a merge; no rule moved', $by()['acme/cards']['value'] === 'allow' && $by()['acme/eu']['value'] === 'ask');

// ---- an organisation that wants every action asked ----
putenv('TALIXIO_RULES=approvals');
check('merges: under « always ask », no choice, and turning it on is refused', $by()["{$long}test"]['options'] === [] && $by()['acme/cards']['from'] === 'Your organisation' && array_keys($by()['acme/cards']['options']) === ['ask'] && $why(fn() => $app->merges()->set('https://gitlab.com/acme/eu', true)) !== '');

file_put_contents("$log.sessions", json_encode(['sessions' => [], 'projects' => [], 'stuck' => ['https://gitlab.com/acme/stuck'], 'repositories' => [$row('stuck', ['merge' => true] + $free), $row('cards', ['merge' => true] + $free)]]));
$n = count($posts()); $app->merges()->enforce();
check('merges: ... at each repository, even after one that does not answer', array_column(array_slice($posts(), $n), 'address') === ['https://gitlab.com/acme/stuck', 'https://gitlab.com/acme/cards']);
$team([$row('cards', ['merge' => true] + $free)]); $app->merges()->enforce();
check('merges: ... and what was allowed before that rule is turned off at the team', !array_filter($app->agentRules()->merging(), fn($r) => $r['value'] === 'allow'));

Privacy::$untrusted = false;
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
