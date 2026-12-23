<?php
declare(strict_types=1);
namespace Talixio;

/** 1.108.0: the little of CBOR (RFC 8949) that WebAuthn uses: integers, byte and text strings, arrays, maps, true, false
 *  and null; definite lengths only. A byte string is a PHP string; a map a PHP array (its keys, integers or text). */
final class Cbor
{
    private const MAX_DEPTH = 8;

    /** The first item of $bin; $used says how many bytes it took. Throws on anything malformed or out of scope. */
    public static function decode(string $bin, ?int &$used = null): mixed
    {
        $o = 0;
        $v = self::item($bin, $o, 0);
        $used = $o;
        return $v;
    }

    private static function item(string $b, int &$o, int $depth): mixed
    {
        if ($depth > self::MAX_DEPTH || $o >= strlen($b)) throw new \InvalidArgumentException('CBOR: truncated or too deep');
        $first = ord($b[$o++]); $major = $first >> 5; $info = $first & 0x1f;
        if ($major === 7) {
            return match ($info) { 20 => false, 21 => true, 22 => null, default => throw new \InvalidArgumentException('CBOR: unsupported simple value') };
        }
        $n = self::arg($b, $o, $info);
        switch ($major) {
            case 0: return $n;
            case 1: return -1 - $n;
            case 2: case 3:
                if ($n > strlen($b) - $o) throw new \InvalidArgumentException('CBOR: truncated string');
                $s = substr($b, $o, $n); $o += $n;
                return $s;
            case 4:
                if ($n > strlen($b) - $o) throw new \InvalidArgumentException('CBOR: truncated array');
                $a = [];
                for ($i = 0; $i < $n; $i++) $a[] = self::item($b, $o, $depth + 1);
                return $a;
            case 5:
                if ($n > strlen($b) - $o) throw new \InvalidArgumentException('CBOR: truncated map');
                $m = [];
                for ($i = 0; $i < $n; $i++) {
                    $k = self::item($b, $o, $depth + 1);
                    if (!is_int($k) && !is_string($k)) throw new \InvalidArgumentException('CBOR: unsupported map key');
                    if (array_key_exists($k, $m)) throw new \InvalidArgumentException('CBOR: duplicate map key');
                    $m[$k] = self::item($b, $o, $depth + 1);
                }
                return $m;
            default: throw new \InvalidArgumentException('CBOR: unsupported type');
        }
    }

    private static function arg(string $b, int &$o, int $info): int
    {
        if ($info < 24) return $info;
        $size = match ($info) { 24 => 1, 25 => 2, 26 => 4, 27 => 8, default => throw new \InvalidArgumentException('CBOR: indefinite or reserved length') };
        if ($o + $size > strlen($b)) throw new \InvalidArgumentException('CBOR: truncated');
        $v = 0;
        for ($i = 0; $i < $size; $i++) $v = ($v << 8) | ord($b[$o + $i]);
        $o += $size;
        if ($v < 0) throw new \InvalidArgumentException('CBOR: too large');
        return $v;
    }
}
