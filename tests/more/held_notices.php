<?php
declare(strict_types=1);
// 1.289.0: what needs the person rings at once; the news of the agents come grouped; at night, only security and reminders ring.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Notifier, Settings};

$d = test_dir('held-notices');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_NOTIFY_NIGHT', 'TALIXIO_NOTIFY_GROUP'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off'); putenv('TALIXIO_NOTIFY_NIGHT'); putenv('TALIXIO_NOTIFY_GROUP');
$app = App::fromEnv(); $c = $app->cfg; $held = $app->heldNotices();
check('held: silent from 23 to 8 and grouped by the hour, unless set', $c->notifyNight === '23-8' && $c->notifyGroup === 60);
$c->notify = ['ntfy']; $c->notifyRoutes = array_fill_keys(array_keys(Notifier::TYPES), ['ntfy']);
// a small ntfy: each message as one JSON line
file_put_contents("$d/ntfy.php", '<?php file_put_contents(__DIR__ . "/rung", json_encode(file_get_contents("php://input")) . "\n", FILE_APPEND); echo "{}";');
$port = free_port(); $c->ntfyUrl = "http://127.0.0.1:$port/t"; $null = fn(string $m) => ['file', '/dev/null', $m];
$ntfy = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$d/ntfy.php"], [$null('r'), $null('w'), $null('w')], $pipes); wait_port($port);
$rung = fn(): array => is_file("$d/rung") ? file("$d/rung", FILE_IGNORE_NEW_LINES) : [];
$last = fn(): string => (string)json_decode((string)(array_slice($rung(), -1)[0] ?? '""'));
$at = fn(int $h) => mktime($h, 30, 0, 12, 20, 2026);
$waiting = fn() => (int)$app->store->q('SELECT COUNT(*) FROM notices_held')->fetchColumn();
$say = fn(string $type, string $title, string $level = 'internal') => $app->notifier()->notify($title, "text of $title", 0, $level, type: $type)['ntfy'];

// ---- the night
check('held: 23 to 8 crosses midnight', $held->night($at(23)) && $held->night($at(3)) && $held->night($at(7)) && !$held->night($at(8)) && !$held->night($at(22)));
$c->notifyNight = '1-6';
check('held: hours of one day', $held->night($at(1)) && $held->night($at(5)) && !$held->night($at(6)) && !$held->night($at(0)));
$c->notifyNight = 'off'; check('held: off is never silent', !$held->night($at(3)));
$c->notifyNight = '23-8';
$app->store->set('worker_seen', (string)$at(3));
check('held: at night a decision waits, security and a reminder ring', $held->holds('approval', $at(3)) && $held->holds('agent', $at(3)) && $held->holds('system', $at(3))
    && !$held->holds('security', $at(3)) && !$held->holds('reminder', $at(3)) && !$held->holds('test', $at(3)));
$app->store->set('worker_seen', (string)$at(6));
check('held: what the person can only stop before the morning rings at once', !$held->holds('agent', $at(6), $at(7)) && !$held->holds('agent', $at(6), $at(8)) && $held->holds('agent', $at(6), $at(10)));
$app->store->set('worker_seen', (string)$at(12));
check('held: by day only the news wait', $held->holds('news', $at(12)) && !$held->holds('approval', $at(12)) && !$held->holds('agent', $at(12)));
check('held: nothing waits when the worker is off', !$held->holds('news', $at(14)) && !$held->holds('agent', $at(27)));
$c->notifyGroup = 0; check('held: 0 minutes, each at once', !$held->holds('news', $at(12))); $c->notifyGroup = 60;

// ---- grouping
$c->notifyNight = 'off'; $app->store->set('worker_seen', (string)time());
check('held: a question rings at once', $say('agent', 'Which one?') === 'sent' && count($rung()) === 1 && $waiting() === 0);
check('held: the news wait, the bell has them', $say('news', 'Export done') === 'held' && $say('news', 'Import done') === 'held' && count($rung()) === 1 && $app->notifier()->inbox(1)[0]['title'] === 'Import done');
check('held: not before the hour', $held->send(time() + 59 * 60) === 0 && count($rung()) === 1 && $waiting() === 2);
check('held: then one message for both, once', $held->send(time() + 3600) === 1 && count($rung()) === 2 && $waiting() === 0 && $held->send(time() + 7200) === 0
    && str_contains($last(), "- Export done\n- Import done"), $last());
$say('news', 'Alone'); $held->send(time() + 3600);
check('held: one alone comes whole', str_contains($last(), 'text of Alone'), $last());
$n = count($rung()); $say('news', 'Seen in the app'); $app->notifier()->markRead();
check('held: what was read in the app does not ring', $held->send(time() + 3600) === 0 && count($rung()) === $n && $waiting() === 0);
$say('news', 'Of the client Durand', 'confidential'); $say('news', 'Other'); $held->send(time() + 3600);
check('held: a confidential one still says nothing', !str_contains($last(), 'Durand') && str_contains($last(), '- Other'), $last());
for ($i = 1; $i <= 11; $i++) $say('news', "Point $i");
$held->send(time() + 3600);
check('held: a long list is cut and says so', str_contains($last(), 'Point 8') && !str_contains($last(), 'Point 9') && str_contains($last(), '- and 3 more'), $last());

// ---- the morning: what waits for the person comes first
$c->notifyNight = date('G') . '-' . ((int)date('G') + 2) % 24;
check('held: … through notify', $app->notifier()->notify('A post goes out', 'x', type: 'agent', before: time() + 1800)['ntfy'] === 'sent');
$say('news', 'Finished at night'); check('held: a decision asked at night waits', $say('approval', 'May I?') === 'held');
$n = count($rung());
check('held: nothing leaves during the night', $held->send(time()) === 0 && count($rung()) === $n);
$held->send(time() + 3 * 3600);
check('held: in the morning the decision is first', count($rung()) === $n + 1 && str_contains($last(), "- May I?\n- Finished at night"), $last());
$c->notifyNight = 'off';

// ---- channels and settings
$c->notifyRoutes = ['agent' => ['ntfy']];
check('held: a table set before 1.289.0 keeps the news where « agent » went', $app->notifier()->routes()['news'] === ['ntfy']);
$c->notifyRoutes = ['agent' => ['ntfy'], 'news' => []];
check('held: the news may go nowhere', $app->notifier()->routes()['news'] === []);
$sd = "$d/settings"; @mkdir($sd);
$err = fn(string $v) => Settings::save($sd, ['TALIXIO_NOTIFY_NIGHT' => $v]);
check('held: hours that cannot be read are refused', str_contains(json_encode($err('22h30')), 'two hours') && str_contains(json_encode($err('25-8')), 'two hours') && !str_contains(json_encode($err('22 - 7')), 'two hours') && !str_contains(json_encode($err('off')), 'two hours'));

proc_terminate($ntfy); proc_close($ntfy);
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
