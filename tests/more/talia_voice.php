<?php
declare(strict_types=1);
// 1.166.0 (J0-3): Talia's voice, the phone's or a Piper voice of the server. The text reaches Piper on its standard input
// (never its command line), only an installed voice is used (no path), a slow Piper is stopped, and a voice brought
// from Piper's index is checked against its md5 and must be ONNX.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, TaliaVoice};

$d = test_dir('talia-voice');
$bin = "$d/bin"; @mkdir($bin);
// a WAV of 0.1 s of silence, what the fake Piper « makes »
$pcm = str_repeat("\0\0", 2205);
$wav = 'RIFF' . pack('V', 36 + strlen($pcm)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 22050, 44100, 2, 16) . 'data' . pack('V', strlen($pcm)) . $pcm;
file_put_contents("$bin/silence.wav", $wav);
file_put_contents("$bin/piper", "#!/bin/sh\nd=\$(dirname \"\$0\")\nprintf '%s\\n' \"\$@\" > \"\$d/args.txt\"\necho \"\$ORT_DISABLE_TELEMETRY\" > \"\$d/env.txt\"\nwhile [ \$# -gt 0 ]; do case \"\$1\" in -f) out=\"\$2\"; shift;; esac; shift; done\ncat > \"\$d/said.txt\"\n[ -f \"\$d/slow\" ] && sleep 5\n[ -f \"\$d/broken\" ] && exit 3\ncp \"\$d/silence.wav\" \"\$out\"\n");
chmod("$bin/piper", 0755);

$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PIPER', 'TALIXIO_PIPER_VOICES'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d/data"); putenv("TALIXIO_PIPER=$d/none");
$app = App::fromEnv();
$tv = $app->taliaVoice();
check('talia voice: no Piper, no voice offered, and saying is refused', $tv->info() === ['piper' => false, 'voices' => []] && (function () use ($tv) { try { $tv->say('fr_FR-siwis-medium', 'bonjour'); return false; } catch (\RuntimeException) { return true; } })());

$app->mainCfg->piper = "$bin/piper";
$src = "$d/src"; @mkdir($src);
file_put_contents("$src/fr_FR-siwis-medium.onnx", "\x08\x07" . str_repeat('m', 100));
file_put_contents("$src/fr_FR-siwis-medium.onnx.json", json_encode(['num_speakers' => 1]));
file_put_contents("$src/fr_FR-bad-medium.onnx", '<html>not a model</html>' . str_repeat(' ', 80));
file_put_contents("$src/fr_FR-bad-medium.onnx.json", '{}');
$v = $tv->install($src, 'fr_FR-siwis-medium');
check('talia voice: a voice put by hand is installed and listed', $v['id'] === 'fr_FR-siwis-medium' && $v['lang'] === 'fr-FR' && $tv->info()['piper'] && count($tv->voices()) === 1, json_encode($tv->info()));
$refused = function (callable $f): bool { try { $f(); return false; } catch (\InvalidArgumentException) { return true; } };
check('talia voice: a file that is not ONNX is refused', $refused(fn() => $tv->install($src, 'fr_FR-bad-medium')) && count($tv->voices()) === 1);

$text = 'Bonjour ; rm -rf / $(reboot) `id` « Fred »';
$got = $tv->say('fr_FR-siwis-medium', $text);
$args = (string)file_get_contents("$bin/args.txt");
check('talia voice: the sound is Piper\'s WAV', $got === $wav);
check('talia voice: a Piper installed by hand is told not to report its use', trim((string)file_get_contents("$bin/env.txt")) === '1');
check('talia voice: the text goes to Piper on its standard input, never on its command line', trim((string)file_get_contents("$bin/said.txt")) === $text && !str_contains($args, 'Bonjour') && !str_contains($args, 'reboot')
    && str_contains($args, "$d/data/voices/fr_FR-siwis-medium.onnx"), $args);
foreach (['../../../etc/passwd', 'fr_FR-siwis-medium/../../x', '/tmp/fr_FR-siwis-medium', 'fr_FR-tom-medium', '-h', ''] as $bad)
    check("talia voice: « $bad » is no installed voice: refused", $refused(fn() => $tv->say($bad, 'bonjour')));
check('talia voice: nothing to say is refused', $refused(fn() => $tv->say('fr_FR-siwis-medium', "  \n ")));
$tv->say('fr_FR-siwis-medium', str_repeat('a', 5000));
check('talia voice: a long text is cut', mb_strlen(trim((string)file_get_contents("$bin/said.txt"))) === TaliaVoice::MAX_TEXT);
touch("$bin/broken");
check('talia voice: a Piper that fails is an error, not silence', (function () use ($tv) { try { $tv->say('fr_FR-siwis-medium', 'x'); return false; } catch (\RuntimeException $e) { return $e->getMessage() === 'Piper made no sound.'; } })());
unlink("$bin/broken"); touch("$bin/slow");
$t0 = microtime(true);
check('talia voice: a slow Piper is stopped', (function () use ($tv) { try { $tv->say('fr_FR-siwis-medium', 'x', 1); return false; } catch (\RuntimeException $e) { return $e->getMessage() === 'Piper took too long.'; } })() && microtime(true) - $t0 < 4);
unlink("$bin/slow");

// fetch: from Piper's index (a fake one here), each file checked against its md5
$hf = "$d/hf"; @mkdir("$hf/fr/fr_FR/tom/medium", 0777, true);
$model = "\x08\x07" . str_repeat('t', 120); $cfg = json_encode(['num_speakers' => 1]);
file_put_contents("$hf/fr/fr_FR/tom/medium/fr_FR-tom-medium.onnx", $model);
file_put_contents("$hf/fr/fr_FR/tom/medium/fr_FR-tom-medium.onnx.json", $cfg);
$index = fn(string $md5) => json_encode(['fr_FR-tom-medium' => ['files' => ['fr/fr_FR/tom/medium/fr_FR-tom-medium.onnx' => ['md5_digest' => $md5], 'fr/fr_FR/tom/medium/fr_FR-tom-medium.onnx.json' => ['md5_digest' => md5($cfg)], 'fr/fr_FR/tom/medium/MODEL_CARD' => ['md5_digest' => 'x']]],
    'fr_FR-evil-medium' => ['files' => ['../../fr_FR-evil-medium.onnx' => ['md5_digest' => md5($model)]]]]);
file_put_contents("$hf/voices.json", $index(str_repeat('0', 32)));
$port = free_port();
$p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $hf], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
register_shutdown_function(function () use ($p) { proc_terminate($p); proc_close($p); });
wait_port($port);
$app->mainCfg->piperVoices = "http://127.0.0.1:$port/";
$err = function (callable $f): string { try { $f(); return ''; } catch (\Throwable $e) { return $e->getMessage(); } };
check('talia voice: a voice whose model does not match the index\'s md5 is refused', str_contains($err(fn() => $tv->fetch('fr_FR-tom-medium')), 'md5') && count($tv->voices()) === 1);
check('talia voice: a path out of the voices\' tree in the index is refused', str_contains($err(fn() => $tv->fetch('fr_FR-evil-medium')), 'Unexpected path') || str_contains($err(fn() => $tv->fetch('fr_FR-evil-medium')), 'not an ONNX'));
check('talia voice: a voice name that is not one is refused before anything is fetched', $refused(fn() => $tv->fetch('../voices')));
file_put_contents("$hf/voices.json", $index(md5($model)));
$v = $tv->fetch('fr_FR-tom-medium');
check('talia voice: a voice from the index, checked, is installed', $v['id'] === 'fr_FR-tom-medium' && count($tv->voices()) === 2 && file_get_contents("$d/data/voices/fr_FR-tom-medium.onnx") === $model);

// the voices the admin page put on a Docker server (FleetServices): a read-only folder shared by every assistant
$sh = "$d/shared"; @mkdir($sh); foreach (['fr_FR-upmc-medium', 'fr_FR-tom-medium', 'fr_FR-half-medium'] as $v) { file_put_contents("$sh/$v.onnx", $model); if ($v !== 'fr_FR-half-medium') file_put_contents("$sh/$v.onnx.json", $cfg); }
$app->mainCfg->sharedVoices = $sh;
check('talia voice: the server\'s shared voices join this assistant\'s own, each once, an incomplete one left out', array_column($tv->voices(), 'id') === ['fr_FR-siwis-medium', 'fr_FR-tom-medium', 'fr_FR-upmc-medium'], json_encode($tv->voices()));
check('talia voice: a shared voice speaks', $tv->say('fr_FR-upmc-medium', 'Bonjour') === $wav);
$app->mainCfg->sharedVoices = '';
check('talia voice: without the shared folder, its voices are gone', count($tv->voices()) === 2 && $refused(fn() => $tv->say('fr_FR-upmc-medium', 'x')));

// the routes
$web = web_app("$d/data", ['TALIXIO_PIPER' => "$bin/piper", 'TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
check('talia voice: signed out, nothing', $web('/api/talia/voices')['_code'] === 401 && $web('/api/talia/say', ['voice' => 'fr_FR-siwis-medium', 'text' => 'x'])['_code'] === 401);
$web('/api/login', ['password' => 'a-long-password-123']);
$l = $web('/api/talia/voices');
check('talia voice: the voices, for the Talia screen', $l['_code'] === 200 && $l['piper'] === true && array_column($l['voices'], 'id') === ['fr_FR-siwis-medium', 'fr_FR-tom-medium'], $l['_raw']);
$r = $web('/api/talia/say', ['voice' => 'fr_FR-siwis-medium', 'text' => 'Bonjour Fred']);
check('talia voice: the sound comes back as audio/wav, not kept by a cache', $r['_code'] === 200 && $r['_raw'] === $wav && str_starts_with($r['_headers']['content-type'] ?? '', 'audio/wav') && ($r['_headers']['cache-control'] ?? '') === 'no-store', json_encode($r['_headers']));
$r = $web('/api/talia/say', ['voice' => '../x', 'text' => 'Bonjour']);
check('talia voice: a voice that is not installed is a 400 with its reason', $r['_code'] === 400 && $r['error'] === 'No such voice on this server.', $r['_raw']);
foreach ($saved as $k => $val) putenv($val === false ? $k : "$k=$val");
