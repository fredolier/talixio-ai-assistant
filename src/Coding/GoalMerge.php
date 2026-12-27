<?php
declare(strict_types=1);
namespace Talixio;

/**
 * After its review, the work of a followed objective enters its project by itself (1.292.0), where the person allowed merging
 * (Merges): the session asks for the merge, the agent team checks and makes it, and the objective ends with what came of it.
 * Elsewhere nothing changes: the merge waits for the person. What installs it is never started from here.
 */
final class GoalMerge
{
    /** Seconds the merge is waited for: its checks may run first. After that the objective ends, and says that it is not merged. */
    private const WAIT = 5400;

    private const ASK = 'Your work is reviewed. This project lets you have it merged: once all of it is committed, ask for its merge now, the way your rules say, then answer. If nothing is left to merge, say so.';
    private const TAKE_BACK = 'The person stopped this objective: do not have your work merged. If you asked for its merge already, take the request back (touch ~/live/merge-cancel), read ~/live/merged, and say whether it was too late.';

    public function __construct(private App $app, private AgentHub $hub, private Goals $goals) {}

    /** Whether this objective, reached and reviewed, now waits for its merge. The worker's: it asks the agent team. */
    public function begin(array $g, string $said): bool
    {
        if (!Goals::read($g) || (string)$g['merge'] !== '') return false;
        $r = GoalReview::of($g);
        // read by another session, and nothing the person asked for since: else the merge is theirs to ask
        if (!in_array($r['state'] ?? '', GoalReview::MADE, true) || $this->hub->wroteSince((string)$g['session'], (int)($r['from'] ?? 0)) || !$this->allowed($g)) return false;
        $s = $this->hub->get((string)$g['session']);
        if (!$s || in_array($s['state'], ['ended', 'stopped'], true)) return false;
        if ($this->app->plainAsk()->toSeeFirst($s)) return false; // a mockup or a text waits for the person: so does its merge
        $this->keep($g, ['state' => 'asked', 'at' => time(), 'said' => mb_substr($said, 0, GoalReview::MAX_SAID)], 'merging');
        $this->hub->log($s['id'], 'assistant', 'notice', $this->t('Its merge is asked: this project allows it.'));
        $this->hub->say($s, self::ASK, once: false);
        return true;
    }

    /** The person stopped the objective: its merge is no longer asked, or the session is told to take it back. */
    public function stop(array $g): void
    {
        $s = $this->hub->get((string)$g['session']);
        if ($g['state'] !== 'merging' || $this->hub->unsay((string)$g['session'], self::ASK) || !$s) return;
        $this->hub->say($s, self::TAKE_BACK, once: false);
    }

    private function allowed(array $g): bool
    {
        if ($this->app->gaps()->prepares((string)$g['session'])) return false; // 1.305.0: a change of the assistant itself, the person looks at it first
        if (HouseRules::on('approvals') || !$this->app->cfg->teamReview || !$this->app->team()->configured()) return false; // without a review, no merge is asked from here
        try {
            foreach ($this->app->codeRepositories()->all()['repositories'] as $r) if ($r['name'] === AgentHub::projectOf((string)$g['cwd'])) return $r['merge'] === true && $r['merge_locked'] === '';
        } catch (\RuntimeException $e) { Log::info('goal merge: not asked: ' . $e->getMessage()); }
        return false;
    }

    /** What the agent team said of a merge of this session: kept, and the objective that waited for it ends. */
    public function said(string $session, bool $done, string $url, string $why): void
    {
        $g = $this->goals->of($session);
        if (!$g || !Goals::read($g)) return;
        $m = self::of($g);
        if (!$done && $g['state'] !== 'merging') return; // refused while it still works: it reads why, and goes on
        $this->keep($g, ['state' => $done ? 'done' : 'refused', 'url' => $url, 'why' => mb_substr(trim($why), 0, 300)] + $m);
        if ($g['state'] === 'merging') $this->goals->merged($this->goals->get((int)$g['id']), (string)($m['said'] ?? ''));
    }

    public function tick(?int $now = null): void
    {
        foreach ($this->app->store->q("SELECT * FROM agent_goals WHERE state = 'merging'")->fetchAll() as $g) {
            $m = self::of($g);
            if (($now ?? time()) - (int)($m['at'] ?? 0) < self::WAIT) continue;
            $this->keep($g, ['state' => 'refused', 'why' => $this->t('its checks were not over in time')] + $m);
            $this->goals->merged($this->goals->get((int)$g['id']), (string)($m['said'] ?? ''));
        }
    }

    /** @return array{state?:string, url?:string, why?:string} asked, done, refused; empty: none asked */
    public static function of(array $g): array { return json_decode((string)($g['merge'] ?? ''), true) ?: []; }

    /** What the end of the objective says of it. */
    public function word(array $g): string
    {
        $m = self::of($g);
        return match ($m['state'] ?? '') {
            'done' => ($m['url'] ?? '') !== '' ? $this->t('Merged into the project. Installing it stays yours.') . " {$m['url']}" : $this->t('It says that its work is merged, at an address that is not one of your repositories: check it there.'),
            'refused' => $this->t('Not merged, it waits for you: {why}', ['why' => ($m['why'] ?? '') !== '' ? $m['why'] : $this->t('no reason was given')]),
            default => '',
        };
    }

    private function keep(array $g, array $merge, string $state = ''): void
    {
        $this->goals->set((int)$g['id'], ($state !== '' ? ['state' => $state] : []) + ['merge' => (string)json_encode($merge, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)]);
    }

    private function t(string $text, array $vars = []): string { return I18n::t($this->app, $text, $vars); }
}
