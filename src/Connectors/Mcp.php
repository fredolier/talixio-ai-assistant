<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Connectors: tools from MCP servers (GitHub, Notion, home automation, your own scripts...).
 * data/mcp.json uses the usual format:
 *   {"mcpServers": {"github": {"command": "npx", "args": ["-y", "@modelcontextprotocol/server-github"], "env": {"GITHUB_TOKEN": "..."}},
 *                   "notes":  {"url": "https://example.com/mcp", "headers": {"Authorization": "Bearer ..."}, "trust": "all"},
 *                   "notion": {"url": "https://mcp.notion.com/mcp"}}}          (OAuth: "Sign in" in Settings, see McpOAuth)
 * Local servers (command) are started for each call, in the sandbox (bubblewrap) when it is installed: they see the
 * system programs, their own folder and the files named on their command line, not the rest of the server or its data
 * ("sandbox": false lets one out, never on a shared server). Remote ones (url) use Streamable HTTP. Tool lists are
 * cached (refreshed by the worker, or from Settings). Every tool waits for your approval unless you marked it as only
 * reading ("read_only": ["list_tasks", ...], from Settings) or the server has "trust": "all"; what a server says about
 * its own tools is only shown as a hint. Tools are named mcp_<server>_<tool>.
 */
final class Mcp
{
    public const PROTOCOL = '2025-06-18';

    /** The last server's initialize answer (its name and its own description). */
    private array $hello = [];

    public function __construct(private App $app) {}

    public function file(): string { return $this->app->cfg->dataDir . '/mcp.json'; }
    private function cacheFile(): string { return $this->app->cfg->dataDir . '/mcp-cache.json'; }

    /** @return array<string,array> name => server config */
    public function servers(): array
    {
        $d = self::secrets(json_decode((string)@file_get_contents($this->file()), true) ?: [], false);
        $out = [];
        foreach ((array)($d['mcpServers'] ?? []) as $name => $s) {
            $name = preg_replace('/[^a-z0-9]+/', '_', strtolower((string)$name));
            if ($name !== '' && is_array($s) && (isset($s['command']) || isset($s['url'])) && empty($s['disabled']) && HouseRules::connector($name, (string)($s['url'] ?? ''))) $out[$name] = $s + ['_name' => $name];
        }
        return $out;
    }

    public function raw(): string
    {
        $raw = (string)(@file_get_contents($this->file()) ?: "{\n  \"mcpServers\": {}\n}\n");
        $d = json_decode($raw, true);
        return is_array($d) ? json_encode(self::secrets($d, false), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n" : $raw; // shown opened, to be edited
    }

    /**
     * The secrets of mcp.json sealed or opened (audit S22): the values of each server's headers and env, and its OAuth
     * client secret. The rest (commands, addresses, names) stays readable.
     */
    private static function secrets(array $d, bool $seal): array
    {
        if (!is_array($d['mcpServers'] ?? null)) return $d;
        $f = fn($v) => is_string($v) ? ($seal ? Secrets::seal($v) : Secrets::open($v)) : $v;
        foreach ($d['mcpServers'] as $n => $s) {
            if (!is_array($s)) continue;
            foreach (['headers', 'env'] as $k) if (is_array($s[$k] ?? null)) $s[$k] = array_map($f, $s[$k]);
            if (is_array($s['oauth'] ?? null) && isset($s['oauth']['client_secret'])) $s['oauth']['client_secret'] = $f($s['oauth']['client_secret']);
            $d['mcpServers'][$n] = $s;
        }
        return $d;
    }

    /** Seal again what is not sealed with this server's key (Secrets::migrate). Whether the file was written. */
    public function reseal(): bool
    {
        $d = json_decode((string)@file_get_contents($this->file()), true);
        if (!is_array($d) || !is_array($d['mcpServers'] ?? null)) return false;
        $stale = false;
        foreach ($d['mcpServers'] as $s) if (is_array($s)) {
            $vals = array_merge(array_values((array)($s['headers'] ?? [])), array_values((array)($s['env'] ?? [])), [(string)($s['oauth']['client_secret'] ?? '')]);
            foreach ($vals as $v) if (is_string($v) && Secrets::stale($v)) $stale = true;
        }
        if (!$stale) return false;
        JsonFile::write($this->file(), self::secrets(self::secrets($d, false), true), 0600, JSON_PRETTY_PRINT);
        return true;
    }

    /** Validate and save the configuration (from Settings). */
    public function saveRaw(string $json): void
    {
        $d = json_decode($json, true);
        if (!is_array($d) || !is_array($d['mcpServers'] ?? null)) throw new \InvalidArgumentException('Expected JSON like {"mcpServers": {"name": {"command": "...", "args": []}}}');
        $had = self::secrets(json_decode((string)@file_get_contents($this->file()), true) ?: [], false)['mcpServers'] ?? [];
        foreach ($d['mcpServers'] as $n => $s) {
            if (!is_array($s) || self::reaches($s) != self::reaches((array)($had[$n] ?? []))) HouseRules::checkConnector((string)$n, (string)(((array)$s)['url'] ?? '')); // one there before the rule stays written as it is
            if (!is_array($s) || (!isset($s['command']) && !isset($s['url']))) throw new \InvalidArgumentException("server \"$n\": give a command (local) or a url (remote)");
            if (isset($s['url']) && !preg_match('#^https?://#i', (string)$s['url'])) throw new \InvalidArgumentException("server \"$n\": the url must start with http(s)://");
            if (isset($s['cwd']) && (!is_string($s['cwd']) || str_starts_with($s['cwd'], '/') || preg_match('#(^|/)\.\.(/|$)#', $s['cwd']))) // 1.72.1: inside the data folder, never above it
                throw new \InvalidArgumentException("server \"$n\": the cwd is a folder inside the data folder, such as connectors/$n (not an absolute path, no \"..\")");
        }
        JsonFile::write($this->file(), self::secrets($d, true), 0600, JSON_PRETTY_PRINT); // whole or not at all (audit Q12), secrets sealed (S22)
    }

    /** What answers behind a connector: all of its entry but how one signs in to it, and what it may do without asking. */
    private static function reaches(array $s): array { return array_diff_key($s, array_flip(['read_only', 'trust', 'disabled', 'description', 'headers', 'oauth'])); }

    public function cache(): array { return json_decode((string)@file_get_contents($this->cacheFile()), true) ?: []; }

    /** Ask every server for its tools and keep the lists. Returns the cache (with an error per failing server). */
    public function refresh(): array
    {
        $cache = [];
        foreach ($this->servers() as $name => $s) {
            try {
                $tools = [];
                $cursor = null;
                for ($page = 0; $page < 10; $page++) {
                    $r = $this->request($s, 'tools/list', $cursor ? ['cursor' => $cursor] : new \stdClass(), 120);
                    $tools = array_merge($tools, (array)($r['tools'] ?? []));
                    if (!($cursor = $r['nextCursor'] ?? null)) break;
                }
                $about = trim((string)($s['description'] ?? '')) ?: trim((string)($this->hello['instructions'] ?? '')) ?: trim((string)($this->hello['serverInfo']['description'] ?? ''));
                $cache[$name] = ['tools' => array_values(array_filter($tools, fn($t) => is_array($t) && isset($t['name']))), 'error' => null, 'at' => time(), 'about' => mb_substr($about, 0, 1000)];
            } catch (McpAuthRequired $e) {
                $cache[$name] = ['tools' => [], 'error' => $e->getMessage(), 'at' => time(), 'auth' => true, 'auth_meta' => $e->metadata];
            } catch (\Throwable $e) {
                $cache[$name] = ['tools' => [], 'error' => $e->getMessage(), 'at' => time()];
                Log::warn("mcp $name: {$e->getMessage()}");
            }
        }
        JsonFile::write($this->cacheFile(), $cache, 0600);
        return $cache;
    }

    /** Add the cached tools to the assistant's tools. */
    public function register(Tools $tools): void
    {
        $servers = $this->servers();
        foreach ($this->cache() as $server => $info) {
            if (!isset($servers[$server])) continue;
            $trustAll = !HouseRules::on('approvals') && ($servers[$server]['trust'] ?? '') === 'all';
            $reads = self::reads($servers[$server], (array)($info['tools'] ?? []));
            foreach ($info['tools'] ?? [] as $t) {
                $name = self::toolName($server, (string)$t['name']);
                $schema = is_array($t['inputSchema'] ?? null) ? $t['inputSchema'] : ['type' => 'object'];
                $remote = (string)$t['name'];
                $readOnly = in_array($remote, $reads, true);
                $tools->register($name, "[$server] " . mb_substr(trim((string)($t['description'] ?? $t['title'] ?? $remote)), 0, 1500),
                    (array)($schema['properties'] ?? []), array_values((array)($schema['required'] ?? [])),
                    fn(array $a) => $this->call($server, $remote, $a),
                    $readOnly || $trustAll ? null : fn(array $a) => "Use \"$remote\" on $server: " . mb_substr(json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 1500));
                if ($readOnly) $tools->readOnly[] = $name;
            }
        }
    }

    /**
     * The tools marked as only reading. 1.257.0: with the rule « approvals », not one that looks like it changes something: the mark
     * would allow it in advance. @param list<array> $tools the server's, as listed @return list<string>
     */
    public static function reads(array $server, array $tools): array
    {
        $marked = array_map('strval', (array)($server['read_only'] ?? []));
        if (!HouseRules::on('approvals')) return $marked;
        return array_values(array_intersect($marked, array_map(fn($t) => (string)$t['name'], array_filter($tools, fn($t) => self::guessKind($t) === 'reads'))));
    }

    /** reads() of a server of servers(), with its tools as last listed. @return list<string> */
    public function readsOf(array $server): array { return self::reads($server, (array)($this->cache()[$server['_name']]['tools'] ?? [])); }

    /** The server says the tool only reads (readOnlyHint): shown as a hint in Settings, never trusted by itself. */
    public static function saysReadOnly(array $t): bool
    {
        return !empty($t['annotations']['readOnlyHint']) && empty($t['annotations']['destructiveHint']);
    }

    /** What a tool seems to do, for Settings only: the connector's hints, else its name (get_…, delete_…). Never trusted to skip an approval. */
    public static function guessKind(array $t): string
    {
        if (!empty($t['annotations']['destructiveHint'])) return 'changes';
        if (self::saysReadOnly($t)) return 'reads';
        $n = strtolower(preg_replace('/([a-z])([A-Z])/', '$1_$2', (string)($t['name'] ?? '')));
        if (preg_match('/^(get|list|search|read|fetch|find|query|describe|show|lookup|view|count|check|browse|download|export|head)(?![a-z])/', $n)) return 'reads';
        if (preg_match('/^(delete|remove|create|update|post|put|patch|set|send|add|write|move|rename|upload|insert|edit|change|cancel|run|execute|start|stop|restart|reset|enable|disable|install|purge|drop|archive|close|merge|publish|reply|forward|invite|share|assign|approve|reject|import)(?![a-z])/', $n)) return 'changes';
        return 'unknown';
    }

    /** Mark tools as only reading (run without asking, offered to background jobs), or not any more. */
    public function setReadOnly(string $server, string|array $tool, bool $on): void
    {
        $tool = array_map('strval', (array)$tool);
        $d = json_decode($this->raw(), true);
        foreach ((array)($d['mcpServers'] ?? []) as $key => $s) {
            if (preg_replace('/[^a-z0-9]+/', '_', strtolower((string)$key)) !== $server || !is_array($s)) continue;
            $reads = array_values(array_diff(array_map('strval', (array)($s['read_only'] ?? [])), $tool));
            if ($on) $reads = array_merge($reads, $tool);
            if ($reads) $d['mcpServers'][$key]['read_only'] = $reads; else unset($d['mcpServers'][$key]['read_only']);
            $this->saveRaw(json_encode($d));
            return;
        }
        throw new \InvalidArgumentException("no connector $server");
    }

    /** Runs in the sandbox: always on a shared server, otherwise when bubblewrap is installed, unless "sandbox": false. */
    public static function sandboxed(array $s): bool
    {
        if (isset($s['url'])) return false;
        if (($why = Shell::blocked()) !== null) throw new \RuntimeException($why); // its sandbox is off on this shared server (1.70.0)
        $can = Shell::binary() !== null;
        if (Config::inFleet() && !$can) throw new \RuntimeException('local connectors need the sandbox (bubblewrap) on a shared server');
        return $can && (Config::inFleet() || ($s['sandbox'] ?? true) !== false);
    }

    public static function toolName(string $server, string $tool): string
    {
        return substr('mcp_' . $server . '_' . trim(preg_replace('/[^A-Za-z0-9_-]+/', '_', $tool), '_'), 0, 64);
    }

    /** Call a tool; returns its text (images are left out, errors start with "error:"). */
    public function call(string $server, string $tool, array $args): string
    {
        $s = $this->servers()[$server] ?? throw new \RuntimeException("connector $server is not configured any more");
        $r = Privacy::as('connector', fn() => $this->request($s, 'tools/call', ['name' => $tool, 'arguments' => (object)$args], 120));
        $parts = [];
        foreach ((array)($r['content'] ?? []) as $c) {
            $parts[] = match ($c['type'] ?? '') {
                'text' => (string)$c['text'],
                'resource' => (string)($c['resource']['text'] ?? '[resource ' . ($c['resource']['uri'] ?? '') . ']'),
                'resource_link' => '[link ' . ($c['uri'] ?? '') . ']',
                'image' => '[image not shown]',
                default => '',
            };
        }
        if (!$parts && isset($r['structuredContent'])) $parts[] = json_encode($r['structuredContent'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $text = implode("\n", array_filter($parts, 'strlen'));
        if (empty($r['isError']) && mb_strlen($text) > self::LONG && ($saved = $this->saveLong($server, $tool, $text)) !== null) return $saved;
        $text = mb_substr($text, 0, 40000);
        return (!empty($r['isError']) ? 'error: ' : '') . ($text !== '' ? $text : '(empty result)');
    }

    /** Results longer than this are saved whole in the library: the model would cut them when copying them into a file. */
    public const LONG = 12000;

    /** Save a long result as a library file and tell the model where it is, with its start. Null when it can't be saved there. */
    private function saveLong(string $server, string $tool, string $text): ?string
    {
        $head = ltrim(mb_substr($text, 0, 400));
        $ext = match (true) {
            (bool)preg_match('/^(<!doctype html|<html)/i', $head) => 'html',
            (bool)preg_match('/^<\?xml|^<svg/i', $head) => 'xml',
            json_decode($text) !== null && preg_match('/^[\[{]/', $head) => 'json',
            default => 'md',
        };
        $sp = $this->app->space ? (string)($this->app->spaces()->get($this->app->space)['folder'] ?? '') : '';
        $folder = Library::normalize($sp !== '' ? "$sp/Notes" : Library::NOTES);
        if ($this->app->guests()->reads($folder)) $folder = Library::NOTES; // nobody chose to show it to the people invited there
        if ($this->app->guests()->reads($folder)) return null;
        if ($this->app->privacy()->writeDown($folder, $this->app->privacy()->effective()) !== null) return null;
        try {
            $name = preg_replace('/[^A-Za-z0-9_-]+/', '-', "$server-$tool") . '-' . date('Y-m-d-His') . ".$ext";
            $f = $this->app->library()->saveNote($folder, $name, $text);
        } catch (\Throwable $e) {
            Log::warn("connector result not saved: {$e->getMessage()}");
            return null;
        }
        $n = mb_strlen($text);
        return "The full result ($n characters) is saved as " . Library::join($f['folder'], $f['name']) . " (file #{$f['id']}). "
            . "It is complete there: to put it where the user wants, use kb_move with id {$f['id']} (and name, replace true to overwrite a file); never retype or shorten it. "
            . "Read more with file_read and an offset if needed. Start:\n\n" . mb_substr($text, 0, 3000) . "\n[…]";
    }

    /** One JSON-RPC request in a fresh session: initialize, notifications/initialized, then the request. */
    public function request(array $s, string $method, array|object $params, int $timeout = 60): array
    {
        if ($method !== 'tools/call') return Privacy::approved(fn() => Privacy::as('connector', fn() => isset($s['url']) ? $this->http($s, $method, $params, $timeout) : $this->stdio($s, $method, $params, $timeout))); // listing tools carries nothing of yours
        return isset($s['url']) ? $this->http($s, $method, $params, $timeout) : $this->stdio($s, $method, $params, $timeout);
    }

    private static function initialize(): array
    {
        return ['protocolVersion' => self::PROTOCOL, 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'talixio', 'version' => '1.0']];
    }

    /** A connector installed before its browser was (Playwright, Patchright): downloaded now, tried again at most hourly. */
    private function browserFor(string $cwd): void
    {
        $cmds = ConnectorPackage::browserInstalls($cwd, $this->app->cfg->dataDir);
        if (!$cmds) return;
        $failed = ConnectorPackage::browsers($this->app->cfg->dataDir) . '/.failed-' . md5($cwd);
        if (is_file($failed) && filemtime($failed) > time() - 3600) throw new \RuntimeException('The web browser this connector drives could not be downloaded: ' . file_get_contents($failed));
        Log::info("connector in $cwd: downloading the web browser it drives");
        foreach ($cmds as $c) {
            [$code, $out] = $this->runInSandbox($c, $cwd, basename($cwd), [ConnectorPackage::browsers($this->app->cfg->dataDir)]);
            if ($code !== 0) {
                $why = mb_substr(trim($out), -600);
                @mkdir(dirname($failed), 0700, true); file_put_contents($failed, $why);
                throw new \RuntimeException("The web browser this connector drives could not be downloaded (tried again in an hour): $why");
            }
        }
        @unlink($failed);
    }

    /**
     * A shell command of a connector's installation (npm, its build, the browser download), in the same sandbox as the
     * connector runs in when bubblewrap is there: its folder, its home and $writable can be written, nothing else of the
     * data folder is seen. Returns [exit code, last lines of output].
     */
    public function runInSandbox(string $cmd, string $cwd, string $name, array $writable = []): array
    {
        $home = $this->homeOf(['_name' => $name]);
        $env = ['PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin', 'HOME' => $home, 'LANG' => 'C.UTF-8', 'PLAYWRIGHT_BROWSERS_PATH' => ConnectorPackage::browsers($this->app->cfg->dataDir)];
        foreach ($writable as $w) if (!is_dir($w)) @mkdir($w, 0700, true);
        $argv = Shell::binary() !== null ? $this->sandboxArgv(['/bin/sh', '-c', $cmd], $cwd, $home, $env, false, $writable, $name) : null;
        $line = $argv ? implode(' ', array_map('escapeshellarg', $argv)) : 'cd ' . escapeshellarg($cwd) . " && $cmd";
        $out = [];
        exec("$line 2>&1", $out, $code);
        return [$code, implode("\n", array_slice($out, -12))];
    }

    /** A local server's own home folder (its caches, its settings), the only place it keeps things besides its own folder. */
    private function homeOf(array $s): string
    {
        $d = $this->app->cfg->dataDir . '/connectors-home/' . ($s['_name'] ?? 'server');
        if (!is_dir($d)) mkdir($d, 0700, true);
        return $d;
    }

    /**
     * A folder a sandboxed connector may write (1.72.1), resolved (links followed): never the data folder or a folder
     * holding it, and inside the data folder only the connector's own folders (connectors/<name>, its install folder
     * connectors/.<name>-…, connectors-home/<name>) and the browsers' folder. Anything else stops the connector before it
     * starts: it never runs without its sandbox instead. Outside the data folder (a self-hosted server's own path), as before.
     */
    public function ownFolder(string $path, string $name, string $what = 'folder'): string
    {
        $data = realpath($this->app->cfg->dataDir) ?: rtrim($this->app->cfg->dataDir, '/');
        $real = realpath($path);
        $no = function (string $why) use ($path, $name, $what): never {
            Log::warn("connector $name: not started, its $what $path $why");
            throw new \RuntimeException("The connector's $what ($path) $why: it is not started. Set its cwd to its own folder (connectors/<name>) in Settings → Connectors.");
        };
        if ($real === false || !is_dir($real)) $no('does not exist');
        if (str_starts_with("$data/", rtrim($real, '/') . '/')) $no('is the data folder or holds it');
        if (!str_starts_with($real, "$data/")) return $real;
        $n = fn(string $s) => trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($s)), '_');
        $rel = explode('/', substr($real, strlen("$data/")));
        $ok = match ($rel[0]) {
            'ms-playwright' => true,
            'connectors-home' => isset($rel[1]) && $n($rel[1]) === $n($name),
            'connectors' => isset($rel[1]) && ($n($rel[1]) === $n($name) || (preg_match('/^\.(.+)-[0-9a-f]+$/', $rel[1], $t) && $n($t[1]) === $n($name))), // its folder, or its install folder
            default => false,
        };
        if (!$ok) $no('is a part of the data folder that is not its own');
        return $real;
    }

    /**
     * The bubblewrap command line for a local server: system programs read-only, network on (connectors talk to
     * services), its folder and home writable, the files named on its command line read-only; the rest of the
     * data folder (keys, mail, documents) out of sight.
     */
    public function sandboxArgv(array $cmd, string $cwd, string $home, array $env, bool $browsers = false, array $writable = [], string $name = ''): array
    {
        $a = [Shell::binary(), '--die-with-parent', '--new-session', '--unshare-all', '--share-net',
            '--ro-bind', '/usr', '/usr', '--ro-bind-try', '/opt', '/opt', '--proc', '/proc', '--dev', '/dev', '--tmpfs', '/dev/shm', '--tmpfs', '/tmp'];
        array_push($a, ...Shell::links());
        foreach (['/etc/alternatives', '/etc/ssl', '/etc/ca-certificates', '/etc/fonts', '/etc/localtime', '/etc/mime.types', '/etc/passwd', '/etc/group',
                  '/etc/resolv.conf', '/etc/hosts', '/etc/nsswitch.conf', '/etc/gai.conf', '/etc/php', '/etc/python3'] as $e) array_push($a, '--ro-bind-try', $e, $e);
        $data = rtrim($this->app->cfg->dataDir, '/') . '/';
        $name = $name !== '' ? $name : basename($home);
        $cwd = $this->ownFolder($cwd, $name, 'working folder');
        $home = $this->ownFolder($home, $name, 'home folder');
        foreach (array_unique(array_merge([$home, $cwd], array_map(fn($w) => $this->ownFolder($w, $name, 'folder'), $writable))) as $d) array_push($a, '--bind', $d, $d);
        if ($browsers) array_push($a, '--ro-bind-try', ConnectorPackage::browsers($this->app->cfg->dataDir), ConnectorPackage::browsers($this->app->cfg->dataDir));
        $realData = rtrim((string)(realpath($data) ?: $data), '/') . '/';
        foreach ($cmd as $part) { // a script given by its path (node /opt/x/server.js): visible, read-only; never something of the data folder
            if ($part === '' || $part[0] !== '/' || !is_file($part) || str_starts_with($part, $data) || str_starts_with($part, '/usr/')) continue;
            // 1.72.13: what it leads to counts, not how it is written (tests/more/mcpcwd.php): never the data folder through a
            // link; and /usr is already shown, so /bin/sh (where /bin is the sandbox's link to usr/bin) is not bound over it
            $real = (string)realpath($part);
            if ($real === '' || str_starts_with($real, $realData) || str_starts_with($real, '/usr/')) continue;
            array_push($a, '--ro-bind', $part, $part);
        }
        array_push($a, '--chdir', $cwd, '--clearenv');
        foreach ($env as $k => $v) array_push($a, '--setenv', (string)$k, (string)$v);
        return array_merge($a, $cmd);
    }

    private function stdio(array $s, string $method, array|object $params, int $timeout): array
    {
        $sandbox = self::sandboxed($s);
        $home = $sandbox ? $this->homeOf($s) : (getenv('HOME') ?: $this->app->cfg->dataDir);
        $env = ['PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin', 'HOME' => $home, 'LANG' => 'C.UTF-8'];
        if (isset($s['source']['library_file'])) $env['PLAYWRIGHT_BROWSERS_PATH'] = ConnectorPackage::browsers($this->app->cfg->dataDir);
        foreach ((array)($s['env'] ?? []) as $k => $v) $env[(string)$k] = (string)$v;
        $cmd = array_merge([(string)$s['command']], array_map('strval', (array)($s['args'] ?? [])));
        $err = tempnam(sys_get_temp_dir(), 'mcp');
        $cwd = (string)($s['cwd'] ?? ''); // relative: inside the data folder (connectors installed from the library)
        $cwd = $cwd === '' ? ($sandbox ? $home : $this->app->cfg->dataDir) : ($cwd[0] === '/' ? $cwd : $this->app->cfg->dataDir . '/' . $cwd);
        if (isset($s['source']['library_file']) && $method === 'tools/call') $this->browserFor($cwd);
        if ($sandbox) { $cmd = $this->sandboxArgv($cmd, $cwd, $home, $env, isset($s['source']['library_file']), [], (string)($s['_name'] ?? '')); $cwd = $this->ownFolder($cwd, (string)($s['_name'] ?? ''), 'working folder'); }
        Privacy::note('mcp:' . ($s['_name'] ?? preg_replace('/[^a-z0-9]+/', '_', strtolower(basename((string)$s['command'])))), 'connector', is_array($params) ? strlen((string)json_encode($params)) : 0); // 1.68.3: a local connector can reach out on its own
        $proc = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $err, 'w']], $pipes, $cwd, $env); // a missing command: said by the exception below, not as a PHP warning too
        if (!is_resource($proc)) throw new \RuntimeException("could not start {$s['command']}");
        try {
            $send = fn(array $m) => @fwrite($pipes[0], json_encode(['jsonrpc' => '2.0'] + $m, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"); // a server already stopped: said by $wait below ("the server stopped"), not as a PHP warning too
            stream_set_blocking($pipes[1], false);
            $deadline = microtime(true) + $timeout; $buf = '';
            $wait = function (int $id) use ($pipes, &$buf, $deadline, $proc, $err): array {
                while (true) {
                    while (($nl = strpos($buf, "\n")) !== false) {
                        $line = trim(substr($buf, 0, $nl)); $buf = substr($buf, $nl + 1);
                        $m = json_decode($line, true);
                        if (is_array($m) && ($m['id'] ?? null) === $id && !isset($m['method'])) {
                            if (isset($m['error'])) throw new \RuntimeException('server error: ' . ($m['error']['message'] ?? json_encode($m['error'])));
                            return (array)($m['result'] ?? []);
                        }
                    }
                    if (microtime(true) > $deadline) throw new \RuntimeException('no answer in time');
                    $r = [$pipes[1]]; $w = $e = null;
                    if (@stream_select($r, $w, $e, 0, 200000)) {
                        $chunk = fread($pipes[1], 65536);
                        if ($chunk !== '' && $chunk !== false) { $buf .= $chunk; continue; }
                    }
                    if (!proc_get_status($proc)['running'] && feof($pipes[1])) {
                        throw new \RuntimeException('the server stopped: ' . mb_substr(trim((string)file_get_contents($err)), -400));
                    }
                }
            };
            $send(['id' => 1, 'method' => 'initialize', 'params' => self::initialize()]);
            $this->hello = $wait(1);
            $send(['method' => 'notifications/initialized']);
            $send(['id' => 2, 'method' => $method, 'params' => $params]);
            return $wait(2);
        } finally {
            @fclose($pipes[0]); @fclose($pipes[1]);
            proc_terminate($proc); proc_close($proc);
            @unlink($err);
        }
    }

    /** Remote server: with the headers of mcp.json, or the OAuth sign-in (renewed once if refused). */
    private function http(array $s, string $method, array|object $params, int $timeout): array
    {
        $name = (string)($s['_name'] ?? '');
        $explicit = (bool)array_filter(array_keys((array)($s['headers'] ?? [])), fn($k) => strcasecmp((string)$k, 'Authorization') === 0);
        $oauth = $this->app->mcpOAuth();
        $token = !$explicit && $name !== '' ? $oauth->accessToken($name) : null;
        try {
            return $this->httpOnce($s, $method, $params, $timeout, $token);
        } catch (McpAuthRequired $e) {
            if ($explicit) throw new \RuntimeException('the server refused the credentials (HTTP 401): check the headers in mcp.json');
            if ($token !== null && ($fresh = $oauth->accessToken($name, true)) !== null) return $this->httpOnce($s, $method, $params, $timeout, $fresh);
            throw new McpAuthRequired("$name needs you to sign in: Settings → Connectors → Sign in", $e->metadata);
        }
    }

    private function httpOnce(array $s, string $method, array|object $params, int $timeout, ?string $token): array
    {
        $session = null;
        $post = function (array $msg) use ($s, &$session, $timeout, $token): array {
            $headers = ['Content-Type: application/json', 'Accept: application/json, text/event-stream', 'MCP-Protocol-Version: ' . self::PROTOCOL];
            foreach ((array)($s['headers'] ?? []) as $k => $v) $headers[] = "$k: $v";
            if ($token !== null) $headers[] = "Authorization: Bearer $token";
            if ($session) $headers[] = "Mcp-Session-Id: $session";
            $respHeaders = [];
            [$code, $body, $err] = Http::raw((string)$s['url'], [CURLOPT_POST => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => json_encode(['jsonrpc' => '2.0'] + $msg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), CURLOPT_USERAGENT => 'Talixio',
                CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$respHeaders) { if (str_contains($h, ':')) { [$k, $v] = explode(':', $h, 2); $respHeaders[strtolower(trim($k))] = trim($v); } return strlen($h); }]);
            if ($code === 0) throw new \RuntimeException("cannot reach {$s['url']}: $err");
            if ($code === 401) { // sign-in needed (or the token was refused): where to sign in is in WWW-Authenticate
                preg_match('/resource_metadata="?([^",\s]+)/i', $respHeaders['www-authenticate'] ?? '', $mm);
                throw new McpAuthRequired('sign-in needed', $mm[1] ?? null);
            }
            if ($code === 403) throw new \RuntimeException('access refused (HTTP 403)' . ($token !== null ? ': the account you signed in with lacks the rights for this' : ': check the headers in mcp.json'));
            if ($code >= 400) throw new \RuntimeException("HTTP $code: " . mb_substr(trim($body), 0, 300));
            if (isset($respHeaders['mcp-session-id'])) $session = $respHeaders['mcp-session-id'];
            if (!isset($msg['id'])) return [];
            $messages = [];
            if (str_contains($respHeaders['content-type'] ?? '', 'text/event-stream')) {
                foreach (preg_split('/\r?\n\r?\n/', $body) as $block) {
                    $data = '';
                    foreach (preg_split('/\r?\n/', $block) as $line) if (str_starts_with($line, 'data:')) $data .= ltrim(substr($line, 5));
                    if ($data !== '' && is_array($m = json_decode($data, true))) $messages[] = $m;
                }
            } else {
                $m = json_decode($body, true);
                $messages = is_array($m) && array_is_list($m) ? $m : [$m];
            }
            foreach ($messages as $m) {
                if (is_array($m) && ($m['id'] ?? null) === $msg['id'] && !isset($m['method'])) {
                    if (isset($m['error'])) throw new \RuntimeException('server error: ' . ($m['error']['message'] ?? json_encode($m['error'])));
                    return (array)($m['result'] ?? []);
                }
            }
            throw new \RuntimeException('unexpected answer: ' . mb_substr(trim($body), 0, 300));
        };
        $this->hello = $post(['id' => 1, 'method' => 'initialize', 'params' => self::initialize()]);
        $post(['method' => 'notifications/initialized']);
        return $post(['id' => 2, 'method' => $method, 'params' => $params]);
    }
}
