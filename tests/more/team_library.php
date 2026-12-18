<?php
declare(strict_types=1);
// 1.170.0 (PRD Talia/Fleet: the assistant's base as the team's memory): my agent team reads the library with its own
// token: one folder, Internal content only, as stored (masked when pseudonymisation is on), read only, counted.
require_once __DIR__ . '/../helpers.php';
use Talixio\App;

$d = test_dir('team-library');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_TEAM_LIBRARY_TOKEN', 'TALIXIO_TEAM_LIBRARY_FOLDER'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv('TALIXIO_TEAM_LIBRARY_TOKEN'); putenv('TALIXIO_TEAM_LIBRARY_FOLDER');
$app = App::fromEnv();
$app->spaces()->save(['name' => 'Acme', 'folder' => '/Talixio/Clients/Acme', 'privacy' => 'confidential']);
$plan = (int)$app->library()->saveNote('/Talixio/Plans', 'roadmap.md', "# Roadmap\nLaunch the offer in March. Code word: wombat.")['id'];
$deal = (int)$app->library()->saveNote('/Talixio/Clients/Acme', 'deal.md', "# Acme deal\nPrice 40k. Code word: wombat.")['id'];
$home = (int)$app->library()->saveNote('/Home', 'bank.md', "# Bank\nAccount details. Code word: wombat.")['id'];
$app->files()->processPending(60);
check('team library: closed until a token is set', !$app->teamLibrary()->enabled() && $app->teamLibrary()->serve(['q' => 'wombat'], '')[0] === 404);

$token = str_repeat('k', 40);
$web = web_app($d, ['TALIXIO_TEAM_LIBRARY_TOKEN' => $token, 'TALIXIO_TEAM_LIBRARY_FOLDER' => '/Talixio', 'TALIXIO_WEB_PASSWORD' => 'pw']);
$get = fn(string $q, string $t) => $web('/api/team/library?' . $q, null, 'x', '', $t === '' ? [] : ["Authorization: Bearer $t"]);
check('team library: no token, a wrong token: refused', $get('q=wombat', '')['_code'] === 401 && $get('q=wombat', str_repeat('x', 40))['_code'] === 401);
$r = $get('q=wombat', $token);
$paths = array_column($r['results'] ?? [], 'path');
check('team library: the open folder is searched by keywords', $r['_code'] === 200 && in_array('/Talixio/Plans/roadmap.md', $paths, true) && $r['folder'] === '/Talixio', $r['_raw']);
check('team library: never a Confidential space inside it, never outside the folder', !in_array('/Talixio/Clients/Acme/deal.md', $paths, true) && !in_array('/Home/bank.md', $paths, true)
    && !str_contains($r['_raw'], '40k') && !str_contains($r['_raw'], 'Account details'), $r['_raw']);
$f = $get("file=$plan", $token);
check('team library: one file\'s text, within the folder', $f['_code'] === 200 && str_contains($f['text'] ?? '', 'Launch the offer in March') && $f['path'] === '/Talixio/Plans/roadmap.md', $f['_raw']);
check('team library: a file outside, or in a Confidential space, is as if it did not exist', $get("file=$home", $token)['_code'] === 404 && $get("file=$deal", $token)['_code'] === 404
    && $get('file=999999', $token)['_code'] === 404);
check('team library: GET only, and a query is needed', $web('/api/team/library?q=x', ['a' => 1], 'x', '', ["Authorization: Bearer $token"])['_code'] === 405 && $get('q=', $token)['_code'] === 400);
putenv("TALIXIO_TEAM_LIBRARY_TOKEN=$token"); putenv('TALIXIO_TEAM_LIBRARY_FOLDER=/Talixio');
$st = App::fromEnv()->teamLibrary()->stats();
check('team library: each read is counted for the person', $st['enabled'] && $st['reads'] === 2 && $st['last_kind'] === 'file' && $st['folder'] === '/Talixio', json_encode($st));
putenv('TALIXIO_TEAM_LIBRARY_TOKEN=short');
check('team library: a token shorter than 32 characters keeps it closed', !App::fromEnv()->teamLibrary()->enabled());

// 1.200.0 (PRD J3-4): the read gate: one token per agent or role, its folders, read or ask, journaled; tested against a Confidential space
$web('/api/login', ['password' => 'pw']);
$g = $web('/api/team/grants', ['name' => 'assistant/archivist', 'folders' => "/Talixio/Plans\n/Talixio/Clients/Acme", 'mode' => 'read']);
$arch = $g['token'] ?? '';
check('team gate: a grant is made by the person, its token shown once', $g['_code'] === 200 && str_starts_with($arch, 'tlg_') && strlen($arch) === 52
    && ($g['grant']['folders'] ?? []) === ['/Talixio/Plans', '/Talixio/Clients/Acme'] && !str_contains(json_encode($web('/api/team/grants')), $arch), $g['_raw']);
$r = $get('q=wombat', $arch);
$paths = array_column($r['results'] ?? [], 'path');
check('team gate: the agent reads its folders only, and a Confidential space it names stays out', $r['_code'] === 200 && $paths === ['/Talixio/Plans/roadmap.md']
    && !str_contains($r['_raw'], '40k'), $r['_raw']);
check('team gate: a file in the Confidential space it names, or outside its folders, is as if it did not exist', $get("file=$deal", $arch)['_code'] === 404 && $get("file=$home", $arch)['_code'] === 404);
check('team gate: within its folders, the file is served at once (read mode)', $get("file=$plan", $arch)['_code'] === 200);
$a = $web('/api/team/grants', ['name' => 'scout', 'folders' => '/Talixio', 'mode' => 'ask']);
$scout = $a['token'] ?? '';
// 1.211.0 (security review): before the person's yes, an ask-mode search names the file but gives none of its text
$s0 = $get('q=wombat', $scout);
check('team gate: in ask mode a search gives no text of a file not allowed yet', $s0['_code'] === 200 && array_column($s0['results'] ?? [], 'path') === ['/Talixio/Plans/roadmap.md']
    && array_key_exists('snippet', $s0['results'][0] ?? []) && $s0['results'][0]['snippet'] === null && !str_contains($s0['_raw'], 'Launch the offer') && !str_contains($s0['_raw'], 'wombat'), $s0['_raw']);
$p1 = $get("file=$plan", $scout);
$gate = $web('/api/team/grants');
$pend = $gate['pending'][0] ?? [];
check('team gate: in ask mode a new file waits for the person, asked once', $p1['_code'] === 202 && ($p1['pending'] ?? 0) > 0 && !isset($p1['text'])
    && count($gate['pending']) === 1 && $pend['agent'] === 'scout' && $pend['what'] === '/Talixio/Plans/roadmap.md' && $get("file=$plan", $scout)['_code'] === 202
    && count($web('/api/team/grants')['pending']) === 1, json_encode($gate));
check('team gate: the waiting request counts in To handle', (int)(App::fromEnv()->teamLibrary()->stats()['pending']) === 1);
check('team gate: a decision that is neither is refused', $web('/api/team/reads/' . $pend['id'], ['decision' => 'maybe'])['_code'] === 400);
check('team gate: the person allows it, then the agent reads it', $web('/api/team/reads/' . $pend['id'], ['decision' => 'approve'])['_code'] === 200
    && str_contains($get("file=$plan", $scout)['text'] ?? '', 'Launch the offer') && $web('/api/team/reads/' . $pend['id'], ['decision' => 'refuse'])['_code'] === 400);
check('team gate: once allowed, the ask-mode search shows the file\'s text', ($get('q=wombat', $scout)['results'][0]['snippet'] ?? null) !== null);
$note = (int)App::fromEnv()->library()->saveNote('/Talixio/Plans', 'later.md', "# Later\nNot yet.")['id'];
App::fromEnv()->files()->processPending(60);
$p2 = $get("file=$note", $scout);
$web('/api/team/reads/' . ($p2['pending'] ?? 0), ['decision' => 'refuse']);
check('team gate: a file the person refused is refused to that agent', $p2['_code'] === 202 && $get("file=$note", $scout)['_code'] === 403);
$gate = $web('/api/team/grants');
$kinds = array_map(fn($x) => $x['agent'] . ':' . $x['state'], $gate['reads']);
check('team gate: every request is journaled with its agent and outcome', in_array('assistant/archivist:refused', $kinds, true) && in_array('assistant/archivist:served', $kinds, true)
    && in_array('scout:approved', $kinds, true) && in_array('scout:denied', $kinds, true), json_encode($kinds));
$sid = 0; foreach ($gate['grants'] as $x) if ($x['name'] === 'scout') $sid = $x['id'];
check('team gate: a revoked token reads nothing', $web("/api/team/grants/$sid/revoke", [])['_code'] === 200 && $get('q=wombat', $scout)['_code'] === 401 && $get('q=wombat', $arch)['_code'] === 200);
check('team gate: a grant without a folder, with a bad mode or name, or a path that climbs, is refused', $web('/api/team/grants', ['name' => 'x', 'folders' => ' ', 'mode' => 'read'])['_code'] === 400
    && $web('/api/team/grants', ['name' => 'x', 'folders' => '/a', 'mode' => 'write'])['_code'] === 400 && $web('/api/team/grants', ['name' => "x\u{202E}", 'folders' => '/a', 'mode' => 'read'])['_code'] === 400
    && $web('/api/team/grants', ['name' => 'x', 'folders' => '/a/../Home', 'mode' => 'read'])['_code'] === 400);
check('team gate: the person\'s routes need the sign-in', web_app(test_dir('team-gate-out'), ['TALIXIO_WEB_PASSWORD' => 'pw'])('/api/team/grants')['_code'] === 401);

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
