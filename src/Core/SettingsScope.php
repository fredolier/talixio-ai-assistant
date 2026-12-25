<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.257.0 (docs/design/house-rules.md): whose each setting is, when an assistant is given by an organisation. Every setting of
 * Settings::schema() has one owner, checked by a test: a new one cannot be added without choosing.
 *
 * - person: their language, their mailbox, their notifications. Theirs whatever the organisation decides;
 * - house: what an organisation decides once for its people: the look, the spending, how long things are kept, the shared services;
 * - ai: the models, the transcription and their keys: the house's too, but with a rule of its own (HouseRules « ai »), because an
 *   assistant is often given with its AI, or without;
 * - server: what only whoever installed the server can know: addresses of programs, the shell, the updates.
 *
 * Without a rule nothing changes: whoever has their own assistant is all four.
 */
final class SettingsScope
{
    public const PERSON = 'person';
    public const HOUSE = 'house';
    public const AI = 'ai';
    public const SERVER = 'server';

    /** group of Settings::schema() => its owner */
    public const GROUPS = [
        'assistant' => self::PERSON, 'trade' => self::HOUSE, 'theme' => self::HOUSE, 'brain' => self::AI, 'budget' => self::HOUSE, 'notify' => self::PERSON,
        'email' => self::SERVER, 'mailbox' => self::PERSON, 'calendar' => self::PERSON, 'spotify' => self::PERSON, 'legifrance' => self::HOUSE, 'infra' => self::HOUSE,
        'dolibarr' => self::HOUSE, 'business' => self::HOUSE, 'signal' => self::PERSON, 'telegram' => self::PERSON, 'search' => self::HOUSE, 'prediction' => self::AI, 'inventory' => self::AI,
        'tasks' => self::PERSON, 'documents' => self::PERSON, 'models' => self::AI, 'team' => self::HOUSE, 'signin' => self::HOUSE, 'browser' => self::PERSON,
        'shell' => self::SERVER, 'learning' => self::PERSON, 'maintenance' => self::SERVER, 'privacy' => self::HOUSE, 'advanced' => self::SERVER,
    ];

    /** The settings whose owner is not their group's. */
    public const KEYS = [
        'TALIXIO_PUBLIC_URL' => self::SERVER, 'TALIXIO_HISTORY_MESSAGES' => self::SERVER, 'TALIXIO_HISTORY_TOKENS' => self::SERVER,
        'TALIXIO_FEATURES_OFF' => self::PERSON, // what is out of sight only: a matter of comfort
        'TALIXIO_EUR_USD' => self::SERVER, 'TALIXIO_MAX_PARALLEL_JOBS' => self::SERVER,
        'TALIXIO_PRICES' => self::AI, 'ANTHROPIC_ADMIN_KEY' => self::AI, 'ANTHROPIC_WORKSPACE_ID' => self::AI, 'OPENAI_ADMIN_KEY' => self::AI, 'OPENAI_PROJECT_ID' => self::AI,
        'TALIXIO_VAPID_SUBJECT' => self::SERVER, 'TALIXIO_NOTIFY_NEUTRAL' => self::HOUSE,
        'TALIXIO_EMAIL_TO' => self::PERSON,
        'TALIXIO_MAIL_DAYS' => self::HOUSE,
        'TALIXIO_GOOGLE_CLIENT_ID' => self::SERVER, 'TALIXIO_GOOGLE_CLIENT_SECRET' => self::SERVER,
        'TALIXIO_MICROSOFT_CLIENT_ID' => self::SERVER, 'TALIXIO_MICROSOFT_CLIENT_SECRET' => self::SERVER, 'TALIXIO_MICROSOFT_TENANT' => self::SERVER,
        'VOYAGE_API_KEY' => self::AI, 'TALIXIO_OLLAMA_URL' => self::SERVER, 'SEARXNG_URL' => self::SERVER,
        'TALIXIO_GUESTS' => self::HOUSE, 'TALIXIO_VISION_INDEX' => self::HOUSE, 'TALIXIO_VOICE_CLASSES' => self::HOUSE,
        'TALIXIO_COLLABORA_URL' => self::SERVER, 'TALIXIO_COLLABORA_INTERNAL_URL' => self::SERVER,
        'TALIXIO_VOICE_NOTE_MAX_SECONDS' => self::PERSON,
        'TALIXIO_BROWSER' => self::HOUSE, 'TALIXIO_BROWSER_ALLOW_PRIVATE' => self::SERVER, 'TALIXIO_BROWSER_NO_SANDBOX' => self::SERVER,
        'TALIXIO_GRAPH' => self::HOUSE, 'TALIXIO_GRAPH_DAILY' => self::HOUSE,
    ];

    /** @return array<string,string> every setting => its owner */
    public static function all(): array
    {
        return array_map(fn(array $f) => self::KEYS[$f['key']] ?? self::GROUPS[$f['group']] ?? '', Settings::fields());
    }

    /** The settings of these owners. @return string[] */
    public static function of(string ...$owners): array
    {
        return array_keys(array_filter(self::all(), fn(string $o) => in_array($o, $owners, true)));
    }
}
