<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.260.0 (docs/design/trades.md): a made-up matter to try the assistant on, for a profession that has one: a space, its documents and a few
 * tasks. It is made when the person asks for it, never by itself, and goes when they ask.
 *
 * What it holds is data: src/templates/demo/<profession>/matter.json (name, folder, colour, instructions, tasks) and its .md files,
 * where {day:-48} is the day 48 days ago, so that the story never ages.
 */
final class DemoMatter
{
    private const KEY = 'demo_matter';

    public function __construct(private App $app) {}

    private function dir(): ?string
    {
        $dir = dirname(__DIR__) . '/templates/demo/' . $this->app->trade()->id();
        return $this->app->trade()->id() !== '' && is_file("$dir/matter.json") ? $dir : null;
    }

    /** What was made: its space, files and tasks. Null when there is none, or its space was deleted by hand. @return ?array{space:int, files:list<int>, tasks:list<int>} */
    private function made(): ?array
    {
        $m = json_decode($this->app->store->get(self::KEY), true);
        return is_array($m) && $this->app->spaces()->get((int)$m['space']) ? $m : null;
    }

    /** @return array{available:bool, space:?int, file:?int} the space when it is there, and its first document */
    public function state(): array
    {
        $m = $this->made();
        return ['available' => $m !== null || $this->dir() !== null, 'space' => $m['space'] ?? null, 'file' => $m['files'][0] ?? null];
    }

    public function create(): array
    {
        if ($this->made()) return $this->state();
        $dir = $this->dir() ?? throw new NotFound('There is no demonstration for this profession.');
        $d = json_decode((string)file_get_contents("$dir/matter.json"), true, 8, JSON_THROW_ON_ERROR);
        $library = $this->app->library();
        if ($this->app->fileRepository()->idsBelow($d['folder'])) throw new \InvalidArgumentException("The folder {$d['folder']} already holds files.");
        $space = (int)$this->app->spaces()->save(['name' => $d['name'], 'folder' => $d['folder'], 'color' => $d['color'], 'instructions' => $d['instructions'], 'privacy' => $this->app->trade()->status()['level']])['id'];
        $made = ['space' => $space, 'files' => [], 'tasks' => []];
        try {
            foreach (glob("$dir/*.md") ?: [] as $f) $made['files'][] = (int)$library->saveNote($d['folder'], basename($f), self::dated((string)file_get_contents($f)))['id'];
            foreach ($d['tasks'] as $t) $made['tasks'][] = (int)$this->app->board()->create(['title' => $t['title'], 'due_date' => date('Y-m-d', strtotime("+{$t['days']} days"))], $space)['id'];
        } finally { $this->app->store->set(self::KEY, json_encode($made)); } // stopped half-way: what is there can still be taken away
        return $this->state();
    }

    /** Its documents and tasks go to the trash, its conversation with the space. Refused while the person's own files are in it: they would lose its confidentiality. */
    public function remove(): array
    {
        $m = $this->made();
        if (!$m) { $this->app->store->set(self::KEY, ''); return $this->state(); }
        $folder = (string)$this->app->spaces()->get($m['space'])['folder']; // where it is now: the person may have renamed it
        $own = $folder === '' ? [] : array_diff($this->app->fileRepository()->idsBelow($folder), $m['files']);
        if ($own) throw new \InvalidArgumentException('You added files to the demonstration: move them elsewhere first.');
        foreach ($m['tasks'] as $id) if ($this->app->board()->get($id)) $this->app->board()->delete($id);
        foreach ($m['files'] as $id) if ($this->app->files()->get($id)) $this->app->library()->deleteFile($id);
        if ($folder !== '') $this->app->library()->deleteFolder($folder);
        $this->app->spaces()->delete($m['space']);
        $this->app->store->set(self::KEY, '');
        return $this->state();
    }

    /** The days of the story, counted from today. */
    private static function dated(string $text): string
    {
        return (string)preg_replace_callback('/\{day:(-?\d+)\}/', fn($m) => date('d/m/Y', strtotime("$m[1] days")), $text);
    }
}
