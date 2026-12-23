<?php
declare(strict_types=1);
// 1.68.1: the assessor's batch C, hygiene: the working notes, retired code removed, test fakes out of src, skips counted.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Knowledge, Pilot};

$root = dirname(__DIR__, 2);
$d = test_dir('assess-c');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');

// ---- C1: CLAUDE.md states the invariants and stays short; the Pilotage detail lives in its design note
$cm = (string)file_get_contents("$root/CLAUDE.md");
$inv = preg_match('/^## Invariants[^\n]*\n(.*?)(?=^## |\z)/ms', $cm, $m) ? $m[1] : '';
check('assess C1: CLAUDE.md has an Invariants section with the six rules', $inv !== '' && str_contains($inv, 'Http') && str_contains($inv, 'type') && str_contains($inv, 'ShieldedProvider')
    && str_contains($inv, 'read') && str_contains($inv, 'attack') && str_contains($inv, '.claude/settings'), $inv);
check('assess C1: CLAUDE.md is under 90 lines, without the Pilotage detail', substr_count($cm, "\n") < 90 && !str_contains($cm, 'Roles API'), (string)substr_count($cm, "\n"));
check('assess C1: the Pilotage detail is in docs/design/pilotage.md', str_contains((string)file_get_contents("$root/docs/design/pilotage.md"), 'Roles API'));

// ---- C2: the retired relay's code is gone
check('assess C2: no tombstone for the cloud orchestrator\'s routes', !str_contains((string)file_get_contents("$root/src/Web/Web.php"), 'conductorRetired'));
check('assess C2: no relay import, no status-file cleanup, no learnAnswer', !method_exists(Knowledge::class, 'retireRelay') && !method_exists(Pilot::class, 'learnAnswer')
    && !str_contains((string)file_get_contents("$root/src/Coding/Pilot.php"), 'pilot-status.md'));
@mkdir("$d/w", 0777, true);
$web = web_app("$d/w", ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$r = $web('/api/conductor/inbox', ['type' => 'report', 'text' => 'hi'], 'anon', '', ['Authorization: Bearer old-secret']);
check('assess C2: an old orchestrator\'s call is an unknown, unsigned request now', $r['_code'] === 401 || $r['_code'] === 403 || $r['_code'] === 404, $r['_code'] . ' ' . mb_substr((string)$r['_raw'], 0, 120));

// ---- C3: no compiled Python in the repository, test fakes out of src
$tracked = (string)shell_exec('git -C ' . escapeshellarg($root) . ' ls-files 2>/dev/null');
check('assess C3: no .pyc file is tracked, and __pycache__/ is ignored', $tracked !== '' && !preg_match('/\.pyc$/m', $tracked) && preg_match('#^__pycache__/$#m', (string)@file_get_contents("$root/.gitignore")) === 1);
check('assess C3: FakeClaudeCli lives in tests/fakes, not in src', !in_array('FakeClaudeCli.php', array_map('basename', src_files()), true) && is_file("$root/tests/fakes/FakeClaudeCli.php") && class_exists(\Talixio\FakeClaudeCli::class));

// ---- C4: a check that needs node says when it is skipped, and the skip is counted
$raw = [];
foreach (array_merge([__DIR__ . '/../run.php'], glob(__DIR__ . '/*.php')) as $f) if (str_contains((string)file_get_contents($f), "shell_exec('command" . " -v node')")) $raw[] = basename($f);
check('assess C4: no test guards on node by hand (it skipped without a word)', $raw === [], implode(', ', $raw));
$was = getenv('PATH'); putenv('PATH=' . $d); $n0 = $GLOBALS['skips'] ?? 0;
ob_start(); $has = function_exists('need') ? need('node', 'assess C4 probe') : true; $said = ob_get_clean();
putenv("PATH=$was");
check('assess C4: without node, need() says SKIP and counts it', $has === false && str_contains($said, 'SKIP') && str_contains($said, 'assess C4 probe') && ($GLOBALS['skips'] ?? 0) === $n0 + 1, $said);
if (function_exists('need')) $GLOBALS['skips']--; // the probe is not a real skip

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
