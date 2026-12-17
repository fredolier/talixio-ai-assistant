<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The Android app's signed APK, served by the assistant (1.125.0, J6-3; PRD R297). The owner puts it in place with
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
        $meta = json_decode((string)@file_get_contents($this->dir() . '/talia.json'), true) ?: [];
        $ok = is_file($this->path()) && preg_match('/^\d+\.\d+\.\d+$/', (string)($meta['version'] ?? ''));
        return ['available' => (bool)$ok, 'version' => $ok ? $meta['version'] : null, 'size' => $ok ? (int)filesize($this->path()) : 0, 'sha256' => $ok ? ($meta['sha256'] ?? null) : null];
    }

    /** Puts an APK in place. A file that is no APK (a zip holding AndroidManifest.xml) or a bad version is refused. */
    public function install(string $file, string $version): array
    {
        if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) throw new \InvalidArgumentException('The version is x.y.z, as in VERSION.');
        if (!is_file($file) || filesize($file) > 200 * 1048576) throw new \InvalidArgumentException('No such file, or larger than 200 MB.');
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::RDONLY) !== true || $zip->locateName('AndroidManifest.xml') === false) throw new \InvalidArgumentException('This is not an APK.');
        $zip->close();
        @mkdir($this->dir(), 0700, true);
        $tmp = $this->path() . '.tmp';
        if (!copy($file, $tmp) || !rename($tmp, $this->path())) throw new \RuntimeException('Could not copy the APK.');
        file_put_contents($this->dir() . '/talia.json', (string)json_encode(['version' => $version, 'sha256' => hash_file('sha256', $this->path()), 'at' => time()]));
        return $this->info();
    }
}
