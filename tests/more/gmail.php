<?php
declare(strict_types=1);
// 1.90.1, a Gmail mailbox: Google refuses the account's own password over IMAP and SMTP and wants an app password.
// Its refusal used to reach the page as Google's raw English line; it now says what to do. And the SMTP server left
// empty is smtp.gmail.com, not the IMAP server (imap.gmail.com does not take mail to send).
require_once __DIR__ . '/../helpers.php';
use Talixio\{Config, Imap, Smtp};

$root = dirname(__DIR__, 2);
$cfg = function (array $env): Config {
    $keep = [];
    foreach ($env as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
    try { return Config::fromEnv(); } finally { foreach ($keep as $k => $v) putenv($v === false ? $k : "$k=$v"); }
};
check('gmail: SMTP left empty with imap.gmail.com is smtp.gmail.com', $cfg(['TALIXIO_MAILBOX_IMAP_HOST' => 'imap.gmail.com', 'TALIXIO_MAILBOX_SMTP_HOST' => ''])->mailboxSmtpHost === 'smtp.gmail.com');
check('gmail: and with imap.googlemail.com too', $cfg(['TALIXIO_MAILBOX_IMAP_HOST' => 'IMAP.googlemail.com', 'TALIXIO_MAILBOX_SMTP_HOST' => ''])->mailboxSmtpHost === 'smtp.gmail.com');
check('gmail: another server left empty stays the IMAP one', $cfg(['TALIXIO_MAILBOX_IMAP_HOST' => 'ssl0.ovh.net', 'TALIXIO_MAILBOX_SMTP_HOST' => ''])->mailboxSmtpHost === 'ssl0.ovh.net');
check('gmail: an SMTP server given is kept', $cfg(['TALIXIO_MAILBOX_IMAP_HOST' => 'imap.gmail.com', 'TALIXIO_MAILBOX_SMTP_HOST' => 'smtp-relay.gmail.com'])->mailboxSmtpHost === 'smtp-relay.gmail.com');

$want = 'Gmail asks for an app password, not your Google password: turn on 2-Step Verification, create an app password at https://myaccount.google.com/apppasswords and put its 16 letters in the Password field.';
$d = test_dir('gmail');
$iport = free_port();
$ip = proc_open([PHP_BINARY, "$root/tests/fakes/imap.php", (string)$iport, $d], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $ipp);
wait_port($iport);
$err = '';
try { (new Imap('127.0.0.1', $iport, 'alex@gmail.com', 'google-password', 'INBOX', 'none'))->search('ALL'); } catch (\RuntimeException $e) { $err = $e->getMessage(); }
check('gmail: IMAP refusing the Google password says to make an app password', $err === $want, $err);
$ok = (new Imap('127.0.0.1', $iport, 'alex@gmail.com', 'abcd efgh ijkl mnop', 'INBOX', 'none'))->search('ALL');
check('gmail: an app password with its spaces signs in', is_array($ok));
proc_terminate($ip); proc_close($ip);

$sport = free_port();
$sp = proc_open([PHP_BINARY, "$root/tests/fakes/smtp.php", (string)$sport, "$d/smtp.log"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $spp);
wait_port($sport);
$err = '';
try { (new Smtp('127.0.0.1', $sport, 'none', 'alex@gmail.com', 'google-password'))->check(); } catch (\RuntimeException $e) { $err = $e->getMessage(); }
check('gmail: SMTP refusing the Google password says the same', $err === $want, $err);
proc_terminate($sp); proc_close($sp);

check('gmail: the message is in French too', str_contains((string)file_get_contents("$root/web/public/i18n/fr.js"), json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ':'));
