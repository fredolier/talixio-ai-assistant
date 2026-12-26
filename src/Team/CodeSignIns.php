<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The sign-ins my agent team's code sessions run on (1.296.0, agent-network 0.90.0, decision 113): Google for Gemini, Claude for
 * Claude Code. The team gives the page to open, the person gives back its code, and the sign-in stays on the sessions
 * machine. Nothing here stores, logs or shows a code; the model has no tool for it.
 */
final class CodeSignIns
{
    /** Each tool, and the only pages its sign-in may open, whatever the team answers. */
    private const PAGES = ['gemini' => '#^https://accounts\.google\.com/o/oauth2/[!-~]+$#D', 'claude' => '#^https://(?:claude\.ai|claude\.com|platform\.claude\.com)/[!-~]+$#D'];
    private const NAMES = ['gemini' => 'Google', 'claude' => 'Claude'];
    private const STATES = ['signed', 'none', 'unknown', 'waiting', 'choice'];
    private const CODE = '/^[!-~]{1,2000}$/D';
    private const MAX_ADDRESS = 4000;
    /** The first time, the maker's program comes to the sessions machine before the page is known. */
    private const WAIT = 300;
    private const PATH = '/api/sessions/sign-ins';

    public function __construct(private App $app) {}

    /** @return list<array{tool:string, state:string, since:int, who:string, fault:string, address:string, asked:string}> */
    public function all(): array
    {
        return array_values(array_filter(array_map(self::row(...), (array)($this->call('GET', self::PATH)['sign_ins'] ?? []))));
    }

    /** Begins one: its row holds the address to open. */
    public function begin(string $tool): array
    {
        $row = self::row($this->call('POST', self::PATH, ['tool' => $this->tool($tool)]));
        if ($row === null || $row['address'] === '') throw new \RuntimeException($this->t('My agent team gave no sign-in page that can be opened.'));
        return $row;
    }

    /** Gives the code of that page, or the answer to what the tool asked next. */
    public function code(string $tool, #[\SensitiveParameter] string $code): array
    {
        $tool = $this->tool($tool); $code = trim($code);
        if (!preg_match(self::CODE, $code)) throw new \InvalidArgumentException($this->t('This is not a code: copy it whole from the page, without a space.'));
        try { $row = self::row($this->call('POST', self::PATH . '/code', ['tool' => $tool, 'code' => $code])); }
        catch (\RuntimeException $e) { throw new \RuntimeException(str_replace($code, '…', $e->getMessage())); } // whatever answered may have repeated it
        if ($row === null) throw new \RuntimeException($this->t('My agent team did not say whether the sign-in worked.'));
        if ($row['state'] === 'signed') $this->tell($this->t('Sign-in of my agent team changed'), $this->t('Its sessions now run on the {maker} account {who}. If it was not you, disconnect it: Agents, « AI sign-ins ».', ['maker' => self::NAMES[$tool], 'who' => $row['who'] ?: '?']));
        return $row;
    }

    public function forget(string $tool): void
    {
        $tool = $this->tool($tool);
        $this->call('POST', self::PATH . '/forget', ['tool' => $tool]);
        $this->tell($this->t('Sign-in of my agent team removed'), $this->t('Its sessions no longer use the {maker} account.', ['maker' => self::NAMES[$tool]]));
    }

    private function tool(string $tool): string
    {
        return isset(self::PAGES[$tool]) ? $tool : throw new \InvalidArgumentException($this->t('« {name} » is not a sign-in my agent team knows.', ['name' => mb_substr($tool, 0, 40)]));
    }

    private function tell(string $title, string $text): void
    {
        try { $this->app->notifier()->notify($title, $text, level: 'internal', type: 'security'); }
        catch (\Throwable $e) { Log::info('team sign-in: notice failed: ' . $e->getMessage()); }
    }

    private static function row(mixed $r): ?array
    {
        $tool = is_array($r) ? (string)($r['tool'] ?? '') : '';
        if (!isset(self::PAGES[$tool]) || !in_array($r['state'] ?? '', self::STATES, true)) return null;
        $address = (string)($r['address'] ?? '');
        return ['tool' => $tool, 'state' => (string)$r['state'], 'since' => (int)($r['since'] ?? 0), 'who' => AgentNetwork::clean($r['who'] ?? '', 120), 'fault' => AgentNetwork::clean($r['fault'] ?? '', 300),
            'address' => strlen($address) <= self::MAX_ADDRESS && preg_match(self::PAGES[$tool], $address) ? $address : '', 'asked' => AgentNetwork::clean($r['asked'] ?? '', 1000)];
    }

    private function call(string $method, string $path, #[\SensitiveParameter] ?array $body = null): array
    {
        try { return $this->app->team()->call($method, $path, $body, self::WAIT); }
        catch (\RuntimeException $e) {
            // a master before 0.90.0 has no such route
            if ($e->getCode() === 404 || $e->getCode() === 405) throw new \RuntimeException($this->t('Update my agent team first: its version 0.90.0 is connected to Google and Claude from here.'));
            throw $e;
        }
    }

    private function t(string $text, array $vars = []): string { return I18n::t($this->app, $text, $vars); }
}
