<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.259.0 (docs/design/common-library.md): a client's common library, `clients.<slug>.library: true` in its file. It is one more
 * container of the client's, with its own volume, updated and saved as the others; it is nobody's assistant, so it takes no place of
 * the offer, has no address outside and nobody signs in to it (Commons).
 *
 * - Each colleague's assistant finds it through a door of Caddy's on the server's own network, with a key made for that assistant alone.
 * - The library is told who the people of the firm are every time that changes: someone suspended or removed is refused within seconds,
 *   and what they shared stays with the firm.
 */
final class FleetCommons
{
    public const PORT = 8767;            // Caddy's door for the assistants (Fleet::caddyfile)
    public const PREFIX = 'lib-';        // of a library's identifier, given to nobody
    private const NAME = 'Common library';
    /** What the admin page does to a library: the rest is for somebody's assistant. */
    public const ACTIONS = ['start', 'stop', 'restart', 'recreate', 'logs', 'doctor', 'backup', 'limits', 'remove'];

    private const AGAIN = 600;           // told again of the same people, in seconds

    private string $file;

    public function __construct(private Fleet $fleet, string $stateDir) { $this->file = "$stateDir/commons.json"; }

    /** The identifier of a client's library, the same at each application of its file. */
    private static function idFor(string $client): string { return self::PREFIX . (strlen($client) <= 26 ? $client : substr($client, 0, 17) . '-' . substr(sha1($client), 0, 8)); }

    public static function is(array $i): bool { return !empty($i['library']); }

    /** The people of a client, their library left out. @return array<string,array> id => instance */
    public static function people(array $s, string $client): array { return array_filter($s['instances'], fn($i) => ($i['client'] ?? '') === $client && !self::is($i)); }

    /** The library of a client, '' when it has none. */
    public static function of(array $s, string $client): string
    {
        $id = $client === '' ? '' : self::idFor($client); $i = $s['instances'][$id] ?? [];
        return self::is($i) && ($i['client'] ?? '') === $client ? $id : '';
    }

    /** Makes a client's library if it has none yet. @return bool whether it had to be made */
    public static function ensure(Fleet $fleet, string $client, bool $do): bool
    {
        $s = $fleet->state();
        if (self::of($s, $client) !== '') return false;
        $id = self::idFor($client);
        if (isset($s['instances'][$id])) throw new \InvalidArgumentException("\"$id\" already exists on this server: it is the name of this client's common library. Choose another identifier for that assistant.");
        $kept = $s['kept'][$id] ?? []; // its documents, when it was removed without them: only what was this same library's
        if ($do) $fleet->create($id, self::NAME, '', null, null, ['client' => $client, 'library' => true], !empty($kept['library']) && $kept['client'] === $client);
        return true;
    }

    /** What a container is given: the library its secret, a colleague's assistant where it is and the key of its own. @return string[] */
    public static function env(array $s, string $id): array
    {
        $i = $s['instances'][$id]; $root = (string)($s['secret_root'] ?? '');
        if ($root === '') return [];
        if (self::is($i)) return ['TALIXIO_COMMONS_SERVES=' . self::secret($root, $id)];
        $lib = self::of($s, (string)($i['client'] ?? ''));
        return $lib === '' ? [] : ['TALIXIO_COMMONS_URL=http://' . Fleet::CADDY . ':' . self::PORT . "/$lib", 'TALIXIO_COMMONS_KEY=' . Commons::key(self::secret($root, $lib), $id, (int)$i['created'])];
    }

    private static function secret(string $root, string $id): string { return hash_hmac('sha256', "commons:$id", $root); }

    /** Caddy's door: these addresses of the libraries and nothing else, on the server's own network. @param callable(string):string $to */
    public static function door(array $s, callable $to): string
    {
        $out = '';
        foreach ($s['instances'] as $id => $i) if (self::is($i)) $out .= "\t@$id path /$id/api/commons/*\n\thandle @$id {\n\t\turi strip_prefix /$id\n\t\t" . $to((string)$id) . "\n\t}\n";
        return $out === '' ? '' : 'http://:' . self::PORT . " {\n$out\trespond 403\n}\n";
    }

    /**
     * One turn: each library told of its people when they changed, when its container started again, and every AGAIN seconds anyway: a
     * volume put back from a backup holds the people of that day, those who left since included. @return string[] what was done, for the log
     */
    public function tick(): array
    {
        $s = $this->fleet->state(); $log = [];
        foreach ($s['instances'] as $lib => $i) {
            if (!self::is($i) || !empty($i['suspended'])) continue;
            $lib = (string)$lib; $people = [];
            foreach (self::people($s, (string)$i['client']) as $id => $p) if (empty($p['suspended'])) $people[] = ['id' => (string)$id, 'name' => (string)($p['name'] ?: $id), 'manager' => !empty($p['manager']), 'created' => (int)$p['created']];
            $said = json_encode(['people' => $people], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); 
            try { [, $c] = $this->fleet->docker('GET', '/containers/' . Fleet::PREFIX . $lib . '/json'); } catch (\Throwable) { $c = []; } // no answer: it is told, which says so itself
            $hash = sha1($i['created'] . ($c['State']['StartedAt'] ?? '') . $said); $was = JsonFile::read($this->file)[$lib] ?? []; $same = ($was['told'] ?? '') === $hash;
            if ($same && time() - (int)$was['at'] < self::AGAIN) continue;
            try { [$code] = $this->fleet->command($lib, ['commons-people', $said]); } catch (\Throwable $e) { $log[] = "$lib: " . $e->getMessage(); continue; }
            if ($code !== 0) continue; // still starting: at the next turn
            JsonFile::update($this->file, function (array $d) use ($lib, $hash) { $d[$lib] = ['told' => $hash, 'at' => time()]; return [$d, null]; });
            if (!$same) $log[] = "$lib told of " . count($people) . ' people';
        }
        return $log;
    }
}
