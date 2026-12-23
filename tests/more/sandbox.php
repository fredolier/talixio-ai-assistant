<?php
// 1.70.0 (the assessor, W3): the relaxed container options (AppArmor unconfined, the sandbox seccomp profile, no masked or
// read-only /proc paths) are what bubblewrap needs, and they weaken the kernel boundary of every assistant. They are now
// per assistant ("sandbox"): only an assistant whose sandbox is on gets them; the others get Docker's defaults, and their
// shell and local connectors are refused with a message to ask the admin. Existing assistants keep what they had.
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, Fleet, Mcp, Privacy, Shell};

$root = dirname(__DIR__, 2);
$d = test_dir('sandbox');
$throws = function (callable $f): string { try { $f(); return ''; } catch (\Throwable $e) { return $e->getMessage(); } };

// ---- the container template ----
$f = new Fleet("$d/st", "$d/no-docker.sock"); // no Docker: what is checked here must not need it
$st = $f->state();
$base = ['name' => 'A', 'email' => '', 'memory_mb' => 1024, 'cpus' => 1.5, 'created' => 1, 'password_hash' => '', 'reset' => ''];
$st['instances']['on'] = $base + ['sandbox' => true];
$st['instances']['off'] = $base + ['sandbox' => false];
$on = $f->spec('on', $st); $off = $f->spec('off', $st);
$seccomp = 'seccomp=' . file_get_contents("$root/deploy/docker/seccomp-sandbox.json");
check('sandbox: on, the assistant gets the sandbox seccomp profile, no AppArmor profile and its own /proc',
    $on['HostConfig']['SecurityOpt'] === ['no-new-privileges', $seccomp, 'apparmor=unconfined']
    && ($on['HostConfig']['MaskedPaths'] ?? null) === [] && ($on['HostConfig']['ReadonlyPaths'] ?? null) === [] && !preg_grep('/^TALIXIO_SANDBOX=/', $on['Env']),
    json_encode([array_map(fn($o) => substr($o, 0, 30), $on['HostConfig']['SecurityOpt']), array_key_exists('MaskedPaths', $on['HostConfig'])]));
check('sandbox: off, Docker\'s defaults: no seccomp or AppArmor override, masked and read-only paths left as Docker sets them',
    $off['HostConfig']['SecurityOpt'] === ['no-new-privileges'] && !array_key_exists('MaskedPaths', $off['HostConfig']) && !array_key_exists('ReadonlyPaths', $off['HostConfig'])
    && in_array('TALIXIO_SANDBOX=off', $off['Env'], true),
    json_encode([array_map(fn($o) => substr($o, 0, 30), $off['HostConfig']['SecurityOpt']), array_keys($off['HostConfig'])]));
$kept = fn(array $s) => $s['HostConfig']['CapDrop'] === ['ALL'] && in_array('no-new-privileges', $s['HostConfig']['SecurityOpt'], true)
    && $s['HostConfig']['ReadonlyRootfs'] === true && $s['HostConfig']['Privileged'] === false && !isset($s['User']);
check('sandbox: on or off, every capability dropped, no new privileges, a read-only root and the image\'s user', $kept($on) && $kept($off));
check('sandbox: the image\'s user is uid 1000', (bool)preg_match('/^USER talixio$/m', (string)file_get_contents("$root/Dockerfile"))
    && str_contains((string)file_get_contents("$root/deploy/docker/base.Dockerfile"), 'useradd --uid 1000 '));
$flip = $st; $flip['instances']['on']['sandbox'] = false;
check('sandbox: the same assistant with another sandbox setting is a container of another spec (made again by sync)', $on['Labels']['talixio.spec'] !== $f->spec('on', $flip)['Labels']['talixio.spec']);

// ---- migration: every existing assistant keeps what the global setting gave it ----
$mig = function (array $settings) use ($d) {
    $dir = "$d/mig-" . bin2hex(random_bytes(3)); mkdir($dir, 0700);
    file_put_contents("$dir/fleet.json", json_encode(['settings' => $settings, 'instances' => ['a' => ['name' => 'A'], 'b' => ['name' => 'B']]]));
    return [new Fleet($dir, "$dir/no-docker.sock"), $dir];
};
[$m] = $mig(['domain' => 'localhost', 'apparmor_unconfined' => true]);
check('sandbox: with today\'s global setting on, every existing assistant has its sandbox on', array_column($m->state()['instances'], 'sandbox') === [true, true]);
[$m] = $mig(['domain' => 'localhost']);
check('sandbox: a fleet.json without the global setting had it on (its default): the same', array_column($m->state()['instances'], 'sandbox') === [true, true]);
[$m, $dir] = $mig(['domain' => 'localhost', 'apparmor_unconfined' => false]);
check('sandbox: with the global setting off, every existing assistant has its sandbox off', array_column($m->state()['instances'], 'sandbox') === [false, false]);
if (method_exists($m, 'setSandbox')) $m->setSandbox('a', true);
$raw = json_decode((string)file_get_contents("$dir/fleet.json"), true);
check('sandbox: the first change writes the migration: one setting per assistant, the global one folded in',
    $raw['instances']['a']['sandbox'] === true && $raw['instances']['b']['sandbox'] === false && !array_key_exists('apparmor_unconfined', $raw['settings']), json_encode($raw));
if (method_exists($m, 'setSandbox')) check('sandbox: the global setting is gone from the settings, and setting it changes nothing',
    !array_key_exists('apparmor_unconfined', $m->setSettings(['apparmor_unconfined' => true])) && array_column($m->state()['instances'], 'sandbox') === [true, false]);
if (method_exists($m, 'setSandbox')) check('sandbox: changing it stores it and touches no container (it applies when the assistant is made again)', $throws(fn() => $m->setSandbox('b', true)) === ''
    && $m->state()['instances']['b']['sandbox'] === true && str_contains($throws(fn() => $m->setSandbox('zed', true)), 'no instance zed'));

// ---- with the sandbox off, the shell and local connectors are refused with a way out ----
$fake = "$d/fake-bwrap"; file_put_contents($fake, "#!/bin/sh\nexit 0\n"); chmod($fake, 0755);
Shell::$binaryOverride = $fake;
$keep = [];
$env = function (array $vars) use (&$keep) { foreach ($vars as $k => $v) { if (!array_key_exists($k, $keep)) $keep[$k] = getenv($k); $v === null ? putenv($k) : putenv("$k=$v"); } };
$env(['TALIXIO_DATA_DIR' => "$d/data", 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_SHELL' => 'auto',
    'TALIXIO_INSTANCE' => 'alice', 'TALIXIO_SANDBOX' => 'off']);
$app = App::fromEnv();
Privacy::trustAgain(); Privacy::$taint = 0; Privacy::begin(); // a clean run: earlier files may have left it having read others' content
$msg = 'Ask your administrator to turn on the sandbox for your assistant';
check('sandbox: off, the shell is not enabled and says why', !$app->shell()->enabled() && str_contains((string)(method_exists(Shell::class, 'blocked') ? Shell::blocked() : ''), $msg), (string)(method_exists(Shell::class, 'blocked') ? Shell::blocked() : ''));
check('sandbox: off, running a command is refused with that message, never run without the sandbox', str_contains($throws(fn() => $app->shell()->run('echo hi')), $msg));
$r = $app->tools->run('shell_run', ['command' => 'echo hi']);
check('sandbox: off, the assistant asked to run a command gets the message to pass on', str_contains($r, $msg), $r);
check('sandbox: off, a local connector is refused with that message', str_contains($throws(fn() => Mcp::sandboxed(['command' => 'npx some-server'])), $msg));
check('sandbox: off, a remote connector (an address) is not concerned', $throws(fn() => Mcp::sandboxed(['url' => 'https://mcp.example/'])) === '' && Mcp::sandboxed(['url' => 'https://mcp.example/']) === false);
$env(['TALIXIO_SANDBOX' => null]);
check('sandbox: on (no TALIXIO_SANDBOX), the shell is enabled and connectors run sandboxed', method_exists(Shell::class, 'blocked') && Shell::blocked() === null && (App::fromEnv())->shell()->enabled() && Mcp::sandboxed(['command' => 'x']) === true);
$env(['TALIXIO_INSTANCE' => '', 'TALIXIO_SANDBOX' => 'off']);
check('sandbox: outside a shared server the setting does not apply', method_exists(Shell::class, 'blocked') && Shell::blocked() === null);
Shell::$binaryOverride = null;
foreach ($keep as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");

// ---- the admin page: a toggle per assistant, through the agent ----
$agent = (string)file_get_contents("$root/deploy/docker/agent.php");
$aw = (string)file_get_contents("$root/src/Fleet/AdminWeb.php");
$js = (string)file_get_contents("$root/web/admin/admin.js");
check('sandbox: the agent and the admin page have a per-assistant sandbox action', (bool)preg_match('/\|rename\|remove\|sandbox(\|web-server)?\)\$#/', $agent) && str_contains($agent, "'sandbox' => \$fleet->setSandbox(\$id, !empty(\$b['on']))")
    && (bool)preg_match('/\|rename\|remove\|sandbox(\|web-server)?\)\$#/', $aw) && str_contains($aw, "'email', 'on'"));
check('sandbox: the admin page says what it allows, what it costs, and when it applies',
    str_contains($js, 'value="sandbox"') && str_contains($js, 'the sandboxed shell and local connectors') && str_contains($js, 'weaker kernel boundary') && str_contains($js, 'when the assistant is made again'));
check('sandbox: the global AppArmor checkbox is gone from the settings', !str_contains((string)file_get_contents("$root/web/admin/admin.html"), 'st-apparmor') && !str_contains($js, 'apparmor_unconfined'));
foreach (['English/Administration/Several people on one server.md' => '## The sandbox, assistant by assistant', 'Français/Administration/Plusieurs personnes sur un serveur.md' => '## Le bac à sable, assistant par assistant'] as $faq => $head)
    check("sandbox: the FAQ ($faq) explains the per-assistant sandbox", str_contains($t = (string)file_get_contents("$root/docs/faq/$faq"), $head) && str_contains($t, 'AppArmor') && str_contains($t, '1.70.0'));
// 1.71.1 (the assessor): with the old setting off, a server without AppArmor still had a working sandbox; it is off now
foreach (['English/Administration/Several people on one server.md' => 'turn the sandbox on for the assistants that use the', 'Français/Administration/Plusieurs personnes sur un serveur.md' => 'activez le bac à sable pour les assistants qui se'] as $faq => $words)
    check("sandbox: the FAQ ($faq) tells whoever had turned the old setting off to turn the sandbox on where the shell is used", str_contains((string)file_get_contents("$root/docs/faq/$faq"), $words));
