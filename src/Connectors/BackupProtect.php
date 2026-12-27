<?php
declare(strict_types=1);
namespace Talixio;

/**
 * « ajoute web1 à la sauvegarde » (1.306.0): a machine that is in no backup yet, from the sentence to the proof that its first copy
 * succeeded. talixio-cli does the work (its action `backup-protect`, talixio-debian docs/backup-protect.md): it reads the machine, says
 * what would be saved and what would not, and after the person's « oui » adds it. The right to add a machine stays on the backup
 * server; this assistant holds no part of it.
 */
final class BackupProtect
{
    public const ACTION = 'backup-protect';
    /** Seconds between two looks at the first copies under way. */
    public const FOLLOW_EVERY = 60;
    /** A first copy that has not ended by then is told as such, and no longer watched. */
    private const GIVE_UP = 86400;
    private const PENDING = 'infra.first_copies';
    private const MAX_PENDING = 20;
    private const MAX_WHY = 300;
    /** What a sentence names when it is not a machine: those go to the library, or to the model. */
    private const NOT_MACHINES = '(?:ce|cet|cette|ces|ça|ceci|cela|tout|tous|toutes|un|une|des|mes|mon|ma|this|that|these|all|everything|my|a|an)';
    private const THINGS = '(?:fichiers?|documents?|notes?|dossiers?|conversations?|bibliothèque|photos?|images?|mails?|contacts?|files?|folders?|library|photos|pictures|emails?)';
    /** talixio-cli's words for what it does not copy whole (its ProtectionPlan), said in the person's language. */
    private const UNCOVERED = [
        '/^MariaDB: /' => 'MariaDB, which does not answer',
        '/^PostgreSQL: /' => 'PostgreSQL',
        '/^the database in the Docker container (?<name>\S+): /' => 'the database in the Docker container {name}',
        '/^the (?:MariaDB|SQLite) database "(?<name>.+)": /' => 'the database {name}',
        '/^the (?:MariaDB|SQLite) databases: there are (?<name>\d+)/' => '{name} databases, too many to be chosen alone',
    ];
    /** Its refusals a person can do something about. */
    private const REFUSALS = [
        '/adding a machine is not set up here/' => 'The backups do not take new machines from here yet: the backup server has to allow it first (« Adding a machine to the backups », in the help).',
        '/^\S+ does not answer/' => '{machine} does not answer: it is off, or the console does not reach it.',
        '/^\S+ does not reach the backup server/' => '{machine} does not reach the backup server: its address has to be let in there first, and that is yours to agree to.',
        '/takes signed changes only/' => '{machine} only takes changes signed with your fingerprint: add it from the console.',
        '/is not in the apt repositories/' => '{machine} does not have Talixio\'s packages yet: it has to be taken in from the console first.',
    ];

    public function __construct(private readonly App $app) {}

    /**
     * « ajoute web1 à la sauvegarde », « protège la machine web1 », « add web1 to the backups », optionally « du parc client-a ».
     * @return ?array{machine: string, fleet: string}
     */
    public static function parse(string $text): ?array
    {
        $t = self::plain($text);
        $fleet = '';
        if (preg_match('/^(.*?) (?:du|sur le|dans le) parc ([a-z0-9][a-z0-9_-]{0,31})$/u', $t, $m)) [, $t, $fleet] = $m;
        $machine = '(?:(?:la machine|le serveur|le conteneur|la vm|the machine|the server|the container|machine|server) )';
        $name = '([\p{L}0-9][\p{L}0-9 ._-]{1,62}?)';
        if (!preg_match("/^(?:r?ajoute[rsz]?|mets|mettre|inclus|inclure|intègre[rz]?)(?:-moi)? $machine?$name (?:à la|à ma|aux|dans la|dans les|dans mes|en) sauvegardes?$/u", $t, $m)
            && !preg_match("/^(?:sauvegarde[rz]?|protège[rz]?|protéger|back up|protect) $machine$name$/u", $t, $m)
            && !preg_match("/^(?:add|put|include) $machine?$name (?:to|in|into) (?:the |my )?backups?$/u", $t, $m)) return null;
        $said = trim($m[1]);
        return self::notAMachine($said) ? null : ['machine' => $said, 'fleet' => $fleet];
    }

    /** What was asked, without the way it was asked: small letters, no « Talia, », « tu peux », « s'il te plaît » nor final « ? ». */
    public static function plain(string $text): string
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", mb_strtolower(trim($text)))));
        $t = (string)preg_replace('/^(?:(?:talia|tiens|dis|ok|please|s\'il te plaît|est-ce que)[\s,]+)*(?:(?:tu peux|peux-tu|peux tu|pourrais-tu|can you|could you)\s+)?/u', '', $t);
        return (string)preg_replace('/[\s,]+(?:s\'il te plaît|stp|please|merci)$/u', '', $t);
    }

    /** « ce fichier », « tout », « le dossier Clients »: named beside a backup, and no machine. */
    public static function notAMachine(string $said): bool
    {
        $first = '(?:(?:le|la|les|the) )?';
        return preg_match('/^' . self::NOT_MACHINES . '(?:\s|$)/u', $said) || preg_match("/^$first" . self::THINGS . '(?:\s|$)/u', $said);
    }

    /** The machine found, what would be saved said aloud, and one approval request that « oui » carries out. Nothing runs before it. */
    public function spoken(array $ask, bool $names): string
    {
        if (!$names) return $this->t('This conversation may not name machines: ask me in the app.');
        $infra = $this->app->infra();
        $fleets = $infra->acting($ask['fleet']);
        if (!$fleets) return $this->t('Actions on the machines are not connected: set the talixio-cli address and an operator token in Settings → Connected accounts → Infrastructure.');
        $in = [];
        try {
            foreach ($fleets as $fleet) foreach ($infra->read($fleet, '/api/v1/hosts') as $h) if (is_array($h) && is_string($h['name'] ?? null)) $in[$h['name']][] = $fleet;
        } catch (PrivacyBlocked $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return $this->t('Your machines could not be read: {why}', ['why' => $e->getMessage()]);
        }
        $fits = MachineName::closest($ask['machine'], array_map('strval', array_keys($in)));
        if (!$fits) return $this->t('I know no machine named « {name} ». A new machine is first declared in the console.', ['name' => $ask['machine']]);
        if (count($fits) > 1) return $this->t('Which machine: {list}? Say « ajoute », its name, « à la sauvegarde ».', ['list' => implode(', ', $fits)]);
        [$machine] = $fits;
        if (count($in[$machine]) > 1) return $this->t('{machine} is in several fleets: {list}. Say which: « du parc » and its name.', ['machine' => $machine, 'list' => implode(', ', $in[$machine])]);
        return $this->prepare($machine, $in[$machine][0]);
    }

    private function prepare(string $machine, string $fleet): string
    {
        $plan = $this->app->infra()->simulate(self::ACTION, $machine, '', '', $fleet);
        if (is_string($plan)) return $this->notAdded($machine, (string)preg_replace('/^error: (?:talixio-cli: )?/', '', $plan));
        $h = $plan['hosts'][$machine] ?? [];
        if (empty($h['reachable'])) return $this->notAdded($machine, (string)($h['error'] ?? 'does not answer'));
        if (!empty($h['protection']['known']) || $plan['changes'] === 0) return $this->t('{machine} is already in the backups.', ['machine' => $machine]);
        $asked = $this->app->tools->run('infra_execute', ['plan' => $plan['id']]);
        if (!preg_match('/request #(\d+)/', $asked, $m)) return $this->notAdded($machine, (string)preg_replace('/^error: /', '', $asked));
        return $this->t('I found {machine}.', ['machine' => $machine]) . ' ' . $this->contents((array)($h['protection'] ?? [])) . ' '
            . $this->t('Nothing is changed yet. Say « oui » to add it (request #{id}, valid one hour).', ['id' => (int)$m[1]]);
    }

    /** What would be saved and, above all, what would not. @param array<string, mixed> $p talixio-cli's `protection` */
    private function contents(array $p): string
    {
        $strings = fn(string $key): array => array_values(array_filter((array)($p[$key] ?? []), 'is_string'));
        $out = [$this->t('To save: {size}, {when}.', ['size' => $this->size((int)($p['bytes'] ?? 0)), 'when' => $this->when($p['schedule'] ?? null)])];
        if ($bases = $strings('databases')) $out[] = $this->t('Databases copied whole: {list}.', ['list' => implode(', ', array_map(basename(...), $bases))]);
        if ($left = $strings('uncovered')) $out[] = $this->t('Careful, NOT copied whole: {list}.', ['list' => implode(', ', array_map($this->uncovered(...), $left))]);
        if (!empty($p['no_database'])) $out[] = $this->t('I found no database on it: if its application keeps one on another machine, that one is to be added too.');
        $out[] = $this->t('The first copy starts right away.');
        return implode(' ', $out);
    }

    private function uncovered(string $what): string
    {
        foreach (self::UNCOVERED as $form => $said) if (preg_match($form, $what, $m)) return $this->t($said, ['name' => $m['name'] ?? '']);
        return $what;
    }

    private function notAdded(string $machine, string $why): string
    {
        foreach (self::REFUSALS as $form => $said) if (preg_match($form, $why)) return $this->t($said, ['machine' => $machine]) . ' ' . $this->t('Nothing was changed.');
        return $this->t('{machine} was not added to the backups: {why}', ['machine' => $machine, 'why' => mb_substr($why, 0, self::MAX_WHY)]);
    }

    /** What the person approves, in the request and read back after « oui ». @param array<string, array> $hosts the plan's machines */
    public function approval(array $hosts): string
    {
        $out = [];
        foreach ($hosts as $name => $h) if (!empty($h['changes'])) $out[] = $this->t('Add {machine} to the backups (its agent is installed on it)', ['machine' => (string)$name]) . '. ' . $this->contents((array)($h['protection'] ?? []));
        return implode("\n", $out);
    }

    /** After the « oui »: how it went, and the first copies to follow. @param array<string, array> $hosts talixio-cli's answer */
    public function carriedOut(array $hosts, string $fleet): string
    {
        $out = [];
        foreach ($hosts as $name => $h) {
            $name = (string)$name;
            if (($h['outcome'] ?? '') !== 'done') { $out[] = $this->t('{machine} is NOT saved yet: {why}', ['machine' => $name, 'why' => $this->why($name, (string)($h['detail'] ?? '?'))]); continue; }
            $this->keep([...$this->pending(), ['machine' => $name, 'fleet' => $fleet, 'run' => (string)($h['first_run'] ?? ''), 'since' => time()]]);
            $out[] = $this->t('{machine} is in the backups. Its first copy is under way: I will tell you how it ends.', ['machine' => $name]);
        }
        return implode("\n", $out) ?: 'error: talixio-cli carried nothing out.';
    }

    private function why(string $machine, string $detail): string { return mb_substr((string)preg_replace('/^' . preg_quote($machine, '/') . ' is NOT saved yet: /', '', $detail), -self::MAX_WHY); }

    /** @return list<array{machine: string, fleet: string, run: string, since: int}> */
    private function pending(): array
    {
        $p = json_decode($this->app->store->get(self::PENDING, '[]'), true);
        return array_values(array_filter(is_array($p) ? $p : [], 'is_array'));
    }

    private function keep(array $pending): void { $this->app->store->set(self::PENDING, json_encode(array_slice(array_values($pending), -self::MAX_PENDING))); }

    /** The first copies under way: each one's end is told once, whatever it is. Returns how many were. */
    public function follow(int $now): int
    {
        if (!($pending = $this->pending())) return 0;
        $left = $read = [];
        foreach ($pending as $p) {
            try {
                $end = $this->ended($p, $read[$p['fleet']] ??= $this->app->infra()->read((string)$p['fleet'], '/api/v1/backup/overview?fresh=1'));
            } catch (PrivacyBlocked | \RuntimeException $e) { // looked at again in a minute, a day at most
                Log::warn('first copy: ' . $e->getMessage());
                $end = null;
            }
            $end ??= $now - (int)$p['since'] > self::GIVE_UP ? [$this->t('First backup not confirmed'), $this->t('{machine}: its first copy has not ended after a day, or I cannot read it. Look at Backups in the console.', ['machine' => $p['machine']])] : null;
            if ($end === null) $left[] = $p;
            else $this->app->notifier()->notify($end[0], $end[1], level: 'internal', type: 'system');
        }
        $this->keep($left);
        return count($pending) - count($left);
    }

    /** @return ?array{string, string} what to tell; null while it runs */
    private function ended(array $p, array $overview): ?array
    {
        $row = array_values(array_filter((array)($overview['machines'] ?? []), fn($m) => is_array($m) && ($m['host'] ?? null) === $p['machine']))[0] ?? [];
        $run = is_array($row['last_run'] ?? null) ? $row['last_run'] : [];
        // the run that was started, or one that began after it: never an older one
        if (!$run || ($p['run'] === '' || $run['id'] !== $p['run']) && (int)($run['started_at'] ?? 0) < (int)$p['since']) return null;
        $say = ['machine' => $p['machine'], 'why' => mb_substr((string)($run['error'] ?? ''), 0, self::MAX_WHY) ?: $this->t('no reason given')];
        return match ($run['status'] ?? '') {
            'success' => [$this->t('First backup done'), $this->t('{machine}: its first copy succeeded. It will now be copied every night.', $say)],
            'partial' => [$this->t('First backup incomplete'), $this->t('{machine}: its first copy ended, but some files were not copied: {why}', $say)],
            'failed' => [$this->t('First backup failed'), $this->t('{machine} is NOT saved: its first copy failed: {why}', $say)],
            default => null,
        };
    }

    /** The backup server's hour is in UTC: said in the person's. */
    private function when(mixed $schedule): string
    {
        if (!is_array($schedule) || ($schedule['kind'] ?? '') !== 'daily' || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)($schedule['at'] ?? ''))) return $this->t('at the backup server\'s own times');
        $at = (new \DateTimeImmutable('today ' . $schedule['at'], new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone($this->app->cfg->timezone));
        return $this->t('every night at {time}', ['time' => $at->format('G:i')]);
    }

    private function size(int $bytes): string
    {
        $big = $bytes >= 1_000_000_000;
        $n = number_format($bytes / ($big ? 1_000_000_000 : 1_000_000), $big && $bytes < 10_000_000_000 ? 1 : 0, I18n::lang($this->app) === 'fr' ? ',' : '.', '');
        return $this->t($big ? '{n} GB' : '{n} MB', ['n' => $n]);
    }

    private function t(string $text, array $vars = []): string { return I18n::t($this->app, $text, $vars); }
}
