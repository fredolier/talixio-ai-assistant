<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The requests in PHP right now, for the browser tests only (1.72.24): with TALIXIO_TEST_INFLIGHT naming a folder, each
 * request writes a file there while it runs (method, address, start in ms) and removes it when it ends. A test that waits
 * on a request lists the folder to see whether the server was busy (a php -S without workers, FrankenPHP's threads all
 * taken). Unset (production), nothing is written.
 */
final class InFlight
{
    public static function enter(): void
    {
        $dir = (string)getenv('TALIXIO_TEST_INFLIGHT');
        if ($dir === '' || !is_dir($dir)) return;
        $f = $dir . '/' . getmypid() . '-' . bin2hex(random_bytes(4));
        @file_put_contents($f, ($_SERVER['REQUEST_METHOD'] ?? '?') . ' ' . ($_SERVER['REQUEST_URI'] ?? '?') . ' ' . (int)(microtime(true) * 1000));
        register_shutdown_function(static fn() => @unlink($f));
    }
}
