<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.261.0: the files my agent team delivers with its missions (agent-network 0.62.0, `deliver_file`), put in the library.
 * The master keeps them for 30 days and says which ones it has; each is fetched once, checked against the size and the
 * fingerprint the master gave, and stored in « /Agent team », in a folder of its mission, or with what the sessions made on
 * the project when it is a development (1.290.0, AgentFiles). They are documents written by
 * someone else, like a guest's: reading one makes the turn untrusted, and nothing in them is followed.
 */
final class TeamFiles
{
    public const FOLDER = '/Agent team';
    /** Seconds between two looks at the master's list, and files fetched in one. */
    private const EVERY = 600;
    private const AT_ONCE = 10;
    /** The master takes 8 MiB at most (delivery.rs). */
    private const MAX_BYTES = 8 * 1024 * 1024;
    /**
     * Seconds before a file that could not be taken is asked again, longer each time: over two days in all, so that a master
     * down for a night loses nothing, and a file that never comes right is given up.
     */
    private const AGAIN = [600, 2400, 9600, 38400, 153600];
    private const KEY = 'team.files';
    private const KEEP = 400;

    public function __construct(private App $app) {}

    /** What was done with each file of the master: `file` is its number in the library, 0 while it could not be fetched. */
    private function state(): array
    {
        $s = json_decode($this->app->store->get(self::KEY, '{}'), true);
        return ['at' => (int)($s['at'] ?? 0), 'files' => array_filter((array)($s['files'] ?? []), 'is_array')];
    }

    private function save(array $s): void
    {
        $s['files'] = array_slice($s['files'], -self::KEEP, null, true);
        $this->app->store->set(self::KEY, json_encode($s, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Fetches what is new, every ten minutes, or at once when a mission just ended ($ended). At the Confidential level
     * nothing is written: the library is read in every space.
     * @return int notices given (the end of a mission followed from here names its files itself)
     */
    public function collect(int $now, bool $ended = false): int
    {
        $s = $this->state();
        if (!$this->app->team()->configured() || (!$ended && $now - $s['at'] < self::EVERY) || $this->app->privacy()->effective() !== 'internal') return 0;
        $s['at'] = $now;
        $this->save($s);
        try { $list = $this->app->team()->files(); }
        catch (\RuntimeException $e) { Log::info('team files: ' . $e->getMessage()); return 0; } // a master before 0.62.0 has none
        $new = array_slice(array_filter($list, fn($f) => self::due($s['files'][$f['id']] ?? [], $now)), 0, self::AT_ONCE);
        if (!$new) return 0;
        $objectives = array_column($this->app->team()->missions(), 'objective', 'id');
        $projects = array_column($this->app->teamDev()->all(), 'project', 'id');
        $got = [];
        foreach ($new as $f) {
            $tries = (int)($s['files'][$f['id']]['tries'] ?? 0);
            $row = ['mission' => $f['mission'], 'tries' => $tries + 1, 'next' => $now + self::AGAIN[$tries], 'file' => 0];
            try {
                $row['file'] = $this->store($f, $objectives[$f['mission']] ?? '', (string)($projects[$f['mission']] ?? ''));
                $got[$f['mission']][] = $f['name'];
            } catch (\Throwable $e) { Log::info("team files: {$f['id']} not taken: " . $e->getMessage()); }
            $s['files'][$f['id']] = $row;
            $this->save($s);
        }
        return $this->tell($got);
    }

    /** @param array $row what is known of a file: nothing yet, taken, or tried */
    private static function due(array $row, int $now): bool
    {
        return empty($row['file']) && ($row['tries'] ?? 0) < count(self::AGAIN) && ($row['next'] ?? 0) <= $now;
    }

    private function store(array $f, string $objective, string $project): int
    {
        if ($f['size'] < 1 || $f['size'] > self::MAX_BYTES) throw new \RuntimeException('its size is out of bounds');
        $bytes = $this->app->team()->file($f['id'], self::MAX_BYTES);
        if (strlen($bytes) !== $f['size'] || !hash_equals($f['sha256'], hash('sha256', $bytes))) throw new \RuntimeException('what came is not the file the master listed');
        $tmp = tempnam(sys_get_temp_dir(), 'team');
        try {
            if (file_put_contents($tmp, $bytes) !== strlen($bytes)) throw new \RuntimeException('no room to store it');
            if ($project !== '') return $this->app->agentFiles()->keep($project, $f['name'], $tmp, 'team')['file'];
            $this->app->fileRepository()->hasGuestFiles(); // from now on, what the library's tools read is checked against such files
            return $this->app->files()->save($tmp, $f['name'], '', self::folder($f, $objective), false, 'team');
        } finally { @unlink($tmp); }
    }

    /** « /Agent team/2026-12-25 Compare three hosting offers »; the top folder for a file of no known mission. */
    private static function folder(array $f, string $objective): string
    {
        $title = trim(Library::cleanName(mb_substr((string)preg_replace('/[\s\/\\\\]+/u', ' ', $objective), 0, 60)), ' .');
        return $title === '' ? self::FOLDER : self::FOLDER . '/' . date('Y-m-d', $f['created']) . ' ' . $title;
    }

    /** @param array<string, list<string>> $got the names of the files taken, per mission */
    private function tell(array $got): int
    {
        $followed = array_column($this->app->teamMissions()->open(), 'id');
        $names = array_merge([], ...array_values(array_diff_key($got, array_flip($followed))));
        if (!$names) return 0;
        try {
            $this->app->notifier()->notify(I18n::t($this->app, '{n} file(s) from my agent team', ['n' => count($names)]),
                implode("\n", array_map(fn($n) => "- $n", $names)) . "\n\n" . I18n::t($this->app, 'In the library, folder {folder}.', ['folder' => self::FOLDER]), level: 'internal', type: 'news');
            return 1;
        } catch (\Throwable $e) { Log::info('team files: notice failed: ' . $e->getMessage()); return 0; }
    }

    /** The files of a mission still in the library: id and name. */
    public function of(string $mission): array
    {
        $out = [];
        foreach ($this->state()['files'] as $row) {
            if (($row['mission'] ?? '') !== $mission || empty($row['file']) || !($f = $this->app->files()->get((int)$row['file']))) continue;
            $out[] = ['id' => (int)$f['id'], 'name' => (string)$f['name']];
        }
        return $out;
    }

    /** Missions as the page and the model read them, each with its files. */
    public function with(array $missions): array
    {
        return array_map(fn($m) => $m + ['files' => $this->of($m['id'])], $missions);
    }
}
