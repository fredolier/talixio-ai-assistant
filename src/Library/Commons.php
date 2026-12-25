<?php
declare(strict_types=1);
namespace Talixio;

/**
 * A firm's common library (docs/design/common-library.md): the side that holds the documents. It is a container of its own, made by the
 * server's agent for a client whose file says `library: true`; nobody signs in to it and it has no assistant. Each colleague's
 * assistant asks it for them (CommonsClient), with a key only that assistant has; the pages are in their own assistant.
 *
 * Everything is decided here, at each request:
 * - who is asking: the agent's list of the firm's people. Someone suspended or gone is not in it, and is refused;
 * - rights are set on the folders at the top and hold for all that is below: everyone edits, everyone reads, or only the people
 *   chosen, each to read or to edit. A manager reaches everything and is the only one to create, share or delete such a folder;
 * - what someone may not read is answered as if it did not exist;
 * - a save names the content it started from: changed by someone else meanwhile, it is refused (Conflict), and nothing is lost;
 * - what is replaced or deleted is kept 30 days, and the journal says who did what for a year.
 */
final class Commons
{
    public const MAY = ['none', 'read', 'edit'];
    public const LEVELS = ['internal', 'confidential'];  // Secret is one person's: it has no place in what is shared
    public const FOLDER_MAX = 200;                       // folders at the top
    private const FOLDERS_ALL = 5000;                    // … and in all
    private const NAME_MAX = 100;
    private const LOG_DAYS = 365;
    private const PIECE = 600;                           // seconds during which the pieces of a recording, or the saves of a text being written, are one line of the journal

    private CommonsRepository $rows;

    public function __construct(private App $app) { $this->rows = new CommonsRepository($app->store); }

    /** Is this container a common library? Said by the server only, never by a saved setting. */
    public static function serves(): bool { return self::secret() !== ''; }

    private static function secret(): string { return (string)getenv('TALIXIO_COMMONS_SERVES'); }

    /** The key of one person's assistant. The date it was made is in it: an identifier given to someone else opens nothing of the former's. */
    public static function key(string $secret, string $person, int $created): string { return hash_hmac('sha256', "commons:$person:$created", $secret); }

    /** The agent's word: the firm's people who may come in now. */
    public function told(string $json): bool
    {
        $d = json_decode($json, true);
        if (!is_array($d) || !is_array($d['people'] ?? null)) return false;
        $people = [];
        foreach ($d['people'] as $p) {
            if (!is_array($p) || !is_string($p['id'] ?? null) || !is_string($p['name'] ?? null) || !is_int($p['created'] ?? null)) return false;
            $people[] = ['id' => $p['id'], 'name' => mb_substr($p['name'], 0, 80) ?: $p['id'], 'manager' => !empty($p['manager']), 'created' => $p['created']];
        }
        $this->rows->setPeople($people);
        return true;
    }

    /** Who asks, from « id:key »; null when the key is not theirs or they are not of the firm (any more). */
    public function who(string $bearer): ?array
    {
        [$id, $key] = array_pad(explode(':', $bearer, 2), 2, '');
        $p = $this->rows->person($id);
        return $p && hash_equals(self::key(self::secret(), $id, (int)$p['created']), $key) ? $p : null;
    }

    // ---- what one may do ----

    /** 'edit', 'read' or 'none' in this folder. The top holds folders only: nobody edits it, not even a manager. */
    private function may(array $who, string $folder): string
    {
        $top = self::top($folder);
        $f = $top === '/' ? null : $this->rows->folder($top);
        if (!$f) return 'none';
        if ($who['manager']) return 'edit';
        $given = $this->rows->given($top, (string)$who['id'], (int)$who['created']) ?? 'none';
        return array_search($given, self::MAY, true) > array_search($f['everyone'], self::MAY, true) ? $given : $f['everyone'];
    }

    /** The folder at the top that holds this one. */
    private static function top(string $folder): string { return '/' . explode('/', ltrim(Library::normalize($folder), '/'))[0]; }

    /** A folder one may read (or edit), and that is there; else as if it did not exist, or a refusal that says why. */
    private function place(array $who, string $folder, bool $edit = false): string
    {
        $folder = Library::normalize($folder);
        $may = $this->may($who, $folder);
        if ($may === 'none' || !$this->app->library()->exists($folder)) throw new NotFound('This folder does not exist, or is not open to you.');
        if ($edit && $may !== 'edit') throw new CommonsRefused('You can read this folder, not change it.');
        return $folder;
    }

    /** A document one may read (or edit). */
    public function file(array $who, int $id, bool $edit = false): array
    {
        $f = $this->app->files()->get($id);
        if (!$f || $this->may($who, (string)$f['folder']) === 'none') throw new NotFound('This document does not exist, or is not open to you.');
        $this->place($who, (string)$f['folder'], $edit);
        return $f;
    }

    private function manager(array $who): void { if (!$who['manager']) throw new CommonsRefused('Only the person who manages the firm\'s access can do this.'); }

    // ---- reading ----

    /** The folders at the top open to this person; to a manager, with who may do what in them. */
    public function home(array $who): array
    {
        $count = []; $out = [];
        foreach ($this->app->fileRepository()->folders() as $r) $count[self::top((string)$r['folder'])] = ($count[self::top((string)$r['folder'])] ?? 0) + (int)$r['n'];
        foreach ($this->rows->folders() as $f) {
            $may = $this->may($who, $f['path']);
            if ($may === 'none') continue;
            $out[] = ['path' => $f['path'], 'name' => basename($f['path']), 'level' => $f['level'], 'edit' => $may === 'edit', 'total' => $count[$f['path']] ?? 0, 'shared' => $f['everyone'] !== 'none']
                + ($who['manager'] ? ['everyone' => $f['everyone'], 'people' => (object)$this->rows->givenIn($f['path'])] : []);
        }
        return ['manager' => (bool)$who['manager'], 'folders' => $out]
            + ($who['manager'] ? ['people' => array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name'], 'manager' => (bool)$p['manager']], $this->rows->people())] : []);
    }

    public function list(array $who, string $folder): array
    {
        $folder = $this->place($who, $folder); $l = $this->app->library()->list($folder);
        return ['folder' => $folder, 'edit' => $this->may($who, $folder) === 'edit', 'level' => $this->level($folder),
            'folders' => array_map(fn($d) => ['path' => $d['path'], 'name' => $d['name'], 'total' => $d['total']], $l['folders']), 'files' => array_map($this->shown(...), $l['files'])];
    }

    /** The documents that speak of $query, in the folders open to this person. */
    public function search(array $who, string $query, int $limit = 20): array
    {
        $open = array_values(array_filter(array_column($this->rows->folders(), 'path'), fn($p) => $this->may($who, $p) !== 'none'));
        if (!$open || trim($query) === '') return [];
        $hits = $this->app->library()->search($query, $open, max(1, min(50, $limit)));
        return array_map(fn($h) => array_intersect_key($h, array_flip(['id', 'name', 'folder', 'kind', 'snippet', 'page'])) + ['level' => $this->level($h['folder'])], $hits);
    }

    public function about(array $who, int $id): array
    {
        $f = $this->file($who, $id);
        return ['file' => $this->shown($f), 'level' => $this->level((string)$f['folder']), 'rev' => Library::rev($f)];
    }

    /** A document's text, and for a note what is needed to change it. */
    public function text(array $who, int $id): array
    {
        $f = $this->file($who, $id); $note = $f['note'] || $f['kind'] === 'text';
        $this->logOnce($who, 'view', self::label($f));
        return $this->about($who, $id) + ['edit' => $note && $this->may($who, (string)$f['folder']) === 'edit',
            'text' => $note ? (string)@file_get_contents((string)$f['path']) : Files::withPageMarks($this->app->files()->text($id))];
    }

    /** Noted: a document looked at or downloaded. $piece: a part of a recording. */
    public function opened(array $who, array $f, string $how, bool $piece): void
    {
        $piece ? $this->logOnce($who, $how, self::label($f)) : $this->log($who, $how, self::label($f));
    }

    public function versions(array $who, int $id): array
    {
        $this->file($who, $id);
        return array_map(fn($v) => ['id' => $v['id'], 'size' => $v['size'], 'replaced' => $v['replaced']], $this->app->files()->versions($id));
    }

    /** Who else has this document open: each assistant says so while it does. The name shown is the one the agent gave. */
    public function presence(array $who, int $id, string $tab, bool $editing, bool $gone): array
    {
        $this->file($who, $id);
        $r = $this->app->presence()->beat($id, $tab, (string)$who['name'], $editing, $gone);
        return ['others' => array_map(fn($o) => ['name' => $o['device'], 'editing' => $o['editing']], $r['others']), 'rev' => $r['rev']];
    }

    // ---- changing ----

    /** A document added: always a new one, a name already there gets a number. */
    public function add(array $who, string $folder, string $tmp, string $name, string $type): array
    {
        $folder = $this->place($who, $folder, true);
        return $this->done($who, 'add', $this->app->files()->get($this->by($who, fn() => $this->app->files()->save($tmp, $name, $type, $folder))));
    }

    /** A new content for a document, made from the one $rev names. */
    public function replace(array $who, int $id, string $tmp, string $type, string $rev): array
    {
        $f = $this->file($who, $id, true);
        return $this->unchanged($f, $rev, fn() => $this->done($who, 'change', $this->by($who, fn() => $this->app->files()->replace((int)$f['id'], $tmp, $type))));
    }

    /** A note written: a new one, or a new text for $id made from the one $rev names. $draft: the window it is written in, whose saves are one version. */
    public function note(array $who, string $folder, string $name, string $text, ?int $id, string $rev, string $draft = ''): array
    {
        if ($id === null) {
            $folder = $this->place($who, $folder, true); $name = Library::cleanName($name);
            if ($name === '') throw new \InvalidArgumentException('Give the document a name.');
            if (!Library::isNoteName($name)) $name = mb_substr($name, 0, self::NAME_MAX) . '.md';
            return $this->done($who, 'add', $this->by($who, fn() => $this->app->library()->saveNote($folder, $name, $text, new: true)));
        }
        $f = $this->file($who, $id, true);
        if ($rev === '') throw new Conflict('This document was changed by someone else since you opened it.');
        try { return $this->done($who, 'change', $this->by($who, fn() => $this->app->library()->saveNote((string)$f['folder'], '', $text, (int)$f['id'], $rev, $draft === '' ? '' : "{$who['id']}:" . mb_substr($draft, 0, 100)))); }
        catch (Conflict) { throw new Conflict('This document was changed by someone else since you opened it.'); }
    }

    public function restoreVersion(array $who, int $id, int $version, string $rev): array
    {
        $f = $this->file($who, $id, true);
        return $this->unchanged($f, $rev, fn() => $this->done($who, 'change', $this->by($who, fn() => $this->app->files()->restoreVersion((int)$f['id'], $version))));
    }

    public function rename(array $who, int $id, string $name): array
    {
        $f = $this->file($who, $id, true);
        return $this->done($who, 'rename', $this->by($who, fn() => $this->app->library()->renameFile((int)$f['id'], $name)));
    }

    /** To another folder: one must be able to edit both. Towards a less protected one, the whole firm's rule holds: refused. */
    public function move(array $who, int $id, string $folder): array
    {
        $f = $this->file($who, $id, true); $to = $this->place($who, $folder, true);
        if (Privacy::rank($this->level($to)) < Privacy::rank($this->level((string)$f['folder']))) throw new CommonsRefused('This document is in a Confidential folder: it does not go to a folder that is not.');
        return $this->done($who, 'move', $this->by($who, fn() => $this->app->library()->moveFile((int)$f['id'], $to)));
    }

    /** To the trash, where a manager finds it again for 30 days. */
    public function delete(array $who, int $id): void
    {
        $f = $this->file($who, $id, true);
        $this->app->library()->deleteFile((int)$f['id']);
        $this->log($who, 'delete', self::label($f));
    }

    /** A folder inside one that can be edited. */
    public function createFolder(array $who, string $in, string $name): string
    {
        $path = self::whole(Library::join($this->place($who, $in, true), self::folderName($name)));
        if ((int)$this->app->store->q('SELECT COUNT(*) FROM folders')->fetchColumn() >= self::FOLDERS_ALL) throw new \InvalidArgumentException('There are too many folders here: put this one inside another.');
        if ($this->app->library()->exists($path)) throw new \InvalidArgumentException('A folder has this name already.');
        $this->log($who, 'folder', $path);
        return $this->app->library()->createFolder($path);
    }

    public function renameFolder(array $who, string $folder, string $name): string
    {
        $folder = $this->place($who, $folder, true); $top = self::top($folder) === $folder;
        if ($top) $this->manager($who);
        $to = $top ? self::topPath($name) : self::whole(Library::join(Library::parent($folder), self::folderName($name)));
        if ($to === $folder) return $folder;
        if ($this->app->library()->exists($to)) throw new \InvalidArgumentException('A folder has this name already.');
        if ($top) $this->notInTrash($to);
        $this->app->library()->moveFolder($folder, $to);
        if ($top) $this->rows->renameFolder($folder, $to); // between the two nobody finds it: closed, never open to the wrong people
        $this->log($who, 'rename', "$folder → $to");
        return $to;
    }

    public function deleteFolder(array $who, string $folder): int
    {
        $folder = $this->place($who, $folder, true);
        if (self::top($folder) === $folder) $this->manager($who);
        $n = $this->app->library()->deleteFolder($folder, true);
        if (self::top($folder) === $folder) $this->rows->dropFolder($folder);
        $this->log($who, 'delete', $folder);
        return $n;
    }

    // ---- the manager ----

    /** A folder at the top, new or already there: who may do what in it, and whether it is Confidential. @param array<string,string> $people person => read|edit */
    public function share(array $who, string $name, bool $new, string $everyone, string $level, array $people): string
    {
        $this->manager($who);
        $path = self::topPath($name);
        if (!in_array($everyone, self::MAY, true) || !in_array($level, self::LEVELS, true)) throw new \InvalidArgumentException('Unknown right.');
        $known = array_column($this->rows->people(), 'id');
        foreach ($people as $id => $may) if (!in_array((string)$id, $known, true) || !in_array($may, ['read', 'edit'], true)) throw new \InvalidArgumentException('Unknown right.');
        $was = $this->rows->folder($path);
        if ($new === (bool)$was) throw new \InvalidArgumentException($new ? 'A folder has this name already.' : 'This folder does not exist, or is not open to you.');
        if ($new) $this->notInTrash($path);
        if ($new && count($this->rows->folders()) >= self::FOLDER_MAX) throw new \InvalidArgumentException('There are too many folders here: put this one inside another.');
        $this->app->library()->createFolder($path);
        $this->rows->setFolder($path, $everyone, $level, $people);
        $this->log($who, $new ? 'folder' : 'rights', "$path ($everyone" . implode('', array_map(fn($id, $m) => ", $id: $m", array_keys($people), $people)) . "; $level)");
        return $path;
    }

    public function trash(array $who): array { $this->manager($who); return $this->app->library()->trash(); }

    /** Back from the trash. A folder at the top deleted since comes back closed to all but the managers, who open it again. */
    public function restore(array $who, int $id, string $folder, int $at): string
    {
        $this->manager($who);
        $to = (string)$this->by($who, fn() => $this->app->library()->restore($id ?: null, $folder, $at))['folder']; $top = self::top($to);
        if (!$this->rows->folder($top)) $this->rows->setFolder($top, 'none', 'confidential', []);
        $this->log($who, 'restore', $to);
        return $to;
    }

    public function journal(array $who, int $limit = 300): array { $this->manager($who); return $this->rows->journal($limit); }

    /** Once a day. */
    public function purge(): void { $this->rows->forgetBefore(time() - self::LOG_DAYS * 86400); }

    // ---- inside ----

    private function level(string $folder): string { return $this->rows->folder(self::top($folder))['level'] ?? 'confidential'; }

    private static function folderName(string $name): string
    {
        $n = Library::cleanName(str_replace('/', '-', $name));
        return $n !== '' && $n !== '.' && $n !== '..' ? $n : throw new \InvalidArgumentException('Give the folder a name.');
    }

    /** A path the library keeps as it is: it cuts the long ones, and the rights would be on another folder than the documents. */
    private static function whole(string $path): string { return Library::normalize($path) === $path ? $path : throw new \InvalidArgumentException('This name is too long, or there are too many folders inside one another.'); }

    /** A new folder does not take the name of one whose documents are in the trash: brought back, they would be open to its people. */
    private function notInTrash(string $top): void
    {
        // the folder they go back to, which follows a rename; the one the trash shows is the one they were deleted from
        foreach ($this->app->fileRepository()->trashed() as $f) if (mb_strtolower(self::top((string)$f['folder'])) === mb_strtolower($top)) throw new \InvalidArgumentException('Documents of a folder with this name are in the trash: bring them back, or choose another name.');
    }

    /** A folder at the top. Not the names an assistant gives a meaning to: a page in its /Agents may run scripts, its /FAQ is Talixio's own. */
    private static function topPath(string $name): string
    {
        $path = self::whole('/' . self::folderName($name));
        return in_array(mb_strtolower($path), ['/agents', '/faq'], true) ? throw new \InvalidArgumentException('Choose another name for this folder.') : $path;
    }

    /** What is told of a document: nothing of the server's own (its path, its text). */
    private function shown(array $f): array
    {
        return ['id' => (int)$f['id'], 'name' => $f['name'], 'folder' => $f['folder'], 'kind' => $f['kind'], 'size' => (int)$f['size'], 'changed' => (int)($f['changed'] ?? $f['created']),
            'by' => (string)($f['changed_by'] ?? ''), 'note' => (bool)$f['note'], 'viewable' => Web::shareViewable($f)];
    }

    private static function label(array $f): string { return Library::join((string)$f['folder'], (string)$f['name']); }

    private function done(array $who, string $action, array $f): array
    {
        $action === 'change' ? $this->logOnce($who, $action, self::label($f)) : $this->log($who, $action, self::label($f));
        return $this->shown($f) + ['rev' => Library::rev($f)];
    }

    /** The change is signed with the person's name. */
    private function by(array $who, callable $do): mixed
    {
        $was = Library::$by; Library::$by = (string)$who['name'];
        try { return $do(); } finally { Library::$by = $was; }
    }

    /** Runs $do while nobody else changes the document, and only if it is still the one $rev names. */
    private function unchanged(array $f, string $rev, callable $do): array
    {
        $lock = @fopen((string)$f['path'], 'rb');
        if ($lock) flock($lock, LOCK_EX);
        try {
            if ($rev === '' || !hash_equals(Library::rev($this->app->files()->get((int)$f['id']) ?? $f), $rev)) throw new Conflict('This document was changed by someone else since you opened it.');
            return $do();
        } finally { if ($lock) { flock($lock, LOCK_UN); fclose($lock); } }
    }

    private function logOnce(array $who, string $action, string $what): void
    {
        if (!$this->rows->logged((string)$who['id'], $action, $what, time() - self::PIECE)) $this->log($who, $action, $what);
    }

    private function log(array $who, string $action, string $what): void { $this->rows->log((string)$who['id'], (string)$who['name'], $action, $what); }
}
