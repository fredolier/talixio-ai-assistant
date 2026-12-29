<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What each engine knows of the work entrusted to it, read as missions of one shape (1.279.0): a background job, a team of
 * roles, an objective on a repository, an agent's session, a development or a mission of my agent team, the visibility
 * objective. A new engine adds one method here: no new page, no new word. Nothing is estimated: a step is shown when the
 * engine counts it. Reads only; what the person decides is in Missions.
 */
final class MissionSources
{
    /** An ended mission leaves the list after this many days (its report stays in Files, its line in the history of jobs). */
    private const KEEP_DAYS = 14;
    private const JOBS = 100, SESSIONS = 40, NOTE = 240;
    /** A session is not a mission given once: ended or read, it stays in sight for two days. */
    private const SESSION_DAYS = 2;
    private const STATES = [
        'queued' => 'work', 'running' => 'work', 'finalizing' => 'work', 'starting' => 'work', 'working' => 'work', 'checking' => 'work', 'checked' => 'work', 'reporting' => 'work', 'reviewing' => 'work', 'merging' => 'work', 'waiting' => 'work', 'ready' => 'work',
        'needs_you' => 'wait', 'permission' => 'wait', 'paused' => 'bad', 'done' => 'read', 'achieved' => 'read', 'ended' => 'read',
        'failed' => 'bad', 'impossible' => 'bad', 'expired' => 'bad', 'cancelled' => 'stop', 'stopped' => 'stop'];

    public function __construct(private App $app) {}

    /** @return array[] every mission, in no order */
    public function all(int $now): array
    {
        $off = $this->app->cfg->featuresOff; $since = $now - self::KEEP_DAYS * 86400;
        $list = $this->jobs($since);
        if (!in_array('pilotage', $off, true)) $list = [...$list, ...$this->roles($since), ...$this->goals($since), ...$this->sessions($now)];
        if (!in_array('team', $off, true)) $list = [...$list, ...$this->developments($since), ...$this->team($since), ...$this->visibility($since)];
        return $list;
    }

    /** The whole of one: what was asked, its result in full, what its agent may do, the technical lines. */
    public function detail(array $m): array
    {
        $key = $m['key'];
        [$asked, $result, $tech] = match ($m['kind']) {
            'job' => (function () use ($key) {
                $j = $this->app->store->job((int)$key);
                return [$j['instructions'], (string)$j['result'], [['Model', $j['tier']], ['Effort', $j['effort'] ?: $this->app->cfg->jobEffort], ['Number', '#' . $j['id']]]];
            })(),
            'roles' => (function () use ($key) {
                $d = $this->app->store->directive((int)$key);
                return [$d['goal'], (string)$d['result'], [['Number', '#' . $d['id']]]];
            })(),
            'goal' => (function () use ($key) {
                $g = $this->app->agentHub()->goals()->get((int)$key);
                return [$g['prompt'], (string)$g['report'], [['Machine', $g['machine']], ['Folder', $g['cwd']], ['Runs', $g['runs'] . ' / ' . $g['max_runs']]]];
            })(),
            'session' => [$m['session']['asked'], $m['session']['last_message'], [['Machine', $m['session']['machine']], ['Folder', $m['session']['cwd']], ['Agent', $m['session']['agent']]]],
            'development' => (function () use ($key) {
                $o = self::named($this->app->teamDev()->all(), $key);
                return [(string)($o['objective'] ?? ''), (string)$o['result'], array_values(array_filter([['Model', (string)($o['model'] ?? '')], ['Tokens', (string)(int)($o['tokens'] ?? 0)]], fn($x) => $x[1] !== '' && $x[1] !== '0'))];
            })(),
            'team' => (function () use ($key) {
                $o = self::named($this->app->teamMissions()->all(), $key);
                return [(string)$o['objective'], '', [['Number', $key]]];
            })(),
            'visibility' => [(string)(self::named($this->app->teamVisibility()->all(), $key)['targets'] ?? ''), '', []],
        };
        return ['asked' => trim($asked), 'result' => trim(MissionWords::amounts($result)), 'rights' => $this->rights($m['kind']), 'technical' => array_map(fn($x) => [$this->t($x[0]), (string)$x[1]], $tech)];
    }

    /** What its agent may do without asking, as the engines enforce it. @return array<array{0:string,1:string}> */
    private function rights(string $kind): array
    {
        [$free, $asks, $never] = ['Without asking', 'Asks you', 'Cannot do it'];
        $rows = match ($kind) {
            'job', 'roles' => [['Read your files and the web', $free], ['Save its report in Files', $free], ['Send, publish, delete', $never]],
            'goal', 'session' => [['Read and write the code of its folder', $this->t('Its own settings')], ['Record its work and send its own branch', $this->app->agentHub()->ownBranch() ? $free : $asks], ['Merge, install, delete', $asks]],
            'visibility' => [['Publish what your guidelines allow', $free], ['Anything else', $asks]],
            default => [['Work in its own workspace', $free], ['Commands your team keeps for you', $asks]],
        };
        return array_map(fn($r) => [$this->t($r[0]), $this->t($r[1])], $rows);
    }

    /** The assistant's own background work. The roles of a team show under it, what the assistant learns alone does not show. */
    private function jobs(int $since): array
    {
        $rows = $this->app->store->q("SELECT id, title, status, kind, space, created, started, finished, cost_usd, max_cost_usd, report_file, parent, session, substr(result, 1, 600) AS head FROM jobs
            WHERE COALESCE(kind, 'agent') NOT IN ('worker', 'conductor', 'reflect') AND directive IS NULL AND (status IN ('queued', 'running') OR COALESCE(NULLIF(finished, 0), created) >= CAST(? AS INTEGER)) ORDER BY id DESC LIMIT CAST(? AS INTEGER)", [$since, self::JOBS])->fetchAll();
        return array_map(function ($j) {
            $doc = $this->document((int)$j['report_file']);
            return $this->mission('job', (int)$j['id'], $j['title'], $j['status'], ['space' => (int)$j['space'], 'started' => (int)($j['started'] ?: $j['created']), 'ended' => (int)$j['finished'],
                'at' => (int)($j['finished'] ?: $j['started'] ?: $j['created']), 'note' => (string)$j['head'], 'documents' => $doc ? [$doc] : [], 'cost' => (float)$j['cost_usd'], 'cap' => (float)$j['max_cost_usd'],
                'parent' => $j['parent'] ? 'job-' . $j['parent'] : '', 'agent' => $this->t('Research agent'),
                'can' => ['stop' => true, 'correct' => $j['kind'] === 'agent', 'continue' => $j['status'] !== 'done']]);
        }, $rows);
    }

    /** A team of roles run by the director: its roles are its steps. */
    private function roles(int $since): array
    {
        $rows = array_filter($this->app->store->directives(30), fn($d) => !$d['finished'] || (int)$d['finished'] >= $since);
        return array_values(array_map(function ($d) {
            $workers = $this->app->store->directiveWorkers((int)$d['id']);
            $steps = array_map(fn($w) => ['name' => ucfirst(str_replace(['-', '_'], ' ', (string)($w['role'] ?: $w['title']))), 'state' => $this->step($w['status'])], $workers);
            return $this->mission('roles', (int)$d['id'], $d['title'], $d['status'], ['space' => (int)$d['space'], 'started' => (int)$d['ts'], 'ended' => (int)$d['finished'],
                'at' => (int)($d['finished'] ?: max([(int)$d['ts'], ...array_map(fn($w) => (int)($w['finished'] ?: $w['started']), $workers)])), 'steps' => $steps,
                'documents' => array_values(array_filter(array_map(fn($w) => $this->document((int)$w['report_file']), $workers))),
                'cost' => array_sum(array_column($workers, 'cost_usd')), 'cap' => array_sum(array_column($workers, 'max_cost_usd')),
                'agent' => $this->n('1 agent', '{n} agents', count($workers)), 'can' => ['stop' => true]]);
        }, $rows));
    }

    /** An objective on a repository: its checks are its steps. */
    private function goals(int $since): array
    {
        $list = array_filter($this->app->agentHub()->goals()->all(), fn($g) => $g['active'] || $g['updated'] >= $since);
        $made = $this->app->agentFiles()->made(array_values(array_filter(array_column($list, 'session'))));
        return array_values(array_map(fn($g) => $this->mission('goal', $g['id'], $g['title'], $g['state'], ['project' => $g['project'], 'started' => $g['created'], 'ended' => $g['active'] || $g['state'] === 'paused' ? 0 : $g['updated'],
            'at' => $g['updated'], 'note' => self::plainly($g) ?: (string)($g['ask']['why'] ?? $g['why']), 'ask' => $g['ask'] ? ['question' => self::plainly($g), 'why' => (string)($g['ask']['why'] ?? ''), 'text' => (string)($g['ask']['text'] ?? '')] : null,
            'steps' => $g['read'] ? array_map(fn($s) => ['name' => $this->t($s[0]), 'state' => $s[1]], $g['stages']) : array_map(fn($r) => ['name' => (string)$r['cmd'], 'state' => !empty($r['ok']) ? 'done' : ($g['active'] ? 'todo' : 'bad'), 'code' => true], $g['result']),
            'documents' => $made[$g['session']] ?? [], 'agent' => $g['machine'], 'open' => $g['session'], 'can' => ['stop' => true, 'continue' => $g['state'] === 'paused', 'correct' => false, 'installed' => $g['read'] && $g['state'] === 'done' && $g['stages'] !== []]]), $list));
    }

    /** The sessions of the coding agents that no objective, role or development accounts for. */
    /** What an objective asks, when its words can be read by someone who has not seen the code. */
    private static function plainly(array $g): string { $q = (string)($g['ask']['question'] ?? ''); return PlainAsk::technical($q) ? '' : $q; }

    private function sessions(int $now): array
    {
        // a session given an objective is a mission of its own again once it ended; one started for it never was
        $goals = array_column(array_filter($this->app->agentHub()->goals()->all(), fn($g) => !$g['read'] || $g['active'] || $g['state'] === 'paused'), 'session');
        $jobs = $this->app->store->q("SELECT session FROM jobs WHERE session != ''")->fetchAll(\PDO::FETCH_COLUMN);
        $goals = [...$goals, ...$this->app->agentHub()->goals()->reviewers()]; // read with the objective they review
        $out = []; $recent = $this->app->agentHub()->recent($now - self::SESSION_DAYS * 86400, self::SESSIONS);
        $made = $this->app->agentFiles()->made(array_column($recent, 'id'));
        foreach ($recent as $s) {
            if (in_array($s['id'], $goals, true) || in_array($s['id'], $jobs, true) || trim($s['asked'] . $s['last_message']) === '') continue;
            $state = match (true) {
                $s['state'] === 'permission' => 'permission',
                $s['column'] === 'need' => $s['asks'] ? 'needs_you' : 'done',
                $s['column'] === 'working' || $s['pending'] > 0 && $s['state'] === 'waiting' => 'working', // answered: it has yet to read it
                $s['state'] === 'stopped' => 'stopped',
                default => 'ended',
            };
            $out[] = $this->mission('session', $s['id'], MissionWords::title($s['asked']) ?: $s['project'], $state, ['project' => $s['project'], 'started' => $s['started'], 'at' => $s['updated'],
                'ended' => $state === 'working' || $state === 'permission' || $state === 'needs_you' ? 0 : $s['updated'], 'seen' => $s['column'] !== 'need', 'note' => $s['doing'] ?: $s['last_message'], 'session' => $s,
                'documents' => $made[$s['id']] ?? [], 'cost' => $s['cost'], 'estimated' => true, 'agent' => $s['machine'], 'open' => $s['id'], 'can' => ['objective' => in_array($s['agent'], Goals::FOLLOWS, true) && !in_array($s['state'], ['ended', 'stopped'], true), 'stop' => !in_array($s['state'], ['ended', 'stopped'], true), 'correct' => !in_array($s['state'], ['ended', 'stopped'], true)]]);
        }
        return $out;
    }

    /** A development given to my agent team. */
    private function developments(int $since): array
    {
        $list = array_filter($this->app->teamDev()->all(), fn($o) => $o['state'] === 'running' || (int)($o['ended'] ?? $o['seen']) >= $since);
        return array_values(array_map(function ($o) {
            $link = TeamDev::pullRequest((string)$o['result']);
            return $this->mission('development', (string)$o['id'], (string)$o['title'], (string)$o['state'], ['project' => (string)$o['project'], 'started' => (int)$o['created'], 'ended' => (int)($o['ended'] ?? 0),
                'at' => (int)($o['ended'] ?? $o['seen']), 'note' => $o['state'] === 'running' ? (string)($o['objective'] ?? '') : (TeamDev::aloud((string)$o['result']) ?: (string)$o['result']),
                'documents' => [...$this->files((string)$o['id']), ...($link !== '' ? [['url' => $link, 'name' => $this->t('The pull request')]] : [])], 'agent' => $this->t('My agent team'), 'can' => ['stop' => true]]);
        }, $list));
    }

    /** A mission given to my agent team from a conversation; a team it proposes waits for the person's yes. */
    private function team(int $since): array
    {
        $list = array_filter($this->app->teamMissions()->all(), fn($o) => empty($o['told']) || ($o['phase'] ?? '') === 'approval' || (int)($o['ended'] ?? $o['created']) >= $since);
        return array_values(array_map(fn($o) => $this->mission('team', $o['id'], (string)($o['objective'] ?? ''), ($o['phase'] ?? '') === 'approval' ? 'needs_you' : (string)(empty($o['told']) ? 'running' : ($o['state'] ?? 'achieved')),
            ['space' => (int)($o['space'] ?? 0), 'started' => (int)$o['created'], 'ended' => empty($o['told']) || ($o['phase'] ?? '') === 'approval' ? 0 : (int)($o['ended'] ?? $o['created']), 'at' => (int)($o['ended'] ?? $o['created']),
                'note' => ($o['phase'] ?? '') === 'approval' ? $this->t('A team is proposed. Once you approve it, the work starts by itself.') : '', 'documents' => $this->files($o['id']),
                'agent' => $this->t('My agent team'), 'link' => '#agents/team', 'can' => ['stop' => empty($o['told'])]]), $list));
    }

    /** The visibility objective: its publications are its steps. It has no end. */
    private function visibility(int $since): array
    {
        $list = array_filter($this->app->teamVisibility()->all(), fn($o) => $o['state'] === 'running' || (int)$o['created'] >= $since);
        return array_values(array_map(fn($o) => $this->mission('visibility', (string)$o['id'], $o['title'], $o['state'], ['started' => (int)$o['created'], 'ended' => $o['state'] === 'running' ? 0 : (int)$o['created'],
            'at' => (int)(max([0, ...array_column($o['runs'], 'started')]) ?: $o['created']), 'note' => (string)$o['targets'],
            'steps' => array_map(fn($r) => ['name' => $r['title'] !== '' ? $r['title'] : $this->t($r['channel'] === 'article' ? 'an article' : 'a post'), 'state' => $this->step((string)$r['state'])], array_slice($o['runs'], -8)),
            'agent' => $this->t('My agent team'), 'can' => ['stop' => true]]), $list));
    }

    private function mission(string $kind, string|int $key, string $title, string $state, array $more): array
    {
        $steps = $more['steps'] ?? []; $over = in_array(self::STATES[$state] ?? 'work', ['read', 'bad', 'stop'], true);
        $can = ($more['can'] ?? []) + ['stop' => false, 'correct' => false, 'continue' => false, 'objective' => false, 'installed' => false];
        if ($state !== 'paused' && $over) $can['stop'] = $kind === 'session' && $can['stop'];
        if (!$over && $kind !== 'session') $can['correct'] = false;
        if (!$over || $state === 'done' || $state === 'achieved') $can['continue'] = false;
        return ['id' => "$kind-$key", 'kind' => $kind, 'key' => (string)$key, 'title' => self::line($title, 160), 'state' => self::STATES[$state] ?? 'work', 'queued' => $state === 'queued', 'asks' => $state === 'permission' ? 'permission' : ($state === 'needs_you' ? 'answer' : ''),
            'project' => (string)($more['project'] ?? ''), 'space' => $more['space'] ?? 0, 'agent' => (string)($more['agent'] ?? ''), 'started' => $more['started'] ?? 0, 'ended' => $more['ended'] ?? 0, 'at' => $more['at'] ?? 0, 'seen' => $more['seen'] ?? false,
            'steps' => $steps, 'done' => count(array_filter($steps, fn($s) => $s['state'] === 'done')), 'of' => count($steps), 'note' => self::line(MissionWords::note((string)($more['note'] ?? '')), self::NOTE), 'documents' => $more['documents'] ?? [],
            'cost' => $more['cost'] ?? null, 'cap' => $more['cap'] ?? 0, 'estimated' => $more['estimated'] ?? false, 'ask' => $more['ask'] ?? null, 'session' => $more['session'] ?? null, 'open' => (string)($more['open'] ?? ''), 'link' => $more['link'] ?? '',
            'parent' => $more['parent'] ?? '', 'can' => $can];
    }

    private function step(string $state): string
    {
        return match (self::STATES[$state] ?? 'work') { 'read' => 'done', 'bad', 'stop' => 'bad', default => in_array($state, ['queued', 'waiting'], true) ? 'todo' : 'now' };
    }

    /** The first line of a text, without its Markdown. */
    public static function line(string $text, int $max): string
    {
        $text = trim((string)preg_replace(['/\[([^\]]*)\]\([^)]*\)/u', '/^#+\s*[^\n]*\n/u', '/[*#`>|]+/u', '/\s+/u'], ['$1', '', '', ' '], trim($text)));
        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)) . '…' : $text;
    }

    private function document(int $id): ?array
    {
        $f = $id ? $this->app->files()->get($id) : null;
        return $f && empty($f['deleted_at']) ? ['id' => (int)$f['id'], 'name' => (string)$f['name'], 'folder' => (string)$f['folder'], 'kind' => (string)$f['kind']] : null;
    }

    private function files(string $mission): array { return array_values(array_filter(array_map(fn($f) => $this->document($f['id']), $this->app->teamFiles()->of($mission)))); }

    private static function named(array $list, string $id): array { foreach ($list as $o) if ((string)$o['id'] === $id) return $o; return []; }

    private function n(string $one, string $many, int $n): string { return $this->t($n === 1 ? $one : $many, ['n' => $n]); }

    private function t(string $text, array $values = []): string { return I18n::t($this->app, $text, $values); }
}
