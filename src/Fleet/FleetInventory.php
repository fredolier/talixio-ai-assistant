<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.320.0: the model inventory (Talixio Cloud Inventory) given to every assistant of the server from the admin page, instead of
 * by each person in their own Settings: its address, a read-only key, and where it is when its public name does not answer from
 * here (a server behind the same router as the inventory: the name is then known by the containers under the private address).
 *
 * The address and the key go together: the person cannot change either (Settings::locked), so that the server's key is never
 * sent to an address of theirs, and another address given by the admin forgets the key of the one before.
 */
final class FleetInventory
{
    public const DEFAULTS = ['inventory_url' => '', 'inventory_key' => '', 'inventory_ip' => ''];
    private const URL = '#^https://([a-z0-9.-]+)(?::([1-9][0-9]{0,4}))?$#D';
    private const LAST_PORT = 65535;
    private const KEY = '/^[\x21-\x7e]{8,200}$/D';

    /** The settings with what the admin page sent. @throws \InvalidArgumentException */
    public static function change(array $set, array $d): array
    {
        $old = $set += self::DEFAULTS;
        if (isset($d['inventory_url'])) {
            $url = strtolower(rtrim(trim((string)$d['inventory_url']), '/'));
            if ($url !== '' && (!preg_match(self::URL, $url, $m) || !Fleet::validHost($m[1]) || (int)($m[2] ?? 443) > self::LAST_PORT)) throw new \InvalidArgumentException('The inventory\'s address looks like https://inventory.example.com, with nothing after the name.');
            $set['inventory_url'] = $url;
            if ($url !== $old['inventory_url']) $set['inventory_key'] = '';
            if ($url === '') $set['inventory_ip'] = '';
        }
        if (isset($d['inventory_key'])) {
            $key = trim((string)$d['inventory_key']);
            if ($key !== '' && !preg_match(self::KEY, $key)) throw new \InvalidArgumentException('Unexpected inventory key.');
            $set['inventory_key'] = $key;
        }
        if (isset($d['inventory_ip']) && $set['inventory_url'] !== '') {
            $ip = trim((string)$d['inventory_ip']);
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) === false) throw new \InvalidArgumentException('The inventory\'s private address looks like 192.0.2.10.');
            $set['inventory_ip'] = $ip;
        }
        return $set;
    }

    /** The settings a file or a command gives, under their short names. @throws \InvalidArgumentException */
    public static function sent(array $d): array
    {
        $out = [];
        foreach ($d as $k => $v) {
            if (!in_array($k, ['url', 'key', 'ip'], true) || !is_string($v)) throw new \InvalidArgumentException('the inventory takes url, key and ip, as texts');
            $out["inventory_$k"] = $v;
        }
        return $out ?: throw new \InvalidArgumentException('the inventory takes url, key and ip, as texts');
    }

    /** What is set, for a command that compares: the key is only said to be there. */
    public static function shown(array $set): array
    {
        return ['url' => $set['inventory_url'] ?? '', 'ip' => $set['inventory_ip'] ?? '', 'key' => ($set['inventory_key'] ?? '') !== ''];
    }

    /** What an assistant's container is told: [its environment, the settings its person cannot change]. */
    public static function env(array $set): array
    {
        if (($set['inventory_url'] ?? '') === '') return [[], []];
        return [['TALIXIO_INVENTORY_URL=' . $set['inventory_url'], 'TALIXIO_INVENTORY_KEY=' . ($set['inventory_key'] ?? '')], ['TALIXIO_INVENTORY_URL', 'TALIXIO_INVENTORY_KEY']];
    }

    /** The inventory's name as the container must know it (Docker's ExtraHosts), none when the public one answers. @return string[] */
    public static function hosts(array $set): array
    {
        if (($set['inventory_url'] ?? '') === '' || ($set['inventory_ip'] ?? '') === '') return [];
        return [parse_url($set['inventory_url'], PHP_URL_HOST) . ':' . $set['inventory_ip']];
    }
}
