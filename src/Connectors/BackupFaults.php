<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What is wrong with the machines' backups (1.307.0), one list per fleet, from who already judged it: the collector (talixio-monit 1.20,
 * `/api/v1/fleet/problems` and `/fleet/backups`: Proxmox's copies) and, where it is connected, talixio-cli's reading of the
 * backup server. Nothing is judged again here.
 */
final class BackupFaults
{
    /** The collector's problems that are about a backup. */
    private const KINDS = ['backup-disk', 'backup-failed', 'backup-age', 'backup-missing', 'backup-same-disk'];
    /** The same from the backup server; its other alerts say nothing a person can act on by voice. */
    private const SERVER_KINDS = ['backup-damaged', 'backup-failed', 'backup-age', 'repository-full'];
    private const MAX_WHY = 200;

    public function __construct(private readonly InfraTools $infra) {}

    /**
     * One fleet, read now. A RuntimeException when the collector does not answer.
     * @return array{known: bool, machines: array<string, array{last: ?int, on: string}>, faults: list<array{fleet: string, kind: string, host: string, on: string, hours: ?int, reason: string, why: string}>}
     *         `known` false: this collector does not say it yet; `on` is the machine that makes the copies
     */
    public function of(string $fleet): array
    {
        try {
            $problems = $this->infra->collected($fleet, '/api/v1/fleet/problems');
            $machines = self::machines($this->infra->collected($fleet, '/api/v1/fleet/backups'));
        } catch (\InvalidArgumentException) {
            return ['known' => false, 'machines' => [], 'faults' => []];
        }
        foreach (self::rows($problems['hosts'] ?? null) as $h) $machines[(string)($h['hostname'] ?? '')] ??= ['last' => null, 'on' => ''];
        unset($machines['']);
        $faults = [];
        foreach (self::rows($problems['problems'] ?? null) as $p) {
            if (!in_array($p['kind'] ?? '', self::KINDS, true)) continue;
            foreach (self::rows($p['entries'] ?? null) as $e) {
                $host = (string)($e['host'] ?? '');
                $faults[$p['kind'] . '|' . $host . ($p['kind'] === 'backup-disk' ? '|' . ($e['detail'] ?? '') : '')] ??= self::fault($fleet, (string)$p['kind'], $host, $machines[$host]['on'] ?? '', $e['value'] ?? null, $e['detail'] ?? '', $e['message'] ?? '');
            }
        }
        foreach ($this->server($fleet) as $key => $f) $faults[$key] ??= $f;
        return ['known' => true, 'machines' => $machines, 'faults' => array_values($faults)];
    }

    /** @return array<string, array> what the backup server says, when talixio-cli is connected and answers: the rest stands without it */
    private function server(string $fleet): array
    {
        if (!$this->infra->acting($fleet)) return [];
        try {
            $overview = $this->infra->read($fleet, '/api/v1/backup/overview');
        } catch (PrivacyBlocked $e) {
            throw $e;
        } catch (\RuntimeException) {
            return [];
        }
        $errors = [];
        foreach (self::rows($overview['machines'] ?? null) as $m) $errors[(string)($m['host'] ?? '')] = $m['last_run']['error'] ?? '';
        $out = [];
        foreach (self::rows($overview['alerts'] ?? null) as $a) {
            $kind = (string)($a['rule'] ?? '');
            if (!in_array($kind, self::SERVER_KINDS, true)) continue;
            $host = (string)($a['host'] ?? $a['repository'] ?? '');
            $out["$kind|$host"] = self::fault($fleet, $kind, $host, '', $a['hours'] ?? $a['percent'] ?? null, '', $kind === 'backup-failed' ? $errors[$host] ?? '' : '');
        }
        return $out;
    }

    /** @return array<string, array{last: ?int, on: string}> every machine, its newest good copy and who makes it */
    private static function machines(array $backups): array
    {
        $out = [];
        foreach (self::rows($backups['machines'] ?? null) as $m) {
            $copies = self::rows($m['copies'] ?? null);
            $last = max([0, ...array_map(fn($c) => (int)($c['last_success_at'] ?? 0), $copies)]);
            $out[(string)($m['host'] ?? '')] = ['last' => $last ?: null, 'on' => (string)($m['failure']['source'] ?? $copies[0]['place']['host'] ?? '')];
        }
        return $out;
    }

    /** The words come from a machine's log: one line, short. */
    private static function fault(string $fleet, string $kind, string $host, string $on, mixed $hours, mixed $reason, mixed $why): array
    {
        $line = fn(mixed $s) => mb_substr(trim((string)preg_replace('/[\p{C}\s]+/u', ' ', is_string($s) ? $s : '')), 0, self::MAX_WHY);
        return ['fleet' => $fleet, 'kind' => $kind, 'host' => $line($host), 'on' => $line($on), 'hours' => is_numeric($hours) ? (int)$hours : null, 'reason' => $line($reason), 'why' => $line($why)];
    }

    /** @return list<array> */
    private static function rows(mixed $list): array { return array_values(array_filter(is_array($list) ? $list : [], 'is_array')); }
}
