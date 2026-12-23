<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Commands in a sandbox (bubblewrap): the assistant gets a Linux machine of its own to compute, convert files,
 * analyse data with Python... It sees only the system programs (read-only) and its work folder (/work, kept
 * between runs) and its own scripts (/tools, read-only); not the rest of the server, its data, keys or other processes. No network unless allowed.
 * TALIXIO_SHELL: off | ask (every command waits for your approval) | auto (runs without asking, still sandboxed).
 */
final class Shell
{
    public const MAX_OUTPUT = 30000;

    public function __construct(private App $app) {}

    /** Tests only: a stand-in for bubblewrap where it is not installed. */
    public static ?string $binaryOverride = null;

    public static function binary(): ?string
    {
        if (self::$binaryOverride !== null) return self::$binaryOverride;
        foreach (['/usr/bin/bwrap', '/usr/local/bin/bwrap'] as $b) if (is_executable($b)) return $b;
        return null;
    }

    public function enabled(): bool { return $this->app->cfg->shell !== 'off' && self::binary() !== null && self::blocked() === null; }

    /**
     * Why the sandbox cannot run here, or null. On a shared server the admin turns the sandbox on per assistant (1.70.0):
     * without it the container keeps Docker's default protections, under which bubblewrap cannot start. Commands and local
     * connectors are then refused with this, never run without the sandbox.
     */
    public static function blocked(): ?string
    {
        if (!Config::inFleet() || getenv('TALIXIO_SANDBOX') !== 'off') return null;
        return 'The sandbox is off for this assistant, so commands and local connectors cannot run. Ask your administrator to turn on the sandbox for your assistant (admin page, Actions, Sandbox).';
    }

    public function workDir(): string
    {
        // one /work per space: what a Confidential space's commands leave there is not seen from another (audit S7)
        $d = $this->app->cfg->dataDir . '/sandbox/work' . ($this->app->space > 0 ? '-' . (int)$this->app->space : '');
        if (!is_dir($d)) mkdir($d, 0700, true);
        return $d;
    }

    /** The bubblewrap command line for one shell command. */
    public function argv(string $command, bool $network): array
    {
        $a = [self::binary(), '--die-with-parent', '--new-session', '--unshare-all'];
        if ($network) $a[] = '--share-net';
        array_push($a, '--ro-bind', '/usr', '/usr', '--proc', '/proc', '--dev', '/dev', '--tmpfs', '/tmp',
            '--bind', $this->workDir(), '/work', '--ro-bind', $this->app->scripts()->dir(), '/tools', '--chdir', '/work', '--clearenv',
            '--setenv', 'HOME', '/work', '--setenv', 'PATH', '/work/.local/bin:/usr/local/bin:/usr/bin:/bin', '--setenv', 'LANG', 'C.UTF-8',
            '--setenv', 'TZ', $this->app->cfg->timezone, '--setenv', 'MPLBACKEND', 'Agg', '--setenv', 'PYTHONUNBUFFERED', '1');
        array_push($a, ...self::links());
        // what programs commonly need from /etc (certificates for https, time zones, fonts for charts); nothing secret
        foreach (['/etc/alternatives', '/etc/ssl', '/etc/ca-certificates', '/etc/fonts', '/etc/localtime', '/etc/mime.types', '/etc/python3', '/etc/matplotlibrc'] as $e) array_push($a, '--ro-bind-try', $e, $e);
        if ($network) foreach (['/etc/resolv.conf', '/etc/hosts', '/etc/nsswitch.conf', '/etc/gai.conf'] as $e) array_push($a, '--ro-bind-try', $e, $e);
        // memory 2 GB, files up to 1 GB, at most 256 processes
        array_push($a, '/bin/sh', '-c', 'ulimit -v 2097152 2>/dev/null; ulimit -f 2097152 2>/dev/null; ulimit -u 256 2>/dev/null; exec /bin/sh -c "$1"', 'sandbox', $command);
        return $a;
    }

    /**
     * Run a command; returns its output (stdout and stderr together, shortened) and exit code.
     * $files: library file ids copied into /work/in first.
     */
    public function run(string $command, array $files = [], ?int $timeout = null): string
    {
        if (($why = self::blocked()) !== null) throw new \RuntimeException($why);
        if (!$this->enabled()) throw new \RuntimeException('the sandboxed shell is off (TALIXIO_SHELL) or bubblewrap is not installed (install.sh --with-shell)');
        $timeout ??= $this->app->cfg->shellTimeout;
        $copied = [];
        foreach ($files as $id) {
            $f = $this->app->files()->get((int)$id) ?? throw new \InvalidArgumentException("no file #$id");
            if (!is_dir($this->workDir() . '/in')) mkdir($this->workDir() . '/in', 0700);
            $name = self::inName((string)$f['name']);
            copy($f['path'], $this->workDir() . "/in/$name");
            $copied[] = "in/$name";
        }
        if ($this->app->cfg->shellNetwork) Privacy::note('sandbox', 'shell', strlen($command)); // 1.68.3: with internet, whatever it reads can leave
        $proc = proc_open($this->argv($command, $this->app->cfg->shellNetwork), [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        if (!is_resource($proc)) throw new \RuntimeException('could not start the sandbox');
        stream_set_blocking($pipes[1], false);
        $out = ''; $start = microtime(true); $timedOut = false; $cut = false;
        while (true) {
            $r = [$pipes[1]]; $w = $e = null;
            if (@stream_select($r, $w, $e, 0, 200000)) {
                $chunk = fread($pipes[1], 65536);
                if ($chunk === '' || $chunk === false) { if (feof($pipes[1])) break; }
                elseif (strlen($out) < self::MAX_OUTPUT * 4) $out .= $chunk; else $cut = true;
            }
            if (!proc_get_status($proc)['running'] && feof($pipes[1])) break;
            if (microtime(true) - $start > $timeout) { $timedOut = true; break; }
        }
        if ($timedOut) { proc_terminate($proc, 9); }
        fclose($pipes[1]);
        $status = proc_get_status($proc);
        $code = proc_close($proc);
        if ($code === -1 && isset($status['exitcode'])) $code = $status['exitcode'];
        if (!mb_check_encoding($out, 'UTF-8')) $out = mb_convert_encoding($out, 'UTF-8', 'UTF-8');
        if (mb_strlen($out) > self::MAX_OUTPUT) { $out = mb_substr($out, 0, (int)(self::MAX_OUTPUT * 0.3)) . "\n[… output shortened …]\n" . mb_substr($out, -(int)(self::MAX_OUTPUT * 0.6)); }
        elseif ($cut) $out .= "\n[… output shortened …]";
        return ($copied ? 'Copied into /work: ' . implode(', ', $copied) . "\n" : '')
            . ($timedOut ? "[stopped after {$timeout} s]\n" : "[exit code $code]\n") . ($out === '' ? '(no output)' : $out);
    }

    /** The name a library file is copied under in /work/in (run). */
    public static function inName(string $name): string { return (string)preg_replace('/[^\w.() -]+/u', '_', $name); }

    /** 1.106.1: whether the copy of library file $f in /work/in differs from the file (shell_run's version_of). */
    public function inChanged(array $f): bool
    {
        $copy = $this->workDir() . '/in/' . self::inName((string)$f['name']);
        return is_file($copy) && hash_file('xxh3', $copy) !== hash_file('xxh3', (string)$f['path']);
    }

    /** Save a file from /work into the library. */
    public function save(string $path, string $folder = '', string $name = ''): array
    {
        $real = $this->inWork($path);
        $tmp = tempnam(sys_get_temp_dir(), 'shell');
        copy($real, $tmp);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($real) ?: 'application/octet-stream';
        $id = $this->app->files()->save($tmp, $name !== '' ? $name : basename($real), $mime, $folder !== '' ? $folder : (($sf = $this->app->space ? (string)($this->app->spaces()->get($this->app->space)['folder'] ?? '') : '') !== '' ? $sf : Library::INBOX), true);
        return $this->app->files()->get($id);
    }

    /** 1.105.0: a file of /work written as a new version of the library file $id (its content before kept in its versions),
     *  only with the same extension: the assistant beside a file being edited changes that file, not a new one. */
    public function saveAsVersion(string $path, int $id): array
    {
        $real = $this->inWork($path);
        $f = $this->app->files()->get($id) ?? throw new \InvalidArgumentException("no file $id in the library");
        $ext = fn(string $n) => strtolower(pathinfo($n, PATHINFO_EXTENSION));
        if ($ext($real) !== $ext((string)$f['name'])) throw new \InvalidArgumentException("$path is not a ." . $ext((string)$f['name']) . " file like {$f['name']}: save it as a new file instead");
        $tmp = tempnam(sys_get_temp_dir(), 'shell');
        copy($real, $tmp);
        return $this->app->files()->replace($id, $tmp, (new \finfo(FILEINFO_MIME_TYPE))->file($real) ?: '', false, 'assistant');
    }

    /** The real path of a file of /work, or an error when it is not one. */
    private function inWork(string $path): string
    {
        $work = realpath($this->workDir());
        $rel = ltrim(preg_replace('#^/?work(/|$)#', '', $path), '/');
        $real = realpath($this->workDir() . '/' . $rel);
        if (!$real || !str_starts_with($real, "$work/") || !is_file($real)) throw new \InvalidArgumentException("no file $path in /work");
        return $real;
    }

    /** A merged-/usr system's top folders, which are links into /usr: the sandbox makes the same links (shared with Mcp::sandboxArgv). */
    public static function links(): array
    {
        $a = [];
        foreach (['bin', 'lib', 'lib64', 'sbin'] as $l) if (is_link("/$l")) array_push($a, '--symlink', "usr/$l", "/$l");
        return $a;
    }

    /**
     * Can bubblewrap make its sandbox here (1.72.26, "talixio sandbox-check", run by the admin page in the assistant's
     * container)? It runs the real sandbox's command line (argv) with an empty command, so the check and the sandbox
     * cannot drift apart again. [true, ''] it starts; [false, bubblewrap's words] bubblewrap itself was refused (a
     * namespace, a mount, a permission); [null, why] it cannot be told: no bubblewrap, the sandbox turned off, or it
     * started and then something inside failed (a program not found is not "cannot start").
     */
    public static function probe(App $app): array
    {
        if (self::binary() === null) return [null, 'bubblewrap is not installed'];
        if (($why = self::blocked()) !== null) return [null, $why];
        $out = []; $code = -1;
        exec(implode(' ', array_map('escapeshellarg', (new self($app))->argv('exit 0', false))) . ' 2>&1 </dev/null', $out, $code);
        $out = trim(implode("\n", $out));
        if ($code === 0) return [true, ''];
        // bubblewrap's own messages start with "bwrap: "; "bwrap: execvp X" is the program inside not being found
        if (preg_match('/^bwrap: (?!execvp )/m', $out)) return [false, mb_substr($out, 0, 300)];
        return [null, mb_substr($out, 0, 300) ?: "exit $code"];
    }

    /** Can the sandbox start here (user namespaces allowed)? */
    public function check(): string
    {
        if (self::binary() === null) throw new \RuntimeException('bubblewrap is not installed (install.sh --with-shell)');
        if (($why = self::blocked()) !== null) throw new \RuntimeException($why);
        $out = $this->run('echo sandbox-ok; python3 --version 2>&1 || true', [], 20);
        if (!str_contains($out, 'sandbox-ok')) throw new \RuntimeException('bubblewrap cannot start: ' . mb_substr($out, 0, 300));
        return trim(preg_replace('/^\[exit code 0\]\n/', '', $out));
    }
}
