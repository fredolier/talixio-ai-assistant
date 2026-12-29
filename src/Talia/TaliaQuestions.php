<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The agent sessions' questions, read by Talia as cards (1.119.0, J3-5; PRD R190, R191, R158). « lis-moi la question » reads
 * the oldest session that needs you in one sentence: the project, the question, its options, the one recommended. For a
 * short while after, the answer said aloud goes to that session as your own (by « you », as when typed on the board):
 * « A », « option B », « A, mais … », « vas-y », « non », or « réponds : … » for anything else. A permission request (an
 * agent wants to run a tool on your machine) is class C: the voice may deny it, never allow it.
 */
final class TaliaQuestions
{
    /** How long after a question is read an answer said aloud goes to its session. */
    public const WINDOW = 90;

    public function __construct(private App $app) {}

    /** Sessions that wait for your decision, the oldest first: a report not read yet is no question (1.308.0). */
    public function pending(): array
    {
        $this->app->agentHub(); // its tables
        $need = $this->app->store->q("SELECT * FROM agent_sessions WHERE state = 'permission' OR (state = 'waiting' AND seen < updated) ORDER BY updated, id")->fetchAll();
        return array_values(array_filter($need, $this->app->plainAsk()->asks(...)));
    }

    /** One session's question as a card: what to say, the options, the one recommended. */
    public function card(array $s): array
    {
        $project = AgentHub::projectOf((string)$s['cwd']) ?: (string)$s['agent'];
        if ($s['state'] === 'permission') {
            $say = I18n::t($this->app, '{project} asks to run: {what}. Allow it on the board; you can say no.', ['project' => $project, 'what' => mb_substr((string)$s['question'], 0, 160)]);
            return ['id' => $s['id'], 'seq' => (int)$s['seq'], 'project' => $project, 'kind' => 'permission', 'ask' => mb_substr((string)$s['question'], 0, 160), 'say' => $say, 'options' => [], 'recommended' => null, 'form' => null, 'points' => [], 'see' => false, 'context' => ''];
        }
        ['ask' => $question, 'options' => $options, 'recommended' => $rec, 'step' => $step, 'of' => $of, 'form' => $form, 'points' => $points, 'see' => $see, 'context' => $context, 'unlisted' => $unlisted] = $this->app->plainAsk()->card($s); // 1.308.0: in everyday words, one question at a time
        if ($of > 1) $question = I18n::t($this->app, 'Question {n} of {of}. {ask}', ['n' => $step, 'of' => $of, 'ask' => $question]);
        $parts = [I18n::t($this->app, '{project}: {question}', ['project' => $project, 'question' => ($context !== '' ? rtrim($context, ' .') . '. ' : '') . rtrim($question, ' .')])];
        // 1.223.0 (lot 3 of docs/design/talia/presence.md): the options are said by their words, never by their letter (« A »
        // is heard as « ah », and letters also name the voice classes); the letters stay on the screen
        $word = fn(string $v) => rtrim(mb_substr($v, 0, 80), ' .');
        if ($points) $parts[] = I18n::t($this->app, 'The {n} points are on the screen', ['n' => count($points)]); // too long to be listened to
        if ($unlisted) $parts[] = I18n::t($this->app, 'Read the list on the screen before you answer');
        if ($options) $parts[] = I18n::t($this->app, 'The options: {list}', ['list' => implode('; ', array_map($word, $options))]);
        if ($rec) $parts[] = I18n::t($this->app, 'I would lean towards: {option}', ['option' => $word($options[$rec])]);
        $parts[] = I18n::t($this->app, 'Your answer?');
        return ['id' => $s['id'], 'seq' => (int)$s['seq'], 'project' => $project, 'kind' => 'question', 'ask' => $question, 'say' => implode('. ', $parts), 'options' => $options, 'recommended' => $rec, 'form' => $form, 'points' => $points, 'see' => $see, 'context' => $context];
    }

    /** « A) … », « **B.** … », « - C : … » lines: ['A' => '…', 'B' => '…']; fewer than two is no choice. */
    public static function options(string $msg): array
    {
        preg_match_all('/^[\s>*_-]*\**\(?([A-D])\)?\**\s*[).:—–-]\s*\**\s*(.+?)\s*$/mu', $msg, $m, PREG_SET_ORDER);
        // 1.308.0: all on the « QUESTION: » line of a team session: « … A) … B) … »
        if (count($m) < 2 && preg_match('/^\s*QUESTION\s*:(.*)$/mu', $msg, $line)) preg_match_all('/(?<!\S)\(?([A-D])\)\s+(.+?)(?=\s+\(?[A-D]\)\s|\s*$)/u', $line[1], $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $x) if (!isset($out[$x[1]])) $out[$x[1]] = trim(str_replace(['**', '__'], '', $x[2]));
        return count($out) >= 2 ? $out : [];
    }

    /** « Recommandation : A », « Recommended: B », « je recommande C »: the letter, if it is one of the options; none when they disagree. */
    public static function recommended(string $msg, array $options): ?string
    {
        $all = array_keys(array_filter($options, fn($v) => preg_match('/\((?:recommand|recommend|conseill|advised)/iu', $v)));
        preg_match_all('/\b(?:recommand\w*|recommend\w*|préconis\w*|reco)(?:\s*[:：]\s*|[ \t]*)\**[ \t]*(?:l\'option\s+|option\s+)?\(?(?-i:([A-D]))\b(?!\')/iu', $msg, $m);
        $all = array_values(array_unique([...$all, ...array_filter($m[1], fn($k) => isset($options[$k]))]));
        return count($all) === 1 ? $all[0] : null;
    }

    /** The question in the message: its last line ending with « ? », else its last paragraph, short. */
    public static function question(string $msg): string
    {
        $lines = array_values(array_filter(array_map(fn($l) => trim(str_replace(['**', '#', '`'], '', $l)), explode("\n", $msg)), fn($l) => $l !== ''));
        foreach (array_reverse($lines) as $l) if (preg_match('/^QUESTION\s*:\s*(.+?)(?:\s+\(?A\)\s.*)?$/u', $l, $m)) return mb_substr($m[1], 0, 220);
        foreach (array_reverse($lines) as $l) if (str_ends_with($l, '?')) return mb_substr($l, 0, 220);
        return mb_substr((string)end($lines) ?: '', 0, 220);
    }

    /** Reads the oldest question aloud on this channel and opens the answer window. Returns what to say. */
    public function readNext(string $channel): array
    {
        $all = $this->pending();
        if (!$all) return ['say' => I18n::t($this->app, 'No agent session needs you.'), 'card' => null];
        $card = $this->read($all[0], $channel);
        $more = count($all) - 1;
        return ['say' => $card['say'] . ($more > 0 ? ' ' . I18n::t($this->app, '({n} more after this one.)', ['n' => $more]) : ''), 'card' => $card];
    }

    /** This session's question as it is about to be read aloud: for a while, the answer said aloud goes to it. */
    public function read(array $s, string $channel): array
    {
        $card = $this->card($s); $st = $this->app->store;
        $st->set("talia.question.$channel", (string)json_encode(['id' => $card['id'], 'turn' => $turn = $this->app->plainAsk()->turn($s), 'at' => time()]));
        $this->app->missions()->toldTurn("session-{$card['id']}", $turn);
        $st->q("UPDATE approvals SET read_at = NULL, read_channel = '' WHERE read_channel = ?", [$channel]); // the last thing read is the one answered
        return $card;
    }

    /** Would an answer said aloud on this channel decide something: a request, or a session's question, was just read (1.299.0). */
    public function asked(string $channel): bool
    {
        return $this->app->approvals()->spokenTarget($channel) !== null || $this->target($channel) !== null;
    }

    /** The session whose question was read on this channel, still waiting on the same question, within the window; else null. */
    public function target(string $channel): ?array
    {
        $r = json_decode((string)$this->app->store->get("talia.question.$channel"), true);
        if (!is_array($r) || (int)($r['at'] ?? 0) < time() - self::WINDOW) return null;
        $s = $this->app->agentHub()->get((string)$r['id']);
        return $s && in_array($s['state'], ['waiting', 'permission'], true) && $this->app->plainAsk()->turn($s) === (string)($r['turn'] ?? '') ? $s : null;
    }

    /**
     * 1.223.0: an option said by its words or its place (« migrer table par table », « la deuxième », « la dernière »):
     * its letter, as parseAnswer gives it; null when no single option is meant.
     */
    public static function byWord(string $text, array $options): ?array
    {
        if (!$options) return null;
        $norm = self::plain(...); $t = self::said($text);
        $keys = array_keys($options);
        if (($n = self::place($text)) !== null) return $n < 0 ? ['reply', end($keys)] : (isset($keys[$n]) ? ['reply', $keys[$n]] : null);
        if ($t === '') return null;
        $score = [];
        foreach ($options as $k => $v) {
            $o = $norm($v);
            if ($o === $t || str_starts_with($o, $t . ' ') || str_starts_with($t, $o)) return ['reply', $k];
            $words = array_filter(explode(' ', $o), fn($w) => mb_strlen($w) >= 4);
            $score[$k] = count(array_filter($words, fn($w) => preg_match('/(?:^| )' . preg_quote($w, '/') . '(?: |$)/u', $t)));
        }
        arsort($score); $top = array_slice($score, 0, 2, true); $v = array_values($top);
        return $v[0] > 0 && ($v[1] ?? 0) < $v[0] ? ['reply', (string)array_key_first($top)] : null;
    }

    /** « la deuxième », « first »: its place from 0, -1 for the last; null when it is no place. */
    public static function place(string $text): ?int
    {
        return match (self::said($text)) {
            'premiere', 'première', 'premier', 'first', 'first one' => 0, 'deuxieme', 'deuxième', 'seconde', 'second', 'second one' => 1, 'troisieme', 'troisième', 'third', 'third one' => 2,
            'quatrieme', 'quatrième', 'fourth' => 3, 'derniere', 'dernière', 'dernier', 'last', 'last one' => -1, default => null,
        };
    }

    private static function plain(string $x): string { return trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($x))); }

    /** What is chosen, without « je prends la … ». */
    private static function said(string $text): string
    {
        return (string)preg_replace('/^(?:(?:je prends|je choisis|on prend|prends|choisis|plutôt|plutot|i take)\s+)?(?:la |le |l |the |option )?/u', '', self::plain($text));
    }

    public function forget(string $channel): void { $this->app->store->set("talia.question.$channel", ''); }

    /**
     * What is said aloud, as an answer to the question read: [kind, text] where kind is reply, deny or allow; null when
     * it is not an answer (it goes to the assistant as usual).
     */
    public static function parseAnswer(string $text): ?array
    {
        $t = trim($text);
        if (preg_match('/^(?:(?:la |l\')?option\s+|la\s+|réponse\s+)?([A-Da-d])(?:\s*[.!]?\s*$|\s*,\s*(?:mais|but)\b\s*(.+)$)/isu', $t, $m))
            return ['reply', strtoupper($m[1]) . (isset($m[2]) && trim($m[2]) !== '' ? ', mais ' . trim($m[2]) : '')];
        if (preg_match('/^(?:vas-y|vas y|go ahead|go|ok vas-y|fais-le|do it)\s*[.!]?$/iu', $t)) return ['reply', 'vas-y'];
        if (preg_match('/^(?:oui|yes|autorise|allow)\s*[.!]?$/iu', $t)) return ['allow', ''];
        if (preg_match('/^(?:non|no|refuse)\s*[.!]?$/iu', $t)) return ['deny', 'non'];
        if (preg_match('/^(?:réponds|répond|dis-lui|answer|tell it)\s*[:,]?\s*(\S.*)$/isu', $t, $m)) return ['reply', trim($m[1])];
        return null;
    }

    /**
     * 1.326.0: « oui, ça me convient », « non », « d'accord, mais … »: a plain agreement or refusal, whole, as an answer to the question on
     * the screen; null for anything else, a sentence that only begins that way included (« oui, ouvre mes mails »).
     */
    public static function assent(string $text): ?string
    {
        $t = trim(str_replace('’', "'", $text));
        $fine = "(?:(?:oui|ok|d'accord|parfait|super|très bien|c'est (?:bon|bien|ok|parfait|validé|d'accord)|(?:ça|tout|cela|elles?|ils?) (?:me |nous )?(?:va|vont|convient|conviennent|plaît|plaisent|plait)(?: très bien| bien| parfaitement)?|je (?:valide|suis d'accord)|j'approuve|vas-y|allez-y|tu peux y aller|yes|okay|fine|perfect|agreed|go ahead|it suits me|(?:that|this|it)(?:'s| is) (?:fine|good|ok))(?: pour moi| for me)?)";
        $no = "(?:non|no|pas d'accord|ça ne (?:me )?(?:va|convient|plaît) pas|ça (?:me )?(?:va|convient) pas|not (?:yet|now)|pas (?:encore|maintenant))";
        return mb_strlen($t) <= 500 && !str_contains($t, '?') && preg_match("/^(?:$fine(?:[\\s,.!]+$fine){0,3}|$no(?:[\\s,.!]+$no){0,2})(?:[\\s,.!]*(?:mais|but)\\b.+)?[\\s.!]*$/isu", $t) ? $t : null;
    }

    /** Sends an answer said aloud to the session read; returns what to say. */
    public function answer(array $s, array $ans, string $channel): string
    {
        $project = AgentHub::projectOf((string)$s['cwd']) ?: (string)$s['agent'];
        $hub = $this->app->agentHub();
        [$kind, $text] = $ans;
        if ($s['state'] === 'permission') {
            if ($kind === 'deny') { $hub->command((string)$s['id'], 'deny', I18n::t($this->app, 'Denied by voice.'), 'you'); $this->forget($channel);
                return I18n::t($this->app, 'Denied: {project} will not run it.', ['project' => $project]); }
            return I18n::t($this->app, 'A permission is never given by voice: allow it on the board, or say no.');
        }
        if ($kind === 'allow') $text = 'oui';
        $said = $this->card($s)['options'][$text] ?? $text;
        if ($this->app->plainAsk()->answer((string)$s['id'], $text, (int)$s['seq'])['next']) return I18n::t($this->app, 'Noted.') . ' ' . $this->read($hub->get((string)$s['id']), $channel)['say']; // the next question, and its window
        $this->forget($channel);
        $text = $said;
        return I18n::t($this->app, 'Sent to {project}: « {text} ».', ['project' => $project, 'text' => $text]);
    }
}
