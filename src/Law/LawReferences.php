<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.260.0 (docs/design/law-references.md): the legal references written in a text, found by rules, without a model and
 * without the network: articles of codes, laws and decrees, court decisions, European texts and judgments.
 *
 * A reference is an array: id (the same for the same reference), kind, label (written one way), quote (the words of the
 * document around it), count (how many times it is cited), and what its kind needs to be looked up (LawCheck).
 * What is not recognised is not listed: the page says so.
 */
final class LawReferences
{
    public const ARTICLE = 'article';       // an article of a code: code, number
    public const TEXT = 'text';             // a law, ordinance, decree or order: nature, number, date, article
    public const CASSATION = 'cassation';   // a decision of the Cour de cassation: number, date
    public const APPEAL = 'appeal';         // a decision with a court's roll number (RG): number, date
    public const ADMIN = 'admin';           // Conseil d'État or cour administrative d'appel: number, date
    public const CONSTITUTION = 'constitution'; // Conseil constitutionnel: number, date
    public const EU_TEXT = 'eu_text';       // a European regulation or directive: celex, number, article
    public const EU_COURT = 'eu_court';     // the Court of Justice or the General Court: celex, number
    public const OTHER = 'other';           // recognised, but no source here can tell: why (one of LawCheck's reasons)

    private const MONTHS = ['janvier' => 1, 'février' => 2, 'fevrier' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6, 'juillet' => 7, 'août' => 8,
        'aout' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11, 'décembre' => 12, 'decembre' => 12, 'janv.' => 1, 'févr.' => 2, 'fév.' => 2, 'avr.' => 4,
        'juill.' => 7, 'juil.' => 7, 'sept.' => 9, 'oct.' => 10, 'nov.' => 11, 'déc.' => 12];
    /** Characters of the document shown on each side of a reference. */
    private const AROUND = 70;
    /** How far before a decision's number its court and its date are looked for. */
    private const BEFORE = 130;

    /** "L. 1234-5-1", "R* 123-4", "4 bis", "1649 quater B", "39 A". */
    private const NUMBER = '(?:(?:LO|LP|L|R|D|A)\s?\.?\s?\*?\s?)?\d{1,5}(?:-\d+)*(?![\d/])(?:\s(?i:bis|ter|quater|quinquies|sexies|septies|octies|nonies|decies)\b)?(?:\s(?!C\s?(?:civ|p[ée]n|com|trav|cons|pr|proc)|C\.)[A-Z]{1,2}(?![\w.\'-]))?(?:\s(?i:bis|ter|quater)\b)?';
    /** What may stand between an article's number and its text: a paragraph, "et suivants". */
    private const PART = '(?:\s*[,(]?\s*(?:(?i:et|ou)\s+)?(?:(?i:et s(?:uivants?|uiv\.|\.))|(?i:al\.|alin[ée]as?|§|paragraphes?|para\.)\s*\d+(?:er|e|ème)?|(?i:(?:premier|deuxième|second|troisième|dernier)\s+alinéa)|\d+(?:°|er alinéa|e alinéa|ème alinéa)|(?:I|II|III|IV|V|VI|VII)\b|[a-z]\))\)?)*';
    private const DATE = '(?:\d{1,2}(?:er)?\s+(?i:janvier|f[ée]vrier|mars|avril|mai|juin|juillet|ao[ûu]t|septembre|octobre|novembre|d[ée]cembre|janv\.|f[ée]vr?\.|avr\.|juil+\.|sept\.|oct\.|nov\.|d[ée]c\.)\s+\d{4}|\d{1,2}[/.]\d{1,2}[/.]\d{4})';

    /** @return list<array> in the order of the text */
    public static function find(string $text): array
    {
        return (new self(self::plain($text)))->all();
    }

    /** One kind of space, hyphen and apostrophe: a document from a word processor holds several. */
    public static function plain(string $text): string
    {
        $text = (string)preg_replace('/\p{Pd}|\x{00AD}|\x{2212}/u', '-', $text);
        $text = strtr($text, ['’' => "'", 'ʼ' => "'", '‘' => "'", 'nº' => 'n°', 'Nº' => 'n°', 'N°' => 'n°']);
        $text = (string)preg_replace('/[\p{Zs}\t*_`]+/u', ' ', $text); // Markdown's emphasis too: "**article 1240** du code civil"
        return (string)preg_replace('/ ?\R ?/u', "\n", $text);
    }

    private function __construct(private string $text) {}

    /** @var array<string,array> by id */
    private array $found = [];
    /** Where the articles already read stand, so that "article 5 de la loi n° 78-17" is not listed twice. @var array<int,int> start => end */
    private array $taken = [];

    private function all(): array
    {
        $this->codes(); $this->texts(); $this->european(); $this->decisions();
        $out = array_values($this->found);
        usort($out, fn($a, $b) => $a['at'] <=> $b['at']);
        return array_map(function (array $r) { unset($r['at']); return $r; }, $out);
    }

    // ---- what each kind looks like ----

    private function codes(): void
    {
        $code = LawCodes::pattern(); $list = self::NUMBER . '(?:' . self::PART . '\s*(?:,|(?i:et|ou|à|ainsi que)\b)\s*(?:(?i:de |des |les |l\'|aux |à )*(?i:articles?|art\.)\s*)?' . self::NUMBER . ')*';
        $same = "(?i:(?:du |de ce |au )?(?:même code|dudit code|ledit code|ce code|code précité))";
        // "Code civil, art. 1240" | "article 1240 du code civil" | "L. 1234-5 du code du travail" | "article 9 du même code"
        $before = "(?<first>$code)\s*,?\s*(?:(?:dans |à |en )?(?:son|ses|l'|les)\s*)?(?i:articles?|art\.)\s*(?<list1>$list)(?!\s*,?\s*(?:du |de la |de l'|des )?$code)"; // "C. civ., art. 1103, art. 700 CPC": the second is not of the first code
        $after = '(?:(?i:articles?|arts?\.)\s*|(?<![\w.,/-]))(?<list2>' . $list . ')' . self::PART . "\s*,?\s*(?:(?i:du|de la|de l'|des|au)\s*)?(?:(?<then>$code)|(?<same>$same)|(?<unknown>(?i:(?<=du )code\s+(?:de la |de l'|des |du |de )?[\p{L}-]+)))";
        $last = null; $previous = null;
        preg_match_all("~$before|$after~u", $this->text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        foreach ($all as $m) {
            $at = $m[0][1]; $got = fn(string $k) => (string)($m[$k][0] ?? '');
            $list = $got('list1') ?: $got('list2');
            $cited = $got('first') ?: $got('then');
            if ($cited !== '') $last = LawCodes::named(self::line($cited));
            $name = $got('unknown') !== '' ? self::line($got('unknown')) : $last;
            if ($name === null) continue; // "the same code" with none before
            if (preg_match('/^\d[\d\s]*(?:du|de|des|au)\b/u', $m[0][0])) continue; // "la réforme de 2016 du code civil": a year, not an article
            $known = isset(LawCodes::CODES[$name]);
            preg_match_all('~(?<![\w-])' . self::NUMBER . '~u', (string)preg_replace('~' . self::PARAGRAPHS . '~u', ' ', $list), $numbers);
            foreach ($numbers[0] as $n) {
                $n = LawCodes::number($n);
                $this->add($known ? self::ARTICLE : self::OTHER, "art. " . self::spaced($n) . ', ' . $name, $at, strlen($m[0][0]),
                    $known ? ['code' => $name, 'number' => $n] : ['why' => LawCheck::UNKNOWN_CODE]);
            }
            $this->taken[$at] = $at + strlen($m[0][0]);
        }
    }
    /** The paragraphs inside a list of articles, left out before its numbers are read ("1240, alinéa 2, et 1241"). */
    private const PARAGRAPHS = '(?i:al\.|alin[ée]as?|§|paragraphes?|para\.)\s*\d+(?:er|e|ème)?|\d+(?:°|er alinéa|e alinéa|ème alinéa)';

    private function texts(): void
    {
        $nature = '(?<nature>(?i:loi organique|loi constitutionnelle|loi|ordonnance|décret-loi|décret|arrêté))';
        $article = '(?:(?i:articles?|art\.)\s*(?<article>' . self::NUMBER . ')' . self::PART . "\s*,?\s*(?i:de la |de l'|du |de )(?:(?i:présente|même) )?)?";
        $re = "~$article(?<![\p{L}])$nature\s+(?:(?:(?<date1>du " . self::DATE . ")\s*,?\s*)?n° ?(?<number>\d{2,4}-\d{1,5})(?:,?\s+(?<date2>du " . self::DATE . '))?|(?<date3>du ' . self::DATE . '))~u';
        foreach ($this->matches($re) as [$m, $at]) {
            $nature = mb_strtolower(self::line($m['nature'])); $date = self::date($m['date1'] ?: $m['date2'] ?: $m['date3']);
            $label = $nature . ($m['number'] !== '' ? " n° {$m['number']}" : '') . ($date ? ' du ' . self::day($date) : '');
            $article = LawCodes::number($m['article']);
            if ($article !== '') $label = 'art. ' . self::spaced($article) . ', ' . $label;
            $this->add($m['number'] !== '' ? self::TEXT : self::OTHER, $label, $at, strlen($m[0]),
                $m['number'] !== '' ? ['nature' => $nature, 'number' => $m['number'], 'date' => $date, 'article' => $article] : ['why' => LawCheck::NO_NUMBER]);
        }
    }

    private function european(): void
    {
        $article = '(?:(?i:articles?|art\.)\s*(?<article>\d{1,3})' . self::PART . "\s*,?\s*(?i:du |de la |de l')\s*)?";
        $body = '(?:\s*\((?:UE|CE|CEE|Euratom|EU)(?:, ?Euratom)?\))?';
        $re = "~$article(?<!\p{L})(?:(?<gdpr>RGPD|(?i:règlement général sur la protection des données))\b|(?<kind>(?i:règlement|directive))(?i: d'exécution| délégué| déléguée)?$body\s*(?<no>n° ?)?(?<a>\d{1,4})/(?<b>\d{1,4})(?:/(?:UE|CEE|CE|EU))?(?!\d))~u";
        foreach ($this->matches($re) as [$m, $at]) {
            [$kind, $year, $n] = $m['gdpr'] !== '' ? ['règlement', 2016, 679] : [mb_strtolower($m['kind']), ...self::euNumber(mb_strtolower($m['kind']), $m['no'] !== '', (int)$m['a'], (int)$m['b'], strlen($m['b']))];
            if (!$year) continue;
            // the way EUR-Lex titles it: a regulation before 2015 is number/year, everything else year/number
            $number = $kind === 'règlement' && $year < self::NEW_NUMBERS ? "$n/" . ($m['b'] !== '' ? $m['b'] : $year) : ($m['gdpr'] !== '' ? "$year/$n" : "{$m['a']}/{$m['b']}");
            $this->add(self::EU_TEXT, ($m['article'] !== '' ? "art. {$m['article']}, " : '') . "$kind $number", $at, strlen($m[0]),
                ['celex' => sprintf('3%04d%s%04d', $year, $kind === 'directive' ? 'L' : 'R', $n), 'number' => $number, 'article' => $m['article']]);
        }
        foreach ($this->matches('~(?<![\w-])(?<court>[CT])-\s?(?<n>\d{1,4})/(?<y>\d{2})(?![\d/])~u') as [$m, $at]) {
            $number = "{$m['court']}-{$m['n']}/{$m['y']}";
            $this->add(self::EU_COURT, ($m['court'] === 'C' ? 'CJUE' : 'Tribunal de l\'UE') . ", $number", $at, strlen($m[0]),
                ['celex' => sprintf('6%04d%s%04d', self::year((int)$m['y']), $m['court'] === 'C' ? 'CJ' : 'TJ', (int)$m['n']), 'number' => $number]);
        }
    }

    /** Since this year, a European regulation is numbered year/number, as directives always were. */
    private const NEW_NUMBERS = 2015;

    /** The year and the number of a European text cited "$a/$b"; year 0 when it can be neither. @return array{0:int,1:int} */
    private static function euNumber(string $kind, bool $no, int $a, int $b, int $digits): array
    {
        $isYear = fn(int $n) => $n >= 1952 && $n <= (int)date('Y') + 1;
        if ($kind === 'directive') return $isYear($a) ? [$a, $b] : ($a >= 52 && $a <= 99 ? [1900 + $a, $b] : [0, 0]);
        if (!$no && $isYear($a) && $a >= self::NEW_NUMBERS) return [$a, $b];
        if ($digits === 4 && $isYear($b)) return [$b, $a];
        if ($isYear($a) && $a >= self::NEW_NUMBERS) return [$a, $b];
        return $digits === 2 && $b >= 52 ? [1900 + $b, $a] : [0, 0];
    }

    private function decisions(): void
    {
        // the Cour de cassation's appeal number: "21-12.345", or "n° 2112345" written "21-12345" after "n°" or "pourvoi"
        foreach ($this->matches('~(?<![\w./-])(?:(?<a>\d{2}-\d{2}\.\d{3})|(?<=n° |n°|pourvoi )(?<b>\d{2}-\d{5}))(?![\d/-])~u') as [$m, $at]) {
            $n = $m['a'] ?: substr($m['b'], 0, 5) . '.' . substr($m['b'], 5);
            $date = $this->dateNear($at, strlen($m[0]));
            $this->add(self::CASSATION, 'Cour de cassation' . ($date ? ', ' . self::day($date) : '') . ", n° $n", $at, strlen($m[0]), ['number' => $n, 'date' => $date]);
        }
        foreach ($this->matches('~(?<!\w)(?:RG|R\.G\.)\s*(?:n° ?|: ?|no? )*(?<n>\d{2}/\d{4,6})(?!\d)~u') as [$m, $at]) {
            $date = $this->dateNear($at, strlen($m[0]));
            $this->add(self::APPEAL, 'RG n° ' . $m['n'] . ($date ? ', ' . self::day($date) : ''), $at, strlen($m[0]), ['number' => $m['n'], 'date' => $date]);
        }
        $court = "(?<court>CE|CAA|TA|CEDH|(?i:conseil d'[ée]tat|cours? administratives? d'appel|tribunal administratif|cour européenne des droits de l'homme))(?!\p{L})";
        $number = "(?<n>\d{2}[A-Z]{2}\d{5}|\d{5,7}(?:/\d{2})?)(?![\d/-])";
        foreach ($this->matches("~(?<![\p{L}'])$court(?<between>(?:(?!\n\n|;|n° ?\d{2}-\d).){0," . self::BEFORE . "}?)(?:n°s? ?|(?i:req(?:uête)?\.?) (?:n° ?)?)$number~su") as [$m, $at]) {
            $date = self::date($m['between']) ?: $this->dateNear($at, strlen($m[0]), 0); $word = self::line($m['court']);
            $here = match (true) {
                (bool)preg_match('/^(?:CEDH|cour europ)/iu', $word) => [self::OTHER, 'CEDH', ['why' => LawCheck::NO_SOURCE, 'url' => LawCheck::HUDOC]],
                (bool)preg_match('/^(?:TA|tribunal)/iu', $word) => [self::OTHER, 'Tribunal administratif', ['why' => LawCheck::NO_SOURCE]],
                default => [self::ADMIN, preg_match('/^(?:CAA|cour)/iu', $word) ? "Cour administrative d'appel" : "Conseil d'État", ['number' => $m['n'], 'date' => $date]],
            };
            $this->add($here[0], $here[1] . ($date ? ', ' . self::day($date) : '') . ", n° {$m['n']}", $at, strlen($m[0]), $here[2]);
        }
        foreach ($this->matches('~n° ?(?<n>\d{2,4}-\d{1,4}(?:/\d+)*)\s*(?<kind>DC|QPC)\b~u') as [$m, $at]) {
            $date = $this->dateNear($at, strlen($m[0]));
            $this->add(self::CONSTITUTION, "Conseil constitutionnel, n° {$m['n']} {$m['kind']}" . ($date ? ', ' . self::day($date) : ''), $at, strlen($m[0]), ['number' => "{$m['n']} {$m['kind']}", 'date' => $date]);
        }
    }

    // ---- helpers ----

    /** Every match of $re that does not stand inside an article already read, its groups all there ('' when absent). @return iterable<array{0:array,1:int}> */
    private function matches(string $re): iterable
    {
        preg_match_all($re, $this->text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        foreach ($all as $m) {
            $at = $m[0][1];
            foreach ($this->taken as $from => $to) if ($at >= $from && $at < $to) continue 2;
            yield [array_map(fn($g) => (string)$g[0], $m), $at];
        }
    }

    private function add(string $kind, string $label, int $at, int $length, array $more): void
    {
        $id = substr(hash('sha256', $kind . '|' . $label), 0, 16);
        if (isset($this->found[$id])) { $this->found[$id]['count']++; $this->found[$id]['at'] = min($at, $this->found[$id]['at']); return; }
        $this->found[$id] = ['id' => $id, 'kind' => $kind, 'label' => $label, 'quote' => $this->around($at, $length), 'count' => 1, 'at' => $at] + $more;
    }

    /** The words of the document around these bytes, whole words only. */
    private function around(int $at, int $length): string
    {
        $before = mb_substr(substr($this->text, 0, $at), -self::AROUND); $after = mb_substr(substr($this->text, $at + $length), 0, self::AROUND);
        if (mb_strlen($before) === self::AROUND) $before = '…' . preg_replace('/^\S*\s/u', '', $before);
        if (mb_strlen($after) === self::AROUND) $after = preg_replace('/\s\S*$/u', '', $after) . '…';
        return self::line($before . substr($this->text, $at, $length) . $after);
    }

    /** The date a decision is cited with: the last one before its number, in the same reference; or "du …" just after it. */
    private function dateNear(int $at, int $length, int $back = self::BEFORE): ?string
    {
        if (preg_match('~^,?\s*(?:rendue? )?(?:du|le|en date du)?\s*(' . self::DATE . ')~u', substr($this->text, $at + $length, 60), $m)) return self::date($m[1]);
        $before = mb_substr(substr($this->text, 0, $at), -$back);
        if ($back === 0) return null;
        $before = (string)preg_replace('~^.*(?:;|\n\n|\d{2}-\d{2}\.\d{3}|n° ?\d[\w./-]*|RG \d[\d/]*)~su', '', $before); // what comes before belongs to another reference
        return preg_match_all('~' . self::DATE . '~u', $before, $m) ? self::date(end($m[0])) : null;
    }

    /** The first date written in these words, as YYYY-MM-DD; null when there is none or it is no real day. */
    public static function date(string $words): ?string
    {
        if (preg_match('~(\d{1,2})[/.](\d{1,2})[/.](\d{4})~', $words, $m)) [$d, $mo, $y] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        elseif (preg_match('~(\d{1,2})(?:er)?\s+(\p{L}+\.?)\s+(\d{4})~u', $words, $m)) [$d, $mo, $y] = [(int)$m[1], self::MONTHS[mb_strtolower($m[2])] ?? 0, (int)$m[3]];
        else return null;
        return $mo && checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    /** 2022-03-15 as French documents write it: 15/03/2022. */
    public static function day(string $iso): string { return implode('/', array_reverse(explode('-', $iso))); }

    /** The year of a two-digit number: no case and no appeal cited today is of the 2030s. */
    public static function year(int $two): int { return $two + ($two > (int)date('y') + 1 ? 1900 : 2000); }

    /** "L1234-5" as it is usually written: "L. 1234-5". */
    private static function spaced(string $n): string { return (string)preg_replace('/^([A-Z]+)(?=\d)/', '$1. ', $n); }

    private static function line(string $s): string { return trim((string)preg_replace('/\s+/u', ' ', $s)); }
}
