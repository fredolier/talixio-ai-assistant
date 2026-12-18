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

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
