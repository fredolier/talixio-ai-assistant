<?php
declare(strict_types=1);
namespace Talixio;

/** The tables of a firm's common library (Commons): its folders and who may do what in them, its people, its journal. */
final class CommonsRepository
{
    public function __construct(private Store $store)
    {
        $store->db->exec("CREATE TABLE IF NOT EXISTS commons_people(id TEXT PRIMARY KEY, name TEXT NOT NULL, manager INTEGER NOT NULL DEFAULT 0, created INTEGER NOT NULL);
            CREATE TABLE IF NOT EXISTS commons_folders(path TEXT PRIMARY KEY, everyone TEXT NOT NULL, level TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS commons_rights(folder TEXT NOT NULL, person TEXT NOT NULL, since INTEGER NOT NULL, may TEXT NOT NULL, PRIMARY KEY(folder, person));
            CREATE TABLE IF NOT EXISTS commons_log(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, person TEXT NOT NULL, name TEXT NOT NULL, action TEXT NOT NULL, what TEXT NOT NULL DEFAULT '');
            CREATE INDEX IF NOT EXISTS commons_log_ts ON commons_log(ts);");
    }

    // ---- the people, as the server's agent gives them ----

    public function person(string $id): ?array { return $this->q('SELECT id, name, manager, created FROM commons_people WHERE id = ?', [$id])->fetch() ?: null; }

    public function people(): array { return $this->q('SELECT id, name, manager, created FROM commons_people ORDER BY name COLLATE NOCASE, id')->fetchAll(); }

    /** @param list<array{id:string,name:string,manager:bool,created:int}> $people everyone, the others go */
    public function setPeople(array $people): void
    {
        $this->together(function () use ($people) {
            $this->q('DELETE FROM commons_people');
            foreach ($people as $p) $this->q('INSERT INTO commons_people(id, name, manager, created) VALUES(?,?,?,?)', [$p['id'], $p['name'], $p['manager'] ? 1 : 0, $p['created']]);
        });
    }

    // ---- the folders ----

    public function folders(): array { return $this->q('SELECT path, everyone, level FROM commons_folders ORDER BY path COLLATE NOCASE')->fetchAll(); }

    public function folder(string $path): ?array { return $this->q('SELECT path, everyone, level FROM commons_folders WHERE path = ?', [$path])->fetch() ?: null; }

    /** What this person was given there by name; an identifier given since to someone else ($since, when their assistant was made) has nothing. */
    public function given(string $folder, string $person, int $since): ?string
    {
        return $this->q('SELECT may FROM commons_rights WHERE folder = ? AND person = ? AND since = ?', [$folder, $person, $since])->fetchColumn() ?: null;
    }

    /** Who was given what in a folder, among the people there now. @return array<string,string> person => may */
    public function givenIn(string $folder): array
    {
        return $this->q('SELECT r.person, r.may FROM commons_rights r JOIN commons_people p ON p.id = r.person AND p.created = r.since WHERE r.folder = ?', [$folder])->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    /** @param array<string,string> $given person => may */
    public function setFolder(string $path, string $everyone, string $level, array $given): void
    {
        $this->together(function () use ($path, $everyone, $level, $given) {
            $this->q('INSERT INTO commons_folders(path, everyone, level) VALUES(?,?,?) ON CONFLICT(path) DO UPDATE SET everyone = excluded.everyone, level = excluded.level', [$path, $everyone, $level]);
            $this->q('DELETE FROM commons_rights WHERE folder = ? AND person IN (SELECT id FROM commons_people)', [$path]); // someone suspended is not in the list: what they had stays
            foreach ($given as $id => $may) $this->q('INSERT OR REPLACE INTO commons_rights(folder, person, since, may) SELECT ?, id, created, ? FROM commons_people WHERE id = ?', [$path, $may, (string)$id]);
        });
    }

    public function renameFolder(string $from, string $to): void
    {
        $this->q('UPDATE commons_folders SET path = ? WHERE path = ?', [$to, $from]);
        $this->q('UPDATE commons_rights SET folder = ? WHERE folder = ?', [$to, $from]);
    }

    public function dropFolder(string $path): void
    {
        $this->q('DELETE FROM commons_folders WHERE path = ?', [$path]);
        $this->q('DELETE FROM commons_rights WHERE folder = ?', [$path]);
    }

    // ---- the journal ----

    public function log(string $person, string $name, string $action, string $what): void
    {
        $this->q('INSERT INTO commons_log(ts, person, name, action, what) VALUES(?,?,?,?,?)', [time(), $person, $name, $action, mb_substr($what, 0, 1000)]);
    }

    /** The same thing noted since $since: a player asks for a recording in many pieces. */
    public function logged(string $person, string $action, string $what, int $since): bool
    {
        return (bool)$this->q('SELECT 1 FROM commons_log WHERE person = ? AND action = ? AND what = ? AND ts > ? LIMIT 1', [$person, $action, mb_substr($what, 0, 1000), $since])->fetchColumn();
    }

    public function journal(int $limit): array
    {
        return array_map(fn($r) => ['ts' => (int)$r['ts']] + $r, $this->q('SELECT ts, name, action, what FROM commons_log ORDER BY id DESC LIMIT ?', [$limit])->fetchAll());
    }

    public function forgetBefore(int $time): void { $this->q('DELETE FROM commons_log WHERE ts < ?', [$time]); }

    private function together(callable $do): void
    {
        $db = $this->store->db;
        $db->beginTransaction();
        try { $do(); $db->commit(); } catch (\Throwable $e) { $db->rollBack(); throw $e; }
    }

    private function q(string $sql, array $args = []): \PDOStatement { return $this->store->q($sql, $args); }
}
