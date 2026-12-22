<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.99.0 (docs/design/explorateur.md, task 4.2): who else has a file open. There is one person per assistant, but often
 * on several windows and devices, and the assistant itself, Collabora or a share may change a file meanwhile. Each window
 * with a file open says so every 20 seconds (beat); the answer is the other windows that have it open (their device,
 * whether they have unsaved changes) and the file's content now (Library::rev), so the window can tell it changed.
 *
 * Kept in kv `presence:<file id>`: { tab: { d: device, e: editing, ts } }; a window not heard from for a minute is gone.
 */
final class Presence
{
    public const TTL = 60;

    public function __construct(private App $app) {}

    /** @return array{others: list<array{device:string, editing:bool}>, rev:string, origin:string} */
    public function beat(int $id, string $tab, string $device, bool $editing, bool $gone = false): array
    {
        $f = $this->app->files()->get($id) ?? throw new NotFound('This file no longer exists.');
        if (!preg_match('/^[A-Za-z0-9-]{8,64}$/', $tab)) throw new \InvalidArgumentException('bad window id');
        $key = "presence:$id";
        $all = json_decode($this->app->store->get($key, '{}'), true);
        $all = is_array($all) ? array_filter($all, fn($p) => is_array($p) && (int)($p['ts'] ?? 0) > time() - self::TTL) : [];
        if ($gone) { unset($all[$tab]); $this->app->files()->settle($id); } // 1.229.0: what was typed there is searchable from now on
        else $all[$tab] = ['d' => self::device($device), 'e' => $editing, 'ts' => time()];
        $this->app->store->set($key, json_encode($all, JSON_UNESCAPED_UNICODE));
        $others = [];
        foreach ($all as $t => $p) if ((string)$t !== $tab) $others[] = ['device' => (string)$p['d'], 'editing' => (bool)$p['e']];
        return ['others' => $others, 'rev' => Library::rev($f), 'origin' => ($f['origin'] ?? '') === 'assistant' || in_array($f['changed_by'] ?? '', ['assistant', 'routine'], true) ? 'assistant' : (string)($f['origin'] ?? '')]; // 1.107.0: who wrote the content now (the assistant's: shown at once)
    }

    /** A device's name as the browser gives it (« Firefox on Linux »): short, one line, no markup. */
    public static function device(string $d): string
    {
        return mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f<>]+/u', ' ', $d)), 0, 60);
    }
}
