<?php
declare(strict_types=1);
// 1.68.0: the assessor's batch B: each notification has a type, and each type its channels; one approval per
// identical request; read-only browser tools are not outside tools.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Http, Notifier, Privacy, Settings};

$d = test_dir('assess-b');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_NOTIFY_ROUTES'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off'); putenv('TALIXIO_NOTIFY_ROUTES');
$app = App::fromEnv(); $app->cfg->notify = [];
$hookWas = Http::$hook;

// ---- B1: every notification in the code says its type
$calls = $untyped = [];
foreach (src_files() as $f) {
    $src = (string)file_get_contents($f);
    if (!preg_match_all('/notifier\(\)->notify\(/', $src, $mm, PREG_OFFSET_CAPTURE)) continue;
    foreach ($mm[0] as [$m, $at]) {
        $i = $at + strlen($m); $depth = 1; $q = null;
        for (; $i < strlen($src) && $depth; $i++) { // to the closing parenthesis, strings skipped
            $ch = $src[$i];
            if ($q !== null) { if ($ch === '\\') $i++; elseif ($ch === $q) $q = null; continue; }
            if ($ch === '"' || $ch === "'") $q = $ch; elseif ($ch === '(') $depth++; elseif ($ch === ')') $depth--;
        }
        $call = substr($src, $at, $i - $at);
        $calls[] = $call;
        if (!preg_match("/\btype: (?:[^?]+\? '(\w+)' : )?'(\w+)'/", $call, $t) || array_diff(array_filter([$t[1], $t[2]]), array_keys(Notifier::TYPES), ['test'])) $untyped[] = basename($f) . ': ' . mb_substr(preg_replace('/\s+/', ' ', $call), 0, 90);
    }
}
check('assess B1: every notify() call in src names a known type', count($calls) >= 30 && $untyped === [], count($calls) . ' calls; ' . implode(' | ', $untyped));

// ---- B2: the channels of each type, by default
$app->cfg->notify = ['ntfy', 'email']; $app->cfg->ntfyUrl = 'https://ntfy.example/t';
Http::$hook = function (string $url) { throw new \RuntimeException('offline in tests'); };
$tried = fn(array $r) => str_starts_with((string)($r['ntfy'] ?? ''), 'error: offline');
$r = [];
foreach (array_keys(Notifier::TYPES) as $t) $r[$t] = $app->notifier()->notify('T', 'text', 0, 'internal', type: $t);
check('assess B2: approvals and agents go to the app only by default', !$tried($r['approval']) && !$tried($r['agent']) && str_contains($r['approval']['ntfy'], 'off'), json_encode($r['approval']));
check('assess B2: reminders follow the channels used, security goes everywhere', $tried($r['reminder']) && $tried($r['security']), json_encode([$r['reminder'], $r['security']]));
check('assess B2: system goes to app notifications and email', !$tried($r['system']) && Notifier::routesDefault($app->cfg->notify)['system'] === ['webpush', 'email'], json_encode($r['system']));
check('assess B2: the app inbox keeps every type', count(array_filter($app->notifier()->inbox(), fn($n) => $n['title'] === 'T')) === count(Notifier::TYPES));
check('assess B2: a channel off in "Channels used" stays off for every type', !str_starts_with((string)($app->notifier()->notify('T', 'x', 0, 'internal', type: 'security')['telegram'] ?? ''), 'sent'));

// ---- B3: the routes are a setting
$app->cfg->notifyRoutes = ['approval' => ['ntfy']];
check('assess B3: a route set in Settings is followed', $tried($app->notifier()->notify('T', 'x', 0, 'internal', type: 'approval')) && !$tried($app->notifier()->notify('T', 'x', 0, 'internal', type: 'agent')));
$app->cfg->notifyRoutes = [];
$sd = "$d/settings"; @mkdir($sd);
$bad = Settings::save($sd, ['TALIXIO_NOTIFY_ROUTES' => 'approval=ntfy;chores=email']);
$bad2 = Settings::save($sd, ['TALIXIO_NOTIFY_ROUTES' => 'approval=pigeon']);
$ok = Settings::save($sd, ['TALIXIO_NOTIFY_ROUTES' => 'approval=ntfy+email;agent=;security=webpush']);
check('assess B3: an unknown type or channel is refused, a table is saved', !empty($bad['TALIXIO_NOTIFY_ROUTES'] ?? $bad['errors']['TALIXIO_NOTIFY_ROUTES'] ?? null)
    && !empty($bad2['TALIXIO_NOTIFY_ROUTES'] ?? $bad2['errors']['TALIXIO_NOTIFY_ROUTES'] ?? null) && empty($ok['TALIXIO_NOTIFY_ROUTES'] ?? $ok['errors']['TALIXIO_NOTIFY_ROUTES'] ?? null), json_encode([$bad, $bad2, $ok]));
check('assess B3: the saved table is read back', \Talixio\Config::routes('approval=ntfy+email;agent=;security=webpush') === ['approval' => ['ntfy', 'email'], 'agent' => [], 'security' => ['webpush']]);

// ---- B4: the approval notice says to approve in the app (a "yes 12" reply is not a way in for whoever reads the email)
$sentText = '';
$app->cfg->notifyRoutes = ['approval' => ['ntfy']];
Http::$hook = function (string $url, int $bytes, string $body = '') use (&$sentText) { $sentText .= $body; throw new \RuntimeException('offline in tests'); };
$app->approvals()->request('mail_send', ['to' => 'b4@example.com'], 'Send a note to b4@example.com');
$last = $app->notifier()->inbox()[0] ?? [];
check('assess B4: the approval notice no longer offers a "yes N" reply', ($last['title'] ?? '') === 'Approval needed' && !str_contains($last['body'], 'yes ') && str_contains($last['body'], 'in the app'), json_encode($last));
$app->cfg->notifyRoutes = []; Http::$hook = $hookWas; $app->cfg->notify = [];

// ---- A2: the same request twice is one approval
$n0 = count($app->approvals()->pending());
$a1 = $app->approvals()->request('mail_send', ['to' => 'a2@example.com', 'body' => 'hello'], 'Send hello to a2@example.com');
$a2 = $app->approvals()->request('mail_send', ['to' => 'a2@example.com', 'body' => 'hello'], 'Send hello to a2@example.com');
$a3 = $app->approvals()->request('mail_send', ['to' => 'a2@example.com', 'body' => 'hello again'], 'Send hello again');
preg_match('/#(\d+)/', $a1, $i1); preg_match('/#(\d+)/', $a2, $i2);
check('assess A2: the same tool and arguments still pending give the same request', $i1[1] === $i2[1] && count($app->approvals()->pending()) === $n0 + 2, "$a1 / $a2");

// shell_run approved once (through the Confidential gate) is not asked again
$deals = $app->spaces()->save(['name' => 'Deals B', 'folder' => '/DealsB', 'privacy' => 'confidential']);
file_put_contents("$d/fake-bwrap", "#!/bin/sh\necho ran\n"); chmod("$d/fake-bwrap", 0755); // a stand-in: says it ran, runs nothing
$bwWas = \Talixio\Shell::$binaryOverride; \Talixio\Shell::$binaryOverride = "$d/fake-bwrap";
putenv('TALIXIO_SHELL=ask'); $sh = App::fromEnv(); putenv('TALIXIO_SHELL');
$sh->setSpace((int)$deals['id']);
$sh->cfg->notify = []; $sh->cfg->shellNetwork = true; $sh->cfg->approvalWaitSeconds = 0;
$out = $sh->tools->run('shell_run', ['command' => 'curl https://example.com']);
preg_match('/request #(\d+)/', $out, $sid);
$before = (int)$sh->store->q('SELECT COUNT(*) FROM approvals')->fetchColumn();
$res = isset($sid[1]) ? $sh->approvals()->decide((int)$sid[1], true) : 'no request: ' . $out;
$after = (int)$sh->store->q('SELECT COUNT(*) FROM approvals')->fetchColumn();
$app->setSpace((int)$deals['id']); \Talixio\Shell::$binaryOverride = $bwWas;
check('assess A2: a command you approved runs without a second approval', isset($sid[1]) && $after === $before && !str_contains($res, 'did not approve') && str_contains($res, 'ran'), "{$before}→{$after} $res");

// ---- A3: reading the page already open, going back, a screenshot: nothing new leaves
$gate = fn(string $t) => $app->privacy()->toolGate($t, ['url' => 'https://example.com']);
check('assess A3: browser_read, browser_back and browser_screenshot are not outside tools', $gate('browser_read') === null && $gate('browser_back') === null && $gate('browser_screenshot') === null,
    json_encode([$gate('browser_read'), $gate('browser_back')]));
check('assess A3: clicking and typing still are', $gate('browser_click') !== null && $gate('browser_type') !== null);
$app->setSpace(0);

Http::$hook = $hookWas;
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
