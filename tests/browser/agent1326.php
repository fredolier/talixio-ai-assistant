<?php
declare(strict_types=1);
// The agents' side of agent1326.mjs: what a session reports, through the same code as its hook (AgentHub::event), with the assistant's
// reading written here in place of a model's. Run: php agent1326.php <what> [json], with the data folder of the suite's server.
require __DIR__ . '/../../src/autoload.php';
use Talixio\{App, Pilot};

$app = App::fromEnv(); $app->cfg->notify = []; $hub = $app->agentHub(); $x = json_decode($argv[2] ?? '{}', true);
$at = fn(string $name, array $more) => $hub->event(['session_id' => $x['id'], 'cwd' => $x['cwd'], 'agent' => $x['agent'] ?? 'fleet', 'hook_event_name' => $name] + $more, $x['machine'] ?? 'server');
echo json_encode(match ($argv[1]) {
    'work' => $at('UserPromptSubmit', ['prompt' => $x['say']]),
    'turn' => (function () use ($at, $app, $x) {
        $app->store->q('UPDATE agent_commands SET delivered = ? WHERE session = ? AND delivered IS NULL', [time(), ($x['agent'] ?? 'fleet') . ':' . $x['id']]); // it read what was sent before it works again
        $at('UserPromptSubmit', ['prompt' => $x['prompt'] ?? 'Go']);
        $r = $at('Stop', ['last_assistant_message' => $x['say'], 'question' => $x['question'] ?? '']);
        Pilot::$model = fn() => json_encode($x['read'] + ['kind' => 'answer', 'answer' => 'Oui.', 'level' => 'L4', 'confidence' => 0.4, 'summary' => 'La page est prête.', 'rationale' => 'x'], JSON_UNESCAPED_UNICODE);
        $n = (int)$app->store->get('test.ticks', '0') + 1; $app->store->set('test.ticks', (string)$n);
        $app->pilot()->boardTick(time() + 100 * $n); // it reads the board at most every so often
        return $r;
    })(),
    'queued' => $app->store->q('SELECT kind, text FROM agent_commands WHERE session = ? ORDER BY id', [$x['id']])->fetchAll(),
    'next' => $hub->next($x['machine']),
    'stop' => $hub->stop($x['id']),
}, JSON_UNESCAPED_UNICODE);
