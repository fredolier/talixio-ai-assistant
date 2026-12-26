<?php
declare(strict_types=1);
namespace Talixio;

/**
 * « Every Monday at 9, list the emails without an answer » → the fields of an automation (1.280.0, docs/design/automations.md).
 * No model is called: the words that say when are few, and what was understood is shown in fields the person corrects before
 * anything is saved. A sentence that does not say when leaves « every » empty, for the person to choose. French and English.
 */
final class Sentence
{
    private const DAY = '(?:lundi|mardi|mercredi|jeudi|vendredi|samedi|dimanche|monday|tuesday|wednesday|thursday|friday|saturday|sunday)s?';
    private const MONTH = '(?:janvier|f[ée]vrier|mars|avril|mai|juin|juillet|ao[ûu]t|septembre|octobre|novembre|d[ée]cembre|january|february|march|april|may|june|july|august|october|november|december)';
    private const TIME = '(?:(?:à|a|at|vers|@)\s*)?(?:\d{1,2}\s*(?:h|:)\s*\d{2}(?:\s*(?:am|pm))?|\d{1,2}\s*(?:h(?:eures?)?|am|pm))(?:\s+du\s+(?:matin|soir))?|(?:à|at)\s+(?:midi|noon|\d{1,2}(?=\s+to\b|\s*[,.]|\s*$))';
    /** « remind me… », « rappelle-moi… »: said before the time, it belongs to what is asked. */
    private const LEAD = '(?:rappelle[zs]?[- ]moi|pr[ée]viens[- ]moi|pr[ée]venez[- ]moi|remind me|tell me|dis[- ]moi)';
    private const TITLE = 60;

    /** @return array the fields of the form: type, title, what, those of Rhythm, quiet, url, days_left */
    public static function read(string $text, int $now): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        $low = mb_strtolower($text);
        $out = ['type' => 'task', 'title' => '', 'what' => $text, 'every' => '', 'quiet' => false, 'url' => self::address($text)] + Rhythm::of(null, null);
        if (preg_match('/certificat|\bssl\b|\btls\b/u', $low) && ($out['url'] !== '' || preg_match('/expir|renouvel|renew|p[ée]rim/u', $low)))
            return ['type' => 'cert', 'days_left' => preg_match('/(\d{1,2})\s*(?:jours|days)/u', $low, $m) ? max(1, min(90, (int)$m[1])) : 14] + $out;
        if (($out['url'] !== '' || preg_match('/\b(?:site|page|serveur|server|service|application|appli|app|website)\b/u', $low))
            && preg_match('/\btombe|ne (?:r[ée]pond|marche|fonctionne|s\'ouvre) (?:plus|pas)|en panne|hors ligne|inaccessible|\bplante|(?:goes|is) (?:down|offline)|stops? (?:answering|working)/u', $low))
            return ['type' => 'page'] + $out;
        if (preg_match('/webhook|\b(?:github|gitlab)\b|pipeline|autre logiciel|another (?:tool|program|service)/u', $low) && preg_match('/\b(?:quand|when|d[èe]s que|as soon as|whenever|si|if)\b/u', $low))
            return ['type' => 'webhook', 'title' => self::title($text)] + $out;
        [$when, $what] = self::split($text);
        foreach (array_unique(array_filter([$when, $text])) as $words) {
            try { $r = When::parse(strtr($words, ['midi' => '12h', 'noon' => '12:00']), $now); } catch (\InvalidArgumentException) { continue; }
            $out = Rhythm::of($r['cron'], $r['at']) + $out;
            break;
        }
        if (!isset($r) && preg_match('/\b(?:chaque semaine|toutes les semaines|every week|weekly)\b/u', $low)) $out['every'] = 'week'; // the day is left to choose, Monday shown
        $out['quiet'] = in_array($out['every'], ['minutes', 'hours'], true)
            || (bool)preg_match('/(?:s[\'’]il y a|si (?:une?|quelque chose|jamais)|seulement si|uniquement si|only if|if there|if an?y?)\b/u', $low);
        return ['what' => $what, 'title' => self::title($what)] + $out;
    }

    /** The words that say when, taken off the start or the end of the sentence, and what is left. */
    private static function split(string $text): array
    {
        $day = self::DAY; $month = self::MONTH; $n = '(?:\d+|une?|an?)';
        $atom = '(?:(?:chaque|tous les|toutes les|every|each|le|on)\s+(?:' . $day . "|jours?|matins?|soirs?|semaines?|mois|day|morning|evening|week|weekday|month)(?:\s*(?:et|and|,)\s*$day)*"
            . "|(?:chaque|tous les|toutes les|every)\s+\d+\s*(?:minutes?|min|heures?|h|hours?)|toutes les heures|every hour|du $day au $day|from $day to $day|en semaine|(?:tous les )?jours ouvr\S+"
            . "|(?:le |on the |the )?\d{1,2}(?:er|st|nd|rd|th)?\s+(?:de chaque mois|of (?:every|each) month|du mois|$month(?:\s+\d{4})?)|(?:dans|in)\s+$n\s*(?:minutes?|min|heures?|h|hours?|jours?|days?)"
            . "|apr[èe]s-demain|demain(?: matin| soir)?|aujourd[’']hui|ce soir|tomorrow(?: morning| evening)?|tonight|today|$day(?: prochain)?|" . self::TIME . ')';
        $lead = '';
        if (preg_match('/^' . self::LEAD . '\s+(?=' . $atom . '(?![\p{L}\d]))/iu', $text, $m)) { $lead = trim($m[0]); $text = mb_substr($text, mb_strlen($m[0])); }
        $when = '';
        if (preg_match("/^(?:$atom(?![\\p{L}\\d])[\\s,:]*)+/iu", $text, $m)) { $when = $m[0]; $text = mb_substr($text, mb_strlen($m[0])); }
        $end = $when === '' ? $atom : '(?:' . self::TIME . ')';
        if (preg_match("/(?:[\\s,]+$end)+\\s*[.!]?$/iu", $text, $m)) {
            $rest = mb_substr($text, 0, -mb_strlen($m[0]));
            // « prepare my day of tomorrow »: the day belongs to what is asked
            if ($rest !== '' && !preg_match('/(?:^|\s|[\'’])(?:de|du|des|d|pour|of|for|the|le|la|les)$/iu', $rest)) { $when .= ' ' . trim($m[0], " ,.!"); $text = $rest; }
        }
        $what = trim(trim("$lead $text"), ' ,:');
        return [trim($when, ' ,:'), $what === '' ? '' : self::capital($what)];
    }

    /** A short name: what is asked, without « remind me to », cut at a word. */
    public static function title(string $what): string
    {
        $t = trim(preg_replace('/^' . self::LEAD . '\s+(?!si\b|if\b|quand\b|when\b)(?:de\s+|d[\'’]|que\s+|to\s+|that\s+)?/iu', '', trim($what)));
        $t = trim((string)preg_split('/(?<=\S)[.!?](?:\s|$)|\n/u', $t)[0], ' ,:');
        if (mb_strlen($t) > self::TITLE) $t = rtrim(preg_replace('/\s+\S*$/u', '', mb_substr($t, 0, self::TITLE)), ' ,:') . '…';
        return $t === '' ? '' : self::capital($t);
    }

    private static function capital(string $t): string { return mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1); }

    /** The web address said, « www.example.com » included; never the end of an e-mail address nor a file name. */
    private static function address(string $text): string
    {
        if (preg_match('~https?://[^\s<>"«»]+~iu', $text, $m)) return rtrim($m[0], '.,;:!?)');
        if (preg_match('~(?<![\w@./-])((?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+(?!(?:pdf|docx?|xlsx?|pptx?|md|txt|csv|odt|ods|png|jpe?g|zip)\b)[a-z]{2,})(/[^\s<>"«»]*)?~iu', $text, $m)) return 'https://' . rtrim($m[0], '.,;:!?)');
        return '';
    }
}
