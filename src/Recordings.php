<?php
declare(strict_types=1);
namespace Talixio;

/**
 * A recording saved while it is made (1.41.0): the browser sends a piece every few seconds, appended in order, so a closed
 * tab, a dead battery or a lost network loses at most the last seconds. Finished, it becomes a file like any upload;
 * left unfinished, it is offered back when the app opens again. One folder: <data>/recordings/<id>.part + <id>.json.
 */
final class Recordings
{
    public const MAX_BYTES = 2_000_000_000; // about 100 hours at the recorder's 32 kbit/s: a runaway, not a meeting
    public const KEEP_DAYS = 7;             // an interrupted recording nobody came back for

    public function __construct(private App $app) {}

    private function dir(): string
    {
        $d = $this->app->cfg->dataDir . '/recordings';
        if (!is_dir($d)) @mkdir($d, 0700, true);
        return $d;
    }

    private function meta(string $id): ?array
    {
        if (!preg_match('/^[a-f0-9]{16}$/', $id)) return null;
        $m = json_decode((string)@file_get_contents($this->dir() . "/$id.json"), true);
        return is_array($m) ? $m : null;
    }

    private function put(string $id, array $m): void
    {
        $f = $this->dir() . "/$id.json";
        JsonFile::write($f, $m, 0600, JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function start(string $name, string $mime, string $folder, bool $meeting): array
    {
        $this->sweep();
        $id = bin2hex(random_bytes(8));
        $name = Library::cleanName($name !== '' ? $name : 'recording.webm');
        $mime = preg_match('#^audio/[\w.+-]+(;.*)?$#', $mime) ? $mime : 'audio/webm';
        touch($this->dir() . "/$id.part");
        $m = ['id' => $id, 'name' => $name, 'mime' => $mime, 'folder' => $folder, 'meeting' => $meeting, 'next' => 0, 'bytes' => 0, 'created' => time(), 'updated' => time()];
        $this->put($id, $m);
        return $m;
    }

    /**
     * Appends piece $seq when it is the next one. A piece sent again (its answer was lost) is acknowledged, not appended twice;
     * one sent ahead of a missing piece is refused with the one expected, so the browser sends that first.
     * @return array{0:int,1:array} HTTP status and answer
     */
    public function chunk(string $id, int $seq, string $data): array
    {
        $m = $this->meta($id) ?? throw new \DomainException('This recording is not on the server any more.');
        if ($seq < $m['next']) return [200, ['next' => $m['next'], 'bytes' => $m['bytes']]];
        if ($seq > $m['next']) return [409, ['error' => 'a piece is missing', 'next' => $m['next']]];
        if ($m['bytes'] + strlen($data) > self::MAX_BYTES) throw new \LengthException('This recording is too long.');
        $fh = fopen($this->dir() . "/$id.part", 'ab');
        if (!$fh || !flock($fh, LOCK_EX)) throw new \RuntimeException('could not save the recording');
        try {
            // another request may have appended it while this one waited; or discarded it (1.163.0: the piece in flight when
            // the recording was cancelled brought it back, the browser suite's « recording: cancelled » check, flaky in CI)
            $m = $this->meta($id);
            if ($m === null) { @unlink($this->dir() . "/$id.part"); throw new \DomainException('This recording is not on the server any more.'); }
            if ($seq !== $m['next']) return [$seq < $m['next'] ? 200 : 409, ['next' => $m['next'], 'bytes' => $m['bytes']]];
            fwrite($fh, $data); fflush($fh);
            $m['next']++; $m['bytes'] += strlen($data); $m['updated'] = time();
            $this->put($id, $m);
        } finally { flock($fh, LOCK_UN); fclose($fh); }
        return [200, ['next' => $m['next'], 'bytes' => $m['bytes']]];
    }

    /**
     * The recording becomes a file in the library (its duration read, like any upload); returns [file id, meeting].
     * 1.221.0: when the browser says it sent $live pieces to transcribe as it went and all of them are here, their text is the
     * file's text: the summary starts at once, nothing is transcribed twice. A piece missing: the whole file, as before.
     */
    public function finish(string $id, string $name = '', int $live = 0): array
    {
        $m = $this->meta($id) ?? throw new \DomainException('This recording is not on the server any more.');
        $part = $this->dir() . "/$id.part";
        if (!$m['bytes'] || !is_file($part)) { $this->discard($id); throw new \DomainException('Nothing was recorded.'); }
        $fid = $this->app->files()->save($part, $name !== '' ? Library::cleanName($name) : $m['name'], $m['mime'], $m['folder'] !== '' ? $m['folder'] : Library::INBOX);
        $said = $live > 0 ? $this->liveText($id) : null;
        if ($said !== null && $said['n'] >= $live && !$said['missing'] && trim($said['text']) !== '') $this->app->files()->knownText($fid, $said['text']);
        @unlink($part); @unlink($this->dir() . "/$id.json"); @unlink($this->dir() . "/$id.live.json");
        return [$fid, (bool)$m['meeting']];
    }

    /** Seconds of audio in each piece the browser sends to be transcribed as the meeting goes (it cuts them itself). */
    public const LIVE_SECONDS = 30;

    /**
     * 1.221.0: a piece of a meeting, a standalone file of about LIVE_SECONDS, transcribed now (by the rules of the recording's
     * folder and space, like the file it will become), with the end of the transcript so far, so a voice keeps its label.
     * Kept next to the recording until it is finished or discarded. A piece sent again replaces its text.
     */
    public function live(string $id, int $seq, string $audio, string $ext): array
    {
        $m = $this->meta($id) ?? throw new \DomainException('This recording is not on the server any more.');
        if ($seq < 0 || $seq > 20000) throw new \DomainException('This recording is not on the server any more.');
        $so = $this->liveText($id);
        $before = implode("\n", array_slice(array_filter($so['pieces'], fn($k) => $k < $seq, ARRAY_FILTER_USE_KEY), -3));
        $taint = Privacy::$taint;
        Privacy::raise($this->app->privacy()->folderLevel((string)$m['folder']));
        try {
            $t = $this->app->transcriber();
            $text = ($before !== '' ? $t->continuing($before) : $t)->transcribe(['path' => $audio, 'name' => "live.$ext", 'mime' => "audio/$ext"], true);
        } finally { Privacy::$taint = $taint; }
        $text = Transcriber::shift(trim($text), $seq * self::LIVE_SECONDS);
        $f = $this->dir() . "/$id.live.json";
        $fh = fopen($f . '.lock', 'c');
        if ($fh) flock($fh, LOCK_EX);
        try {
            if ($this->meta($id) === null) throw new \DomainException('This recording is not on the server any more.');
            $all = json_decode((string)@file_get_contents($f), true) ?: [];
            $all[(string)$seq] = $text;
            JsonFile::write($f, $all, 0600, JSON_INVALID_UTF8_SUBSTITUTE);
        } finally { if ($fh) { flock($fh, LOCK_UN); fclose($fh); @unlink($f . '.lock'); } }
        return ['seq' => $seq, 'text' => $text];
    }

    /** The meeting transcribed so far: its pieces in order, how many, whether one before the last is missing. */
    public function liveText(string $id): array
    {
        if (!preg_match('/^[a-f0-9]{16}$/', $id)) return ['text' => '', 'n' => 0, 'missing' => false, 'pieces' => []];
        $all = json_decode((string)@file_get_contents($this->dir() . "/$id.live.json"), true) ?: [];
        $pieces = [];
        foreach ($all as $k => $v) $pieces[(int)$k] = (string)$v;
        ksort($pieces);
        $n = $pieces ? max(array_keys($pieces)) + 1 : 0;
        return ['text' => implode("\n", array_filter($pieces, fn($p) => trim($p) !== '')), 'n' => $n, 'missing' => count($pieces) < $n, 'pieces' => $pieces];
    }

    public function discard(string $id): void
    {
        if (!preg_match('/^[a-f0-9]{16}$/', $id)) return;
        $part = $this->dir() . "/$id.part";
        $fh = is_file($part) ? @fopen($part, 'rb') : false; // a piece being appended finishes first (chunk() holds this lock)
        if ($fh) flock($fh, LOCK_EX);
        @unlink($this->dir() . "/$id.json"); @unlink($part); @unlink($this->dir() . "/$id.live.json");
        if ($fh) { flock($fh, LOCK_UN); fclose($fh); }
    }

    /** Unfinished recordings, newest first, with how long they are when ffprobe can tell. */
    public function pending(): array
    {
        $this->sweep();
        $out = [];
        foreach (glob($this->dir() . '/*.json') ?: [] as $f) {
            $m = json_decode((string)file_get_contents($f), true);
            if (!is_array($m) || !$m['bytes']) continue;
            $out[] = $m + ['duration' => Files::duration($this->dir() . "/{$m['id']}.part")];
        }
        usort($out, fn($a, $b) => $b['updated'] <=> $a['updated']);
        return $out;
    }

    /** Recordings nobody came back for in a week, and empty ones left by a start that never sent anything. */
    private function sweep(): void
    {
        foreach (glob($this->dir() . '/*.json') ?: [] as $f) {
            $m = json_decode((string)@file_get_contents($f), true);
            $age = time() - (int)($m['updated'] ?? 0);
            if (!is_array($m) || $age > self::KEEP_DAYS * 86400 || (!$m['bytes'] && $age > 86400)) $this->discard((string)($m['id'] ?? basename($f, '.json')));
        }
    }
}
