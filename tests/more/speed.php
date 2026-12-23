<?php
declare(strict_types=1);
// 1.237.0: what was slow on an old machine with a hard disk stays fast: the frequent queries never open the big rows, the
// answer is said while it is written, a conversation opens on its last messages, the scripts are kept by the browser.
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, AppScript, ClaudeCodeProvider, Config, Tier, Web};

$d = test_dir('speed');
$keep = [];
foreach (['TALIXIO_DATA_DIR' => $d, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none'] as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$app = new App(Config::fromEnv());
$st = $app->store;

// ---------- the queries that run at every message, every page or every few seconds ----------
/** The tables a run of $fn read outside a covering index: the plan of each query it made. */
$plans = function (callable $fn) use ($app): string {
    $seen = [];
    $real = $app->store->db;
    $spy = new class('sqlite:' . $app->store->path, $seen) extends PDO {
        public function __construct(string $dsn, public array &$seen) { parent::__construct($dsn, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
        public function prepare(string $q, array $o = []): PDOStatement|false { $this->seen[] = $q; return parent::prepare($q, $o); }
    };
    $app->store->db = $spy;
    try { $fn(); } finally { $app->store->db = $real; }
    $out = [];
    foreach ($seen as $q) if (preg_match('/^\s*SELECT/i', $q)) foreach ($real->query('EXPLAIN QUERY PLAN ' . preg_replace('/\?/', '1', $q))->fetchAll() as $r) $out[] = $r['detail'];
    return implode("\n", $out);
};
$opens = fn(string $plan, string $table) => (bool)preg_match("/^(SCAN|SEARCH) $table\\b(?!.*COVERING INDEX)/m", $plan);
$p = $plans(fn() => $app->library()->tree());
check('speed: the folders are counted from an index, no file is opened', !$opens($p, 'files') && str_contains($p, 'files_list'), $p);
$p = $plans(fn() => $app->spaces()->all());
check('speed: unread answers and last activity from indexes', !$opens($p, 'messages') && str_contains($p, 'messages_answers') && str_contains($p, 'messages_space_ts'), $p);
$p = $plans(fn() => $app->budget()->status());
check('speed: the money spent from an index', !$opens($p, 'usage') && str_contains($p, 'usage_ts_cost'), $p);
$st->addMessage('user', 'web', 'the boiler of the house was serviced');
$app->embeddings->fake = fn(array $t, string $type) => array_map(fn() => [1.0, 0.0], $t);
$p = $plans(fn() => $app->recall()->search('boiler', 8, PHP_INT_MAX, null, null, 0));
check('speed: a memory search sorts every match from an index, then opens the best only', str_contains($p, 'docs_meta') && !preg_match('/^SCAN docs\b/m', $p), $p);
check('speed: and still finds it', ($app->recall()->search('boiler', 8, PHP_INT_MAX, null, null, 0)[0]['text'] ?? '') === 'the boiler of the house was serviced');
check('speed: what is missing is indexed by meaning once', $app->recall()->embedPending() === 1 && $app->recall()->embedPending() === 0);
$p = $plans(fn() => $app->recall()->embedPending());
check('speed: looking for what is missing opens no text and no vector', !preg_match('/^SCAN d\b(?!.*COVERING)/m', $p) && str_contains($p, 'embeddings_model'), $p);
// a big database after an update: the indexes are not there yet, everything works, then they are built beside
foreach (['docs_meta', 'embeddings_model', 'files_list', 'usage_ts_cost'] as $i) $st->db->exec("DROP INDEX $i");
$st->db->exec('CREATE INDEX usage_ts ON usage(ts); PRAGMA user_version = 1; CREATE TABLE padding(x)');
$st->db->exec('INSERT INTO padding VALUES (zeroblob(' . (40 << 20) . '))');
$s2 = new Talixio\Store($st->path);
check('speed: the start of a big database does not build them', $s2->missingIndexes() === ['usage_ts_cost', 'files_list', 'embeddings_model', 'docs_meta'], json_encode($s2->missingIndexes()));
check('speed: until they are there, the memory search and its indexing work', ($app->recall()->search('boiler', 8, PHP_INT_MAX, null, null, 0)[0]['text'] ?? '') === 'the boiler of the house was serviced'
    && count($app->recall()->similarities($app->embeddings->embed(['x'], 'query')[0], ' AND d.kind = ?', ['message'])) === 1 && $app->recall()->embedPending() === 0 && $app->library()->tree() !== []);
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/bin/talixio') . ' database-indexes 2>&1', $said, $code);
$idx = array_column($st->q("SELECT name FROM sqlite_master WHERE type = 'index'")->fetchAll(), 'name');
check('speed: then the command the worker starts builds them, and drops the one they replace', $code === 0 && $s2->missingIndexes() === [] && !in_array('usage_ts', $idx, true), implode("\n", $said));
check('speed: an open connection uses them at once', str_contains($plans(fn() => $app->recall()->search('boiler', 8, PHP_INT_MAX, null, null, 0)), 'docs_meta') && $s2->buildIndexes() === 0);
$app->embeddings->fake = null;
check('speed: a write does not wait for the disk each time (WAL, synchronous NORMAL)', (int)$st->db->query('PRAGMA synchronous')->fetchColumn() === 1 && $st->db->query('PRAGMA journal_mode')->fetchColumn() === 'wal');

$st->addJob('A search', str_repeat('long ', 50), 'standard', 1.0);
$brief = $st->jobs(5, brief: true)[0]; $full = $st->jobs(5)[0];
check('speed: the short list of missions leaves the instructions and the report out, nothing else', array_diff(array_keys($full), array_keys($brief)) !== [] && array_values(array_diff(array_keys($full), array_keys($brief))) === ['instructions', 'result', 'trust'] && $brief['title'] === 'A search', implode(',', array_keys($brief)));

// ---------- Claude Code: the text as it is written ----------
$fake = "$d/claude";
$say = fn(array $e) => 'echo ' . escapeshellarg((string)json_encode($e)) . "\n";
$delta = fn(string $t) => $say(['type' => 'stream_event', 'event' => ['type' => 'content_block_delta', 'delta' => ['type' => 'text_delta', 'text' => $t]]]);
$whole = fn(array $b) => $say(['type' => 'assistant', 'message' => ['content' => [$b]]]);
$end = $say(['type' => 'result', 'is_error' => false, 'result' => 'It is done.', 'usage' => []]);
$run = function (string $script) use ($fake, $app): array {
    file_put_contents($fake, "#!/bin/sh\nprintf '%s\\n' \"$@\" > '$fake.args'\ncat > /dev/null\n$script"); chmod($fake, 0755);
    $ev = []; $t0 = microtime(true);
    $out = (new ClaudeCodeProvider($fake, new Tier('standard', '', 5), false, 'talixio'))->complete('s', '', [['role' => 'user', 'content' => 'hi']], $app->tools->only('none'), fn($u) => null,
        function (array $e) use (&$ev, $t0) { $ev[] = [$e['type'], $e['text'] ?? $e['name'], microtime(true) - $t0]; });
    return [$out, $ev];
};
[$out, $ev] = $run($delta('Let me ') . $delta('look.') . $whole(['type' => 'text', 'text' => 'Let me look.']) . $whole(['type' => 'tool_use', 'name' => 'mcp__talixio__list_tasks', 'input' => []])
    . $delta('It is ') . "sleep 1\n" . $delta('done.') . $whole(['type' => 'text', 'text' => 'It is done.']) . $end);
check('claude-code: each piece as it comes, never said twice', array_column($ev, 1) === ['Let me ', 'look.', 'list_tasks', 'It is ', 'done.'] && $out === 'It is done.', json_encode($ev));
check('claude-code: the first words do not wait for the last', count($ev) === 5 && $ev[4][2] - $ev[3][2] > 0.8, json_encode($ev));
check('claude-code: the pieces are asked for', str_contains((string)file_get_contents("$fake.args"), '--include-partial-messages'));
[, $ev] = $run($whole(['type' => 'text', 'text' => 'It is done.']) . $end);
check('claude-code: a text that came whole is said once', array_column($ev, 1) === ['It is done.'], json_encode($ev));

// ---------- the search by meaning while Ollama loads its model ----------
$port = free_port(); $log = "$d/ollama.log";
file_put_contents("$d/ollama.php", '<?php file_put_contents(' . var_export($log, true) . ', file_get_contents("php://input") . "\n", FILE_APPEND); if (!is_file(' . var_export("$d/loaded", true) . ')) sleep(9); header("Content-Type: application/json"); echo json_encode(["embeddings" => [[1, 0]]]);');
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$d/ollama.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp, null, ['PHP_CLI_SERVER_WORKERS' => '4', 'PATH' => getenv('PATH')]);
register_shutdown_function(function () use ($srv) { proc_terminate($srv); proc_close($srv); });
wait_port($port);
foreach (['TALIXIO_EMBEDDINGS' => 'ollama', 'TALIXIO_OLLAMA_URL' => "http://127.0.0.1:$port"] as $k => $v) { $keep[$k] ??= getenv($k); putenv("$k=$v"); }
$a2 = new App(Config::fromEnv());
$t = microtime(true); $found = $a2->recall()->autoRecall('boiler', PHP_INT_MAX, 0.5); $took = microtime(true) - $t;
check('speed: an answer does not wait for the model to load: the words alone after 4 s', str_contains($found, 'boiler') && $took > 3 && $took < 7, round($took, 1) . " s: $found");
for ($i = 0; $i < 60 && substr_count((string)@file_get_contents($log), "\n") < 2; $i++) usleep(100_000);
check('speed: and the model is loaded in the background for the next one', str_contains((string)file_get_contents($log), 'keep_alive') && substr_count((string)file_get_contents($log), "\n") === 2, (string)file_get_contents($log));
$a2->recall()->warm(); usleep(700_000);
check('speed: once, not at every opening', substr_count((string)file_get_contents($log), "\n") === 2);
foreach ($keep as $k => $v) putenv($v === false ? $k : "$k=$v");

// ---------- the page ----------
$v = Web::assetVersion();
check('speed: the scripts of the version served are kept by the browser', AppScript::cacheControl("/v/$v/app.js") === 'public, max-age=31536000, immutable');
check('speed: those of another version, or without one, are asked again', AppScript::cacheControl('/v/0123456789ab/app.js') === 'no-cache' && AppScript::cacheControl('/app.js') === 'no-cache');
$w = test_dir('speed-web');
$call = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$call('/api/login', ['password' => 'a-long-password-123']);
for ($i = 1; $i <= 5; $i++) (new Talixio\Store("$w/talixio.db"))->addMessage('user', 'web', "message $i");
$r = $call('/api/messages?space=0&limit=2');
check('speed: a conversation opens on its last messages, and says there are earlier ones', array_column($r['messages'], 'content') === ['message 4', 'message 5'] && $r['first_id'] < $r['messages'][0]['id'], json_encode($r));
check('speed: without a limit, as before', count($call('/api/messages?space=0')['messages']) === 5);
$r = $call("/v/$v/app.js");
check('speed: the header is on the script itself', str_contains($r['_headers']['cache-control'] ?? '', 'immutable') && $r['_code'] === 200, json_encode($r['_headers'] ?? null));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
