<?php
declare(strict_types=1);
// 1.267.0: « Objectives » in Talia's app: one list whoever works on them (GET /api/talia/goals), with the progress that is
// known and nothing estimated; one is stopped from there (POST /api/talia/goals/<id>/stop), only when it runs.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, I18n};

$d = test_dir('talia-goals');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = []; $app->agentHub();
$goals = fn(): array => $app->taliaGoals()->all();
check('talia goals: none, an empty list', $goals() === []);

$now = time();
$session = function (string $title, string $state, int $at, array $result = [], string $why = '') use ($app): int {
    $app->store->q("INSERT INTO agent_goals(machine, cwd, title, prompt, checks, state, runs, result, why, created, updated) VALUES('m', '/home/dev/site', ?, 'p', '[]', ?, 3, ?, ?, ?, ?)",
        [$title, $state, $result ? json_encode($result) : '', $why, $at, $at]);
    return (int)$app->store->q('SELECT MAX(id) FROM agent_goals')->fetchColumn();
};
$ended = $session('Old site', 'done', $now - 60);
$works = $session('New site', 'working', $now - 7200, [['cmd' => 'make test', 'ok' => true], ['cmd' => 'make lint', 'ok' => false]]);
$asks = $session('Backups', 'needs_you', $now - 86400, [], 'Which **disk**?');
$roles = $app->store->addDirective('Conference', 'Find a place', 2, 0);
foreach (['done', 'running'] as $status) $app->store->updateJob($app->store->addJob('part', 'x', 'fast', 0.0, 'worker'), ['directive' => $roles, 'role' => "role $status", 'status' => $status]);
$app->store->set('team.dev', json_encode([['id' => 'm-1', 'title' => 'Export', 'project' => 'shop', 'state' => 'achieved', 'created' => $now - 900, 'seen' => $now - 300, 'ended' => $now - 300, 'told' => true, 'result' => "Long report.\nAloud: The export works."]]));
$app->store->set('team.visibility', json_encode([['id' => 'v-1', 'title' => 'Be known', 'targets' => '500 visitors', 'state' => 'running', 'created' => $now - 9000, 'runs' => [
    ['channel' => 'post', 'state' => 'achieved', 'title' => 'First post', 'due' => 0, 'started' => $now - 3600, 'link' => '', 'mission' => 'x'],
    ['channel' => 'article', 'state' => 'waiting', 'title' => '', 'due' => $now + 600, 'started' => $now, 'link' => '', 'mission' => '']]]]));
$list = $goals(); $by = array_column($list, null, 'title');
check('talia goals: everyone\'s, what waits for you first, what ended last', count($list) === 6 && $list[0]['title'] === 'Backups' && array_column(array_slice($list, 4), 'look') === ['done', 'done'], json_encode(array_column($list, 'title')));
check('talia goals: a session\'s progress is its checks', $by['New site']['done'] === 1 && $by['New site']['of'] === 2 && $by['New site']['place'] === 'site' && array_column($by['New site']['facts'], 'look') === ['done', 'works'], json_encode($by['New site']));
check('talia goals: what it asks is plain text', $by['Backups']['look'] === 'waits' && $by['Backups']['note'] === 'Which disk?' && $by['Backups']['of'] === 0, json_encode($by['Backups']));
check('talia goals: a team\'s progress is its parts', $by['Conference']['done'] === 1 && $by['Conference']['of'] === 2 && $by['Conference']['look'] === 'works', json_encode($by['Conference']));
check('talia goals: an ended development says its short report, not the long one', $by['Export']['note'] === 'The export works.' && $by['Export']['look'] === 'done' && !$by['Export']['can_stop'], json_encode($by['Export']));
check('talia goals: publications, the latest first; one to come has no age', array_column($by['Be known']['facts'], 'what') === ['an article', 'First post'] && $by['Be known']['facts'][0]['ago'] === '' && $by['Be known']['facts'][1]['ago'] !== '', json_encode($by['Be known']));

$refused = function (string $id) use ($app): string { try { $app->taliaGoals()->stop($id); return ''; } catch (InvalidArgumentException $e) { return $e->getMessage(); } };
check('talia goals: one that ended is not stopped, an unknown one neither', $refused("session-$ended") === 'This objective is not running.' && $refused('session-999') === 'no such objective' && $refused('nothing') === 'no such objective');
foreach (["session-$works", "roles-$roles", 'visibility-v-1'] as $id) check("talia goals: $id stopped, said by its name", str_contains($app->taliaGoals()->stop($id), '«') && !array_column($goals(), 'can_stop', 'id')[$id]);
check('talia goals: the one that waited is left alone', array_column($goals(), 'can_stop', 'id')["session-$asks"] === true);

$french = [];
foreach (['working', 'checking its work', 'waiting for you', 'writing its report', 'starting', 'stopped', 'paused', 'failed', 'expired', 'could not be done', 'done', 'run {n} of {max}', '{ok} of {n} checks pass', '{ok} of {n} done',
    'A team of roles', '{n} publications so far', 'My agent team', 'an article', 'a post', 'no such objective', 'This objective is not running.'] as $k) if (I18n::tl('fr', $k) === $k) $french[] = $k;
check('talia goals: every word of it has its French', !$french, implode(', ', $french));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");

$A = web_app(test_dir('talia-goals-web'), ['TALIXIO_WEB_PASSWORD' => 'pw-goals-1234']);
check('talia goals: nothing without signing in', $A('/api/talia/goals', null, 'x')['_code'] === 401 && $A('/api/talia/goals/session-1/stop', [], 'x')['_code'] === 401);
$A('/api/login', ['password' => 'pw-goals-1234'], 'me');
check('talia goals: the route', $A('/api/talia/goals', null, 'me')['goals'] === [] && $A('/api/talia/goals/session-1/stop', [], 'me')['_code'] === 404);
