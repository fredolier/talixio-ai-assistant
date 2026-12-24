<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.248.0: the page where the manager of a firm looks after its people. This side only writes requests in a file and shows what the
 * server's agent answered: it cannot do any of it (FleetColleagues, which reads the file, decides). The assistant itself has no tool
 * for it: only the person, with their sign-in code (Web::askColleagues).
 */
final class Colleagues
{
    public function __construct(private App $app) {}

    /** Set by the server for the managers (Fleet::spec), never from what is saved in the app. */
    public static function on(): bool { return getenv('TALIXIO_COLLEAGUES') === '1'; }

    private function file(string $name): string { return $this->app->cfg->dataDir . "/colleagues/$name.json"; }

    public function page(): array
    {
        $d = JsonFile::read($this->file('state')); $done = (array)($d['done'] ?? []); $last = JsonFile::read($this->file('answers'));
        $own = fn(array $r) => array_diff_key($r, ['value' => 0]); // 1.257.0: a key asked for, even sealed, does not come back to the browser
        return ['ready' => isset($d['people']), 'house' => isset($d['house']) ? $d['house'] + ['catalog' => FleetRules::catalog(), 'providers' => self::providers(!empty($d['house']['europe']))] : null, 'seats' => (int)($d['seats'] ?? 0), 'mail' => !empty($d['mail']), 'people' => $d['people'] ?? [],
            'waiting' => array_values(array_map($own, array_filter(JsonFile::read($this->file('requests')), fn($r) => !isset($done[$r['id']])))), 'last' => $last['last'] ?? null];
    }

    /** The AI a firm can bring: the European ones first; only those where the server keeps to Europe. */
    private static function providers(bool $europe): array
    {
        $euro = array_map(fn(array $s) => ['id' => $s['id'], 'name' => $s['name'], 'country' => $s['country'], 'keys' => $s['keys'], 'url' => $s['url'] === ''], Sovereign::catalog());
        return $europe ? $euro : [...$euro, ['id' => 'anthropic', 'name' => 'Claude (Anthropic)', 'country' => '', 'keys' => 'https://console.anthropic.com/settings/keys', 'url' => false],
            ['id' => 'openai', 'name' => 'OpenAI', 'country' => '', 'keys' => 'https://platform.openai.com/api-keys', 'url' => false]];
    }

    /** What the manager decides for the firm, checked as the server will. */
    private static function house(string $what, mixed $v): array
    {
        if (!is_array($v)) throw new \InvalidArgumentException('Unknown request.');
        return match ($what) {
            'rules' => HouseRules::check($v),
            'ai' => $v ? array_diff_key(FleetAi::check($v), ['name' => 0, 'models' => 0]) : [],
            default => FleetRules::checkLaw($v),
        };
    }

    /** The request as it will be written, or what is wrong with it. */
    public function check(array $b): array
    {
        $do = is_string($b['do'] ?? null) ? $b['do'] : '';
        if (!in_array($do, FleetColleagues::DO, true)) throw new \InvalidArgumentException('Unknown request.');
        $r = ['do' => $do, 'lang' => ($b['lang'] ?? '') === 'fr' ? 'fr' : 'en'];
        if ($do === 'add') {
            $name = is_string($b['name'] ?? null) ? trim((string)preg_replace('/\s+/u', ' ', $b['name'])) : ''; $email = is_string($b['email'] ?? null) ? strtolower(trim($b['email'])) : '';
            if (!FleetColleagues::validName($name)) throw new \InvalidArgumentException('Give their first and last name, in letters.');
            if (!FleetColleagues::validEmail($email)) throw new \InvalidArgumentException('This email address is not valid.');
            return $r + ['name' => $name, 'email' => $email];
        }
        if (in_array($do, FleetColleagues::HOUSE, true)) return $r + ['value' => self::house($do, $b['value'] ?? null)];
        $who = is_string($b['who'] ?? null) ? $b['who'] : '';
        foreach (JsonFile::read($this->file('state'))['people'] ?? [] as $p) if ($p['id'] === $who && !$p['manager']) return $r + ['who' => $who, 'name' => $p['name']];
        throw new \InvalidArgumentException('This person is not in your list.');
    }

    public function ask(array $b): void
    {
        $r = ['id' => bin2hex(random_bytes(8)), 'at' => time()] + $this->check($b);
        if ($r['do'] === 'ai' && $r['value']) // tried here before the whole firm depends on it: the provider refuses a wrong key now
            $this->app->accounts()->test(['kind' => isset(Sovereign::SERVICES[$r['value']['provider']]) ? 'sovereign' : $r['value']['provider'], 'service' => $r['value']['provider'], 'url' => $r['value']['url'], 'key' => $r['value']['key']]);
        $k = FleetColleagues::SEALED[$r['do']] ?? '';
        if (($r['value'][$k] ?? '') !== '') $r['value'][$k] = Secrets::enabled() ? Secrets::seal($r['value'][$k]) : throw new \RuntimeException('This server cannot keep a key safely yet: ask whoever provides your assistant.');
        $this->dir();
        JsonFile::update($this->file('requests'), function (array $l) use ($r) {
            if (count($l) >= FleetColleagues::AT_ONCE) throw new \InvalidArgumentException('Several requests are still waiting: try again in a few minutes.');
            foreach ($l as $x) if (array_diff_key($x, ['id' => 0, 'at' => 0]) == array_diff_key($r, ['id' => 0, 'at' => 0])) return [null, null]; // asked twice
            return [[...$l, $r], null];
        });
    }

    /** The agent's word: the people, and the requests done, which leave the file. */
    public function told(string $json): bool
    {
        $d = json_decode($json, true);
        if (!is_array($d) || !is_array($d['people'] ?? null) || !is_array($d['done'] ?? null)) return false;
        $this->dir();
        JsonFile::write($this->file('state'), $d);
        $last = JsonFile::update($this->file('requests'), function (array $l) use ($d) {
            $over = array_values(array_filter($l, fn($r) => isset($d['done'][$r['id']]))); $end = end($over);
            return [array_values(array_filter($l, fn($r) => !isset($d['done'][$r['id']]))), $end ? array_diff_key($end, ['value' => 0]) + ['answer' => $d['done'][$end['id']]] : null];
        });
        if ($last) JsonFile::write($this->file('answers'), ['last' => $last]);
        return true;
    }

    private function dir(): void { $d = $this->app->cfg->dataDir . '/colleagues'; if (!is_dir($d)) @mkdir($d, 0700, true); }
}
