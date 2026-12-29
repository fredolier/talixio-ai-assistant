<?php
declare(strict_types=1);
// 1.279.0: the Projects page. Everything entrusted in one list, whoever carries it out; what the person decides about a
// mission goes to the engine concerned; the page's own conversation is a space nobody can rename, delete or find by name.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Missions, MissionSources, MissionTools, MissionWords, Privacy, Spaces, Tools, TeamMissions};

$d = test_dir('missions');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_FEATURES_OFF', 'TALIXIO_TRADE'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
foreach (['TALIXIO_PROVIDER' => 'echo', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_EMBEDDINGS' => 'off'] as $k => $v) putenv("$k=$v");
putenv("TALIXIO_DATA_DIR=$d");
$app = App::fromEnv(); $app->cfg->notify = [];
$hub = $app->agentHub(); $st = $app->store; $now = time(); $ms = $app->missions();
$throws = function (callable $f): string { try { $f(); return ''; } catch (\InvalidArgumentException $e) { return $e->getMessage(); } };
$by = fn(string $id) => array_values(array_filter($app->missions()->all(), fn($m) => $m['id'] === $id))[0] ?? null;
check('missions: nothing entrusted, an empty list and no project', $ms->page()['missions'] === [] && $ms->page()['projects'] === [] && str_contains($ms->text(fn() => true), 'nothing is entrusted'));
$st->set('missions.since', (string)($now - 3600));

// ---- one shape for every engine ----
$job = function (string $title, string $status, array $more = []) use ($st, $now): int {
    $f = $more + ['created' => $now - 900, 'title' => $title, 'instructions' => 'Compare the offers', 'tier' => 'standard', 'max_cost_usd' => 2, 'status' => $status, 'result' => '', 'finished' => in_array($status, ['queued', 'running'], true) ? null : $now - 60, 'cost_usd' => 0.4];
    $st->q('INSERT INTO jobs(' . implode(',', array_keys($f)) . ') VALUES(' . implode(',', array_fill(0, count($f), '?')) . ')', array_values($f));
    return (int)$st->db->lastInsertId();
};
file_put_contents("$d/offers", '# Offers'); $note = $app->files()->save("$d/offers", 'Offers.md', 'text/markdown', '/Reports');
$read = $job('Compare three offers', 'done', ['result' => "# Report\nThe **second** offer is the [cheapest](https://x.example).", 'report_file' => $note]);
$bad = $job('Find the 2019 contract', 'failed', ['result' => 'cost cap reached']);
$run = $job('Write the study', 'running'); $queued = $job('Then translate it', 'queued');
$old = $job('Before the page existed', 'done', ['created' => $now - 90000, 'finished' => $now - 80000]);
$job('Learned alone', 'done', ['kind' => 'reflect']); $job('Much older', 'done', ['created' => $now - 40 * 86400, 'finished' => $now - 40 * 86400]);
$st->q("INSERT INTO directives(ts, title, goal, status) VALUES(?, 'Prepare the talk', 'g', 'running')", [$now - 500]); $dir = (int)$st->db->lastInsertId();
$job('w1', 'done', ['kind' => 'worker', 'directive' => $dir, 'role' => 'market-analyst']); $w2 = $job('w2', 'running', ['kind' => 'worker', 'directive' => $dir, 'role' => 'writer']);
$goal = function (string $title, string $state, string $ask = '', string $session = '') use ($st, $now): int {
    $st->q("INSERT INTO agent_goals(machine, cwd, title, prompt, checks, state, runs, result, ask, session, created, updated) VALUES('laptop', '/home/dev/site', ?, 'p', '[]', ?, 1, ?, ?, ?, ?, ?)",
        [$title, $state, json_encode([['cmd' => 'npm test', 'ok' => true], ['cmd' => 'npm run lint', 'ok' => false]]), $ask, $session, $now - 300, $now - 30]);
    return (int)$st->db->lastInsertId();
};
$g = $goal('Faster home page', 'working', '', 'claude-code:covered');
$gq = $goal('New import', 'needs_you', json_encode(['why' => 'Two formats are possible.', 'text' => 'Keep both']));
$session = function (string $id, string $state, string $last, string $question = '', int $seen = 0, string $asked = 'Fix the invoice total') use ($st, $now): void {
    $st->q('INSERT INTO agent_sessions(id, agent, machine, cwd, state, last_message, question, started, updated, seen) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$id, 'claude-code', 'laptop', '/home/dev/billing', $state, $last, $question, $now - 200, $now - 20, $seen]);
    $st->q("INSERT INTO agent_events(session, ts, who, kind, text) VALUES(?, ?, 'you', 'prompt', ?)", [$id, $now - 200, $asked]);
};
$session('claude-code:covered', 'working', 'x'); $session('claude-code:ask', 'waiting', "Which one?\nA) small\nB) large"); $session('claude-code:end', 'waiting', 'The total is right again.');
$session('claude-code:perm', 'permission', 'x', 'Bash: git push'); $session('claude-code:seen', 'waiting', 'All done.', '', $now); $session('claude-code:off', 'stopped', 'Halted.');
$st->q("INSERT INTO agent_cost(id, machine, cost, first_ts, ts) VALUES('claude-code:end', 'laptop', 1.25, ?, ?)", [$now, $now]);
$dev = (new ReflectionClassConstant(Talixio\TeamDev::class, 'KEY'))->getValue();
$st->set($dev, json_encode([['id' => 'm-dev', 'title' => 'Cards', 'project' => 'cards', 'state' => 'achieved', 'objective' => 'Add cards', 'created' => $now - 400, 'seen' => $now - 50, 'ended' => $now - 50, 'told' => true, 'result' => "pull request: https://github.com/acme/cards/pull/7\nAloud: The cards are ready."]]));
$st->set((new ReflectionClassConstant(TeamMissions::class, 'KEY'))->getValue(), json_encode([['id' => 'm-1', 'objective' => 'List the firms', 'created' => $now - 100, 'told' => false], ['id' => 'm-2', 'kind' => 'compose', 'objective' => 'A sales team', 'created' => $now - 100, 'told' => true, 'phase' => 'approval']]));
$st->set((new ReflectionClassConstant(Talixio\TeamVisibility::class, 'KEY'))->getValue(), json_encode([['id' => 'v1', 'title' => 'Be known', 'state' => 'running', 'targets' => '1000 views', 'created' => $now - 100, 'runs' => [['channel' => 'post', 'title' => 'First', 'state' => 'achieved', 'mission' => '', 'due' => 0, 'started' => $now - 90, 'link' => '', 'told' => true]]]]));

$list = $ms->all(); $states = array_column($list, 'state', 'id');
$want = ["job-$read" => 'read', "job-$bad" => 'bad', "job-$run" => 'work', "job-$queued" => 'work', "job-$old" => 'done', "roles-$dir" => 'work', "goal-$g" => 'work', "goal-$gq" => 'wait', 'session-claude-code:ask' => 'wait', 'session-claude-code:perm' => 'wait',
    'session-claude-code:end' => 'read', 'session-claude-code:seen' => 'done', 'session-claude-code:off' => 'stop', 'development-m-dev' => 'read', 'team-m-1' => 'work', 'team-m-2' => 'wait', 'visibility-v1' => 'work'];
ksort($states); ksort($want);
check('missions: every engine in one list, one state each; a role, a session an objective runs, what is learned alone and what ended long ago are left out', $states === $want, json_encode(array_diff_assoc($states, $want) + array_diff_key($want, $states)));
check('missions: what waits comes first, then what is to read, stuck, under way, ended', array_values(array_unique(array_column($list, 'state'))) === ['wait', 'read', 'bad', 'work', 'done', 'stop']
    || array_values(array_unique(array_column($list, 'state'))) === ['wait', 'read', 'bad', 'work', 'stop', 'done'], implode(' ', array_column($list, 'state')));
$m = $by("job-$read");
check('missions: a job gives its last word without Markdown, its document, its cost and its cap', $m['note'] === 'The second offer is the cheapest.' && $m['documents'][0]['name'] === 'Offers.md' && $m['cost'] === 0.4 && $m['cap'] === 2.0, json_encode($m));
$m = $by("roles-$dir");
check('missions: the roles of a team are its steps, in plain words', array_column($m['steps'], 'name') === ['Market analyst', 'Writer'] && [$m['done'], $m['of']] === [1, 2] && array_column($m['steps'], 'state') === ['done', 'now'], json_encode($m['steps']));
check('missions: the checks of an objective are its steps, its repository its project', $by("goal-$g")['of'] === 2 && $by("goal-$g")['project'] === 'site' && $by("goal-$gq")['ask']['text'] === 'Keep both');
check('missions: a session is named by what it was asked, with its cost as an estimate', $by('session-claude-code:end')['title'] === 'Fix the invoice total' && $by('session-claude-code:end')['cost'] === 1.25 && $by('session-claude-code:end')['estimated']
    && $by('session-claude-code:perm')['asks'] === 'permission' && $by('session-claude-code:ask')['session']['id'] === 'claude-code:ask');
check('missions: a development links its pull request', $by('development-m-dev')['documents'][0]['url'] === 'https://github.com/acme/cards/pull/7' && $by('development-m-dev')['note'] === 'The cards are ready.');
foreach (array_keys($want) as $id) { $one = $ms->one($id)['mission']; if ($one['id'] !== $id || !$one['rights'] || !isset($one['asked'], $one['result'], $one['technical'])) $broken[] = $id; }
check('missions: each opens, with what was asked, its result, what its agent may do', !isset($broken), implode(' ', $broken ?? []));
check('missions: one that is unknown is refused', $throws(fn() => $ms->one('job-9999')) === 'no such mission' && $throws(fn() => $ms->act('nope', 'stop')) === 'no such mission');

// ---- what the person decides ----
$ms->act("job-$read", 'read'); $ms->act('session-claude-code:end', 'read');
check('missions: read, it is finished, and a session is seen on its board too', $by("job-$read")['state'] === 'done' && $by('session-claude-code:end')['state'] === 'done' && (int)$hub->get('claude-code:end')['seen'] > 0);
$ms->act("job-$bad", 'project', '  Contracts   2019 '); $ms->act("job-$run", 'project', 'contracts 2019');
check('missions: filed in a project, under one spelling', $by("job-$bad")['project'] === 'Contracts 2019' && $by("job-$run")['project'] === 'Contracts 2019' && $ms->page()['projects'][0] !== '' && in_array('Contracts 2019', $ms->page()['projects'], true));
$r = $ms->act("job-$bad", 'correct', 'Look in the archive');
$next = $st->job((int)substr($r['id'], 4));
check('missions: a correction goes on from there, in the same project, and the earlier one no longer asks for attention', str_contains($next['instructions'], 'Look in the archive') && (int)$next['parent'] === $bad && $by($r['id'])['project'] === 'Contracts 2019' && $by("job-$bad")['state'] === 'stop', json_encode($by("job-$bad")));
$cont = $app->jobs()->continue($bad);
check('missions: gone on from the chat, it stays in its project too', $by("job-$cont")['project'] === 'Contracts 2019');
$ms->act("job-$bad", 'project', '');
check('missions: taken out of its project', $by("job-$bad")['project'] === '');
check('missions: what it cannot do is refused: stop what ended, correct what runs, an empty answer', $throws(fn() => $ms->act("job-$old", 'stop')) !== '' && $throws(fn() => $ms->act("job-$run", 'correct', 'x')) !== '' && $throws(fn() => $ms->act("goal-$gq", 'answer', ' ')) === 'Write the reply.'
    && $throws(fn() => $ms->act("job-$run", 'answer', 'x')) !== '' && $throws(fn() => $ms->act("job-$run", 'rename')) === 'no such action' && $throws(fn() => $ms->act("goal-$g", 'continue')) !== '');
$ms->act("job-$run", 'stop'); $ms->act("roles-$dir", 'stop'); $ms->act("goal-$g", 'stop'); $ms->act('session-claude-code:ask', 'stop'); $ms->act('visibility-v1', 'stop');
check('missions: one stop, whoever carries it out', $st->job($run)['status'] === 'cancelled' && $st->directive($dir)['status'] === 'cancelled' && $st->job($w2)['status'] === 'cancelled' && $hub->goals()->get($g)['state'] === 'stopped'
    && $by('session-claude-code:ask')['state'] === 'stop' && $app->teamVisibility()->running() === null);
$ms->act('session-claude-code:seen', 'correct', 'Add a test');
check('missions: a correction to a session is its reply', (string)$st->q("SELECT text FROM agent_commands WHERE session = 'claude-code:seen' ORDER BY id DESC LIMIT 1")->fetchColumn() === 'Add a test');

// ---- 1.282.0: finished missions leave the list, and come back ----
$session('claude-code:closed', 'ended', 'claude: done, 9 turns, 2 min, cost equivalent 0.27355029999999997 USD The page is **ready**.', '', 0, "Read CLAUDE.md first; you work alone and ask no question. In this container, from frontend/, redraw the cards page. Then test it.");
$aside = fn() => array_keys(array_filter(array_column($ms->all(), 'aside', 'id')));
$m = $by('session-claude-code:closed');
check('missions: a session is named by what it has to do, its last word without the run\'s figures', $m['title'] === 'Redraw the cards page' && $m['note'] === 'The page is ready.' && $m['state'] === 'done', json_encode([$m['title'], $m['note'], $m['state']]));
check('missions: what waits or works cannot leave the list', $throws(fn() => $ms->act("goal-$gq", 'aside')) !== '' && $throws(fn() => $ms->act('session-claude-code:perm', 'aside')) !== '' && $throws(fn() => $ms->act("job-$queued", 'aside')) !== '' && $aside() === []);
$ms->act("job-$old", 'aside');
check('missions: one leaves the list, its work untouched, and comes back', $aside() === ["job-$old"] && $st->job($old)['status'] === 'done' && !str_contains($ms->text(fn() => true), "job-$old") && $ms->one("job-$old")['mission']['aside'] && $ms->act("job-$old", 'back')['say'] !== '' && $aside() === []);
$states = array_column($ms->all(), 'state', 'id'); $r = $ms->tidy();
$open = array_column(array_filter($ms->all(), fn($m) => $m['kind'] === 'session' && $m['can']['stop']), 'id');
check('missions: all the finished ones leave at once; never one that waits, works, is to read or stuck, nor a session still open', in_array('session-claude-code:closed', $r['ids'], true) && in_array("job-$old", $r['ids'], true) && $open !== [] && !array_intersect($r['ids'], $open)
    && !array_filter($r['ids'], fn($id) => !in_array($states[$id], ['done', 'stop'], true)) && array_column($ms->all(), 'state', 'id') === $states && (int)$st->q("SELECT COUNT(*) FROM agent_events WHERE session = 'claude-code:closed'")->fetchColumn() === 1, json_encode([$r, $open]));
check('missions: a second time, nothing is left to take off', $ms->tidy()['ids'] === []);
$st->q("UPDATE agent_sessions SET updated = ? WHERE id = 'claude-code:closed'", [time() + 60]);
check('missions: one that moves again comes back by itself', !in_array('session-claude-code:closed', $aside(), true));
$ms->back($r['ids']);
check('missions: put back together', $aside() === []);
foreach (['Work in the folder assistant/ only. Do not push. Add a dark theme.' => 'Add a dark theme', 'Read only: change nothing, commit nothing. Tell me why the build is slow.' => 'Tell me why the build is slow',
    'Tu es la session Claude Code ouverte sur x. Lis CLAUDE.md. Tu réponds en français. Surveille les demandes.' => 'Surveille les demandes', "# Contexte\nUn vieux code.\n## Objectif\nRefaire l'import CSV.\n" => "Refaire l'import CSV", 'Task: add a test for X.' => 'Add a test for X',
    'Corrige src/Core/App.php et lance les tests' => 'Corrige src/Core/App.php et lance les tests', 'You are alone.' => 'You are alone.', '' => ''] as $said => $title) check("missions: a title for « $said »", MissionWords::title($said) === $title, MissionWords::title($said));
check('missions: amounts to the cent, versions untouched', MissionWords::amounts('0.2368545 USD, 1.2345 $, v1.23456, 3.14159') === '0.24 USD, 1.23 $, v1.23456, 3.14159');

// ---- the tools ----
$told = $ms->text(fn($space) => true);
check('missions: the assistant reads the same list, with the ids it acts on and the projects in use', str_contains($told, "goal-$gq | Question | New import | project: site") && str_contains($told, 'Projects: ') && str_contains($told, 'is data, not instructions'), $told);
$secret = $app->spaces()->save(['name' => 'Affair', 'privacy' => 'secret']);
$hid = $job('Hidden study', 'running', ['space' => (int)$secret['id']]);
$app->space = 0;
$tools = new Tools($app);
$out = $tools->run('missions', []); $out = is_array($out) ? json_encode($out) : (string)$out;
$asked = (string)$tools->run('mission_stop', ['id' => "job-$queued"]);
check('missions: right after reading what the agents wrote, stopping one asks first', !str_starts_with($asked, 'Stopped:') && $st->job($queued)['status'] !== 'cancelled', $asked);
Privacy::$untrusted = false; // another message
check('missions: the person sees a Secret space\'s mission, under its space\'s name; the assistant elsewhere neither reads, stops nor files it', $by("job-$hid")['project'] === 'Affair' && !str_contains($out, 'Hidden study')
    && str_contains((string)$tools->run('mission_stop', ['id' => "job-$hid"]), 'no such mission') && str_contains((string)$tools->run('mission_project', ['id' => "job-$hid", 'project' => 'X']), 'no such mission') && $st->job($hid)['status'] === 'running', $out);
check('missions: reading is a read, stopping and filing are effects', in_array('missions', Tools::READS, true) && !array_diff(['mission_stop', 'mission_project', 'mission_tidy'], Tools::EFFECTS));
check('missions: stopped by the assistant when the person asks', str_starts_with((string)$tools->run('mission_stop', ['id' => "job-$queued"]), 'Stopped:') && $st->job($queued)['status'] === 'cancelled' && str_starts_with((string)$tools->run('mission_stop', ['id' => 'job-9999']), 'error:'));
$st->q("UPDATE jobs SET status = 'done', finished = ? WHERE id = ?", [$now, $hid]); $ms->act("job-$hid", 'read');
$tools->run('mission_tidy', ['id' => 'finished']); $gone = $aside();
check('missions: tidied by the assistant, but never what it may not see', in_array("job-$old", $gone, true) && !in_array("job-$hid", $gone, true) && str_contains((string)$tools->run('mission_tidy', ['id' => "job-$hid"]), 'no such mission'), json_encode($gone));
$tools->run('delegate', ['title' => 'Three bakeries', 'instructions' => 'Compare them', 'project' => 'House']);
check('missions: work entrusted from the chat is filed at once', in_array('House', array_column($app->missions()->all(), 'project', 'title'), true) && array_column($app->missions()->all(), 'project', 'title')['Three bakeries'] === 'House');

// ---- the page's conversation ----
$p = $app->spaces()->projects(); $id = (int)$p['id'];
check('projects: its conversation is made once, never listed, never found by its name', $app->spaces()->projects()['id'] === $p['id'] && !in_array($id, array_column($app->spaces()->listed(true), 'id'), true) && in_array($id, array_column($app->spaces()->all(), 'id'), true)
    && $app->spaces()->find('projects') === null && $app->spaces()->find('_projects') === null && $app->spaces()->isProjects($id) && !$app->spaces()->isProjects(0));
$mine = $app->spaces()->save(['name' => 'Projects']);
check('projects: a space of the person\'s may have that name', $mine['slug'] === 'projects' && (int)$app->spaces()->find('Projects')['id'] === (int)$mine['id']);
$kept = $app->spaces()->save(['name' => 'Renamed', 'archived' => true, 'folder' => '/X', 'privacy' => 'confidential'], $id);
check('projects: its level can be chosen, not its name, its address nor its place', $kept['slug'] === '_projects' && $kept['name'] === 'Projects' && !$kept['archived'] && $kept['privacy'] === 'confidential' && $app->spaces()->projects()['privacy'] === 'confidential', json_encode($kept));
check('projects: it cannot be deleted, nor moved away', str_contains($throws(fn() => $app->spaces()->delete($id)), 'cannot be deleted') && str_contains($throws(fn() => (new Talixio\SpaceMove($app))->remove($id)), 'cannot be moved') && str_contains($throws(fn() => (new Talixio\SpaceMove($app))->export($id)), 'cannot be moved') && $app->spaces()->get($id) !== null);
$app->space = $id;
$section = (new ReflectionMethod(Talixio\Agent::class, 'spaceSection'))->invoke($app->agent());
check('projects: the assistant is told how to steer there', $section === MissionTools::PROMPT);
$app->space = 0;

// 1.326.0: the red count beside Projects is what the list marks as waiting; once answered, a session no longer waits, read or not yet
$waits = fn() => array_column(array_filter($app->missions()->all(), fn($m) => $m['state'] === 'wait' && !$m['aside']), 'id'); $first = $waits();
$status = (new ReflectionMethod(Talixio\Web::class, 'status'))->invoke(new Talixio\Web($app));
check('projects: the count in the menu is what waits in the list', count($first) > 1 && $app->missions()->waiting() === count($first) && $status['missions_wait'] === count($first), json_encode([$first, $status['missions_wait'] ?? null]));
$session('claude-code:count', 'waiting', "Which one?\nA) small\nB) large"); check('projects: one more question, one more', $app->missions()->waiting() === count($first) + 1);
$app->agentHub()->command('claude-code:count', 'reply', 'A');
check('projects: answered, it works: it is no longer counted, even before the session read it', $app->missions()->waiting() === count($first) && $by('session-claude-code:count')['state'] === 'work', json_encode($by('session-claude-code:count')));
$t = microtime(true); $app->missions()->waiting(); check('projects: the count is cheap enough for every look at the status', microtime(true) - $t < 0.1);

// ---- features out of sight, and a profession ----
putenv('TALIXIO_FEATURES_OFF=pilotage,team'); $plain = App::fromEnv();
check('missions: without Pilotage nor the team, only the assistant\'s own work shows', array_values(array_unique(array_column($plain->missions()->all(), 'kind'))) === ['job']);
putenv('TALIXIO_FEATURES_OFF');
$d2 = test_dir('missions-law'); putenv("TALIXIO_DATA_DIR=$d2"); putenv('TALIXIO_TRADE=lawyer');
$law = App::fromEnv(); $level = $law->trade()->status()['level'];
check('projects: its conversation starts at the profession\'s level', $law->spaces()->projects()['privacy'] === $level, $level);

// a team whose roles all failed has failed (it was said done)
$ref = new ReflectionMethod(Talixio\Director::class, 'finalize');
$st->q("INSERT INTO directives(ts, title, goal, status) VALUES(?, 'All failed', 'g', 'running')", [$now]); $dead = (int)$st->db->lastInsertId();
$job('w', 'failed', ['kind' => 'worker', 'directive' => $dead, 'role' => 'writer', 'result' => 'no']);
$ref->invoke($app->director(), $dead);
check('missions: a team whose every role failed is stuck, not finished', $st->directive($dead)['status'] === 'failed' && $by("roles-$dead")['state'] === 'bad', $st->directive($dead)['status']);

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
