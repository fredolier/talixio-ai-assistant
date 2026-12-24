<?php
declare(strict_types=1);
// 1.245.1: a recap the assistant sent to its own user with mail_send arrived as raw text: no frame, « • » and titles in
// capitals as written, whole addresses in the sentences, which made a phone scroll sideways.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Mailbox, MailTemplate};

$url = 'https://www.wikipedia.org/world/a-very-long-address-that-goes-on-and-on-and-on_8342099.html';
$text = "NEWS RECAP — THURSDAY 24 DECEMBER 2026\n\n🌍 INTERNATIONAL\n\n• First (23 Dec): a fact. $url\n\n• Second: https://w3.org/x\n\n🇫🇷 FRANCE\n\n• Third";
$p = MailTemplate::page($text, ['title' => 'News recap 24 December 2026']);
check('mail layout: titles in capitals become headings, « • » lists', substr_count($p, '<h2 style=') === 2 && str_contains($p, '🌍 INTERNATIONAL</h2>') && substr_count($p, '<li style=') === 3 && !str_contains($p, '•'), $p);
check('mail layout: the title is shown once, though it has a word more in the text', !str_contains($p, 'THURSDAY') && str_contains($p, '>News recap 24 December 2026</h1>'), $p);
check('mail layout: a long address shows as its site, the link is whole; a short one stays', str_contains($p, 'href="' . $url . '"') && str_contains($p, '>wikipedia.org</a>') && str_contains($p, '>https://w3.org/x</a>'), $p);
check('mail layout: a heading that says more than the title stays', str_contains(MailTemplate::page("## Report: 3 outages in Paris\n\nx", ['title' => 'Report']), '3 outages in Paris'));
$md = MailTemplate::page("## Done\n\nOK THANKS\n\n```\n• kept\n```", ['title' => 'T']);
check('mail layout: Markdown is left as written, code too', !str_contains($md, 'OK THANKS</h2>') && str_contains($md, '• kept'), $md);
check('mail layout: the width follows the screen', substr_count($p, 'table-layout:fixed') === 2 && str_contains($p, 'overflow-wrap:anywhere') && !preg_match('/[^-]width[:=]"?\d{3,}(?!%)/', $p), $p);
check('mail layout: a wide table scrolls by itself', str_contains(MailTemplate::page("| a | b |\n|--|--|\n| 1 | 2 |"), 'overflow-x:auto'));
$me = MailTemplate::plain("HELLO CLAIRE\n\n• one\n• two\n\n$url\n\nRegards,\nFred");
check('mail layout: mail to others: no frame, lines kept, the address written out, no heading guessed', str_contains($me, "Regards,<br>\nFred") && str_contains($me, ">$url</a>") && substr_count($me, '<li') === 2 && !preg_match('/<h\d/', $me) && !str_contains($me, 'class="card"') && str_contains($me, 'background:#ffffff'), $me);

// who gets the assistant's layout: the user alone
$d = test_dir('mail_layout');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS']; $saved = array_combine($keys, array_map('getenv', $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv();
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
$app->cfg->mailboxFrom = 'Fred <fred@example.com>'; $app->cfg->mailboxUser = 'fred@example.com'; $app->cfg->emailTo = 'fred@home.example';
$self = fn(array $to) => (new ReflectionMethod(Mailbox::class, 'onlyToSelf'))->invoke($app->mailbox(), $to);
check('mail layout: the user\'s own addresses', $self(['Fred@Example.com']) && $self(['F <fred@home.example>', 'fred@example.com']));
check('mail layout: anyone else, even in copy, gets the user\'s plain mail', !$self(['fred@example.com', 'alice@example.org']) && !$self(['alice@example.org']) && !$self(['']));

// the mail itself, through a fake server
$sent = function (string $to) use ($app, $d, $text): string {
    $port = free_port(); $log = "$d/smtp-" . md5($to) . '.log';
    $p = proc_open([PHP_BINARY, dirname(__DIR__) . '/fakes/smtp.php', (string)$port, $log], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $x);
    wait_port($port);
    $c = $app->cfg; $c->mailboxSmtpHost = '127.0.0.1'; $c->mailboxSmtpPort = $port; $c->mailboxSmtpSecurity = 'none'; $c->mailboxPassword = 'pw';
    $c->mailboxImapHost = '127.0.0.1'; $c->mailboxImapPort = free_port(); $c->mailboxImapSecurity = 'none'; // no Sent folder: only a warning
    $app->mailbox()->send($to, 'News recap 24 December 2026', $text);
    proc_close($p);
    preg_match('#text/html.*?\r\n\r\n(.*?)--b#s', (string)file_get_contents($log), $m);
    return (string)base64_decode($m[1] ?? '');
};
check('mail layout: a recap mail_send sends to the user has the card', str_contains($h = $sent('fred@example.com'), 'class="card"') && str_contains($h, 'INTERNATIONAL</h2>'), $h);
check('mail layout: the same sent to someone else has none', ($h = $sent('alice@example.org')) !== '' && !str_contains($h, 'class="card"'), $h);
