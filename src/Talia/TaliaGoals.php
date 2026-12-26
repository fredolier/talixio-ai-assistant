<?php
declare(strict_types=1);
namespace Talixio;

/**
 * « Objectives » for Talia's apps (1.267.0): every objective in one list, whoever works on it (an agent session, a team of
 * roles, my agent team), each with what is known of its progress: nothing is estimated. Read only, but for « stop ».
 */
final class TaliaGoals
{
    /** The list is read on a phone: what moves first, then the last ones that ended. */
    private const SHOWN = 20;
    private const NOTE = 400;
    private const FACTS = 12;
    /** A colour on the screen: it works, it waits for the person, it ended well, it ended otherwise. */
    private const LOOKS = ['needs_you' => 'waits', 'paused' => 'waits', 'done' => 'done', 'achieved' => 'done',
        'stopped' => 'ended', 'cancelled' => 'ended', 'failed' => 'ended', 'impossible' => 'ended', 'expired' => 'ended'];

    public function __construct(private App $app) {}

    public function all(): array
    {
        $list = [...array_map($this->session(...), $this->app->agentHub()->goals()->all()),
            ...array_map($this->roles(...), $this->app->director()->board()),
            ...array_map($this->development(...), $this->app->teamDev()->all()),
            ...array_map($this->visibility(...), $this->app->teamVisibility()->all())];
        $rank = ['waits' => 0, 'works' => 1, 'done' => 2, 'ended' => 2];
        usort($list, fn($a, $b) => [$rank[$a['look']], -$a['at']] <=> [$rank[$b['look']], -$b['at']]);
        return array_slice($list, 0, self::SHOWN);
    }

    /** Stops the one objective of this id; what to say of it. */
    public function stop(string $id): string
    {
        [$kind, $key] = explode('-', $id, 2) + ['', ''];
        $goal = array_values(array_filter($this->all(), fn($g) => $g['id'] === $id))[0] ?? throw new \InvalidArgumentException('no such objective');
        if (!$goal['can_stop']) throw new \InvalidArgumentException('This objective is not running.');
        if ($kind === 'session') {
            $this->app->agentHub()->goals()->act((int)$key, 'stop');
            return $this->t('Stopped the objective « {title} »: its agent is stopped.', ['title' => $goal['title']]);
        }
        if ($kind === 'roles') {
            $this->app->director()->steer((int)$key, 'cancel');
            return $this->t('Stopped the objective « {title} »: its team is stopped.', ['title' => $goal['title']]);
        }
        if ($kind === 'development') return $this->app->teamDev()->stopId($key);
        $service = $this->app->teamVisibility();
        return $service->stop(array_values(array_filter($service->all(), fn($o) => $o['id'] === $key))[0]);
    }

    /** An agent session on a repository: its checks are its progress. */
    private function session(array $g): array
    {
        $ok = count(array_filter($g['result'], fn($r) => !empty($r['ok'])));
        return $this->goal('session-' . $g['id'], $g['title'], $g['project'], $g['state'], (int)$g['updated'], [
            'step' => $this->t('run {n} of {max}', ['n' => $g['runs'], 'max' => $g['max_runs']]), 'done' => $ok, 'of' => count($g['result']),
            'progress' => $g['result'] ? $this->t('{ok} of {n} checks pass', ['ok' => $ok, 'n' => count($g['result'])]) : '',
            'note' => (string)($g['ask']['why'] ?? $g['why']),
            'facts' => array_map(fn($r) => ['what' => (string)$r['cmd'], 'look' => !empty($r['ok']) ? 'done' : 'works', 'at' => 0], $g['result'])]);
    }

    /** The director's team of roles: its parts are its progress. */
    private function roles(array $d): array
    {
        $ended = array_filter($d['workers'], fn($w) => in_array($w['status'], ['done', 'failed', 'cancelled'], true));
        return $this->goal('roles-' . $d['id'], $d['title'], $this->t('A team of roles'), $d['status'], (int)($d['finished'] ?? $d['created']), [
            'done' => count($ended), 'of' => count($d['workers']), 'progress' => $d['workers'] ? $this->t('{ok} of {n} done', ['ok' => count($ended), 'n' => count($d['workers'])]) : '',
            'note' => (string)$d['result'],
            'facts' => array_map(fn($w) => ['what' => (string)$w['role'], 'look' => $this->look((string)$w['status']), 'at' => 0], $d['workers'])]);
    }

    /** A development given to my agent team. */
    private function development(array $o): array
    {
        $said = $o['state'] === 'running' ? (string)($o['objective'] ?? '') : TeamDev::aloud((string)$o['result']);
        return $this->goal('development-' . $o['id'], $o['title'], $o['project'], $o['state'], (int)($o['ended'] ?? $o['seen']), ['note' => $said]);
    }

    /** The visibility objective: its publications. It has no end, so no progress. */
    private function visibility(array $o): array
    {
        $out = array_values(array_filter($o['runs'], fn($r) => $r['state'] === 'achieved'));
        $facts = array_map(fn($r) => ['what' => $r['title'] !== '' ? $r['title'] : $this->t($r['channel'] === 'article' ? 'an article' : 'a post'),
            'look' => $this->look((string)$r['state']), 'at' => (int)($r['due'] ?: $r['started'])], array_reverse($o['runs']));
        return $this->goal('visibility-' . $o['id'], $o['title'], $this->t('My agent team'), $o['state'], (int)(max(array_column($facts, 'at') ?: [0]) ?: $o['created']),
            ['step' => $this->t('{n} publications so far', ['n' => count($out)]), 'note' => $o['targets'], 'facts' => $facts]);
    }

    private function goal(string $id, string $title, string $place, string $state, int $at, array $more): array
    {
        $look = $this->look($state);
        $note = trim((string)preg_replace(['/[*#`]+/', '/\s+/u'], ['', ' '], (string)$more['note']));
        return ['id' => $id, 'title' => $title, 'place' => $place, 'state' => $this->word($state), 'look' => $look, 'at' => $at, 'ago' => AgentHub::ago($this->app, time() - $at),
            'step' => $more['step'] ?? '', 'progress' => $more['progress'] ?? '', 'done' => $more['done'] ?? 0, 'of' => $more['of'] ?? 0,
            'note' => mb_strlen($note) > self::NOTE ? mb_substr($note, 0, self::NOTE - 1) . '…' : $note,
            'facts' => array_map(fn($f) => ['ago' => $f['at'] > 0 && $f['at'] <= time() ? AgentHub::ago($this->app, time() - $f['at']) : ''] + $f, array_slice($more['facts'] ?? [], 0, self::FACTS)),
            'can_stop' => $look === 'works' || $look === 'waits'];
    }

    private function look(string $state): string { return self::LOOKS[$state] ?? 'works'; }

    private function word(string $state): string
    {
        return $this->t(match ($state) {
            'running' => 'working', 'checking', 'checked' => 'checking its work', 'needs_you' => 'waiting for you', 'reporting', 'finalizing' => 'writing its report', 'reviewing' => 'reviewed by another session', 'merging' => 'waiting for its merge',
            'achieved' => 'done', 'cancelled' => 'stopped', 'impossible' => 'could not be done', default => $state,
        });
    }

    private function t(string $text, array $values = []): string { return I18n::t($this->app, $text, $values); }
}
