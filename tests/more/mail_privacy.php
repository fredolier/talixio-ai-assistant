<?php
declare(strict_types=1);
// 1.91.0, emails and privacy: what goes to a search-by-meaning service outside this server is pseudonymised like what goes
// to the model (an email's sender, subject and start were sent as they are), and the sorted emails' cards are removed
// after a number of days (they grew for ever).
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Classifier, Config, Settings, Store};

$d = test_dir('mail-privacy');
$fakeDir = "$d/fake"; @mkdir($fakeDir);
file_put_contents("$fakeDir/router.php", <<<'PHP'
<?php
$body = file_get_contents('php://input');
file_put_contents(__DIR__ . '/log.jsonl', json_encode(['path' => parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), 'body' => $body]) . "\n", FILE_APPEND | LOCK_EX);
$in = json_decode($body, true)['input'] ?? [];
header('Content-Type: application/json');
echo json_encode(['data' => array_map(fn($t) => ['embedding' => [1.0, strlen((string)$t) / 100, 0.5]], (array)$in)]);
PHP);
$port = free_port();
$fenv = ['PATH' => getenv('PATH')] + (getenv('PHP_INI_SCAN_DIR') !== false ? ['PHP_INI_SCAN_DIR' => getenv('PHP_INI_SCAN_DIR')] : []);
$fp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$fakeDir/router.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $fpp, null, $fenv);
register_shutdown_function(function () use ($fp) { proc_terminate($fp); proc_close($fp); });
wait_port($port);
$sent = function () use ($fakeDir): string { $s = (string)@file_get_contents("$fakeDir/log.jsonl"); @unlink("$fakeDir/log.jsonl"); return $s; };

$keep = [];
$env = ['TALIXIO_DATA_DIR' => $d, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'sovereign', 'TALIXIO_SOVEREIGN' => 'mistral',
    'TALIXIO_SOVEREIGN_URL' => "http://127.0.0.1:$port/v1", 'TALIXIO_SOVEREIGN_KEY' => 'eu-key', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_PII' => ''];
foreach ($env as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$app = App::fromEnv();
$mail = "From: Jean Dupont <jean.dupont@example.fr>\nSubject: Facture de mars\nBonjour, Jean Dupont vous envoie la facture, appelez le 06 12 34 56 78.";

// ---- 1. an email compared by meaning (the sorting's first step) on a service outside this server
$app->embeddings->embed([$mail], 'document');
$out = $sent();
check('mail privacy: the text reaches the embeddings service', str_contains($out, 'embeddings') && str_contains($out, 'Facture de mars'), $out);
check('mail privacy: the sender\'s name is not sent', !str_contains($out, 'Dupont'), $out);
check('mail privacy: nor the address or the phone number', !str_contains($out, 'jean.dupont@example.fr') && !str_contains($out, '06 12 34 56 78'), $out);
check('mail privacy: markers are sent instead', str_contains($out, 'PERSON_'), $out);
(new Classifier($app))->learn('mail', 'reply', $mail, '7', 'user');
$out = $sent();
check('mail privacy: the sorting\'s examples too', $out !== '' && !str_contains($out, 'Dupont'), $out);

// a text stored masked (a document) gives the same text, so the vectors stay comparable
$masked = $app->pii()->mask($mail);
$app->embeddings->embed([$masked], 'document');
$a = json_decode(explode("\n", $sent())[0], true)['body'] ?? '';
$app->embeddings->embed([$mail], 'document');
$b = json_decode(explode("\n", $sent())[0], true)['body'] ?? '';
check('mail privacy: a text stored masked and the same text in clear are sent alike', $a !== '' && $a === $b, "$a\n$b");

// pseudonymisation switched off: sent as written (the user's choice, as for the model)
$app->store->set('pii_on', '0'); $app->pii()->reload();
$app->embeddings->embed([$mail], 'document');
$out = $sent();
check('mail privacy: with pseudonymisation off, the text goes as it is', str_contains($out, 'Jean Dupont'), $out);
$app->store->set('pii_on', '1'); $app->pii()->reload();

// ---- 2. the sorted emails' cards are removed after their days
$s = $app->store; $now = time();
foreach ([[1, 200], [2, 100], [3, 10]] as [$uid, $age])
    $s->q("INSERT INTO mail_triage(uid, message_id, ts, sender, email, subject, snippet, label, by, created) VALUES(?, '', ?, 'X', 'x@example.fr', 'S', 'snippet', 'fyi', 'model', ?)", [$uid, $now - $age * 86400, $now]);
$r = $s->prune($now, 90);
$left = $s->q('SELECT uid FROM mail_triage ORDER BY uid')->fetchAll(PDO::FETCH_COLUMN);
check('mail privacy: cards older than 90 days are removed by default', array_map('intval', $left) === [3] && ($r['mail_triage'] ?? 0) === 2, json_encode([$left, $r]));
$s->q("INSERT INTO mail_triage(uid, message_id, ts, sender, email, subject, snippet, label, by, created) VALUES(4, '', ?, 'X', 'x@example.fr', 'S', 'snippet', 'fyi', 'model', ?)", [$now - 400 * 86400, $now]);
$s->prune($now, 90, ['mail' => 0]);
check('mail privacy: 0 keeps them', (int)$s->q('SELECT COUNT(*) FROM mail_triage WHERE uid = 4')->fetchColumn() === 1);
$s->prune($now, 90, ['mail' => 5]);
check('mail privacy: the setting\'s days are used', (int)$s->q('SELECT COUNT(*) FROM mail_triage')->fetchColumn() === 0);
check('mail privacy: a setting, 90 days by default', (Store::KEEP_DAYS['mail'] ?? null) === 90 && (Config::KEEP_DAYS_KEYS['mail'] ?? '') === 'TALIXIO_MAIL_DAYS'
    && isset(Settings::fields()['TALIXIO_MAIL_DAYS']));
putenv('TALIXIO_MAIL_DAYS=30');
check('mail privacy: read from the settings', Config::fromEnv()->keepDays['mail'] === 30);
putenv('TALIXIO_MAIL_DAYS');

foreach ($keep as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
