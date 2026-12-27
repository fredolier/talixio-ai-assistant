<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Every agent told at once to go on alone (1.315.0, docs/design/projects.md): from the Projects page or by a sentence,
 * « laisse avancer tous mes agents ». The person says it; each open session gets the words a single one gets from « Let it go on alone… ».
 *
 * They answer no question that only the person can: a permission, a mockup or a text to look at, what they always decide, a form they began. Those
 * agents are left as they are, and named.
 */
final class AllAlone
{
    private const WORDS = 'Go on alone until {stop}. Keep your questions for the end, unless one stops all the work. For the rest, do what you recommend and write it down. What cannot be undone stays mine. This answers no question about deleting, sending, paying, merging or going live: ask me those again.';
    private const STOP_MAX = 200;
    private const NOUNS = '(?:agents?|sessions?|missions?|équipes?|projets?|teams?|projects?)';

    public function __construct(private App $app) {}

    /** The words of « Let it go on alone… » (web/app/400-agents-sessions.js), written once in the dictionary. */
    public static function words(App $app, string $stop): string
    {
        return I18n::t($app, self::WORDS,
            ['stop' => $stop !== '' ? $stop : I18n::t($app, 'the end of your plan')]);
    }

    /** What follows the stop in these words, in each language: how they are known again (PlainAsk::lastWord). @return string[] */
    public static function tails(): array { return array_map(fn($l) => explode('{stop}', I18n::tl($l, self::WORDS), 2)[1], I18n::LANGS); }

    /** « laisse avancer tous mes agents (seuls) (jusqu'à l'étape 5) »: where they stop, '' when it is not said; null when it is something else. */
    public static function asked(string $text): ?string
    {
        $go = '(?:avancer|continuer|travailler|bosser)'; $all = "(?:tou(?:s|tes) (?:les |mes |nos )?|les |mes |nos )(?:autres )?" . self::NOUNS;
        $alone = "(?:\\s+(?:tou(?:t|s|tes) )?seule?s?|\\s+en autonomie|\\s+de façon autonome)";
        $forms = ["(?:fais|laisse|faire|laisser)(?:[- ]moi)? $go (?:$all|tout le monde)$alone?", "(?:fais|laisse|faire|laisser)(?:[- ]moi)? (?:$all|tout le monde) $go$alone?", "(?:mets|passe|laisse|mettre|passer|laisser) (?:$all|tout le monde) en autonomie",
            "let (?:all (?:the |my )?|the |my )" . self::NOUNS . ' (?:go on|work|carry on|continue)(?: (?:alone|by themselves|on their own))?'];
        // « fais avancer mes projets », « laisse travailler tout le monde » alone may be about people: it goes to the model
        if (!preg_match('/agents?\b|sessions?\b|missions?\b|seule?s?\b|autonom|alone|themselves|their own/iu', $text)) return null;
        // « laisser avancer tous les agents ? » asks about it; « tu peux laisser… ? » asks for it
        if (preg_match('/\?\s*$/', $text) && !preg_match("/\b(?:peux|pourrais|veux|aimerais|can you|could you)\b/iu", $text)) return null;
        foreach ($forms as $form)
            if (preg_match('/^' . CodeSessionAsk::ASIDE . CodeSessionAsk::POLITE . "$form(?:\\s+(?:jusqu'(?:à|a|au|aux)|until)\\s*(.+))?$/iu", CodeSessionAsk::plain($text), $m)) return trim($m[1] ?? '');
        return null;
    }

    /** Tells them. $project: only its agents, '' for all. $sees: what the conversation may speak of. @return array{say: string, sent: string[], held: string[]} */
    public function tell(string $stop = '', string $project = '', ?callable $sees = null): array
    {
        $stop = mb_substr(trim((string)preg_replace('/\s+/u', ' ', $stop)), 0, self::STOP_MAX);
        $words = self::words($this->app, $stop) . ' ' . $this->t('If nothing is left to do, say so and start nothing new.');
        $sent = $held = [];
        foreach ($this->app->missions()->all() as $m) {
            if (!self::hears($m) || ($sees && !$sees($m)) || ($project !== '' && mb_strtolower($m['project']) !== mb_strtolower($project))) continue;
            $name = MissionSources::line($m['project'] ?: $m['title'], self::STOP_MAX);
            if ($this->send($m['key'], $words)) $sent[] = $name; else $held[] = $name;
        }
        return ['say' => $this->sum($sent, $held), 'sent' => $sent, 'held' => $held];
    }

    /**
     * Whether these words can go to this mission: an open session, unless what it waits for is only the person's to give. « Do what
     * you recommend » would answer a question on a deletion, a merge or an e-mail, so that one is theirs too.
     */
    public function may(array $m): bool
    {
        return self::hears($m) && ($row = $this->app->agentHub()->get($m['key'])) !== null && $this->free($row);
    }

    private static function hears(array $m): bool { return $m['kind'] === 'session' && !$m['aside'] && $m['can']['correct']; }

    private function free(array $row): bool
    {
        if ($row['state'] !== 'waiting') return $row['state'] === 'working';
        $ask = $this->app->plainAsk();
        return !$ask->toSee($row) && !$ask->started($row) && !($ask->asks($row) && Pilot::sensitive(PlainAsk::recommends($row, $ask->before((string)$row['id']))));
    }

    /** False when it is not free, or when it asked something else meanwhile. */
    private function send(string $id, string $words): bool
    {
        $hub = $this->app->agentHub(); $row = $hub->get($id);
        if ($row === null || !$this->free($row)) return false;
        $last = $hub->lastWord($id);
        if ($last && $last['delivered'] === null && $last['text'] === $words) return true; // said twice, it reads it once
        try { $hub->command($id, 'reply', $words, meta: ['plain' => true], seq: (int)$row['seq']); } // plain: it answers no question, so it teaches nothing
        catch (\InvalidArgumentException) { return false; }
        return true;
    }

    private function sum(array $sent, array $held): string
    {
        $say = [$sent ? $this->t('They go on alone, and keep their questions for the end: {list}.', ['list' => self::names($sent)]) : $this->t('Nothing was sent: no open agent can go on alone now.')];
        if ($held) $say[] = $this->t('Not sent, because your answer is needed first: {list}.', ['list' => self::names($held)]);
        return implode(' ', $say);
    }

    /** Two sessions of one project are said once, with how many. */
    private static function names(array $list): string
    {
        return implode(', ', array_map(fn($name, $n) => str_replace(['[', ']'], '', (string)$name) . ($n > 1 ? " ($n)" : ''), array_keys($by = array_count_values($list)), $by));
    }

    private function t(string $text, array $values = []): string { return I18n::t($this->app, $text, $values); }
}
