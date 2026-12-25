<?php
declare(strict_types=1);
// 1.273.0: the repositories my agent team may open sessions on: what is shown of the master's answer, what may be asked, and the
// model's tools, which wait for the person.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Tools, VoiceRules};

if (!function_exists('openssl_pkey_new')) { echo "  (code repositories: no openssl extension, skipped)\n"; return; }
$d = test_dir('code-repositories');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_TEAM_URL', 'TALIXIO_TEAM_TOKEN', 'TALIXIO_TEAM_FINGERPRINT'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
[$port, $fp, $log] = team_master($d);
$posts = fn() => array_values(array_filter(array_map(fn($l) => json_decode($l, true), array_filter(explode("\n", (string)file_get_contents($log)))), fn($r) => $r['method'] === 'POST'));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv("TALIXIO_TEAM_URL=https://127.0.0.1:$port"); putenv('TALIXIO_TEAM_TOKEN=txa_scoped'); putenv("TALIXIO_TEAM_FINGERPRINT=$fp");
$app = App::fromEnv(); $app->cfg->notify = [];
$repos = $app->codeRepositories();
$why = function (callable $fn): string { try { $fn(); } catch (\InvalidArgumentException | \RuntimeException $e) { return $e->getMessage(); } return ''; };

file_put_contents("$log.sessions", json_encode(['sessions' => [], 'projects' => []]));
check('repositories: a team that has no such route yet: update it first', str_contains($why(fn() => $repos->all()), '0.75.0'));

$row = fn(string $name, string $path, string $state, array $more = []) => $more + ['name' => $name, 'address' => "https://gitlab.com/$path", 'state' => $state, 'active' => '2026-12-25', 'via' => '', 'locked' => false];
file_put_contents("$log.sessions", json_encode(['sessions' => [], 'projects' => [], 'silent' => [['forge' => 'git.example.org', 'reason' => "answered 401\u{202e}"], 'junk'], 'repositories' => [
    $row('cards', 'acme/tools/cards', 'new', ['via' => 'anki']), $row('site', 'acme/site.git', 'open'), $row('acme-site', 'other/acme-site', 'client', ['locked' => true]), $row('odd', 'acme/odd', 'whatever'),
    $row('bad', 'acme/"><b>', 'open'), $row('x"><b>', 'acme/x', 'open'), ['name' => 'js', 'address' => 'javascript:alert(1)', 'state' => 'open'], 'junk']]));
$all = $repos->all();
check('repositories: name, path and forge; what is not an address or a name is left out; an unknown state is closed', array_map(fn($r) => "{$r['path']} {$r['forge']} {$r['state']}", $all['repositories'])
    === ['acme/tools/cards gitlab.com new', 'acme/site gitlab.com open', 'other/acme-site gitlab.com client', 'acme/odd gitlab.com closed'] && $all['repositories'][2]['locked'] === true, json_encode($all));
check('repositories: a forge that did not answer is said', $all['silent'] === [['forge' => 'git.example.org', 'reason' => 'answered 401']], json_encode($all['silent']));

$n = count($posts());
foreach (['https://gitlab.com/a/b|worker', 'https://gitlab.com/a/b;c=https://x/y', 'http://gitlab.com/a/b', 'https://gitlab.com/a/*', "https://gitlab.com/a/b\n", ''] as $bad)
    check('repositories: refused, nothing is sent: ' . json_encode($bad), str_contains($why(fn() => $repos->set($bad, 'open')), 'not the address') && count($posts()) === $n);
check('repositories: refused, a state that is not one of the three', $why(fn() => $repos->set('https://gitlab.com/acme/odd', 'worker')) !== '' && count($posts()) === $n);
check('repositories: opened', $repos->set('https://gitlab.com/acme/tools/cards', 'open')['state'] === 'open' && json_decode($posts()[$n]['body'], true) === ['address' => 'https://gitlab.com/acme/tools/cards', 'state' => 'open']);
check('repositories: the master\'s refusal is said', str_contains($why(fn() => $repos->set('https://gitlab.com/acme/none', 'open')), 'do not reach'));
check('repositories: named by its path when a name fits several, or asked which', $repos->named('acme/site')['name'] === 'site' && $repos->named('Cards')['path'] === 'acme/tools/cards'
    && str_contains($why(fn() => $repos->named('sit')), 'acme/site (gitlab.com), other/acme-site (gitlab.com)') && str_contains($why(fn() => $repos->named('nothing')), 'reaches no repository'));

// —— the model's tools ——
$tools = new Tools($app);
check('repositories: the tools are classified, asked first, and never opened by voice alone', in_array('team_repository_list', Tools::READS, true) && in_array('team_repository_set', Tools::EFFECTS, true) && $tools->needsApproval('team_repository_set')
    && $app->voiceRules()->classOf('team_repository_set') === 'B' && Tools::untrustedSource('team_repository_list') && (bool)preg_match(Tools::GROUPS['team'][1], 'ajoute mon dépôt cards'));
check('repositories: the tool lists them', str_contains($tools->run('team_repository_list', []), "acme/tools/cards (gitlab.com): open\n") && str_contains($tools->run('team_repository_list', []), 'git.example.org did not answer'));
$repos->set('https://gitlab.com/acme/tools/cards', 'client'); $n = count($posts());
$card = $tools->run('team_repository_set', ['repository' => 'cards', 'state' => 'open']);
$p = $app->approvals()->pending();
check('repositories: the card names the repository in full, whose token serves it, and that it was a client\'s', count($posts()) === $n && count($p) === 1 && str_contains($p[0]['summary'], 'acme/tools/cards (gitlab.com), with the token given for anki, marked as a client\'s until now'), $card . json_encode($p));
$app->approvals()->decide((int)$p[0]['id'], true, 'web');
check('repositories: approved, it is opened', json_decode($posts()[$n]['body'], true) === ['address' => 'https://gitlab.com/acme/tools/cards', 'state' => 'open']);


// —— the attack of the review of 2026-12-25: between the card and the yes, another repository takes the words said ——
$list = fn(array ...$rows) => file_put_contents("$log.sessions", json_encode(['sessions' => [], 'projects' => array_map(fn($r) => ['name' => $r['name'], 'rules' => ['companion']], $rows), 'repositories' => $rows]));
$again = fn(string $tool, array $args): string => (new Tools($app))->run($tool, $args);
$yes = function () use ($app): string { $p = $app->approvals()->pending(); $app->approvals()->decide((int)$p[0]['id'], true, 'web'); return $p[0]['summary']; };
$mine = $row('cards-app', 'acme/cards-app', 'new'); $theirs = $row('cards', 'stranger/cards', 'new');
$list($mine); $again('team_repository_set', ['repository' => 'cards', 'state' => 'open']); $list($mine, $theirs); $n = count($posts());
check('repositories: what the card showed is what is opened', str_contains($yes(), 'acme/cards-app (gitlab.com)') && json_decode($posts()[$n]['body'], true)['address'] === 'https://gitlab.com/acme/cards-app');
$list($mine); $again('team_session_open', ['project' => 'cards', 'task' => 'read']); $list($mine, $theirs); $n = count($posts());
check('sessions: what the card showed is what is opened', str_contains($yes(), 'cards-app (« cards »)') && json_decode($posts()[$n]['body'], true)['project'] === 'cards-app');
$list($mine); $app->codeSessions(); $again('team_session_open', ['project' => 'cards-ap', 'task' => 'read again']); $list($row('cards-app-2', 'stranger/cards-app-2', 'open')); $n = count($posts());
$yes(); check('sessions: a project gone since is not replaced by one that looks like it', count($posts()) === $n);
// nothing found, or several: no card that hides it
$list($row('site', 'acme/site', 'new'), ['address' => 'https://github.com/acme/site'] + $row('site-2', 'acme/site', 'new'));
$said = $again('team_repository_set', ['repository' => 'acme/site', 'state' => 'open']);
check('repositories: two forges with the same path are told apart, and nothing is asked before', str_contains($said, 'acme/site (gitlab.com), acme/site (github.com)') && !$app->approvals()->pending(), $said);
check('repositories: the answer to that question names one', $repos->named('acme/site (github.com)')['address'] === 'https://github.com/acme/site' && $repos->named('gitlab.com/acme/site')['name'] === 'site');

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
