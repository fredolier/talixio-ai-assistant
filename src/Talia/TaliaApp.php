<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The Android app's signed APK, served by the assistant (1.126.1, J6-3; PRD R297). The owner puts it in place with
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

    // ---------- the version on the phone (1.305.0) ----------

    private const PHONE = 'talia.phone';

    /** The app says its version with each request (Session.kt): kept when it asks what the server offers. */
    public function seen(string $ua): void
    {
        if (preg_match('#^Talia/(\d+\.\d+\.\d+)#', $ua, $m)) $this->app->store->set(self::PHONE, $m[1]);
    }

    public static function asksVersion(string $text): bool
    {
        $t = mb_strtolower(CodeSessionAsk::plain($text)); $app = "(?:l'app(?:li(?:cation)?)?\\s+(?:de\\s+)?|the\\s+)?talia(?:'s app|\\s+app)?(?:\\s+(?:sur mon téléphone|android|on my phone))?";
        return (bool)preg_match('/^' . CodeSessionAsk::ASIDE . "(?:(?:ai-je|est-ce que j'ai|j'ai|do i have|have i got)\\s+(?:bien\\s+)?(?:la|the)\\s+(?:bonne|dernière|right|latest)\\s+version\\s+(?:de|d'|of)\\s*$app|(?:est-ce que\\s+)?$app\\s+est(?:-elle| elle)?\\s+(?:bien\\s+)?à jour|(?:quelle version de|which version of)\\s+$app(?:\\s+(?:ai-je|j'ai|do i have))?|is\\s+$app\\s+up to date)$/u", $t);
    }

    public function versionText(): string
    {
        $mine = (string)$this->app->store->get(self::PHONE, ''); $offered = (string)($this->info()['version'] ?? ''); $v = ['mine' => $mine, 'offered' => $offered];
        return I18n::t($this->app, match (true) {
            $offered === '' && $mine === '' => 'This assistant does not offer the Talia app yet: Settings → Talia.',
            $offered === '' => 'Your phone has Talia {mine}. This assistant offers none to compare it with.',
            $mine === '' => 'This assistant offers Talia {offered}. I have not seen your phone\'s yet: open Talia on it, then ask me again.',
            self::newer($offered, $mine) => 'No: your phone has Talia {mine}, and {offered} is ready. Open Talia on the phone and accept the update.',
            default => 'Yes: your phone has Talia {mine}, the latest this assistant offers.',
        }, $v);
    }

    /**
     * 1.133.0: where the repository's CI puts the app unsigned (a release « talia-build », updated at each version), the
     * server signs it with its own key (ApkSigner) and serves it: the owner has nothing to do. On by itself on a server
     * installed with install.sh (the updater's) and, since 1.258.0, on a Docker server; elsewhere TALIXIO_TALIA_BUILD=on, or the address of another build (a
     * fork); « off » stops it.
     */
    public const BUILD = 'https://github.com/fredolier/talixio-ai-assistant/releases/download/talia-build/talia-unsigned.json';

    public function buildUrl(): string
    {
        $u = $this->app->mainCfg->taliaBuild;
        if ($u === '') return $this->app->updater()->installed() || Updater::managed() ? self::BUILD : '';
        return match ($u) { 'off' => '', 'on' => self::BUILD, default => $u };
    }

    /**
     * 1.217.0: a private repository. With TALIXIO_TALIA_BUILD_TOKEN (a fine-grained token, Contents: Read on the
     * repository alone), an address github.com/<owner>/<repo>/releases/download/<tag>/<file> is read through GitHub's API:
     * the release by its tag, then its file by id. The token goes to the API's address only, never to the address the API
     * redirects to (the file's storage, a signed link) nor to any other host.
     */
    public static function apiFor(string $url): ?array
    {
        if (!preg_match('#^https://github\.com/([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+)/releases/download/([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+)$#', $url, $m)) return null;
        foreach ([$m[1], $m[2], $m[3], $m[4]] as $part) if ($part === '.' || $part === '..') return null;
        return ['owner' => $m[1], 'repo' => $m[2], 'tag' => $m[3], 'file' => $m[4]];
    }

    /** GET over https, redirects followed by hand (each address through Http's check and journal), at most $max bytes. */
    public function fetch(string $url, int $max): string
    {
        $token = $this->app->mainCfg->taliaBuildToken;
        if ($token !== '' && ($a = self::apiFor($url)) !== null) {
            $base = $this->app->mainCfg->taliaGithubApi . '/repos/' . rawurlencode($a['owner']) . '/' . rawurlencode($a['repo']);
            $rel = json_decode($this->get($base . '/releases/tags/' . rawurlencode($a['tag']), 2000000, 'application/vnd.github+json', $token), true);
            foreach ((array)($rel['assets'] ?? []) as $asset) {
                if (!is_array($asset) || ($asset['name'] ?? null) !== $a['file']) continue;
                $id = $asset['id'] ?? null;
                if (!is_int($id)) break;
                return $this->get($base . '/releases/assets/' . $id, $max, 'application/octet-stream', $token);
            }
            throw new \RuntimeException("No file {$a['file']} in the release {$a['tag']} (or the token cannot read it).");
        }
        return $this->get($url, $max, 'application/octet-stream, application/json', '');
    }

    /** $token goes to the API's own address only (a renamed repository's redirect stays there); the file's storage never sees it. */
    private function get(string $url, int $max, string $accept, string $token): string
    {
        $apiHost = (string)parse_url($this->app->mainCfg->taliaGithubApi, PHP_URL_HOST);
        for ($hop = 0; $hop < 5; $hop++) {
            $local = (bool)preg_match('#^http://(?:127\.0\.0\.1|localhost)(?::\d+)?/#', $url); // a build on this machine (and the tests)
            if (!str_starts_with($url, 'https://') && !$local) throw new \RuntimeException('Not an https address: ' . mb_substr($url, 0, 120));
            $headers = ['Accept: ' . $accept];
            if ($token !== '' && (string)parse_url($url, PHP_URL_HOST) === $apiHost) $headers[] = 'Authorization: Bearer ' . $token;
            [$code, $body, $h] = Privacy::as('talia app', fn() => Privacy::approved(fn() => Http::request('GET', $url, $headers, null, 300,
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
            $out = $this->signed($tmp, $v);
        } finally { @unlink($tmp); }
        Log::info("talia app: version $v signed here and served");
        return ['state' => 'updated', 'info' => $out];
    }

    /** Signs the APK $file here, with this assistant's address in it, and serves it. */
    private function signed(string $file, string $version): array
    {
        $address = $this->address();
        $this->signer()->sign($file, $address);
        return $this->install($file, $version, 'server', $address);
    }

    /** What the app opens by itself once installed: https only, the app shows nothing else. */
    private function address(): string
    {
        $url = $this->app->shares()->baseUrl();
        return str_starts_with($url, 'https://') ? $url : '';
    }

    /**
     * 1.265.0: the file to download now. Signed here before the assistant's address was known, or since moved, it is signed
     * again with the address of today; the owner's own APK stays as it is.
     */
    public function download(): string
    {
        $meta = JsonFile::read($this->dir() . '/talia.json'); $address = $this->address();
        if (($meta['signer'] ?? 'owner') === 'owner' || $address === '' || ($meta['address'] ?? '') === $address) return $this->path();
        $tmp = tempnam(sys_get_temp_dir(), 'talia-apk');
        try {
            if (!copy($this->path(), $tmp)) throw new \RuntimeException('Could not copy the APK.');
            $this->signed($tmp, (string)$meta['version']);
        } catch (\Throwable $e) { Log::info('talia app: served without the address: ' . $e->getMessage()); } // the app asks for it, then
        finally { @unlink($tmp); }
        return $this->path();
    }

    public function signer(): ApkSigner { return new ApkSigner($this->dir()); }

    /** « 1.10.0 » newer than « 1.9.3 » */
    public static function newer(string $a, string $b): bool { return version_compare($a, $b, '>'); }

    /** Puts an APK in place. A file that is no APK (a zip holding AndroidManifest.xml) or a bad version is refused. */
    public function install(string $file, string $version, string $signer = 'owner', string $address = ''): array
    {
        if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) throw new \InvalidArgumentException('The version is x.y.z, as in VERSION.');
        if (!is_file($file) || filesize($file) > 200 * 1048576) throw new \InvalidArgumentException('No such file, or larger than 200 MB.');
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::RDONLY) !== true || $zip->locateName('AndroidManifest.xml') === false) throw new \InvalidArgumentException('This is not an APK.');
        $zip->close();
        @mkdir($this->dir(), 0700, true);
        $tmp = $this->path() . '.tmp';
        if (!copy($file, $tmp) || !rename($tmp, $this->path())) throw new \RuntimeException('Could not copy the APK.');
        JsonFile::write($this->dir() . '/talia.json', ['version' => $version, 'sha256' => hash_file('sha256', $this->path()), 'at' => time(), 'signer' => $signer, 'address' => $address]);
        return $this->info();
    }
}
