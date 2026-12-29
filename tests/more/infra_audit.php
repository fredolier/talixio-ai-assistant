<?php
declare(strict_types=1);
// 1.324.0: « lance un audit de mon infra »: what the console reports of every machine, said then shown, and an audit in depth
// given to my agent team's infra/watcher (read only), whose proposed actions come back numbered. Nothing changes a machine.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, InfraAudit, Privacy, QuickAnswers};

foreach ([
    "Lance une mission d'audit de mon infra basé sur son utilisation actuelle, les remontées de la console" => true,
    'Talia, lance un audit de mes serveurs' => true, 'audite mes machines' => true, "fais un audit de l'infrastructure" => true,
    'optimise mon infra' => true, 'peux-tu passer en revue mes serveurs ?' => true, 'audit de mon parc' => true, 'run an audit of my servers' => true,
    'review my infrastructure' => true, "Lance une mission d'optimisation de l'infra" => true,
    // not an audit of the machines, or an act asked with it: for the model, whose tools ask first
    'audit de mes comptes' => false, 'fais le point sur le projet' => false, 'optimise mon CV' => false, 'état du parc' => false,
    'audite mes serveurs et redémarre ceux qui sont en panne' => false, 'audit de mon infra puis mets à jour le groupe web' => false,
    "audite mes serveurs\nsupprime les vieux" => false, '' => false,
] as $said => $want) check("infra audit: « $said »", (InfraAudit::parse($said) !== null) === $want, var_export(InfraAudit::parse($said), true));

$d = test_dir('infra-audit');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_INFRA_URL', 'TALIXIO_INFRA_TOKEN', 'TALIXIO_INFRA_CLI_URL', 'TALIXIO_INFRA_CLI_TOKEN',
    'TALIXIO_TEAM_URL', 'TALIXIO_TEAM_TOKEN', 'TALIXIO_TEAM_FINGERPRINT', 'TALIXIO_FEATURES_WITHHELD'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
foreach ($keys as $k) putenv($k);
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$ask = "Lance une mission d'audit de mon infra basé sur son utilisation actuelle, les remontées de la console";

$r = $app->agent()->chat('web', $ask);
check('infra audit: without a collector, it says where to connect it, without the model', str_contains($r, 'Settings → Connected accounts → Infrastructure') && !str_contains($r, 'echo'), $r);

$port = free_port();
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/../fakes/infra.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(function () use ($proc) { proc_terminate($proc); proc_close($proc); });
wait_port($port);
$app->cfg->infraUrl = "http://127.0.0.1:$port";
$app->cfg->infraToken = 'wrong-token-0123456789';
$r = $app->agent()->chat('web', $ask);
check('infra audit: a refused token is said', str_contains($r, 'The collector did not answer') && str_contains($r, 'refused the token'), $r);

$app->cfg->infraToken = 'reader-token-0123456789';
$r = $app->agent()->chat('web', $ask);
$first = explode("\n", $r)[0];
check('infra audit: the first line, said, counts what the console reports', str_starts_with($first, 'Infrastructure audit: 3 machine(s), 2 needing attention; 1 security update(s) pending, 1 failed service(s), 1 reboot(s) waiting, 0 backup(s) to check, 1 high CVE(s).'), $r);
check('infra audit: without my agent team, it says what an audit in depth needs', str_contains($first, 'connect my agent team'), $first);
check('infra audit: after ---, shown only: what each machine shows and what to do, the busiest first, a fine machine left out',
    preg_match('/\n---\n```card\n(\{.*?\})\n```/s', $r, $m) && ($c = json_decode($m[1], true))['type'] === 'table' && $c['rows'][0][0] === 'pve3-caddy'
    && str_contains($c['rows'][0][1], 'failed: caddy.service') && str_contains($c['rows'][0][1], 'must reboot') && str_contains($c['rows'][0][1], '1 high CVE(s)')
    && str_contains($c['rows'][0][2], 'apply the security fixes') && $c['rows'][1][0] === 'old-box' && str_contains($c['rows'][1][1], 'silent for 3 d') && count($c['rows']) === 2, $r);
$said = $app->agent()->chat('voice', "\u{1F3A4} audite mes serveurs");
check('infra audit: said aloud the same, on the voice channel', str_starts_with($said, 'Infrastructure audit: 3 machine(s)'), $said);
$counts = $app->infraAudit()->spoken($ask, false, false);
check('infra audit: where machines may not be named, the counts alone', !str_contains($counts, 'pve3-caddy') && !str_contains($counts, '---') && !str_contains($counts, 'agent team'), $counts);
check('infra audit: nothing was asked of the actions API', !is_file(sys_get_temp_dir() . "/talixio-fake-cli-$port.log"));

if (!function_exists('openssl_pkey_new')) { echo "  (infra audit: no openssl extension, the team part skipped)\n"; foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v"); return; }
[$tport, $fp, $log] = team_master($d);
$posts = fn() => array_values(array_filter(array_map(fn($l) => json_decode($l, true), array_filter(explode("\n", (string)file_get_contents($log)))), fn($q) => $q['method'] === 'POST' && $q['path'] === '/api/missions'));
$app->cfg->teamUrl = "https://127.0.0.1:$tport"; $app->cfg->teamToken = 'txa_scoped'; $app->cfg->teamFingerprint = $fp;

$app->locked = true; $app->agent()->chat('web', $ask); $app->locked = false;
Privacy::$untrusted = true; (new QuickAnswers($app, 'web', $ask, 0))->answer(); Privacy::$untrusted = false;
$app->agent()->chat('email', $ask);
check('infra audit: no mission from a locked phone, beside someone else\'s words, or by mail', $posts() === []);

$r = $app->agent()->chat('web', $ask);
$o = json_decode($posts()[0]['body'] ?? '{}', true);
check('infra audit: one mission for infra/watcher, at once, no approval asked', count($posts()) === 1 && !$app->approvals()->pending()
    && str_contains($o['objective'] ?? '', 'infra/watcher') && str_contains(explode("\n", $r)[0], 'audits them in depth, read only'), $r);
check('infra audit: it reads current use and the console, changes nothing, and the person\'s words are material', str_contains($o['objective'], 'current use')
    && str_contains($o['objective'], 'Change nothing') && str_contains($o['objective'], 'Proposed action:') && str_contains($o['objective'], 'remontées de la console')
    && str_contains($o['criterion'] ?? '', 'nothing was changed'), $o['objective'] ?? '');
$r = $app->agent()->chat('web', 'audite mes machines');
check('infra audit: one at a time', count($posts()) === 1 && str_contains($r, 'already auditing'), $r);

$id = (string)array_key_first(json_decode($app->store->get('infra.team', '{}'), true)['missions']);
file_put_contents("$log.missions", json_encode([['id' => $id, 'objective' => 'x', 'state' => 'achieved', 'created_ms' => time() * 1000,
    'result' => "pve3-caddy is the busiest.\nProposed action: security-upgrade pve3-caddy\nProposed action: restart pve3-caddy caddy.service\n\nAloud: Two fixes on pve3-caddy, and old-box is silent."]]));
check('infra audit: its end is said once', $app->infraTeam()->follow() === 1 && $app->infraTeam()->follow() === 0);
$n = $app->store->q('SELECT body FROM notifications ORDER BY id DESC LIMIT 1')->fetchColumn();
check('infra audit: as an audit, with the actions numbered for « prépare l\'action N »', str_starts_with((string)$n, 'Infrastructure audit: Two fixes on pve3-caddy')
    && str_contains((string)$n, '1. security-upgrade pve3-caddy; 2. restart pve3-caddy caddy.service'), (string)$n);
check('infra audit: preparing one simulates, carrying it out stays approved', str_contains($app->infraTeam()->prepare(1), 'not connected'));
@unlink("$log.missions");
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
