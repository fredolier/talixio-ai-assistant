<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The environment as the app sees it (1.72.4): the process environment, with the settings saved in the web app over it.
 * Before, Settings::apply wrote those into the process environment with putenv() on every request. Under a threaded
 * server (FrankenPHP, docs/design/frankenphp.md) every request shares that environment, and PHP undoes a request's
 * putenv() when the request ends, so one request ending put the file's value back while another was still reading the
 * saved one. Here the saved values stay in the request's own memory (a static: one per request, also under threads).
 */
final class Env
{
    /** @var array<string,string> the saved settings in force for this request */
    private static array $over = [];

    /** @param array<string,string> $over */
    public static function set(array $over): void { self::$over = $over; }

    /** A variable: the saved setting, else the process environment's value; false when neither has it. */
    public static function get(string $key): string|false
    {
        return array_key_exists($key, self::$over) ? self::$over[$key] : getenv($key);
    }

    /** The whole environment as a child process should get it (the Claude Code CLI): the process's, the saved settings over it. */
    public static function all(): array
    {
        return self::$over + getenv();
    }

    /** True when the value comes from a setting saved in the app. */
    public static function saved(string $key): bool { return array_key_exists($key, self::$over); }
}
