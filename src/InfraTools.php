<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The infrastructure, read (D-5, Talia/Fleet PRD lane D1): the state of the user's machines from their talixio-monit
 * collector (talixio-debian). Every machine with talixio-core pushes its metrics every five minutes and its full state
 * once a day: packages, pending updates (security ones flagged), failed services, reboot needed, last backup
 * (talixio-debian docs/fleet-state.md). This only reads: actions on machines are D-7/D-8, gated.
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
