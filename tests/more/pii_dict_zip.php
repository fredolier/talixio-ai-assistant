<?php
declare(strict_types=1);
// 1.91.1: the first names' zip is read up to a limit on what it really holds once unpacked, not on the size its header
// announces (a header can lie: a few kilobytes that unpack into gigabytes).
require_once __DIR__ . '/../helpers.php';
use Talixio\PiiDict;

$d = test_dir('pii-dict-zip');
$csv = "sexe;preusuel;annais;nombre\n" . str_repeat("1;JEAN;1950;1000\n", 200_000); // 3.4 MB, a few kB packed
$path = "$d/nat.zip"; $z = new ZipArchive(); $z->open($path, ZipArchive::CREATE); $z->addFromString('nat2022.csv', $csv); $z->close();
$zip = (string)file_get_contents($path);
check('pii dict zip: an honest zip is read whole', PiiDict::unzip($zip, 5_000_000) === $csv);

// the same zip whose headers announce 17 bytes (local header: offset 22, central directory: offset 24)
$lie = $zip;
$at = strpos($lie, "PK\x03\x04"); $lie = substr_replace($lie, pack('V', 17), $at + 22, 4);
$at = strpos($lie, "PK\x01\x02"); $lie = substr_replace($lie, pack('V', 17), $at + 24, 4);
$z = new ZipArchive(); $z->open(tap_tmp($lie));
check('pii dict zip: the fixture announces 17 bytes', (int)($z->statIndex(0)['size'] ?? -1) === 17);
$z->close();
$err = '';
try { $out = PiiDict::unzip($lie, 1_000_000); $err = 'read ' . strlen($out) . ' bytes'; } catch (\InvalidArgumentException $e) { $err = $e->getMessage(); }
check('pii dict zip: what it really unpacks to is checked, not what it announces', str_contains($err, 'too big'), $err);
$err = '';
try { PiiDict::unzip($zip, 1_000_000); } catch (\InvalidArgumentException $e) { $err = $e->getMessage(); }
check('pii dict zip: a real file over the limit is refused too', str_contains($err, 'too big'), $err);
check('pii dict zip: the limit by default is the one chosen before', PiiDict::MAX_CSV_BYTES === 200_000_000);
