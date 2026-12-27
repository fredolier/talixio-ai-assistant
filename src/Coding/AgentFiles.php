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
    /** What a phone draws by itself; an SVG or a page may run a script, and opens in the assistant's reader. */
    private const PICTURES = ['png', 'jpg', 'jpeg', 'webp', 'gif'];
    private const TEXTS = ['md', 'txt'];
    /** A text up to this many characters is read in place. */
    private const SHORT = 6000;
    private const QUOTED = 80;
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

    /**
     * What this session sent since the person last wrote to it, for them to look at (1.311.0): F1, F2… in the order sent; the same
     * file sent again counts once. v: its content, so that what is approved is what was seen.
     * @return array<string, array{id:int,name:string,v:string}>
     */
    public function toLookAt(string $session): array
    {
        $rows = $this->app->store->q("SELECT text FROM agent_events WHERE session = ? AND kind = 'file' AND id > COALESCE((SELECT MAX(id) FROM agent_events WHERE session = ? AND who = 'you' AND kind IN ('started', 'prompt', 'queued', 'delivered')), 0) ORDER BY id DESC", [$session, $session])->fetchAll();
        $out = [];
        foreach ($rows as $r) {
            $id = (int)(json_decode((string)$r['text'], true)['file'] ?? 0);
            if ($id && !isset($out[$id]) && count($out) < self::SHOWN && ($f = $this->app->files()->get($id)) && ($v = self::version($f)) !== '') $out[$id] = ['id' => $id, 'name' => (string)$f['name'], 'v' => $v];
        }
        $out = array_reverse(array_values($out)); $keys = array_map(fn($i) => 'F' . ($i + 1), array_keys($out));
        return $out ? array_combine($keys, $out) : [];
    }

    private static function version(array $f): string { return is_file((string)$f['path']) ? (string)sha1_file((string)$f['path']) : ''; }

    /**
     * How one of them is looked at: a picture full screen, a short text in place, anything else in the assistant's reader.
     * null when it is gone or is no longer the one that was sent.
     * @param array{id:int,name:string,v:string} $file @return ?array{file:int,name:string,look:string,text:string,v:string} v: for its address, so that a screen that shows an older one reads it again
     */
    public function look(array $file): ?array
    {
        $f = $this->app->files()->get((int)$file['id']);
        if (!$f || self::version($f) !== $file['v']) return null;
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)); $text = '';
        $look = in_array($ext, self::PICTURES, true) ? 'image' : 'open';
        if (in_array($ext, self::TEXTS, true) && (int)$f['size'] <= self::SHORT * 4 && mb_check_encoding($text = (string)file_get_contents((string)$f['path']), 'UTF-8') && mb_strlen($text) <= self::SHORT) $look = 'text';
        return ['file' => (int)$f['id'], 'name' => self::title((string)$f['name']), 'look' => $look, 'text' => $look === 'text' ? $text : '', 'v' => substr($file['v'], 0, 12)];
    }

    /** « accueil-mobile_v2.png »: « accueil mobile v2 ». */
    public static function title(string $name): string { return trim((string)preg_replace('/[-_\s]+/u', ' ', pathinfo($name, PATHINFO_FILENAME))) ?: $name; }

    /** A name chosen by an agent, inside the person's words: short, and closed by the quotes around it. */
    public static function quoted(string $name): string { return mb_substr(trim((string)preg_replace('/[«»"“”\p{C}]+/u', ' ', $name)), 0, self::QUOTED); }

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
