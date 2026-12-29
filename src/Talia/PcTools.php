<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What the model may ask of the person's PC (1.330.0): a closed list, no free command and no program to start. Each gesture
 * comes from the person's own conversation, never from a routine, a job or another assistant; after content written by
 * others, it waits for their « yes » (Tools::EFFECTS). What the PC accepts is checked again there (desktop/, Gestures.kt).
 */
final class PcTools
{
    /** The assistant's own pages: the word the model uses => the page's address (web/app/460-navigation.js). */
    public const PAGES = ['chat' => 'chat', 'home' => 'home', 'tasks' => 'board', 'library' => 'library', 'routines' => 'tasks', 'mail' => 'mail', 'people' => 'people', 'projects' => 'projects',
        'apps' => 'apps', 'agents' => 'agents', 'notifications' => 'notifications', 'activity' => 'activity', 'settings' => 'settings'];
    /** The kinds of file the PC opens; it holds the same list. */
    private const KINDS = 'pdf, Word, Excel, PowerPoint, OpenDocument, text or picture';
    /** Short enough to be read whole on the card that asks for a « yes » (Approvals::CARD_DETAIL). */
    private const ADDRESS_LENGTH = 500;
    private const NAME_LENGTH = 120;

    public function __construct(private App $app) {}

    public function register(Tools $tools): void
    {
        if (!$this->app->pcOrders()->known()) return;
        $pc = ['type' => 'string', 'description' => 'the PC\'s name, only when the user names one or several are there'];
        $tools->register('pc_open', 'Open something on the screen of the user\'s Windows PC, when they ask for it (« open the quote on my PC », « put the dashboard on the screen »). what: page (a page of this assistant, target one of '
            . implode(', ', array_keys(self::PAGES)) . '), document (a file of the library, target its number, from kb_search or kb_find), app (one of the user\'s apps or dashboards, target its number, from app_list), '
            . 'web (target a full https address), file (a file in the PC\'s own Documents or Desktop folder, target words of its name; ' . self::KINDS . ' only). It cannot start a program, type or click.',
            ['what' => ['type' => 'string', 'enum' => ['page', 'document', 'app', 'web', 'file']], 'target' => ['type' => 'string'], 'pc' => $pc], ['what', 'target'],
            fn(array $a) => $this->give((string)($a['pc'] ?? ''), fn() => $this->opening((string)$a['what'], trim((string)$a['target']))), null, $this->checked(...));
        $tools->register('pc_control', 'The sound of the user\'s Windows PC, or its lock, when they ask for it: louder, quieter (a step each time), mute (again brings the sound back), lock (locks the session: Talia there stops until they unlock it).',
            ['action' => ['type' => 'string', 'enum' => ['louder', 'quieter', 'mute', 'lock']], 'pc' => $pc], ['action'],
            fn(array $a) => $this->give((string)($a['pc'] ?? ''), fn() => match ($a['action']) {
                'louder', 'quieter', 'mute' => ['do' => 'sound', 'way' => $a['action']], 'lock' => ['do' => 'lock'],
                default => throw new \InvalidArgumentException('action is louder, quieter, mute or lock'),
            }));
    }

    /** Looked at before anything is asked of the person: what cannot be done is refused at once. */
    private function checked(array $a): array
    {
        if (is_string($a['what'] ?? null) && is_scalar($a['target'] ?? null)) $this->opening($a['what'], trim((string)$a['target']));
        return $a;
    }

    /** The request, as the person reads it: where it goes first, then the whole address. */
    public static function summary(array $a): string
    {
        $target = trim((string)($a['target'] ?? ''));
        $web = ($a['what'] ?? '') === 'web';
        return 'Open on the PC: ' . ($web ? 'the web site ' . parse_url($target, PHP_URL_HOST) . "\n$target" : ($a['what'] ?? '') . " « $target »");
    }

    /** What the PC is asked for, checked here first. */
    private function opening(string $what, string $target): array
    {
        return match ($what) {
            'page' => ['do' => 'show', 'page' => self::PAGES[$target] ?? throw new \InvalidArgumentException('no such page; the pages are ' . implode(', ', array_keys(self::PAGES)))],
            'document' => ['do' => 'show', 'page' => 'file/' . ($this->app->files()->get((int)$target)['id'] ?? throw new \InvalidArgumentException('no such document in the library: find its number with kb_search'))],
            'app' => ['do' => 'show', 'page' => 'apps/' . ($this->app->apps()->get((int)$target)['id'] ?? throw new \InvalidArgumentException('no such app: find its number with app_list'))],
            'web' => ['do' => 'web', 'address' => $this->address($target)],
            'file' => $target !== '' && mb_strlen($target) <= self::NAME_LENGTH ? ['do' => 'file', 'name' => $target] : throw new \InvalidArgumentException('target: some words of the file\'s name'),
            default => throw new \InvalidArgumentException('what is page, document, app, web or file'),
        };
    }

    /** An https address of a public site, that the settings do not block; an address can carry words out, so none from a Confidential space. */
    private function address(string $url): string
    {
        $host = (string)parse_url($url, PHP_URL_HOST);
        if (strlen($url) > self::ADDRESS_LENGTH || !preg_match('#^https://[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z][a-z0-9-]+(:\d+)?([/?\#]([\w.~:/?\#@!$&\'()*+,;=\[\]-]|%[0-9a-f]{2})*)?$#iD', $url) || preg_match('/\.(local|lan|home|internal|arpa)$/i', $host))
            throw new \InvalidArgumentException('target must be the full https:// address of a public web site');
        if ($this->app->cfg->blockedSite($url)) throw new \InvalidArgumentException('this web site is blocked in the settings (Browser and approvals → Blocked websites)');
        if ($this->app->privacy()->effective() !== 'internal') throw new \InvalidArgumentException('no web address is opened from a Confidential or Secret space');
        return $url;
    }

    private function give(string $named, callable $gesture): string
    {
        if ($this->app->alone() || Privacy::$confine !== '') return 'error: the PC only obeys the user, in their own conversation.';
        try { $g = $gesture(); } catch (\InvalidArgumentException $e) { return 'error: ' . $e->getMessage(); }
        $orders = $this->app->pcOrders();
        $ready = $orders->ready();
        if (!$ready) return 'error: nothing was done: no PC is ready. Talia must be open there (near the clock), up to date, the session unlocked, and « Talia may act on this PC » turned on in her settings on that PC. Tell the user.';
        $dev = $this->which($ready, $named);
        if ($dev === null) return 'error: nothing was done: ' . ($named !== '' ? 'no PC of that name is ready' : 'several PCs are ready') . '. Ask the user which one: ' . implode(', ', $ready) . '.';
        [$state, $names] = $orders->ask($dev, $g);
        if ($names) Privacy::$untrusted = true; // a file's name was written by whoever made the file
        return match ($state) {
            'done' => "Done on {$ready[$dev]}.",
            'missing' => 'error: nothing was opened: no file of that name in Documents or on the Desktop of that PC (' . self::KINDS . ' only).',
            'several' => 'Nothing was opened: several files fit. Ask the user which one, then call again with its whole name: ' . implode(' | ', $names),
            'refused' => 'error: the PC refused: this gesture is not on its own list. Do not try another way.',
            'late' => 'error: nothing was done: the PC did not answer in time.',
            'silent' => 'error: the PC took the order but did not say whether it was done. Tell the user to look at its screen.',
            default => 'error: the PC tried and could not do it.',
        };
    }

    /** The PC named; else the one they speak from; else the only one. */
    private function which(array $ready, string $named): ?string
    {
        if ($named !== '') {
            $fits = array_keys(array_filter($ready, fn($n) => mb_stripos($n, $named) !== false));
            return count($fits) === 1 ? $fits[0] : null;
        }
        return isset($ready[$this->app->device]) ? $this->app->device : (count($ready) === 1 ? array_key_first($ready) : null);
    }
}
