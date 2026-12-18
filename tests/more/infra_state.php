<?php
declare(strict_types=1);
// 1.125.0 (talixio-debian D-5): infra_state reads the machines' state from their talixio-monit collector, read only.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Tools};

$d = test_dir('infra-state');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_INFRA_URL', 'TALIXIO_INFRA_TOKEN'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv('TALIXIO_INFRA_URL'); putenv('TALIXIO_INFRA_TOKEN');
$app = App::fromEnv(); $app->cfg->notify = [];

check('infra: infra_state only reads, asks nothing, and what it returns counts as written by others',
    in_array('infra_state', Tools::READS, true) && !$app->tools->needsApproval('infra_state') && Tools::untrustedSource('infra_state'));
$r = $app->tools->run('infra_state', []);
check('infra: not set up, it says where to set it', str_contains($r, 'Settings → Connected accounts → Infrastructure'), $r);

$port = random_int(20000, 40000);
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/../fakes/infra.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);

$app->cfg->infraUrl = "http://127.0.0.1:$port";
$app->cfg->infraToken = 'wrong-token-0123456789';
$r = $app->tools->run('infra_state', []);
check('infra: a refused token is named, with where to fix it', str_contains($r, 'refused the token') && str_contains($r, 'TALIXIO_INFRA_TOKEN'), $r);

$app->cfg->infraToken = 'reader-token-0123456789';
$r = $app->tools->run('infra_state', []);
check('infra: the fleet, one line per machine, with what needs attention', str_contains($r, '3 machine(s), 2 needing attention') && str_contains($r, 'pve3-caddy (pve3-admin): WARNING')
    && str_contains($r, 'old-box (pve1-test): OK, last report 3 days ago'), $r);
$r = $app->tools->run('infra_state', ['only' => 'problems']);
check('infra: only the problems', !str_contains($r, 'pihole-102') && str_contains($r, 'old-box'), $r);

$r = $app->tools->run('infra_state', ['host' => 'pve3-caddy']);
check('infra: one machine: the daily state, not the latest 5-minute push', str_contains($r, 'Debian 13.2 (trixie), 412 packages; state of 2026-12-17 03:00:00'), $r);
check('infra: security updates first, with versions; failed service; reboot; backup', str_contains($r, '2 update(s) pending, 1 for security: openssl 3.5.1-1 → 3.5.4-1')
    && str_contains($r, 'Failed services: caddy.service') && str_contains($r, 'must reboot (for linux-image-amd64)') && str_contains($r, 'last success 30.5 h ago'), $r);

$r = $app->tools->run('infra_state', ['host' => 'pihole-102']);
check('infra: a machine without the state task says what it needs', str_contains($r, 'has not been reported yet') && str_contains($r, 'D-3'), $r);
$r = $app->tools->run('infra_state', ['host' => 'nope']);
check('infra: an unknown machine', str_contains($r, 'No machine named « nope »'), $r);

proc_terminate($proc);
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
