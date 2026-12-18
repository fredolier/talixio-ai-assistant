<?php
declare(strict_types=1);
// 1.152.0: a piece that arrives after the recording was discarded must not bring it back. The race itself (the piece
// already past its first check when the discard lands, then recreating the files) is closed in Recordings::chunk/discard
// under the file lock; this checks the sequential case stays refused and leaves nothing.
require_once __DIR__ . '/../helpers.php';
use Talixio\App;

$d = test_dir('recordings-race');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv();
$rec = $app->recordings();
$m = $rec->start('r.webm', 'audio/webm', '', false);
$rec->chunk($m['id'], 0, str_repeat('a', 2000));
$rec->discard($m['id']);
$late = null;
try { $rec->chunk($m['id'], 1, str_repeat('b', 2000)); } catch (\DomainException $e) { $late = $e->getMessage(); }
check('recordings: a piece after the discard is refused as gone', $late !== null, (string)$late);
check('recordings: and nothing is kept', $rec->pending() === [] && !glob($d . '/**/' . $m['id'] . '.*'), json_encode($rec->pending()));
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
