<?php
declare(strict_types=1);
// 1.230.0: the assistant's browser starting badly. Chromium writes the file that gives its address in two steps: read in
// between, it was empty and the start failed; and a start that failed was kept, so every later page failed until the restart.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Browser};

if (($bin = Browser::findBinary('')) === null) { echo "ok   browser start: skipped, no Chromium\n"; return; }
$d = test_dir('browser-start');
$keys = ['TALIXIO_DATA_DIR' => "$d/data", 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_EMBEDDINGS' => 'off'];
$saved = array_combine(array_keys($keys), array_map('getenv', array_keys($keys)));
foreach ($keys as $k => $v) putenv("$k=$v");
mkdir("$d/data", 0700);
$app = App::fromEnv(); $app->cfg->notify = []; $app->cfg->browserAllowPrivate = true;
Browser::shutdown();
$fake = function (string $name, string $first) use ($d, $bin): string {
    file_put_contents("$d/$name", "#!/bin/sh\nfor a in \"\$@\"; do case \"\$a\" in --user-data-dir=*) p=\"\${a#*=}\";; esac; done\n$first\nexec " . escapeshellarg($bin) . " \"\$@\"\n");
    chmod("$d/$name", 0700); return "$d/$name";
};
$open = function () use ($app): string { try { return Browser::get($app)->snapshot() !== '' ? 'open' : 'empty'; } catch (\Throwable $e) { return $e->getMessage(); } };

// the file is there, still empty, a moment before the address is in it
$app->cfg->chromeBin = $fake('slow', ': > "$p/DevToolsActivePort"; sleep 0.5');
$got = $open(); check('browser start: the address is waited for, not only its file', $got === 'open', $got);
Browser::shutdown();

// a browser that does not start: said, and the next page tries again
$app->cfg->chromeBin = $fake('broken', "exit 1");
$got = $open(); check('browser start: a browser that cannot start is said', str_contains($got, 'did not start'), $got);
check('browser start: it is not kept', !Browser::running());
$app->cfg->chromeBin = $bin;
$got = $open(); check('browser start: the next page starts it again', $got === 'open', $got);
Browser::shutdown();
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
