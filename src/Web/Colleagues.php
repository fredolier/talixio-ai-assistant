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
        return ['ready' => isset($d['people']), 'seats' => (int)($d['seats'] ?? 0), 'mail' => !empty($d['mail']), 'people' => $d['people'] ?? [],
            'code' => (new Auth($this->app))->totpEnabled(), 'waiting' => array_values(array_filter(JsonFile::read($this->file('requests')), fn($r) => !isset($done[$r['id']]))), 'last' => $last['last'] ?? null];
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
        $who = is_string($b['who'] ?? null) ? $b['who'] : '';
        foreach (JsonFile::read($this->file('state'))['people'] ?? [] as $p) if ($p['id'] === $who && !$p['manager']) return $r + ['who' => $who, 'name' => $p['name']];
        throw new \InvalidArgumentException('This person is not in your list.');
    }

    public function ask(array $b): array
    {
        $r = ['id' => bin2hex(random_bytes(8)), 'at' => time()] + $this->check($b);
        $this->dir();
        JsonFile::update($this->file('requests'), function (array $l) use ($r) {
            if (count($l) >= FleetColleagues::AT_ONCE) throw new \InvalidArgumentException('Several requests are still waiting: try again in a few minutes.');
            foreach ($l as $x) if (array_diff_key($x, ['id' => 0, 'at' => 0]) == array_diff_key($r, ['id' => 0, 'at' => 0])) return [null, null]; // asked twice
            return [[...$l, $r], null];
        });
        return $this->page();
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
            return [array_values(array_filter($l, fn($r) => !isset($d['done'][$r['id']]))), $end ? $end + ['answer' => $d['done'][$end['id']]] : null];
        });
        if ($last) JsonFile::write($this->file('answers'), ['last' => $last]);
        return true;
    }

    private function dir(): void { $d = $this->app->cfg->dataDir . '/colleagues'; if (!is_dir($d)) @mkdir($d, 0700, true); }
}
