<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.257.0 (docs/design/house-rules.md): the AI an assistant is given ready to use, so that its person has nothing to set up. Three
 * places give one, the first that has it wins:
 *
 * 1. the contract: « ai_pack », one of the packs of this server (settings.ai_packs), chosen by the administrator or a client's file.
 *    A file only names it: a key is never in a file;
 * 2. the firm: its manager brought its own AI from their page (clients.<slug>.ai);
 * 3. the server's European provider (settings.eu_provider), as before: a starting point, the person may choose another.
 *
 * With 1 or 2 the AI is the house's: the rule « ai » goes with it (FleetRules), the person's own keys and accounts are not used.
 */
final class FleetAi
{
    /** How the audio is transcribed: as the assistant finds best, by the pack's own provider, on this server, or not at all. */
    public const TRANSCRIPTION = ['auto', 'provider', 'server', 'off'];
    /** The providers outside the European list that take a key: their variables in the container. */
    private const OTHERS = ['anthropic' => ['key' => 'ANTHROPIC_API_KEY'], 'openai' => ['key' => 'OPENAI_API_KEY', 'url' => 'OPENAI_BASE_URL']];
    private const MODELS = ['fast' => 'TALIXIO_MODEL_FAST', 'standard' => 'TALIXIO_MODEL', 'deep' => 'TALIXIO_MODEL_DEEP'];
    private const PACKS_MAX = 30;

    /** @return string[] the providers a pack or a firm can have */
    public static function providers(): array { return [...array_keys(Sovereign::SERVICES), ...array_keys(self::OTHERS)]; }

    /** An AI as the admin page or a manager gives it, checked. A key left empty keeps the one there, at the same address only. */
    public static function check(array $d, array $was = []): array
    {
        $text = function (string $k, int $max) use ($d): string {
            $v = $d[$k] ?? '';
            if (!is_string($v) || mb_strlen($v) > $max || preg_match('/[\x00-\x1f\x7f]/', $v)) throw new \InvalidArgumentException("$k: a text of $max characters at most");
            return trim($v);
        };
        $out = ['name' => $text('name', 60), 'provider' => $text('provider', 20), 'url' => rtrim($text('url', 300), '/'), 'key' => $text('key', 400), 'transcription' => $text('transcription', 20) ?: 'auto', 'transcription_model' => $text('transcription_model', 120)];
        if (!in_array($out['provider'], self::providers(), true)) throw new \InvalidArgumentException('provider: one of ' . implode(', ', self::providers()));
        $euro = Sovereign::SERVICES[$out['provider']] ?? null;
        if ($out['url'] !== '' && !preg_match('#^https://\S{4,300}$#', $out['url'])) throw new \InvalidArgumentException('The provider\'s address starts with https://.');
        if ($out['url'] === '' && $euro && $euro['url'] === '') throw new \InvalidArgumentException('Paste the address shown in the provider\'s dashboard.');
        if ($out['provider'] === 'anthropic') $out['url'] = '';
        if ($out['key'] === '' && ($was['provider'] ?? '') === $out['provider'] && ($was['url'] ?? '') === $out['url']) $out['key'] = (string)($was['key'] ?? '');
        if ($out['key'] === '' && ($euro['key'] ?? true)) throw new \InvalidArgumentException('Paste the API key.');
        if (!in_array($out['transcription'], self::TRANSCRIPTION, true)) throw new \InvalidArgumentException('transcription: one of ' . implode(', ', self::TRANSCRIPTION));
        if ($out['provider'] === 'anthropic' && $out['transcription'] === 'provider') throw new \InvalidArgumentException('This provider does not transcribe: choose this server.');
        $models = $d['models'] ?? [];
        foreach (array_keys(self::MODELS) as $tier) {
            $m = is_array($models) && is_string($models[$tier] ?? '') ? trim($models[$tier] ?? '') : '-!';
            if ($m !== '' && !preg_match('#^[\w.:/@+-]{1,120}$#u', $m)) throw new \InvalidArgumentException("models.$tier: the name of a model, or nothing");
            $out['models'][$tier] = $m;
        }
        return $out;
    }

    /** The packs with one more, changed ($d) or removed (null). One in use is not removed. */
    public static function withPack(array $s, string $id, ?array $d): array
    {
        $packs = $s['settings']['ai_packs'] ?? [];
        if (!preg_match('/^[a-z][a-z0-9-]{1,29}$/D', $id)) throw new \InvalidArgumentException('The identifier of a pack is 2 to 30 lower-case letters, digits or dashes, starting with a letter.');
        if ($d === null) {
            $by = [...array_keys(array_filter($s['instances'], fn($i) => ($i['ai_pack'] ?? '') === $id)), ...array_keys(array_filter($s['clients'] ?? [], fn($c) => ($c['offer']['ai_pack'] ?? '') === $id))];
            if ($by) throw new \InvalidArgumentException('This pack is in use (' . implode(', ', array_slice(array_unique($by), 0, 5)) . '): give them another one first.');
            unset($packs[$id]);
            return $packs;
        }
        if (!isset($packs[$id]) && count($packs) >= self::PACKS_MAX) throw new \InvalidArgumentException(self::PACKS_MAX . ' packs at most.');
        $pack = self::check($d, $packs[$id] ?? []);
        if ($pack['name'] === '') throw new \InvalidArgumentException('Give the pack a name.');
        self::allowed($s, $pack);
        return [$id => $pack] + $packs;
    }

    /** A pack that exists here, and that the Europe lock lets through. '' = none. */
    public static function known(array $s, string $id): string
    {
        if ($id === '') return '';
        $pack = $s['settings']['ai_packs'][$id] ?? throw new \InvalidArgumentException("No AI pack \"$id\" on this server (" . (implode(', ', array_keys($s['settings']['ai_packs'] ?? [])) ?: 'none yet: Settings, AI packs') . ').');
        self::allowed($s, $pack);
        return $id;
    }

    /** With the server's Europe lock, another provider's assistants would be left without a model. */
    public static function allowed(array $s, array $ai): void
    {
        if (!empty($s['settings']['eu_only']) && !isset(Sovereign::SERVICES[$ai['provider']])) throw new \InvalidArgumentException('This server only allows AI in Europe: choose a European provider.');
    }

    /** The AI given to $id with who gives it: ['from' => 'contract' | 'firm', ...], null when it is the server's usual one or none. */
    public static function of(array $s, string $id): ?array
    {
        $i = $s['instances'][$id];
        if (($pack = $s['settings']['ai_packs'][$i['ai_pack'] ?? ''] ?? null) !== null) return ['from' => 'contract'] + $pack;
        $own = $s['clients'][$i['client'] ?? '']['ai'] ?? null;
        return $own ? ['from' => 'firm'] + $own : null;
    }

    /** May the firm of $id bring its own AI? Not over the contract's pack, nor where the server decided that its own is used. */
    public static function firmMay(array $s, string $id): bool
    {
        return (self::of($s, $id)['from'] ?? '') !== 'contract' && !(isset(FleetRules::above($s, $id)['ai']) && ($s['settings']['eu_provider'] ?? '') !== '');
    }

    /** What the container of $id is given for its AI. @return string[] */
    public static function env(array $s, string $id): array
    {
        $set = $s['settings']; $ai = self::of($s, $id); $env = [];
        if ($ai === null) { // a European AI provider for everyone, unless a person picks another in their Settings
            if ($set['eu_provider'] !== '') {
                array_push($env, 'TALIXIO_PROVIDER=sovereign', 'TALIXIO_SOVEREIGN=' . $set['eu_provider'], 'TALIXIO_SOVEREIGN_ONLY=' . ($set['eu_only'] ? '1' : '0'));
                if ($set['eu_key'] !== '') $env[] = 'TALIXIO_SOVEREIGN_KEY=' . $set['eu_key'];
                if ($set['eu_url'] !== '') $env[] = 'TALIXIO_SOVEREIGN_URL=' . $set['eu_url'];
            } elseif (!empty($set['eu_only'])) $env[] = 'TALIXIO_SOVEREIGN_ONLY=1';
            return $env;
        }
        $euro = isset(Sovereign::SERVICES[$ai['provider']]);
        $names = $euro ? ['key' => 'TALIXIO_SOVEREIGN_KEY', 'url' => 'TALIXIO_SOVEREIGN_URL'] : self::OTHERS[$ai['provider']];
        $env[] = 'TALIXIO_PROVIDER=' . ($euro ? 'sovereign' : $ai['provider']);
        if ($euro) $env[] = 'TALIXIO_SOVEREIGN=' . $ai['provider'];
        if (!empty($set['eu_only'])) $env[] = 'TALIXIO_SOVEREIGN_ONLY=1';
        foreach ($names as $k => $name) if (($ai[$k] ?? '') !== '') $env[] = "$name={$ai[$k]}";
        foreach (self::MODELS as $tier => $name) if (($ai['models'][$tier] ?? '') !== '') $env[] = "$name={$ai['models'][$tier]}";
        $how = ['provider' => $euro ? 'sovereign' : $ai['provider'], 'server' => 'local', 'off' => 'off'][$ai['transcription'] ?? 'auto'] ?? '';
        if ($how !== '') $env[] = "TALIXIO_TRANSCRIBE=$how";
        if (($ai['transcription_model'] ?? '') !== '') $env[] = 'TALIXIO_TRANSCRIBE_MODEL=' . $ai['transcription_model'];
        return $env;
    }

    /** An AI as a page shows it: its key only says whether it is there. */
    public static function shown(array $ai): array { return ['key' => ($ai['key'] ?? '') !== ''] + $ai; }

    /** Its provider's name, as people know it. */
    public static function label(array $ai): string
    {
        return Sovereign::SERVICES[$ai['provider']]['name'] ?? ($ai['provider'] === 'anthropic' ? 'Claude' : ((string)parse_url($ai['url'] ?? '', PHP_URL_HOST) ?: 'OpenAI'));
    }
}
