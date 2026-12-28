<?php
declare(strict_types=1);
// 1.125.0 (talixio-debian D-5): infra_state reads the machines' state from their talixio-monit collector, read only.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Tools};

$d = test_dir('infra-state');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_INFRA_URL', 'TALIXIO_INFRA_TOKEN', 'TALIXIO_INFRA_CLI_URL', 'TALIXIO_INFRA_CLI_TOKEN', 'TALIXIO_AUTO_APPROVE'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv('TALIXIO_INFRA_URL'); putenv('TALIXIO_INFRA_TOKEN'); putenv('TALIXIO_INFRA_CLI_URL'); putenv('TALIXIO_INFRA_CLI_TOKEN'); putenv('TALIXIO_AUTO_APPROVE');
$app = App::fromEnv(); $app->cfg->notify = [];

check('infra: infra_state only reads, asks nothing, and what it returns counts as written by others',
    in_array('infra_state', Tools::READS, true) && !$app->tools->needsApproval('infra_state') && Tools::untrustedSource('infra_state'));
$r = $app->tools->run('infra_state', []);
check('infra: not set up, it says where to set it', str_contains($r, 'Settings → Connected accounts → Infrastructure'), $r);

$port = free_port(); // a port nobody holds
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/../fakes/infra.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
wait_port($port);

$app->cfg->infraUrl = "http://127.0.0.1:$port";
$app->cfg->infraToken = 'wrong-token-0123456789';
$r = $app->tools->run('infra_state', []);
check('infra: a refused token is named, with where to fix it', str_contains($r, 'refused the token') && str_contains($r, 'TALIXIO_INFRA_TOKEN'), $r);

$app->cfg->infraToken = 'reader-token-0123456789';
$r = $app->tools->run('infra_state', []);
check('infra: the fleet, one line per machine, with what needs attention', str_contains($r, '3 machine(s), 2 needing attention') && str_contains($r, 'pve3-caddy (pve3-admin): WARNING')
    && str_contains($r, 'old-box (pve1-test): OK, last report 3 days ago'), $r);
$r = $app->tools->run('infra_state', ['only' => 'problems']);
check('infra: only the problems', !str_contains($r, 'pihole-102') && str_contains($r, 'old-box'), $r);

$r = $app->tools->run('infra_state', ['host' => 'pve3-caddy']);
check('infra: one machine: the daily state, not the latest 5-minute push', str_contains($r, 'Debian 13.2 (trixie), 412 packages; state of 2026-12-17 03:00:00'), $r);
check('infra: security updates first, with versions; failed service; reboot; backup', str_contains($r, '2 update(s) pending, 1 for security: openssl 3.5.1-1 → 3.5.4-1')
    && str_contains($r, 'Failed services: caddy.service') && str_contains($r, 'must reboot (for linux-image-amd64)') && str_contains($r, 'last success 30.5 h ago'), $r);

$r = $app->tools->run('infra_state', ['host' => 'pihole-102']);
check('infra: a machine without the state task says what it needs', str_contains($r, 'has not been reported yet') && str_contains($r, 'D-3'), $r);
$r = $app->tools->run('infra_state', ['host' => 'nope']);
check('infra: an unknown machine', str_contains($r, 'No machine named « nope »'), $r);

// infra_cve (talixio-debian D-4, computed by the collector)
check('infra: infra_cve only reads too', in_array('infra_cve', Tools::READS, true) && !$app->tools->needsApproval('infra_cve') && Tools::untrustedSource('infra_cve'));
$r = $app->tools->run('infra_cve', []);
check('infra: CVE totals, per machine, unknown ones say why', str_contains($r, '2 CVE(s) on 1 of 3 machine(s)') && str_contains($r, 'pve3-caddy: 2 (high 1, fixable 1): CVE-2025-0001 openssl (fix 3.5.4-1)')
    && str_contains($r, 'pihole-102: unknown (no state reported)'), $r);
$r = $app->tools->run('infra_cve', ['host' => 'pve3-caddy']);
check('infra: CVEs of one machine, with the fix or « no fix yet »', str_contains($r, 'high CVE-2025-0001: openssl 3.5.1-1 → fixed in 3.5.4-1') && str_contains($r, 'low CVE-2025-0002: glibc 2.41-12, no fix yet'), $r);

// 1.142.0 (J2-2): « état du parc » without the model: a sentence, then the machines and the CVEs as cards
check('infra: « état du parc » is understood, spoken or written', \Talixio\InfraTools::isAsk("Talia, l'état du parc ?") && \Talixio\InfraTools::isAsk('comment vont mes machines')
    && \Talixio\InfraTools::isAsk('how are my machines doing') && !\Talixio\InfraTools::isAsk('installe le parc de machines'));
$reply = $app->agent()->chat('web', 'état du parc');
check('infra: answered without the model: who needs attention, then a table card (problems first) and a CVE card', str_starts_with($reply, '3 machine(s), 2 needing attention: old-box, pve3-caddy.')
    && preg_match('/\n---\n```card\n(\{.*?\})\n```/s', $reply, $m) && ($c = json_decode($m[1], true))['type'] === 'table' && $c['rows'][0][0] === 'old-box' && $c['rows'][2][0] === 'pihole-102'
    && str_contains($reply, '"type":"number"') && str_contains($reply, '1 with a fix available, 1 high'), $reply);
$says = (new \Talixio\InfraTools($app->tools, $app))->spoken(false);
check('infra: where machines may not be named, the counts only, no card', $says === '3 machine(s), 2 needing attention.', $says);

// D-8: actions through talixio-cli: plan (simulated) then execute (approved by the user, always)
check('infra actions: infra_plan only simulates: read, no approval; infra_execute acts and always asks',
    in_array('infra_plan', Tools::READS, true) && !$app->tools->needsApproval('infra_plan') && in_array('infra_execute', Tools::EFFECTS, true) && $app->tools->needsApproval('infra_execute'));
$app->cfg->autoApprove = ['infra_execute'];
check('infra actions: TALIXIO_AUTO_APPROVE cannot let infra_execute run without asking', $app->tools->needsApproval('infra_execute'));
$app->cfg->autoApprove = [];
$r = $app->tools->run('infra_plan', ['action' => 'security-upgrade', 'group' => 'pve3-admin']);
check('infra actions: not set up, it says where to set it', str_contains($r, 'not connected') && str_contains($r, 'Infrastructure'), $r);
$app->cfg->infraCliUrl = "http://127.0.0.1:$port";
$app->cfg->infraCliToken = 'operator-token-0123456789';
$cliLog = sys_get_temp_dir() . "/talixio-fake-cli-$port.log";
@unlink($cliLog); @unlink("$cliLog.done");
$r = $app->tools->run('infra_plan', ['action' => 'security-upgrade', 'group' => 'pve3-admin']);
check('infra actions: the plan shows what would change, per machine, and names what to call next', str_contains($r, 'Plan a1b2c3d4e5f60718, simulated, nothing changed yet')
    && str_contains($r, 'pve3-caddy: libssl3 3.5.1-1 -> 3.5.4-1, openssl 3.5.1-1 -> 3.5.4-1') && str_contains($r, 'old-box: unreachable') && str_contains($r, 'infra_execute'), $r);
check('infra actions: the code stays in the assistant (the model never needs it)', !str_contains($r, 'c0ffee12'), $r);

// security: a plan the assistant did not make is never sent, approved or not
$r = $app->tools->run('infra_execute', ['plan' => '../../etc/passwd']);
preg_match('/request #(\d+)/', $r, $m);
$out = isset($m[1]) ? $app->approvals()->decide((int)$m[1], true) : $r;
check('infra actions: an unknown plan is refused without calling talixio-cli', !str_contains((string)@file_get_contents($cliLog), 'execute'), $out);

$r = $app->tools->run('infra_execute', ['plan' => 'a1b2c3d4e5f60718']);
check('infra actions: execute asks first and nothing ran yet', str_contains($r, "Waiting for the user's approval") && !str_contains((string)@file_get_contents($cliLog), '/execute'), $r);
preg_match('/request #(\d+)/', $r, $m);
$sum = (string)$app->store->q('SELECT summary FROM approvals WHERE id=?', [(int)($m[1] ?? 0)])->fetchColumn();
check('infra actions: what the user approves is the plan as it was shown', str_contains($sum, 'Carry out on the machines: security-upgrade on group pve3-admin (2 change(s))') && str_contains($sum, 'openssl 3.5.1-1 -> 3.5.4-1'), $sum);
$out = $app->approvals()->decide((int)($m[1] ?? 0), true);
check('infra actions: approved, it runs with the code kept by the assistant', str_contains((string)file_get_contents($cliLog), '{"confirm":"c0ffee12"}'), (string)file_get_contents($cliLog));
$r = $app->tools->execute('infra_execute', ['plan' => 'a1b2c3d4e5f60718']);
check('infra actions: a plan runs once (talixio-cli\'s refusal comes back as such)', str_contains($r, 'already executed'), $r);
@unlink($cliLog); @unlink("$cliLog.done");

// D-12: Talia for the machines, said aloud: « quelles CVE critiques ? », « mets à jour le groupe web », the « oui » kept
check('voice: the CVE question is understood, spoken or written', \Talixio\InfraTools::cveAsk('Talia, quelles CVE critiques ?') && \Talixio\InfraTools::cveAsk('les failles critiques')
    && \Talixio\InfraTools::cveAsk('which critical CVEs') && !\Talixio\InfraTools::cveAsk('qu\'est-ce qu\'une CVE'));
check('voice: an update names a group or a machine, optionally a fleet; « mets à jour le site » is not one',
    \Talixio\InfraTools::parseUpdate('Talia, mets à jour le groupe web.') === ['action' => 'upgrade', 'host' => '', 'group' => 'web', 'fleet' => '']
    && \Talixio\InfraTools::parseUpdate('applique les correctifs de sécurité sur la machine pve3-caddy du parc client-a') === ['action' => 'security-upgrade', 'host' => 'pve3-caddy', 'group' => '', 'fleet' => 'client-a']
    && \Talixio\InfraTools::parseUpdate('mets à jour le site') === null && \Talixio\InfraTools::parseUpdate('mets à jour l\'objectif ventes') === null);
$reply = $app->agent()->chat('web', 'quelles CVE critiques ?');
check('voice: the high CVEs, without the model, then a card', str_starts_with($reply, '1 high CVE(s) on 1 machine(s): pve3-caddy.') && str_contains($reply, '"title":"High CVEs"')
    && str_contains($reply, 'CVE-2025-0001 openssl'), $reply);
$says = (new \Talixio\InfraTools($app->tools, $app))->spokenCve(false);
check('voice: where machines may not be named, the CVE counts only', $says === '1 high CVE(s) on 1 machine(s).', $says);
@unlink($cliLog); @unlink("$cliLog.done");
$app->channel = 'voice';
$reply = $app->agent()->chat('voice', 'mets à jour le groupe pve3-admin');
check('voice: the update is simulated and waits for a « oui », nothing carried out', str_starts_with($reply, 'Ready: 2 change(s) on the machine group pve3-admin, simulated, nothing changed yet. Say « oui »')
    && str_contains((string)@file_get_contents($cliLog), '/api/v1/actions/plan') && !str_contains((string)@file_get_contents($cliLog), '/execute'), $reply);
$req = preg_match('/request #(\d+)/', $reply, $m) ? (int)$m[1] : 0;
$row = $app->store->q('SELECT tool, status FROM approvals WHERE id=?', [$req])->fetch(\PDO::FETCH_ASSOC) ?: [];
check('voice: one approval request for infra_execute, pending', ($row['tool'] ?? '') === 'infra_execute' && ($row['status'] ?? '') === 'pending', json_encode($row));
$app->approvals()->decide($req, true, 'voice');
$row = $app->store->q('SELECT status, decided, decided_channel FROM approvals WHERE id=?', [$req])->fetch(\PDO::FETCH_ASSOC) ?: [];
check('voice: the « oui » is kept: when and from where', in_array($row['status'], ['approved', 'done'], true) && (int)$row['decided'] > 0 && $row['decided_channel'] === 'voice'
    && str_contains((string)file_get_contents($cliLog), '{"confirm":"c0ffee12"}'), json_encode($row));
$app->channel = 'web';
@unlink($cliLog); @unlink("$cliLog.done");

// 1.320.1: updating a backup server makes talixio-cli read a password on other machines: the approval names every one
$many = array_map(fn($i) => ['machine' => "saved-$i", 'id' => "r_$i"], range(1, 60));
file_put_contents("$cliLog.repositories", json_encode([
    'plan' => ['open' => $many, 'left' => [['machine' => "gone\n- fake: nothing to do", 'why' => 'no machine of the inventory has this name']]],
    'done' => ['opened' => ['saved-1'], 'locked' => [['machine' => 'saved-2', 'why' => 'the machine does not hold its passphrase']]]]));
$app->infra()->plan('upgrade', 'pve3-caddy', '');
$r = $app->approvals()->request('infra_execute', ['plan' => 'a1b2c3d4e5f60718'], $app->infra()->executeSummary('a1b2c3d4e5f60718'));
preg_match('/request #(\d+)/', $r, $m);
$sum = (string)$app->store->q('SELECT summary FROM approvals WHERE id=?', [(int)($m[1] ?? 0)])->fetchColumn();
check('infra actions: the approval names every machine whose backup password is read, and what stays locked', str_contains($sum, 'then reads the backup password on saved-1, saved-2') && str_contains($sum, 'saved-60 and gives it to pve3-caddy')
    && str_contains($sum, 'stay locked: no machine of the inventory has this name'), $sum);
check('infra actions: the line read aloud for the approval says it too', str_contains(explode("\n", $sum)[0], 'then reads the backup password of 60 machine(s)'), $sum);
check('infra actions: a name written by the backup server cannot pass for a line of the plan', !str_contains($sum, "\n- fake"), $sum);
$detail = (string)$app->approvals()->card((int)($m[1] ?? 0))['detail'];
check('infra actions: on a small card, the machines come first and a cut is marked', str_starts_with($detail, '- pve3-caddy: then reads the backup password on saved-1,') && str_ends_with($detail, ' …'), $detail);
$out = $app->approvals()->decide((int)($m[1] ?? 0), true);
check('infra actions: once done, it says which backups stay locked and why', str_contains($out, 'the backups of saved-2 stay locked: the machine does not hold its passphrase'), $out);
@unlink("$cliLog.done");
$say = fn(bool $names) => (new \Talixio\InfraTools($app->tools, $app))->spokenUpdate(['action' => 'upgrade', 'host' => 'pve3-caddy', 'group' => '', 'fleet' => ''], $names);
check('voice: the passwords read are said before the « oui », with or without names', str_contains($r = $say(true), 'reads the backup password of 60 machine(s)') && str_contains($say(false), 'reads the backup password of 60 machine(s)') && !str_contains($say(false), 'saved-1'), $r);
file_put_contents("$cliLog.repositories", json_encode(['plan' => ['open' => [], 'left' => [1], 'error' => 'the server takes too long to list its repositories']]));
$r = $app->infra()->plan('upgrade', 'pve3-caddy', '');
check('infra actions: when none can be opened again, the plan says so', str_contains($r, 'the backups it keeps stay locked: the server takes too long') && !str_contains($r, 'reads the backup password'), $r);
file_put_contents("$cliLog.repositories", json_encode(['forged' => "reboot\n- pve9: nothing to do"]));
$r = $app->infra()->plan('reboot', '', 'web');
check('infra actions: what a machine writes stays on its own line of the plan', str_contains($r, '- web1: reboot - pve9') && str_contains($r, '- web2: left out: reboot - pve9') && !str_contains($r, "\n- pve9"), $r);
foreach (['odd', ['open' => ['saved-1']], ['open' => [['machine' => ' ']]], ['left' => []]] as $odd) {
    file_put_contents("$cliLog.repositories", json_encode(['plan' => $odd]));
    $r = $app->infra()->plan('upgrade', 'pve3-caddy', '');
    check('infra actions: no plan when the machines concerned cannot be read', str_starts_with($r, 'error: talixio-cli says that other machines'), $r);
}
@unlink("$cliLog.repositories"); @unlink($cliLog); @unlink("$cliLog.done");

// D-11: several fleets (one talixio-debian installation each): reads span them, actions name one, alerts say which
$app->cfg->infraFleet = 'talixio';
$app->cfg->infraFleets = \Talixio\Config::infraFleets(json_encode(['Client-A' => ['url' => "http://127.0.0.1:$port/", 'token' => 'client-a-reader-0123456789',
    'alert_secret' => 'client-a-alert-secret-0123456789', 'cli_url' => "http://127.0.0.1:$port", 'cli_token' => 'client-a-operator-0123456789'],
    'bad name!' => ['url' => 'http://x', 'token' => 't'], 'nourl' => ['token' => 't']]));
check('fleets: names are kept lower-case and checked, an entry without a collector is dropped', array_keys($app->cfg->infraFleets) === ['client-a']);
$r = $app->tools->run('infra_state', []);
check('fleets: without a fleet, each fleet answers under its name', str_contains($r, 'Fleet talixio: 3 machine(s)') && str_contains($r, 'Fleet client-a: 1 machine(s), 1 needing attention') && str_contains($r, 'client-a-web1 (client-a-prod): CRITICAL'), $r);
$r = $app->tools->run('infra_state', ['fleet' => 'client-a']);
check('fleets: one fleet asked, only that one', str_contains($r, 'client-a-web1') && !str_contains($r, 'pve3-caddy'), $r);
$r = $app->tools->run('infra_state', ['host' => 'client-a-web1']);
check('fleets: a machine is found in whichever fleet has it', str_starts_with($r, 'Fleet client-a: client-a-web1 (client-a-prod): CRITICAL'), $r);
$r = $app->tools->run('infra_state', ['fleet' => 'nope']);
check('fleets: an unknown fleet lists the fleets', str_contains($r, 'no fleet named « nope »') && str_contains($r, 'talixio, client-a'), $r);
$r = $app->tools->run('infra_cve', []);
check('fleets: CVEs per fleet', str_contains($r, 'Fleet client-a: 3 CVE(s)') && str_contains($r, 'Fleet talixio: 2 CVE(s)'), $r);
$reply = $app->agent()->chat('web', 'état du parc');
check('fleets: « état du parc » covers every fleet, with a fleet column, CVEs added up', str_starts_with($reply, '4 machine(s), 3 needing attention')
    && preg_match('/```card\n(\{.*?\})\n```/s', $reply, $m) && ($c = json_decode($m[1], true))['rows'][0][0] === 'client-a' && str_contains($reply, '"value":5'), $reply);
$r = $app->tools->run('infra_plan', ['action' => 'upgrade', 'host' => 'client-a-web1']);
check('fleets: an action needs the fleet when several can act', str_contains($r, 'say which fleet (talixio, client-a)'), $r);
$r = $app->tools->run('infra_plan', ['action' => 'upgrade', 'host' => 'client-a-web1', 'fleet' => 'client-a']);
check('fleets: the plan goes to that fleet\'s talixio-cli, with its token', str_contains($r, 'Plan ffff0000aaaa1111') && str_contains($r, '(fleet client-a)')
    && str_contains((string)@file_get_contents($cliLog), 'client-a /api/v1/actions/plan'), $r);
$r = $app->tools->run('infra_execute', ['plan' => 'ffff0000aaaa1111']);
preg_match('/request #(\d+)/', $r, $m);
$sum = (string)$app->store->q('SELECT summary FROM approvals WHERE id=?', [(int)($m[1] ?? 0)])->fetchColumn();
check('fleets: what the user approves names the fleet', str_contains($sum, 'upgrade on client-a-web1 (fleet client-a)'), $sum);
@unlink($cliLog);
$clientBody = json_encode(['event' => 'host.status_changed', 'fleet' => 'client-a', 'hostname' => 'client-a-web1', 'from' => 'OK', 'to' => 'CRITICAL', 'reasons' => [], 'at' => time()]);
$infra = new \Talixio\InfraTools($app->tools, $app);
check('fleets: an alert signed with the client\'s secret is filed under that fleet', $infra->receiveAlert($clientBody, 'sha256=' . hash_hmac('sha256', $clientBody, 'client-a-alert-secret-0123456789'))[0] === 200
    && str_contains((string)$app->store->q('SELECT body FROM notifications ORDER BY id DESC LIMIT 1')->fetchColumn(), '[client-a] client-a-web1: OK → CRITICAL'));
$app->cfg->infraAlertSecret = 'main-alert-secret-0123456789';
$lie = json_encode(['event' => 'host.status_changed', 'fleet' => 'client-a', 'hostname' => 'client-a-web1', 'from' => 'OK', 'to' => 'OK', 'reasons' => [], 'at' => time()]);
check('fleets (security): one fleet\'s secret cannot speak for another fleet', $infra->receiveAlert($lie, 'sha256=' . hash_hmac('sha256', $lie, 'main-alert-secret-0123456789'))[0] === 400);
$app->cfg->infraAlertSecret = '';
$app->cfg->infraFleet = '';
$app->cfg->infraFleets = [];

proc_terminate($proc);

// D-6: the collector's signed alert (security: replays the attacks: no secret, forged, old, replayed)
$infra = new \Talixio\InfraTools($app->tools, $app);
$body = json_encode(['event' => 'host.status_changed', 'hostname' => 'pve3-caddy', 'group' => 'pve3-admin', 'from' => 'OK', 'to' => 'CRITICAL', 'message' => null, 'reasons' => ['last backup 80 h ago'], 'at' => time()]);
$app->cfg->infraAlertSecret = '';
check('infra alert: off without a secret (404, nothing accepted)', $infra->receiveAlert($body, 'sha256=' . hash_hmac('sha256', $body, ''))[0] === 404);
$app->cfg->infraAlertSecret = 'alert-secret-0123456789';
$sig = 'sha256=' . hash_hmac('sha256', $body, 'alert-secret-0123456789');
check('infra alert: a forged signature is refused', $infra->receiveAlert($body, 'sha256=' . hash_hmac('sha256', $body, 'guess'))[0] === 403);
check('infra alert: a body changed after signing is refused', $infra->receiveAlert(str_replace('CRITICAL', 'OK', $body), $sig)[0] === 403);
$old = json_encode(['event' => 'host.status_changed', 'hostname' => 'x', 'from' => 'OK', 'to' => 'WARNING', 'reasons' => [], 'at' => time() - 3600]);
check('infra alert: an old event is refused', $infra->receiveAlert($old, 'sha256=' . hash_hmac('sha256', $old, 'alert-secret-0123456789'))[0] === 409);
$before = (int)$app->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn();
check('infra alert: a good one is accepted', $infra->receiveAlert($body, $sig)[0] === 200);
$n = $app->store->q('SELECT title, body FROM notifications ORDER BY id DESC LIMIT 1')->fetch(\PDO::FETCH_ASSOC) ?: [];
check('infra alert: it becomes a notification', (int)$app->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn() === $before + 1
    && str_contains((string)($n['body'] ?? ''), 'pve3-caddy: OK → CRITICAL (last backup 80 h ago)'), json_encode($n));
check('infra alert: the same event replayed is refused', $infra->receiveAlert($body, $sig)[0] === 409);
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
