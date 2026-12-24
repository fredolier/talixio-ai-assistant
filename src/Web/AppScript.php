<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The interface's script (1.234.4): written as one file per subject in web/app/, sent to the browser as one, app.js, in the
 * order of the files' numbers. So a function of any file can be called from any other, the page asks for one script, and
 * there is no build step: a file saved is served at the next request.
 */
final class AppScript
{
    /** The two pages written this way: the assistant's, and the server's admin page (1.253.0). */
    public const APP = 'web/app', ADMIN = 'web/admin/app';

    /** The files, in the order they run. */
    public static function files(string $of = self::APP): array { return glob(dirname(__DIR__, 2) . "/$of/*.js") ?: []; }

    /**
     * How long the browser may keep a script or a style. Under the address of the version served now, a year: what it
     * holds never changes, a new version has a new address. Anywhere else (no version, or one a page kept from before an
     * update asks for), it asks again each time.
     */
    public static function cacheControl(string $path): string
    {
        return str_starts_with($path, '/v/' . Web::assetVersion() . '/') ? 'public, max-age=31536000, immutable' : 'no-cache';
    }

    /** app.js: the files one after the other, each under its name (the browser's console gives lines of the whole). */
    public static function source(string $of = self::APP): string
    {
        $out = "'use strict';\n";
        foreach (self::files($of) as $f) $out .= "\n// ======== $of/" . basename($f) . " ========\n" . file_get_contents($f);
        return $out;
    }
}
