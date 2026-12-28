<?php
declare(strict_types=1);
// 1.241.0, the second pass on speed: the agents' board answers « nothing changed » in a line, the masking counts and passes read an
// index, the search by meaning compares vectors four times smaller, and the server measures itself.
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, Config, Embeddings, SpeedCheck, Store, Worker};

$d = test_dir('speed-check');
$keep = [];
foreach (['TALIXIO_DATA_DIR' => $d, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_WEB_PASSWORD' => 'a-long-password-123'] as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$app = new App(Config::fromEnv()); $st = $app->store;
$plan = fn(string $sql) => implode("\n", array_column($st->db->query('EXPLAIN QUERY PLAN ' . $sql)->fetchAll(), 'detail'));

// ---------- the board ----------
$hub = $app->agentHub();
$hub->event(['session_id' => 's1', 'hook_event_name' => 'SessionStart', 'cwd' => '/w/site'], 'pc', 'claude-code');
$b = $hub->board();
check('board: whole for a page that knows nothing', count($b['sessions']) === 1 && $b['rev'] > 0 && !isset($b['same']), json_encode($b));
check('board: one line for a page already up to date', $hub->board($b['rev']) === ['rev' => $b['rev'], 'same' => true]);
$hub->event(['session_id' => 's1', 'hook_event_name' => 'Stop', 'cwd' => '/w/site', 'last_assistant_message' => 'Done.'], 'pc', 'claude-code');
$n = $hub->board($b['rev']);
check('board: whole again once something changed', $n['rev'] > $b['rev'] && ($n['sessions'][0]['last_message'] ?? '') === 'Done.', json_encode($n));
$st->q("INSERT INTO agent_commands(session, ts, kind, text, by) VALUES(?, 1, 'reply', 'a', 'you'), (?, 1, 'reply', 'b', 'you'), ('other', 1, 'reply', 'c', 'you')", [$n['sessions'][0]['id'], $n['sessions'][0]['id']]);
check('board: the answers not yet read are counted per session', $hub->board()['sessions'][0]['pending'] === 2);

// ---------- masking ----------
foreach ([['ready', 'text one', 0], ['ready', 'text two', 1], ['ready', 'text three', 2], ['ready', '', 0], ['failed', 'no', 0]] as $i => [$s, $t, $p])
    $st->q('INSERT INTO files(name, path, mime, kind, size, status, text, created, pii) VALUES(?, ?, ?, ?, 1, ?, ?, 1, ?)', ["f$i", "p$i", 'text/plain', 'text', $s, $t, $p]);
$files = $app->fileRepository();
check('masking: the texts and those left are counted right', $files->maskProgress(0) === [3, 2] && $files->maskProgress(1) === [3, 2], json_encode($files->maskProgress(0)));
check('masking: the texts to do, in order', array_column($files->toMask(0, 10), 'text') === ['text one', 'text three'] && array_column($files->toMask(0, 1), 'text') === ['text one'] && array_column($files->toDetect(5), 'text') === ['text two']);
$has = Talixio\FileRepository::HAS_TEXT;
$p = $plan("SELECT COUNT(*), SUM(pii IN (0, 2)) FROM files INDEXED BY files_masking WHERE $has");
check('masking: counted from its index (SQLite then opens no document: 11 reads for 2,000 of them)', str_contains($p, 'INDEX files_masking'), $p);
foreach (['messages', 'tool_log', 'summaries'] as $t) { $p = $plan("SELECT * FROM $t WHERE pii IN (0, 2) ORDER BY id LIMIT 40"); check("masking: $t to do found from an index", str_contains($p, "{$t}_masking"), $p); }

// ---------- vectors ----------
$app->embeddings->fake = fn(array $t, string $type) => array_map(fn($x) => array_map(fn($i) => sin($i * (crc32($x) % 97 + 1)), range(1, 64)), $t);
for ($i = 1; $i <= 30; $i++) $st->addMessage('user', 'web', "message number $i");
$r = $app->recall(); $r->embedPending();
$count = fn(string $t) => (int)$st->q("SELECT COUNT(*) FROM $t")->fetchColumn();
check('vectors: each has its small copy, one byte per number', $count('embeddings') >= 30 && $count('embeddings_small') === $count('embeddings') && (int)$st->q('SELECT MAX(LENGTH(CAST(vec AS BLOB))) FROM embeddings_small')->fetchColumn() === 64);
$a = $st->q('SELECT vec FROM embeddings LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
$cos = function (string $x, string $y): float { $x = array_values(unpack('c*', $x)); $y = array_values(unpack('c*', $y)); $s = $p = $q = 0; foreach ($x as $i => $v) { $s += $v * $y[$i]; $p += $v * $v; $q += $y[$i] ** 2; } return $s / sqrt($p * $q); };
check('vectors: the small ones say the same likeness', abs($cos(Embeddings::small($a[0]), Embeddings::small($a[1])) - Embeddings::dot($a[0], $a[1])) < 0.01);
check('vectors: an empty or zero vector is not an error', Embeddings::small('') === '' && Embeddings::small(pack('g*', 0, 0)) === "\0\0");
$id = (int)$st->q('SELECT doc_id FROM embeddings LIMIT 1')->fetchColumn();
$st->q('DELETE FROM embeddings WHERE doc_id = ?', [$id]);
check('vectors: a copy goes with its vector', $count('embeddings_small') === $count('embeddings'));
$old = $st->q('SELECT doc_id, model FROM embeddings LIMIT 1')->fetch();
$st->q('INSERT OR REPLACE INTO embeddings(doc_id, model, vec) VALUES(?, ?, ?)', [$old['doc_id'], $old['model'], $a[1]]); // as an older version writes it
check('vectors: a vector replaced by an older version leaves no stale copy', $count('embeddings_small') === $count('embeddings') - 1);
$st->db->exec('DELETE FROM embeddings_small WHERE doc_id % 2 = 0');
$missing = $count('embeddings') - $count('embeddings_small');
check('vectors: the search works while copies are missing', count($r->similarities($a[1])) > 0);
check('vectors: the missing ones are made, once', $r->shrinkPending() === $missing && $count('embeddings_small') === $count('embeddings') && $r->shrinkPending() === 0);
if (Talixio\Recall::vec($st->path)) { // run with -d sqlite3.extension_dir=<folder of vec0.so>
    $small = $r->similarities($a[1]); $st->db->exec('DELETE FROM embeddings_small WHERE doc_id = ' . (int)$old['doc_id']); $full = $r->similarities($a[1]); $r->shrinkPending();
    check('vectors: sqlite-vec ranks them the same', array_key_first($small) === array_key_first($full) && abs(reset($small) - reset($full)) < 0.01, json_encode([array_slice($small, 0, 3, true), array_slice($full, 0, 3, true)]));
}

// ---------- the server measures itself ----------
$sc = new SpeedCheck($app);
check('speed check: nothing before the first measure', $sc->last() === null);
SpeedCheck::took($st, 'answers', null); foreach ([1.0, 9.0, 2.0] as $s) SpeedCheck::took($st, 'answers', $s);
$x = $sc->run(); $by = array_column($x['rows'], null, 'key');
check('speed check: the machine, the searches, the pages and the answers', !array_diff(['disk', 'processor', 'answer', 'words', 'vectors', 'folders', 'today', 'agents'], array_keys($by)) && !isset($by['model'], $by['masking']), implode(',', array_keys($by)));
check('speed check: the middle answer, not the longest', (int)$by['answer']['ms'] === 2000 && $x['answers'] === 3 && $by['answer']['state'] === 'ok');
check('speed check: nothing left in the data folder', glob("$d/.speed-*") === []);
$runs = json_decode($st->get('speed.runs'), true); $runs[0]['version'] = '1.0.0'; $runs[0]['ms']['folders'] = 5000; $st->set('speed.runs', json_encode($runs));
$x = $sc->run();
check('speed check: beside the version before', $x['before']['version'] === '1.0.0' && array_column($x['rows'], null, 'key')['folders']['before'] === 5000, json_encode($x['before']));
check('speed check: nothing said of a sentence or a wait that never was', !array_intersect(['heard', 'queue'], array_column($x['rows'], 'key')));
foreach ([0.4, 6.0, 0.5] as $s) { SpeedCheck::took($st, 'heard', $s); SpeedCheck::took($st, 'queue', $s); }
$by = array_column($sc->run()['rows'], null, 'key');
check('speed check: understanding, the middle one; the wait behind other work, the longest', (int)$by['heard']['ms'] === 500 && (int)$by['queue']['ms'] === 6000 && $by['queue']['state'] !== 'ok');
for ($i = 0; $i < 60; $i++) SpeedCheck::took($st, 'answers', 1.0);
check('speed check: a short history only', count(json_decode($st->get('speed.answers'), true)) === 50);
check('speed check: by itself once per version', $sc->due() && !$sc->due());
$call = web_app($d, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
check('speed check: signed in only', $call('/api/speed')['_code'] === 401);
$call('/api/login', ['password' => 'a-long-password-123']);
check('speed check: read and measured from the page', ($call('/api/speed')['speed']['version'] ?? '') !== '' && count($call('/api/speed', [])['speed']['rows']) >= 7);
$rev = $hub->board()['rev'];
check('board: the route takes the revision', ($call("/api/agents?rev=$rev")['same'] ?? false) === true && isset($call('/api/agents')['sessions']));
foreach ($keep as $k => $v) putenv($v === false ? $k : "$k=$v");

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
