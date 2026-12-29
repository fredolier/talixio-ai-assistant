<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The sign-ins my agent team's code sessions run on (1.303.0, agent-network 0.90.0, decision 113): Google for Gemini, Claude for
 * Claude Code. The team gives the page to open, the person gives back its code, and the sign-in stays on the sessions
 * machine. Nothing here stores, logs or shows a code; the model has no tool for it.
 */
final class CodeSignIns
{
    /** Each tool, and the only pages its sign-in may open, whatever the team answers: the makers' sites also hold pages that anybody publishes. The team checks what Google's says. */
    private const PAGES = ['gemini' => '#^https://accounts\.google\.com/o/oauth2/auth\?[!-~]+$#D', 'claude' => '#^https://claude\.ai/oauth/authorize\?[!-~]+$#D'];
    private const NAMES = ['gemini' => 'Google', 'claude' => 'Claude'];
    private const STATES = ['signed', 'none', 'unknown', 'waiting', 'choice'];
    private const CODE = '/^[!-~]{1,2000}$/D';
    private const MAX_ADDRESS = 4000;
    /** The first time, the maker's program comes to the sessions machine before the page is known. */
    private const WAIT = 300;
    private const PATH = '/api/sessions/sign-ins';
    /** When a code was given whose end nobody has seen yet: Google's sign-in may still end well, and the person is told then. */
    private const GIVEN = 'team.sign_in_given';
    private const CLOCKS = 300;
    /** An answer as short as « 1 » is no secret, and is in every text. */
    private const SECRET = 8;
    /** How the team refuses (sign-in.sh): the maker's tool said no, with its reason; or nothing waits for a code any more. */
    private const FAILED = '/the sign-in failed: (.+)$/s';
    private const NOT_KEPT = 'the sign-in could not be kept';
    private const NOT_NOTED = 'the sign-in worked and could not be noted';
    private const ENDED = '/no sign-in is under way|this sign-in is over|the sign-in did not end|the code could not be given/';

    public function __construct(private App $app) {}

    /** @return list<array{tool:string, state:string, since:int, who:string, fault:string, address:string, asked:string}> */
    public function all(): array
    {
        $rows = array_values(array_filter(array_map(self::row(...), (array)($this->call('GET', self::PATH)['sign_ins'] ?? []))));
        $given = (int)$this->app->store->get(self::GIVEN, '0');
        foreach ($rows as $r) if ($given > 0 && $r['tool'] === 'gemini' && $r['state'] === 'signed' && $r['since'] >= $given - self::CLOCKS) $this->signed($r);
        return $rows;
    }

    /** Begins one: its row holds the address to open. */
    public function begin(string $tool): array
    {
        try { $row = self::row($this->call('POST', self::PATH, ['tool' => $this->tool($tool)])); }
        catch (\RuntimeException $e) { throw $e->getCode() !== 400 ? $e : new \RuntimeException($this->t('My agent team could not prepare the page. The reason it gives: {why}', ['why' => self::reason($e)])); }
        if ($row === null || $row['address'] === '') throw new \RuntimeException($this->t('My agent team gave no sign-in page that can be opened.'));
        return $row;
    }

    /** Gives the code of that page, or the answer to what the tool asked next. Refused, the sign-in is over: `state` is « over », `why` says what to do. */
    public function code(string $tool, #[\SensitiveParameter] string $code): array
    {
        $tool = $this->tool($tool); $code = trim($code);
        if (!preg_match(self::CODE, $code)) throw new \InvalidArgumentException($this->t('This is not a code: copy it whole from the page, without a space.'));
        // whatever answers may repeat it
        $without = fn(string $text) => strlen($code) < self::SECRET ? $text : str_replace($code, '…', $text);
        if ($tool === 'gemini') $this->app->store->set(self::GIVEN, (string)time());
        try { $row = self::row($this->call('POST', self::PATH . '/code', ['tool' => $tool, 'code' => $code])); }
        catch (\RuntimeException $e) {
            if ($e->getCode() !== 400) throw new \RuntimeException($without($e->getMessage()));
            return ['tool' => $tool, 'state' => 'over', 'why' => $this->refusal(self::NAMES[$tool], $without(self::reason($e)))];
        }
        if ($row === null) throw new \RuntimeException($this->t('My agent team did not say whether the sign-in worked.'));
        $row['asked'] = $without($row['asked']);
        if ($row['state'] === 'signed') $this->signed($row);
        return $row;
    }

    /** The team's own words, without what AgentNetwork puts before them. */
    private static function reason(\RuntimeException $e): string { return preg_replace('/^The agent team answered \d+: /', '', $e->getMessage()) ?? ''; }

    private function refusal(string $maker, string $why): string
    {
        if (str_contains($why, self::NOT_KEPT)) return $this->t('{maker} accepted your code, but my agent team could not keep the sign-in. Update my agent team, then start again: a new page gives a new code.', ['maker' => $maker]);
        if (str_contains($why, self::NOT_NOTED)) return $this->t('{maker} accepted your code and the account was replaced, but my agent team could not note it. Start again: a new page gives a new code.', ['maker' => $maker]);
        if (preg_match(self::ENDED, $why)) return $this->t('This sign-in is over: each page gives one code, to be pasted within fifteen minutes. Start again to get a new page.');
        return $this->t('The sign-in to {maker} did not work, and nothing was changed. Start again: a new page gives a new code. The reason given: {why}', ['maker' => $maker, 'why' => preg_match(self::FAILED, $why, $m) ? $m[1] : $why]);
    }

    public function forget(string $tool): void
    {
        $tool = $this->tool($tool);
        $this->call('POST', self::PATH . '/forget', ['tool' => $tool]);
        $this->tell($this->t('Sign-in of my agent team removed'), $this->t('Its sessions no longer use the {maker} account.', ['maker' => self::NAMES[$tool]]));
    }

    /** Tells the person whose account the sessions run on now, once. */
    private function signed(array $row): void
    {
        if ($row['tool'] === 'gemini') $this->app->store->set(self::GIVEN, '0');
        $this->tell($this->t('Sign-in of my agent team changed'), $this->t('Its sessions now run on the {maker} account {who}. If it was not you, disconnect it: Agents, « AI sign-ins ».', ['maker' => self::NAMES[$row['tool']], 'who' => $row['who'] ?: '?']));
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
