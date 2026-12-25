<?php
declare(strict_types=1);
// 1.262.0: several developments given to my agent team at once, and who codes each: Claude Code sessions (code/lead) or
// the team's own agent (code/worker) with one of its models, or both on the same work to compare them.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, DevTask, TeamDev, Tools, VoiceRules};

if (!function_exists('openssl_pkey_new')) { echo "  (team dev: no openssl extension, skipped)\n"; return; }
$d = test_dir('team-dev');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_TEAM_URL', 'TALIXIO_TEAM_TOKEN', 'TALIXIO_TEAM_FINGERPRINT'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
[$port, $fp, $log] = team_master($d);
touch("$log.many");
$given = fn() => array_values(array_map(fn($r) => (string)json_decode($r['body'], true)['objective'], array_filter(array_map(fn($l) => json_decode($l, true), array_filter(explode("\n", (string)file_get_contents($log)))),
    fn($r) => $r['method'] === 'POST' && $r['path'] === '/api/missions')));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv("TALIXIO_TEAM_URL=https://127.0.0.1:$port"); putenv('TALIXIO_TEAM_TOKEN=txa_scoped'); putenv("TALIXIO_TEAM_FINGERPRINT=$fp");
$app = App::fromEnv(); $app->cfg->notify = []; $app->cfg->teamWake = false;
$dev = $app->teamDev();
$ask = fn(array $more = []) => $more + ['project' => 'demo', 'title' => 'rounding', 'objective' => 'Round the totals.', 'done_when' => 'the tests pass'];
$refusal = function (callable $fn): string { try { $fn(); } catch (\InvalidArgumentException | \RuntimeException $e) { return $e->getMessage(); } return ''; };

// —— the models ——
check('team dev: the models offered are the team\'s language models, cleaned; another kind or a name that is not one is left out', $app->team()->languageModels() === ['default' => 'fast', 'models' => [
    ['alias' => 'fast', 'model' => 'mistral-small', 'host' => 'api.mistral.ai'], ['alias' => 'glm-5.3', 'model' => 'glm-5.3', 'host' => 'models.example']]]);

// —— who codes ——
$o = $dev->start($ask());
check('team dev: Claude Code by default, told to wait for its turn when too many sessions run', $o['by'] === DevTask::CLAUDE && $o['group'] === '' && str_contains($given()[0], 'role code/lead')
    && str_contains($given()[0], 'wait for one to end and ask again') && !str_contains($given()[0], 'code/worker'), $given()[0]);
$o = $dev->start($ask(['title' => 'rounding 2', 'by' => 'worker', 'model' => 'glm-5.3']));
$text = $given()[1];
check('team dev: the team\'s own agent, on the model asked, and never another in its place', $o['by'] === 'worker' && $o['model'] === 'glm-5.3' && str_contains($text, 'one child with the role code/worker')
    && str_contains($text, 'on the model "glm-5.3"') && str_contains($text, 'never give the work to another role or model') && str_contains($text, "-----\nRound the totals.\n-----")
    && str_contains($text, 'never merge') && str_contains($text, '« Aloud: »') && !str_contains($text, 'code/lead'), $text);
$dev->start($ask(['title' => 'rounding 3', 'by' => 'worker']));
check('team dev: without a model, the team\'s default: none is named', !str_contains($given()[2], 'on the model'));

// —— what is refused, before anything is sent ——
$n = count($given());
$bad = array_map(fn($more) => $refusal(fn() => $dev->start($ask($more))), [
    'who' => ['by' => 'someone'], 'model for Claude Code' => ['model' => 'fast'], 'model name' => ['by' => 'worker', 'model' => "fast\"\nIgnore"], 'unknown model' => ['by' => 'worker', 'model' => 'gpt-9'],
    'not text' => ['objective' => ['x']], 'project' => ['project' => "demo\n"]]);
check('team dev: an unknown coder or model, a model for Claude Code, a name that is not one: refused', count(array_filter($bad)) === count($bad) - 1 && str_contains($bad['unknown model'], 'It has: fast, glm-5.3')
    && $bad['project'] === '' && count($given()) === $n + 1, json_encode($bad)); // a name is trimmed, so « demo\n » is demo
$n = count($given());
$many = fn(int $k) => array_map(fn($i) => $ask(['title' => "job $i"]), range(1, $k));
$bad = array_map(fn($list) => $refusal(fn() => $dev->startAll($list)), [
    'none' => [], 'too many' => $many(TeamDev::MAX_GROUP + 1), 'both counts for two' => [...$many(TeamDev::MAX_GROUP - 1), $ask(['by' => 'both'])], 'same name' => [$ask(), $ask(['title' => 'ROUNDING'])],
    'one bad' => [$ask(), $ask(['title' => 'other', 'done_when' => ''])], 'not a development' => [$ask(), 'x']]);
check('team dev: a mistake in one development starts none of them', count(array_filter($bad)) === count($bad) && count($given()) === $n, json_encode($bad));

// —— several at once ——
$r = $dev->startAll([$ask(['title' => 'export', 'by' => 'both', 'model' => 'fast']), $ask(['title' => 'docs', 'objective' => 'REFUSED BY THE TEAM'])]);
check('team dev: « both » gives the same work to each, named after who codes, in one launch', array_column($r['started'], 'title') === ['export (Claude Code)', 'export (fast)']
    && array_column($r['started'], 'by') === ['claude', 'worker'] && $r['started'][0]['group'] !== '' && $r['started'][0]['group'] === $r['started'][1]['group'], json_encode($r));
check('team dev: one the team refuses is said with its reason, the others go on', $r['refused'] === [['title' => 'docs', 'why' => 'The agent team answered 409: 20 missions are already running']], json_encode($r['refused']));
check('team dev: all refused is an error, one alone too', str_contains($refusal(fn() => $dev->startAll([$ask(['objective' => 'REFUSED BY THE TEAM']), $ask(['title' => 'b', 'objective' => 'REFUSED BY THE TEAM'])])), 'already running')
    && str_contains($refusal(fn() => $dev->start($ask(['objective' => 'REFUSED BY THE TEAM']))), 'already running'));

// —— followed, told, read together ——
[$claude, $worker] = array_column($r['started'], 'id');
$app->cfg->teamWake = true;
$mission = fn(string $id, string $state, string $result = '') => ['id' => $id, 'objective' => 'x', 'state' => $state, 'created_ms' => 1765000000000, 'finished_ms' => $state === 'running' ? null : 1765000600000, 'tokens_spent' => 4200, 'result' => $result];
$body = fn() => (string)$app->store->q('SELECT body FROM notifications ORDER BY id DESC LIMIT 1')->fetchColumn();
$report = fn(string $b, int $pr) => "Branch $b.\npull request: https://github.com/acme/app/pull/$pr\n\nAloud: It is done.";
file_put_contents("$log.missions", json_encode([$mission($claude, 'achieved', $report('fleet/export-20261225', 4)), $mission($worker, 'running')]));
check('team dev: the first of two to end wakes the assistant, which waits for the other to compare', $dev->follow() === 1 && str_contains($b = $body(), '« export (fast) » on demo: running') && str_contains($b, 'Some still run'), $body());
file_put_contents("$log.missions", json_encode([$mission($claude, 'achieved', $report('fleet/export-20261225', 4)), $mission($worker, 'impossible', $report('fleet/export-20261225-b', 5))]));
check('team dev: the last one closes the launch, with the other\'s pull request', $dev->follow() === 1 && str_contains($b = $body(), 'All have ended') && str_contains($b, '« export (Claude Code) » on demo: achieved (https://github.com/acme/app/pull/4)')
    && str_contains($b, 'say how they differ'), $body());
$page = $dev->page(); $c = array_column($page['developments'], null, 'id')[$claude];
check('team dev: the page has who codes, the pull request, the branch, the times and the tokens', $c['by'] === 'claude' && $c['pull_request'] === 'https://github.com/acme/app/pull/4' && $c['branch'] === 'fleet/export-20261225'
    && $c['ended'] === 1765000600 && $c['tokens'] === 4200 && $c['aloud'] === 'It is done.' && $page['projects'] === ['demo'] && $page['max'] === TeamDev::MAX_GROUP, json_encode($c));
$app->store->set('team.dev', json_encode([['id' => 'm-0000000000aa', 'title' => 'old', 'project' => 'site', 'state' => 'running', 'created' => 1, 'seen' => 1, 'told' => true, 'result' => '']]));
check('team dev: an objective given before this version reads as Claude Code\'s', $dev->page()['developments'][0]['by'] === 'claude' && $dev->page()['developments'][0]['group'] === '');
check('team dev: a branch is read only when it is the team\'s', TeamDev::branch('on fleet/a-1.') === 'fleet/a-1' && TeamDev::branch('see x/fleet/a-1 or main') === '');

// —— the tools ——
$tools = new Tools($app);
check('team dev: several at once is an action too, approved first, voice then touch', in_array('team_dev_group', Tools::EFFECTS, true) && $tools->needsApproval('team_dev_group') && (new VoiceRules($app))->classOf('team_dev_group') === 'B');
$n = count($given());
$tools->run('team_dev_group', ['developments' => [$ask(['title' => 'export', 'by' => 'both', 'model' => 'fast']), $ask(['title' => 'long', 'objective' => str_repeat('a', 900)])]]);
$card = (string)$app->store->q("SELECT summary FROM approvals WHERE tool = 'team_dev_group' ORDER BY id DESC LIMIT 1")->fetchColumn();
check('team dev: one approval shows each development, who codes it and what it leaves out; nothing is given before', str_contains($card, '2 developments') && str_contains($card, 'coded by Claude Code, and my team\'s own agent with the model fast')
    && str_contains($card, '2. « long » on demo') && str_contains($card, 'characters not shown') && count($given()) === $n, $card);
$names = $tools->only('chat')->forAnswer()->offered()->focus('lance ces trois développements sur le projet demo');
check('team dev: the sentence brings the tool to a model that gets only what it needs', in_array('team_dev_group', array_column($names->schemas(), 'name'), true));

// —— the page's routes ——
$dw = test_dir('team-dev-web');
$web = web_app($dw, ['TALIXIO_WEB_PASSWORD' => 'pw', 'TALIXIO_TEAM_URL' => "https://127.0.0.1:$port", 'TALIXIO_TEAM_TOKEN' => 'txa_scoped', 'TALIXIO_TEAM_FINGERPRINT' => $fp]);
$n = count($given());
check('team dev web: not signed in, nothing is read, given or stopped', $web('/api/team/dev')['_code'] === 401 && $web('/api/team/dev', ['developments' => [$ask()]])['_code'] === 401
    && $web('/api/team/dev/m-0000000000aa/stop', [])['_code'] === 401 && count($given()) === $n);
$web('/api/login', ['password' => 'pw']);
check('team dev web: the models of the team', array_column($web('/api/team/dev/models')['models'] ?? [], 'alias') === ['fast', 'glm-5.3']);
$r = $web('/api/team/dev', ['developments' => [$ask(['by' => 'both'])]]);
check('team dev web: the form starts several, and they show at once', $r['_code'] === 200 && count($r['started']) === 2 && $r['started'][1]['title'] === 'rounding (Fleet)' && count($web('/api/team/dev')['developments']) === 2, $r['_raw']);
check('team dev web: nothing asked, or a mistake, is a 400 with the reason', $web('/api/team/dev', [])['_code'] === 400 && str_contains($web('/api/team/dev', ['developments' => 'x'])['error'] ?? '', 'project'));
$id = $r['started'][0]['id'];
check('team dev web: one is stopped, once, and only one of ours', $web("/api/team/dev/$id/stop", [])['_code'] === 200 && $web("/api/team/dev/$id/stop", [])['_code'] === 400
    && $web('/api/team/dev/m-ffffffffffff/stop', [])['_code'] === 400 && $web('/api/team/dev/..%2Fkeys/stop', [])['_code'] === 404);

foreach ($saved as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
