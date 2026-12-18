<?php
declare(strict_types=1);
// 1.201.0: « Check Talia »: what a spoken turn goes through, read without calling a model; and each turn's timing (the
// transcription alone, the first word, the whole answer) measured by the server.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, TaliaCheck};

$d = test_dir('talia-check');
$keep = [];
foreach (['TALIXIO_DATA_DIR' => $d, 'TALIXIO_PROVIDER' => 'claude-code', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_TRANSCRIBE' => 'off'] as $k => $v) { $keep[$k] = getenv($k); putenv("$k=$v"); }
$app = App::fromEnv();
$conf = $app->spaces()->save(['name' => 'Client', 'privacy' => 'confidential']);
$by = fn(array $rows) => array_column($rows, null, 'key');
$r = $by((new TaliaCheck($app))->rows(0, false));
check('talia check: every step has its row', array_keys($r) === ['version', 'transcription', 'model', 'level', 'start', 'budget', 'voice'], implode(',', array_keys($r)));
check('talia check: the version is this one', $r['version']['value'] === trim((string)file_get_contents(dirname(__DIR__, 2) . '/VERSION')));
check('talia check: transcription off is the cause, said with where to turn it on', $r['transcription']['state'] === 'bad' && str_contains($r['transcription']['hint'], 'Settings'));
check('talia check: the Max plan at the internal level may answer, its start is told', $r['level']['state'] === 'ok' && $r['start']['state'] === 'warn' && str_contains($r['model']['value'], 'Claude Code'), json_encode([$r['level'], $r['start']]));
$c = $by((new TaliaCheck($app))->rows((int)$conf['id'], true));
check('talia check: in a confidential space, the Max plan is refused, and the row says so', $c['level']['state'] === 'bad' && str_contains($c['level']['hint'], 'refused'), json_encode($c['level']));
check('talia check: « Quick answers » checks the fast model', $c['model']['label'] === 'Model for quick answers');
foreach ($keep as $k => $v) putenv($v === false ? $k : "$k=$v");

// over the web: the route, and the timing of a streamed answer
$w = test_dir('talia-check-web');
$web = web_app($w, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$web('/api/login', ['password' => 'a-long-password-123']);
$g = $web('/api/talia/check?quick=1');
check('talia check: served at /api/talia/check', $g['_code'] === 200 && count($g['rows'] ?? []) === 7 && ($by($g['rows'])['start']['value'] ?? '') === 'Test model', substr($g['_raw'], 0, 300));
$s = $web('/api/chat', ['text' => 'bonjour', 'voice' => true, 'stream' => true]);
preg_match_all('/^event: done\ndata: (.*)$/m', $s['_raw'], $m);
$done = json_decode((string)end($m[1]), true) ?: [];
check('talia check: a streamed answer carries its timing (first word, whole answer)', is_int($done['timing']['total_ms'] ?? null) && array_key_exists('first_ms', $done['timing'] ?? [])
    && ($done['timing']['first_ms'] === null || $done['timing']['first_ms'] <= $done['timing']['total_ms']), json_encode($done['timing'] ?? null));
$u = $web('/api/talia/check', null, 'b');
check('talia check: not without signing in', $u['_code'] === 401, (string)$u['_code']);
