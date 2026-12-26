<?php
declare(strict_types=1);
// 1.293.0: the server's voices, on an engine that reads the ones that may be sold (docs/faq, Services on the server). The setup
// script is run for real, on wheels made here: the new engine takes the old one's place whole, or not at all; the folder it
// starts in is never searched for code; and it never reports its use to the maker of its library.
require_once __DIR__ . '/../helpers.php';
use Talixio\FleetServices;

$k = new \ReflectionClass(FleetServices::class);
$wheels = $k->getConstant('PIPER_WHEELS'); $voices = $k->getConstant('VOICES');
$of = fn(string $arch, string $name): string => preg_match("#/$name-([0-9.]+)-#", implode("\n", array_column($wheels[$arch], 0)), $m) ? $m[1] : '';
check('voices: the same engine on both processors', array_keys($wheels) === ['x86_64', 'aarch64'] && $of('x86_64', 'piper_tts') !== '' && $of('x86_64', 'piper_tts') === $of('aarch64', 'piper_tts')
    && $of('x86_64', 'onnxruntime') === $of('aarch64', 'onnxruntime'), json_encode($wheels));
check('voices: its library is one without a sender of usage reports (they start at 1.29)', version_compare($of('x86_64', 'onnxruntime'), '1.29', '<') && $of('x86_64', 'onnxruntime') !== '');
$py = str_replace('.', '', $k->getConstant('PIPER_PYTHON'));
$files = array_merge(...array_map('array_values', array_values($wheels)), ...[[$k->getConstant('PATHVALIDATE')]]);
check('voices: each file is named by its content, and built for the image\'s Python', !array_filter($files, fn($f) => !preg_match('/^[0-9a-f]{64}$/', $f[1]) || !preg_match("/-(cp$py-cp$py|cp39-abi3|py3-none)-/", $f[0]) || !str_starts_with($f[0], 'https://files.pythonhosted.org/')), json_encode($files));
$names = array_map(fn($p) => explode('-', basename($p))[1], array_keys($voices));
check('voices: Siwis and Gilles are among them, and none whose licence forbids selling', !array_diff(['siwis', 'gilles'], $names) && !in_array('tom', $names, true), implode(',', $names));
foreach (['English/Administration/Services on the server.md', 'Français/Administration/Services du serveur.md'] as $page) {
    $faq = (string)file_get_contents(dirname(__DIR__, 2) . "/docs/faq/$page");
    check("voices: their authors are named ($page)", !array_filter($names, fn($n) => !str_contains($faq, '| **' . ($n === 'upmc' ? 'UPMC' : ucfirst($n)) . '**')) && str_contains($faq, 'CC BY'));
}

// the setup script
exec('python3 -c "import numpy, sys; print(\'%d.%d\' % sys.version_info[:2])" 2>/dev/null', $o, $rc);
if ($rc !== 0) { echo "SKIP voices: no Python with numpy here\n"; return; }
$d = test_dir('voices'); mkdir("$d/m/piper", 0777, true); mkdir("$d/m/wheels"); mkdir("$d/m/voices");
file_put_contents("$d/m/piper/piper", "#!/bin/sh\necho old\n"); chmod("$d/m/piper/piper", 0755);
file_put_contents("$d/m/voices/piper.py", "print('planted')\n"); file_put_contents("$d/m/voices/os.py", "print('planted')\n");
$wheel = function (string $name, array $in) use ($d) {
    $z = new \ZipArchive(); $z->open("$d/m/wheels/$name.whl", \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
    foreach ($in as $f => $body) $z->addFromString($f, $body);
    $z->close();
};
$wheel('piper', ['piper/__init__.py' => '', 'piper/__main__.py' => "import os, sys, onnxruntime\nprint('new', os.environ.get('ORT_DISABLE_TELEMETRY'), *sys.argv[1:])\n"]);
$wheel('onnxruntime', ['onnxruntime/__init__.py' => '']);
file_put_contents("$d/setup.sh", str_replace('/m/', "$d/m/", $k->getConstant('PIPER_SETUP')));
$setup = function (string $want) use ($d): array { exec('sh ' . escapeshellarg("$d/setup.sh") . " $want 2>&1", $o, $rc); return [$rc, implode("\n", $o)]; };
$says = function () use ($d): string { return trim((string)shell_exec('cd ' . escapeshellarg("$d/m/voices") . " && ../piper/piper -m a.onnx 2>&1")); };
[$rc, $out] = $setup('2.7');
check('voices: on an image with another Python, it says so and the old engine stays', $rc !== 0 && str_contains($out, 'no Python 2.7') && $says() === 'old', $out);
[$rc, $out] = $setup($o[0]);
check('voices: the new engine answers at the same address, reports nothing, and runs no code from the voices\' folder', $rc === 0 && $says() === 'new 1 -m a.onnx', "$out / " . $says());
$wheel('piper', ['piper/__init__.py' => '', 'piper/__main__.py' => "raise SystemExit(4)\n"]);
[$rc] = $setup($o[0]);
check('voices: an engine that does not start does not take the place of the one that does', $rc !== 0 && $says() === 'new 1 -m a.onnx');
