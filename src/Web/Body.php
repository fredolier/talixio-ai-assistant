<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.72.22: a request body read up to a limit, Web::jsonBody's approach (1.72.6) shared by every route that reads one
 * whole: refused when its announced length is over, and never read past the limit, announced or not (chunked). The
 * streaming routes (uploads, agent files, WebDAV PUT) copy to a file and are not concerned.
 */
final class Body
{
    /** The body, or null when it is over $max bytes. */
    public static function read(int $max): ?string
    {
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $max) return null;
        $raw = (string)file_get_contents('php://input', false, null, 0, $max + 1);
        return strlen($raw) > $max ? null : $raw;
    }

    /** Its first $max bytes, the rest left unread: for a route that keeps only the start of what it is sent. */
    public static function head(int $max): string
    {
        return (string)file_get_contents('php://input', false, null, 0, $max);
    }
}
