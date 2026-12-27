<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What the assistant weighs when it answers a coding agent for you (1.278.0, docs/design/director-knowledge.md §4), each
 * source with an id the model cites and the date it was said: your priorities, your rules, the rules learned, what the Mind
 * knows, your past answers, and your latest words. So an answer can say where it comes from (« Comes from », on the card),
 * a source can be forgotten from there, and an order of yours sets aside an older line whatever that line's rank.
 *
 * A source's `ref` names it for good (« priority:<hash of its words> », « learned:12 »); its id (P1, U2) only in one prompt.
 */
final class Sources
{
    /** The kinds that can be forgotten; the others are read where they are (the session's task, a dossier, your words). */
    public const FORGETTABLE = ['priority', 'rule', 'night', 'learned', 'trial', 'belief', 'decision'];
    private const LETTERS = ['priority' => 'P', 'rule' => 'R', 'night' => 'N', 'learned' => 'L', 'trial' => 'E', 'belief' => 'B', 'decision' => 'D', 'words' => 'U', 'dossier' => 'K', 'task' => 'T'];
    /** At most this many sources shown for one answer, and this much of what the Mind knows in the prompt. */
    private const CITED = 4;
    private const BELIEFS_CHARS = 3000;
    private const TEXT = 300;

    /** id => ['ref', 'kind', 'text', 'ts'] */
    private array $byId = [];

    /** @param array $dates what you said to keep, or when you wrote a line: ref => time; $dropped: ref => ['by', 'ts'], what your later words set aside */
    public function __construct(private array $dates = [], private array $dropped = []) {}

    /** The ref of a line you typed: it follows its words, so an edited line is a new one. */
    public static function lineRef(string $kind, string $text): string { return $kind . ':' . substr(sha1($text), 0, 16); }

    /** Everything that bears on a session's turn. */
    public static function gather(App $app, array $state, string $project, string $question): self
    {
        $s = new self((array)$state['dated'], (array)$state['dropped']);
        foreach ($state['priorities'] as $x) $s->add('priority', self::lineRef('priority', $x), $x);
        foreach ($state['rules'] as $x) $s->add('rule', self::lineRef('rule', $x), $x);
        foreach ($app->pilot()->night() as $x) $s->add('night', 'night', $x, $app->pilot()->nightSince());
        $safe = function (callable $fn) { try { $fn(); } catch (\Throwable $e) { Log::warn("agent sources: {$e->getMessage()}"); } }; // one source missing: the others still count
        $safe(function () use ($app, $s, $project) {
            foreach ($app->knowledge()->confirmedRules($project) as $r) $s->add('learned', "learned:{$r['id']}", (string)$r['text'], (int)$r['decided'], $r['project'] === '' ? '[all projects] ' : '[this project] ');
            foreach ($app->lessons()->onTrial($project) as $r) $s->add('trial', "trial:{$r['id']}", (string)$r['text'], (int)$r['created'], '[this project] ');
        });
        $safe(function () use ($app, $s) {
            $left = self::BELIEFS_CHARS;
            foreach ($app->mind()->decides() as $b) if (($left -= mb_strlen($b['text'])) >= 0) $s->add('belief', "belief:{$b['id']}", $b['text'], (int)$b['last_seen']);
        });
        $safe(function () use ($app, $s, $project, $question) {
            foreach ($question === '' ? [] : $app->pilot()->precedents($question, 3, $project) as $p)
                $s->add('decision', isset($p['id']) ? "decision:{$p['id']}" : 'decision', 'Q: ' . self::line(mb_substr($p['q'], -200)) . ' → A: ' . self::line(mb_substr($p['a'], 0, 200)), (int)$p['ts'], $p['project'] === $project ? '[this project] ' : '');
        });
        $safe(function () use ($app, $s, $project) {
            foreach ($app->knowledge()->words($project) as $w) $s->add('words', 'words', self::line(mb_substr($w['text'], 0, self::TEXT)), $w['ts'], '[' . (basename($w['cwd']) ?: '?') . '] ');
        });
        return $s;
    }

    /** One more source; $before is said in the prompt only. Returns its id. */
    public function add(string $kind, string $ref, string $text, int $ts = 0, string $before = ''): string
    {
        $id = self::LETTERS[$kind] . (count($this->of($kind)) + 1);
        $this->byId[$id] = ['ref' => $ref, 'kind' => $kind, 'text' => $text, 'ts' => max($ts, (int)($this->dates[$ref] ?? 0)), 'before' => $before];
        return $id;
    }

    private function of(string ...$kinds): array { return array_filter($this->byId, fn($x) => in_array($x['kind'], $kinds, true)); }

    /** One line of someone's words: no break to write past, no marker to close. */
    private static function line(string $x): string { return Knowledge::fence(trim((string)preg_replace('/\s+/u', ' ', $x))); }

    /** These kinds as lines of the prompt: id, date, words, and what of yours set the line aside. */
    public function lines(string ...$kinds): string
    {
        $out = [];
        foreach ($this->of(...$kinds) as $id => $x) {
            $d = $this->setAside($x);
            $out[] = "[$id] (" . ($x['ts'] ? date('Y-m-d H:i', $x['ts']) : 'no date: older than all that is dated') . ") {$x['before']}{$x['text']}"
                . ($d ? ' — NO LONGER COUNTS: the user said later « ' . self::line((string)$d['by']) . ' »' : '');
        }
        return $out ? implode("\n", $out) : '(none)';
    }

    /** Your words that set this source aside, unless it was said again since. */
    private function setAside(array $x): ?array
    {
        $d = $this->dropped[$x['ref']] ?? null;
        return $d && (int)$d['ts'] > $x['ts'] ? $d : null;
    }

    /** What the prompt says of your latest words: they are your will now, over what is older. */
    public function wordsSection(): string
    {
        return "The user's latest words to their agents, newest first, in any project. They are what the user wants now: when one of them drops, ends or reverses something listed "
            . "below that is OLDER than it (a priority, a rule, a habit, a past decision), that line no longer counts, whatever its rank. Words that do not name the subject change nothing to it.\n" . $this->lines('words') . "\n\n";
    }

    /**
     * What the model says it set aside, checked: [ref => ['by', 'ts', 'kind', 'text']]. Only words of yours, newer than the
     * line, can do it: an agent's message never can, whatever the model read in it.
     */
    public function dropped(mixed $said): array
    {
        $out = [];
        foreach (is_array($said) ? $said : [] as $x) {
            $a = is_array($x) && is_string($x['id'] ?? null) ? ($this->byId[$x['id']] ?? null) : null;
            $by = is_array($x) && is_string($x['by'] ?? null) ? ($this->byId[$x['by']] ?? null) : null;
            if ($a && $by && $by['kind'] === 'words' && $by['ts'] > $a['ts'] && in_array($a['kind'], self::FORGETTABLE, true) && $a['ref'] !== 'decision')
                $out[$a['ref']] = ['by' => $by['text'], 'ts' => $by['ts'], 'kind' => $a['kind'], 'text' => mb_substr($a['text'], 0, self::TEXT)];
        }
        return $out;
    }

    /** Does the model say that a source of this kind led to its answer, at any place? */
    public function cites(mixed $ids, string $kind): bool
    {
        foreach (is_array($ids) ? $ids : [] as $id) if (is_string($id) && ($this->byId[trim($id, '[] ')]['kind'] ?? '') === $kind) return true;
        return false;
    }

    /** The sources of an answer, for its card: those the model cites and that exist, then those it set aside. */
    public function cited(mixed $ids, array $dropped = []): array
    {
        $out = [];
        foreach (is_array($ids) ? $ids : [] as $id) {
            $x = is_string($id) ? ($this->byId[trim($id, '[] ')] ?? null) : null;
            if ($x && count($out) < self::CITED && !isset($dropped[$x['ref']])) $out[$x['kind'] . $x['ref'] . $x['ts']] = ['ref' => $x['ref'], 'kind' => $x['kind'], 'text' => mb_substr($x['text'], 0, self::TEXT), 'ts' => $x['ts']];
        }
        return array_map(self::shown(...), [...array_values($out), ...self::droppedList($dropped)]);
    }

    /** What was set aside, as sources of a list: with the words that did it. */
    public static function droppedList(array $dropped): array
    {
        return array_map(fn($ref, $d) => self::shown(['ref' => (string)$ref, 'kind' => $d['kind'], 'text' => $d['text'], 'ts' => 0, 'dropped' => ['by' => $d['by'], 'ts' => (int)$d['ts']]]), array_keys($dropped), $dropped);
    }

    private static function shown(array $x): array { return $x + ['forget' => in_array($x['kind'], self::FORGETTABLE, true) && $x['ref'] !== 'decision']; }
}
