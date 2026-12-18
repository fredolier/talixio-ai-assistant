<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The infrastructure, read (D-5, Talia/Fleet PRD lane D1): the state of the user's machines from their talixio-monit
 * collector (talixio-debian). Every machine with talixio-core pushes its metrics every five minutes and its full state
 * once a day: packages, pending updates (security ones flagged), failed services, reboot needed, last backup
 * (talixio-debian docs/fleet-state.md). Actions (D-8) go to talixio-cli instead, in two steps: infra_plan simulates and shows
 * what would change; infra_execute carries out that plan, unedited, once, after the user's approval (never auto-approved).
 *
 * Settings → Connected accounts → Infrastructure: TALIXIO_INFRA_URL (the collector, e.g. https://monit.example.com)
 * and TALIXIO_INFRA_TOKEN (a talixio-monit token with the read role: `talixio-monit-admin token:create talia reader`).
 */
final class InfraTools
{
    public function __construct(private Tools $tools, private App $app) {}

    public function register(): void
    {
        $this->tools->register('infra_state', "The state of the user's machines (servers, containers, VMs), from their monitoring collector (talixio-monit). "
            . 'Without a host: one line per machine (group, health, when it last reported). With a host (its name): its Debian release, pending updates '
            . '(the security ones first: each is a fix for known vulnerabilities), failed services, whether it must reboot, its last backup and how many packages it has. '
            . 'Read only: it changes nothing on the machines.',
            ['host' => ['type' => 'string', 'description' => 'optional: a machine name from the list'],
             'only' => ['type' => 'string', 'enum' => ['problems'], 'description' => 'optional: only the machines that are not ok or did not report for a day']], [],
            fn(array $a) => $this->state(trim((string)($a['host'] ?? '')), (string)($a['only'] ?? '') === 'problems'));
        $this->tools->register('infra_cve', "Known vulnerabilities (CVEs) on the user's machines, computed by their collector from each machine's packages and the Debian security tracker. "
            . 'Without a host: the totals and, per machine, its high and medium ones. With a host: all of them, each with the package, the installed version and the version '
            . 'that fixes it (or « no fix yet »). Read only: installing the fix is an update the user does.',
            ['host' => ['type' => 'string', 'description' => 'optional: a machine name']], [],
            fn(array $a) => $this->cve(trim((string)($a['host'] ?? ''))));
        $this->tools->register('infra_plan', "Prepare an action on the user's machines and show what it would change, without changing anything: it is simulated on each machine "
            . '(talixio-cli). Actions: security-upgrade (only the security fixes), upgrade (all pending updates, never a new package), restart (a systemd unit, give it as unit), '
            . 'reboot. Target one machine (host) or a group (group). Show the user the result, then call infra_execute with the plan id if they want it carried out: '
            . 'that asks for their approval. A plan expires after an hour.',
            ['action' => ['type' => 'string', 'enum' => ['security-upgrade', 'upgrade', 'restart', 'reboot']],
             'host' => ['type' => 'string', 'description' => 'a machine name (or group)'], 'group' => ['type' => 'string', 'description' => 'a group of machines (or host)'],
             'unit' => ['type' => 'string', 'description' => 'for restart: the systemd unit, e.g. caddy.service']], ['action'],
            fn(array $a) => $this->plan((string)$a['action'], trim((string)($a['host'] ?? '')), trim((string)($a['group'] ?? '')), trim((string)($a['unit'] ?? ''))));
        $this->tools->register('infra_execute', 'Carry out a plan made by infra_plan, exactly as it was shown (asks the user to approve first, always). A machine whose updates '
            . 'changed since the plan is left alone (make a new plan); a plan runs once.',
            ['plan' => ['type' => 'string', 'description' => 'the plan id infra_plan returned']], ['plan'],
            fn(array $a) => $this->execute(trim((string)$a['plan'])),
            fn(array $a) => $this->executeSummary(trim((string)$a['plan'])));
    }

    /** D-8: actions on the machines go through the talixio-cli API, set apart from the read-only collector. */
    public function actionsConfigured(): bool
    {
        return $this->app->cfg->infraCliUrl !== '' && $this->app->cfg->infraCliToken !== '';
    }

    /** Plans this assistant made: id => what it showed, its code and its expiry. The model passes the id only. */
    private function plans(): array
    {
        $p = json_decode($this->app->store->get('infra.plans', '{}'), true);
        return array_filter(is_array($p) ? $p : [], fn($x) => is_array($x) && (int)($x['expires'] ?? 0) > time() - 86400);
    }

    public function plan(string $action, string $host, string $group, string $unit = ''): string
    {
        if (!$this->actionsConfigured()) return 'Actions on the machines are not connected: set the talixio-cli address and an operator token in Settings → Connected accounts → Infrastructure.';
        if (($host === '') === ($group === '')) return 'error: give either host or group.';
        $body = ['action' => $action, 'target' => $host !== '' ? ['hosts' => [$host]] : ['group' => $group]];
        if ($action === 'restart') $body['arg'] = $unit;
        try {
            $d = $this->cli('POST', '/api/v1/actions/plan', $body);
        } catch (PrivacyBlocked $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return 'error: ' . $e->getMessage();
        }
        $id = (string)($d['id'] ?? '');
        if (!preg_match('/^[a-f0-9]{16}$/', $id)) return 'error: talixio-cli did not return a plan.';
        $what = $action . ($action === 'restart' ? ' ' . $unit : '') . ' on ' . ($host !== '' ? $host : 'group ' . $group);
        $lines = [];
        foreach ((array)($d['hosts'] ?? []) as $name => $h) {
            if (empty($h['reachable'])) { $lines[] = "- $name: unreachable, left out"; continue; }
            $c = is_array($h['changes'] ?? null) ? $h['changes'] : [];
            $lines[] = "- $name: " . ($c ? implode(', ', array_slice($c, 0, 25)) . (count($c) > 25 ? ', … (' . count($c) . ' in all)' : '') : 'nothing to do');
        }
        $summary = $what . ' (' . (int)($d['changes'] ?? 0) . ' change(s)):' . "
" . implode("
", $lines);
        $plans = $this->plans();
        $plans[$id] = ['summary' => $summary, 'confirm' => (string)($d['confirm'] ?? ''), 'expires' => time() + 3600];
        $this->app->store->set('infra.plans', json_encode(array_slice($plans, -50, null, true)));
        return "Plan $id, simulated, nothing changed yet: $summary
"
            . ((int)($d['changes'] ?? 0) > 0 ? 'To carry it out exactly like this, call infra_execute with plan ' . $id . ' (the user approves it; valid one hour).' : 'Nothing to carry out.');
    }

    /** What the user approves: the plan as it was shown, never the model's words. */
    public function executeSummary(string $id): string
    {
        $p = $this->plans()[$id] ?? null;
        return $p === null ? "Carry out plan $id on the machines (a plan this assistant did not make: it will be refused)"
            : 'Carry out on the machines: ' . $p['summary'];
    }

    public function execute(string $id): string
    {
        if (!$this->actionsConfigured()) return 'Actions on the machines are not connected.';
        $p = $this->plans()[$id] ?? null;
        if ($p === null) return 'error: no such plan made here. Make one with infra_plan.';
        try {
            $d = $this->cli('POST', '/api/v1/actions/' . $id . '/execute', ['confirm' => $p['confirm']]);
        } catch (PrivacyBlocked $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return 'error: ' . $e->getMessage();
        }
        $out = [];
        foreach ((array)($d['hosts'] ?? []) as $name => $h) $out[] = "- $name: " . ($h['outcome'] ?? '?') . (($h['outcome'] ?? '') === 'done' ? '' : ' (' . mb_substr((string)($h['detail'] ?? ''), -300) . ')');
        return 'Plan ' . $id . ' carried out' . ((int)($d['failed'] ?? 0) > 0 ? ', with ' . (int)$d['failed'] . ' machine(s) failing' : '') . ":
" . implode("
", $out);
    }

    /** One call to the talixio-cli API; its `data`. A refusal of the plan (expired, run, drift) comes back as its message. */
    private function cli(string $method, string $path, array $body): array
    {
        $c = $this->app->cfg;
        [$code, $raw] = Http::request($method, $c->infraCliUrl . $path, ['Authorization: Bearer ' . $c->infraCliToken, 'Content-Type: application/json', 'Accept: application/json'],
            json_encode($body, JSON_UNESCAPED_SLASHES), 1800);
        $d = json_decode($raw, true);
        if ($code === 401 || $code === 403) throw new \RuntimeException('talixio-cli refused the token (HTTP ' . $code . '): it needs the operator role, and to reach these machines (TALIXIO_INFRA_CLI_TOKEN).');
        if ($code === 500) throw new \RuntimeException('talixio-cli refused (HTTP 500): it accepts actions only on 127.0.0.1, so reach it through an SSH tunnel.');
        if ($code < 200 || $code >= 300 || !is_array($d)) throw new \RuntimeException(is_array($d) && isset($d['error']['message']) ? 'talixio-cli: ' . $d['error']['message'] : 'talixio-cli did not answer (HTTP ' . $code . ')');
        return is_array($d['data'] ?? null) ? $d['data'] : [];
    }

    public function cve(string $host = ''): string
    {
        if (!$this->configured()) return 'The infrastructure is not connected: set the collector address and a read token in Settings → Connected accounts → Infrastructure.';
        try {
            if ($host === '') {
                $d = $this->get('/api/v1/cve');
                $t = $d['totals'] ?? [];
                $out = [(int)($t['total'] ?? 0) . ' CVE(s) on ' . (int)($t['known'] ?? 0) . ' of ' . (int)($t['hosts'] ?? 0) . ' machine(s) with a known state, '
                    . (int)($t['fixable'] ?? 0) . ' with a fix available, ' . (int)($t['high'] ?? 0) . ' high.'];
                foreach ($d['hosts'] ?? [] as $h) {
                    if (empty($h['known'])) { $out[] = '- ' . ($h['hostname'] ?? '?') . ': unknown (' . ($h['reason'] ?? '') . ')'; continue; }
                    $s = $h['summary'] ?? [];
                    if ((int)($s['total'] ?? 0) === 0) continue;
                    $top = array_map(fn($f) => $f['cve'] . ' ' . $f['source'] . ($f['fixed'] ? ' (fix ' . $f['fixed'] . ')' : ' (no fix yet)'), array_slice($h['findings'] ?? [], 0, 5));
                    $out[] = '- ' . $h['hostname'] . ': ' . $s['total'] . ' (high ' . $s['high'] . ', fixable ' . $s['fixable'] . ')' . ($top ? ': ' . implode(', ', $top) : '');
                }
                return implode("\n", $out);
            }
            $h = $this->get('/api/v1/hosts/by-name/' . rawurlencode($host));
            $d = $this->get('/api/v1/hosts/' . (int)($h['id'] ?? 0) . '/cve');
            if (empty($d['known'])) return ($d['hostname'] ?? $host) . ': CVEs unknown (' . ($d['reason'] ?? '') . ').';
            $s = $d['summary'] ?? [];
            $out = [$d['hostname'] . ' (' . ($d['codename'] ?? '?') . '): ' . (int)($s['total'] ?? 0) . ' CVE(s), ' . (int)($s['fixable'] ?? 0) . ' with a fix available.'];
            foreach (array_slice($d['findings'] ?? [], 0, 40) as $f) {
                $out[] = '- ' . $f['urgency'] . ' ' . $f['cve'] . ': ' . $f['source'] . ' ' . $f['installed'] . ($f['fixed'] ? ' → fixed in ' . $f['fixed'] : ', no fix yet');
            }
            if (count($d['findings'] ?? []) > 40) $out[] = '… and ' . (count($d['findings']) - 40) . ' more.';
            return implode("\n", $out);
        } catch (PrivacyBlocked $e) {
            throw $e;
        } catch (\InvalidArgumentException) {
            return "No machine named « $host » reports to the collector. Call infra_state without a host for the list.";
        } catch (\RuntimeException $e) {
            return 'error: ' . $e->getMessage();
        }
    }

    /**
     * D-6: a health change pushed by the collector (talixio-monit AlertNotifier) to /api/infra/alert. Signed with
     * HMAC-SHA256 over the raw body (TALIXIO_INFRA_ALERT_SECRET, 16 characters at least): unsigned, badly signed,
     * older than 10 minutes or already seen (replayed) events are refused. A good one becomes a notification.
     * @return array{0:int,1:string} HTTP status, message
     */
    public function receiveAlert(string $body, string $signature, ?int $now = null): array
    {
        $secret = $this->app->cfg->infraAlertSecret;
        if (strlen($secret) < 16) return [404, 'not here'];
        if (!hash_equals('sha256=' . hash_hmac('sha256', $body, $secret), $signature)) return [403, 'bad signature'];
        $e = json_decode($body, true);
        $now ??= time();
        if (!is_array($e) || ($e['event'] ?? '') !== 'host.status_changed' || !is_string($e['hostname'] ?? null) || !is_numeric($e['at'] ?? null)) return [400, 'not an alert'];
        if (abs($now - (int)$e['at']) > 600) return [409, 'too old'];
        $seen = json_decode($this->app->store->get('infra.alerts.seen', '[]'), true) ?: [];
        $id = hash('sha256', $signature);
        if (in_array($id, $seen, true)) return [409, 'already received'];
        $this->app->store->set('infra.alerts.seen', json_encode(array_slice(array_merge($seen, [$id]), -200)));

        $host = mb_substr(preg_replace('/[^\w.\-]/u', '', $e['hostname']) ?? '', 0, 80);
        $to = strtoupper((string)($e['to'] ?? '?'));
        $from = $e['from'] !== null ? strtoupper((string)$e['from']) : null;
        $reasons = array_slice(array_map(fn($r) => mb_substr((string)$r, 0, 160), is_array($e['reasons'] ?? null) ? $e['reasons'] : []), 0, 5);
        $title = $to === 'OK' ? I18n::t($this->app, 'A machine is back to normal') : I18n::t($this->app, 'A machine needs attention');
        $text = $host . ': ' . ($from ?? 'new') . ' → ' . $to . ($reasons ? ' (' . implode('; ', $reasons) . ')' : '');
        if ($to === 'CRITICAL') $this->app->notifier()->notify($title, $text, level: 'internal', type: 'security');
        else $this->app->notifier()->notify($title, $text, level: 'internal', type: 'system');
        return [200, 'ok'];
    }

    /**
     * J2-2 (1.142.0): « état du parc » said or written, answered without the model: one sentence to hear, then after
     * « --- » a table card of the machines (the ones needing attention first) and a card of the CVEs. $names false
     * (a chat app below internal): the counts only, no machine named, no card.
     */
    public function spoken(bool $names): string
    {
        if (!$this->configured()) return I18n::t($this->app, 'The infrastructure is not connected: set the collector address and a read token in Settings → Connected accounts → Infrastructure.');
        try {
            $hosts = $this->get('/api/v1/hosts');
            $hosts = array_values(array_filter($hosts['hosts'] ?? $hosts, 'is_array'));
        } catch (PrivacyBlocked $e) {
            throw $e;
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            return I18n::t($this->app, 'The collector did not answer: {why}', ['why' => $e->getMessage()]);
        }
        if (!$hosts) return I18n::t($this->app, 'No machine reports to the collector yet.');
        $rows = [];
        $bad = [];
        foreach ($hosts as $h) {
            $status = strtoupper((string)($h['status'] ?? 'UNKNOWN'));
            $since = isset($h['seconds_since_report']) ? (int)$h['seconds_since_report'] : null;
            $problem = $status !== 'OK' || $since === null || $since > 86400;
            if ($problem) $bad[] = (string)($h['hostname'] ?? '?');
            $rows[] = [$problem ? 0 : 1, [(string)($h['hostname'] ?? '?'), (string)($h['group'] ?? ''), $status, self::ago($since)]];
        }
        usort($rows, fn($a, $b) => [$a[0], $a[1][0]] <=> [$b[0], $b[1][0]]);
        sort($bad);
        $say = !$bad ? I18n::t($this->app, '{n} machine(s), all fine.', ['n' => count($hosts)])
            : ($names ? I18n::t($this->app, '{n} machine(s), {bad} needing attention: {list}.', ['n' => count($hosts), 'bad' => count($bad), 'list' => implode(', ', array_slice($bad, 0, 4)) . (count($bad) > 4 ? ', …' : '')])
                      : I18n::t($this->app, '{n} machine(s), {bad} needing attention.', ['n' => count($hosts), 'bad' => count($bad)]));
        if (!$names) return $say;
        $cards = ["```card\n" . json_encode(['type' => 'table', 'title' => I18n::t($this->app, 'Your machines'),
            'columns' => [I18n::t($this->app, 'Machine name'), I18n::t($this->app, 'Machine group'), I18n::t($this->app, 'Machine health'), I18n::t($this->app, 'Last heard from')],
            'rows' => array_map(fn($r) => $r[1], array_slice($rows, 0, 60))], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n```"];
        try {
            $t = $this->get('/api/v1/cve')['totals'] ?? null;
            if (is_array($t)) $cards[] = "```card\n" . json_encode(['type' => 'number', 'title' => I18n::t($this->app, 'Known vulnerabilities (CVEs)'), 'value' => (int)($t['total'] ?? 0),
                'note' => I18n::t($this->app, '{fixable} with a fix available, {high} high', ['fixable' => (int)($t['fixable'] ?? 0), 'high' => (int)($t['high'] ?? 0)])], JSON_UNESCAPED_UNICODE) . "\n```";
        } catch (\RuntimeException | \InvalidArgumentException) {
            // an older collector without CVEs: the machines alone
        }
        return $say . "\n---\n" . implode("\n\n", $cards);
    }

    public static function isAsk(string $text): bool
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", mb_strtolower(trim($text)))));
        return (bool)preg_match("/^(?:talia[\\s,]*)?(?:l'?état du parc|état du parc|comment vont (?:mes|les) machines|quelles machines ont un problème|mes machines|le parc|how are my machines(?: doing)?|the fleet's state|machines state)$/u", $t);
    }

    public function configured(): bool
    {
        return $this->app->cfg->infraUrl !== '' && $this->app->cfg->infraToken !== '';
    }

    /** One GET on the collector's API; its `data`. */
    private function get(string $path): array
    {
        $c = $this->app->cfg;
        [$code, $body] = Http::request('GET', rtrim($c->infraUrl, '/') . $path, ['Authorization: Bearer ' . $c->infraToken, 'Accept: application/json'], null, 20);
        $d = json_decode($body, true);
        if ($code === 401 || $code === 403) throw new \RuntimeException('the collector refused the token (HTTP ' . $code . '): check TALIXIO_INFRA_TOKEN in Settings → Connected accounts → Infrastructure.');
        if ($code === 404) throw new \InvalidArgumentException('not found');
        if ($code < 200 || $code >= 300 || !is_array($d)) throw new \RuntimeException('the collector did not answer (HTTP ' . $code . ')');
        return is_array($d['data'] ?? null) ? $d['data'] : [];
    }

    public function state(string $host = '', bool $problemsOnly = false): string
    {
        if (!$this->configured()) return 'The infrastructure is not connected: set the collector address and a read token in Settings → Connected accounts → Infrastructure.';
        try {
            return $host === '' ? $this->fleet($problemsOnly) : $this->host($host);
        } catch (PrivacyBlocked $e) {
            throw $e;
        } catch (\InvalidArgumentException) {
            return "No machine named « $host » reports to the collector. Call infra_state without a host for the list.";
        } catch (\RuntimeException $e) {
            return 'error: ' . $e->getMessage();
        }
    }

    private static function ago(?int $seconds): string
    {
        if ($seconds === null || $seconds >= PHP_INT_MAX / 2) return 'never reported';
        return match (true) {
            $seconds < 120 => 'just now', $seconds < 7200 => intdiv($seconds, 60) . ' min ago',
            $seconds < 172800 => intdiv($seconds, 3600) . ' h ago', default => intdiv($seconds, 86400) . ' days ago',
        };
    }

    private function fleet(bool $problemsOnly): string
    {
        $hosts = $this->get('/api/v1/hosts');
        $hosts = $hosts['hosts'] ?? $hosts; // the list, bare or wrapped
        if (!$hosts) return 'No machine reports to the collector yet.';
        $lines = [];
        $bad = 0;
        foreach ($hosts as $h) {
            if (!is_array($h)) continue;
            $status = strtoupper((string)($h['status'] ?? 'UNKNOWN'));
            $since = isset($h['seconds_since_report']) ? (int)$h['seconds_since_report'] : null;
            $stale = $since === null || $since > 86400;
            $problem = $status !== 'OK' || $stale;
            $bad += $problem ? 1 : 0;
            if ($problemsOnly && !$problem) continue;
            $lines[] = '- ' . ($h['hostname'] ?? '?') . ' (' . ($h['group'] ?? 'no group') . '): ' . $status . ', last report ' . self::ago($since);
        }
        $head = count($hosts) . ' machine(s), ' . $bad . ' needing attention (not OK, or no report for a day).';
        return $head . ($lines ? "\n" . implode("\n", $lines) : '');
    }

    private function host(string $name): string
    {
        $h = $this->get('/api/v1/hosts/by-name/' . rawurlencode($name));
        $id = (int)($h['id'] ?? 0);
        $out = [($h['hostname'] ?? $name) . ' (' . ($h['group'] ?? 'no group') . '): ' . strtoupper((string)($h['status'] ?? 'UNKNOWN'))
            . ', last report ' . self::ago(isset($h['seconds_since_report']) ? (int)$h['seconds_since_report'] : null) . '.'];
        $state = null;
        $at = null;
        if ($id > 0) {
            $hist = $this->get("/api/v1/hosts/$id/history?limit=60");
            foreach ($hist['history'] ?? $hist['entries'] ?? $hist as $e) { // newest first: the latest daily state
                $raw = is_array($e) ? ($e['raw_data'] ?? null) : null;
                $inner = is_array($raw) ? ($raw['data'] ?? $raw) : null;
                $s = $inner['modules']['monit']['tasks']['state']['metrics'] ?? null;
                if (is_array($s)) { $state = $s; $at = $e['collected_at'] ?? null; break; }
            }
        }
        if ($state === null) {
            $out[] = 'Its detailed state (packages, updates, services, backup) has not been reported yet: it needs talixio-core and talixio-monit with the « state » task (talixio-debian D-3).';
            return implode("\n", $out);
        }
        $os = $state['os'] ?? [];
        $out[] = 'Debian ' . ($os['debian_version'] ?? $os['version'] ?? '?') . ' (' . ($os['codename'] ?? '?') . '), ' . (int)($state['packages_count'] ?? 0) . ' packages; state of ' . ($at ?? 'unknown date') . '.';
        $updates = is_array($state['updates'] ?? null) ? $state['updates'] : [];
        $sec = array_values(array_filter($updates, fn($u) => !empty($u['security'])));
        $out[] = count($updates) . ' update(s) pending, ' . count($sec) . ' for security'
            . ($sec ? ': ' . implode(', ', array_map(fn($u) => ($u['package'] ?? '?') . ' ' . ($u['from'] ?? '?') . ' → ' . ($u['to'] ?? '?'), array_slice($sec, 0, 15))) . (count($sec) > 15 ? ', …' : '') : '') . '.';
        $failed = is_array($state['failed_services'] ?? null) ? $state['failed_services'] : [];
        $out[] = $failed ? 'Failed services: ' . implode(', ', $failed) . '.' : 'No failed service.';
        $reboot = $state['reboot'] ?? [];
        $out[] = !empty($reboot['required']) ? 'It must reboot' . (!empty($reboot['packages']) ? ' (for ' . implode(', ', $reboot['packages']) . ')' : '') . '.' : 'No reboot needed.';
        $b = $state['backup'] ?? [];
        $out[] = empty($b['known']) ? 'Backup: unknown (talixio-backup does not report on this machine).'
            : (($b['status'] ?? 'success') !== 'success' ? 'Backup: the last run ' . $b['status'] . '.' : 'Backup: last success ' . ($b['age_hours'] ?? '?') . ' h ago.');
        return implode("\n", $out);
    }
}
