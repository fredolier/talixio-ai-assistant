<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Talia for Windows (desktop/: talia-pc.exe, the application's installer), served by the assistant like the Android app: the
 * repository's CI puts it on the pre-release « talia-pc » (talia-pc.json and talia-pc.exe, workflow talia-pc.yml); the
 * server takes it beside the app's build (TALIXIO_TALIA_BUILD, its private-repository token included) and offers it on
 * Talia's screen. Checked against its description (sha256) and as a Windows program (it starts with « MZ »).
 */
final class TaliaPc
{
    private const MAX = 150 * 1048576;

    /** 1.309.0: before the assistant's address, at the end of the program served (Windows runs it all the same): desktop/installer.iss reads it. */
    public const MARK = "\nTALIXIO-ADDRESS ";

    public function __construct(private App $app) {}

    public function dir(): string { return $this->app->cfg->dataDir . '/pc'; }

    public function path(): string { return $this->dir() . '/talia-pc.exe'; }

    public function info(): array
    {
        $meta = JsonFile::read($this->dir() . '/talia-pc.json');
        $ok = is_file($this->path()) && preg_match('/^\d+\.\d+\.\d+$/', (string)($meta['version'] ?? ''));
        return ['available' => (bool)$ok, 'version' => $ok ? $meta['version'] : null, 'size' => $ok ? (int)filesize($this->path()) : 0, 'sha256' => $ok ? ($meta['sha256'] ?? null) : null];
    }

    /** The program to download now, with this assistant's address of today at its end: nothing to type on the PC. */
    public function download(): string
    {
        $file = $this->dir() . '/talia-pc.json'; $meta = JsonFile::read($file); $address = $this->app->shares()->baseUrl();
        if ($address === '' || ($meta['address'] ?? '') === $address) return $this->path();
        $size = (int)($meta['size'] ?? filesize($this->path())); // as published, without an address written before
        $exe = (string)file_get_contents($this->path(), length: $size) . self::MARK . $address . "\n";
        $this->put($exe);
        JsonFile::write($file, ['size' => $size, 'address' => $address] + $meta);
        return $this->path();
    }

    private function put(string $exe): void
    {
        $tmp = $this->path() . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, $exe) !== strlen($exe) || !rename($tmp, $this->path())) { @unlink($tmp); throw new \RuntimeException('Could not save the program.'); }
    }

    /** The description's address: beside the app's build, in the release « talia-pc ». '' when the build is off. */
    public function url(): string
    {
        $b = $this->app->taliaApp()->buildUrl();
        if ($b === '') return '';
        $w = (string)preg_replace('#/talia-build/talia-unsigned\.json$#', '/talia-pc/talia-pc.json', $b);
        return $w !== $b ? $w : (string)preg_replace('#/[^/]+$#', '/talia-pc.json', $b);
    }

    /**
     * Brings the newest build when it is newer than the one served; looked at every 6 hours (every 15 minutes while there
     * is none, or it is older than this server), or now with $force.
     * @return array{state: string, info: array, error?: string}
     */
    public function refresh(bool $force = false): array
    {
        $url = $this->url();
        $info = $this->info();
        if ($url === '') return ['state' => 'off', 'info' => $info];
        $last = (int)$this->app->store->get('talia.pc.checked', '0');
        $behind = !$info['available'] || TaliaApp::newer(Version::get()['number'] ?? '0.0.0', (string)$info['version']);
        if (!$force && time() - $last < ($behind ? 900 : 6 * 3600)) return ['state' => 'later', 'info' => $info];
        $this->app->store->set('talia.pc.checked', (string)time());
        try {
            $ta = $this->app->taliaApp();
            $d = json_decode($ta->fetch($url, 20000), true);
            $v = (string)($d['version'] ?? '');
            if (!is_array($d) || !preg_match('/^\d+\.\d+\.\d+$/', $v) || !preg_match('/^[0-9a-f]{64}$/', (string)($d['sha256'] ?? ''))) throw new \RuntimeException('The PC build\'s description is not readable.');
            if ($info['available'] && !TaliaApp::newer($v, (string)$info['version'])) return ['state' => 'current', 'info' => $info];
            $name = (string)($d['exe'] ?? 'talia-pc.exe');
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\.exe$/', $name)) throw new \RuntimeException('The program name in the description is not allowed.');
            $exe = $ta->fetch((string)preg_replace('#/[^/]+$#', '/', $url) . rawurlencode($name), self::MAX);
            if (!hash_equals((string)$d['sha256'], hash('sha256', $exe))) throw new \RuntimeException('The program does not match its description (sha256).');
            if (!str_starts_with($exe, 'MZ')) throw new \RuntimeException('This is not a Windows program.');
            @mkdir($this->dir(), 0700, true);
            $this->put($exe);
            JsonFile::write($this->dir() . '/talia-pc.json', ['version' => $v, 'sha256' => $d['sha256'], 'at' => time()]);
            Log::info("talia pc: version $v served");
            return ['state' => 'updated', 'info' => $this->info()];
        } catch (\Throwable $e) {
            Log::info('talia pc: no new build taken: ' . $e->getMessage());
            return ['state' => 'error', 'error' => $e->getMessage(), 'info' => $info];
        }
    }
}
