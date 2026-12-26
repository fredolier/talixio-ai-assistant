<?php
declare(strict_types=1);
// 1.277.0: the git tokens of my agent team: given with the password, passed to the master, and nowhere to be found afterwards.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Tools};

if (!function_exists('openssl_pkey_new')) { echo "  (code tokens: no openssl extension, skipped)\n"; return; }
$d = test_dir('code-tokens');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_TEAM_URL', 'TALIXIO_TEAM_TOKEN', 'TALIXIO_TEAM_FINGERPRINT', 'TALIXIO_WEB_PASSWORD'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
[$port, $fp, $log] = team_master($d);
$asked = fn() => array_values(array_map(fn($l) => json_decode($l, true), array_filter(explode("\n", (string)file_get_contents($log)))));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off'); putenv('TALIXIO_WEB_PASSWORD=pw');
putenv("TALIXIO_TEAM_URL=https://127.0.0.1:$port"); putenv('TALIXIO_TEAM_TOKEN=txa_scoped'); putenv("TALIXIO_TEAM_FINGERPRINT=$fp");
$app = App::fromEnv(); $app->cfg->notify = [];
$tokens = $app->codeTokens();
$why = function (callable $fn): string { try { $fn(); } catch (\InvalidArgumentException | \RuntimeException $e) { return $e->getMessage(); } return ''; };
$mine = 'glpat-persons_own.token-01';

file_put_contents("$log.sessions", json_encode(['sessions' => [], 'projects' => []]));
check('git tokens: a team that has no such route yet: update it first', str_contains($why(fn() => $tokens->all()), '0.77.0'));
file_put_contents("$log.sessions", json_encode(['sessions' => [], 'projects' => [], 'tokens' => [
    ['forge' => 'github.com', 'project' => '', 'who' => "acme\u{202e}", 'until' => 'soon', 'scopes' => '', 'fault' => '', 'given' => false],
    ['forge' => 'x"><b>', 'who' => 'x'], 'junk', ['forge' => 'gitlab.com', 'until' => '2027-03-01', 'given' => true]]]));
$all = $tokens->all();
check('git tokens: whose each one is; what is not a forge or a day is left out', array_column($all, 'forge') === ['github.com', 'gitlab.com'] && $all[0]['who'] === 'acme' && $all[0]['until'] === '' && $all[1]['until'] === '2027-03-01' && $all[1]['given']);

$n = count($asked());
foreach (['', 'short', "$mine;github.com=x", "$mine x", "$mine\nX: y", str_repeat('a', 256)] as $bad) check('git tokens: refused, nothing is sent: ' . json_encode(mb_substr($bad, 0, 40)), str_contains($why(fn() => $tokens->give('gitlab.com', $bad)), 'not a git token'));
foreach (['', 'https://gitlab.com', 'gitlab.com/x', 'a b'] as $bad) check('git tokens: not a forge, nothing is sent: ' . json_encode($bad), str_contains($why(fn() => $tokens->give($bad, $mine)), 'forge'));
check('git tokens: none of those was sent', count($asked()) === $n);
$said = $why(fn() => $tokens->give('gitlab.com', 'this-token-is-refused-444'));
check('git tokens: refused by its forge: said, without the token the answer repeats', str_contains($said, 'answered 401') && !str_contains($said, 'this-token-is-refused-444'), $said);

// —— through the page's own route: the password first ——
$web = web_app($d, ['TALIXIO_TEAM_URL' => "https://127.0.0.1:$port", 'TALIXIO_TEAM_TOKEN' => 'txa_scoped', 'TALIXIO_TEAM_FINGERPRINT' => $fp, 'TALIXIO_WEB_PASSWORD' => 'pw']);
check('git tokens: not without signing in', $web('/api/team/git-tokens')['_code'] === 401);
$web('/api/login', ['password' => 'pw']); $n = count($asked());
$r = $web('/api/team/git-tokens', ['forge' => 'gitlab.com', 'token' => $mine, 'password' => 'wrong']);
check('git tokens: a stolen session without the password changes nothing', $r['_code'] === 403 && $web('/api/team/git-tokens/remove', ['forge' => 'gitlab.com'])['_code'] === 403 && count($asked()) === $n, $r['_raw']);
$r = $web('/api/team/git-tokens', ['forge' => 'gitlab.com', 'token' => $mine, 'password' => 'pw']);
check('git tokens: kept, and told whose it is, without it', $r['_code'] === 200 && $r['who'] === 'acme-lab' && $r['given'] === true && !str_contains($r['_raw'], $mine), $r['_raw']);
$last = array_slice($asked(), -1)[0];
check('git tokens: the team got it, once', json_decode($last['body'], true) === ['forge' => 'gitlab.com', 'token' => $mine]);
$web('/api/team/git-tokens/remove', ['forge' => 'gitlab.com', 'password' => 'pw']);
check('git tokens: removed', str_ends_with(array_slice($asked(), -1)[0]['path'] ?? '', '/api/sessions/tokens/remove'));

// —— nowhere on this machine: the database, the journal, the settings ——
$holds = [];
foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($d, \FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile() && (string)$f !== $log && str_contains((string)file_get_contents((string)$f), $mine)) $holds[] = (string)$f;
check('git tokens: no file of the assistant holds it', $holds === [], implode(', ', $holds));
check('git tokens: the model has no tool for it', !array_filter(array_merge(Tools::READS, Tools::EFFECTS), fn($t) => str_contains($t, 'git_token')));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
