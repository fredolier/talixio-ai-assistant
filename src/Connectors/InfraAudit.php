<?php
declare(strict_types=1);
namespace Talixio;

/**
 * « Lance un audit de mon infra », « optimise mes serveurs » (1.324.0): what the collector's console reports of every machine,
 * read at once and turned into what to do, then given to my agent team's infra/watcher for an audit in depth (read only),
 * whose proposed actions come back numbered as the infrastructure pilot's do. Nothing is changed on a machine here: carrying
 * out an action stays infra_plan then infra_execute, which the person approves.
 */
final class InfraAudit
{
    /** Machines read one by one (their daily state); the others are counted from the list only. */
    private const DETAILED = 30;
    /** A backup older than this is to check. */
    private const BACKUP_HOURS = 48;
    /** A machine silent longer than this needs attention, as in the fleet's state. */
    private const SILENT = 86400;
    private const MAX_ASKED = 400;
    private const ROWS = 40;

    private const ASKS = "(?:(?:lance|lancer|démarre|démarrer|fais|faire|fait|fai|réalise|réaliser|commence|mène|start|run|do|launch|make)(?:[- ](?:moi|nous|me|us))?\\s+)?"
        . "(?:(?:une?|la|le|l'|an?|the)\\s*)?(?:mission\\s+(?:d'|de\\s+|of\\s+)|(?:infra(?:structure)?\\s+)?)?"
        . "(?:audit|optimisation|optimization|revue|review|analyse|analysis|bilan)";
    private const VERBS = "(?:audite|auditer|optimise|optimiser|optimize|optimise|passe en revue|passer en revue|analyse|analyser|audit|review|analy[sz]e)";
    private const OF = "\\s+(?:(?:de|du|des|d'|sur|of|on|for)\\s*)?";
    private const WHOSE = "(?:(?:mon|ma|mes|notre|nos|l'|la|le|les|my|our|the)\\s*)?";
    private const WHAT = "(?:infra(?:structure)?s?|serveurs?|servers?|machines?|parc(?:\\s+de\\s+machines)?|fleet|vms?)\\b";
    /** Words that would make it an act: those go to the model, whose tools ask first. */
    private const ACTS = "/\\b(?:mets?|mettre|installe|installer|supprime|supprimer|efface|redémarre|redémarrer|reboot|restart|upgrade|update|delete|remove|install|arrête|stop|éteins|shutdown|applique|appliquer|pousse|push|exécute|execute)\\b/iu";

    public function __construct(private App $app) {}

    /** The person's words when they ask for an audit of their machines; null for anything else. One line, no act asked with it. */
    public static function parse(string $text): ?string
    {
        $words = trim($text);
        if ($words === '' || str_contains($words, "\n") || mb_strlen($words) > self::MAX_ASKED) return null;
        $t = str_replace('’', "'", mb_strtolower($words));
        $t = (string)preg_replace('/^(?:talia[\s,]*)?(?:(?:est-ce que )?(?:tu peux|peux-tu|pourrais-tu|can you|could you|please|stp|s\'il te plaît)[\s,]*)?/u', '', $t);
        if (!preg_match('/^(?:' . self::ASKS . '|' . self::VERBS . ')' . self::OF . self::WHOSE . self::WHAT . '(.*)$/u', $t, $m)) return null;
        return preg_match(self::ACTS, $m[1]) ? null : $words;
    }

    /**
     * The first line is said: the counts and the mission's state. After `---`, shown only: what each machine shows and what
     * to do, where machines may be named.
     */
    public function spoken(string $asked, bool $names, bool $mayStart): string
    {
        $infra = $this->app->infra();
        if (!$infra->configured()) return I18n::t($this->app, 'The infrastructure is not connected: set the collector address and a read token in Settings → Connected accounts → Infrastructure.');
        try { $seen = $this->read($infra); } catch (PrivacyBlocked $e) { throw $e; } catch (\RuntimeException $e) {
            return I18n::t($this->app, 'The collector did not answer: {why}', ['why' => $e->getMessage()]);
        }
        $c = $seen['counts'];
        $say = array_sum(array_slice($c, 1)) === 0
            ? I18n::t($this->app, 'Infrastructure audit: {n} machine(s), nothing to fix in what the console reports.', ['n' => $c['machines']])
            : I18n::t($this->app, 'Infrastructure audit: {n} machine(s), {bad} needing attention; {sec} security update(s) pending, {failed} failed service(s), {reboot} reboot(s) waiting, {backup} backup(s) to check, {high} high CVE(s).',
                ['n' => $c['machines'], 'bad' => $c['bad'], 'sec' => $c['security'], 'failed' => $c['failed'], 'reboot' => $c['reboot'], 'backup' => $c['backup'], 'high' => $c['high']]);
        $mission = $mayStart ? $this->mission($asked) : '';
        $say .= $mission !== '' ? ' ' . $mission : '';
        if (!$names || !$seen['rows']) return $say;
        $rows = $seen['rows'];
        if (count($rows) > self::ROWS) $rows = [...array_slice($rows, 0, self::ROWS), ['…', I18n::t($this->app, '{n} more machine(s)', ['n' => count($rows) - self::ROWS]), '']];
        $many = count($infra->collecting()) > 1;
        return $say . "\n---\n```card\n" . json_encode(['type' => 'table', 'title' => I18n::t($this->app, 'What to fix on your machines'),
            'columns' => [I18n::t($this->app, 'Machine name'), I18n::t($this->app, 'What the console reports'), I18n::t($this->app, 'What to do')],
            'rows' => array_map(fn($r) => [($many && isset($r[3]) ? $r[3] . ' / ' : '') . $r[0], $r[1], $r[2]], $rows)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n```";
    }

    /** The audit in depth, given to my agent team; '' when it has none. */
    private function mission(string $asked): string
    {
        if (!$this->app->team()->configured()) return I18n::t($this->app, 'For an audit in depth from their current use, connect my agent team.');
        try {
            return $this->app->infraTeam()->audit($asked) === InfraTeam::AUDIT_RUNNING
                ? I18n::t($this->app, 'My agent team is already auditing your machines: I tell you when it has finished.')
                : I18n::t($this->app, "My agent team audits them in depth, read only, from their current use and the console's reports: I tell you what it finds, with the actions it proposes.");
        } catch (PrivacyBlocked $e) {
            throw $e;
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            Log::info('infra audit: no mission: ' . $e->getMessage());
            return I18n::t($this->app, 'The audit in depth could not be given to my agent team: {why}', ['why' => $e->getMessage()]);
        }
    }

    /**
     * Every machine of every fleet that can be read, with what it shows.
     * @return array{counts: array{machines:int, bad:int, security:int, failed:int, reboot:int, backup:int, high:int}, rows: list<list<string>>}
     */
    private function read(InfraTools $infra): array
    {
        $c = ['machines' => 0, 'bad' => 0, 'security' => 0, 'failed' => 0, 'reboot' => 0, 'backup' => 0, 'high' => 0];
        $rows = [];
        $detailed = 0;
        foreach ($infra->collecting() as $fleet) {
            try { $hosts = $infra->collected($fleet, '/api/v1/hosts'); } catch (\InvalidArgumentException) { continue; }
            $high = $this->highCves($infra, $fleet);
            foreach (array_filter($hosts['hosts'] ?? $hosts, 'is_array') as $h) {
                $c['machines']++;
                $name = (string)($h['hostname'] ?? '?');
                [$seen, $todo] = $this->health($h, $c);
                if ($detailed < self::DETAILED && (int)($h['id'] ?? 0) > 0) {
                    $detailed++;
                    try { $state = $infra->stateOf($fleet, (int)$h['id'])['state']; } catch (\InvalidArgumentException) { $state = null; }
                    $this->state($state, $c, $seen, $todo);
                }
                if (($n = $high[$name] ?? 0) > 0) {
                    $c['high'] += $n;
                    $seen[] = I18n::t($this->app, '{n} high CVE(s)', ['n' => $n]);
                    $todo[] = I18n::t($this->app, 'apply the fixes that exist');
                }
                if ($seen) $rows[] = [$name, implode('; ', $seen), implode('; ', array_unique($todo)), $fleet];
            }
        }
        usort($rows, fn($a, $b) => [-substr_count($a[1], ';'), $a[0]] <=> [-substr_count($b[1], ';'), $b[0]]);
        return ['counts' => $c, 'rows' => $rows];
    }

    /** @return array{0: list<string>, 1: list<string>} what the list says of a machine: its health, when it last reported */
    private function health(array $h, array &$c): array
    {
        $seen = $todo = [];
        $status = strtoupper((string)($h['status'] ?? 'UNKNOWN'));
        $since = isset($h['seconds_since_report']) ? (int)$h['seconds_since_report'] : null;
        $silent = $since === null || $since > self::SILENT;
        if ($status !== 'OK' || $silent) $c['bad']++;
        if ($status !== 'OK') { $seen[] = I18n::t($this->app, 'health {status}', ['status' => $status]); $todo[] = I18n::t($this->app, 'read why in its state'); }
        if ($silent) {
            $seen[] = $since === null ? I18n::t($this->app, 'never reported') : I18n::t($this->app, 'silent for {n} d', ['n' => intdiv($since, 86400)]);
            $todo[] = I18n::t($this->app, 'check that it is on and still reports');
        }
        return [$seen, $todo];
    }

    /** What its daily state adds: updates, failed services, reboot, backup. */
    private function state(?array $state, array &$c, array &$seen, array &$todo): void
    {
        if ($state === null) return; // a machine without the state task: its list line is all that is known
        $updates = array_filter((array)($state['updates'] ?? []), 'is_array');
        $sec = count(array_filter($updates, fn($u) => !empty($u['security'])));
        if ($sec > 0) {
            $c['security'] += $sec;
            $seen[] = I18n::t($this->app, '{n} security update(s) pending', ['n' => $sec]);
            $todo[] = I18n::t($this->app, 'apply the security fixes');
        }
        $failed = array_map('strval', array_filter((array)($state['failed_services'] ?? []), 'is_scalar'));
        if ($failed) {
            $c['failed'] += count($failed);
            $seen[] = I18n::t($this->app, 'failed: {list}', ['list' => implode(', ', array_slice($failed, 0, 5))]);
            $todo[] = I18n::t($this->app, 'restart the service or read its log');
        }
        if (!empty($state['reboot']['required'])) {
            $c['reboot']++;
            $seen[] = I18n::t($this->app, 'must reboot');
            $todo[] = I18n::t($this->app, 'reboot it at a quiet time');
        }
        $b = is_array($state['backup'] ?? null) ? $state['backup'] : [];
        $backup = match (true) {
            empty($b['known']) => I18n::t($this->app, 'no backup known'),
            ($b['status'] ?? 'success') !== 'success' => I18n::t($this->app, 'last backup {status}', ['status' => (string)$b['status']]),
            (float)($b['age_hours'] ?? 0) > self::BACKUP_HOURS => I18n::t($this->app, 'last backup {n} h ago', ['n' => (int)$b['age_hours']]),
            default => '',
        };
        if ($backup !== '') {
            $c['backup']++;
            $seen[] = $backup;
            $todo[] = empty($b['known']) ? I18n::t($this->app, 'add it to the backups') : I18n::t($this->app, 'see why the backup is late');
        }
    }

    /** @return array<string, int> the high CVEs per machine; none from a collector that does not compute them */
    private function highCves(InfraTools $infra, string $fleet): array
    {
        try { $d = $infra->collected($fleet, '/api/v1/cve'); } catch (\InvalidArgumentException) { return []; }
        $out = [];
        foreach (array_filter((array)($d['hosts'] ?? []), 'is_array') as $h) {
            if (!empty($h['known'])) $out[(string)($h['hostname'] ?? '?')] = (int)($h['summary']['high'] ?? 0);
        }
        return $out;
    }
}
