<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What the coding agents make (1.290.0), put away without anyone filing it: /Agents/<project>/Captures, Pages or Documents.
 * The same name again in the same project is a new version of the file (Files::VERSIONS_MAX are kept), not a copy beside it;
 * a file the person changed is theirs, and the agent's goes beside.
 */
final class AgentFiles
{
    public const FOLDER = '/Agents';
    /** Words that are the same in English and in French: a folder's name is not translated. */
    private const KINDS = ['Captures' => ['png', 'jpg', 'jpeg', 'webp', 'gif', 'svg'], 'Pages' => ['html', 'htm']];
    private const OTHER = 'Documents';
    /** What a mission shows: the newest ones. */
    private const SHOWN = 12;

    public function __construct(private App $app) {}

    public static function folder(string $project, string $name): string
    {
        $project = trim(Library::cleanName($project), ' .');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $kind = self::OTHER;
        foreach (self::KINDS as $folder => $exts) if (in_array($ext, $exts, true)) $kind = $folder;
        return self::FOLDER . '/' . ($project !== '' ? $project : 'agent') . "/$kind";
    }

    /**
     * Keeps a file (moved from $tmp). $origin: « session » or « team » for what is made on my agent team's machines, read as
     * someone else's writing; '' for an agent on the person's own computer.
     * @return array{file:int,name:string,size:int,folder:string,again:bool,new:bool} again: a new version; new: false when nothing changed
     */
    public function keep(string $project, string $name, string $tmp, string $origin = ''): array
    {
        $name = Library::cleanName(basename(str_replace('\\', '/', $name)));
        $folder = self::folder($project, $name);
        $rows = $this->app->fileRepository(); $files = $this->app->files();
        if ($origin !== '') $rows->hasGuestFiles(); // from now on, what the library's tools read is checked against such files
        $old = ($id = $rows->taken($folder, $name)) !== null ? $files->get($id) : null;
        $again = $old !== null && self::byAgent($old);
        $new = !$again || !is_file((string)$old['path']) || !hash_equals((string)sha1_file((string)$old['path']), (string)sha1_file($tmp));
        $was = Library::$by; Library::$by = 'agent';
        try { $id = $files->save($tmp, $name, '', $folder, $again, $origin); } finally { Library::$by = $was; }
        $f = $files->get($id);
        return ['file' => $id, 'name' => (string)$f['name'], 'size' => (int)$f['size'], 'folder' => $folder, 'again' => $again, 'new' => $new];
    }

    private static function byAgent(array $f): bool { return $f['changed_by'] === 'agent' && empty($f['note']); }

    /** The files each of these sessions made that are still in the library, the newest first. @return array<string, list<array{id:int,name:string,folder:string,kind:string}>> */
    public function made(array $sessions): array
    {
        if (!$sessions) return [];
        $rows = $this->app->store->q("SELECT session, text FROM agent_events WHERE kind = 'file' AND session IN (" . implode(',', array_fill(0, count($sessions), '?')) . ') ORDER BY id DESC', array_values($sessions))->fetchAll();
        $out = [];
        foreach ($rows as $r) {
            $id = (int)(json_decode((string)$r['text'], true)['file'] ?? 0);
            if (isset($out[$r['session']][$id]) || count($out[$r['session']] ?? []) >= self::SHOWN || !$id || !($f = $this->app->files()->get($id))) continue;
            $out[$r['session']][$id] = ['id' => $id, 'name' => (string)$f['name'], 'folder' => (string)$f['folder'], 'kind' => (string)$f['kind']];
        }
        return array_map('array_values', $out);
    }
}
