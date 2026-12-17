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

    /** Sessions that need you (AgentHub::needCount's rule), the oldest first. */
    public function pending(): array
    {
        $this->app->agentHub(); // its tables
        return $this->app->store->q("SELECT * FROM agent_sessions WHERE state = 'permission' OR (state = 'waiting' AND seen < updated) ORDER BY updated, id")->fetchAll();
    }

    /** One session's question as a card: what to say, the options, the one recommended. */
    public function card(array $s): array
    {
        $project = AgentHub::projectOf((string)$s['cwd']) ?: (string)$s['agent'];
        if ($s['state'] === 'permission') {
            $say = I18n::t($this->app, '{project} asks to run: {what}. Allow it on the board; you can say no.', ['project' => $project, 'what' => mb_substr((string)$s['question'], 0, 160)]);
            return ['id' => $s['id'], 'seq' => (int)$s['seq'], 'project' => $project, 'kind' => 'permission', 'say' => $say, 'options' => [], 'recommended' => null];
        }
        $msg = (string)$s['last_message'];
        $options = self::options($msg);
        $rec = self::recommended($msg, $options);
        $sugg = $this->app->pilot()->boardSuggestion((string)$s['id'], (int)$s['seq']);
        $question = trim((string)($sugg['summary'] ?? '')) ?: self::question($msg);
        $parts = [I18n::t($this->app, '{project}: {question}', ['project' => $project, 'question' => rtrim($question, ' .')])];
        if ($options) $parts[] = I18n::t($this->app, 'The options: {list}', ['list' => implode('; ', array_map(fn($k, $v) => "$k, " . mb_substr($v, 0, 80), array_keys($options), $options))]);
        if ($rec) $parts[] = I18n::t($this->app, 'The one recommended: {option}', ['option' => $rec]);
        $parts[] = I18n::t($this->app, 'Your answer?');
        return ['id' => $s['id'], 'seq' => (int)$s['seq'], 'project' => $project, 'kind' => 'question', 'say' => implode('. ', $parts), 'options' => $options, 'recommended' => $rec];
    }

    /** « A) … », « **B.** … », « - C : … » lines: ['A' => '…', 'B' => '…']; fewer than two is no choice. */
    public static function options(string $msg): array
    {
        preg_match_all('/^[\s>*_-]*\**\(?([A-D])\)?\**\s*[).:—–-]\s*\**\s*(.+?)\s*$/mu', $msg, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $x) if (!isset($out[$x[1]])) $out[$x[1]] = trim(str_replace(['**', '__'], '', $x[2]));
        return count($out) >= 2 ? $out : [];
    }

    /** « Recommandation : A », « Recommended: B », « je recommande C »: the letter, if it is one of the options. */
    public static function recommended(string $msg, array $options): ?string
    {
        if (!preg_match('/(?:recommand\w*|recommend\w*|préconis\w*|reco)\s*[:：]?\s*\**\s*(?:l\'option\s+|option\s+)?\(?([A-D])\b/iu', $msg, $m)) return null;
        return isset($options[$m[1]]) ? $m[1] : null;
    }

    /** The question in the message: its last line ending with « ? », else its last paragraph, short. */
    public static function question(string $msg): string
    {
        $lines = array_values(array_filter(array_map(fn($l) => trim(str_replace(['**', '#', '`'], '', $l)), explode("\n", $msg)), fn($l) => $l !== ''));
        foreach (array_reverse($lines) as $l) if (str_ends_with($l, '?')) return mb_substr($l, 0, 220);
        return mb_substr((string)end($lines) ?: '', 0, 220);
    }

    /** Reads the oldest question aloud on this channel and opens the answer window. Returns what to say. */
    public function readNext(string $channel): array
    {
        $all = $this->pending();
        if (!$all) return ['say' => I18n::t($this->app, 'No agent session needs you.'), 'card' => null];
        $card = $this->card($all[0]);
        $st = $this->app->store;
        $st->set("talia.question.$channel", (string)json_encode(['id' => $card['id'], 'seq' => $card['seq'], 'at' => time()]));
        $st->q("UPDATE approvals SET read_at = NULL, read_channel = '' WHERE read_channel = ?", [$channel]); // the last thing read is the one answered
        $more = count($all) - 1;
        return ['say' => $card['say'] . ($more > 0 ? ' ' . I18n::t($this->app, '({n} more after this one.)', ['n' => $more]) : ''), 'card' => $card];
    }

    /** The session whose question was read on this channel, still waiting on the same turn, within the window; else null. */
    public function target(string $channel): ?array
    {
        $r = json_decode((string)$this->app->store->get("talia.question.$channel"), true);
        if (!is_array($r) || (int)($r['at'] ?? 0) < time() - self::WINDOW) return null;
        $s = $this->app->agentHub()->get((string)$r['id']);
        return $s && (int)$s['seq'] === (int)$r['seq'] && in_array($s['state'], ['waiting', 'permission'], true) ? $s : null;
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
        $hub->command((string)$s['id'], 'reply', $text, 'you'); // your answer, as when typed on the board (R191)
        $this->forget($channel);
        return I18n::t($this->app, 'Sent to {project}: « {text} ».', ['project' => $project, 'text' => $text]);
    }
}
