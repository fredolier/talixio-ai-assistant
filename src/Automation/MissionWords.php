<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What a list says of an agent's session, in words the person can tell apart (1.282.0). A session has no name: only the
 * instructions it was given, which begin with who it is and what to read first, and a last message that may begin with
 * a run's figures. Pure: no model, nothing kept.
 */
final class MissionWords
{
    private const MIN = 10;
    /** « Task: … », « ## Objectif » : the author said where the subject is. */
    private const LABEL = '/^[ \t>*#-]*(?:your |the |ta |la |le |l[\'’])?(?:tasks?|goal|objective|mission|subject|t[âa]che|objectif|but|sujet|demande)\b[ \t*]*(?::[ \t*]*(.*)|$)/imu';
    /** What comes before the subject: who the agent is, what it reads first, how it works. */
    private const BEFORE = '/^(?:tu es|tu prends la suite|tu travailles|tu r[ée]ponds|tu ne|you are|you\'re|you work|you answer|you reply|you never|you have no|act as|agis (?:comme|en)|(?:first,? )?read (?:first |the )?\S*(?:\.md|readme|instructions)|(?:commence par lire|lis)(?: d\'abord)? \S*\.md'
        . '|work (?:alone|only|in )|travaille (?:seul|uniquement|dans )|read[- ]only|(?:en )?lecture seule|change nothing|ne (?:change|modifie|touche|pose|pousse|commite)|do not|don\'t|ask no|no question|pose aucune|reply in|answer in|r[ée]ponds en|never|jamais|always|toujours|please note|important|bonjour|hello)\b/iu';
    /** Where the work happens, said before the verb: « In this container, from frontend/, … ». */
    private const PLACE = '/^(?:(?:in|from|inside|under|on|dans|depuis|sur|sous) (?:(?:this|the|ce|cette|le|la) )?[^\s,]+(?: [\w.\/-]+)?,\s*|(?:then|now|and|puis|maintenant|ensuite|et),?\s+)/iu';
    /** The figures a run writes before its answer: « claude: done, 9 turns, 2 min, cost equivalent 0.27 USD ». */
    private const FIGURES = '/^\s*[\w-]+: \w+, \d+ turns?, [^\n]*?cost equivalent [\d.]+ (?:USD|EUR)[ \t.:]*/iu';

    /** The first thing asked that says what the work is; the beginning of the text when none does. '' for no text. */
    public static function title(string $asked, int $max = 90): string
    {
        $asked = trim(HarnessNote::split($asked)['words']);
        if (preg_match(self::LABEL, $asked, $m, PREG_OFFSET_CAPTURE)) {
            $rest = trim($m[1][0] ?? '') ?: substr($asked, $m[0][1] + strlen($m[0][0]));
            if ($found = self::subject($rest)) return MissionSources::line($found, $max);
        }
        return MissionSources::line(self::subject($asked) ?: $asked, $max);
    }

    /** What an agent wrote, without a run's figures at its head, its amounts to the cent. */
    public static function note(string $text): string { return self::amounts((string)preg_replace(self::FIGURES, '', $text)); }

    /** 0.27355029999999997 USD → 0.27 USD. */
    public static function amounts(string $text): string
    {
        return (string)preg_replace_callback('/(?<![\d.])\d+\.\d{3,}(?=\s?(?:USD|EUR|\$|€))/u', fn($m) => number_format((float)$m[0], 2, '.', ''), $text);
    }

    private static function subject(string $text): string
    {
        foreach (preg_split('/(?<=[.!?;:])\s+|\n+/u', $text) ?: [] as $part) {
            $part = trim($part, " \t-*#>");
            while (preg_match(self::PLACE, $part, $m) && mb_strlen($part) - mb_strlen($m[0]) >= self::MIN) $part = mb_substr($part, mb_strlen($m[0]));
            if (mb_strlen($part) >= self::MIN && !preg_match(self::BEFORE, $part)) return mb_strtoupper(mb_substr($part, 0, 1)) . rtrim(mb_substr($part, 1), '.;: ');
        }
        return '';
    }
}
