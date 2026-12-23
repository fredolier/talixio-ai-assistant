<?php
declare(strict_types=1);
// 1.72.9 (FrankenPHP step 1, docs/design/frankenphp.md): the fleet moves one assistant at a time to FrankenPHP, and back.
// Modelled on the 1.70.0 sandbox: the admin page sets it for each assistant, fleet.json stores it, Fleet::spec only reads
// it, and it applies when the container is made again. The default is php: an assistant without the setting gets the
// byte-identical container it had, so the upgrade rebuilds no one. The person cannot change it from their assistant.
require_once __DIR__ . '/../helpers.php';

use Talixio\{Fleet, Settings};

$root = dirname(__DIR__, 2);
$d = test_dir('web-server-switch');
$throws = function (callable $f): string { try { $f(); return ''; } catch (\Throwable $e) { return $e->getMessage(); } };

// ---- the container template ----
$f = new Fleet("$d/st", "$d/no-docker.sock"); // no Docker: nothing here may need it
$st = $f->state();
$base = ['name' => 'A', 'email' => '', 'memory_mb' => 1024, 'cpus' => 1.5, 'created' => 1, 'password_hash' => '', 'reset' => '', 'sandbox' => false];
// one assistant, three ways: made before 1.72.9 (no setting), php, frankenphp
$with = function (?string $server) use ($f, $st, $base) { $s = $st; $s['instances']['a'] = $base + ($server === null ? [] : ['web_server' => $server]); return $f->spec('a', $s); };
$old = $with(null); $php = $with('php'); $fp = $with('frankenphp');
$ws = fn(array $s) => array_values(preg_grep('/^TALIXIO_WEB_SERVER=/', $s['Env']));
check('web server: an assistant without the setting runs php -S, with no variable added', $ws($old) === []);
check('web server: php is the same container as no setting (the upgrade rebuilds no one)', $ws($php) === [] && $php['Labels']['talixio.spec'] === $old['Labels']['talixio.spec']);
check('web server: frankenphp gives the container TALIXIO_WEB_SERVER=frankenphp', $ws($fp) === ['TALIXIO_WEB_SERVER=frankenphp'], json_encode($ws($fp)));
check('web server: frankenphp is a container of another spec (made again by sync)', $fp['Labels']['talixio.spec'] !== $old['Labels']['talixio.spec']);
$same = fn(array $a, array $b) => $a['HostConfig'] === $b['HostConfig'] && $a['Healthcheck'] === $b['Healthcheck'] && $a['Image'] === $b['Image'];
check('web server: nothing else changes: the same limits, protections, healthcheck and image', $same($old, $fp));
check('web server: an unknown value in fleet.json is read as php', $ws($with('apache')) === [] && $with('apache')['Labels']['talixio.spec'] === $old['Labels']['talixio.spec']);

// ---- stored, checked, and new assistants start on php ----
check('web server: the setter is there', method_exists($f, 'setWebServer'));
if (method_exists($f, 'setWebServer')) {
    $dir = "$d/st2"; @mkdir($dir, 0700);
    file_put_contents("$dir/fleet.json", json_encode(['settings' => ['domain' => 'localhost'], 'instances' => ['a' => ['name' => 'A'] + $base, 'b' => ['name' => 'B'] + $base]]));
    $g = new Fleet($dir, "$dir/no-docker.sock");
    check('web server: setting it stores it and touches no container (it applies when the assistant is made again)', $throws(fn() => $g->setWebServer('a', 'frankenphp')) === ''
        && $g->state()['instances']['a']['web_server'] === 'frankenphp' && !isset($g->state()['instances']['b']['web_server']));
    check('web server: and back to php', $throws(fn() => $g->setWebServer('a', 'php')) === '' && $g->state()['instances']['a']['web_server'] === 'php');
    check('web server: only php or frankenphp', str_contains($throws(fn() => $g->setWebServer('a', 'apache')), 'php or frankenphp') && $g->state()['instances']['a']['web_server'] === 'php');
    check('web server: an unknown assistant is refused', str_contains($throws(fn() => $g->setWebServer('zed', 'php')), 'no instance zed'));
}
$src = (string)file_get_contents("$root/src/Fleet/Fleet.php");
check('web server: a created, adopted or transferred assistant starts on php', substr_count($src, "'sandbox' => false, 'web_server' => 'php']") === 3);
check('web server: the list says what is stored and what the container runs', str_contains($src, "'web_server' => self::webServer(\$i)") && str_contains($src, "\$row['web_server_running']"));

// ---- the person cannot change it ----
$sd = "$d/data"; @mkdir($sd, 0700);
$err = Settings::save($sd, ['TALIXIO_WEB_SERVER' => 'frankenphp']);
check('web server: an assistant\'s own Settings refuse it', is_array($err) && isset($err['TALIXIO_WEB_SERVER']) && !isset(Settings::load($sd)['TALIXIO_WEB_SERVER']), json_encode($err));
$entry = (string)file_get_contents("$root/deploy/docker/entrypoint.sh");
check('web server: the container reads it from its own environment, set by the fleet agent, not from the saved settings', str_contains($entry, 'exec sh /opt/talixio/deploy/talixio-web.sh')
    && !str_contains((string)file_get_contents("$root/deploy/talixio-web.sh"), 'settings.json'));

// ---- the agent and the admin page ----
$agent = (string)file_get_contents("$root/deploy/docker/agent.php");
$admin = (string)file_get_contents("$root/src/Fleet/AdminWeb.php");
$js = (string)file_get_contents("$root/web/admin/admin.js");
check('web server: the agent has a per-assistant action', (bool)preg_match('/\|sandbox\|web-server\)\$#/', $agent) && str_contains($agent, "'web-server' => \$fleet->setWebServer(\$id, (string)(\$b['server'] ?? ''))"));
check('web server: the admin page passes it through and logs it', (bool)preg_match('/\|sandbox\|web-server\)\$#/', $admin) && str_contains($admin, "'server'")
    && str_contains($admin, "(\$act === 'web-server' ? ['server' =>"));
check('web server: Actions → Web server…, with when it applies and the way back', str_contains($js, '<option value="web-server">Web server…</option>')
    && str_contains($js, "t('Web server of {id}'") && str_contains($js, 'applies when the assistant is made again') && str_contains($js, 'php -S'));
check('web server: the row shows FrankenPHP and when it waits for a rebuild', str_contains($js, "p.web_server === 'frankenphp'") && str_contains($js, 'p.web_server_running'));
foreach (['English/Administration/Several people on one server.md' => '## The web server, assistant by assistant', 'Français/Administration/Plusieurs personnes sur un serveur.md' => '## Le serveur web, assistant par assistant'] as $faq => $head)
    check("web server: the FAQ ($faq) explains it", str_contains($t = (string)@file_get_contents("$root/docs/faq/$faq"), $head) && str_contains($t, 'FrankenPHP') && str_contains($t, '1.72.9'));
