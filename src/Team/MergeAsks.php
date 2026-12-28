<?php
declare(strict_types=1);
namespace Talixio;

/**
 * One merge, accepted by a touch (1.323.0, agent-network 0.104.0, docs/design/agent-rules.md). Where merging is left to the person,
 * the agent team looks at what a session finished, waits for its checks, then says that this very commit may be merged. It becomes a
 * request like any other (Approvals), on every screen. The yes goes back with the commit, and the team looks at everything again.
 * What the team never merges this way (checks, agents' rules, deployment, secrets) becomes a gesture only the person makes, with its link.
 */
final class MergeAsks
{
    public const TOOL = 'team_merge';
    /** What the team begins its reason with, when only a person may merge. */
    private const LEFT = 'left to the person';
    private const PATH = '/api/sessions/merge';
    /** What sessions said, not looked at yet; and the requests made, by session. */
    private const HEARD = 'agents.merge_heard', ASKED = 'agents.merge_asked';
    private const CAP = 50;
    /** The agent team may be away, for an update: seconds between two looks, and after which a report is dropped. */
    private const AGAIN = 300, DROPPED = 86400;
    /** The team asks its session's machine before it answers. */
    private const WAIT = 120;

    public function __construct(private App $app) {}

    /** What a session of the team says of a merge. Written down only: the board answers at once, and the worker looks at it (look). */
    public function heard(string $type, array $session, array $merge, string $why, string $label): void
    {
        $text = fn(string $k, int $max) => is_string($merge[$k] ?? null) ? AgentNetwork::clean($merge[$k], $max) : '';
        $id = (string)$session['id'];
        $asked = $this->kept(self::ASKED)[$id] ?? null;
        if ($asked) { // whatever is said now, what was asked before is over
            $this->forget($id);
            if ($type === 'merge_refused' && ($asked['yes'] ?? false)) $this->app->notifier()->notify($this->t('The merge you accepted was not made'),
                $this->t('{session}: {why}', ['session' => $asked['label'], 'why' => $why !== '' ? AgentNetwork::clean($why, 300) : $this->t('no reason was given')]), type: 'agent', url: '#projects');
        }
        $left = $type === 'merge_refused' && str_starts_with($why, self::LEFT);
        $commit = $text('ready', 64);
        if (!$left && ($type !== 'merge_ready' || !preg_match('/^[0-9a-f]{40}$/D', $commit))) return;
        $all = array_diff_key($this->kept(self::HEARD), [$id => 1]);
        $all[$id] = ['left' => $left, 'commit' => $left ? '' : $commit, 'url' => $text('url', 500), 'title' => self::title($text('title', 200)), 'label' => AgentNetwork::clean($label, 100),
            'project' => AgentHub::projectOf((string)$session['cwd']), 'at' => time(), 'next' => 0];
        $this->keep(self::HEARD, $all);
    }

    /** The worker's: each report not looked at yet becomes a request, or a gesture when only the person can merge. */
    public function look(?int $now = null): void
    {
        $now ??= time();
        if (!($all = array_filter($this->kept(self::HEARD), fn($one) => $one['next'] <= $now)) || !$this->app->team()->configured()) return;
        try { $repositories = array_column($this->app->codeRepositories()->all()['repositories'], null, 'name'); }
        catch (\RuntimeException $e) {
            Log::info('merges: not asked yet: ' . $e->getMessage());
            $this->keep(self::HEARD, array_filter(array_map(fn($one) => ['next' => $now + self::AGAIN] + $one, $all) + $this->kept(self::HEARD), fn($one) => $one['at'] > $now - self::DROPPED));
            return;
        }
        foreach ($all as $id => $one) {
            $this->keep(self::HEARD, array_diff_key($this->kept(self::HEARD), [$id => 1]));
            $r = $repositories[$one['project']] ?? null;
            if (!$r) { Log::info("merges: {$one['label']} names no repository of the agent team"); continue; }
            $page = preg_replace('/\.git$/D', '', $r['address']);
            // the page is where the person looks before they answer: one of this very repository, or none
            $one['url'] = Merges::page($one['url'], $r['address']) ? $one['url'] : '';
            if ($one['left'] || $r['merge_locked'] !== '') { $this->leave($one, $r, $one['url'] ?: $page); continue; }
            $this->ask((string)$id, ['address' => $r['address'], 'path' => $r['path']] + $one);
        }
    }

    private function ask(string $id, array $one): void
    {
        $this->keep(self::ASKED, array_slice([$id => $one] + $this->kept(self::ASKED), 0, self::CAP, true));
        $args = ['session' => $id, 'commit' => $one['commit']];
        $this->app->approvals()->request(self::TOOL, $args, $this->summary($args));
    }

    private function leave(array $one, array $r, string $link): void
    {
        $this->app->gestures()->prepare(['kind' => 'merge', 'project' => $r['path'], 'link' => $link, 'title' => $this->t('Merge the work on {repository} yourself, on its page: it changes checks, rules, access or a deployment, or could not be checked in full.', ['repository' => $r['path']])], $one['label']);
    }

    /** What the person reads before they answer: from what the team said, never from the words of a call. */
    public function summary(array $a): string
    {
        $one = $this->waiting($a);
        return $this->t('Accept a merge into {repository}: « {title} »', ['title' => mb_substr($one['title'] ?: $one['label'], 0, 120), 'repository' => $one['path']])
            . ($one['title'] !== '' ? "\n" . $this->t('This title is the agent\'s own.') : '')
            . "\n" . $this->t('Its checks passed. If this repository publishes or installs something after a merge, that starts too.')
            . ($one['url'] !== '' ? "\n" . $one['url'] : '');
    }

    /** The one merge that waits under these words (a session's id, its name, its repository), so that asking for it again is the same request. */
    public function named(string $said): array
    {
        $all = array_filter($this->kept(self::ASKED), fn($one) => !($one['yes'] ?? false)); // accepted already: with the team
        if (!$all) throw new \InvalidArgumentException($this->t('No merge waits for you.'));
        $fits = isset($all[$said]) ? [$said] : array_values(array_filter(array_keys($all), fn($id) => array_intersect(CodeSessions::closest($said, [$all[$id]['label'], $all[$id]['project']]), [$all[$id]['label'], $all[$id]['project']]) !== []));
        if (count($fits) !== 1) throw new \InvalidArgumentException($this->t('These merges wait for you: {list}. Say which.', ['list' => implode(', ', array_map(fn($one) => $one['label'] . ($one['title'] !== '' ? " « {$one['title']} »" : ''), $all))]));
        return ['session' => (string)$fits[0], 'commit' => $all[$fits[0]]['commit']];
    }

    /** The person said yes to this commit. @return string what to say */
    public function accept(array $a): string
    {
        // the tool runs for this very request only: neither an automation nor a model reaches the team by itself
        if ((Approvals::$current['tool'] ?? '') !== self::TOOL || (Approvals::$current['args'] ?? null) != $a) throw new \RuntimeException('a merge is accepted by the person, on its request.');
        $one = $this->waiting($a);
        try { $this->app->team()->call('POST', self::PATH, ['address' => $one['address'], 'session' => (string)preg_replace('/^fleet:/', '', (string)$a['session']), 'commit' => $one['commit']], self::WAIT); }
        catch (\RuntimeException $e) {
            if ($e->getCode() === 404 || $e->getCode() === 405) throw new \RuntimeException($this->t('Update my agent team first: from version 0.104.0, it can merge one piece of work you accept.'));
            throw new \RuntimeException($this->t('Not merged: {why} You can merge it on its page: {url}', ['why' => $e->getMessage(), 'url' => $one['url'] ?: $one['address']]));
        }
        $this->keep(self::ASKED, [(string)$a['session'] => ['yes' => true] + $one] + $this->kept(self::ASKED));
        return $this->t('Your agent team looks at it once more, then merges it. A notice says how it went, in a few minutes.');
    }

    private function waiting(array $a): array
    {
        $one = $this->kept(self::ASKED)[(string)($a['session'] ?? '')] ?? null;
        if (!$one || $one['commit'] !== ($a['commit'] ?? '')) throw new \RuntimeException($this->t('This merge is no longer waiting: the agent went on since, or it is already settled.'));
        return $one;
    }

    /** A request about a commit that is no longer the one is taken away. */
    private function forget(string $id): void
    {
        $this->keep(self::ASKED, array_diff_key($this->kept(self::ASKED), [$id => 1]));
        foreach ($this->app->approvals()->pending() as $p) if ($p['tool'] === self::TOOL && (json_decode((string)$p['args'], true)['session'] ?? '') === $id) $this->app->approvals()->expire((int)$p['id']);
    }

    /** An agent's title, which cannot pass for the rest of the sentence: no quotes, no address. */
    private static function title(string $said): string
    {
        return trim((string)preg_replace(['~\b[a-z][a-z0-9+.-]*://\S*|\bwww\.\S*~iu', '/[«»"“”„]/u', '/\s+/u'], ['', '', ' '], $said));
    }

    private function kept(string $key): array { return json_decode((string)$this->app->store->get($key), true) ?: []; }

    private function keep(string $key, array $all): void { $this->app->store->set($key, (string)json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)); }

    private function t(string $text, array $vars = []): string { return I18n::t($this->app, $text, $vars); }
}
