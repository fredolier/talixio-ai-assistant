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
    /** Seconds talixio-cli has to simulate or carry out an action, and to answer a read. */
    private const ACT_WAIT = 1800;
    private const READ_WAIT = 45;
    private const NAMES_A_LINE = 8;
    /** What the card of a spoken update shows: characters in a cell, rows. */
    private const CELL = 300;
    private const ROWS = 40;
    /** The history entries read for a machine's daily state: its 5-minute pushes come between two. */
    private const HISTORY = 60;

    public function __construct(private Tools $tools, private App $app) {}

    public function register(): void
    {
        $this->tools->register('infra_state', "The state of the user's machines (servers, containers, VMs), from their monitoring collector (talixio-monit). "
            . 'Without a host: one line per machine (group, health, when it last reported). With a host (its name): its Debian release, pending updates '
            . '(the security ones first: each is a fix for known vulnerabilities), failed services, whether it must reboot, its last backup and how many packages it has. '
            . 'Read only: it changes nothing on the machines.',
            ['host' => ['type' => 'string', 'description' => 'optional: a machine name from the list'],
             'only' => ['type' => 'string', 'enum' => ['problems', 'backups'], 'description' => 'optional: problems, only the machines that are not ok or did not report for a day; backups, what is wrong with the backups and why (a failed copy, a backup disk that is not mounted, a copy too old)'],
             'fleet' => $this->fleetParam()], [],
            fn(array $a) => ($a['only'] ?? '') === 'backups' && $this->configured() ? $this->app->backupWatch()->spoken(trim((string)($a['host'] ?? '')), true, self::fleetArg($a))
                : $this->state(trim((string)($a['host'] ?? '')), (string)($a['only'] ?? '') === 'problems', self::fleetArg($a)));
        $this->tools->register('infra_cve', "Known vulnerabilities (CVEs) on the user's machines, computed by their collector from each machine's packages and the Debian security tracker. "
            . 'Without a host: the totals and, per machine, its high and medium ones. With a host: all of them, each with the package, the installed version and the version '
            . 'that fixes it (or « no fix yet »). Read only: installing the fix is an update the user does.',
            ['host' => ['type' => 'string', 'description' => 'optional: a machine name'], 'fleet' => $this->fleetParam()], [],
            fn(array $a) => $this->cve(trim((string)($a['host'] ?? '')), self::fleetArg($a)));
        $this->tools->register('infra_plan', "Prepare an action on the user's machines and show what it would change, without changing anything: it is simulated on each machine "
            . '(talixio-cli). Actions: security-upgrade (only the security fixes), upgrade (all pending updates, never a new package), restart (a systemd unit, give it as unit), '
            . 'reboot, backup-protect (one machine that is in no backup yet: what would be saved and what would not, then its first copy; it only adds). '
            . 'Target one machine (host) or a group (group). Show the user the result, then call infra_execute with the plan id if they want it carried out: '
            . 'that asks for their approval. A plan expires after an hour.',
            ['action' => ['type' => 'string', 'enum' => ['security-upgrade', 'upgrade', 'restart', 'reboot', BackupProtect::ACTION]],
             'host' => ['type' => 'string', 'description' => 'a machine name (or group)'], 'group' => ['type' => 'string', 'description' => 'a group of machines (or host)'],
             'unit' => ['type' => 'string', 'description' => 'for restart: the systemd unit, e.g. caddy.service'], 'fleet' => $this->fleetParam()], ['action'],
            fn(array $a) => $this->plan((string)$a['action'], trim((string)($a['host'] ?? '')), trim((string)($a['group'] ?? '')), trim((string)($a['unit'] ?? '')), self::fleetArg($a)));
        $this->tools->register('infra_execute', 'Carry out a plan made by infra_plan, exactly as it was shown (asks the user to approve first, always). A machine whose updates '
            . 'changed since the plan is left alone (make a new plan); a plan runs once.',
            ['plan' => ['type' => 'string', 'description' => 'the plan id infra_plan returned']], ['plan'],
            fn(array $a) => $this->execute(trim((string)$a['plan'])),
            fn(array $a) => $this->executeSummary(trim((string)$a['plan'])));
    }

    /**
     * D-11: the fleets, one talixio-debian installation each (the user's own, each client's). The settings' collector is
     * the first one, named TALIXIO_INFRA_FLEET (« main » when empty); TALIXIO_INFRA_FLEETS adds the others.
     * @return array<string, array{url: string, token: string, alert_secret: string, cli_url: string, cli_token: string}>
     */
    public function fleets(): array
    {
        $c = $this->app->cfg;
        $out = [];
        if ($c->infraUrl !== '' && $c->infraToken !== '') {
            $out[$c->infraFleet !== '' ? $c->infraFleet : 'main'] = ['url' => rtrim($c->infraUrl, '/'), 'token' => $c->infraToken,
                'alert_secret' => $c->infraAlertSecret, 'cli_url' => rtrim($c->infraCliUrl, '/'), 'cli_token' => $c->infraCliToken];
        } elseif ($c->infraCliUrl !== '' && $c->infraCliToken !== '' || strlen($c->infraAlertSecret) >= 16) {
            // actions or alerts without the collector: still a fleet, its reads say they are not connected
            $out[$c->infraFleet !== '' ? $c->infraFleet : 'main'] = ['url' => '', 'token' => '', 'alert_secret' => $c->infraAlertSecret,
                'cli_url' => rtrim($c->infraCliUrl, '/'), 'cli_token' => $c->infraCliToken];
        }
        foreach ($c->infraFleets as $name => $f) $out[$name] ??= $f;
        return $out;
    }

    /** The fleets the model may name, said in the tools' parameter (registered once the settings are read). */
    private function fleetParam(): array
    {
        $names = array_keys($this->fleets());
        return ['type' => 'string', 'description' => count($names) > 1
            ? 'optional: which fleet (' . implode(', ', $names) . '); without it, ' . $names[0] . (count($names) > 1 ? ' for actions, all fleets for reads' : '')
            : 'optional: which fleet, when the user has several'];
    }

    private static function fleetArg(array $a): string
    {
        return strtolower(trim((string)($a['fleet'] ?? '')));
    }

    /** @return array{0: string, 1: array}|string the fleet's name and settings, or why not */
    private function pick(string $fleet, bool $forActions = false): array|string
    {
        $all = $this->fleets();
        if ($fleet !== '') {
            return isset($all[$fleet]) ? [$fleet, $all[$fleet]] : "error: no fleet named « $fleet ». Fleets: " . (implode(', ', array_keys($all)) ?: 'none') . '.';
        }
        if ($forActions) {
            $acting = array_filter($all, fn($f) => $f['cli_url'] !== '' && $f['cli_token'] !== '');
            if (count($acting) > 1) return 'error: say which fleet (' . implode(', ', array_keys($acting)) . ').';
            if ($acting) return [array_key_first($acting), reset($acting)];
        }
        return $all ? [array_key_first($all), reset($all)] : 'error: no fleet.';
    }

    /** D-8: actions on the machines go through the talixio-cli API, set apart from the read-only collector. */
    public function actionsConfigured(string $fleet = ''): bool
    {
        $p = $this->pick($fleet, true);
        return is_array($p) && $p[1]['cli_url'] !== '' && $p[1]['cli_token'] !== '';
    }

    /** Plans this assistant made: id => what it showed, its code and its expiry. The model passes the id only. */
    private function plans(): array
    {
        $p = json_decode($this->app->store->get('infra.plans', '{}'), true);
        return array_filter(is_array($p) ? $p : [], fn($x) => is_array($x) && (int)($x['expires'] ?? 0) > time() - 86400);
    }

    public function plan(string $action, string $host, string $group, string $unit = '', string $fleet = ''): string
    {
        $p = $this->simulate($action, $host, $group, $unit, $fleet);
        if (is_string($p)) return $p;
        return "Plan {$p['id']}, simulated, nothing changed yet: {$p['summary']}
"
            . ($p['changes'] > 0 ? 'To carry it out exactly like this, call infra_execute with plan ' . $p['id'] . ' (the user approves it; valid one hour).' : 'Nothing to carry out.');
    }

    /** @return array{id: string, summary: string, changes: int, hosts: array<string, array>}|string the plan, kept for infra_execute, or why there is none */
    public function simulate(string $action, string $host, string $group, string $unit = '', string $fleet = ''): array|string
    {
        $p = $this->pick($fleet, true);
        if (is_string($p)) return $p;
        [$fleet, $f] = $p;
        if (!$this->actionsConfigured($fleet)) return 'Actions on the machines are not connected: set the talixio-cli address and an operator token in Settings → Connected accounts → Infrastructure.';
        if (($host === '') === ($group === '')) return 'error: give either host or group.';
        $body = ['action' => $action, 'target' => $host !== '' ? ['hosts' => [$host]] : ['group' => $group]];
        if ($action === 'restart') $body['arg'] = $unit;
        try {
            $d = $this->cli($f, 'POST', '/api/v1/actions/plan', $body);
        } catch (PrivacyBlocked $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return 'error: ' . $e->getMessage();
        }
        $id = (string)($d['id'] ?? '');
        if (!preg_match('/^[a-f0-9]{16}$/', $id)) return 'error: talixio-cli did not return a plan.';
        $what = $action . ($action === 'restart' ? ' ' . $unit : '') . ' on ' . ($host !== '' ? $host : 'group ' . $group)
            . (count($this->fleets()) > 1 ? ' (fleet ' . $fleet . ')' : '');
        $lines = $first = $read = [];
        foreach ((array)($d['hosts'] ?? []) as $name => $h) {
            if (empty($h['reachable'])) { $lines[] = "- $name: " . (is_string($h['error'] ?? null) && $h['error'] !== '' ? 'left out: ' . self::oneLine($h['error']) : 'unreachable, left out'); continue; }
            $c = is_array($h['changes'] ?? null) ? array_map(fn($x) => self::oneLine($x), $h['changes']) : [];
            $lines[] = "- $name: " . ($c ? implode(', ', array_slice($c, 0, 25)) . (count($c) > 25 ? ', … (' . count($c) . ' in all)' : '') : 'nothing to do');
            if (!isset($h['repositories'])) continue;
            $names = self::openedFor($h['repositories']);
            if ($names === null) return 'error: talixio-cli says that other machines are concerned, in a form this assistant does not know. Update the assistant, or carry this out in the console.';
            $read = array_merge($read, $names);
            // a few per line: a card shows a line whole
            foreach (array_chunk($names, self::NAMES_A_LINE) as $some) $first[] = "- $name: then reads the backup password on " . implode(', ', $some) . " and gives it to $name, to open their backups again";
            $first = array_merge($first, self::stillLocked((string)$name, $h['repositories']['left'] ?? null, $h['repositories']['error'] ?? null));
        }
        $lines = array_merge($first, $lines); // what reaches other machines comes first: a small screen cuts the end
        $reads = count(array_unique($read));
        // on the first line: it is all that is read aloud when Talia asks for the approval
        $summary = $what . ' (' . (int)($d['changes'] ?? 0) . ' change(s))' . ($reads > 0 ? ", then reads the backup password of $reads machine(s)" : '') . ':' . "
" . implode("
", $lines);
        $hosts = array_filter((array)($d['hosts'] ?? []), 'is_array');
        $plans = $this->plans();
        $plans[$id] = ['summary' => $summary, 'confirm' => (string)($d['confirm'] ?? ''), 'expires' => time() + 3600, 'fleet' => $fleet, 'action' => $action, 'reads' => $reads,
            'approve' => $action === BackupProtect::ACTION ? $this->app->backupProtect()->approval($hosts) : ''];
        $this->app->store->set('infra.plans', json_encode(array_slice($plans, -50, null, true)));
        return ['id' => $id, 'summary' => $summary, 'changes' => (int)($d['changes'] ?? 0), 'hosts' => $hosts];
    }

    /**
     * 1.321.1 (talixio-cli 1.60.0): updating a backup server locks the backups it keeps. To open them again talixio-cli reads
     * the password of each on its machine: other machines are reached, so the approval names every one of them.
     * @return ?list<string> null: not a list of machines, so nothing true could be asked
     */
    private static function openedFor(mixed $repositories): ?array
    {
        $open = is_array($repositories) ? ($repositories['open'] ?? null) : null;
        if (!is_array($open)) return null;
        $names = [];
        foreach ($open as $o) {
            $name = is_array($o) ? ($o['machine'] ?? null) : null;
            if (!is_string($name) || self::oneLine($name) === '') return null;
            $names[] = self::oneLine($name);
        }
        return $names;
    }

    /** The backups that no one opens again: they go on, but old ones are no longer cleaned up nor checked. @return list<string> */
    private static function stillLocked(string $server, mixed $left, mixed $error): array
    {
        $out = [];
        foreach (array_filter(is_array($left) ? $left : [], 'is_array') as $l) {
            $out[] = "- $server: the backups of " . self::oneLine($l['machine'] ?? null) . ' stay locked: ' . self::oneLine($l['why'] ?? null);
        }
        if (is_string($error)) $out[] = "- $server: the backups it keeps stay locked: " . self::oneLine($error);
        return $out;
    }

    /** A text from another machine, on one line: it must not pass for a line of the plan. */
    private static function oneLine(mixed $text, int $max = 400): string
    {
        if (!is_string($text)) return '?';
        $line = trim((string)preg_replace('/\p{C}+/u', ' ', mb_scrub($text)));
        return mb_strlen($line) > $max ? mb_substr($line, 0, $max) . ' …' : $line;
    }

    /** How an action went, by its end: that is where the reason is. */
    private static function end(string $detail): string
    {
        return (mb_strlen($detail) > 300 ? '… ' : '') . self::oneLine(mb_substr($detail, -300));
    }

    /** What the user approves: the plan as it was shown, never the model's words. */
    public function executeSummary(string $id): string
    {
        $p = $this->plans()[$id] ?? null;
        return $p === null ? "Carry out plan $id on the machines (a plan this assistant did not make: it will be refused)"
            : (($p['approve'] ?? '') ?: 'Carry out on the machines: ' . $p['summary']);
    }

    public function execute(string $id): string
    {
        $p = $this->plans()[$id] ?? null;
        if ($p === null) return 'error: no such plan made here. Make one with infra_plan.';
        $fleet = (string)($p['fleet'] ?? '');
        $f = $this->fleets()[$fleet] ?? ($fleet === '' ? (is_array($x = $this->pick('', true)) ? $x[1] : null) : null);
        if ($f === null || $f['cli_url'] === '' || $f['cli_token'] === '') return 'Actions on the machines are not connected' . ($fleet !== '' ? " for fleet $fleet" : '') . '.';
        try {
            $d = $this->cli($f, 'POST', '/api/v1/actions/' . $id . '/execute', ['confirm' => $p['confirm']]);
        } catch (PrivacyBlocked $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return 'error: ' . $e->getMessage();
        }
        if (($p['action'] ?? '') === BackupProtect::ACTION) return $this->app->backupProtect()->carriedOut(array_filter((array)($d['hosts'] ?? []), 'is_array'), $fleet);
        $out = [];
        foreach ((array)($d['hosts'] ?? []) as $name => $h) {
            $out[] = "- $name: " . ($h['outcome'] ?? '?') . (($h['outcome'] ?? '') === 'done' ? '' : ' (' . self::end((string)($h['detail'] ?? '')) . ')');
            $out = array_merge($out, self::stillLocked((string)$name, $h['repositories']['locked'] ?? null, $h['repositories']['error'] ?? null));
        }
        return 'Plan ' . $id . ' carried out' . ((int)($d['failed'] ?? 0) > 0 ? ', with ' . (int)$d['failed'] . ' machine(s) failing' : '') . ":
" . implode("
", $out);
    }

    /** The fleets whose machines can be acted on, one of them when it is named. @return list<string> */
    public function acting(string $only = ''): array
    {
        return array_keys(array_filter($this->fleets(), fn($f, $name) => $f['cli_url'] !== '' && $f['cli_token'] !== '' && ($only === '' || $only === (string)$name), ARRAY_FILTER_USE_BOTH));
    }

    /** The fleets whose collector can be read, one of them when it is named. @return list<string> */
    public function collecting(string $only = ''): array
    {
        return array_values(array_filter(array_map('strval', array_keys($this->readable())), fn($name) => $only === '' || $only === $name));
    }

    /** Something read from a fleet's collector; its `data`. An InvalidArgumentException: this collector does not have it. */
    public function collected(string $fleet, string $path): array
    {
        return $this->get($this->readable()[$fleet] ?? throw new \RuntimeException("The collector is not connected for fleet $fleet."), $path);
    }

    /** Something read from a fleet's talixio-cli; its `data`. A RuntimeException says why not. */
    public function read(string $fleet, string $path): array
    {
        $f = $this->fleets()[$fleet] ?? null;
        if ($f === null || $f['cli_url'] === '' || $f['cli_token'] === '') throw new \RuntimeException("Actions on the machines are not connected for fleet $fleet.");
        return $this->cli($f, 'GET', $path, null, self::READ_WAIT);
    }

    /** One call to the talixio-cli API; its `data`. A refusal of the plan (expired, run, drift) comes back as its message. */
    private function cli(array $f, string $method, string $path, ?array $body, int $wait = self::ACT_WAIT): array
    {
        [$code, $raw] = Http::request($method, $f['cli_url'] . $path, ['Authorization: Bearer ' . $f['cli_token'], 'Content-Type: application/json', 'Accept: application/json'],
            $body === null ? null : json_encode($body, JSON_UNESCAPED_SLASHES), $wait);
        $d = json_decode($raw, true);
        if ($code === 401 || $code === 403) throw new \RuntimeException('talixio-cli refused the token (HTTP ' . $code . '): it needs the operator role, and to reach these machines (TALIXIO_INFRA_CLI_TOKEN).');
        if ($code === 500) throw new \RuntimeException('talixio-cli refused (HTTP 500): it accepts actions only on 127.0.0.1, so reach it through an SSH tunnel.');
        if ($code < 200 || $code >= 300 || !is_array($d)) throw new \RuntimeException(is_array($d) && isset($d['error']['message']) ? 'talixio-cli: ' . $d['error']['message'] : 'talixio-cli did not answer (HTTP ' . $code . ')');
        return is_array($d['data'] ?? null) ? $d['data'] : [];
    }

    public function cve(string $host = '', string $fleet = ''): string
    {
        return $this->acrossFleets($fleet, $host, fn(array $f) => $this->cveOne($f, $host));
    }

    private function cveOne(array $f, string $host): string
    {
        if ($host === '') {
            $d = $this->get($f, '/api/v1/cve');
            $t = $d['totals'] ?? [];
            $out = [(int)($t['total'] ?? 0) . ' CVE(s) on ' . (int)($t['known'] ?? 0) . ' of ' . (int)($t['hosts'] ?? 0) . ' machine(s) with a known state, '
                . (int)($t['fixable'] ?? 0) . ' with a fix available, ' . (int)($t['high'] ?? 0) . ' high.'];
            foreach ($d['hosts'] ?? [] as $h) {
                if (empty($h['known'])) { $out[] = '- ' . ($h['hostname'] ?? '?') . ': unknown (' . ($h['reason'] ?? '') . ')'; continue; }
                $s = $h['summary'] ?? [];
                if ((int)($s['total'] ?? 0) === 0) continue;
                $top = array_map(fn($x) => $x['cve'] . ' ' . $x['source'] . ($x['fixed'] ? ' (fix ' . $x['fixed'] . ')' : ' (no fix yet)'), array_slice($h['findings'] ?? [], 0, 5));
                $out[] = '- ' . $h['hostname'] . ': ' . $s['total'] . ' (high ' . $s['high'] . ', fixable ' . $s['fixable'] . ')' . ($top ? ': ' . implode(', ', $top) : '');
            }
            return implode("\n", $out);
        }
        $h = $this->get($f, '/api/v1/hosts/by-name/' . rawurlencode($host));
        $d = $this->get($f, '/api/v1/hosts/' . (int)($h['id'] ?? 0) . '/cve');
        if (empty($d['known'])) return ($d['hostname'] ?? $host) . ': CVEs unknown (' . ($d['reason'] ?? '') . ').';
        $s = $d['summary'] ?? [];
        $out = [$d['hostname'] . ' (' . ($d['codename'] ?? '?') . '): ' . (int)($s['total'] ?? 0) . ' CVE(s), ' . (int)($s['fixable'] ?? 0) . ' with a fix available.'];
        foreach (array_slice($d['findings'] ?? [], 0, 40) as $x) {
            $out[] = '- ' . $x['urgency'] . ' ' . $x['cve'] . ': ' . $x['source'] . ' ' . $x['installed'] . ($x['fixed'] ? ' → fixed in ' . $x['fixed'] : ', no fix yet');
        }
        if (count($d['findings'] ?? []) > 40) $out[] = '… and ' . (count($d['findings']) - 40) . ' more.';
        return implode("\n", $out);
    }

    /**
     * D-6: a health change pushed by the collector (talixio-monit AlertNotifier) to /api/infra/alert. Signed with
     * HMAC-SHA256 over the raw body (TALIXIO_INFRA_ALERT_SECRET, 16 characters at least): unsigned, badly signed,
     * older than 10 minutes or already seen (replayed) events are refused. A good one becomes a notification.
     * @return array{0:int,1:string} HTTP status, message
     */
    public function receiveAlert(string $body, string $signature, ?int $now = null): array
    {
        // D-11: each fleet signs with its own secret; the one that verifies says which fleet the alert is from
        $secrets = array_filter(array_map(fn($f) => $f['alert_secret'], $this->fleets()), fn($x) => strlen($x) >= 16);
        if (!$secrets) return [404, 'not here'];
        $fleet = null;
        foreach ($secrets as $name => $secret) {
            if (hash_equals('sha256=' . hash_hmac('sha256', $body, $secret), $signature)) { $fleet = (string)$name; break; }
        }
        if ($fleet === null) return [403, 'bad signature'];
        $e = json_decode($body, true);
        if (is_array($e) && isset($e['fleet']) && $e['fleet'] !== $fleet) return [400, 'signed by another fleet'];
        $now ??= time();
        if (!is_array($e) || ($e['event'] ?? '') !== 'host.status_changed' || !is_string($e['hostname'] ?? null) || !is_numeric($e['at'] ?? null)) return [400, 'not an alert'];
        if (abs($now - (int)$e['at']) > 600) return [409, 'too old'];
        $seen = json_decode($this->app->store->get('infra.alerts.seen', '[]'), true) ?: [];
        $id = hash('sha256', $signature);
        if (in_array($id, $seen, true)) return [409, 'already received'];
        $this->app->store->set('infra.alerts.seen', json_encode(array_slice(array_merge($seen, [$id]), -200)));

        $host = mb_substr(preg_replace('/[^\w.\-]/u', '', $e['hostname']) ?? '', 0, 80);
        $to = strtoupper((string)($e['to'] ?? '?'));
        $from = isset($e['from']) ? strtoupper((string)$e['from']) : null;
        $reasons = array_slice(array_map(fn($r) => mb_substr((string)$r, 0, 160), is_array($e['reasons'] ?? null) ? $e['reasons'] : []), 0, 5);
        $title = $to === 'OK' ? I18n::t($this->app, 'A machine is back to normal') : I18n::t($this->app, 'A machine needs attention');
        $text = (count($this->fleets()) > 1 ? '[' . $fleet . '] ' : '') . $host . ': ' . ($from ?? 'new') . ' → ' . $to . ($reasons ? ' (' . implode('; ', $reasons) . ')' : '');
        if ($to === 'CRITICAL') {
            $this->app->notifier()->notify($title, $text, level: 'internal', type: 'security');
            $this->app->infraTeam()->onAlert($fleet, $host, $from ?? 'new', $to, $reasons, $now); // 1.209.0 (J5-1): the team investigates, if on
        }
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
        try { $m = $this->machines(); } catch (PrivacyBlocked $e) { throw $e; } catch (\RuntimeException $e) { return $e->getMessage(); }
        ['bad' => $bad, 'rows' => $rows] = $m;
        if (!$rows) return I18n::t($this->app, 'No machine reports to the collector yet.');
        $say = !$bad ? I18n::t($this->app, '{n} machine(s), all fine.', ['n' => count($rows)])
            : ($names ? I18n::t($this->app, '{n} machine(s), {bad} needing attention: {list}.', ['n' => count($rows), 'bad' => count($bad), 'list' => implode(', ', array_slice($bad, 0, 4)) . (count($bad) > 4 ? ', …' : '')])
                      : I18n::t($this->app, '{n} machine(s), {bad} needing attention.', ['n' => count($rows), 'bad' => count($bad)]));
        if (!$names) return $say;
        $cards = ["```card\n" . json_encode(['type' => 'table', 'title' => I18n::t($this->app, 'Your machines'),
            'columns' => $m['columns'],
            'rows' => array_slice($rows, 0, 60)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n```"];
        try {
            $t = $this->cveTotals();
            if (is_array($t)) $cards[] = "```card\n" . json_encode(['type' => 'number', 'title' => I18n::t($this->app, 'Known vulnerabilities (CVEs)'), 'value' => (int)($t['total'] ?? 0),
                'note' => I18n::t($this->app, '{fixable} with a fix available, {high} high', ['fixable' => (int)($t['fixable'] ?? 0), 'high' => (int)($t['high'] ?? 0)])], JSON_UNESCAPED_UNICODE) . "\n```";
        } catch (\RuntimeException | \InvalidArgumentException) {
            // an older collector without CVEs: the machines alone
        }
        return $say . "\n---\n" . implode("\n\n", $cards);
    }

    /**
     * 1.238.0: every machine of every fleet that can be read, those needing attention first, as the rows of a table.
     * @return array{columns: list<string>, rows: list<list<string>>, bad: list<string>}
     */
    public function machines(): array
    {
        if (!$this->configured()) throw new \RuntimeException(I18n::t($this->app, 'The infrastructure is not connected: set the collector address and a read token in Settings → Connected accounts → Infrastructure.'));
        $readable = $this->readable();
        $many = count($readable) > 1;
        $rows = $bad = [];
        foreach ($readable as $name => $f) {
            try {
                $got = $this->get($f, '/api/v1/hosts');
            } catch (PrivacyBlocked $e) {
                throw $e;
            } catch (\RuntimeException | \InvalidArgumentException $e) {
                throw new \RuntimeException(I18n::t($this->app, 'The collector did not answer: {why}', ['why' => ($many ? $name . ': ' : '') . $e->getMessage()]));
            }
            foreach (array_filter($got['hosts'] ?? $got, 'is_array') as $h) {
                $status = strtoupper((string)($h['status'] ?? 'UNKNOWN'));
                $since = isset($h['seconds_since_report']) ? (int)$h['seconds_since_report'] : null;
                $problem = $status !== 'OK' || $since === null || $since > 86400;
                if ($problem) $bad[] = (string)($h['hostname'] ?? '?');
                $row = [(string)($h['hostname'] ?? '?'), (string)($h['group'] ?? ''), $status, $this->since($since)];
                $rows[] = [$problem ? 0 : 1, $many ? [$name, ...$row] : $row];
            }
        }
        usort($rows, fn($a, $b) => [$a[0], $a[1][0]] <=> [$b[0], $b[1][0]]);
        sort($bad);
        return ['columns' => [...($many ? [I18n::t($this->app, 'Machine fleet')] : []), I18n::t($this->app, 'Machine name'), I18n::t($this->app, 'Machine group'), I18n::t($this->app, 'Machine health'), I18n::t($this->app, 'Last heard from')],
            'rows' => array_column($rows, 1), 'bad' => $bad];
    }

    /** @return ?array{total:int, fixable:int, high:int} over every fleet; null from a collector that does not say them */
    public function cveTotals(): ?array
    {
        if (!$this->configured()) throw new \RuntimeException(I18n::t($this->app, 'The infrastructure is not connected: set the collector address and a read token in Settings → Connected accounts → Infrastructure.'));
        $t = null;
        foreach ($this->readable() as $f) {
            $one = $this->get($f, '/api/v1/cve')['totals'] ?? null;
            if (!is_array($one)) continue;
            $t ??= ['total' => 0, 'fixable' => 0, 'high' => 0];
            foreach (['total', 'fixable', 'high'] as $k) $t[$k] += (int)($one[$k] ?? 0);
        }
        return $t;
    }

    private function readable(): array { return array_filter($this->fleets(), fn($f) => $f['url'] !== '' && $f['token'] !== ''); }

    /** D-12: « quelles CVE critiques ? » (the tracker's « high » is the top urgency), said or written. */
    public static function cveAsk(string $text): bool
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", mb_strtolower(trim($text)))));
        return (bool)preg_match("/^(?:talia[\\s,]*)?(?:quelles? (?:sont les )?(?:cve|failles)(?: de sécurité)?(?: critiques| graves| importantes| élevées)|(?:les )?(?:cve|failles) critiques|(?:which|what are the) critical cves|critical cves)(?: (?:sur|de) (?:mes|les) machines| du parc)?$/u", $t);
    }

    /**
     * D-12: « mets à jour le groupe web », « applique les correctifs de sécurité sur la machine pve3-caddy », with
     * optionally « du parc client-a ». A group or a machine must be named (« groupe », « machine », « serveur »), so
     * « mets à jour le site » is not taken for it.
     * @return ?array{action: string, host: string, group: string, fleet: string}
     */
    public static function parseUpdate(string $text): ?array
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", mb_strtolower(trim($text)))));
        $t = (string)preg_replace('/^talia[\s,]*/u', '', $t);
        $fleet = '';
        if (preg_match('/^(.*?) (?:du|sur le|dans le) parc ([a-z0-9][a-z0-9_-]{0,31})$/u', $t, $m)) { $t = $m[1]; $fleet = $m[2]; }
        if (preg_match('/^(?:mets|met|mettre|fais la mise) à jour (?:de )?(?:(le groupe|la machine|le serveur) )([a-z0-9][a-z0-9._-]{0,62})$/u', $t, $m)) $action = 'upgrade';
        elseif (preg_match('/^(?:applique|installe|passe) les (?:correctifs|mises à jour) de sécurité (?:sur|à|au|du|de) (?:(le groupe|la machine|le serveur) )([a-z0-9][a-z0-9._-]{0,62})$/u', $t, $m)) $action = 'security-upgrade';
        elseif (preg_match('/^update (?:(the group|group|machine|the machine|server) )([a-z0-9][a-z0-9._-]{0,62})$/u', $t, $m)) $action = 'upgrade';
        else return null;
        $isGroup = str_contains($m[1], 'group');
        return ['action' => $action, 'host' => $isGroup ? '' : $m[2], 'group' => $isGroup ? $m[2] : '', 'fleet' => $fleet];
    }

    /**
     * D-12: the update said aloud. The plan is simulated first (talixio-cli), then infra_execute is asked for: one
     * approval request, which « oui » carries out (held a few seconds, « stop » cancels) and which keeps who decided,
     * when and from where (approvals: decided, decided_channel). Nothing runs before that « oui ».
     */
    public function spokenUpdate(array $u, bool $names): string
    {
        $r = $this->plan($u['action'], $u['host'], $u['group'], '', $u['fleet']);
        $target = $u['group'] !== '' ? I18n::t($this->app, 'the machine group {name}', ['name' => $u['group']]) : $u['host'];
        if (!preg_match('/^Plan ([a-f0-9]{16}), simulated/', $r, $m)) {
            if (str_contains($r, 'not connected')) return I18n::t($this->app, 'Updates are not connected: set the talixio-cli address and an operator token in Settings → Connected accounts → Infrastructure.');
            if (str_contains($r, 'say which fleet')) return I18n::t($this->app, 'Which fleet? Say for instance « mets à jour {target} du parc {fleet} ».', ['target' => $target, 'fleet' => preg_match('/\(([a-z0-9_-]+)/', $r, $f) ? $f[1] : '…']);
            return I18n::t($this->app, 'The update could not be prepared: {why}', ['why' => preg_replace('/^error: /', '', $r)]);
        }
        $id = $m[1];
        $changes = preg_match('/\((\d+) change\(s\)\)/', $r, $c) ? (int)$c[1] : 0;
        if ($changes === 0) return I18n::t($this->app, 'Nothing to update on {target}.', ['target' => $target]);
        $ask = $this->app->tools->run('infra_execute', ['plan' => $id]);
        $req = preg_match('/request #(\d+)/', $ask, $q) ? (int)$q[1] : 0;
        $say = $names
            ? I18n::t($this->app, 'Ready: {n} change(s) on {target}, simulated, nothing changed yet. Say « oui » to carry it out (request #{id}, valid one hour).', ['n' => $changes, 'target' => $target, 'id' => $req])
            : I18n::t($this->app, 'Ready: {n} change(s), simulated, nothing changed yet. Say « oui » to carry it out (request #{id}, valid one hour).', ['n' => $changes, 'id' => $req]);
        $reads = (int)($this->plans()[$id]['reads'] ?? 0);
        if ($reads > 0) $say .= ' ' . I18n::t($this->app, 'It then reads the backup password of {n} machine(s), to open their backups again.', ['n' => $reads]);
        if (!$names) return $say;
        $rows = [];
        foreach (array_slice(explode("\n", $r), 1) as $line) {
            if (preg_match('/^- ([^:]+): (.*)$/u', $line, $l)) $rows[] = [$l[1], mb_strlen($l[2]) > self::CELL ? mb_substr($l[2], 0, self::CELL) . ' …' : $l[2]];
        }
        if (count($rows) > self::ROWS) $rows = [...array_slice($rows, 0, self::ROWS), ['…', I18n::t($this->app, '{n} more line(s), in the request', ['n' => count($rows) - self::ROWS])]];
        return $say . "\n---\n```card\n" . json_encode(['type' => 'table', 'title' => I18n::t($this->app, 'What the update would change'),
            'columns' => [I18n::t($this->app, 'Machine name'), I18n::t($this->app, 'Machine changes')], 'rows' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n```";
    }

    /** D-12: « quelles CVE critiques ? »: the high ones per machine, over every fleet; counts only where machines may not be named. */
    public function spokenCve(bool $names): string
    {
        if (!$this->configured()) return I18n::t($this->app, 'The infrastructure is not connected: set the collector address and a read token in Settings → Connected accounts → Infrastructure.');
        $readable = array_filter($this->fleets(), fn($f) => $f['url'] !== '' && $f['token'] !== '');
        $many = count($readable) > 1;
        $rows = []; $high = 0; $total = 0; $fixable = 0;
        foreach ($readable as $name => $f) {
            try {
                $d = $this->get($f, '/api/v1/cve');
            } catch (PrivacyBlocked $e) {
                throw $e;
            } catch (\RuntimeException | \InvalidArgumentException $e) {
                return I18n::t($this->app, 'The collector did not answer: {why}', ['why' => ($many ? $name . ': ' : '') . $e->getMessage()]);
            }
            $total += (int)($d['totals']['total'] ?? 0);
            $fixable += (int)($d['totals']['fixable'] ?? 0);
            foreach ($d['hosts'] ?? [] as $h) {
                $n = (int)($h['summary']['high'] ?? 0);
                if (empty($h['known']) || $n === 0) continue;
                $high += $n;
                $top = array_map(fn($x) => $x['cve'] . ' ' . $x['source'] . ($x['fixed'] ? '' : ' (no fix yet)'),
                    array_slice(array_values(array_filter($h['findings'] ?? [], fn($x) => ($x['urgency'] ?? '') === 'high')), 0, 3));
                $rows[] = [...($many ? [$name] : []), (string)$h['hostname'], $n, implode(', ', $top)];
            }
        }
        if ($high === 0) return I18n::t($this->app, 'No high CVE known on your machines. {total} CVE(s) in all, {fixable} with a fix available.', ['total' => $total, 'fixable' => $fixable]);
        usort($rows, fn($a, $b) => $b[$many ? 2 : 1] <=> $a[$many ? 2 : 1]);
        $hosts = array_map(fn($r) => $r[$many ? 1 : 0], $rows);
        $say = $names
            ? I18n::t($this->app, '{n} high CVE(s) on {m} machine(s): {list}.', ['n' => $high, 'm' => count($rows), 'list' => implode(', ', array_slice($hosts, 0, 4)) . (count($hosts) > 4 ? ', …' : '')])
            : I18n::t($this->app, '{n} high CVE(s) on {m} machine(s).', ['n' => $high, 'm' => count($rows)]);
        if (!$names) return $say;
        return $say . "\n---\n```card\n" . json_encode(['type' => 'table', 'title' => I18n::t($this->app, 'High CVEs'),
            'columns' => [...($many ? [I18n::t($this->app, 'Machine fleet')] : []), I18n::t($this->app, 'Machine name'), I18n::t($this->app, 'High CVE count'), I18n::t($this->app, 'First high CVEs')],
            'rows' => array_slice($rows, 0, 40)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n```";
    }

    public static function isAsk(string $text): bool
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", mb_strtolower(trim($text)))));
        return (bool)preg_match("/^(?:talia[\\s,]*)?(?:l'?état du parc|état du parc|comment vont (?:mes|les) machines|quelles machines ont un problème|mes machines|le parc|how are my machines(?: doing)?|the fleet's state|machines state)$/u", $t);
    }

    public function configured(): bool
    {
        foreach ($this->fleets() as $f) if ($f['url'] !== '' && $f['token'] !== '') return true;
        return false;
    }

    /** One GET on the collector's API; its `data`. */
    private function get(array $f, string $path): array
    {
        [$code, $body] = Http::request('GET', $f['url'] . $path, ['Authorization: Bearer ' . $f['token'], 'Accept: application/json'], null, 20);
        $d = json_decode($body, true);
        if ($code === 401 || $code === 403) throw new \RuntimeException('the collector refused the token (HTTP ' . $code . '): check TALIXIO_INFRA_TOKEN in Settings → Connected accounts → Infrastructure.');
        if ($code === 404) throw new \InvalidArgumentException('not found');
        if ($code < 200 || $code >= 300 || !is_array($d)) throw new \RuntimeException('the collector did not answer (HTTP ' . $code . ')');
        return is_array($d['data'] ?? null) ? $d['data'] : [];
    }

    public function state(string $host = '', bool $problemsOnly = false, string $fleet = ''): string
    {
        return $this->acrossFleets($fleet, $host, fn(array $f) => $host === '' ? $this->overview($f, $problemsOnly) : $this->host($f, $host));
    }

    /**
     * D-11: a read on one fleet (named), or on each fleet that has a collector. Without a host every fleet answers under its
     * name; with a host, the first fleet that knows the machine answers.
     * @param callable(array): string $read
     */
    private function acrossFleets(string $fleet, string $host, callable $read): string
    {
        if (!$this->configured()) return 'The infrastructure is not connected: set the collector address and a read token in Settings → Connected accounts → Infrastructure.';
        $all = array_filter($this->fleets(), fn($f) => $f['url'] !== '' && $f['token'] !== '');
        if ($fleet !== '') {
            if (!isset($all[$fleet])) return "error: no fleet named « $fleet » with a collector. Fleets: " . implode(', ', array_keys($all)) . '.';
            $all = [$fleet => $all[$fleet]];
        }
        $many = count($this->fleets()) > 1;
        $out = [];
        foreach ($all as $name => $f) {
            try {
                $r = $read($f);
            } catch (PrivacyBlocked $e) {
                throw $e;
            } catch (\InvalidArgumentException) {
                continue; // that fleet does not know the machine
            } catch (\RuntimeException $e) {
                $r = 'error: ' . $e->getMessage();
            }
            if ($host !== '') return ($many ? "Fleet $name: " : '') . $r;
            $out[] = ($many ? "Fleet $name: " : '') . $r;
        }
        if ($host !== '') return "No machine named « $host » reports to " . ($many ? 'any fleet\'s collector' : 'the collector') . '. Call infra_state without a host for the list.';
        return implode("\n\n", $out);
    }

    /** ago(), in the person's language: for a table they read. */
    private function since(?int $s): string
    {
        if ($s === null || $s >= PHP_INT_MAX / 2) return I18n::t($this->app, 'never reported');
        return match (true) {
            $s < 120 => I18n::t($this->app, 'just now'), $s < 7200 => I18n::t($this->app, '{n} min ago', ['n' => intdiv($s, 60)]),
            $s < 172800 => I18n::t($this->app, '{n} h ago', ['n' => intdiv($s, 3600)]), default => I18n::t($this->app, '{n} d ago', ['n' => intdiv($s, 86400)]) };
    }

    private static function ago(?int $seconds): string
    {
        if ($seconds === null || $seconds >= PHP_INT_MAX / 2) return 'never reported';
        return match (true) {
            $seconds < 120 => 'just now', $seconds < 7200 => intdiv($seconds, 60) . ' min ago',
            $seconds < 172800 => intdiv($seconds, 3600) . ' h ago', default => intdiv($seconds, 86400) . ' days ago',
        };
    }

    private function overview(array $f, bool $problemsOnly): string
    {
        $hosts = $this->get($f, '/api/v1/hosts');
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

    /**
     * A machine's latest daily state (talixio-monit's « state » task: release, updates, failed services, reboot, backup) and when
     * it was taken, from one fleet's collector; a null state when the machine never reported it.
     * @return array{state: ?array, at: ?string}
     */
    public function stateOf(string $fleet, int $id): array
    {
        return self::latestState($this->collected($fleet, "/api/v1/hosts/$id/history?limit=" . self::HISTORY));
    }

    /** @return array{state: ?array, at: ?string} the newest entry that holds the daily state */
    private static function latestState(array $hist): array
    {
        foreach ($hist['history'] ?? $hist['entries'] ?? $hist as $e) { // newest first
            $raw = is_array($e) ? ($e['raw_data'] ?? null) : null;
            $inner = is_array($raw) ? ($raw['data'] ?? $raw) : null;
            $s = $inner['modules']['monit']['tasks']['state']['metrics'] ?? null;
            if (is_array($s)) return ['state' => $s, 'at' => $e['collected_at'] ?? null];
        }
        return ['state' => null, 'at' => null];
    }

    private function host(array $f, string $name): string
    {
        $h = $this->get($f, '/api/v1/hosts/by-name/' . rawurlencode($name));
        $id = (int)($h['id'] ?? 0);
        $out = [($h['hostname'] ?? $name) . ' (' . ($h['group'] ?? 'no group') . '): ' . strtoupper((string)($h['status'] ?? 'UNKNOWN'))
            . ', last report ' . self::ago(isset($h['seconds_since_report']) ? (int)$h['seconds_since_report'] : null) . '.'];
        ['state' => $state, 'at' => $at] = $id > 0 ? self::latestState($this->get($f, "/api/v1/hosts/$id/history?limit=" . self::HISTORY)) : ['state' => null, 'at' => null];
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
