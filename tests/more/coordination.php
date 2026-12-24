<?php
declare(strict_types=1);
// 1.248.0: the coordination bench, without a model and without spending. The assistant should lead an objective as well
// with a European or OpenAI-compatible model as with Claude: what depends on the assistant (the tools offered, how a
// tool call is read) is checked here on the same situations for every provider: Fred's free messages of 23/12, the
// wakes of an objective, and the malformed tool calls that open-weight models send.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, OpenAIProvider, Tier, Tools};

$d = test_dir('coordination');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d/app"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];

// —— 1. The same situations, the tools each provider's answer gets ——
$situations = [
    'free objective (sell online)' => "Je viens de lire ton rapport sur la commercialisation. Il faut verticaliser, il faut tout faire en ligne, la vente doit se faire en ligne. Tu as carte blanche pour essayer de trouver des solutions.",
    'free objective (lawyers)' => "On part sur les avocats. Verticaliser, des sites dédiés, des offres dédiées, du SEO, bring your own AI, activer, désactiver des choses.",
    'give it to the fleet' => "Tout ça, on devrait le donner à notre flotte d'agents. Le site, les campagnes LinkedIn, les campagnes de mailing, les recherches de prospects, le suivi du pipeline.",
    'the assistant launches alone' => "J'aimerais bien que ce soit l'assistant qui fasse tout ça, pour qu'il puisse lancer tout seul ce genre de choses.",
    'point of an objective' => "Fais le point sur l'objectif avocats.",
    'a decision' => "Pour la vente aux avocats : pas de prix sur le site pour l'instant.",
    'wake: mission ended' => "[Scheduled task \"Mission of my agent team: done\" is due now. Do it and write the message for the user.]\nThis is not a message from the user: an event of an objective you follow.\nA mission you gave my agent team from the chat has ended.",
    'wake: development objective' => "[Scheduled task \"Development objective « export »: done\" is due now.]\nThis is not a message from the user: an event of an objective you follow.\nA development objective you gave my agent team has ended.",
    'wake: Monday' => "[Scheduled task \"Your objectives: the week\" is due now.]\nThis is not a message from the user: an event of an objective you follow.\nIt is Monday: the week's point of the objectives you follow for the user.",
];
$needs = [
    'free objective (sell online)' => ['team_compose'], 'free objective (lawyers)' => ['team_compose'], 'give it to the fleet' => ['team_compose', 'team_mission_start'],
    'the assistant launches alone' => ['team_compose'], 'point of an objective' => ['goal_point'], 'a decision' => ['goal_decision'],
    'wake: mission ended' => ['team_mission_start', 'goal_point', 'goal_decision'], 'wake: development objective' => ['team_dev_objective', 'goal_point'],
    'wake: Monday' => ['goal_point', 'team_mission_start'],
];
$base = $app->tools->only('chat')->forAnswer()->offered();
$sent = fn(Tools $t) => array_column($t->schemas(), 'name');
$missing = [];
foreach (['sovereign' => 'focused', 'openai' => 'focused', 'anthropic' => 'all', 'claude-code' => 'all'] as $prov => $mode) {
    foreach ($situations as $what => $text) {
        // as in a chat: the focus reads the last three messages (Fred's four came one after the other)
        $window = in_array($what, ['give it to the fleet', 'the assistant launches alone'], true) ? $situations[$what === 'the assistant launches alone' ? 'give it to the fleet' : 'free objective (lawyers)'] . "\n" . $text : $text;
        $names = $mode === 'focused' ? $sent($base->focus($window)) : $sent($base);
        foreach ($needs[$what] as $n) if (!in_array($n, $names, true)) $missing[] = "$prov / $what: $n";
    }
}
check('coordination bench: every provider\'s answer gets the tools each situation needs (free objectives, point, decision, wakes)', $missing === [], implode('; ', $missing));
$small = count($sent($base->focus($situations['give it to the fleet'])));
check('coordination bench: the focused answer sends fewer tools than the whole list', $small < count($sent($base)), "$small of " . count($sent($base)));

// —— 2. Malformed tool calls from open-weight models ——
check('tool args: a JSON object, fenced, with a trailing comma, or already decoded, is read', OpenAIProvider::args('{"a":1}') === ['a' => 1]
    && OpenAIProvider::args("```json\n{\"a\":1}\n```") === ['a' => 1] && OpenAIProvider::args('{"a":[1,2,],}') === ['a' => [1, 2]] && OpenAIProvider::args(['a' => 1]) === ['a' => 1] && OpenAIProvider::args('') === []
    && OpenAIProvider::args('null') === [] && OpenAIProvider::args(json_encode('{"a":1}')) === ['a' => 1]); // as before 1.250.0: null, and an object encoded twice
check('tool args: what cannot be read goes back to the model as an error, the tool does not run with nothing', str_starts_with((string)OpenAIProvider::args('{name: x'), 'error: the arguments of this call are not valid JSON')
    && str_starts_with((string)OpenAIProvider::args('5'), 'error: the arguments of this call are not a JSON object'));
$known = ['list_tasks', 'goal_point'];
$tc = OpenAIProvider::textToolCalls("<tool_call>\n{\"name\": \"goal_point\", \"arguments\": {\"name\": \"avocats\"}}\n</tool_call>", $known);
check('text tool call: a <tool_call> block naming an offered tool becomes a call', count($tc) === 1 && $tc[0]['function']['name'] === 'goal_point' && json_decode($tc[0]['function']['arguments'], true) === ['name' => 'avocats'], json_encode($tc));
check('text tool call: a bare or fenced JSON call, « parameters » accepted, several blocks in order', count(OpenAIProvider::textToolCalls('{"name":"list_tasks","parameters":{}}', $known)) === 1
    && count(OpenAIProvider::textToolCalls("```json\n{\"name\":\"list_tasks\",\"arguments\":{}}\n```", $known)) === 1
    && array_map(fn($c) => $c['function']['name'], OpenAIProvider::textToolCalls('<tool_call>{"name":"list_tasks","arguments":{}}</tool_call><tool_call>{"name":"goal_point","arguments":{}}</tool_call>', $known)) === ['list_tasks', 'goal_point']);
check('text tool call: prose around it, an unknown or unoffered tool, or no name: left as text', OpenAIProvider::textToolCalls('I will call <tool_call>{"name":"list_tasks","arguments":{}}</tool_call> now', $known) === []
    && OpenAIProvider::textToolCalls('{"name":"shell_run","arguments":{"cmd":"rm -rf /"}}', $known) === [] && OpenAIProvider::textToolCalls('{"title":"x"}', $known) === []
    && OpenAIProvider::textToolCalls('Here is the JSON: {"name":"list_tasks"}', $known) === []);
check('unknown tool: the closest names are given, and tools_more', str_contains(Tools::nearest('goal_points', ['goal_point', 'goal_start', 'list_tasks']), 'Did you mean: goal_point')
    && str_contains(Tools::nearest('functions.team_compose', ['team_compose']), 'team_compose') && str_contains(Tools::nearest('zzz', ['list_tasks']), 'tools_more')
    && !str_contains(Tools::nearest('zzz', ['list_tasks']), 'Did you mean'));

// —— 3. The same through the provider, with a fake OpenAI-compatible server ——
$fake = "$d/fake"; @mkdir($fake);
file_put_contents("$fake/router.php", <<<'PHP'
<?php
$dir = __DIR__;
$req = json_decode((string)file_get_contents('php://input'), true) ?: [];
file_put_contents("$dir/log.jsonl", json_encode($req) . "\n", FILE_APPEND | LOCK_EX);
$tools = array_values(array_filter($req['messages'] ?? [], fn($m) => ($m['role'] ?? '') === 'tool'));
$msg = match (count($tools)) {
    0 => ['role' => 'assistant', 'content' => "<tool_call>\n{\"name\": \"list_tasks\", \"arguments\": {}}\n</tool_call>"],
    1 => ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'c2', 'type' => 'function', 'function' => ['name' => 'list_tasks', 'arguments' => '{bad json']]]],
    2 => ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'c3', 'type' => 'function', 'function' => ['name' => 'list_task', 'arguments' => '{}']]]],
    default => ['role' => 'assistant', 'content' => 'Nothing is scheduled.'],
};
header('Content-Type: application/json');
echo json_encode(['choices' => [['message' => $msg]], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 2]]);
PHP);
$port = free_port();
$fenv = ['PATH' => getenv('PATH')] + (getenv('PHP_INI_SCAN_DIR') !== false ? ['PHP_INI_SCAN_DIR' => getenv('PHP_INI_SCAN_DIR')] : []);
$fp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$fake/router.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $fpp, null, $fenv);
register_shutdown_function(function () use ($fp) { proc_terminate($fp); proc_close($fp); });
wait_port($port);
$p = new OpenAIProvider('k', new Tier('standard', 'glm-5', 8), "http://127.0.0.1:$port/v1");
$text = $p->complete('sys', '', [['role' => 'user', 'content' => 'What is scheduled?']], $app->tools->only('chat'), fn($u) => null);
$log = array_map(fn($l) => json_decode($l, true), array_values(array_filter(explode("\n", (string)@file_get_contents("$fake/log.jsonl")))));
$toolMsgs = array_values(array_filter(end($log)['messages'] ?? [], fn($m) => ($m['role'] ?? '') === 'tool'));
check('provider: a tool call written as text runs, and the conversation goes on with it as a real call', $text === 'Nothing is scheduled.' && count($log) === 4
    && ($toolMsgs[0]['tool_call_id'] ?? '') === 'text-1' && !str_starts_with((string)$toolMsgs[0]['content'], 'error'), json_encode($toolMsgs));
check('provider: bad arguments come back as an error to correct, an unknown name with the closest one', str_contains((string)($toolMsgs[1]['content'] ?? ''), 'not valid JSON')
    && str_contains((string)($toolMsgs[2]['content'] ?? ''), 'Did you mean: list_tasks'), json_encode($toolMsgs));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
