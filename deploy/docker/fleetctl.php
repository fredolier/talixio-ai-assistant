<?php
declare(strict_types=1);
// Agent commands for the install script (run inside the agent container):
//   php fleetctl.php init                 write the Caddyfile (agent start), then heal in the background
//   php fleetctl.php night                the updates installed at night, if the admin asked for them (started by init)
//   php fleetctl.php colleagues           what the managers of the clients ask for their people (started by init, every ten seconds)
//   php fleetctl.php mail                 the account the server writes from, JSON on stdin: host, port, security, user, password, from
//   php fleetctl.php inventory [--check] the model inventory of every assistant, JSON on stdin: url, key, ip; --check: what is set, without the key
//   php fleetctl.php heal                 add the store volume to an agent made without it, else sync
//   php fleetctl.php adopt <id> [name]    an existing installation, already copied into the volume talixio-<id>
//   php fleetctl.php create <id> [name]   a new person (prints the address and first password)
//   php fleetctl.php reload               rewrite the Caddyfile and reload Caddy
//   php fleetctl.php sync                 remake the containers this code would make differently (after an update)
//   php fleetctl.php installed <branch>  record the image install-stack.sh just built (shown in the admin page)
//   php fleetctl.php chosen               the services chosen in the admin page, for install-stack.sh (KEY=value lines)
//   php fleetctl.php choose <service> <value>   what install-stack.sh was asked: models|collabora 1, ollama 0|1, whisper <model>
//   php fleetctl.php deploy [--check]     the assistants a client's file declares, JSON on stdin (FleetDeployment): what changed, as JSON
//   php fleetctl.php list
require __DIR__ . '/../../src/autoload.php';

$fleet = new Talixio\Fleet(getenv('TALIXIO_STATE_DIR') ?: '/state');
[, $cmd, $id, $name] = $argv + [1 => '', 2 => '', 3 => ''];
try {
    switch ($cmd) {
        case 'init':
            $dir = getenv('CADDY_CONFIG_DIR') ?: '/caddy-config';
            if (is_dir($dir) && is_writable($dir)) file_put_contents("$dir/Caddyfile", $fleet->caddyfile());
            try { $fleet->reloadCaddy(); } catch (Throwable) {} // Caddy may not be up yet: it reads the file when it starts
            if (file_exists(getenv('DOCKER_SOCKET') ?: '/var/run/docker.sock')) Talixio\Background::start([PHP_BINARY, __FILE__, 'heal'], (getenv('TALIXIO_STATE_DIR') ?: '/state') . '/heal.log');
            if (file_exists(getenv('DOCKER_SOCKET') ?: '/var/run/docker.sock')) Talixio\Background::start([PHP_BINARY, __FILE__, 'night'], (getenv('TALIXIO_STATE_DIR') ?: '/state') . '/night.log');
            if (file_exists(getenv('DOCKER_SOCKET') ?: '/var/run/docker.sock')) Talixio\Background::start([PHP_BINARY, __FILE__, 'colleagues'], (getenv('TALIXIO_STATE_DIR') ?: '/state') . '/colleagues.log');
            break;
        case 'colleagues': // the clock of the managers' pages; without a manager, one reading of fleet.json
            $agent = new Talixio\FleetColleagues($fleet, getenv('TALIXIO_STATE_DIR') ?: '/state');
            $commons = new Talixio\FleetCommons($fleet, getenv('TALIXIO_STATE_DIR') ?: '/state'); // … and each firm's common library told of its people
            for (;;) {
                sleep(10);
                foreach ([$commons, $agent] as $clock)
                    try { foreach ($clock->tick() as $l) echo date('c'), " $l\n"; } catch (Throwable $e) { echo date('c'), ' ', $e->getMessage(), "\n"; }
            }
        case 'mail':
            $m = json_decode((string)stream_get_contents(STDIN), true);
            if (!is_array($m)) throw new InvalidArgumentException('the mail account is not a JSON object');
            $fleet->setSettings(['mail' => $m]); $fleet->reloadCaddy(); $fleet->sync(); echo "Mail account saved\n"; break;
        case 'inventory': // for talixio-debian, which makes the key on the inventory's machine: it goes through stdin, and is never answered
            if ($id === '--check') { echo json_encode(Talixio\FleetInventory::shown($fleet->state()['settings']), JSON_UNESCAPED_SLASHES), "\n"; break; }
            $m = json_decode((string)stream_get_contents(STDIN), true);
            if (!is_array($m)) throw new InvalidArgumentException('the inventory is not a JSON object');
            $fleet->setSettings(Talixio\FleetInventory::sent($m)); $fleet->sync(); echo "Model inventory saved\n"; break;
        case 'night': // the clock of the updates installed at night: one turn every ten minutes, as long as the container lives
            for (;;) {
                sleep(600);
                try { $r = (new Talixio\FleetNight($fleet, getenv('TALIXIO_STATE_DIR') ?: '/state'))->tick(); if (!in_array($r, ['not now', 'busy'], true)) echo date('c'), " $r\n"; }
                catch (Throwable $e) { echo date('c'), ' ', $e->getMessage(), "\n"; }
            }
        case 'heal': foreach ($fleet->heal() as $i) echo date('c'), " $i made again\n"; break;
        case 'adopt': echo json_encode($fleet->adopt($id, $name)), "\n"; break;
        case 'create': $r = $fleet->create($id, $name); echo "Address: {$r['url']}\nPassword: {$r['password']}\n"; break;
        case 'reload': $fleet->reloadCaddy(); echo "Caddy reloaded\n"; break;
        case 'sync': foreach ($fleet->sync() as $i) echo "$i made again\n"; break;
        case 'installed': $fleet->installed($id); break;
        case 'chosen': // only what was chosen: a line missing leaves install-stack.sh's own answer
            $set = $fleet->state()['settings'];
            foreach (['models', 'collabora'] as $k) if ($set[$k] !== null) echo $k, '=', $set[$k] ? 1 : 0, "\n";
            if ($set['whisper'] !== null) echo 'whisper=', $set['whisper'] === '' ? 'none' : $set['whisper'], "\n";
            break;
        case 'choose':
            if ($id === 'ollama') { $fleet->setSettings(['ollama' => $name === '1']); break; }
            $fleet->choose([$id => $id === 'whisper' ? ($name === 'none' ? '' : $name) : $name === '1']); break;
        case 'deploy':
            $file = json_decode((string)stream_get_contents(STDIN), true);
            if (!is_array($file)) throw new InvalidArgumentException('the file is not a JSON object');
            $r = (new Talixio\FleetDeployment($fleet))->run($file, $id !== '--check', fn(string $phase, string $m, array $v = []) => fwrite(STDERR, strtr($m, array_combine(array_map(fn($k) => '{' . $k . '}', array_keys($v)), array_map('strval', $v))) . "\n"));
            echo json_encode($r, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n"; if (isset($r['error'])) exit(1); // holds the first passwords of new people: for talixio-assistant, which files them
            break;
        case 'list': foreach ($fleet->list() as $i) echo "{$i['id']}\t{$i['state']}\t{$i['url']}\n"; break;
        default: fwrite(STDERR, "usage: fleetctl.php init|night|colleagues|mail|inventory|adopt|create|reload|sync|installed|chosen|choose|deploy|list\n"); exit(2);
    }
} catch (Throwable $e) {
    if ($cmd === 'deploy') echo json_encode(['changes' => [], 'error' => $e->getMessage()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n"; // said to whoever applies the file, not only in the log
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
