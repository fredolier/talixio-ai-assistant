<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Talia's voice (J0-3, 1.166.0): the phone's own voice, or a Piper voice made on this server (Piper: rhasspy's neural
 * text to speech, offline, GPL-3.0; its voices on huggingface.co/rhasspy/piper-voices, each with its licence). Nothing goes
 * out: the text is read on this machine, the sound goes back to the phone.
 *
 * Piper itself is installed by you (`pip install piper-tts`, or the binary of a Piper release): the command is found on
 * the PATH, or set with TALIXIO_PIPER. The voices are in <data>/voices (name.onnx + name.onnx.json), brought with
 * « talixio talia-voice fetch <name> » (checked against the md5 of the voices' index; TALIXIO_PIPER_VOICES for a mirror)
 * or put there by hand. On a Docker server the admin turns both on (Services → Talia's voice): Piper and its voices are
 * then in a shared read-only folder, named by TALIXIO_PIPER and TALIXIO_SHARED_VOICES (FleetServices).
 */
final class TaliaVoice
{
    private const INDEX = 'https://huggingface.co/rhasspy/piper-voices/resolve/main/';
    private const MAX_MODEL = 200 * 1048576;
    public const MAX_TEXT = 1200;

    public function __construct(private App $app) {}

    public function dir(): string { return $this->app->cfg->dataDir . '/voices'; }

    /** The voice's model file: one of this assistant's, else one the server shares; '' when there is none. */
    private function file(string $voice): string
    {
        foreach ([$this->dir(), $this->app->mainCfg->sharedVoices] as $d) if ($d !== '' && is_file("$d/$voice.onnx") && is_file("$d/$voice.onnx.json")) return "$d/$voice.onnx";
        return '';
    }

    /** The Piper command: TALIXIO_PIPER, else « piper » on the PATH; '' when there is none. */
    public function piper(): string
    {
        $p = $this->app->mainCfg->piper;
        if ($p !== '') return is_file($p) && is_executable($p) ? $p : '';
        foreach (explode(PATH_SEPARATOR, (string)getenv('PATH')) as $d) {
            if ($d !== '' && is_file("$d/piper") && is_executable("$d/piper")) return "$d/piper";
        }
        return '';
    }

    private static function valid(string $name): bool { return (bool)preg_match('/^[A-Za-z]{2,3}_[A-Za-z]{2}-[A-Za-z0-9_]{1,40}-(?:x_low|low|medium|high)$/', $name); }

    /** The voices installed: [['id', 'name', 'lang', 'speakers']], sorted; empty when Piper is missing. */
    public function voices(): array
    {
        if ($this->piper() === '') return [];
        $out = []; $shared = $this->app->mainCfg->sharedVoices;
        foreach (array_merge(glob($this->dir() . '/*.onnx') ?: [], $shared !== '' ? (glob("$shared/*.onnx") ?: []) : []) as $f) {
            $id = basename($f, '.onnx');
            if (!self::valid($id) || $this->file($id) !== $f) continue; // no settings, or this assistant has its own copy
            $cfg = json_decode((string)file_get_contents("$f.json"), true) ?: [];
            [$lang, $who, $quality] = explode('-', $id);
            $out[] = ['id' => $id, 'name' => ucfirst(str_replace('_', ' ', $who)) . " ($quality)", 'lang' => str_replace('_', '-', $lang), 'speakers' => max(1, (int)($cfg['num_speakers'] ?? 1))];
        }
        usort($out, fn($a, $b) => [$a['lang'], $a['id']] <=> [$b['lang'], $b['id']]);
        return $out;
    }

    /** What the Talia screen shows: is Piper there, and its voices. */
    public function info(): array
    {
        return ['piper' => $this->piper() !== '', 'voices' => $this->voices()];
    }

    /**
     * The text read by a Piper voice: WAV bytes. Piper gets the text on its standard input, never on a command line,
     * and the voice must be one of the installed ones (no path).
     */
    public function say(string $voice, string $text, int $timeout = 30): string
    {
        $piper = $this->piper();
        if ($piper === '') throw new \RuntimeException('Piper is not installed on this server.');
        $model = self::valid($voice) ? $this->file($voice) : '';
        if ($model === '') throw new \InvalidArgumentException('No such voice on this server.');
        $text = trim((string)preg_replace('/\s+/u', ' ', str_replace("\0", '', $text)));
        if ($text === '') throw new \InvalidArgumentException('Nothing to say.');
        $text = mb_substr($text, 0, self::MAX_TEXT);
        $out = tempnam(sys_get_temp_dir(), 'talia-voice-');
        try {
            // a Piper installed by hand may come with an onnxruntime that reports its use to Microsoft (1.29 and later): turned off
            $proc = proc_open([$piper, '-m', $model, '-f', $out], [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']], $pipes, dirname($model),
                ['ORT_DISABLE_TELEMETRY' => '1'] + getenv());
            if (!is_resource($proc)) throw new \RuntimeException('Piper could not start.');
            fwrite($pipes[0], $text . "\n"); fclose($pipes[0]);
            stream_set_blocking($pipes[2], false);
            $err = ''; $end = microtime(true) + $timeout;
            while (($st = proc_get_status($proc))['running']) {
                $err .= (string)stream_get_contents($pipes[2]);
                if (microtime(true) > $end) { proc_terminate($proc, 9); fclose($pipes[2]); proc_close($proc); throw new \RuntimeException('Piper took too long.'); }
                usleep(20000);
            }
            $err .= (string)stream_get_contents($pipes[2]); fclose($pipes[2]); proc_close($proc);
            $wav = (string)@file_get_contents($out);
            if ($st['exitcode'] !== 0 || strlen($wav) < 44 || !str_starts_with($wav, 'RIFF') || substr($wav, 8, 4) !== 'WAVE') {
                Log::info('talia voice: piper failed: ' . mb_substr(trim($err), -300));
                throw new \RuntimeException('Piper made no sound.');
            }
            return $wav;
        } finally { @unlink($out); }
    }

    /**
     * Brings a voice from rhasspy/piper-voices: its model and its settings, each checked against the md5 the index gives
     * (and the model must be ONNX). Returns the voice as voices() lists it.
     */
    public function fetch(string $voice): array
    {
        if (!self::valid($voice)) throw new \InvalidArgumentException('A voice name is like fr_FR-siwis-medium.');
        $ta = $this->app->taliaApp();
        $base = rtrim($this->app->mainCfg->piperVoices ?: self::INDEX, '/') . '/'; // a mirror, or the tests' fake
        $index = json_decode($ta->fetch($base . 'voices.json', 5 * 1048576), true);
        $entry = is_array($index) ? ($index[$voice] ?? null) : null;
        if (!is_array($entry) || !is_array($entry['files'] ?? null)) throw new \InvalidArgumentException("No voice $voice in Piper's index.");
        $got = [];
        foreach ($entry['files'] as $path => $f) {
            $path = (string)$path;
            $name = basename($path);
            if ($name !== "$voice.onnx" && $name !== "$voice.onnx.json") continue;
            if (!preg_match('#^[a-z]{2,3}/[A-Za-z_]+/[A-Za-z0-9_]+/[a-z_]+/' . preg_quote($name, '#') . '$#', $path)) throw new \RuntimeException("Unexpected path in Piper's index: $path");
            $bytes = $ta->fetch($base . $path, self::MAX_MODEL);
            if (!hash_equals(strtolower((string)($f['md5_digest'] ?? '')), md5($bytes))) throw new \RuntimeException("$name does not match Piper's index (md5).");
            $got[$name] = $bytes;
        }
        return $this->put($voice, $got);
    }

    /** By hand: a folder holding name.onnx and name.onnx.json. */
    public function install(string $folder, string $voice): array
    {
        if (!self::valid($voice)) throw new \InvalidArgumentException('A voice name is like fr_FR-siwis-medium.');
        $got = [];
        foreach (["$voice.onnx", "$voice.onnx.json"] as $n) {
            $p = rtrim($folder, '/') . "/$n";
            if (!is_file($p) || filesize($p) > self::MAX_MODEL) throw new \InvalidArgumentException("$n is missing in $folder, or too large.");
            $got[$n] = (string)file_get_contents($p);
        }
        return $this->put($voice, $got);
    }

    /** @param array<string,string> $got */
    private function put(string $voice, array $got): array
    {
        $model = $got["$voice.onnx"] ?? ''; $cfg = $got["$voice.onnx.json"] ?? '';
        if (strlen($model) < 64 || $model[0] !== "\x08") throw new \InvalidArgumentException("$voice.onnx is not an ONNX model.");
        if (!is_array(json_decode($cfg, true))) throw new \InvalidArgumentException("$voice.onnx.json is not readable.");
        @mkdir($this->dir(), 0700, true);
        foreach ($got as $n => $bytes) {
            $tmp = $this->dir() . "/$n.tmp";
            if (file_put_contents($tmp, $bytes) !== strlen($bytes) || !rename($tmp, $this->dir() . "/$n")) throw new \RuntimeException("Could not write $n.");
        }
        Log::info("talia voice: $voice installed");
        foreach ($this->voices() as $v) if ($v['id'] === $voice) return $v;
        return ['id' => $voice, 'name' => $voice, 'lang' => '', 'speakers' => 1]; // Piper is not there yet: installed all the same
    }
}
