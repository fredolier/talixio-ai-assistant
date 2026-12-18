<?php
declare(strict_types=1);
// 1.213.0 (PRD J7-2): an A/B trial of a role's instructions, from an accepted proposal of the notebook or from the person,
// given to the team as a mission (variant labels set by the parent, audit_tree's figures per variant); asked first.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, TeamTools, Tools};

$d = test_dir('team-ab');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];

check('team ab: the trial is an act the user approves', in_array('team_ab_trial', Tools::EFFECTS, true) && $app->tools->needsApproval('team_ab_trial'));
$notebook = [
    ['id' => 3, 'target' => 'role:publish/publisher', 'proposal' => 'Read site-stats before writing, and open with the most read subject.', 'state' => 'accepted'],
    ['id' => 4, 'target' => 'role:publish/publisher', 'proposal' => 'Post three times a day.', 'state' => 'proposed'],
    ['id' => 5, 'target' => 'master', 'proposal' => 'More children.', 'state' => 'accepted'],
];
$t = TeamTools::trial($app, ['improvement' => 3, 'tasks' => 5], $notebook);
check('team ab: from an accepted proposal: its role, its text as variant b, as many tasks of each', is_array($t) && $t['role'] === 'publish/publisher' && $t['tasks'] === 6
    && str_contains($t['objective'], '3 with spawn_agent role publish/publisher and variant "a"') && str_contains($t['objective'], "-----\nRead site-stats before writing")
    && str_contains($t['objective'], 'Do not edit the role') && str_contains($t['criterion'], 'variant a and b'), json_encode($t));
check('team ab: a proposal not accepted, or not about a role, is not tried', str_contains((string)TeamTools::trial($app, ['improvement' => 4], $notebook), 'only a proposal the user accepted')
    && str_contains((string)TeamTools::trial($app, ['improvement' => 5], $notebook), 'not a role') && str_contains((string)TeamTools::trial($app, ['improvement' => 9], $notebook), 'no proposal #9'));
$t = TeamTools::trial($app, ['role' => 'watch/lookout', 'change' => "Check two sources\x07 before reporting a model.", 'tasks' => 40]);
check('team ab: from the person: the role and the change, control characters out, 20 tasks at most', is_array($t) && $t['tasks'] === 20 && !str_contains($t['objective'], "\x07")
    && str_contains($t['objective'], '10 with role watch/lookout, variant "b"'), json_encode($t));
check('team ab: a wrong role or an empty change is refused', str_contains((string)TeamTools::trial($app, ['role' => '../x', 'change' => 'something long enough']), 'role is pack/role')
    && str_contains((string)TeamTools::trial($app, ['role' => 'watch/lookout', 'change' => 'short']), 'what variant b changes'));
$out = $app->tools->run('team_ab_trial', ['role' => 'watch/lookout', 'change' => 'Check two sources before reporting a model.']);
$pending = $app->store->q("SELECT summary FROM approvals WHERE tool = 'team_ab_trial' ORDER BY id DESC LIMIT 1")->fetchColumn();
check('team ab: asked by the model, a request that shows the role, the tasks and the change; nothing given before', $pending !== false && str_contains((string)$pending, 'role watch/lookout A/B over 6 tasks')
    && str_contains((string)$pending, 'Check two sources'), (string)$pending);

foreach ($saved as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
