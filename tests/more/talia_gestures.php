<?php
declare(strict_types=1);
// 1.129.0 (Talia, J3-6; PRD R194): the gestures only you make (push, merge, label, deploy, script on a machine), prepared by
// a session or the assistant, written down and reminded when due; read aloud without the command; marked done by you.
// Nothing runs them.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App, Gestures, Tools, QuickAnswers};

$d = test_dir('talia-gestures');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$gs = $app->gestures();

check('talia gestures: the phrases are understood, a sentence is not', QuickAnswers::parseWaiting('Lis-moi le geste.') === 'gesture' && QuickAnswers::parseWaiting('quel geste ?') === 'gesture'
    && QuickAnswers::parseWaiting('read me the gesture') === 'gesture' && QuickAnswers::parseWaiting('Geste fait !') === 'gesture_done' && QuickAnswers::parseWaiting('gesture done') === 'gesture_done'
    && QuickAnswers::parseWaiting('le geste fait partie du plan') === null && QuickAnswers::parseWaiting('fait') === null);

$unread = $app->notifier()->unread();
$g = $gs->prepare(['kind' => 'push', 'command' => 'git push origin feature/x', 'machine' => 'talixio', 'link' => 'https://ci.example/p/42', 'project' => 'site'], 'test');
check('talia gestures: written down, the title from the command when none is given', $g['title'] === 'git push origin feature/x' && $g['status'] === 'waiting' && $g['kind'] === 'push');
check('talia gestures: due now, reminded at once (one notice)', $g['reminded'] > 0 || $gs->get($g['id'])['reminded'] > 0);
check('talia gestures: the notice is there', $app->notifier()->unread() === $unread + 1);
$again = $gs->prepare(['kind' => 'push', 'command' => 'git push origin feature/x', 'machine' => 'talixio', 'title' => 'git push origin feature/x'], 'test');
check('talia gestures: the same gesture asked again is that gesture, no second notice', $again['id'] === $g['id'] && $app->notifier()->unread() === $unread + 1);
$x = $gs->prepare(['kind' => 'rm -rf', 'title' => 'Odd', 'link' => 'javascript:alert(1)'], 'test');
check('talia gestures: an unknown kind is « other », a link that is no http(s) is dropped', $x['kind'] === 'other' && $x['link'] === '');
$gs->close($x['id'], false);
$later = $gs->prepare(['kind' => 'deploy', 'title' => 'Deploy to prod', 'command' => 'make deploy-prod', 'due' => time() + 3600], 'test');
check('talia gestures: due later, not reminded yet, not counted as waiting now', $later['reminded'] === 0 && count($gs->waiting()) === 1 && count($gs->waiting(true)) === 2);
$app->store->q('UPDATE gestures SET due = ? WHERE id = ?', [time() - 1, $later['id']]);
check('talia gestures: the worker reminds it once it is due, once', $gs->remind() === 1 && $gs->remind() === 0 && $app->notifier()->unread() === $unread + 3);
$threw = false; try { $gs->prepare(['kind' => 'push'], 'test'); } catch (\InvalidArgumentException) { $threw = true; }
check('talia gestures: one with neither title nor command is refused', $threw);

// the voice: read without the command, then « geste fait »
check('talia gestures: « geste fait » before any reading asks which', str_contains($gs->doneSaid('web'), 'Which gesture'));
$out = $app->agent()->chat('web', Agent::SPOKEN . ' lis-moi le geste');
check('talia gestures: read aloud: the title and the machine, not the command', str_contains($out, 'git push origin feature/x') && str_contains($out, 'talixio') && str_contains($out, 'command is on the screen') && str_contains($out, '1 more'), $out);
$m = $app->store->q("SELECT meta FROM messages WHERE role = 'assistant' ORDER BY id DESC LIMIT 1")->fetchColumn();
$meta = json_decode((string)$m, true) ?: [];
check('talia gestures: the card goes with the answer on the screen, with the command', ($meta['gesture']['command'] ?? '') === 'git push origin feature/x' && !empty($meta['spoken']));
$tg = $app->agent()->chat('telegram', 'lis-moi le geste');
check('talia gestures: away from the app, the card does not go along', !str_contains($tg, 'make deploy') && $app->store->q("SELECT meta FROM messages WHERE role = 'assistant' ORDER BY id DESC LIMIT 1")->fetchColumn() !== false);
$app->store->set('talia.gesture.web', $g['id'] . ':' . time());
$done = $app->agent()->chat('web', 'geste fait');
check('talia gestures: « geste fait » marks the one read last', str_contains($done, 'Marked done') && $gs->get($g['id'])['status'] === 'done' && str_contains($done, '1 gesture'), $done);
$app->store->set('talia.gesture.web', $later['id'] . ':' . (time() - Gestures::DONE_WINDOW - 5));
check('talia gestures: too long after the reading, it asks again', str_contains($gs->doneSaid('web'), 'Which gesture') && $gs->get($later['id'])['status'] === 'waiting');
$w = $app->agent()->chat('web', "qu'est-ce qui m'attend ?");
check('talia gestures: « qu\'est-ce qui m\'attend ? » counts them', str_contains($w, '1 gesture') && str_contains($w, 'read me the gesture'), $w);

// a session prepares one through the hook
$now = time();
$app->agentHub();
$app->store->q("INSERT INTO agent_sessions(id, agent, machine, cwd, state, started, updated) VALUES('claude-code:s9','claude-code','box','/home/dev/backup','working',?,?)", [$now, $now]);
[$code, $r] = $app->agentHub()->gesture(['session' => 'claude-code:s9', 'kind' => 'merge', 'command' => 'glab mr merge 12', 'link' => 'https://git.example/mr/12', 'minutes' => 30], 'box');
$hg = $gs->get((int)($r['id'] ?? 0));
check('talia gestures: a session\'s gesture names its project and machine, reminded later', $code === 200 && $hg && $hg['project'] === 'backup' && $hg['machine'] === 'box' && $hg['due'] > $now + 1700 && $hg['source'] === 'backup (box)');
[$code2, $r2] = $app->agentHub()->gesture(['session' => 'claude-code:s9', 'kind' => 'push', 'command' => 'git push'], 'other-machine');
$og = $gs->get((int)($r2['id'] ?? 0));
check('talia gestures: another machine\'s token does not borrow that session', $code2 === 200 && $og['project'] === '' && $og['source'] === 'agent on other-machine');
[$code3] = $app->agentHub()->gesture(['kind' => 'push'], 'box');
check('talia gestures: an empty one is refused', $code3 === 400);

// what runs it: nothing
check('talia gestures: the tool only writes down, and asks after content written by others', in_array('gesture_prepare', Tools::EFFECTS, true) && !in_array('gesture_prepare', Tools::READS, true));
$r = $app->tools->run('gesture_prepare', ['kind' => 'label', 'title' => 'Tag v2', 'command' => 'git tag v2 && git push --tags', 'in_minutes' => 10]);
check('talia gestures: the assistant prepares one, reminded in 10 minutes', str_contains($r, 'written down') && str_contains($r, 'reminded at'), $r);
$hook = (string)file_get_contents(dirname(__DIR__, 2) . '/deploy/agent-hook.sh');
check('talia gestures: the hook script writes it down and tells the session not to run it', str_contains($hook, '/api/agents/gesture') && str_contains($hook, 'Do not run it yourself') && str_contains($hook, 'gesture %s <push|merge'));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
