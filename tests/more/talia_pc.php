<?php
declare(strict_types=1);
// 1.314.0: Talia for Windows (desktop/): what the application and the assistant must agree on, read on both sides. How it behaves is
// tested in Kotlin, and on a real Windows with its installer (desktop/src/test, workflow talia-pc.yml).
require_once __DIR__ . '/../helpers.php';

use Talixio\{AppScript, Devices, TaliaPc};

$root = dirname(__DIR__, 2);
$read = fn(string $f): string => (string)@file_get_contents("$root/$f");
$pc = fn(string $f): string => $read("desktop/src/main/kotlin/com/talixio/talia/$f.kt");
$js = AppScript::source();
$installer = $read('desktop/installer.iss');
$workflow = $read('.github/workflows/talia-pc.yml');

check('talia pc: the address the server writes is the one the installer looks for, and leaves for Talia',
    preg_match("/Mark = '([^']+)'/", $installer, $m) && TaliaPc::MARK === "\n" . $m[1] && str_contains($installer, "Pos(#10 + Mark, Tail)")
    && str_contains($installer, '{userappdata}\Talia\address.txt') && str_contains($pc('PcAccount'), 'WRITTEN = "address.txt"'));
check('talia pc: the installer asks for no administrator and gives the file its published name', str_contains($installer, 'PrivilegesRequired=lowest') && str_contains($installer, 'OutputBaseFilename=talia-pc'));
check('talia pc: the page it opens is the one that asks, and answers to this PC only', str_contains($pc('Connection'), '#talia/pc/') && str_contains($pc('Connection'), 'getByName("127.0.0.1")')
    && str_contains($js, '#talia\/pc\/') && str_contains($js, '`http://127.0.0.1:${m[1]}/connect?`') && str_contains($pc('Connection'), '"/connect"'));
check('talia pc: the answer is compared in constant time, for a state of 32 random bytes', str_contains($pc('Connection'), 'MessageDigest.isEqual(') && str_contains($pc('Connection'), 'ByteArray(32).also(SecureRandom()::nextBytes)'));
check('talia pc: an updated file is looked for where the assistant offers it', str_contains($read('android/core/src/main/kotlin/com/talixio/talia/core/AssistantApi.kt'), 'PC = "api/talia/pc"') && str_contains($pc('PcModel'), 'offer(AssistantApi.PC)'));

$all = '';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/desktop/src/main", FilesystemIterator::SKIP_DOTS)) as $f) if ($f->getExtension() === 'kt') $all .= file_get_contents($f->getPathname());
preg_match_all('/ProcessBuilder\((?!Redirect)([^,)]*)/', $all, $started);
check('talia pc: a program of Windows is started by its full path, never one dropped beside Talia', $started[1] && !array_filter($started[1], fn($p) => !str_starts_with($p, 'system32(')), implode(' | ', $started[1]));
check('talia pc: no web page inside', !preg_match('/WebView|JCEF|JavaFX/', $all));

$agent = 'Talia/1.314.0 (Windows 11; PC)';
check('talia pc: it is named in the list of devices', str_contains($pc('PcAccount'), '"Talia/${version()} (Windows ') && Devices::describe($agent) === ['Talia', 'Windows'], json_encode(Devices::describe($agent)));

[$builds, $writes] = explode("\n  publish:\n", $workflow) + ['', ''];
check('talia pc: what runs fetched code can only read; the job that can write runs none of it', substr_count($workflow, 'contents: write') === 1 && str_contains($writes, 'contents: write')
    && !str_contains($builds, 'GH_TOKEN') && !preg_match('/gradle|checkout@/', $writes));
check('talia pc: the build fetches no program by hand, and what is published was installed and used first', !preg_match('/curl|wget|Invoke-WebRequest/', $workflow)
    && str_contains($builds, 'InstalledTest') && strpos($builds, 'InstalledTest') < strpos($builds, 'name: talia-pc' . "\n"));
