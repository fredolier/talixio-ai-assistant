<?php
declare(strict_types=1);
namespace Talixio;

/**
 * « pourquoi la sauvegarde de web1 a échoué ? » and the notice nobody had to ask for (1.307.0): a copy that failed, a backup disk that is
 * not mounted, a copy too old. The causes come from BackupFaults; here they are said to a person, the cause before what it broke.
 */
final class BackupWatch
{
    /** Seconds between two looks. */
    public const EVERY = 1800;
    /** What is told without being asked: the rest is a standing state, said when asked. */
    private const TOLD = ['backup-disk', 'backup-damaged', 'backup-failed', 'backup-age', 'repository-full'];
    /** A fault still there is told again after that long. */
    private const REMIND = 3 * 86400;
    private const TOLD_KEY = 'infra.backup_told';
    private const MAX_NAMES = 5;
    private const REASONS = [
        'no-space' => 'there was no room left where the copies go',
        'storage' => 'the place the copies go to does not answer',
        'unreachable' => 'the backup server was not reached',
        'locked' => 'the machine was held by another operation',
        'interrupted' => 'the copy was interrupted',
    ];

    public function __construct(private readonly App $app) {}

    /**
     * « pourquoi la sauvegarde de web1 a échoué », « mes sauvegardes vont bien ? », « why did web1's backup fail ».
     * @return ?string the machine as it was said, '' for all of them, null when it is another question
     */
    public static function parse(string $text): ?string
    {
        $t = BackupProtect::plain($text);
        $of = '(?: (?:de la machine|du serveur|du conteneur|de la vm|de|du|d\'|des) ?(?<name>[\p{L}0-9][\p{L}0-9 ._-]{0,62}?))?';
        $backup = '(?:la |les |ma |mes |ta )?(?:dernières? )?sauvegardes?';
        $forms = [
            "/^pourquoi (?:est-ce que )?$backup$of (?:a|ont|n'a|n'ont|est|sont|n'est|ne|échoue|échouent|plante|rate)(?: .{1,40})?$/u",
            "/^pourquoi (?<name>[\p{L}0-9][\p{L}0-9 ._-]{0,62}?) (?:n'est (?:pas|plus)|n'a pas été) sauvegardée?$/u",
            "/^(?:qu'est-ce qui|qu'est ce qui) (?:ne va pas|cloche|se passe) (?:avec|dans|pour|sur) $backup$of$/u",
            "/^(?:où en (?:est|sont)|comment vont?|état de|état des|l'état des|vérifie|montre) $backup$of$/u",
            "/^(?:est-ce que )?$backup$of (?:va|vont|marche|marchent|fonctionne|fonctionnent|a marché|ont marché|a réussi|ont réussi|a échoué|ont échoué)(?:-t-elles?|-elles?)?(?: bien)?$/u",
            "/^why (?:did|has|have|is|are) (?:the |my )?(?:(?<name>[\p{L}0-9][\p{L}0-9 ._-]{0,62}?)(?:'s)? )?(?:last )?backups? (?:fail|failed|failing|not work|not working)$/u",
            "/^(?:how are|how is|check|did) (?:the |my )?(?:(?<name>[\p{L}0-9][\p{L}0-9 ._-]{0,62}?)(?:'s)? )?(?:last )?backups?(?: doing| work| succeed)?$/u",
        ];
        foreach ($forms as $form) if (preg_match($form, $t, $m)) {
            $name = trim($m['name'] ?? '');
            return $name !== '' && BackupProtect::notAMachine($name) ? null : $name;
        }
        return null;
    }

    /** The answer, the causes first. $names false (a chat app below internal): the count only. */
    public function spoken(string $said, bool $names, string $fleet = ''): string
    {
        $machines = $faults = $trouble = [];
        foreach ($this->app->infra()->collecting($fleet) as $name) {
            try {
                $got = (new BackupFaults($this->app->infra()))->of($name);
            } catch (PrivacyBlocked $e) {
                throw $e;
            } catch (\RuntimeException $e) {
                $trouble[] = $this->t('The collector did not answer: {why}', ['why' => $e->getMessage()]);
                continue;
            }
            if (!$got['known']) $trouble[] = $this->t('Your machines do not say yet how their backups went: that comes with talixio-monit 1.20.');
            $machines += $got['machines'];
            array_push($faults, ...$got['faults']);
        }
        $trouble = array_unique($trouble);
        if (!$machines) return implode(' ', $trouble) ?: $this->t('No machine reports to the collector yet.');
        if (!$names) return implode(' ', [$faults ? $this->t('{n} thing(s) wrong with the backups: open the app to read them.', ['n' => count($faults)]) : $this->t('The backups are fine.'), ...$trouble]);
        $before = [];
        if ($said !== '') {
            $fits = MachineName::closest($said, array_map('strval', array_keys($machines)));
            if (count($fits) > 1) return $this->t('Which machine: {list}?', ['list' => implode(', ', $fits)]);
            if ($fits) return implode(' ', [$this->one($fits[0], $machines[$fits[0]], $faults), ...$trouble]);
            // a machine may report under another name than the one it is called by: what is wrong is still said
            $before = [$this->t('No machine reports under the name « {name} ». Here is what I know of all of them.', ['name' => $said])];
        }
        return implode(' ', [...$before, $faults ? $this->say($faults) : $this->t('The backups are fine.'), ...$trouble]);
    }

    /** One machine: its own faults and, when it makes the copies of others, theirs. @param array{last: ?int, on: string} $machine */
    private function one(string $host, array $machine, array $faults): string
    {
        // the disk of the machine that makes its copies is the cause of its own failure
        $its = array_filter($faults, fn($f) => $f['host'] === $host || $f['on'] === $host || $f['kind'] === 'backup-disk' && $f['host'] === $machine['on']);
        if ($its) return $this->say($its);
        return $machine['last'] === null ? $this->t('{machine}: I know of no copy of it, and of no failure.', ['machine' => $host])
            : $this->t('{machine} is fine: its last copy is {n} h old.', ['machine' => $host, 'n' => max(0, intdiv(time() - $machine['last'], 3600))]);
    }

    /** What is wrong and what to do, one sentence per cause. @param array<array> $faults */
    private function say(array $faults): string
    {
        $out = $advice = $groups = [];
        $unmounted = [];
        foreach ($faults as $f) {
            if ($f['kind'] === 'backup-disk') $unmounted[$f['host']] = true;
            $groups[$f['kind'] . '|' . match ($f['kind']) {
                'backup-failed' => $f['on'] . '|' . (isset(self::REASONS[$f['reason']]) ? $f['reason'] : $f['why']),
                'backup-missing', 'backup-same-disk' => '',
                default => $f['host'] . $f['reason'],
            }][] = $f;
        }
        $order = array_flip(['backup-disk', 'backup-damaged', 'backup-failed', 'repository-full', 'backup-age', 'backup-missing', 'backup-same-disk']);
        uasort($groups, fn($a, $b) => $order[$a[0]['kind']] <=> $order[$b[0]['kind']]);
        foreach ($groups as $g) {
            [$f] = $g;
            $v = ['machine' => $f['host'], 'list' => $this->names(array_column($g, 'host')), 'n' => (string)$f['hours'], 'disk' => $f['reason']];
            $out[] = match ($f['kind']) {
                'backup-disk' => $this->t('The backup disk of {machine} ({disk}) is not mounted: the copies go to the system disk instead.', $v),
                'backup-failed' => $this->t('Copy failed for {list}: {why}.', $v + ['why' => $this->reason($f)]),
                'backup-damaged' => $this->t('{machine}: its copy was read again and is damaged. It may not be restorable.', $v),
                'repository-full' => $this->t('The backup storage {machine} is almost full ({n} %).', $v),
                'backup-age' => $this->t('{machine}: its last copy is {n} h old.', $v),
                'backup-missing' => $this->t('No copy at all for {list}.', $v),
                default => $this->t('Copied only on their own disk, so lost with it: {list}.', $v),
            };
            if ($f['kind'] === 'backup-disk') $advice['disk'] = $this->t('To do: mount that disk (its line in /etc/fstab may name the wrong partition), then run the backup again.');
            if ($f['kind'] === 'backup-failed' && $f['reason'] === 'no-space' && !isset($unmounted[$f['on']])) $advice['room'] = $this->t('To do: make room there, or send the copies elsewhere.');
        }
        if ($advice) $advice[] = $this->t('I cannot do it from here yet.');
        return implode(' ', [...$out, ...array_values($advice)]);
    }

    private function reason(array $f): string
    {
        if (isset(self::REASONS[$f['reason']])) return $this->t(self::REASONS[$f['reason']]);
        return $f['why'] !== '' ? '« ' . $f['why'] . ' »' : $this->t('no reason given');
    }

    private function names(array $hosts): string
    {
        $hosts = array_values(array_unique($hosts));
        $more = count($hosts) - self::MAX_NAMES;
        return implode(', ', array_slice($hosts, 0, self::MAX_NAMES)) . ($more > 0 ? ' ' . $this->t('and {n} more', ['n' => $more]) : '');
    }

    /** A look at every fleet: what is new, or still wrong after three days, is told once; so is the return to normal. Returns how many faults were told. */
    public function tick(int $now): int
    {
        $told = json_decode($this->app->store->get(self::TOLD_KEY, '{}'), true) ?: [];
        $kept = $new = [];
        foreach ($this->app->infra()->collecting() as $fleet) {
            try {
                ['known' => $known, 'faults' => $faults] = (new BackupFaults($this->app->infra()))->of($fleet);
            } catch (PrivacyBlocked | \RuntimeException $e) {
                Log::warn("backups of $fleet: " . $e->getMessage());
                $known = false;
            }
            if (!$known) { // not read is not mended
                $kept += array_filter($told, fn($k) => str_starts_with((string)$k, "$fleet|"), ARRAY_FILTER_USE_KEY);
                continue;
            }
            foreach ($faults as $f) {
                if (!in_array($f['kind'], self::TOLD, true)) continue;
                $key = "$fleet|{$f['kind']}|{$f['host']}" . ($f['kind'] === 'backup-disk' ? '|' . $f['reason'] : '');
                $kept[$key] = (int)($told[$key] ?? 0);
                if ($now - $kept[$key] < self::REMIND) continue;
                $kept[$key] = $now;
                $new[] = $f;
            }
        }
        if ($kept !== $told) $this->app->store->set(self::TOLD_KEY, json_encode((object)$kept));
        if ($new) $this->app->notifier()->notify($this->t('A backup needs attention'), $this->say($new), level: 'internal', type: 'system');
        elseif ($told && !$kept) $this->app->notifier()->notify($this->t('The backups are back to normal'), $this->t('What was wrong with your machines\' backups is settled.'), level: 'internal', type: 'system');
        return count($new);
    }

    private function t(string $text, array $vars = []): string { return I18n::t($this->app, $text, $vars); }
}
