<?php
declare(strict_types=1);
// What the assistant is made of (Components): the libraries of web/public/vendor, by name and version.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Components, Version};

$root = dirname(__DIR__, 2);
$all = Components::all(); $of = array_column($all['software'], 'version', 'name');
check('components: the version is the assistant\'s', $all['version'] === Version::get()['number']);
check('components: the PDF reader and the editor are listed', isset($of['pdfjs-dist'], $of['pdf-lib'], $of['@milkdown/kit'], $of['lucide-static']), json_encode($of));
check('components: what the editor\'s bundle holds is listed too', isset($of['prosemirror-view'], $of['nanoid'], $of['@milkdown/core'], $of['zwitch']) && count($of) > 80, (string)count($of));
check('components: fonts are not a program', !array_filter(array_keys($of), fn($n) => str_contains($n, 'geist')));
check('components: each has a name and a version the inventory takes', !array_filter($all['software'], fn($s) => array_keys($s) !== ['ecosystem', 'name', 'version'] || !preg_match('#^(@[a-z0-9._-]+/)?[a-z0-9._-]+$#D', $s['name']) || !preg_match('/^\d+\.\d+\.\d+$/D', $s['version'])));
$unknown = array_diff(array_column(Components::shipped($root), 0), array_keys(Components::PACKAGES));
check('components: every library shipped is known (add it to Components::PACKAGES)', $unknown === [], implode(', ', $unknown));
$plain = array_diff(array_map('basename', glob("$root/web/public/vendor/*")), array_map(fn($s) => basename($s[2]), Components::shipped($root)));
check('components: only the QR code file has no version in its name', array_values($plain) === ['qrcode.js'], implode(', ', $plain));
$dir = test_dir('components'); mkdir("$dir/web/public/vendor", 0777, true);
file_put_contents("$dir/web/public/vendor/other-2.0.0.js", ''); file_put_contents("$dir/web/public/vendor/milkdown-1.0.0.LICENSE.txt", "a 1.2.3, @b/c 2.0.0\n\nVersion 2.0, January 2004\nCopyright 2.0.0 someone\n");
check('components: a licence\'s own text is not read as a package', array_column(Components::all($dir)['software'], 'name') === ['@b/c', '@milkdown/kit', 'a'], json_encode(Components::all($dir)));
