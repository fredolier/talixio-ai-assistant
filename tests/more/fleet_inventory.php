<?php
// 1.320.0: the model inventory set once on the admin page: what each container is told, and what is refused.
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';

use Talixio\{Config, Fleet, Settings};

$d = test_dir('fleetinventory');
$throws = function (callable $f): string { try { $f(); return ''; } catch (\InvalidArgumentException $e) { return $e->getMessage(); } };
$f = new Fleet("$d/st", "$d/no-docker.sock");
$spec = function () use ($f) {
    $s = $f->state();
    $s['instances']['a'] = ['name' => 'A', 'email' => '', 'memory_mb' => 1024, 'cpus' => 1.5, 'created' => 1, 'password_hash' => '', 'reset' => '', 'sandbox' => false];
    return $f->spec('a', $s);
};
$told = fn(array $spec) => array_values(preg_grep('/^TALIXIO_(INVENTORY_|ADMIN_LOCKED)/', $spec['Env']));

$before = $spec();
check('server inventory: not set, the container says nothing of it', $told($before) === [] && !isset($before['HostConfig']['ExtraHosts']));
$f->setSettings(['ollama' => true]);
check('server inventory: not set, no container is made again', $spec()['Labels']['talixio.spec'] === $before['Labels']['talixio.spec']);

$set = $f->setSettings(['inventory_url' => ' https://Inventory.example.com/ ', 'inventory_key' => 'tix_readonly', 'inventory_ip' => '192.0.2.10']);
$now = $spec();
check('server inventory: its address and key reach the assistant, and are locked there', $told($now) === ['TALIXIO_INVENTORY_URL=https://inventory.example.com', 'TALIXIO_INVENTORY_KEY=tix_readonly', 'TALIXIO_ADMIN_LOCKED=TALIXIO_INVENTORY_URL,TALIXIO_INVENTORY_KEY'], json_encode($told($now)));
check('server inventory: its name is known under the private address', $now['HostConfig']['ExtraHosts'] === ['inventory.example.com:192.0.2.10']);
check('server inventory: the container is made again', $now['Labels']['talixio.spec'] !== $before['Labels']['talixio.spec']);
check('server inventory: the key is never shown', Fleet::publicSettings($set)['inventory_key'] === true && !str_contains((string)json_encode(Fleet::publicSettings($set)), 'tix_readonly'));

foreach (['http://inventory.example.com', 'https://inventory.example.com/path', 'https://user:pw@inventory.example.com', "https://inventory.example.com\nX=1", 'https://192.0.2.10', 'https://inventory.example.com:99999', 'https://inventory.example.com:0'] as $bad)
    check('server inventory: refused as an address: ' . json_encode($bad), $throws(fn() => $f->setSettings(['inventory_url' => $bad])) !== '');
check('server inventory: a private address is an IP', $throws(fn() => $f->setSettings(['inventory_ip' => 'host-gateway'])) !== '' && $throws(fn() => $f->setSettings(['inventory_ip' => '192.0.2.10,evil.example:192.0.2.1'])) !== '');
check('server inventory: a key is one line', $throws(fn() => $f->setSettings(['inventory_key' => "tix_a\nTALIXIO_X=1"])) !== '');

$set = $f->setSettings(['inventory_url' => 'https://inventory.example.com', 'inventory_ip' => '']);
check('server inventory: the same address keeps its key; the private address can be removed', $set['inventory_key'] === 'tix_readonly' && !isset($spec()['HostConfig']['ExtraHosts']));
$set = $f->setSettings(['inventory_url' => 'https://inventory.example.com:65535', 'inventory_ip' => '192.0.2.10']);
check('server inventory: with a port, the name alone is given to Docker', $spec()['HostConfig']['ExtraHosts'] === ['inventory.example.com:192.0.2.10']);
$set = $f->setSettings(['inventory_url' => 'https://other.example.com']);
check('server inventory: another address does not get the key of the one before', $set['inventory_key'] === '');
$f->setSettings(['inventory_url' => '', 'inventory_ip' => '192.0.2.10']);
check('server inventory: removed, the container is as before', $spec()['Labels']['talixio.spec'] === $before['Labels']['talixio.spec']);

// the same from the server's command line, for talixio-debian
$ctl = function (array $args, string $in = '') use ($d): array {
    $p = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/deploy/docker/fleetctl.php', 'inventory', ...$args], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pp, null, ['TALIXIO_STATE_DIR' => "$d/st", 'DOCKER_SOCKET' => "$d/no-docker.sock"]);
    fwrite($pp[0], $in); fclose($pp[0]); $out = stream_get_contents($pp[1]); $err = stream_get_contents($pp[2]);
    return [proc_close($p), $out, $err];
};
check('server inventory, command: nothing set', $ctl(['--check'])[1] === '{"url":"","ip":"","key":false}' . "\n");
$r = $ctl([], '{"url":"https://inventory.example.com","key":"tix_command","ip":"192.0.2.10"}');
check('server inventory, command: set from stdin, the key never answered', $r[0] === 0 && $f->state()['settings']['inventory_key'] === 'tix_command' && !str_contains($r[1] . $r[2] . $ctl(['--check'])[1], 'tix_command'), json_encode($r));
check('server inventory, command: --check says what is set', $ctl(['--check'])[1] === '{"url":"https://inventory.example.com","ip":"192.0.2.10","key":true}' . "\n");
$r = $ctl([], '{"url":"https://inventory.example.com","ip":""}');
check('server inventory, command: without a key, the one there stays', $r[0] === 0 && $f->state()['settings']['inventory_key'] === 'tix_command' && $f->state()['settings']['inventory_ip'] === '');
foreach (['', '[]', '{"domain":"evil.example"}', '{"url":["x"]}', '{"url":"http://inventory.example.com","key":"tix_command"}'] as $bad) {
    $before = $f->state()['settings']; $r = $ctl([], $bad);
    check('server inventory, command: refused, nothing changed: ' . $bad, $r[0] !== 0 && $f->state()['settings'] === $before && !str_contains($r[2], 'tix_command'), json_encode($r));
}
$f->setSettings(['inventory_url' => '']);

// in the assistant: the person can send the server's key nowhere else
$data = "$d/data"; mkdir($data, 0700);
$vars = ['TALIXIO_DATA_DIR' => $data, 'TALIXIO_INSTANCE' => 'a', 'TALIXIO_INVENTORY_URL' => '', 'TALIXIO_INVENTORY_KEY' => '', 'TALIXIO_ADMIN_LOCKED' => ''];
$keep = []; foreach ($vars as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
Settings::save($data, ['TALIXIO_INVENTORY_URL' => 'https://mine.example.com', 'TALIXIO_INVENTORY_KEY' => 'tix_mine'], []);
putenv('TALIXIO_INVENTORY_URL=https://inventory.example.com'); putenv('TALIXIO_INVENTORY_KEY=tix_readonly'); putenv('TALIXIO_ADMIN_LOCKED=TALIXIO_INVENTORY_URL,TALIXIO_INVENTORY_KEY');
$c = Config::fromEnv();
check('server inventory: it wins over the one the person had set', [$c->inventoryUrl, $c->inventoryKey] === ['https://inventory.example.com', 'tix_readonly'], $c->inventoryUrl);
check('server inventory: the person cannot change it', Settings::save($data, ['TALIXIO_INVENTORY_URL' => 'https://mine.example.com'], []) === ['TALIXIO_INVENTORY_URL' => 'set on the admin page']);
foreach ($keep as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
