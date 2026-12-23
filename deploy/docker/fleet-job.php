<?php
declare(strict_types=1);
// A long action of the agent, run on its own: update | rollback | pull-model | transfer | service | clean. Progress in <state>/job.json.
require __DIR__ . '/../../src/autoload.php';

$state = getenv('TALIXIO_STATE_DIR') ?: '/state';
[, $kind, $arg] = $argv + [1 => '', 2 => ''];
$fleet = new Talixio\Fleet($state);
$log = [];
$service = $kind === 'service' ? (string)((json_decode((string)$arg, true) ?: [])['id'] ?? '') : '';
$shown = '';
// a message with values comes as its sentence and the values ("Downloading {file}: …"): the page translates the sentence
$progress = function (string $phase, string $sentence, array $vars = []) use ($state, $kind, $service, &$log, &$shown): void {
    $message = strtr($sentence, array_combine(array_map(fn($k) => '{' . $k . '}', array_keys($vars)), array_map('strval', $vars)));
    if ($vars && $sentence === $shown) array_pop($log); // the same step going on: its line is replaced
    $shown = $sentence;
    $log[] = date('H:i:s') . ' ' . $message;
    $job = ['kind' => $kind, 'state' => in_array($phase, ['done', 'failed'], true) ? $phase : 'running', 'phase' => $phase, 'message' => $message, 'sentence' => $sentence, 'vars' => (object)$vars, 'service' => $service,
        'log' => array_slice($log, -40), 'updated' => time(), 'pid' => getmypid(), 'host' => gethostname()]; // pid, host: the agent can tell when it died
    file_put_contents("$state/job.json.tmp", json_encode($job, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    rename("$state/job.json.tmp", "$state/job.json");
};
// the agent's start wrote job.json: add this process, so a job cut short (agent replaced) is seen as such
$started = json_decode((string)@file_get_contents("$state/job.json"), true) ?: [];
file_put_contents("$state/job.json.tmp", json_encode(['pid' => getmypid(), 'host' => gethostname(), 'updated' => time()] + $started, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
rename("$state/job.json.tmp", "$state/job.json");
try {
    match ($kind) {
        'update' => $fleet->update($arg !== '' ? $arg : 'main', $progress),
        'rollback' => (function () use ($fleet, $state, $progress) {
            try { (new Talixio\FleetNight($fleet, $state))->undone(); } catch (Throwable $e) { error_log('night: ' . $e->getMessage()); } // the night's update leaves this version alone
            $fleet->rollback($progress);
        })(),
        'clean' => $fleet->clean($progress),
        'pull-model' => $progress('done', $fleet->pullModel($arg !== '' ? $arg : null)),
        'service' => (new Talixio\FleetServices($fleet))->set(json_decode($arg, true) ?: [], $progress),
        'transfer' => (function () use ($fleet, $arg, $progress) { // arg: JSON {id, name, source, code, final}
            $a = json_decode($arg, true) ?: [];
            $fleet->transferIn((string)($a['id'] ?? ''), (string)($a['name'] ?? ''), (string)($a['source'] ?? ''), (string)($a['code'] ?? ''), !empty($a['final']), $progress);
        })(),
    };
} catch (Throwable $e) {
    $e instanceof Talixio\FleetError ? $progress('failed', $e->sentence, $e->vars) : $progress('failed', $e->getMessage());
    exit(1);
}
