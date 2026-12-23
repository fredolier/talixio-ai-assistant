<?php
declare(strict_types=1);
namespace Talixio;

/**
 * A local MCP connector installed from the library: the person uploads the server's folder as a .zip (e.g. in
 * /Connecteurs), picks it in Settings → Connectors (or "Install as a connector" on the file), fills in what it
 * needs (URL, account...), and it is unpacked in data/connectors/<name>, its Node dependencies installed, and
 * added to the connectors. No SSH, no administrator. It runs like any connector the person could already declare.
 * A public GitHub repository works too: its address is enough, the archive is fetched into /Connecteurs first.
 */
final class ConnectorPackage
{
    private const MAX_BYTES = 80 << 20; // unpacked
    private const MAX_FILES = 20000;
    private const SKIP_ENV = ['NODE_ENV', 'HOME', 'PATH', 'PWD', 'DEBUG', 'TERM', 'LANG', 'TZ', 'PORT', 'HOST', 'CI', 'NODE_OPTIONS', 'TMPDIR', 'USER', 'SHELL'];

    public const FOLDER = '/Connecteurs';
    private const MAX_DOWNLOAD = 40 << 20;
    /** @var callable|null fn(string $url): string, the archive (tests run without the network) */
    public static $fetch = null;

    public function __construct(private App $app) {}

    /**
     * github.com/owner/repo, with /tree/<branch>/<folder> for a server in a sub-folder, .git or git@ addresses.
     * @return array{owner:string,repo:string,ref:string,dir:string}
     */
    public static function parseGithub(string $url): array
    {
        $u = trim($url);
        $u = preg_replace('#^git@github\.com:#i', 'https://github.com/', $u);
        $u = preg_replace('#^(?:https?://)?(?:www\.)?github\.com/#i', '', $u, 1, $n);
        if (!$n || !preg_match('#^([A-Za-z0-9-]{1,39})/([A-Za-z0-9._-]{1,100}?)(?:\.git)?(?:/(?:tree|blob)/([^/?\#]+)((?:/[^/?\#]+)*))?/?(?:[?\#].*)?$#', $u, $m)) {
            throw new \InvalidArgumentException('Give the address of a GitHub repository, like https://github.com/owner/repo.');
        }
        $dir = trim(rawurldecode($m[4] ?? ''), '/');
        if (preg_match('#(^|/)\.\.?(/|$)#', $dir)) throw new \InvalidArgumentException('Give the address of a GitHub repository, like https://github.com/owner/repo.');
        return ['owner' => $m[1], 'repo' => $m[2], 'ref' => rawurldecode($m[3] ?? '') ?: 'HEAD', 'dir' => $dir];
    }

    /**
     * The commit a GitHub address points to now (its branch, tag or HEAD): what gets fetched is pinned to it, so the code
     * the user approved is the code installed, even if the repository changes in between (audit S6).
     */
    public static function commitOf(string $url): string
    {
        $g = self::parseGithub($url);
        if (preg_match('/^[0-9a-f]{40}$/', $g['ref'])) return $g['ref'];
        $api = Config::GITHUB_API . "/repos/{$g['owner']}/{$g['repo']}/commits/" . rawurlencode($g['ref']);
        if (self::$fetch) $body = (string)(self::$fetch)($api);
        else {
            [$code, $body] = Http::safeGet($api, 2_000_000, 30);
            if ($code === 404 || $code === 422) throw new \InvalidArgumentException("GitHub has no public repository {$g['owner']}/{$g['repo']}" . ($g['ref'] !== 'HEAD' ? " with the branch {$g['ref']}" : '') . ' (a private one cannot be fetched: download it as a .zip and put it in the library).');
            if ($code !== 200) throw new \RuntimeException("GitHub answered $code for $api.");
        }
        $sha = (string)(json_decode($body, true)['sha'] ?? trim($body));
        if (!preg_match('/^[0-9a-f]{40}$/', $sha)) throw new \RuntimeException('GitHub did not say which commit this is.');
        return $sha;
    }

    /** Fetches a public GitHub repository into /Connecteurs as a .zip (only the sub-folder asked for), at $commit (else the one it points to now). @return array what inspect() says, with the file id and the commit */
    public function fromGithub(string $url, string $commit = ''): array
    {
        $g = self::parseGithub($url);
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('php-zip is missing (sudo ./install.sh again).');
        if ($commit !== '' && !preg_match('/^[0-9a-f]{40}$/', $commit)) throw new \InvalidArgumentException('not a commit id');
        $commit = $commit !== '' ? $commit : self::commitOf($url);
        $archive = "https://github.com/{$g['owner']}/{$g['repo']}/archive/$commit.zip";
        if (self::$fetch) $body = (string)(self::$fetch)($archive);
        else {
            [$code, $body] = Http::safeGet($archive, self::MAX_DOWNLOAD, 120);
            if ($code === 404) throw new \InvalidArgumentException("GitHub has no public repository {$g['owner']}/{$g['repo']}" . ($g['ref'] !== 'HEAD' ? " with the branch {$g['ref']}" : '') . ' (a private one cannot be fetched: download it as a .zip and put it in the library).');
            if ($code !== 200) throw new \RuntimeException("GitHub answered $code for $archive.");
        }
        $base = $this->dir(); if (!is_dir($base)) mkdir($base, 0700, true);
        $tmp = "$base/.download-" . bin2hex(random_bytes(4)) . '.zip';
        file_put_contents($tmp, $body); unset($body);
        try {
            $z = new \ZipArchive();
            if ($z->open($tmp) !== true) throw new \RuntimeException('What GitHub sent is not a .zip archive.');
            if ($g['dir'] !== '') $this->keepFolder($z, $tmp, $g['dir']);
            else $z->close();
            $name = self::slug($g['dir'] !== '' ? basename($g['dir']) : $g['repo']) . '.zip';
            $lib = $this->app->library();
            foreach ($this->app->store->q('SELECT id FROM files WHERE folder = ? AND name = ? AND deleted_at IS NULL', [self::FOLDER, $name])->fetchAll() as $old) {
                $lib->deleteFile((int)$old['id']); // the previous download of the same repository (it stays in the trash)
            }
            $id = $this->app->files()->save($tmp, $name, 'application/zip', self::FOLDER);
        } finally {
            if (is_file($tmp)) unlink($tmp);
        }
        $src = json_decode($this->app->store->get('connector_sources', ''), true) ?: [];
        $src[$id] = "https://github.com/{$g['owner']}/{$g['repo']}" . ($g['ref'] !== 'HEAD' || $g['dir'] !== '' ? "/tree/{$g['ref']}" . ($g['dir'] !== '' ? "/{$g['dir']}" : '') : '');
        $this->app->store->set('connector_sources', json_encode(array_slice($src, -50, null, true), JSON_UNESCAPED_SLASHES));
        Log::info("connector: fetched {$src[$id]} into the library (file #$id)");
        return $this->inspect($id) + ['github' => $src[$id], 'commit' => $commit];
    }

    /** Rewrites the archive with only one of its folders (GitHub puts everything under repo-branch/). */
    private function keepFolder(\ZipArchive $z, string $path, string $dir): void
    {
        $keep = [];
        for ($i = 0; $i < $z->numFiles; $i++) {
            $n = (string)$z->getNameIndex($i);
            $rel = preg_replace('#^[^/]+/#', '', $n); // without repo-branch/
            if (str_starts_with($rel, "$dir/") && !str_ends_with($rel, '/')) $keep[substr($rel, strlen($dir) + 1)] = $i;
        }
        if (!$keep) { $z->close(); throw new \InvalidArgumentException("There is no folder \"$dir\" in this repository."); }
        $out = new \ZipArchive(); $new = "$path.part";
        $out->open($new, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $bytes = 0;
        foreach ($keep as $rel => $i) {
            $z->getExternalAttributesIndex($i, $opsys, $attr);
            if ($opsys === \ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) continue; // no symbolic links
            if (($bytes += (int)$z->statIndex($i)['size']) > self::MAX_BYTES) { $z->close(); $out->close(); @unlink($new); throw new \InvalidArgumentException('This folder is too big for a connector (80 MB).'); }
            $out->addFromString($rel, (string)$z->getFromIndex($i));
            $out->setExternalAttributesName($rel, $opsys, $attr);
        }
        $z->close(); $out->close();
        rename($new, $path);
    }

    public function dir(): string { return $this->app->cfg->dataDir . '/connectors'; }

    /** The .zip files of the library (candidates). */
    public function packages(): array
    {
        $rows = $this->app->store->q("SELECT id, name, folder, size, created FROM files WHERE lower(name) LIKE '%.zip' AND deleted_at IS NULL ORDER BY (folder LIKE '/Connect%') DESC, created DESC LIMIT 200")->fetchAll();
        return array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'folder' => $r['folder'], 'size' => (int)$r['size']], $rows);
    }

    public static function slug(string $s): string
    {
        $s = strtolower(preg_replace('/\.zip$/i', '', basename($s)));
        $s = trim(preg_replace('/[^a-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s), '-');
        return substr($s, 0, 40) ?: 'connector';
    }

    private function zip(int $fileId): array
    {
        $f = $this->app->files()->get($fileId) ?? throw new \InvalidArgumentException('No such file in the library.');
        if (!preg_match('/\.zip$/i', $f['name'])) throw new \InvalidArgumentException('A connector is installed from a .zip of its folder.');
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('php-zip is missing (sudo ./install.sh again).');
        $z = new \ZipArchive();
        if ($z->open($f['path']) !== true) throw new \InvalidArgumentException('This .zip cannot be opened.');
        // the files, without the folder they were zipped in (mcp/src/server.js → src/server.js)
        $names = [];
        for ($i = 0; $i < $z->numFiles; $i++) {
            $n = str_replace('\\', '/', (string)$z->getNameIndex($i));
            if ($n === '' || str_starts_with($n, '__MACOSX/') || str_ends_with($n, '/')) continue;
            if (str_starts_with($n, '/') || preg_match('#(^|/)\.\.(/|$)#', $n)) continue; // nothing outside its folder
            $names[$i] = $n;
        }
        if (!$names) throw new \InvalidArgumentException('This .zip is empty.');
        $first = array_map(fn($n) => explode('/', $n)[0], $names);
        $prefix = count(array_unique($first)) === 1 && array_filter($names, fn($n) => str_contains($n, '/')) === $names ? $first[array_key_first($first)] . '/' : '';
        $files = [];
        foreach ($names as $i => $n) $files[$i] = substr($n, strlen($prefix));
        return [$f, $z, $files];
    }

    /** What the .zip holds: how to start it, which settings it reads, whether it has dependencies. */
    public function inspect(int $fileId): array
    {
        [$f, $z, $files] = $this->zip($fileId);
        $read = fn(string $rel) => ($i = array_search($rel, $files, true)) !== false ? (string)$z->getFromIndex($i) : null;
        $pkg = json_decode((string)$read('package.json'), true);
        $has = fn(string $rel) => in_array($rel, $files, true);
        $entry = null; $runtime = 'node';
        if (is_array($pkg)) {
            $bin = $pkg['bin'] ?? null;
            foreach ([is_string($bin) ? $bin : (is_array($bin) ? reset($bin) : null), $pkg['main'] ?? null] as $c) {
                $c = $c ? ltrim(preg_replace('#^\./#', '', (string)$c), '/') : null;
                if ($c && $has($c)) { $entry = $c; break; }
            }
        }
        foreach (['src/server.js', 'server.js', 'index.js', 'src/index.js', 'dist/index.js', 'build/index.js', 'server.mjs', 'index.mjs'] as $c) if (!$entry && $has($c)) $entry = $c;
        foreach (['server.py', 'main.py', 'src/server.py', '__main__.py'] as $c) if (!$entry && $has($c)) { $entry = $c; $runtime = 'python'; }
        $env = [];
        $text = '';
        foreach ($files as $i => $n) {
            if (str_contains($n, 'node_modules/') || !preg_match('/\.(m?js|cjs|ts|py)$|(^|\/)\.env\.(example|sample)$|^README/i', $n)) continue;
            if (strlen($text) > 4 << 20) break;
            $text .= "\n" . $z->getFromIndex($i);
        }
        preg_match_all('/process\.env(?:\.([A-Z][A-Z0-9_]{2,})|\[\s*[\'"]([A-Z][A-Z0-9_]{2,})[\'"]\s*\])|os\.(?:environ(?:\.get)?\s*[\[(]\s*|getenv\s*\(\s*)[\'"]([A-Z][A-Z0-9_]{2,})[\'"]|^\s*([A-Z][A-Z0-9_]{2,})=/m', $text, $m, PREG_SET_ORDER);
        foreach ($m as $x) { $k = $x[1] ?: ($x[2] ?? '') ?: ($x[3] ?? '') ?: ($x[4] ?? ''); if ($k !== '' && !in_array($k, self::SKIP_ENV, true)) $env[$k] = true; }
        $z->close();
        $name = self::slug(is_array($pkg) && !empty($pkg['name']) ? preg_replace('#^@[^/]+/#', '', (string)$pkg['name']) : $f['name']);
        $current = $this->app->mcp()->servers()[str_replace('-', '_', $name)] ?? null;
        return ['file' => $fileId, 'file_name' => $f['name'], 'name' => $name, 'runtime' => $runtime, 'entry' => $entry,
            'deps' => is_array($pkg) && !empty($pkg['dependencies']) && !in_array('node_modules/', array_map(fn($n) => substr($n, 0, 13), $files), true),
            'build' => is_array($pkg) && !$entry && !empty($pkg['scripts']['build']),
            'env' => array_keys($env), 'values' => $current ? array_combine(array_keys($cur = (array)($current['env'] ?? [])), array_map(fn($k, $v) => preg_match('/PASS|SECRET|TOKEN|KEY/i', "$k") ? '' : (string)$v, array_keys($cur), $cur)) : [], // secrets stay on the server
            'installed' => (bool)$current, 'files' => count($files)];
    }

    /** Unpack, then finish in the background (dependencies, connector added, tools listed). */
    public function install(int $fileId, string $name, array $env, bool $background = true): array
    {
        $name = self::slug($name);
        $info = $this->inspect($fileId);
        if (!$info['entry'] && !$info['build']) throw new \InvalidArgumentException('No server found in this .zip (package.json with "bin" or "main", src/server.js, server.js, index.js or server.py).');
        if ($info['runtime'] === 'node' && trim((string)shell_exec('command -v node 2>/dev/null')) === '') throw new \RuntimeException('Node.js is not installed on this server (sudo ./install.sh --with-node; it is in the Docker image).');
        $clean = [];
        $old = $this->app->mcp()->servers()[str_replace('-', '_', $name)]['env'] ?? [];
        foreach ($env as $k => $v) {
            if (!preg_match('/^[A-Z][A-Z0-9_]{1,60}$/', (string)$k)) continue;
            $v = trim((string)$v);
            if ($v === '' && isset($old[$k])) $v = (string)$old[$k]; // a secret left empty keeps its value
            if ($v !== '') $clean[$k] = mb_substr($v, 0, 2000);
        }
        // unpack into a new folder, then swap (the previous version stays until it works)
        [, $z, $files] = $this->zip($fileId);
        $base = $this->dir(); if (!is_dir($base)) mkdir($base, 0700, true);
        $tmp = "$base/.$name-" . bin2hex(random_bytes(4));
        mkdir($tmp, 0700);
        $bytes = 0; $count = 0;
        try {
            foreach ($files as $i => $rel) {
                if ($rel === '' || str_starts_with($rel, '/') || preg_match('#(^|/)\.\.(/|$)#', $rel)) continue; // nothing outside its folder
                if (preg_match('#(^|/)node_modules/#', $rel)) continue; // dependencies come from npm, never from the .zip (whose cli.js would then be run)
                $st = $z->statIndex($i);
                if (++$count > self::MAX_FILES || ($bytes += (int)$st['size']) > self::MAX_BYTES) throw new \InvalidArgumentException('This .zip is too big for a connector (80 MB, 20 000 files).');
                $attr = 0; $z->getExternalAttributesIndex($i, $opsys, $attr);
                if ($opsys === \ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) continue; // no symbolic links
                $to = "$tmp/$rel";
                if (!is_dir(dirname($to))) mkdir(dirname($to), 0700, true);
                $in = $z->getStream((string)$z->getNameIndex($i));
                $out = fopen($to, 'wb'); stream_copy_to_stream($in, $out); fclose($out); fclose($in);
                if ($opsys === \ZipArchive::OPSYS_UNIX && ($attr >> 16) & 0100) chmod($to, 0700);
            }
        } catch (\Throwable $e) {
            $z->close(); exec('rm -rf ' . escapeshellarg($tmp));
            throw $e;
        }
        $z->close();
        $github = (json_decode($this->app->store->get('connector_sources', ''), true) ?: [])[$fileId] ?? null;
        $state = ['name' => $name, 'state' => 'running', 'step' => 'unpacked', 'ts' => time(), 'tmp' => basename($tmp), 'file' => $fileId,
            'runtime' => $info['runtime'], 'entry' => $info['entry'], 'deps' => $info['deps'], 'build' => $info['build'], 'env' => Secrets::sealArray($clean)] + ($github ? ['github' => $github] : []);
        $this->setState($state);
        if ($background) Background::start([PHP_BINARY, dirname(__DIR__, 2) . '/bin/talixio', 'connector-install'], $this->app->cfg->dataDir . '/connectors/install.log');
        Log::info("connector $name: installing from library file #$fileId");
        return ['ok' => true, 'name' => $name];
    }

    private function setState(array $s): void { $this->app->store->set('connector_install', json_encode($s + ['ts' => time()], JSON_UNESCAPED_SLASHES)); }

    /** An install from before finish() dropped the connector's keys left them in its state: taken out (Secrets::migrate). */
    public function forgetKeys(): bool
    {
        $s = json_decode($this->app->store->get('connector_install', ''), true) ?: [];
        if (!isset($s['env']) || ($s['state'] ?? '') === 'running') return false;
        unset($s['env']);
        $this->setState($s);
        return true;
    }

    /** For the web app: no env values (they may be secrets). */
    public function status(): array
    {
        $s = json_decode($this->app->store->get('connector_install', ''), true) ?: ['state' => 'none'];
        unset($s['env'], $s['tmp']);
        return $s;
    }

    /** Where the browsers of Playwright-based connectors go (set for the connectors installed from the library). */
    public static function browsers(string $dataDir): string { return "$dataDir/ms-playwright"; }

    /**
     * A server that drives a browser (Playwright, Patchright) needs the Chromium it was built for, downloaded once for all
     * of them (the headless one only, unless it shows its window): the commands still to run in its folder.
     */
    public static function browserInstalls(string $dir, string $dataDir): array
    {
        $cmds = [];
        foreach (['patchright-core', 'playwright-core'] as $p) {
            if (!is_file("$dir/node_modules/$p/cli.js")) continue;
            $rev = array_column(json_decode((string)@file_get_contents("$dir/node_modules/$p/browsers.json"), true)['browsers'] ?? [], 'revision', 'name');
            $done = fn(string $b) => isset($rev[$b]) && is_file(self::browsers($dataDir) . '/' . str_replace('-', '_', $b) . "-{$rev[$b]}/INSTALLATION_COMPLETE");
            $full = trim((string)shell_exec('grep -rlE --include=*.js --include=*.mjs --exclude-dir=node_modules ' . escapeshellarg('headless:[[:space:]]*false|channel:[[:space:]]*.chromium') . ' ' . escapeshellarg($dir) . ' 2>/dev/null | head -1')) !== '';
            if ($done('chromium-headless-shell') && (!$full || $done('chromium'))) continue;
            $cmds[] = 'PLAYWRIGHT_BROWSERS_PATH=' . escapeshellarg(self::browsers($dataDir)) . " timeout 900 node node_modules/$p/cli.js install" . ($full ? '' : ' --only-shell') . ' chromium';
        }
        return $cmds;
    }

    /** The background part (talixio connector-install). */
    public function finish(): void
    {
        $s = json_decode($this->app->store->get('connector_install', ''), true) ?: [];
        if (($s['state'] ?? '') !== 'running') return;
        $env = Secrets::openArray($s['env'] ?? []);
        $base = $this->dir(); $tmp = "$base/" . $s['tmp']; $name = $s['name']; $final = "$base/$name";
        $run = function (string $cmd, string $step) use (&$s, $tmp, $name): void {
            $s['step'] = $step; $this->setState($s);
            // the repository's code (its build, the browser download) runs in the connectors' sandbox when there is one (audit S6)
            [$code, $out] = $this->app->mcp()->runInSandbox($cmd, $tmp, $name, [self::browsers($this->app->cfg->dataDir)]);
            if ($code !== 0) throw new \RuntimeException("$step: " . mb_substr(trim($out), -1200)
                . ($step === 'installing dependencies' || $step === 'building' ? "\n(For safety, the install scripts of its dependencies are not run: a connector whose dependencies need them cannot be installed this way.)" : ''));
        };
        try {
            $npm = 'npm --no-audit --no-fund --loglevel=error --ignore-scripts';
            if ($s['build']) { $run("$npm install", 'installing dependencies'); $run('npm run build', 'building'); }
            elseif ($s['deps']) $run("$npm install --omit=dev", 'installing dependencies');
            foreach (self::browserInstalls($tmp, $this->app->cfg->dataDir) as $cmd) $run($cmd, 'installing the browser');
            $entry = $s['entry'];
            if (!$entry) foreach (['dist/index.js', 'build/index.js', 'dist/server.js'] as $c) if (is_file("$tmp/$c")) { $entry = $c; break; }
            if (!$entry || !is_file("$tmp/$entry")) throw new \RuntimeException('no server file after building');
            // swap the folders, then declare it
            if (is_dir($final)) exec('rm -rf ' . escapeshellarg($final));
            rename($tmp, $final);
            $mcp = $this->app->mcp();
            $raw = json_decode($mcp->raw(), true) ?: ['mcpServers' => []];
            // paths relative to the data folder: they still hold after a move (install.sh → Docker, a transfer)
            $raw['mcpServers'][$name] = ['command' => $s['runtime'] === 'python' ? 'python3' : 'node', 'args' => [$entry], 'cwd' => "connectors/$name"]
                + ($env ? ['env' => $env] : []) + ['source' => ['library_file' => (int)$s['file']] + (isset($s['github']) ? ['github' => $s['github']] : []) + ['installed' => date('c')]]
                + array_intersect_key((array)($raw['mcpServers'][$name] ?? []), ['trust' => 1]);
            $mcp->saveRaw(json_encode($raw, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $s['step'] = 'connecting'; $this->setState($s);
            $cache = $mcp->refresh();
            $key = preg_replace('/[^a-z0-9]+/', '_', $name);
            $err = $cache[$key]['error'] ?? null;
            $s['state'] = $err ? 'failed' : 'done';
            $s['step'] = $err ? 'connecting' : 'ready';
            $s['tools'] = count($cache[$key]['tools'] ?? []);
            if ($err) $s['error'] = 'Installed, but the server did not answer: ' . mb_substr($err, 0, 600);
            Log::info("connector $name: " . ($err ? "installed, not answering ($err)" : "ready, {$s['tools']} tool(s)"));
        } catch (\Throwable $e) {
            if (is_dir($tmp)) exec('rm -rf ' . escapeshellarg($tmp));
            $s['state'] = 'failed'; $s['error'] = $e->getMessage();
            Log::warn("connector $name: {$e->getMessage()}");
        }
        unset($s['tmp'], $s['env']); // the connector's keys are in mcp.json (sealed) from here, and nowhere else
        $this->setState($s);
    }
}
