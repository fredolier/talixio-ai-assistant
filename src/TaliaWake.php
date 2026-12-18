<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Talia's wake word for the Android app (J6-1, 1.161.0; study docs/design/talia/wake-word-android.md): the three
 * openWakeWord models the app runs on the phone (melspectrogram.onnx and embedding_model.onnx, openWakeWord's own,
 * Apache 2.0; talia.onnx, the word « Talia », trained in this repository by tools/wakeword), served by the assistant so
 * that a model trained again reaches the phone without a new app. Nothing of the sound leaves the phone: the app only
 * downloads these files.
 *
 * Where they come from: the pre-release « talia-wake » of the repository (talia-wake.json and the three files, put there
 * by the « wake word » workflow), looked at with the app's build (TALIXIO_TALIA_BUILD: on by itself on a server
 * installed with install.sh, « off » stops both); or put in place by hand with « talixio talia-wake <folder> [threshold] ».
 */
final class TaliaWake
{
    public const FILES = ['melspectrogram.onnx', 'embedding_model.onnx', 'talia.onnx'];
    private const MAX = 20 * 1048576;

    public function __construct(private App $app) {}

    public function dir(): string { return $this->app->cfg->dataDir . '/android/wake'; }

    /**
     * ['available' => bool, 'model' => string|null, 'threshold' => float, 'patience' => int, 'files' => [name => ['sha256', 'size']]]
     * patience: how many 80 ms chunks in a row must reach the threshold (the trainer chose it with the threshold).
     */
    public function info(): array
    {
        $meta = JsonFile::read($this->dir() . '/wake.json');
        $files = [];
        foreach (self::FILES as $f) {
            $p = $this->dir() . '/' . $f;
            $sha = (string)($meta['files'][$f] ?? '');
            if (!is_file($p) || !preg_match('/^[0-9a-f]{64}$/', $sha)) return ['available' => false, 'model' => null, 'threshold' => 0.5, 'patience' => 1, 'files' => []];
            $files[$f] = ['sha256' => $sha, 'size' => (int)filesize($p)];
        }
        return ['available' => true, 'model' => (string)($meta['model'] ?? ''), 'threshold' => self::threshold($meta['threshold'] ?? 0.5), 'patience' => self::patience($meta['patience'] ?? 1), 'files' => $files];
    }

    public function path(string $name): ?string
    {
        return in_array($name, self::FILES, true) && is_file($this->dir() . '/' . $name) ? $this->dir() . '/' . $name : null;
    }

    private static function threshold(mixed $t): float
    {
        return is_numeric($t) ? max(0.05, min(0.99, (float)$t)) : 0.5;
    }

    private static function patience(mixed $p): int
    {
        return is_numeric($p) ? max(1, min(5, (int)$p)) : 1;
    }

    /** The description's address: beside the app's build, in the release « talia-wake ». '' when the build is off. */
    public function url(): string
    {
        $b = $this->app->taliaApp()->buildUrl();
        if ($b === '') return '';
        $w = (string)preg_replace('#/talia-build/talia-unsigned\.json$#', '/talia-wake/talia-wake.json', $b);
        return $w !== $b ? $w : (string)preg_replace('#/[^/]+$#', '/talia-wake.json', $b);
    }

    /**
     * Brings the newest models when they differ from the ones served; looked at every 6 hours (every 15 minutes while
     * there are none), or now with $force. Models put in place by hand are not replaced.
     * @return array{state: string, info: array, error?: string}
     */
    public function refresh(bool $force = false): array
    {
        $url = $this->url();
        $info = $this->info();
        if ($url === '') return ['state' => 'off', 'info' => $info];
        if ($info['available'] && (JsonFile::read($this->dir() . '/wake.json')['by'] ?? '') === 'owner') return ['state' => 'owner', 'info' => $info];
        $last = (int)$this->app->store->get('talia.wake.checked', '0');
        if (!$force && time() - $last < ($info['available'] ? 6 * 3600 : 900)) return ['state' => 'later', 'info' => $info];
        $this->app->store->set('talia.wake.checked', (string)time());
        try {
            $ta = $this->app->taliaApp();
            $d = json_decode($ta->fetch($url, 20000), true);
            if (!is_array($d) || !is_array($d['files'] ?? null)) throw new \RuntimeException('The wake word\'s description is not readable.');
            $want = [];
            foreach (self::FILES as $f) {
                $sha = (string)($d['files'][$f] ?? '');
                if (!preg_match('/^[0-9a-f]{64}$/', $sha)) throw new \RuntimeException("No sha256 for $f in the description.");
                $want[$f] = $sha;
            }
            if ($info['available'] && array_map(fn($x) => $x['sha256'], $info['files']) === $want && self::threshold($d['threshold'] ?? 0.5) === $info['threshold'] && self::patience($d['patience'] ?? 1) === $info['patience']) return ['state' => 'current', 'info' => $info];
            $base = (string)preg_replace('#/[^/]+$#', '/', $url);
            $got = [];
            foreach ($want as $f => $sha) {
                $got[$f] = ($info['files'][$f]['sha256'] ?? '') === $sha ? (string)file_get_contents($this->dir() . '/' . $f) : $ta->fetch($base . $f, self::MAX);
                if (!hash_equals($sha, hash('sha256', $got[$f]))) throw new \RuntimeException("$f does not match its description (sha256).");
            }
            return ['state' => 'updated', 'info' => $this->put($got, (string)($d['model'] ?? ''), self::threshold($d['threshold'] ?? 0.5), 'build', self::patience($d['patience'] ?? 1))];
        } catch (\Throwable $e) {
            Log::info('talia wake word: no new model taken: ' . $e->getMessage());
            return ['state' => 'error', 'error' => $e->getMessage(), 'info' => $info];
        }
    }

    /** By hand: a folder holding the three files. Each must be an ONNX model (a protobuf, not a page or a script). */
    public function install(string $folder, mixed $threshold = 0.5, mixed $patience = 1): array
    {
        $got = [];
        foreach (self::FILES as $f) {
            $p = rtrim($folder, '/') . '/' . $f;
            if (!is_file($p) || filesize($p) > self::MAX) throw new \InvalidArgumentException("$f is missing in $folder, or larger than 20 MB.");
            $got[$f] = (string)file_get_contents($p);
        }
        return $this->put($got, 'by hand ' . date('Y-m-d'), self::threshold($threshold), 'owner', self::patience($patience));
    }

    /** @param array<string,string> $got name => bytes */
    private function put(array $got, string $model, float $threshold, string $by, int $patience = 1): array
    {
        foreach ($got as $f => $bytes) {
            // an ONNX file is a protobuf ModelProto: field 1 (ir_version, a varint) first; refuses a page, a script, an archive
            if (strlen($bytes) < 64 || $bytes[0] !== "\x08") throw new \InvalidArgumentException("$f is not an ONNX model.");
        }
        @mkdir($this->dir(), 0700, true);
        $shas = [];
        foreach ($got as $f => $bytes) {
            $tmp = $this->dir() . '/' . $f . '.tmp';
            if (file_put_contents($tmp, $bytes) !== strlen($bytes) || !rename($tmp, $this->dir() . '/' . $f)) throw new \RuntimeException("Could not write $f.");
            $shas[$f] = hash('sha256', $bytes);
        }
        JsonFile::write($this->dir() . '/wake.json', ['model' => mb_substr($model, 0, 80), 'threshold' => $threshold, 'patience' => $patience, 'files' => $shas, 'at' => time(), 'by' => $by]);
        Log::info('talia wake word: model ' . $model . ' served');
        return $this->info();
    }
}
