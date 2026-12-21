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

    /** Still to watch: started from here and not yet said. */
    public function open(): array
    {
        return array_values(array_filter($this->all(), fn($o) => empty($o['told'])));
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
        foreach ($list as &$o) {
            if (!empty($o['told']) || !isset($byId[$o['id']])) continue;
            $m = $byId[$o['id']];
            if ($m['state'] === 'running' || $m['state'] === '') continue;
            $o['told'] = true; $o['state'] = $m['state']; $o['ended'] = $now;
            $title = I18n::t($this->app, 'Mission of my agent team: {state}', ['state' => $this->word($m['state'])]);
            $result = trim((string)$m['result']);
            $text = '« ' . $o['objective'] . ' »'
                . ($result !== '' ? "\n\n" . mb_substr($result, 0, 600) . (mb_strlen($result) > 600 ? '…' : '') : '')
                . "\n\n" . I18n::t($this->app, 'The whole result: Pilotage → Objectives → Missions, or ask « what did my team find? ».');
            try { $this->app->notifier()->notify($title, $text, level: 'internal', type: 'agent'); $told++; } catch (\Throwable $e) { Log::info('team missions: notice failed: ' . $e->getMessage()); }
        }
        unset($o);
        $this->save($list);
        return $told;
    }

    private function word(string $state): string
    {
        return I18n::t($this->app, match ($state) { 'achieved' => 'done', 'impossible' => 'could not be done', 'stopped' => 'stopped', 'expired' => 'expired', default => $state });
    }
}
