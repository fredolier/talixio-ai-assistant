<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Steering the agents by a sentence, typed or said aloud, without a model (1.301.0): « where are we? » says what each one
 * asks, what is stuck, what moves; « answer billing: A » goes to that session at once, as when it is typed on its card. The
 * person names the agent and says the words: that is their go-ahead. What is not understood is null, and goes to the model.
 *
 * A permission is never given here, whatever is said: it is decided on its buttons.
 */
final class MissionTalk
{
    /** Said aloud, more than this is not remembered; the screen has the rest. */
    private const HEARD = 3;
    /** Lines under each heading, on the screen. */
    private const LINES = 8;
    /** The words a name may have, in « answer <name>: … ». */
    private const NAME_WORDS = 10;
    private const QUOTE = 220;
    private const OPTION = 90;
    /** Up to this many words, an answer may be one of the options said by its words; a longer one is sent as it is. */
    private const OPTION_WORDS = 5;
    /** What an agent wrote is in the message: it is not the assistant's word, for the model that reads the conversation next. */
    private const QUOTED = ['trust' => ['untrusted' => true]];

    /** Several agents, whatever they are called. */
    private const THEM = "(?:(?:tous |toutes )?(?:les|mes|nos) |all (?:the |my )?|the |my )?(?:différentes? |différents? |autres )?(?:agents?|sessions?|projets?|missions?|équipes?|projects?|teams?)(?: en cours| ouvertes?| de code)?";
    /** Words that can only mean the agents, even when none is at work. */
    private const AGENTS = '/\b(?:agents?|sessions?|missions?|équipes?|teams?)\b/iu';
    private const KIND = "(?:(?:l'agent|la session|le projet|la mission|the agent|the session|the project|agent|session|projet|project)\\s+(?:de\\s+|du\\s+|d'|sur\\s+|on\\s+|of\\s+)?)?";

    public function __construct(private App $app, private int $space) {}

    // ---------- what was asked ----------

    /** « où en est-on ? », « fais-moi le point », « que font mes agents ? ». $bare: whether it may be asked without naming the agents. */
    public static function asksAll(string $text, bool $bare): bool
    {
        $t = mb_strtolower(CodeSessionAsk::plain($text)); $aside = '/^' . CodeSessionAsk::ASIDE;
        if (preg_match("$aside(?:où en (?:sont|est)|ou en (?:sont|est)|que font|qu'est-ce que font|how are|where (?:are|do)|what are) " . self::THEM . "(?: doing| stand| up to)?$/iu", $t)) return true;
        $where = "(?:où (?:on )?en (?:est[- ]on|est|sommes[- ]nous|suis[- ]je)|ou en est[- ]on|on en est où|on en est ou|where (?:are we|do we stand|does everything stand)|what's going on)";
        $sum = '(?:(?:fais|fait|donne)(?:[- ](?:moi|nous))? (?:le|un) (?:petit )?(?:point|résumé|topo)|résume(?:[- ]moi)?|sum up|give me (?:a|the) (?:summary|update))';
        if (preg_match("$aside(?:$where|$sum)(?: (?:avec|dans|sur|de|des|du|with|on|of))? (?:ce qui se passe (?:dans|avec|sur) )?" . self::THEM . '$/iu', $t)) return true;
        return $bare && (bool)preg_match("$aside(?:$where|$sum)$/iu", $t);
    }

    /** « où en est la facturation ? » → « la facturation »: null for anything else. */
    private static function asksOne(string $text): ?string
    {
        return preg_match('/^' . CodeSessionAsk::ASIDE . "(?:(?:où|ou) en est|que fait|qu'est-ce que fait|where is|how is|what is)\\s+(.+?)(?: doing| going| up to)?$/iu", CodeSessionAsk::plain($text), $m) ? $m[1] : null;
    }

    /** « réponds à la facturation : A » → « la facturation : A »: null for anything else. */
    private static function tells(string $text): ?string
    {
        $verb = '(?:(?:réponds|répond|repond|réponse|dis|demande|transmets)(?:\s+(?:à|a|au|aux|pour))|(?:answer|reply to|tell|ask))';
        return preg_match('/^' . CodeSessionAsk::ASIDE . CodeSessionAsk::POLITE . $verb . '\s+(.+)$/isu', trim(str_replace('’', "'", $text)), $m) ? $m[1] : null;
    }

    /** « fais avancer Anki toute seule jusqu'à l'étape 5 » → [« Anki », « l'étape 5 »], the stop empty when none is said (1.305.0). @return array{string, string}|null */
    private static function letsAlone(string $text): ?array
    {
        $verb = '(?:(?:fais|laisse)(?:[- ]moi)? (?:avancer|continuer|travailler)|let)'; $alone = '(?:tou(?:t|te|s|tes) seule?s?|seule?s?|en autonomie|de façon autonome|(?:go on|work|carry on|continue) (?:alone|by itself|on its own))';
        return preg_match('/^' . CodeSessionAsk::ASIDE . CodeSessionAsk::POLITE . "$verb\\s+(.+?)\\s+$alone(?:\\s+(?:jusqu'(?:à|a|au|aux)|until)\\s*(.+))?$/iu", CodeSessionAsk::plain($text), $m) ? [$m[1], trim($m[2] ?? '')] : null;
    }

    /** « est-ce que Anki a bien reçu mon message ? » → « Anki »: null for anything else. */
    private static function asksGot(string $text): ?string
    {
        $t = CodeSessionAsk::plain($text); $mine = '(?:mon (?:dernier )?message|ma (?:dernière )?réponse|my (?:last )?(?:message|answer|reply))'; $aside = '/^' . CodeSessionAsk::ASIDE;
        foreach (["(?:est-ce que\\s+)?(.+?)\\s+(?:a|ont)(?:-t-(?:il|elle|on|ils|elles))?\\s+(?:bien\\s+|déjà\\s+)?(?:reçu|recu|eu|lu|vu)\\s+$mine", "(?:as-tu|tu as|est-ce que tu as)\\s+(?:bien\\s+)?(?:transmis|envoyé|passé|donné)\\s+$mine\\s+(?:à|a|au|aux)\\s+(.+)",
            "(?:did|has)\\s+(.+?)\\s+(?:get|got|received?|read|seen?)\\s+$mine"] as $form)
            if (preg_match("$aside$form$/iu", $t, $m)) return $m[1];
        return null;
    }

    // ---------- where everything stands ----------

    /** @return array{say:string, meta:array}|null */
    public function where(string $text, bool $spoken, string $channel): ?array
    {
        $rooms = $this->app->spaces()->rooms(); $here = $this->app->spaces()->isProjects($this->space);
        $bare = $here || ($spoken && $this->space === 0); // anywhere else « where are we? » is about what was being said
        $list = $this->missions();
        if (self::asksAll($text, $bare)) {
            $room = $rooms[$this->space] ?? '';
            if ($room !== '') $list = array_values(array_filter($list, fn($m) => self::same($m['project'], $room)));
            // « where are my projects? » with no agent on any of them is about something else: the model answers
            if (!$list && !$here && !preg_match(self::AGENTS, $text)) return null;
            return $this->brief($list, $spoken, $channel);
        }
        if (!$bare || ($one = self::asksOne($text)) === null) return null;
        [$found, $rest] = $this->named($one, $list);
        return $found && $rest === '' ? $this->brief($found, $spoken, $channel) : null;
    }

    /** What the person has to do, then what is stuck, to read, under way. Said aloud: the count and the first question, the rest is shown. */
    private function brief(array $list, bool $spoken, string $channel): array
    {
        $by = fn(string $state) => array_values(array_filter($list, fn($m) => $m['state'] === $state));
        [$wait, $bad, $read, $work] = array_map($by, ['wait', 'bad', 'read', 'work']);
        $n = array_filter([$this->n('1 question', '{n} questions', count($wait)), $this->n('1 stuck', '{n} stuck', count($bad)), $this->n('1 to read', '{n} to read', count($read)), $this->n('1 under way', '{n} under way', count($work))]);
        if (!$n) return ['say' => $this->t('No agent is at work, and none waits for you.'), 'meta' => []];
        $head = implode(', ', $n) . '.'; $shown = [];
        foreach ([['Waiting for you', $wait], ['Stuck', $bad], ['To read', $read], ['Under way', $work]] as [$title, $of]) {
            if (!$of) continue;
            $shown[] = '**' . $this->t($title) . "**\n" . implode("\n", array_map($this->line(...), array_slice($of, 0, self::LINES)));
            if (count($of) > self::LINES) $shown[count($shown) - 1] .= "\n- " . $this->n('and 1 other, in the list', 'and {n} others, in the list', count($of) - self::LINES);
        }
        $asks = array_values(array_filter($wait, fn($m) => in_array($m['kind'], ['session', 'goal'], true) && $m['asks'] !== 'permission'));
        if ($asks) $shown[] = $this->t('To answer from here: « answer {name}: … ».', ['name' => $this->name($asks[0], $list)]);
        $shown = implode("\n\n", $shown);
        // on a screen every question is read; at the wheel, only the one said (aloud)
        if (!$spoken || !$this->app->driving) $this->app->missions()->told(array_slice($wait, 0, self::LINES));
        if (!$spoken) return ['say' => "$head\n\n$shown", 'meta' => self::QUOTED];
        [$aloud, $meta] = $wait ? $this->aloud($wait[0], $channel) : [$this->names($bad ?: $work), []];
        return ['say' => trim("$head $aloud") . "\n---\n$shown", 'meta' => $meta + self::QUOTED];
    }

    /** The first question, said; a session's may then be answered by a word (TaliaQuestions). @return array{string, array} */
    private function aloud(array $m, string $channel): array
    {
        if ($m['kind'] === 'session' && ($row = $this->app->agentHub()->get($m['key'])) !== null) {
            $card = $this->app->taliaQuestions()->read($row, $channel);
            return [$card['say'], ['question' => ['id' => $card['id'], 'kind' => $card['kind'], 'options' => $card['options'], 'recommended' => $card['recommended']]]];
        }
        $this->app->missions()->told([$m]);
        return [$this->t('{project}: {question}', ['project' => $m['project'] ?: $m['title'], 'question' => $this->app->missions()->question($m)[0] ?: $m['word']]) . '.', []];
    }

    /** Who is stuck or at work, by name, when nothing is asked. */
    private function names(array $list): string
    {
        $names = array_values(array_unique(array_map(fn($m) => $m['project'] ?: $m['title'], $list)));
        return $names ? implode(', ', array_slice($names, 0, self::HEARD)) . (count($names) > self::HEARD ? '…' : '.') : '';
    }

    private function line(array $m): string
    {
        [$text, $options] = $m['state'] === 'wait' ? $this->app->missions()->question($m) : [$m['note'], []];
        $of = $m['project'] !== '' && !self::same($m['project'], $m['title']) ? self::flat($m['project']) . ': ' : '';
        return "- [$of" . (self::flat($m['title']) ?: $m['id']) . '](#projects/m/' . rawurlencode($m['id']) . ')'
            . ($text === '' ? '' : ' « ' . MissionSources::line($text, self::QUOTE) . ' »')
            . implode('', array_map(fn($k, $v) => "\n  - $k) " . MissionSources::line($v, self::OPTION), array_keys($options), $options));
    }

    /** Whether an agent was handed the person's last message (1.305.0). @return array{say:string, meta:array}|null */
    public function got(string $text): ?array
    {
        if (($one = self::asksGot($text)) === null) return null;
        $of = fn(array $m) => $m['kind'] === 'session' ? $m['key'] : $m['open'];
        [$found, $rest] = $this->named($one, array_values(array_filter($this->missions(), fn($m) => in_array($m['kind'], ['session', 'goal'], true) && $of($m) !== '')));
        if (!$found || $rest !== '') return null;
        $lines = [];
        foreach (array_slice($found, 0, self::HEARD) as $m) {
            $w = $this->app->agentHub()->lastWord($of($m));
            $lines[] = $this->t(match (true) {
                $w === null => '{project}: I have no message from you to it. What you write in the Claude app goes to it without me.',
                $w['delivered'] === null => '{project}: not yet, it reads it at the end of what it is doing: « {text} ».',
                $w['delivered'] < 0 => '{project}: no, it had stopped before reading it: « {text} ».',
                default => '{project}: yes, it was handed over on {when}: « {text} ».',
            }, ['project' => count($found) > 1 ? self::flat($m['title']) : self::flat($m['project'] ?: $m['title']), 'text' => MissionSources::line(self::flat($w['text'] ?? ''), self::OPTION), 'when' => date('d/m H:i', max(0, (int)($w['delivered'] ?? 0)))]);
        }
        return ['say' => implode("\n", $lines), 'meta' => count($found) > 1 ? self::QUOTED : []];
    }

    // ---------- an answer ----------

    /** Sends what the person tells an agent they name; meta.locked: heard behind the lock screen, not sent. @return array{say:string, meta:array}|null */
    public function tell(string $text, bool $spoken, string $channel): ?array
    {
        if (($stop = AllAlone::asked($text)) !== null) return $this->tellAll($stop);
        $alone = self::letsAlone($text);
        if (($told = $alone[0] ?? self::tells($text)) === null) return null;
        [$found, $words, $sure] = $this->named($told, array_values(array_filter($this->missions(), self::hears(...))));
        if (!$found || ($alone && $words !== '')) return null;
        if ($alone) $words = AllAlone::words($this->app, $alone[1]);
        // of one project, the one that waits; a title is what a machine reported, it never wins over the project of that name
        $to = ($sure ? array_values(array_filter($found, fn($m) => $m['state'] === 'wait')) : []) ?: $found;
        if (count($to) > 1) return ['say' => $this->t('Several could hear it: {list}. Say it again with the project and the title of the one you mean.', ['list' => implode(', ', array_map(self::full(...), array_slice($to, 0, self::HEARD)))]), 'meta' => self::QUOTED];
        $m = $to[0]; $name = $m['project'] ?: $m['title'];
        $row = $m['kind'] === 'session' ? $this->app->agentHub()->get($m['key']) : null;
        if ($words === '') { [$say, $meta] = $this->aloud($m, $channel); return ['say' => $say, 'meta' => $meta + self::QUOTED]; } // its name alone: what it asks
        if (($row['state'] ?? '') === 'permission')
            return ['say' => $this->t('{project} asks for a permission first: decide it with its buttons, in Projects.', ['project' => $name]), 'meta' => self::QUOTED];
        if ($this->app->locked) return ['say' => '', 'meta' => ['locked' => true]]; // behind the lock screen: heard, never sent
        // « A », « the second one », « yes » mean the question last read here: if it asks something else now, that is read first
        if (self::pointsBack($words) && !$this->app->missions()->wasTold($m)) {
            [$say, $meta] = $this->aloud($m, $channel);
            return ['say' => $this->t('Nothing was sent: here is what it asks now.') . ' ' . $say, 'meta' => $meta + self::QUOTED];
        }
        $turn = $m['state'] === 'wait' ? $this->app->missions()->turn($m) : null;
        [$sent, $echo] = self::choice($words, $m['state'] === 'wait' ? $this->app->missions()->question($m)[1] : [], $spoken);
        $this->app->missions()->say($m, $sent, turn: $turn);
        if ($row && $this->app->plainAsk()->started($row)) { [$say, $meta] = $this->aloud($m, $channel); return ['say' => $this->t('Noted.') . ' ' . $say, 'meta' => $meta + ['told' => $m['id']] + self::QUOTED]; } // the next of its questions
        return ['say' => $this->t($m['state'] === 'work' ? 'Sent to {project}, which reads it at the end of what it is doing: « {text} ».' : 'Sent to {project}: « {text} ».', ['project' => $name, 'text' => self::flat($echo)]), 'meta' => ['told' => $m['id']] + self::QUOTED];
    }

    /** « laisse avancer tous mes agents »: each open one; in a project's conversation, its own. */
    private function tellAll(string $stop): array
    {
        if ($this->app->locked) return ['say' => '', 'meta' => ['locked' => true]];
        $p = $this->app->privacy(); $mine = Privacy::rank($p->spaceLevel($this->space));
        $r = $this->app->allAlone()->tell($stop, $this->app->spaces()->rooms()[$this->space] ?? '', fn($m) => Privacy::rank($p->spaceLevel((int)$m['space'])) <= $mine);
        return ['say' => $r['say'], 'meta' => self::QUOTED];
    }

    /** A session still open, an objective that waits or is under way. */
    private static function hears(array $m): bool
    {
        return $m['kind'] === 'session' ? $m['can']['correct'] : $m['kind'] === 'goal' && ($m['state'] === 'wait' || ($m['state'] === 'work' && $m['open'] !== ''));
    }

    /** An answer that says nothing without the question: a letter, a place, « yes », « go ahead ». */
    public static function pointsBack(string $words): bool
    {
        return self::letter($words) !== null || TaliaQuestions::parseAnswer($words) !== null || TaliaQuestions::place($words) !== null;
    }

    private static function letter(string $words): ?string
    {
        return preg_match('/^(?:petit |choix |lettre |choice )?\(?([a-d])\)?[.\s]*$/iu', $words, $m) ? strtoupper($m[1]) : null;
    }

    /** « (a) », « option B », « la première »: the letter, and its words to say back. Anything else is sent as it is. @return array{string, string} */
    public static function choice(string $words, array $options, bool $spoken): array
    {
        if (!$options) return [$words, $words];
        $short = count(preg_split('/\s+/u', $words)) <= self::OPTION_WORDS;
        $a = ($letter = self::letter($words)) !== null ? ['reply', $letter]
            : (TaliaQuestions::parseAnswer($words) ?? ($spoken && $short ? TaliaQuestions::byWord($words, $options) : null));
        if (($a[0] ?? '') === 'reply' && !isset($options[$a[1]])) foreach (array_keys($options) as $k) if (ltrim((string)$k, '0..9') === $a[1]) $a[1] = (string)$k; // « B » said to the second of its questions
        if (($a[0] ?? '') !== 'reply' || !isset($options[$a[1]])) return [$words, $words];
        return [$a[1], ltrim($a[1], '0..9') . ', ' . MissionSources::line($options[$a[1]], self::OPTION)];
    }

    // ---------- who is meant ----------

    /** What this conversation may speak of: never what is more confidential than itself. */
    private function missions(): array
    {
        $p = $this->app->privacy(); $mine = Privacy::rank($p->spaceLevel($this->space));
        return array_values(array_filter($this->app->missions()->all(), fn($m) => !$m['aside'] && Privacy::rank($p->spaceLevel((int)$m['space'])) <= $mine));
    }

    /**
     * The missions a sentence names at its start, by their project, their title or both (the longest name wins), what follows,
     * and whether the project alone named them. When a title names one mission and a project another, both are given.
     * @return array{array[], string, bool}
     */
    private function named(string $text, array $list): array
    {
        $text = trim((string)preg_replace('/^' . self::KIND . '/iu', '', trim($text), 1));
        preg_match_all('/[\p{L}\p{N}]+/u', $text, $w, PREG_OFFSET_CAPTURE);
        $words = array_slice($w[0], 0, self::NAME_WORDS);
        foreach ([0, 1] as $skip) { // « la facturation » is the project « facturation »
            if ($skip && !preg_match('/^(?:le|la|les|l|the)$/iu', $words[0][0] ?? '')) break;
            for ($k = count($words); $k > $skip; $k--) {
                $name = implode('', array_column(array_slice($words, $skip, $k - $skip), 0)); $end = $words[$k - 1][1] + strlen($words[$k - 1][0]);
                $project = array_filter($list, fn($m) => self::same($m['project'], $name));
                $found = $project + array_filter($list, fn($m) => self::same($m['title'], $name) || self::same($m['project'] . $m['title'], $name));
                if (!$found) continue;
                if (!$project) for ($i = $k - 1; $i > $skip; $i--) { // a title that begins like another project's name
                    $short = implode('', array_column(array_slice($words, $skip, $i - $skip), 0));
                    if (array_filter($found, fn($m) => self::same($m['project'], $short))) break;
                    $found += array_filter($list, fn($m) => self::same($m['project'], $short));
                }
                return [array_values($found), trim((string)preg_replace("/^[\\s:,;»\"–—-]*(?:(?:que|de)\\s+|qu'|d')?/iu", '', substr($text, $end))), count($found) === count($project)];
            }
        }
        return [[], '', false];
    }

    private static function full(array $m): string { return '« ' . self::flat($m['title']) . ' »' . ($m['project'] === '' ? '' : ' (' . self::flat($m['project']) . ')'); }

    /** The name to answer it by: its project, unless another one that hears is in it. */
    private function name(array $m, array $list): string
    {
        $twins = array_filter($list, fn($o) => $o['state'] === 'wait' && self::hears($o) && self::same($o['project'], $m['project']));
        return self::flat($m['project'] === '' || count($twins) > 1 ? $m['title'] : $m['project']);
    }

    /** « Talixio backup » is « talixio-backup », « Téléphonie » is « telephonie ». */
    private static function same(string $a, string $b): bool { return self::bare($a) !== '' && self::bare($a) === self::bare($b); }

    private static function bare(string $s): string
    {
        $s = strtr(mb_strtolower($s), ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u']);
        return (string)preg_replace('/[^\p{L}\p{N}]+/u', '', $s);
    }

    /** On one line, and with nothing that would make a link of it. */
    private static function flat(string $s): string { return trim((string)preg_replace('/[\s\[\]]+/u', ' ', $s)); }

    private function n(string $one, string $many, int $n): string { return $n === 0 ? '' : $this->t($n === 1 ? $one : $many, ['n' => $n]); }

    private function t(string $text, array $values = []): string { return I18n::t($this->app, $text, $values); }
}
