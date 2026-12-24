<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The updates installed at night on a server for several people (1.238.0), once the admin asked for it (Updates tab): what
 * was merged into the branch in service is built and installed between 2 and 5 in the morning, by the same update as the
 * button's. An assistant that does not start goes back to the version before. Never twice the same commit once it failed
 * or was undone by hand, never an older version, never while an assistant has a mission running. The result is told in
 * the morning. Run by the agent every ten minutes (fleetctl.php night), which has no other clock.
 */
final class FleetNight
{
    private const FROM = 2, TO = 5, TELL_FROM = 8, TELL_TO = 22;

    private string $file;
    /** @var callable starts the update of a branch on its own */
    private $start;

    public function __construct(private Fleet $fleet, private string $stateDir, ?callable $start = null)
    {
        $this->file = "$stateDir/night.json";
        $this->start = $start ?? function (string $branch): void {
            JsonFile::write("$this->stateDir/job.json", ['kind' => 'update', 'state' => 'running', 'message' => 'Starting…', 'log' => [], 'started' => time(), 'updated' => time()]);
            Background::start([PHP_BINARY, dirname(__DIR__, 2) . '/deploy/docker/fleet-job.php', 'update', $branch], "$this->stateDir/job.out");
        };
    }

    /** What the admin page shows: the last night's result, and the commit that is not to be installed again. */
    public function state(): array { return array_intersect_key(JsonFile::read($this->file), array_flip(['last', 'skip'])); }

    private function save(array $d): void
    {
        JsonFile::update($this->file, fn(array $s) => [array_filter($d + $s, fn($v) => $v !== null), null], 0600);
    }

    /** The admin goes back by hand: the version left is not installed again by itself. */
    public function undone(): void
    {
        $sha = (string)($this->fleet->running()['sha'] ?? '');
        if ($sha !== '') $this->save(['skip' => $sha]);
    }

    /** One turn of the clock; says what it did, for the log and the tests. */
    public function tick(?int $now = null): string
    {
        $now ??= time();
        $set = $this->fleet->state()['settings']; $n = JsonFile::read($this->file);
        $at = (new \DateTimeImmutable("@$now"))->setTimezone(new \DateTimeZone($set['auto_update_tz'] ?: 'UTC'));
        $hour = (int)$at->format('G'); $day = $at->format('Y-m-d');
        $job = $this->fleet->job();
        if (($job['state'] ?? '') === 'running') return 'busy';
        if (isset($n['try'])) $n['last'] = $this->result($n['try'], $job, $now);
        if (isset($n['last']) && empty($n['last']['told']) && $hour >= self::TELL_FROM && $hour < self::TELL_TO) return $this->tell($n['last'], (string)$set['auto_update_tell']);
        if ($hour < self::FROM || $hour >= self::TO) return 'not now';
        if (($n['applied'] ?? '') !== $day && ($wait = $this->waiting())) { // 1.253.0: what was set by day and needs a restart
            if ($this->working()) return 'a mission is running';
            $this->save(['applied' => $day]); // once a night, whatever happens: one that cannot be made again is not restarted all night
            $this->fleet->sync($wait);
            return 'applied: ' . implode(', ', $wait);
        }
        if (!$set['auto_update'] || ($n['day'] ?? '') === $day) return 'not now';

        $branch = (string)($this->fleet->state()['image']['branch'] ?? '') ?: (getenv('TALIXIO_GIT_BRANCH') ?: 'main');
        $u = $this->fleet->checkUpdate($branch);
        $sha = (string)$u['latest']['sha']; $from = (string)($u['current']['number'] ?? ''); $to = (string)$u['latest']['number'];
        // nothing running to compare with, already there, given up on, or a branch that went back: not at night, by itself
        if (!$u['new'] || ($u['current']['sha'] ?? '') === '' || $sha === ($n['skip'] ?? '') || version_compare($to, $from, '<')) { $this->save(['day' => $day]); return 'nothing to install'; }
        if ($this->working()) return 'a mission is running';
        $this->save(['day' => $day, 'try' => ['sha' => $sha, 'from' => $from, 'to' => $to, 'at' => $now]]);
        ($this->start)($branch);
        return "installing $to";
    }

    /** The update asked for is over (the agent that ran it may have been replaced since): how it went. */
    private function result(array $try, array $job, int $now): array
    {
        $ok = ($job['kind'] ?? '') === 'update' ? ($job['state'] ?? '') === 'done' : ($this->fleet->running()['sha'] ?? '') === $try['sha'];
        $moved = (bool)preg_grep('/ Moving \S+ to the new version/', array_map('strval', (array)($job['log'] ?? [])));
        $last = ['ok' => $ok, 'from' => $try['from'], 'to' => $try['to'], 'at' => $now, 'why' => $ok ? '' : mb_substr((string)($job['message'] ?? ''), 0, 300)];
        // one that did not start is not tried again; a download or a build that failed is, the next night
        $this->save(['try' => null, 'last' => $last] + (!$ok && $moved ? ['skip' => $try['sha']] : []));
        return $last;
    }

    /** Told once, during the day, in the assistant the admin chose. */
    private function tell(array $last, string $id): string
    {
        $this->save(['last' => ['told' => 1] + $last]);
        if ($id === '' || !isset($this->fleet->state()['instances'][$id])) return 'nobody to tell';
        [$code, $out] = $this->fleet->exec(Fleet::PREFIX . $id, ['php', '/opt/talixio/bin/talixio', 'tell-update', $last['ok'] ? 'ok' : 'failed', $last['to']], 60);
        return $code === 0 ? 'told' : 'could not tell: ' . trim($out);
    }

    /** The assistants a change waits for. One that is stopped waits until it is started: the night starts nothing. */
    private function waiting(): array { return array_map('strval', array_column(array_filter($this->fleet->list(), fn($i) => $i['waiting'] && $i['state'] === 'running'), 'id')); }

    /** Asks each running assistant to start no new mission (for 15 minutes at most); true, and the hold is lifted, if one still runs. */
    private function working(): bool
    {
        $ids = array_column(array_filter($this->fleet->list(), fn($i) => $i['state'] === 'running'), 'id'); $busy = false;
        $drain = fn(string $id, string ...$off) => $this->fleet->command($id, ['drain', ...$off], 60);
        foreach ($ids as $id) { [$code, $out] = $drain($id); $busy = $busy || $code === 0 && (int)trim($out) > 0; }
        if ($busy) foreach ($ids as $id) $drain($id, 'off');
        return $busy;
    }
}
