<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.260.0: the French codes as documents cite them. Data only: a code more is a line more.
 *
 * Each line: the name Légifrance gives the code => [the ways it is cited (regular expressions, case ignored), its
 * acronyms (exact capitals), an article of it that certainly exists].
 *
 * That last article is what allows LawCheck to say "not found": the source is asked for it the same way, and as long as
 * it does not answer with it, an article it does not know is only "to check by hand" (a name spelled otherwise at the
 * source, a request it no longer understands). A wrong line here therefore never makes a wrong "not found".
 */
final class LawCodes
{
    public const CODES = [
        'Code civil' => [['c\. ?civ(?:il|\.)'], ['CC'], '1240'],
        'Code de procédure civile' => [['c\. ?(?:pr(?:oc)?\. ?|proc[ée]d(?:ure|\.) )civ(?:ile|\.)', 'nouveau code de procédure civile'], ['CPC', 'NCPC'], '700'],
        'Code pénal' => [['c\. ?p[ée]n(?:al|\.)'], ['CP'], '121-3'],
        'Code de procédure pénale' => [['c\. ?(?:pr(?:oc)?\. ?|proc[ée]d(?:ure|\.) )p[ée]n(?:ale|\.)'], ['CPP'], '1'],
        'Code de commerce' => [['c\. ?(?:de )?com(?:merce|m?\.)'], [], 'L110-1'],
        'Code du travail' => [['c\. ?(?:du )?trav(?:ail|\.)'], ['CT'], 'L1221-1'],
        'Code de la consommation' => [['c\. ?(?:de la )?cons(?:ommation|om\.|o\.)'], [], 'L111-1'],
        'Code monétaire et financier' => [['c\. ?mon(?:ét|et)?\. ?(?:et )?fin(?:anc)?\.'], ['CMF', 'COMOFI'], 'L111-1'],
        'Code de la propriété intellectuelle' => [['c\. ?propr\. ?int(?:ell)?\.'], ['CPI'], 'L111-1'],
        'Code général des impôts' => [[], ['CGI'], '39'],
        'Livre des procédures fiscales' => [[], ['LPF'], 'L10'],
        'Code de la sécurité sociale' => [['c\. ?s[ée]c\. ?soc\.'], ['CSS'], 'L111-1'],
        'Code de la santé publique' => [['c\. ?sant[ée] ?publ?\.'], ['CSP'], 'L1110-1'],
        "Code de la construction et de l'habitation" => [["c\. ?constr\. ?(?:et )?(?:de l')?hab(?:it)?\."], ['CCH'], 'L111-1'],
        "Code de l'urbanisme" => [['c\. ?urb(?:an)?\.'], [], 'L101-1'],
        "Code de l'environnement" => [['c\. ?(?:de l\')?env(?:ir)?\.'], [], 'L110-1'],
        'Code des assurances' => [['c\. ?(?:des )?assur?\.'], [], 'L111-1'],
        "Code des procédures civiles d'exécution" => [["c\. ?pr(?:oc)?\. ?civ\. ?(?:d')?ex(?:[ée]c)?\."], ['CPCE', 'CPCEx'], 'L111-1'],
        'Code de justice administrative' => [['c\. ?just\. ?adm(?:in)?\.'], ['CJA'], 'L1'],
        "Code de l'organisation judiciaire" => [['c\. ?org(?:an)?\. ?jud(?:ic)?\.'], ['COJ'], 'L111-1'],
        "Code de l'entrée et du séjour des étrangers et du droit d'asile" => [[], ['CESEDA', 'Ceseda'], 'L110-1'],
        'Code général des collectivités territoriales' => [[], ['CGCT'], 'L1111-1'],
        'Code général de la propriété des personnes publiques' => [[], ['CG3P', 'CGPPP'], 'L1'],
        'Code général de la fonction publique' => [[], ['CGFP'], 'L1'],
        'Code des relations entre le public et l\'administration' => [[], ['CRPA'], 'L100-1'],
        'Code de la commande publique' => [[], ['CCP'], 'L1'],
        "Code de l'action sociale et des familles" => [[], ['CASF'], 'L113-1'],
        "Code de l'expropriation pour cause d'utilité publique" => [["code de l'expropriation"], [], 'L1'],
        'Code rural et de la pêche maritime' => [['code rural', 'c\. ?rur(?:al|\.)'], ['CRPM'], 'L111-1'],
        'Code de la justice pénale des mineurs' => [[], ['CJPM'], 'L11-1'],
        'Code de la sécurité intérieure' => [[], ['CSI'], 'L111-1'],
        'Code des postes et des communications électroniques' => [[], [], 'L32'],
        'Code de la route' => [['c\. ?(?:de la )?route'], [], 'L110-1'],
        "Code de l'éducation" => [['c\. ?(?:de l\')?[ée]duc\.'], [], 'L111-1'],
        'Code électoral' => [['c\. ?[ée]lect\.'], [], 'L1'],
        'Code des douanes' => [['c\. ?(?:des )?douanes'], [], '1'],
        'Code des transports' => [['c\. ?(?:des )?transp\.'], [], 'L1000-1'],
        'Code du tourisme' => [[], [], 'L111-1'],
        'Code du sport' => [[], [], 'L100-1'],
        'Code du patrimoine' => [[], [], 'L1'],
        "Code de l'énergie" => [[], [], 'L100-1'],
        'Code de la mutualité' => [[], [], 'L111-1'],
        'Code de la voirie routière' => [[], [], 'L111-1'],
        'Code de la défense' => [[], [], 'L1111-1'],
        'Code de la recherche' => [[], [], 'L111-1'],
        'Code des juridictions financières' => [[], ['CJF'], 'L111-1'],
        "Code de l'artisanat" => [[], [], 'L111-1'],
        "Code du cinéma et de l'image animée" => [[], [], 'L111-1'],
        'Code forestier' => [[], [], 'L111-1'],
        'Code pénitentiaire' => [[], [], 'L1'],
    ];

    /** Every way to cite a code, as one regular expression (each alternative without a capture). */
    public static function pattern(): string
    {
        static $re = null;
        if ($re !== null) return $re;
        $words = $acronyms = [];
        foreach (self::CODES as $name => [$ways, $short]) {
            array_push($words, preg_quote($name, '~'), ...$ways);
            array_push($acronyms, ...$short);
        }
        $longest = fn(string $a, string $b) => strlen($b) <=> strlen($a); // "code de procédure civile" before a shorter one that starts it
        usort($words, $longest); usort($acronyms, $longest);
        return $re = '(?:(?i:' . implode('|', $words) . ')|(?:' . implode('|', $acronyms) . ')(?![\w-]))';
    }

    /** The code's name at the source for a citation pattern() found; null when it is none of them. */
    public static function named(string $cited): ?string
    {
        $cited = trim($cited);
        foreach (self::CODES as $name => [$ways, $short]) {
            if (in_array($cited, $short, true)) return $name;
            foreach ([preg_quote($name, '~'), ...$ways] as $way) if (preg_match("~^(?:$way)$~iu", $cited)) return $name;
        }
        return null;
    }

    /** An article of this code that certainly exists. */
    public static function proof(string $name): string { return self::CODES[$name][2]; }

    /** "L. 1234-5", "L.1234-5" and "l 1234-5" are one article: "L1234-5"; "4 BIS" is "4 bis". */
    public static function number(string $n): string
    {
        $n = trim((string)preg_replace('/\s+/u', ' ', $n));
        $n = (string)preg_replace_callback('/^(LO|LP|L|R|D|A)\s?\.?\s?\*?\s?(?=\d)/iu', fn($m) => mb_strtoupper($m[1]), $n);
        return (string)preg_replace_callback('/\b(bis|ter|quater|quinquies|sexies|septies|octies|nonies|decies)\b/iu', fn($m) => mb_strtolower($m[1]), $n);
    }
}
