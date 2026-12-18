<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The Android app's signed APK, served by the assistant (1.125.1, J6-3; PRD R297). The owner puts it in place with
 * « talixio talia-apk <file.apk> <version> » (the release workflow builds it, signed with the owner's key); the phone
 * downloads it from Talia's screen, and the app offers the update when the server holds a newer version.
 */
final class TaliaApp
{
    public function __construct(private App $app) {}

    private function dir(): string { return $this->app->cfg->dataDir . '/android'; }
    public function path(): string { return $this->dir() . '/talia.apk'; }

    /** ['available' => bool, 'version' => '1.2.3'|null, 'size' => bytes, 'sha256' => hex|null] */
    public function info(): array
    {
        $meta = JsonFile::read($this->dir() . '/talia.json');
        $ok = is_file($this->path()) && preg_match('/^\d+\.\d+\.\d+$/', (string)($meta['version'] ?? ''));
        return ['available' => (bool)$ok, 'version' => $ok ? $meta['version'] : null, 'size' => $ok ? (int)filesize($this->path()) : 0, 'sha256' => $ok ? ($meta['sha256'] ?? null) : null];
    }

    /**
     * 1.133.0: where the repository's CI puts the app unsigned (a release « talia-build », updated at each version), the
     * server signs it with its own key (ApkSigner) and serves it: the owner has nothing to do. On by itself on a server
     * installed with install.sh (the updater's); elsewhere TALIXIO_TALIA_BUILD=on, or the address of another build (a
     * fork); « off » stops it.
     */
    public const BUILD = 'https://github.com/fredolier/talixio-ai-assistant/releases/download/talia-build/talia-unsigned.json';

    private function buildUrl(): string
    {
        $u = trim((string)(getenv('TALIXIO_TALIA_BUILD') ?: ''));
        if ($u === '') return $this->app->updater()->installed() ? self::BUILD : '';
        return match ($u) { 'off' => '', 'on' => self::BUILD, default => $u };
    }

    /** GET over https, redirects followed by hand (each address through Http's check and journal), at most $max bytes. */
    private function fetch(string $url, int $max): string
    {
        for ($hop = 0; $hop < 5; $hop++) {
            $local = (bool)preg_match('#^http://(?:127\.0\.0\.1|localhost)(?::\d+)?/#', $url); // a build on this machine (and the tests)
            if (!str_starts_with($url, 'https://') && !$local) throw new \RuntimeException('Not an https address: ' . mb_substr($url, 0, 120));
            [$code, $body, $h] = Privacy::as('talia app', fn() => Privacy::approved(fn() => Http::request('GET', $url, ['Accept: application/octet-stream, application/json'], null, 300,
                [CURLOPT_MAXFILESIZE => $max, CURLOPT_PROTOCOLS => $local ? CURLPROTO_HTTP : CURLPROTO_HTTPS])));
                        if ($code >= 300 && $code < 400 && ($loc = (string)($h['location'] ?? '')) !== '') { $url = Http::resolveUrl($url, $loc); continue; }
            if ($code !== 200) throw new \RuntimeException("HTTP $code from " . (string)parse_url($url, PHP_URL_HOST));
            if (strlen($body) > $max) throw new \RuntimeException('Too large.');
            return $body;
        }
        throw new \RuntimeException('Too many redirects.');
    }

    /**
     * Brings the newest build and signs it here, when it is newer than the one served. Looked at every 6 hours (every 15
     * minutes while the app served is older than this server), or now with $force. An APK put in place by the owner with
     * their own key (talia-apk) is never replaced: another key would stop its updates.
     * @return array{state: string, info: array}
     */
    public function refresh(bool $force = false): array
    {
        $url = $this->buildUrl();
        $info = $this->info();
        $meta = JsonFile::read($this->dir() . '/talia.json');
        if ($url === '') return ['state' => 'off', 'info' => $info];
        if (($meta['signer'] ?? 'owner') === 'owner' && $info['available']) return ['state' => 'owner', 'info' => $info];
        $behind = !$info['available'] || self::newer(Version::get()['number'] ?? '0.0.0', (string)$info['version']);
        $last = (int)$this->app->store->get('talia.build.checked', '0');
        if (!$force && time() - $last < ($behind ? 900 : 6 * 3600)) return ['state' => 'later', 'info' => $info];
        $this->app->store->set('talia.build.checked', (string)time());
        try { return $this->bring($url, $info); }
        catch (\Throwable $e) { Log::info('talia app: no new build taken: ' . $e->getMessage()); return ['state' => 'error', 'error' => $e->getMessage(), 'info' => $info]; }
    }

    private function bring(string $url, array $info): array
    {
        $b = json_decode($this->fetch($url, 20000), true);
        $v = (string)($b['version'] ?? '');
        if (!is_array($b) || !preg_match('/^\d+\.\d+\.\d+$/', $v) || !preg_match('/^[0-9a-f]{64}$/', (string)($b['sha256'] ?? ''))) throw new \RuntimeException('The build\'s description is not readable.');
        if ($info['available'] && !self::newer($v, (string)$info['version'])) return ['state' => 'current', 'info' => $info];
        $name = (string)($b['apk'] ?? 'talia-unsigned.apk');
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\.apk$/', $name)) throw new \RuntimeException('The APK name in the build description is not allowed.');
        $apk = $this->fetch(preg_replace('#/[^/]+$#', '/', $url) . rawurlencode($name), 150 * 1048576);
        if (!hash_equals((string)$b['sha256'], hash('sha256', $apk))) throw new \RuntimeException('The APK does not match its description (sha256).');
        $tmp = tempnam(sys_get_temp_dir(), 'talia-apk') . '.apk';
        try {
            file_put_contents($tmp, $apk);
            $this->signer()->sign($tmp);
            $out = $this->install($tmp, $v, 'server');
        } finally { @unlink($tmp); }
        Log::info("talia app: version $v signed here and served");
        return ['state' => 'updated', 'info' => $out];
    }

    public function signer(): ApkSigner { return new ApkSigner($this->dir()); }

    /** « 1.10.0 » newer than « 1.9.3 » */
    public static function newer(string $a, string $b): bool { return version_compare($a, $b, '>'); }

    /** Puts an APK in place. A file that is no APK (a zip holding AndroidManifest.xml) or a bad version is refused. */
    public function install(string $file, string $version, string $signer = 'owner'): array
    {
        if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) throw new \InvalidArgumentException('The version is x.y.z, as in VERSION.');
        if (!is_file($file) || filesize($file) > 200 * 1048576) throw new \InvalidArgumentException('No such file, or larger than 200 MB.');
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::RDONLY) !== true || $zip->locateName('AndroidManifest.xml') === false) throw new \InvalidArgumentException('This is not an APK.');
        $zip->close();
        @mkdir($this->dir(), 0700, true);
        $tmp = $this->path() . '.tmp';
        if (!copy($file, $tmp) || !rename($tmp, $this->path())) throw new \RuntimeException('Could not copy the APK.');
        JsonFile::write($this->dir() . '/talia.json', ['version' => $version, 'sha256' => hash_file('sha256', $this->path()), 'at' => time(), 'signer' => $signer]);
        return $this->info();
    }
}
