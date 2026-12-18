<?php
declare(strict_types=1);
// 1.162.0 (J3-1; PRD R160): « Chantiers » becomes « Objectives » for good, and an objective can live without a repository:
// the director's directives (a team of roles, no folder) answer « où en est l'objectif X ? » and « arrête l'objectif X » too.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App};

$d = test_dir('talia-objectives');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$app->agentHub();
$now = time();
$team = function (string $title, string $status, array $workers, string $result = '') use ($app, $now): int {
    $app->store->q("INSERT INTO directives(ts, title, goal, space, status, result, finished) VALUES(?, ?, 'g', ?, ?, ?, ?)", [$now - 900, $title, (int)$app->space, $status, $result, $status === 'done' ? $now - 60 : null]);
    $id = (int)$app->store->db->lastInsertId();
    foreach ($workers as $w) $app->store->q("INSERT INTO jobs(created, title, instructions, tier, max_cost_usd, status, directive) VALUES(?, 'w', 'p', 'cheap', 1, ?, ?)", [$now, $w, $id]);
    return $id;
};
$veille = $team('Veille concurrents', 'running', ['done', 'running', 'queued']);
$team('Conférence Lyon', 'done', ['done', 'done'], 'Three talks fit. The best slot is the 14th. Then details nobody needs.');

$reply = $app->agent()->chat('web', Agent::SPOKEN . " où en est l'objectif veille ?");
check('objectives: one without a repository answers its state, its parts done, and says it has no repository',
    str_contains($reply, '« Veille concurrents »') && str_contains($reply, '1 of 3 parts done') && str_contains($reply, 'no repository'), $reply);
$reply = $app->agent()->chat('web', Agent::SPOKEN . " compte rendu de l'objectif conférence");
check('objectives: done, the start of its result is read', str_contains($reply, 'done') && str_contains($reply, 'Three talks fit.'), $reply);
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' où en sont mes objectifs ?');
check('objectives: « all my objectives » counts the running ones without a repository, not the done ones', str_contains($reply, 'Veille concurrents') && !str_contains($reply, 'Conférence'), $reply);

$app->store->q("INSERT INTO agent_goals(machine, cwd, title, prompt, checks, state, runs, created, updated) VALUES('m', '/home/dev/veille-site', 'Site de veille', 'p', '', 'working', 1, ?, ?)", [$now, $now]);
$reply = $app->agent()->chat('web', Agent::SPOKEN . " arrête l'objectif veille");
check('objectives: two match, one on a repository and one without: it asks which, and stops nothing', str_contains($reply, 'Several objectives match') && str_contains($reply, 'Site de veille') && str_contains($reply, 'Veille concurrents')
    && $app->store->directive($veille)['status'] === 'running', $reply);
$reply = $app->agent()->chat('web', Agent::SPOKEN . " arrête l'objectif concurrents");
$left = (int)$app->store->q("SELECT COUNT(*) FROM jobs WHERE directive = ? AND status IN ('queued','running')", [$veille])->fetchColumn();
check('objectives: by its name, the one without a repository is stopped, its team with it', str_contains($reply, 'Stopped the objective « Veille concurrents »') && $app->store->directive($veille)['status'] === 'cancelled' && $left === 0, $reply . " left $left");
check('objectives: the one on a repository goes on', $app->store->q("SELECT state FROM agent_goals WHERE title = 'Site de veille'")->fetchColumn() === 'working');

// the tab: « Objectives », both kinds in it
$html = (string)file_get_contents(__DIR__ . '/../../web/public/app.html');
$js = (string)file_get_contents(__DIR__ . '/../../web/public/app.js');
check('objectives: the Pilotage tab is « Objectives », with the objectives on a repository and those without, and a way to start each',
    str_contains($html, '<span>Objectives</span>') && !str_contains($html, 'Worksites') && str_contains($html, 'id="pilot-goals"') && str_contains($html, 'id="pobj-new-repo"') && str_contains($html, 'id="pobj-new-team"')
    && str_contains($js, "api('api/agents'), api('api/jobs')"));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
