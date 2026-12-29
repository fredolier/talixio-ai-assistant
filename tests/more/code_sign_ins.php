<?php
declare(strict_types=1);
// 1.303.0: the Google and Claude accounts my agent team codes with: the maker's own page only, a code nowhere to be found
// afterwards, the password first; and a task given to Gemini.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, CodeSessionAsk, Tools};

check('sign-ins: a sentence that names Gemini never opens a Claude session', CodeSessionAsk::open('lance une session sur demo pour ajouter le total avec Gemini') === null && CodeSessionAsk::open('lance une session sur demo pour ajouter le total') !== null);
if (!function_exists('openssl_pkey_new')) { echo "  (code sign-ins: no openssl extension, skipped)\n"; return; }
$d = test_dir('code-sign-ins');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_TEAM_URL', 'TALIXIO_TEAM_TOKEN', 'TALIXIO_TEAM_FINGERPRINT', 'TALIXIO_WEB_PASSWORD'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
[$port, $fp, $log] = team_master($d);
$asked = fn() => array_values(array_map(fn($l) => json_decode($l, true), array_filter(explode("\n", (string)file_get_contents($log)))));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off'); putenv('TALIXIO_WEB_PASSWORD=pw');
putenv("TALIXIO_TEAM_URL=https://127.0.0.1:$port"); putenv('TALIXIO_TEAM_TOKEN=txa_scoped'); putenv("TALIXIO_TEAM_FINGERPRINT=$fp");
$app = App::fromEnv(); $app->cfg->notify = [];
$signs = $app->codeSignIns();
$why = function (callable $fn): string { try { $fn(); } catch (\InvalidArgumentException | \RuntimeException $e) { return $e->getMessage(); } return ''; };
$team = fn(array $more) => file_put_contents("$log.sessions", json_encode($more + ['sessions' => [], 'projects' => [['name' => 'demo', 'rules' => ['companion']]]]));

$team([]);
check('sign-ins: a team that has no such route yet: update it first', str_contains($why(fn() => $signs->all()), '0.90.0'));
$list = [['tool' => 'gemini', 'state' => 'signed', 'since' => 1798000000, 'who' => "me@example.com\u{202e}"], ['tool' => 'claude', 'state' => 'none'], ['tool' => 'codex', 'state' => 'signed'], ['tool' => 'claude', 'state' => '<b>'], 'junk'];
$team(['signs' => $list]);
$all = $signs->all();
check('sign-ins: whose each one is; another tool or state is left out', array_column($all, 'tool') === ['gemini', 'claude'] && $all[0]['who'] === 'me@example.com' && $all[0]['since'] === 1798000000 && $all[1]['state'] === 'none', json_encode($all));
check('sign-ins: the page to open', $signs->begin('gemini')['address'] === 'https://accounts.google.com/o/oauth2/auth?a=1');
foreach (['https://accounts.google.com.evil.example/o/oauth2/auth', 'http://accounts.google.com/o/oauth2/auth', 'javascript:alert(1)', 'https://claude.ai/oauth', 'https://accounts.google.com/o/oauth2/v2/auth?a=1', "https://accounts.google.com/o/oauth2/auth?a=1\n", ''] as $page) {
    $team(['signs' => $list, 'page' => $page]);
    check('sign-ins: not the maker\'s page, not given to open: ' . json_encode($page), str_contains($why(fn() => $signs->begin('gemini')), 'no sign-in page'));
}
foreach (['https://claude.ai/public/artifacts/0b0f' => false, 'https://claude.ai/artifact/0b0f?x=/oauth/authorize?a' => false, 'https://claude.com/?a=1' => false, 'https://claude.ai/oauth/authorize?a=1' => true] as $page => $good) {
    $team(['signs' => $list, 'page' => $page]);
    check("sign-ins: Claude's own sign-in page, not one that somebody published there: $page", ($why(fn() => $signs->begin('claude')) === '') === $good);
}
$team(['signs' => $list]); $n = count($asked());
foreach (['', 'a b', "a\nb", 'é', str_repeat('a', 2001)] as $bad) check('sign-ins: not a code, nothing is sent: ' . json_encode(mb_substr($bad, 0, 20)), str_contains($why(fn() => $signs->code('gemini', $bad)), 'not a code'));
check('sign-ins: another tool, nothing is sent', $why(fn() => $signs->begin('codex')) !== '' && $why(fn() => $signs->forget('')) !== '' && count($asked()) === $n);
$over = $signs->code('gemini', 'refused-code-444');
check('sign-ins: a refusal is said without the code it repeats, with what to do (1.323.1)', $over['state'] === 'over' && str_contains($over['why'], 'Start again') && str_ends_with($over['why'], '… is wrong') && !str_contains(json_encode($over), 'refused-code-444') && !str_contains($over['why'], 'answered 400'), $over['why']);
foreach (['the sign-in failed: the sign-in could not be kept' => 'Update my agent team', 'the sign-in worked and could not be noted: start it again' => 'the account was replaced', 'this sign-in is over, or took too long: start it again' => 'fifteen minutes', 'no sign-in is under way: start it again' => 'fifteen minutes', 'the sign-in did not end: start it again' => 'fifteen minutes'] as $says => $do) {
    $team(['signs' => $list, 'sign_says' => [400, $says]]); $over = $signs->code('gemini', 'any-code-777');
    check("sign-ins: what to do after « $says »", $over['state'] === 'over' && str_contains($over['why'], $do) && !str_contains($over['why'], 'reason given'), $over['why']);
}
$team(['signs' => $list, 'sign_says' => [502, 'any-code-777 went nowhere']]); $said = $why(fn() => $signs->code('gemini', 'any-code-777'));
check('sign-ins: a team that fails is an error, and the sign-in is not said to be over', str_contains($said, '… went nowhere'), $said);
$team(['signs' => $list, 'begin_says' => [400, 'the sign-in could not start: no room']]);
check('sign-ins: a page that could not be prepared, with its reason', str_ends_with($said = $why(fn() => $signs->begin('gemini')), 'the sign-in could not start: no room') && !str_contains($said, 'answered 400'), $said);
$team(['signs' => $list]);
check('sign-ins: what the maker asks next is given to the person', $signs->code('gemini', 'two-plans')['asked'] === 'Select a plan: 1. Pro');
check('sign-ins: … without the code it repeats', $signs->code('gemini', 'plans-repeated-555')['asked'] === 'You gave …. Select a plan: 1. Pro');
$told = fn() => count(array_filter($app->notifier()->inbox(), fn($x) => str_contains(json_encode($x), 'me@example.com')));
$n = $told(); $signs->all();
check('sign-ins: the one there was before is no news', $told() === $n);
$late = $list; $late[0]['since'] = time(); $team(['signs' => $late]); $signs->all(); $signs->all();
check('sign-ins: one that ended after the page was left is told, once', $told() === $n + 1, (string)$told());
$team(['signs' => $list]);

// —— through the page's own routes ——
$web = web_app($d, ['TALIXIO_TEAM_URL' => "https://127.0.0.1:$port", 'TALIXIO_TEAM_TOKEN' => 'txa_scoped', 'TALIXIO_TEAM_FINGERPRINT' => $fp, 'TALIXIO_WEB_PASSWORD' => 'pw']);
check('sign-ins: not without signing in', $web('/api/team/sign-ins')['_code'] === 401);
$web('/api/login', ['password' => 'pw']); $n = count($asked());
check('sign-ins: a stolen session without the password begins and removes nothing', $web('/api/team/sign-ins', ['tool' => 'gemini', 'password' => 'wrong'])['_code'] === 403 && $web('/api/team/sign-ins/forget', ['tool' => 'gemini'])['_code'] === 403 && count($asked()) === $n);
$code = '4/0Persons-own_code.01';
$r = $web('/api/team/sign-ins', ['tool' => 'gemini', 'password' => 'pw']);
check('sign-ins: begun with the password', $r['_code'] === 200 && str_starts_with($r['address'], 'https://accounts.google.com/'), $r['_raw']);
$r = $web('/api/team/sign-ins/code', ['tool' => 'gemini', 'code' => " $code "]);
check('sign-ins: connected, and told whose it is', $r['_code'] === 200 && $r['state'] === 'signed' && $r['who'] === 'me@example.com' && !str_contains($r['_raw'], $code), $r['_raw']);
check('sign-ins: the team got the code, once', json_decode(array_slice($asked(), -1)[0]['body'], true) === ['tool' => 'gemini', 'code' => $code]);
$web('/api/team/sign-ins/forget', ['tool' => 'gemini', 'password' => 'pw']);
check('sign-ins: removed', array_slice($asked(), -1)[0]['path'] === '/api/sessions/sign-ins/forget');
$holds = [];
foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($d, \FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile() && (string)$f !== $log && str_contains((string)file_get_contents((string)$f), $code)) $holds[] = (string)$f;
check('sign-ins: no file of the assistant holds the code', $holds === [], implode(', ', $holds));
check('sign-ins: the model has no tool for it', !array_filter(array_merge(Tools::READS, Tools::EFFECTS), fn($t) => str_contains($t, 'sign_in')));

// —— a task for Gemini: asked first, then given as said ——
$tools = new Tools($app);
$card = $tools->run('team_session_open', ['project' => 'demo', 'agent' => 'gemini', 'task' => 'Add the total.']);
check('gemini: the request says who gets the code', str_contains($card, 'Gemini') && str_contains($card, 'Google') && str_contains($card, 'Add the total.'), $card);
$r = $app->codeSessions()->gemini('demo', 'Le total', 'Add the total.');
check('gemini: the task goes to the team, never live', json_decode(array_slice($asked(), -1)[0]['body'], true) === ['project' => 'demo', 'name' => 'le-total', 'task' => 'Add the total.', 'agent' => 'gemini'] && str_contains($r['say'], 'fleet/le-total'), $r['say']);
check('gemini: no link in the Claude app is waited for', $app->codeSessions()->follow(time() + 1000) === 0);
$n = count($asked());
check('gemini: not without a task, nor a long one', $why(fn() => $app->codeSessions()->gemini('demo', '', ' ')) !== '' && $why(fn() => $app->codeSessions()->gemini('demo', '', str_repeat('a', 8001))) !== ''
    && !array_filter(array_slice($asked(), $n), fn($r) => $r['method'] === 'POST'));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
