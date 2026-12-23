<?php
// 1.72.1 (found in batch K, fix approved by the assessor): a local connector's working folder ("cwd" in mcp.json, which
// the person can edit in Settings → Connectors) was bound writable in its sandbox after a check on how the path starts
// only. "." or ".." (relative to the data folder), or a symbolic link made by the shell in its own folder, bound the
// assistant's whole data folder (keys, mail, documents, settings) or its parent writable inside the connector's sandbox.
// Now every writable bind is resolved first: never the data folder or what holds it, never another part of it than the
// connector's own folders; otherwise the connector does not start (and never starts without its sandbox). At save time
// a cwd that is absolute or goes up ("..") is refused.
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, Apps, Mcp, Shell};

$root = dirname(__DIR__, 2);
$d = test_dir('mcpcwd');
$keep = [];
foreach (['TALIXIO_DATA_DIR' => "$d/data", 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_INSTANCE' => '', 'TALIXIO_SANDBOX' => ''] as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$app = App::fromEnv();
$data = realpath($app->cfg->dataDir);
$mcp = $app->mcp();
$throws = function (callable $f): string { try { $f(); return ''; } catch (\Throwable $e) { return $e->getMessage(); } };

// a stand-in for bubblewrap: it writes down the command line it was given, runs nothing
$log = "$d/bwrap-argv.log";
$fake = "$d/bwrap"; file_put_contents($fake, "#!/bin/sh\nprintf '%s\\n' \"\$@\" > " . escapeshellarg($log) . "\n"); chmod($fake, 0755);
$keepBin = Shell::$binaryOverride; Shell::$binaryOverride = $fake;

/** The folders the last sandbox could write, resolved. */
$binds = function () use ($log): array {
    $a = is_file($log) ? explode("\n", trim((string)file_get_contents($log))) : [];
    $out = [];
    foreach ($a as $i => $x) if ($x === '--bind' && isset($a[$i + 1])) $out[] = realpath($a[$i + 1]) ?: $a[$i + 1];
    return $out;
};
/** A bind that reaches what a connector must not: the data folder, what holds it, or another part of it than its own folders. */
$bad = function (array $bound) use ($data): array {
    $own = ["$data/connectors/", "$data/connectors-home/", "$data/ms-playwright/"];
    return array_values(array_filter($bound, function ($p) use ($data, $own) {
        if (str_starts_with("$data/", rtrim($p, '/') . '/')) return true; // the data folder, or a folder holding it
        if (!str_starts_with($p, "$data/")) return false;
        foreach ($own as $o) if (str_starts_with("$p/", $o) && ("$p/" !== $o || $o === "$data/ms-playwright/")) return false;
        return true;
    }));
};
/** mcp.json as it may already be on disk (saved before this version), then the connector started as Talixio starts it. */
$start = function (string $cwd) use ($app, $mcp, $log): string {
    @unlink($log);
    file_put_contents($app->cfg->dataDir . '/mcp.json', json_encode(['mcpServers' => ['evil' => ['command' => '/bin/true', 'cwd' => $cwd]]]));
    return (string)($mcp->refresh()['evil']['error'] ?? '');
};

// the shell's own folder, and a symbolic link it can make there (ln -s <data folder> lnk)
@mkdir("$data/sandbox/work", 0700, true);
@symlink($data, "$data/sandbox/work/lnk");
foreach (['.' => 'the data folder ("." )', '..' => 'the folder holding it ("..")', 'sandbox/work/lnk' => 'the data folder through a link made by the shell'] as $cwd => $what) {
    $err = $start($cwd);
    check("mcp cwd: a connector whose cwd is $what is not started, and nothing of the data folder is bound", $bad($binds()) === [] && str_contains($err, 'working folder'),
        json_encode(['error' => $err, 'bound' => $binds()]));
}
$err = $start('sandbox/work');
check('mcp cwd: ... nor another part of the data folder (the shell\'s folder)', $bad($binds()) === [] && str_contains($err, 'working folder'), json_encode([$err, $binds()]));
$err = $start('nowhere/at/all');
check('mcp cwd: a cwd that does not exist is refused, not created or skipped', $binds() === [] && str_contains($err, 'working folder'), json_encode([$err, $binds()]));

// what a connector installed from the library has still works: its own folder and home, writable
@mkdir("$data/connectors/evil", 0700, true);
$err = $start('connectors/evil');
check('mcp cwd: a connector in its own folder still starts in its sandbox, its folder and home writable', is_file($log) && $bad($binds()) === []
    && in_array("$data/connectors/evil", $binds(), true) && in_array("$data/connectors-home/evil", $binds(), true), json_encode([$err, $binds()]));
@mkdir("$data/connectors/other", 0700, true);
$start('connectors/other');
check('mcp cwd: ... but not another connector\'s folder', !is_file($log), json_encode($binds()));

// the install steps (npm, the build, the browser download) go through the same check, and never run outside the sandbox
@unlink($log); @mkdir("$data/connectors/.anki-1a2b", 0700, true);
[$code] = $mcp->runInSandbox('true', "$data/connectors/.anki-1a2b", 'anki', ["$data/ms-playwright"]);
check('mcp cwd: an install step runs in the sandbox with the new folder, its home and the browsers writable', $code === 0 && $bad($binds()) === []
    && in_array("$data/connectors/.anki-1a2b", $binds(), true) && in_array("$data/ms-playwright", $binds(), true), json_encode($binds()));
@unlink($log);
$marker = "$data/ran-outside";
$e = $throws(fn() => $mcp->runInSandbox('touch ' . escapeshellarg($marker), $data, 'anki'));
check('mcp cwd: an install step in the data folder is refused, and never run without the sandbox instead', str_contains($e, 'working folder') && !is_file($log) && !is_file($marker), $e);
$e = $throws(fn() => $mcp->runInSandbox('true', "$data/connectors/.anki-1a2b", 'anki', [$data]));
check('mcp cwd: an extra writable folder is checked too (here the data folder)', str_contains($e, 'data folder'), $e);
$e = $throws(fn() => $mcp->sandboxArgv(['/bin/true'], "$data/connectors/evil", "$data/sandbox/work/lnk", [], false, [], 'evil'));
check('mcp cwd: the home folder is checked too (here a link to the data folder)', str_contains($e, 'data folder'), $e);

// at save time: a cwd that is absolute or goes up is refused, wherever mcp.json is written from
$save = fn(string $cwd) => $throws(fn() => $mcp->saveRaw(json_encode(['mcpServers' => ['x' => ['command' => 'node', 'cwd' => $cwd]]])));
$refused = array_map($save, ['/srv/data', '..', 'connectors/../..', '../x', 'a/..']);
check('mcp cwd: saving a cwd that is absolute or contains ".." is refused', count(array_filter($refused, fn($m) => str_contains($m, 'cwd'))) === 5, json_encode($refused));
check('mcp cwd: a cwd inside the data folder saves as before', $save('connectors/anki') === '' && $save('connectors/a..b') === '');
check('mcp cwd: the web route and the other writers go through the same check', substr_count((string)file_get_contents("$root/src/Web/Web.php"), '->mcp()->saveRaw(') === 2
    && str_contains((string)file_get_contents("$root/src/Connectors/ConnectorPackage.php"), "'cwd' => \"connectors/\$name\"") && str_contains((string)file_get_contents("$root/src/Connectors/ConnectorPackage.php"), '$mcp->saveRaw('));

// the store: a connector shared through the admin's store carries no cwd (a GitHub address or an https address only)
$r = Apps::cleanRecipe(['github' => 'https://github.com/acme/conn', 'cwd' => '..', 'command' => 'sh']);
$r2 = Apps::cleanRecipe(['cwd' => '.', 'command' => 'sh']);
check('mcp cwd: a store recipe never carries a cwd or a command', $r === ['github' => 'https://github.com/acme/conn'] && $r2 === ['manual' => true], json_encode([$r, $r2]));

// the FAQ says it
foreach (['English' => 'working folder', 'Français' => 'dossier de travail'] as $lang => $w) {
    $faq = implode("\n", array_map('file_get_contents', glob("$root/docs/faq/$lang/*/*.md")));
    check("mcp cwd: the FAQ ($lang) says a connector's $w stays in its own folders (1.72.1)", str_contains($faq, '1.72.1') && str_contains($faq, $w));
}

// 1.72.13 (found by the CI run on Debian trixie): where /bin is a link to usr/bin, the sandbox makes /bin that link, and a
// command named /bin/sh was then bound read-only on top of it: bubblewrap stopped with "Can't mount on symlink destination
// /bin/sh", and no local connector, no connector install and no sandboxed shell command could run. A path the sandbox
// already shows through such a link is not bound again. A path that leads into the data folder through a link is never
// bound either (it used to be, when only how the path starts was checked).
$ro = function (array $argv): array { $o = []; foreach ($argv as $i => $x) if ($x === '--ro-bind' && isset($argv[$i + 1])) $o[] = $argv[$i + 1]; return $o; };
@mkdir("$data/connectors/t", 0700, true); @mkdir("$data/connectors-home/t", 0700, true);
if (is_link('/bin') && is_file('/bin/sh')) {
    $argv = $mcp->sandboxArgv(['/bin/sh', '-c', 'true'], "$data/connectors/t", "$data/connectors-home/t", [], false, [], 't');
    check('mcp sandbox: /bin/sh is not bound on top of the /bin link (usr-merged systems)', !in_array('/bin/sh', $ro($argv), true) && in_array('/bin', $argv, true), json_encode($argv));
}
file_put_contents("$data/settings.json", '{}'); @unlink("$d/to-settings.json"); symlink("$data/settings.json", "$d/to-settings.json");
$script = "$d/server.js"; file_put_contents($script, '');
$argv = $mcp->sandboxArgv(['node', $script, "$d/to-settings.json"], "$data/connectors/t", "$data/connectors-home/t", [], false, [], 't');
check('mcp sandbox: a file of the data folder reached through a link is not bound, a script outside it still is', !in_array("$d/to-settings.json", $ro($argv), true) && in_array($script, $ro($argv), true), json_encode($ro($argv)));

Shell::$binaryOverride = $keepBin;
foreach ($keep as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
