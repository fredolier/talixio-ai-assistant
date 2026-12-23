<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.226.0: the missions given to my agent team from the chat (team_mission_start), followed until they end. Before, a
 * mission started from the chat was told to nobody when it ended: only the development and visibility objectives and the
 * infrastructure pilot had a follow-up of their own. Here: the mission ids started from here, one read of the master's
 * missions every two minutes while one runs, and each end said once by a notice (its state, the start of its result, where
 * to read it all). What the team wrote stays data: it is shown, never followed.
 */
final class TeamMissions
{
    private const KEY = 'team.missions.followed';
    private const KEEP = 40;
    public const FOLLOW_EVERY = 120;

    /** Missions started during one follow-up (an approved team's work), saved with it. */
    private array $started = [];

    public function __construct(private App $app) {}

    /** The missions started from the chat, newest first. */
    public function all(): array
    {
        $list = json_decode($this->app->store->get(self::KEY, '[]'), true);
        return is_array($list) ? array_values(array_filter($list, fn($o) => is_array($o) && is_string($o['id'] ?? null))) : [];
    }

    private function save(array $list): void
    {
        $this->app->store->set(self::KEY, json_encode(array_slice(array_values($list), 0, self::KEEP), JSON_UNESCAPED_UNICODE));
    }

    /** Still to watch: started from here and not yet said, or a team proposal whose approval starts the work. */
    public function open(): array
    {
        return array_values(array_filter($this->all(), fn($o) => empty($o['told']) || ($o['phase'] ?? '') === 'approval'));
    }

    /**
     * 1.239.0: a team asked for from the chat (team_compose), with the work to give it once the person approves it. The person
     * gave one objective in free words; they approve the team once (To handle → My agent team), and the work starts by
     * itself: before, a composed team waited for someone to come back and give it its missions, and nobody was told the
     * proposal was ready.
     */
    public function trackCompose(array $m, string $objective, string $then, string $criterion): void
    {
        $id = (string)($m['id'] ?? '');
        if ($id === '') return;
        $o = ['id' => $id, 'kind' => 'compose', 'objective' => mb_substr(trim(preg_replace('/\s+/u', ' ', $objective)), 0, 160), 'created' => time(), 'told' => false,
            'then' => mb_substr(trim($then), 0, 6000), 'criterion' => mb_substr(trim($criterion), 0, 2000)];
        $this->save([$o, ...array_filter($this->all(), fn($x) => $x['id'] !== $id)]);
    }

    /** The proposal a factory mission filed: the number its report gives, else the newest proposal filed since it started. */
    public static function proposalOf(string $result, array $proposals, int $since): int
    {
        if (preg_match('/(?:proposal|proposition)\D{0,12}(\d{1,6})/iu', $result, $m)) return (int)$m[1];
        $new = array_filter($proposals, fn($p) => ($p['created'] ?? 0) >= $since - 60 && ($p['state'] ?? '') === 'proposed');
        return $new ? max(array_column($new, 'id')) : 0;
    }

    /** Called right after the master accepted the mission. */
    public function track(array $m, string $objective): void
    {
        $id = (string)($m['id'] ?? '');
        if ($id === '') return;
        $o = ['id' => $id, 'objective' => mb_substr(trim(preg_replace('/\s+/u', ' ', $objective)), 0, 160), 'created' => time(), 'told' => false];
        $this->save([$o, ...array_filter($this->all(), fn($x) => $x['id'] !== $id)]);
    }

    /** The worker's follow-up: one read of the master's missions while one runs; each end said once. */
    public function follow(?int $now = null): int
    {
        $now ??= time();
        if (!$this->open() || !$this->app->team()->configured()) return 0;
        $byId = [];
        foreach ($this->app->team()->missions() as $m) $byId[$m['id']] = $m;
        $list = $this->all(); $told = 0;
        $teams = null;
        foreach ($list as &$o) {
            if (($o['phase'] ?? '') === 'approval') { $told += $this->approval($o, $teams, $now); continue; }
            if (!empty($o['told']) || !isset($byId[$o['id']])) continue;
            $m = $byId[$o['id']];
            if ($m['state'] === 'running' || $m['state'] === '') continue;
            $o['told'] = true; $o['state'] = $m['state']; $o['ended'] = $now;
            if (($o['kind'] ?? '') === 'compose' && $m['state'] === 'achieved' && trim((string)($o['then'] ?? '')) !== '') {
                try { $teams ??= $this->app->team()->teams()['proposals'] ?? []; } catch (\Throwable $e) { $teams = []; }
                $n = self::proposalOf((string)$m['result'], $teams, (int)$o['created']);
                if ($n > 0) {
                    $o['phase'] = 'approval'; $o['proposal'] = $n;
                    $text = I18n::t($this->app, 'Approve it on To handle → My agent team: the work then starts by itself.') . "\n« " . mb_substr($o['then'], 0, 300) . " »"
                        . ((string)$m['result'] !== '' ? "\n\n" . mb_substr(trim((string)$m['result']), 0, 600) : '');
                    try { $this->app->notifier()->notify(I18n::t($this->app, 'Team proposal {n} is ready', ['n' => $n]), $text, level: 'internal', type: 'approval'); $told++; }
                    catch (\Throwable $e) { Log::info('team missions: notice failed: ' . $e->getMessage()); }
                    continue;
                }
            }
            $title = I18n::t($this->app, 'Mission of my agent team: {state}', ['state' => $this->word($m['state'])]);
            $result = trim((string)$m['result']);
            $text = '« ' . $o['objective'] . ' »'
                . ($result !== '' ? "\n\n" . mb_substr($result, 0, 600) . (mb_strlen($result) > 600 ? '…' : '') : '')
                . "\n\n" . I18n::t($this->app, 'The whole result: Pilotage → Objectives → Missions, or ask « what did my team find? ».');
            try { $this->app->notifier()->notify($title, $text, level: 'internal', type: 'agent'); $told++; } catch (\Throwable $e) { Log::info('team missions: notice failed: ' . $e->getMessage()); }
        }
        unset($o);
        $list = [...array_filter($this->started, fn($x) => $x['id'] !== ''), ...$list]; $this->started = [];
        $this->save($list);
        return $told;
    }

    /** A proposal waiting for the person: approved, its work goes to the team; refused, it ends there. */
    private function approval(array &$o, ?array &$teams, int $now): int
    {
        try { $teams ??= $this->app->team()->teams()['proposals'] ?? []; } catch (\Throwable $e) { Log::info('team missions: proposals unread: ' . $e->getMessage()); return 0; }
        $p = array_values(array_filter($teams, fn($x) => (int)$x['id'] === (int)$o['proposal']))[0] ?? null;
        if (!$p || $p['state'] === 'proposed') return 0;
        $o['phase'] = 'done';
        if ($p['state'] !== 'approved') {
            try { $this->app->notifier()->notify(I18n::t($this->app, 'Team proposal {n} was not approved', ['n' => $o['proposal']]),
                I18n::t($this->app, 'Its work was not given to the team: « {then} »', ['then' => mb_substr($o['then'], 0, 300)]), level: 'internal', type: 'agent'); return 1; } catch (\Throwable) { return 0; }
        }
        $roles = array_map(fn($r) => 'team/' . $r['name'], $p['roles'] ?? []);
        $objective = AgentNetwork::fenced($o['then'], 6000, 'The work') . "\n\nThe person approved the team for it (proposal {$o['proposal']})"
            . ($roles ? ': give each part to its roles, ' . implode(', ', $roles) . '.' : '.')
            . ' Report what each part produced, where it is, and the questions only the person can answer.';
        $criterion = $o['criterion'] !== '' ? $o['criterion'] : 'Each part of the work is done, or why not is reported, with its evidence.';
        try {
            $m = $this->app->team()->start($objective, $criterion);
            $this->started[] = ['id' => (string)($m['id'] ?? ''), 'objective' => mb_substr(trim(preg_replace('/\s+/u', ' ', $o['then'])), 0, 160), 'created' => $now, 'told' => false];
            $this->app->notifier()->notify(I18n::t($this->app, 'Team approved: its work has started'), '« ' . mb_substr($o['then'], 0, 300) . ' »' . "\n\n"
                . I18n::t($this->app, 'Follow it on Pilotage → Objectives → Missions; a notice comes when it ends.'), level: 'internal', type: 'agent');
            return 1;
        } catch (\Throwable $e) {
            try { $this->app->notifier()->notify(I18n::t($this->app, 'Team approved, but its work did not start'), mb_substr($e->getMessage(), 0, 300), level: 'internal', type: 'agent'); } catch (\Throwable) {}
            return 1;
        }
    }

    private function word(string $state): string
    {
        return I18n::t($this->app, match ($state) { 'achieved' => 'done', 'impossible' => 'could not be done', 'stopped' => 'stopped', 'expired' => 'expired', default => $state });
    }
}
