<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.249.1: the data left on the server when someone is removed without erasing it. Their volume is named after their identifier, so
 * a new person given the same one used to open the former person's conversations, files and keys. fleet.json now remembers whose data
 * it is (`kept`), and only the same address of the same client gets it back; for anyone else, the administrator has to say so.
 */
final class FleetKept
{
    /** $s: fleet.json, before the person leaves it. */
    public static function remember(array &$s, string $id): void
    {
        $i = $s['instances'][$id] ?? [];
        $s['kept'][$id] = ['email' => self::address((string)($i['email'] ?? '')), 'client' => (string)($i['client'] ?? ''), 'at' => time()] + (FleetCommons::is($i) ? ['library' => true] : []);
    }

    public static function forget(array &$s, string $id): void { unset($s['kept'][$id]); }

    /** The data under $id is this very person's: an address on file, the same one, for the same client. */
    public static function theirs(array $s, string $id, string $email, string $client): bool
    {
        $kept = $s['kept'][$id] ?? null;
        return $kept && empty($kept['library']) && $kept['email'] !== '' && $kept['email'] === self::address($email) && $kept['client'] === $client;
    }

    private static function address(string $email): string { return strtolower(trim($email)); }
}
