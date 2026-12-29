<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What an agent's session asks, as the person reads it everywhere (Talia, To handle, Projects, notifications; 1.308.0): in
 * everyday words, one question at a time, with choices and the recommended one first. The words come from the assistant's
 * reading of the turn (Pilot::decideBoard); the code refuses those only a developer would understand. Nothing plain to
 * show: it says so, and offers to have it asked again simply. An answer is sent once every question has one.
 */
final class PlainAsk
{
    /** Sent to an agent whose question is technical and can be undone: it allows nothing more. */
    public const SETTLE = 'Settle this yourself: keep what you did, or do what you recommend, write it down in one line, and go on with your work. This allows nothing that cannot be undone, and nothing you were told to leave to me: that, ask it. This is not the person\'s answer: ask for no merge on that point before they have answered.';
    public const AGAIN = 'I did not understand. Say it again for someone who has not seen the code. Write in full every question you still wait on, and for each: in everyday words, what it changes for me, then two or three choices, one per line, « A) … », « B) … », the one you recommend first. No name of a file, a setting, a branch, a function or a pull request. What is technical and can be undone, settle it yourself and write it down.';
    /** Sent once to an agent that asks to decide on something it neither wrote in its message nor sent (1.316.0): the person is not asked blind. */
    public const SHOW = 'What you ask me to decide on is not in front of me: I read your message and the files you send me, never your working folder. Put the file in ~/live/show, or write it whole in your message, in everyday words, then ask your question again. This approves nothing: it is not the person\'s answer.';
    private const MAX_POINTS = 20, MAX_POINT = 200;
    private const MAX_ASKS = 10, MAX_ASK = 300, MAX_SAY = 220, MAX_WORDS = 2000, MAX_SHOWS = 12, TAIL = 800;
    private const LETTERS = ['A', 'B', 'C', 'D'];
    /** What is asked to be looked at: only the person says that it suits them. */
    private const TO_LOOK_AT = '/\b(?:maquettes?|mock-?ups?|wireframes?|storyboards?|(?:valid|approuv|approv|relire|relis|review|look at|regard)\w*.{0,60}\b(?:design|écrans?|screens?|captures?|screenshots?|pages?|textes?|texts?|visuel|drafts?|brouillons?))/iu';
    /** What is left to the person, said without a question (1.321.0): « ce qui reste te revient », « il te reste à fusionner ». Nothing left is no such thing. */
    private const LEFT = "/\\b(?:ce qui reste (?:te|vous) revient|(?:te|vous) reviennent|(?:il )?(?:te|vous) reste(?:nt)? (?:à|\\w+ (?:gestes?|choses?))|(?:c'est )?à (?:toi|vous) d(?:e |')(?!abord)|il faut que (?:tu|vous)|(?:tu|vous) (?:dois|devez) |(?:is|are) (?:left )?(?:up to|yours to|for) you\\b|left (?:to|for) you\\b|you (?:still )?(?:need|have) to|only you can)/iu";
    /** What an answer to questions shown without the rest of the message says besides. */
    public const NARROW = 'This answers only what you asked here. It allows no deletion, sending, payment, merge or release you spoke of elsewhere, even if your question refers to it: ask me those again, in full.';
    /** Asked for by a touch, where a « yes » would reach further than the question shown. */
    public const IN_FULL = 'Ask me again in one question that says all that my answer decides: what is deleted, sent, paid, merged or put online, and what happens if I say no. Do none of it until I have answered.';
    /** The longest passage of the agent's own words shown above its question. */
    private const MAX_AROUND = 400;
    /** The same, for the person. */
    private const SAID_TOO = 'Its message also speaks of a deletion, a sending, a payment or a release: your answer does not allow it, see what there is to decide.';
    /** A question about what was sent with it. */
    private const OF_FILES = '/\b(?:maquettes?|captures?|écrans?|images?|visuels?|dessins?|mock-?ups?|screens?(?:hots?)?|pictures?|designs?)\b/iu';
    /** What comes before the question and cannot be shown there. */
    private const MORE = 'Its message says more, in technical words or at length: see what there is to decide.';
    /** What « yes » or « no » does not answer: which one, how, when, one or the other. */
    private const OPEN = '/\b(?:quel(?:le)?s?|(?:le|la|les|du|des|au|aux)quel(?:le)?s?|laquelle|combien|comment|pourquoi|quoi|which|what|how|why)\b|\b(?:ou|or|soit|either)\b|(?:^(?:et |mais |and |but )?|\b(?:à|de|pour|avec|chez|depuis|to|for|from|with) )(?:où|quand|qui|que|qu[\'’](?!il)|when|where|who|whose)\b|\b(?:où|quand|qui|when|where|who)\s*\?$/iu';
    /** Said out of politeness at the end of a report: nothing waits on it. */
    private const POLITE = '/\b(?:autre chose|autres? (?:questions?|demandes?|besoins?)|besoin d[\'’]autre|anything else|something else|other questions?|ça (?:va|marche) \?|d[\'’]accord \?$|ok \?$)/iu';
    private const CHANGED = 'It was changed or deleted since: look at it again.';
    private const SHOW_AGAIN = 'What you showed me was changed or deleted since: nothing of it is approved. Send it again, then ask me again.';
    private const MOVED = 'This session has moved on since: read what it asks now.';

    /** Written for a developer: code, names of files and settings, internal numbers, the words of git. */
    private const TECHNICAL = '/`|\b\w+_\w+\b|\b[a-z][\w-]*\.[a-z]\w*_\w+|\b[\w-]+\.(?:php|jsx?|tsx?|rs|py|json|ya?ml|toml|md|sh|sql|css|html?|kt|lock|conf|env)\b|(?<![\w-])--?[a-z][\w-]+=?|\b(?!i[A-Z])[a-z]+[A-Z]\w*'
        . '|#\d+|\b[A-Z]\d{2,}[a-z]?\b(?<!\bS\d\d)|(?<![\w\/])[~.]?\/\w+\/|\b(?:fleet|claude|feature|feat|fix|src|origin|refs)\/\w|\b(?=[0-9a-f]*\d)(?=[0-9a-f]*[a-f])[0-9a-f]{7,40}\b'
        . '|\b(?:pull requests?|merge requests?|PRs?|MR|CI|API|JSON|SQL|KDF|regex|commit\w*|merge[ds]?|rebas\w+|branch(?:es)?|branches?|hooks?|endpoints?|backend|frontend|middleware|callbacks?|refactor\w*|linter|parser|runtime|mutex|argon2\w*)\b/u';
    /** What a choice must not hide behind plain words. */
    private const GRAVE = [ // by family: what the agent writes => what the plain words must then say
        '/\b(?:delet|supprim|suppress|remov(?:e|ing) |effac|vid(?:e[rsz]?|ons|ant|age)\b (?:de |du |des |d[\'’])?(?:la|le|les|tout|toute|cette|cet?|ces|ta|ton|tes|vos|votre|notre)\b|(?:clear|empt(?:y|ies))(?:ing)? (?:the|all|your|this)\b|pour de bon|définitive?ment|irrévers|irrevers|for good\b|permanently|eras(?:e|ing)|wip(?:e|ing)\b|purg|drop(?:ping)?\b|truncat|destroy|détrui|overwrit|écras|rm -|reset --hard|réinitiali)/iu' => '/\b(?:supprim|suppress|vid(?:er?|ons|ant|age)\b|clear|empt(?:y|ies)|pour de bon|définitive?ment|irrévers|irrevers|for good\b|permanently|effac|détrui|retir|enlev|vide|écras|perd|disparai|remis? à zéro|réinitiali|delet|remov|eras|wip(?:e|ing)|destroy|overwrit|los[et])/iu',
        '/\b(?:payments?|pay(?:er|ing)?\b|paiement|virement|wire transfer|buy|achet|refund|rembours|factur|invoic)/iu' => '/\b(?:pay|paie|virement|transfer|buy|achet|achat|refund|rembours|factur|invoic|argent|money|prix|price|coût|cost)|[$€£]/iu',
        '/\b(?:deploy|déplo[iy]|production\b|prod\b|publish|publi(?:er|cation)|release\b|go live|(?:mettre|mise) en ligne)/iu' => '/\b(?:deploy|déplo[iy]|production|publi|release|live\b|en ligne|en service|online)/iu',
        '/\b(?:secrets?\b|passwords?|mots? de passe|tokens?\b|jetons?\b|credential|admin(?:istrat(?:or|eur))?\b|(?:open|ouvr)\w* .{0,20}\bports?\b|rotat(?:e|ing)\b)/iu' => '/\b(?:secret|password|mots? de passe|token|jeton|clés?\b|keys?\b|accès|access|droits?|admin|rights?|connexion|sign.?in|ports?\b)/iu',
        '/\b(?:merg(?:e|ing)|fusionn|force.?push|(?:rewrit|réécri)\w* .{0,20}histor|(?:push|pouss)\w* .{0,20}\b(?:main|master)\b)/iu' => '/\b(?:merg|fusion|intégr|version (?:principale|officielle)|main version|histori|history)/iu',
        '/\b(?:e-?mails?\b|courriels?|(?:mails?|newsletters?|sms|messages?)\b.{0,60}\b(?:clients?|customers?|abonnés?|subscribers?|prospects?|part(?:ir|ent|ira|iront)?\b|envo[iy]|send\b)|envo[iy]\w* .{0,40}\b(?:clients?|customers?|abonnés?|prospects?)\b)/iu' => '/\b(?:e-?mails?|courriels?|messages?|envo[iy]|send)/iu',
        '/\b(?:migrat|restor(?:e|ing) |restaur(?:er|ation))/iu' => '/\b(?:migr|déplac|transf|convert|restor|restaur|données|data|reveni)/iu',
        '/\b(?:contrats?|contracts?)\b/iu' => '/\b(?:contrat|contract)/iu',
    ];
    /** Keeping things as they are, and nothing else in the sentence; a word of deletion in it, and it is not that. */
    private const KEEPS = '/^(?:(?:oui|yes), (?=(?:les? |la )?(?:garder|conserver|keep)\b)(?:les? |la )?|non, )?(?:garder|laisser|conserver|ne (?:rien|pas)|keep|leave|do not|don\'t)\b(?!.*(?:,|;|\bet\b|\band\b|\bpuis\b|\bthen\b|\bmais\b|\bbut\b))/iu';

    public function __construct(private App $app) {}

    public static function technical(string $text): bool { return (bool)preg_match(self::TECHNICAL, $text); }

    /** It asks the person to look at a mockup, a screen or a text: never approved in their place, but by a rule they confirmed. */
    public static function toLookAt(array $s, string $before = ''): bool { return (bool)preg_match(self::TO_LOOK_AT, trim((string)($s['question'] ?? '')) . "\n" . self::asking((string)$s['last_message']) . "\n" . self::asking($before)); }

    /**
     * This turn waits for the person to look at something: its words say so, or it sent them a file since their last words. A
     * screenshot sent as a proof costs a question too many; a mockup approved without them costs more.
     */
    public function toSee(array $s): bool { return self::toLookAt($s, $this->before((string)$s['id'])) || $this->app->agentFiles()->toLookAt((string)$s['id']) !== []; }

    /** The same for an objective, where a file sent by a message that asks nothing and names no mockup is the proof of the work. */
    public function toSeeFirst(array $s): bool
    {
        $id = (string)$s['id']; $msg = (string)$s['last_message'];
        if (self::toLookAt($s, $this->lastWord($id) > $this->messageBefore($id)['id'] ? '' : $this->before($id))) return true; // what they answered since is no longer waited for
        return $this->app->agentFiles()->toLookAt($id) !== [] && ((string)($s['question'] ?? '') !== '' || self::asking($msg) !== '' || preg_match(self::TO_LOOK_AT, $msg));
    }

    /** Does this rule of the person speak of what is looked at? Any other one approves no mockup. */
    public static function ruleToLook(string $rule): bool { return (bool)preg_match(self::TO_LOOK_AT, $rule); }

    /** One of the things to look at is no longer what was sent: nothing can be approved, only seen again. */
    private function gone(array $asks): bool
    {
        foreach ($asks as $a) foreach ($a['shows'] ?? [] as $f) if ($this->app->agentFiles()->look($f) === null) return true;
        return false;
    }

    /** The part of a turn that asks: the question said apart with its options, else the end of the message. */
    public static function asked(array $s, string $before = ''): string
    {
        $msg = (string)$s['last_message']; $q = trim((string)($s['question'] ?? ''));
        return ($q === '' ? mb_substr($msg, -self::TAIL) : $q . "\n" . implode("\n", TaliaQuestions::options($msg))) . "\n" . self::asking($msg) . "\n" . self::asking($before);
    }

    /**
     * Every paragraph of a message that asks, offers a choice, recommends or announces what comes next (« I will … unless you
     * object »): a turn may ask more than its last question. One paragraph too many only asks the person once more.
     */
    public static function asking(string $msg): string
    {
        return implode("\n\n", preg_grep('/\?|^[\s>*_-]*\**\(?[A-D]\)?\**\s*[).:—–-]|\b(?:recomm[ae]nd|conseill|préconis|advis|sugg|propos|shall i\b|should i\b|dois-je|faut-il)|^\s*QUESTION\b'
            . '|\b(?:i will|i[\'’]ll|i am going|going to|about to|unless|otherwise|next steps?|plan(?:s|ned)?\b|then\b|je\b|j[\'’]|sauf\b|sans (?:réponse|avis|retour)|prochaines? étapes?|ensuite|puis\b)/imu', preg_split('/\R\s*\R/u', $msg) ?: [$msg]) ?: []);
    }

    /** The agent's message before its last one, when it asked something there: « both points », « your answers » mean those. */
    public function before(string $session): string
    {
        $t = trim($this->messageBefore($session)['text']);
        return self::asking($t) === '' ? '' : $t;
    }

    /** @return array{id:int, text:string} */
    private function messageBefore(string $session): array
    {
        $e = $this->app->store->q("SELECT id, text FROM agent_events WHERE session = ? AND kind = 'message' ORDER BY id DESC LIMIT 1 OFFSET 1", [$session])->fetch();
        return ['id' => (int)($e['id'] ?? 0), 'text' => (string)($e['text'] ?? '')];
    }

    /**
     * The event of the person's last words to this session, 0 when there is none. The sentences a button sends for them, « say it
     * simply », « show it again », « go on alone », answer nothing: what waited for the person still does. « queued » is when they wrote; « delivered »,
     * when the session read it, may come after a file they had not seen (1.313.0).
     */
    public function lastWord(string $session): int
    {
        $own = array_merge(...array_map(fn($l) => [I18n::tl($l, self::AGAIN), I18n::tl($l, self::SHOW_AGAIN), I18n::tl($l, self::IN_FULL)], I18n::LANGS));
        return (int)$this->app->store->q("SELECT MAX(id) FROM agent_events WHERE session = ? AND who = 'you' AND kind IN ('started', 'prompt', 'queued') AND text NOT IN (" . implode(',', array_fill(0, count($own), '?')) . ')'
            . str_repeat(' AND instr(text, ?) = 0', count($tails = AllAlone::tails())), [$session, ...$own, ...$tails])->fetchColumn();
    }

    /** What « do what you recommend » would decide: all it asks, without the options it does not recommend. */
    public static function recommends(array $s, string $before = ''): string
    {
        $msg = (string)$s['last_message']; $all = TaliaQuestions::options($msg); $best = TaliaQuestions::recommended($msg, $all); $asked = self::asked($s, $before);
        if ($best !== null) foreach (array_diff_key($all, [$best => '']) as $k => $o) // the option itself, never the same words in the question
            $asked = (string)preg_replace('/(?:\(?\b' . $k . '\)?\**\s*[).:—–-]\s*\**\s*|^)' . preg_quote($o, '/') . '/mu', '', $asked);
        return $asked;
    }

    /** May this choice be marked as advised: never when it does what the person always decides, by its words, its question's or a point of its list; nor on a list the card could not show. */
    private static function advisable(string $say, array $ask): bool { return empty($ask['unlisted']) && empty($ask['bare']) && (!Pilot::sensitive(implode("\n", [$say, $ask['ask'], ...$ask['points'] ?? []])) || (preg_match(self::KEEPS, $say) && !preg_match(array_key_first(self::GRAVE), $say))); }

    /**
     * The model's `asks`, kept whole or not at all: a question dropped would be answered without being seen.
     * @return list<array{ask: string, options: list<array{say: string, of: string, best?: bool}>, many?: bool, shows?: list<array>, points?: list<string>, unlisted?: bool}>
     * @param array<string, array> $files what the session sent for the person to look at (AgentFiles::toLookAt)
     */
    public static function read(mixed $list, array $s, string $before = '', array $files = []): array
    {
        if (!is_array($list) || !$list || count($list) > self::MAX_ASKS) return [];
        $own = TaliaQuestions::options((string)$s['last_message']); $out = []; $words = $listed = '';
        foreach (array_values($list) as $x) {
            $ask = is_array($x) ? trim((string)($x['ask'] ?? '')) : '';
            $options = [];
            foreach (is_array($x['options'] ?? null) ? array_values($x['options']) : [] as $o) {
                $say = is_array($o) ? trim((string)($o['say'] ?? '')) : ''; $of = is_array($o) ? strtoupper(trim((string)($o['of'] ?? ''))) : '';
                if ($say === '' || mb_strlen($say) > self::MAX_SAY || self::hides($own[$of] ?? '', $say)) return [];
                $options[] = ['say' => $say, 'of' => count($list) === 1 && isset($own[$of]) ? $of : ''] + (($o['best'] ?? false) === true ? ['best' => true] : []); // the letters of several questions repeat
            }
            if ($ask === '' || mb_strlen($ask) > self::MAX_ASK || count($options) === 1 || count($options) > count(self::LETTERS)) return [];
            $shows = array_values(array_intersect_key($files, array_flip(array_filter(is_array($x['shows'] ?? null) ? $x['shows'] : [], is_string(...)))));
            if ($shows) $options = []; // each one has its own answer
            $points = self::points($x['points'] ?? null); $unlisted = !$points && !empty($x['points']);
            $listed .= "\n" . implode("\n", array_filter(is_array($x['points'] ?? null) ? $x['points'] : [], is_string(...))); // even a list not shown says what the agent wants to do
            $out[] = ['ask' => $ask, 'options' => $options] + ($shows ? ['shows' => $shows] : []) + (($x['many'] ?? false) === true && $options ? ['many' => true] : []) + ($points ? ['points' => $points] : []) + ($unlisted ? ['unlisted' => true] : []);
            $words .= "\n$ask\n" . implode("\n", array_column($options, 'say')); // never the points: they are not read aloud, so what cannot be undone is named in the question
        }
        return array_sum(array_map(fn($a) => count($a['shows'] ?? []), $out)) > self::MAX_SHOWS || self::technical($words) || self::hides(self::asked($s, $before) . $listed, $words) ? [] : $out;
    }

    /** The list a question is about, point by point: whole or not at all, since a part of it would pass for all of it. @return list<string> */
    private static function points(mixed $list): array
    {
        if (!is_array($list) || !$list || count($list) > self::MAX_POINTS) return [];
        $points = array_map(fn($p) => is_string($p) ? trim($p) : '', array_values($list));
        foreach ($points as $p) if ($p === '' || mb_strlen($p) > self::MAX_POINT || self::technical($p)) return [];
        return $points;
    }

    /** The agent speaks of something the person always decides, and the plain words do not speak of that same thing. */
    private static function hides(string $agent, string $plain): bool
    {
        foreach (self::GRAVE as $said => $plainly) if (preg_match($said, $agent) && !preg_match($plainly, $plain)) return true;
        return false;
    }

    /**
     * What this waiting session asks now. own: these are the agent's words, plain enough to be shown as they are. points: the list it is
     * about; see: its message says more than the card, and material() gives it; context: where the work stands and why it asks; unlisted: it is about a list the card could not show (1.316.0).
     * @return array{ask: string, options: array<string,string>, recommended: ?string, step: int, of: int, own: bool, form: ?list<array>, points: list<string>, see: bool, context: string, unlisted: bool}
     */
    public function card(array $s): array
    {
        $c = $this->worded($s);
        return $c + ['points' => [], 'context' => '', 'unlisted' => false, 'see' => !str_contains($c['ask'], trim((string)$s['last_message'])) && $this->asks($s)];
    }

    /** What there is to decide, as the agent wrote and sent it, for the button of the card; null when this session waits for nothing. @return ?array{text: string, before: string, files: list<array>} */
    public function material(string $session): ?array
    {
        $s = $this->app->agentHub()->get($session); if ($s === null || $s['state'] !== 'waiting') return null;
        $files = $this->app->agentFiles();
        return ['text' => (string)$s['last_message'], 'before' => $this->lastWord($session) > $this->messageBefore($session)['id'] ? '' : $this->before($session), 'files' => array_values(array_filter(array_map($files->look(...), $files->toLookAt($session))))];
    }

    /**
     * The questions the agent ends on, word for word, each with « yes » and « no » when that answers it, else with room for one's own words
     * (1.326.0). For a turn no model read, or whose reading left them out: a question written in the text is still answered on a form. Technical
     * words are refused as in a model's; nothing in it is recommended (`bare`), since nobody recommended anything.
     * @return list<array> as read() gives them
     */
    public function closing(array $s): array
    {
        $msg = (string)$s['last_message']; if (TaliaQuestions::options($msg)) return []; // its own choices are shown as they are
        $msg = trim((string)preg_replace('/^```.*?^```\s*$|^[ \t]*>[^\n]*$/msu', '', $msg)); // code, and what it quotes: not its own words
        $end = trim((string)($s['question'] ?? '')); $cut = false;
        if ($end === '') {
            $cut = mb_strlen($msg) > self::TAIL; $end = mb_substr($msg, -self::TAIL);
            $last = preg_split('/\R\s*\R/u', $end) ?: []; if (!str_contains(implode("\n", array_slice($last, -2)), '?')) return []; // asked further up, then answered by what follows
        }
        $said = preg_split('/(?<=[.!?…])\s+|\R+/u', $end) ?: []; if ($cut) array_shift($said);
        $ask = fn(string $x) => trim((string)preg_replace('/^[\s>#*_-]*(?:\d{1,2}[.)]\s+)?|\*\*|__/u', '', $x));
        $said = array_values(array_unique(array_filter(array_map($ask, $said), fn($x) => str_ends_with($x, '?') && mb_strlen($x) > 3 && !preg_match(self::POLITE, $x))));
        $files = $this->app->agentFiles()->toLookAt((string)$s['id']);
        $list = array_map(fn($x) => ['ask' => $x, 'shows' => $files && preg_match(self::OF_FILES, $x) ? array_keys($files) : []], $said);
        $asks = self::read($list, ['last_message' => implode("\n", $said), 'question' => ''] + $s, '', $files); if (!$asks) return [];
        // these are its own words, but what it says of a deletion or a merge may stand elsewhere: no « yes » is offered then, and the answer says that it covers these questions only
        $asks = $this->further($s, implode("\n", $said)) ? array_map(fn($a) => $a + ['narrow' => true, 'bare' => true], $asks) : $this->yesNo($asks, $s);
        $asks[0] += ['around' => self::around($msg, $said)];
        return $asks;
    }

    /** What this turn, whole, or the one before speaks of deleting, paying, merging… and these words shown to the person do not. */
    private function further(array $s, string $shown): bool { return self::hides($s['question'] . "\n" . $s['last_message'] . "\n" . $this->before((string)$s['id']), $shown); }

    /** The paragraph of the first question and the one before it, word for word, without the questions: « does that suit you? » means them. '' when there is none; MORE when they cannot be shown there. */
    private static function around(string $msg, array $said): string
    {
        $parts = array_values(array_filter(array_map(trim(...), preg_split('/\R\s*\R/u', $msg) ?: []), fn($x) => $x !== '')); $at = count($parts) - 1;
        foreach ($parts as $i => $x) if (str_contains($x, $said[0])) $at = $i;
        $text = trim((string)preg_replace('/\*\*|__|^[ \t]*(?:QUESTION:|\d{1,2}[.)])?[ \t]*$|[ \t]+$/mu', '', str_replace($said, '', implode("\n", array_slice($parts, max(0, $at - 1), $at > 0 ? 2 : 1)))));
        return self::technical($text) || mb_strlen($text) > self::MAX_AROUND ? self::MORE : trim((string)preg_replace('/\R{2,}/u', "\n", $text));
    }

    /**
     * Does the screen show all that a plain « yes » would decide? Not a question in technical words, a list it could not show, several
     * questions, nor one beside which the message speaks of something the person always decides; a turn nobody read yet, only when nothing in it is.
     */
    public function whole(array $s): bool
    {
        $p = $this->app->pilot()->boardSuggestion((string)$s['id'], (int)$s['seq']); $c = $this->card($s); $asks = $p['asks'] ?? [];
        if ($s['state'] !== 'waiting' || $c['of'] > 1 || $c['unlisted'] || $this->gone($asks) || $this->narrow($s) || !empty($p['rest'])) return false;
        if (!$asks && (!$c['own'] || Pilot::sensitive($s['question'] . "\n" . $s['last_message']))) return false;
        return !$this->further($s, implode("\n", [$c['ask'], ...$c['options'], ...$c['points']]));
    }

    /** Its question is shown, and its message speaks elsewhere of what the person always decides. */
    public function narrow(array $s): bool { return !empty($this->app->pilot()->boardSuggestion((string)$s['id'], (int)$s['seq'])['asks'][0]['narrow']); }

    /** « Yes » and « no » under each question they answer that came without a choice; none where they would reach further than what is asked. */
    public function yesNo(array $asks, array $s): array
    {
        if ($this->further($s, implode("\n", array_merge(...array_map(fn($a) => [$a['ask'], ...array_column($a['options'], 'say'), ...$a['points'] ?? []], $asks))))) return $asks;
        $o = fn(string $x) => ['say' => I18n::t($this->app, $x), 'of' => ''];
        return array_map(fn($a) => $a['options'] || !empty($a['shows']) || preg_match(self::OPEN, $a['ask']) ? $a : ['options' => [$o('Yes'), $o('No')], 'bare' => true] + $a, $asks);
    }

    /** Where the work stands, in the assistant's words; nothing when only a developer would read it. */
    private function context(array $p): string { $x = trim((string)($p['summary'] ?? '')); return self::technical($x) ? '' : $x; }

    /** The summary, then the agent's own words around its question, then what an answer does not allow. */
    private function above(array $p, array $ask): string
    {
        $sum = $this->context($p); $around = (string)($ask['around'] ?? ''); $said = $around === self::MORE ? I18n::t($this->app, $around) : ($around !== $sum && $around !== '' ? "« $around »" : '');
        return implode("\n", array_filter([$sum, empty($ask['narrow']) || $around !== self::MORE ? $said : '', empty($ask['narrow']) ? '' : I18n::t($this->app, self::SAID_TOO)], fn($x) => $x !== ''));
    }

    /** One question beside which something graver is said: no « yes » by a touch, but the person's words, or the whole of it asked again. */
    private static function inFull(array $asks): bool { return count($asks) === 1 && !empty($asks[0]['narrow']) && empty($asks[0]['shows']); }

    /** card(), without what goes with every one of them. */
    private function worded(array $s): array
    {
        $p = $this->app->pilot()->boardSuggestion((string)$s['id'], (int)$s['seq']);
        if ($asks = $p['asks'] ?? []) {
            if ($this->gone($asks)) return ['ask' => I18n::t($this->app, 'What it showed you was changed or deleted since.'), 'options' => ['B' => I18n::t($this->app, 'Ask to see it again')], 'recommended' => 'B', 'step' => 1, 'of' => 1, 'own' => false, 'form' => null];
            $i = min(count($p['said'] ?? []), count($asks) - 1); $n = count($asks); $options = [];
            foreach ($asks[$i]['options'] as $k => $o) $options[self::key($i, $k, $n)] = $o['say'];
            $full = $n === 1 && self::inFull($asks); if ($full) $options = ['B' => I18n::t($this->app, 'Ask for it again, in full')];
            $rest = $i === 0 && !empty($p['rest']) ? ' ' . I18n::t($this->app, '(It settles the technical points itself.)') : ''; // what goes with the answer is said before it
            return ['ask' => $asks[$i]['ask'] . $rest, 'options' => $options, 'recommended' => $options && !$full && self::advisable(reset($options), $asks[$i]) ? (string)array_key_first($options) : null, 'step' => $i + 1, 'of' => $n, 'own' => false, 'form' => $this->form(array_slice($asks, $i), $rest), 'points' => $asks[$i]['points'] ?? [], 'context' => $i === 0 ? $this->above($p, $asks[0]) : '', 'unlisted' => !empty($asks[$i]['unlisted'])];
        }
        $msg = (string)$s['last_message']; $options = TaliaQuestions::options($msg);
        $summary = $this->context($p ?? []);
        $asks = $this->asks($s);
        $ask = $asks || $summary === '' ? TaliaQuestions::question(($s['question'] ?? '') !== '' ? "QUESTION: {$s['question']}" : $msg) : ''; // the summary says what was done, never in place of what is asked
        $apart = $ask !== '' && $summary !== '' && !str_contains($summary, $ask) ? $summary : ''; // 1.326.0: where it stands goes above what is asked, never in one block with it
        if ($apart === '' && $summary !== '') $ask = $summary;
        $many = preg_match_all('/^[\s>*_-]*\**\(?A\)?\**\s*[).:]/mu', $msg) > 1; // several lists of choices: their letters repeat
        if (!$many && !self::technical($ask . "\n" . implode("\n", $options)))
            return ['context' => $apart, 'ask' => $ask, 'options' => $options, 'recommended' => TaliaQuestions::recommended($msg, $options), 'step' => 1, 'of' => 1, 'own' => !self::technical(mb_substr($msg, -300)), 'form' => null];
        return $this->unclear($s, $asks) + ['step' => 1, 'of' => 1, 'own' => false, 'form' => null];
    }

    /**
     * Does this session wait for a decision? A finished turn that only reports is to read, never a question: said by the session
     * itself, else by the assistant's reading, else by the look of its message.
     */
    public function asks(array $s): bool
    {
        if ($s['state'] === 'permission' || (string)($s['question'] ?? '') !== '') return true;
        if ($s['state'] !== 'waiting') return false;
        $p = $this->app->pilot()->boardSuggestion((string)$s['id'], (int)$s['seq']);
        if ($p) return $p['kind'] === 'answer' || !empty($p['asks']);
        return $this->app->pilot()->boardDecided((string)$s['id'], (int)$s['seq']) !== 'none' && self::looksAsked($s);
    }

    /** Does it ask something that card() can say in everyday words? */
    public function plain(array $s): bool { return !empty($this->app->pilot()->boardSuggestion((string)$s['id'], (int)$s['seq'])['asks']) || ($this->asks($s) && $this->worded($s)['own']); }

    private static function looksAsked(array $s): bool
    {
        $msg = (string)$s['last_message']; $tail = mb_substr($msg, -self::TAIL);
        return str_contains($tail, '?') || TaliaQuestions::options($msg) !== [] || preg_match(self::LEFT, str_replace('’', "'", $tail));
    }

    /** Nothing plain to show. « As it recommends » only where that decides nothing the person keeps. */
    private function unclear(array $s, bool $asks): array
    {
        $t = fn(string $x) => I18n::t($this->app, $x);
        if (!$asks) return ['ask' => $t('It has finished what it was doing, and tells it in technical words.'), 'options' => ['B' => $t('Ask it to say it simply')], 'recommended' => null];
        $before = $this->before((string)$s['id']);
        if ($this->toSee($s)) return ['ask' => $t('It asks you to approve something it made, in technical words.'), 'options' => ['B' => $t('Ask it to say it simply')], 'recommended' => 'B'];
        if (Pilot::sensitive(self::recommends($s, $before))) return ['ask' => $t('It asks you something in technical words, which may touch what you always decide.'), 'options' => ['B' => $t('Ask it to say it simply')], 'recommended' => 'B'];
        return ['ask' => $t('It asks for your opinion on a technical point.'), 'options' => ['A' => $t('Let it do what it recommends'), 'B' => $t('Ask it to say it simply')], 'recommended' => 'A'];
    }

    /** « A » for a single question, « 2A » for the second of several: a card left on a screen never answers the next one. */
    private static function key(int $step, int $option, int $of): string { return ($of > 1 ? (string)($step + 1) : '') . self::LETTERS[$option]; }

    /**
     * The person's answer to what card() shows: a key, « A, but … », or their own words. With several questions it is kept
     * until the last one, then all go together. @return array what AgentHub::command returns, and next: whether a question is left
     */
    public function answer(string $session, string $text, ?int $seq = null): array
    {
        $hub = $this->app->agentHub(); $s = $hub->get($session); $text = trim($text);
        if ($s === null || $s['state'] !== 'waiting' || $text === '' || ($seq !== null && $seq !== (int)$s['seq'])) return $hub->command($session, 'reply', $text, seq: $seq) + ['next' => false];
        $key = preg_match('/^(\d{0,2})([A-D])(?:\s*,\s*((?:mais|but)\b.+))?$/su', $text, $m) ? $m : null;
        $p = $this->app->pilot()->boardSuggestion($session, (int)$s['seq']); $asks = $p['asks'] ?? [];
        if (!$asks) {
            $c = $key ? $this->card($s) : null;
            $again = $c && !$c['own'] && !isset($key[3]) && isset($c['options'][$key[2]]) && $c['options'] !== TaliaQuestions::options((string)$s['last_message']);
            // these words answer no question: they teach nothing
            return $hub->command($session, 'reply', $again ? I18n::t($this->app, $key[2] === 'A' ? self::SETTLE : self::AGAIN) : $text, meta: $again ? ['plain' => true] : [], seq: (int)$s['seq']) + ['next' => false];
        }
        if ($this->gone($asks)) {
            if ($text !== 'B') throw new \InvalidArgumentException(self::CHANGED);
            return $hub->command($session, 'reply', I18n::t($this->app, self::SHOW_AGAIN), meta: ['plain' => true], seq: (int)$s['seq']) + ['next' => false];
        }
        if (self::inFull($asks) && $text === 'B') return $hub->command($session, 'reply', I18n::t($this->app, self::IN_FULL), meta: ['plain' => true], seq: (int)$s['seq']) + ['next' => false];
        $n = count($asks); $i = count($p['said'] ?? []);
        if ($key && $key[1] !== '' && (int)$key[1] !== $i + 1) throw new \InvalidArgumentException(self::MOVED);
        if ($n > 1 && $i === 0 && preg_match('/^\s*1\s*[).:-].*\s2\s*[).:-]/s', $text)) return $hub->command($session, 'reply', $text, seq: (int)$s['seq']) + ['next' => false]; // all answered at once
        $k = $key ? array_search($key[2], self::LETTERS, true) : false;
        $said = $k === false || !isset($asks[$i]['options'][$k]) ? ['text' => $text, 'best' => null] : $this->words($asks[$i], [$k], $key[3] ?? '');
        $all = $this->app->pilot()->said($session, (int)$s['seq'], $i, $said) ?? throw new \InvalidArgumentException(self::MOVED);
        if (count($all) < $n) { $hub->touch(); return $hub->thread($session, 1) + ['listening' => true, 'next' => true]; }
        return $this->send($s, $p, $all);
    }

    /**
     * Every question left, at once, for a screen that has room (1.310.0): null when there is a single one, answered by a touch. What is
     * recommended is ticked beforehand, except where the words say that it touches what the person always decides.
     * @return ?list<array{ask: string, many: bool, options: array<string,string>, recommended: list<string>, points: list<string>, shows: list<array{file:int,name:string,look:string,text:string,v:string}>}>
     */
    private function form(array $asks, string $rest): ?array
    {
        if (count($asks) < 2 && empty($asks[0]['many']) && empty($asks[0]['shows'])) return null;
        $files = $this->app->agentFiles();
        return array_map(fn($a, $i) => ['ask' => $a['ask'] . ($i ? '' : $rest), 'many' => !empty($a['many']), 'options' => array_combine(array_slice(self::LETTERS, 0, count($a['options'])), array_column($a['options'], 'say')),
            'recommended' => array_values(array_map(fn($k) => self::LETTERS[$k], array_filter(self::best($a), fn($k) => self::advisable($a['options'][$k]['say'], $a)))),
            'points' => $a['points'] ?? [], 'shows' => array_values(array_filter(array_map($files->look(...), $a['shows'] ?? [])))], $asks, array_keys($asks));
    }

    /** What is recommended of one question: its first choice, or the boxes to tick. @return int[] */
    private static function best(array $ask): array { return empty($ask['many']) ? ($ask['options'] ? [0] : []) : array_keys(array_filter($ask['options'], fn($o) => !empty($o['best']))); }

    /** The form filled in: one answer per question left, its choices (letters), some words, or both. All go to the agent in one message. */
    public function fill(string $session, int $seq, array $answers): array
    {
        $s = $this->app->agentHub()->get($session); $answers = array_values($answers);
        $p = $s !== null && $s['state'] === 'waiting' && (int)$s['seq'] === $seq ? $this->app->pilot()->boardSuggestion($session, $seq) : null;
        $all = $p['said'] ?? []; $had = count($all);
        if (!$p || !$answers || count($asks = array_slice($p['asks'] ?? [], $had)) !== count($answers)) throw new \InvalidArgumentException(self::MOVED);
        foreach ($asks as $i => $ask) {
            $a = is_array($answers[$i]) ? $answers[$i] : [];
            if (!empty($ask['shows'])) { $all[] = ['text' => $this->marks($ask['shows'], is_array($a['marks'] ?? null) ? array_values($a['marks']) : []), 'best' => null]; continue; }
            $text = mb_substr(trim((string)(is_string($a['text'] ?? '') ? $a['text'] ?? '' : '')), 0, self::MAX_WORDS);
            $keys = array_values(array_unique(array_map(fn($k) => is_string($k) ? array_search($k, self::LETTERS, true) : false, is_array($a['keys'] ?? null) ? $a['keys'] : []), SORT_REGULAR));
            foreach ($keys as $k) if ($k === false || !isset($ask['options'][$k])) throw new \InvalidArgumentException('This is not one of the choices.');
            if (count($keys) > 1 && empty($ask['many'])) throw new \InvalidArgumentException('One choice only for this question.');
            if (!$keys && $text === '' && empty($ask['many'])) throw new \InvalidArgumentException('An answer is missing.');
            sort($keys); $all[] = $this->words($ask, $keys, $text);
        }
        if (!$this->app->pilot()->saidAll($session, $seq, $all, $had)) throw new \InvalidArgumentException(self::MOVED);
        return $this->send($s, $p, $all);
    }

    /** What the person says of each thing looked at: it suits them, or what to change. */
    private function marks(array $shows, array $marks): string
    {
        $out = [];
        foreach ($shows as $i => $f) {
            $ok = $marks[$i]['ok'] ?? null; $text = is_string($marks[$i]['text'] ?? null) ? mb_substr(trim($marks[$i]['text']), 0, self::MAX_WORDS) : '';
            if (!is_bool($ok)) throw new \InvalidArgumentException('An answer is missing.');
            if (!$ok && $text === '') throw new \InvalidArgumentException('Say what to change.');
            if ($this->app->agentFiles()->look($f) === null) throw new \InvalidArgumentException(self::CHANGED);
            $out[] = '« ' . AgentFiles::quoted($f['name']) . ' » : ' . I18n::t($this->app, $ok ? 'it suits me' : 'to change') . ($text === '' ? '' : ($ok ? ', ' : ' : ') . $text);
        }
        return implode("\n   ", $out);
    }

    /** One answer, in the words the person read. best: whether it is what was recommended (null: their own words alone). @param int[] $keys */
    private function words(array $ask, array $keys, string $more): array
    {
        $said = array_map(fn($k) => $ask['options'][$k]['say'] . ($ask['options'][$k]['of'] !== '' ? ' (' . I18n::t($this->app, 'your option {letter}', ['letter' => $ask['options'][$k]['of']]) . ')' : ''), $keys);
        if (!$said && $more === '') $said = [I18n::t($this->app, 'None of them')];
        return ['text' => implode(' ; ', $said) . ($more === '' ? '' : ($said ? ', ' : '') . $more), 'best' => !empty($ask['bare']) || (!$keys && $more !== '') ? null : $more === '' && $keys === self::best($ask)];
    }

    private function send(array $s, array $p, array $all): array
    {
        $reply = count($all) === 1 ? $all[0]['text'] : implode("\n", array_map(fn($a, $x, $j) => ($j + 1) . ". {$a['ask']}\n→ {$x['text']}", $p['asks'], $all, array_keys($all)));
        return $this->app->agentHub()->command((string)$s['id'], 'reply', $reply . (!empty($p['rest']) ? "\n\n" . I18n::t($this->app, 'For the other points, the technical ones:') . ' ' . I18n::t($this->app, self::SETTLE) : '') . (!empty($p['asks'][0]['narrow']) ? "\n\n" . I18n::t($this->app, self::NARROW) : ''), meta: !empty($p['asks'][0]['bare']) ? ['plain' => true] : [], seq: (int)$s['seq']) + ['next' => false];
    }

    /** Which question it waits on: it changes with each answer, as with each turn. */
    public function turn(array $s): string { $c = $s['state'] === 'waiting' ? $this->card($s) : ['of' => 1]; return $s['seq'] . ($c['of'] > 1 ? ".{$c['step']}" : ''); }

    /** Some of its questions have their answer, and one is left. */
    public function started(array $s): bool
    {
        $p = $this->app->pilot()->boardSuggestion((string)$s['id'], (int)$s['seq']); $n = count($p['said'] ?? []);
        return $n > 0 && $n < count($p['asks'] ?? []);
    }

    /** One line for a notification: the question, and what is recommended. */
    public function line(array $s): string
    {
        $c = $this->card($s);
        return ($c['context'] !== '' ? $c['context'] . "\n" : '') . $c['ask'] . ($c['of'] > 1 ? ' ' . I18n::t($this->app, '(question {n} of {of})', ['n' => $c['step'], 'of' => $c['of']]) : '')
            . ($c['recommended'] !== null ? "\n" . I18n::t($this->app, 'Recommended:') . ' ' . $c['options'][$c['recommended']] : '');
    }
}
