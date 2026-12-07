<?php
declare(strict_types=1);
namespace Talixio;

/**
 * One safe way to keep state in a JSON file (audit Q10, Q12): written to a temporary file next to it, checked (every byte
 * written), then renamed over the old one, so a full disk or a crash leaves the previous content whole; read-modify-write
 * under an exclusive lock, so two processes updating it at once never lose each other's change.
 */
final class JsonFile
{
    /** Tests only: called with the path before each write; may throw to simulate a failed write. */
    public static $failHook = null;

    /** The file's data, [] when it is missing or not JSON; a file kept sealed (Secrets) is opened unless !$open. */
    public static function read(string $path, bool $open = true): array
    {
        $raw = @file_get_contents($path);
        $d = $raw === false ? null : json_decode($raw, true);
        return is_array($d) ? ($open ? Secrets::openArray($d) : $d) : [];
    }

    /** Replace the file's content with $data, atomically. Throws (the old file untouched) when it cannot be written. */
    public static function write(string $path, array $data, int $mode = 0600, int $flags = 0, bool $seal = false): void
    {
        if ($seal) $data = Secrets::sealArray($data); // the whole content encrypted, when this server has a key (audit S22)
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | $flags); // $flags: JSON_PRETTY_PRINT for a file people read
        $dir = dirname($path);
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
        try {
            if (self::$failHook) (self::$failHook)($path);
            // 1.67.4: private from its first byte. 1.72.4: made so with chmod on the empty file, before any byte is written,
            // no longer by switching the umask, which a threaded server shares between requests (docs/design/frankenphp.md)
            $fh = @fopen($tmp, 'x');
            if (!$fh) throw new \RuntimeException('could not write ' . basename($path));
            $n = false;
            try {
                if (!@chmod($tmp, 0600)) throw new \RuntimeException('could not protect ' . basename($path));
                $n = @fwrite($fh, $json);
                if ($n === strlen($json) && !@fflush($fh)) $n = false;
            } finally { fclose($fh); }
            if ($n !== strlen($json)) throw new \RuntimeException('could not write ' . basename($path) . ' (disk full?)');
            @chmod($tmp, $mode);
            if (!@rename($tmp, $path)) throw new \RuntimeException('could not replace ' . basename($path));
        } finally {
            if (is_file($tmp)) @unlink($tmp);
        }
    }

    /** S3 (Q25): removes a file that holds keys or tokens. False, and a WARN line, when it is still there afterwards. */
    public static function forget(string $path): bool
    {
        if (@unlink($path) || !file_exists($path)) return true; // gone, or never there (no warning for that)
        Log::warn('could not remove ' . basename($path) . ': it is still on disk');
        return false;
    }

    /**
     * Read, change and write the file under an exclusive lock held across the three steps. $fn gets the current data and
     * returns [new data, result] (new data null: nothing is written). Returns the result. Throws if the lock cannot be had.
     */
    public static function update(string $path, callable $fn, int $mode = 0600, int $flags = 0, bool $seal = false): mixed
    {
        $dir = dirname($path);
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        $fh = @fopen("$path.lock", 'c');
        if (!$fh || !flock($fh, LOCK_EX)) throw new \RuntimeException('could not lock ' . basename($path));
        try {
            // 1.67.4: a file that is there but does not read (cut short, edited by hand) is not empty: changing it would lose
            // everything in it. A copy is kept next to it (.bad) and nothing is written until it is mended or removed.
            $raw = @file_get_contents($path);
            // S3 (Q25): a file that is there but cannot be read (owner or mode changed) is not empty either
            if ($raw === false && file_exists($path)) {
                Log::warn(basename($path) . ' cannot be read: not changed');
                throw new \RuntimeException('could not read ' . basename($path) . ': not changed');
            }
            if ($raw !== false && trim($raw) !== '' && !is_array(json_decode($raw, true))) {
                if (!is_file("$path.bad")) { @copy($path, "$path.bad"); @chmod("$path.bad", 0600); }
                Log::warn(basename($path) . ' does not read as JSON: not changed (a copy is in ' . basename($path) . '.bad)');
                throw new \RuntimeException('could not read ' . basename($path) . ': not changed');
            }
            [$data, $ret] = $fn(self::read($path));
            if ($data !== null) self::write($path, $data, $mode, $flags, $seal);
            return $ret;
        } finally {
            flock($fh, LOCK_UN); fclose($fh);
        }
    }
}
