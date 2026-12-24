<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.257.0 (docs/design/house-rules.md): what is decided for the assistants of this server and of each firm, and what their containers
 * are given for it. Three voices, added up by HouseRules::merged(), so that none loosens what another decided:
 *
 * - the server's (settings.rules): everyone here;
 * - the contract's (instances.<id>.rules, from the offer of a client's file or the admin page): one person;
 * - the firm's own (clients.<slug>.rules, by its manager from their page): its people, themselves included.
 *
 * The French law account (PISTE) is here too: one for the whole server or for a firm, so that nobody has to open their own.
 */
final class FleetRules
{
    private const LAW = ['id' => 'TALIXIO_PISTE_CLIENT_ID', 'secret' => 'TALIXIO_PISTE_CLIENT_SECRET'];

    /** The rules in force for $id. « ai » goes with an AI given ready to use, and never without one: nobody is left without a model. */
    public static function of(array $s, string $id): array
    {
        $rules = self::asked($s, $id);
        if (FleetAi::of($s, $id) !== null) return HouseRules::merged($rules, ['ai' => true]);
        if (self::withoutAi($s, $rules)) unset($rules['ai']);
        return $rules;
    }

    private static function asked(array $s, string $id): array
    {
        return HouseRules::merged(self::above($s, $id), $s['clients'][$s['instances'][$id]['client'] ?? '']['rules'] ?? []);
    }

    /** What the firm's manager cannot lift: the server's rules and the contract's. */
    public static function above(array $s, string $id): array { return HouseRules::merged($s['settings']['rules'] ?? [], $s['instances'][$id]['rules'] ?? []); }

    private static function withoutAi(array $s, array $rules): bool { return isset($rules['ai']) && ($s['settings']['eu_provider'] ?? '') === ''; }

    /** Why a rule asked for does not hold yet, '' when nothing is missing. */
    public static function missing(array $s, string $id): string
    {
        return FleetAi::of($s, $id) === null && self::withoutAi($s, self::asked($s, $id)) ? "$id: the AI is not closed yet, no AI is given to this person (an AI pack, or the server's European provider)." : '';
    }

    /** What the container of $id is given: [its environment, the settings its person cannot change]. */
    public static function env(array $s, string $id): array
    {
        $env = []; $locked = [];
        if ($rules = self::of($s, $id)) $env[] = 'TALIXIO_RULES=' . HouseRules::written($rules);
        if ($law = self::law($s, $s['instances'][$id]['client'] ?? '')) foreach (self::LAW as $k => $name) { $env[] = "$name={$law[$k]}"; $locked[] = $name; }
        return [$env, $locked];
    }

    /** The law account of a client's people: the firm's own, else the server's. @return array{id?:string,secret?:string} */
    public static function law(array $s, string $client): array
    {
        return ($s['clients'][$client]['law'] ?? []) ?: ($s['settings']['law'] ?? []);
    }

    /** A law account as it is given, checked; both empty: none. A secret left empty keeps the one of the same account. */
    public static function checkLaw(array $d, array $was = []): array
    {
        $out = [];
        foreach (array_keys(self::LAW) as $k) {
            $v = $d[$k] ?? '';
            if (!is_string($v) || !preg_match('/^[\x21-\x7e]{0,200}$/D', $v = trim($v))) throw new \InvalidArgumentException('Paste the client ID and the client secret of your PISTE application.');
            $out[$k] = $v;
        }
        if ($out['id'] === '') return [];
        if ($out['secret'] === '' && ($was['id'] ?? '') === $out['id']) $out['secret'] = (string)($was['secret'] ?? '');
        return $out['secret'] !== '' ? $out : throw new \InvalidArgumentException('Paste the client ID and the client secret of your PISTE application.');
    }

    /** The rules as the pages list them: identifier, words, kind. */
    public static function catalog(): array
    {
        return array_map(fn(string $id, array $r) => ['id' => $id, 'name' => $r[0], 'about' => $r[1], 'kind' => $r[2]], array_keys(HouseRules::RULES), HouseRules::RULES);
    }
}
