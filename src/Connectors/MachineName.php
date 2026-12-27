<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Which machine a voice meant. Dictation writes « ta Lexio Tolibar » for talixio-dolibarr-109: names are compared without their
 * number, and without the first word when several machines share it. What is found is always said back before anything is done.
 */
final class MachineName
{
    /** Above this share of wrong letters, it is another name. */
    private const FAR = 0.34;
    /** The best name must be this much closer than the next one to be taken alone. */
    private const LEAD = 0.12;
    private const MAX = 3;

    /**
     * The machine meant, alone; or up to three it may be, the closest first; or none.
     * @param list<string> $names @return list<string>
     */
    public static function closest(string $said, array $names): array
    {
        $want = self::key($said);
        if ($want === '') return [];
        $same = array_values(array_filter($names, fn($n) => self::key($n) === $want));
        if ($same) return array_slice($same, 0, self::MAX);
        $shared = array_filter(array_count_values(array_map(self::first(...), $names)), fn($n) => $n > 1);
        $far = [];
        foreach ($names as $name) {
            // web2 is not web1 badly heard: a number that was said is the machine's
            if (preg_match('/\d/', $want) && !str_contains(self::key($name), (string)preg_replace('/\D+/', '', $want))) continue;
            $far[$name] = min(array_map(fn($form) => self::distance($want, $form), self::forms($name, isset($shared[self::first($name)]))));
        }
        $far = array_filter($far, fn($d) => $d <= self::FAR);
        asort($far);
        $near = array_map('strval', array_keys($far));
        if (count($near) > 1 && $far[$near[1]] - $far[$near[0]] >= self::LEAD) return [$near[0]];
        return array_slice($near, 0, self::MAX);
    }

    /** @return list<string> the ways a name is said: whole, without its number, without the word it shares with others */
    private static function forms(string $name, bool $shared): array
    {
        $bare = (string)preg_replace('/[-_.]\d+$/', '', $name);
        $forms = [$name, $bare];
        if ($shared) array_push($forms, self::rest($name), self::rest($bare));
        return array_values(array_unique(array_filter(array_map(self::key(...), $forms)))) ?: [self::key($name)];
    }

    private static function first(string $name): string { return self::key(preg_split('/[-_.]/', $name)[0]); }

    private static function rest(string $name): string { return (string)preg_replace('/^[^-_.]*[-_.]?/', '', $name); }

    private static function distance(string $a, string $b): float
    {
        return $a === '' || $b === '' ? 1.0 : levenshtein(substr($a, 0, 255), substr($b, 0, 255)) / max(strlen($a), strlen($b));
    }

    private static function key(string $name): string { return (string)preg_replace('/[^a-z0-9]+/', '', Goals::fold($name)); }
}
