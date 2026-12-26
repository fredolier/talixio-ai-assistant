<?php
declare(strict_types=1);
namespace Talixio;

/**
 * « Mets à jour la flotte », « la flotte est-elle à jour ? » (1.281.0): read and answered without a model, which has no way to
 * update the team. The person's own words ask for it; the team's machine installs the latest published version, nothing else.
 */
final class TeamUpdateAsk
{
    private const TEAM = "(?:(?:la|ma|the|my)\\s+)?(?:flotte|fleet|(?:mon |l')?équipe d'agents|agent team)(?:\\s+talixio)?";
    private const VERSION = '(?:\s+(?:en|à|vers|to|dans)\s+(?:la\s+)?(?:version\s+)?v?(?<version>\d+\.\d+(?:\.\d+)?))?';
    private const NOW = "(?:[\\s,]+(?:maintenant|tout de suite|dès maintenant|now|s'il te plaît|stp|please))*";
    private const ANYWAY = '(?<anyway>\s+(?:quand même|malgré tout|anyway))?';
    private const NEWS = '(?:une\s+|la\s+|a\s+|an\s+)?(?:nouvelle version|mise à jour|dernière version|new version|update)';

    public function __construct(private readonly App $app) {}

    /** @return array{do:'update'|'look', version:string, anyway:bool}|null */
    public static function parse(string $text): ?array
    {
        $t = CodeSessionAsk::plain($text);
        $start = '/^' . CodeSessionAsk::ASIDE . CodeSessionAsk::POLITE;
        $end = self::VERSION . self::ANYWAY . self::NOW . '$/iu';
        $of = '\s+(?:de|pour|of|for)\s+' . self::TEAM;
        foreach ([
            '(?:mets|met|mettre|mettez|remets)(?:-moi)?\s+(?:à jour\s+' . self::TEAM . '|' . self::TEAM . '\s+à jour)',
            '(?:lance|lancer|fais|faire|installe|installer|run|install)(?:-moi)?\s+' . self::NEWS . $of,
            '(?:update|upgrade)\s+' . self::TEAM,
        ] as $asked) if (preg_match($start . $asked . $end, $t, $m)) return ['do' => 'update', 'version' => $m['version'] ?? '', 'anyway' => ($m['anyway'] ?? '') !== ''];
        foreach ([
            "(?:est-ce qu'|(?:vérifie|regarde|cherche|check|see)\\s+(?:s'|if\\s+))?(?:il\\s+)?(?:y a(?:-t-il)?|there is|is there)\\s+" . self::NEWS . $of,
            '(?:vérifie|regarde|cherche|check|look for)\s+' . self::NEWS . $of,
            '(?:est-ce que\s+)?' . self::TEAM . '\s+est(?:-elle)?\s+à jour',
            'is\s+' . self::TEAM . '\s+up to date',
            '(?:quelle est la version|(?:en |à )?quelle version|which version|what version)(?:\s+(?:de|est|of|is))?\s+' . self::TEAM . '(?:\s+(?:on|tourne))?',
        ] as $asked) if (preg_match('/^' . CodeSessionAsk::ASIDE . $asked . self::NOW . '$/iu', $t)) return ['do' => 'look', 'version' => '', 'anyway' => false];
        return null;
    }

    /** Does it, and says what is going to happen. */
    public function answer(string $do, string $version = '', bool $anyway = false): string
    {
        $team = $this->app->team();
        try { $u = $team->update(); }
        catch (\RuntimeException $e) { return $e->getMessage(); }
        if (!$u['supported']) return $this->t('The team is updated by hand on its machine (sudo fleet-update). From its version 0.66.0 it can be done from here.');
        if ($u['mode'] === 'off') return $this->t('Version {v}. To update it from here, someone allows it once on its machine: sudo fleet-auto button (you press) or sudo fleet-auto auto (by itself when nothing runs).', ['v' => $u['version']]);
        if ($u['asked'] || ($u['last']['state'] ?? '') === 'running') return $this->t('Update under way. The team stops answering for a few minutes, then comes back.');
        if ($u['available'] === '') return $this->looked($team, $u);
        $out = $this->t('Version {v} is out; the team is on {now}.', ['v' => $u['available'], 'now' => $u['version']]);
        if ($do === 'look') return $out . ' ' . $this->coming($u);
        // the machine takes the latest one and no other: another version named is not what would be installed
        if ($version !== '' && !str_starts_with($u['available'] . '.', "$version.")) return $out . ' ' . $this->t('Only the latest version can be installed: nothing was asked for.');
        // set aside by the person, perhaps because nobody published it: they may have forgotten, and the page is not in front of them
        if (!$anyway && ($u['last']['state'] ?? '') === 'held' && $u['last']['to'] === $u['available'])
            return $this->t('You set version {v} aside. To install it all the same, say « update the fleet anyway ».', ['v' => $u['available']]);
        try { $team->askUpdate(); }
        catch (\RuntimeException $e) { return $e->getMessage(); }
        $team->followUpdate();
        return $this->t('I asked your agent team to move to version {v}. It stops answering for a few minutes; I will tell you how it went.', ['v' => $u['available']]);
    }

    /** The buttons of the notification that announces a version (1.283.0). Each names it: pressed days later, it acts on that one or on nothing. */
    public static function buttons(App $app, string $version): array
    {
        $failed = I18n::t($app, 'Nothing was done: open the app to answer.');
        return array_map(fn($do, $title) => WebPush::button($do, I18n::t($app, $title), 'api/team/update/answer', ['do' => $do, 'version' => $version], $failed),
            ['install', 'stop'], ['Install now', 'Do not install it']);
    }

    /** One of them pressed. */
    public function pressed(string $do, string $version): string
    {
        if (!in_array($do, ['install', 'stop'], true) || $version === '') throw new \InvalidArgumentException('unknown answer');
        if ($do === 'install') return $this->answer('update', $version, true);
        $team = $this->app->team();
        $u = $team->update();
        if (!$u['supported'] || $u['planned_at'] === 0 || $u['planned'] !== $version) return $this->t('Version {v} is no longer the one that is coming: nothing was changed.', ['v' => $version]);
        $team->holdUpdate();
        return $this->t('Stopped. It will not be installed by itself.');
    }

    /** Nothing newer is known: its machine looks again, when it may. */
    private function looked(AgentNetwork $team, array $u): string
    {
        $latest = $this->t('Version {v}, the latest one.', ['v' => $u['version']]);
        if (!$u['can_check']) return $latest;
        try { $team->checkUpdate(); }
        catch (\RuntimeException) { return $latest; }
        return $this->t('No version newer than {v} is known. Its machine is looking again now: ask me again in a minute.', ['v' => $u['version']]);
    }

    private function coming(array $u): string
    {
        if ($u['planned_at'] === 0) return $this->t('Say « update the fleet » to install it.');
        return $this->t('Version {v} installs itself from {time}, once nothing runs. Say « update the fleet » to have the latest one now.', ['v' => $u['planned'], 'time' => date('d/m H:i', $u['planned_at'])]);
    }

    private function t(string $text, array $vars = []): string { return I18n::t($this->app, $text, $vars); }
}
