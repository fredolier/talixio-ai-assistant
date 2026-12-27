<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Spaces: separate conversations (a client, the house, health...) with their own library folder,
 * instructions, notes, default tier and colour. Space 0 is "General" (chat apps write there).
 * A space does not see the others' conversations unless asked; the library and what the assistant
 * knows about the user (USER.md, MEMORY.md, skills) are shared.
 */
final class Spaces
{
    public const COLORS = ['#0e7c6b', '#2563eb', '#7c3aed', '#c026d3', '#dc2626', '#ea580c', '#ca8a04', '#16a34a', '#0891b2', '#475569'];

    /** 1.279.0: the conversation of the Projects page. A space like the others for the engine, never listed among them. */
    public const PROJECTS = 'projects';
    /** Spaces::slug() never gives an underscore: no space of the person's can take this address. */
    private const PROJECTS_SLUG = '_projects';
    private const ROOM_NAME = 60;

    public function __construct(private App $app) {}

    public function general(): array
    {
        return ['id' => 0, 'name' => 'General', 'slug' => 'general', 'code' => 'GEN', 'folder' => '', 'instructions' => '', 'notes' => '', 'tier' => $this->generalTier(), 'color' => '', 'archived' => 0, 'privacy' => 'internal',
            'account' => $this->accountOf(0), 'hub_pull' => (int)($this->app->store->get('general_hub_pull', '0') === '1'), 'hub_contribute' => (int)($this->app->store->get('general_hub_contribute', '0') === '1')];
    }

    /** Whether a space may pull from / contribute to the company knowledge base (both default closed). */
    public function hubGrants(int $id): array
    {
        $s = $this->get($id);
        return ['pull' => (bool)($s['hub_pull'] ?? 0), 'contribute' => (bool)($s['hub_contribute'] ?? 0)];
    }

    /** Set a space's two hub grants (read ≠ write, each revocable); records it in the space history. */
    public function setHub(int $id, bool $pull, bool $contribute): array
    {
        if ($this->get($id) === null) throw new \InvalidArgumentException('no such space');
        $was = $this->hubGrants($id);
        if ($id === 0) { $this->app->store->set('general_hub_pull', $pull ? '1' : '0'); $this->app->store->set('general_hub_contribute', $contribute ? '1' : '0'); }
        else $this->app->store->q('UPDATE spaces SET hub_pull = ?, hub_contribute = ? WHERE id = ?', [$pull ? 1 : 0, $contribute ? 1 : 0, $id]);
        if ($was['pull'] !== $pull || $was['contribute'] !== $contribute) {
            $on = array_merge($pull ? ['pull'] : [], $contribute ? ['contribute'] : []);
            $this->note($id, 'hub', 'app', $on ? implode(' + ', $on) : 'off');
        }
        return $this->get($id);
    }

    /** The AI account a space's model calls use ('' = the main settings). */
    public function accountOf(int $id): string
    {
        $a = $id === 0 ? $this->app->store->get('general_account', '') : (string)($this->app->store->q('SELECT account FROM spaces WHERE id = ?', [$id])->fetchColumn() ?: '');
        return $a !== '' && $this->app->accounts()->get($a) ? $a : '';
    }

    public function setGeneralAccount(string $account): array
    {
        $this->app->store->set('general_account', $this->checkAccount($account));
        return $this->general();
    }

    private function checkAccount(string $account): string
    {
        if ($account !== '' && !$this->app->accounts()->get($account)) throw new \InvalidArgumentException('no such AI account');
        return $account;
    }

    /** General has no row: its model tier is kept apart (standard unless changed). */
    public function generalTier(): string
    {
        $t = $this->app->store->get('general_tier', 'standard');
        return in_array($t, Tier::NAMES, true) ? $t : 'standard';
    }

    public function setGeneralTier(string $tier): array
    {
        if (!in_array($tier, Tier::NAMES, true)) throw new \InvalidArgumentException('tier: fast, standard or deep');
        $this->app->store->set('general_tier', $tier);
        return $this->general();
    }

    public function get(int $id): ?array
    {
        if ($id === 0) return $this->general();
        $s = $this->app->store->q('SELECT * FROM spaces WHERE id = ?', [$id])->fetch() ?: null;
        return $s ? $this->named(self::castHub($s)) : null;
    }

    /** The Projects conversation carries the page's name, in the person's language. */
    private function named(array $s): array { return ($s['slug'] ?? '') === self::PROJECTS_SLUG ? ['name' => I18n::t($this->app, 'Projects')] + $s : $s; }

    /** By id, slug or name (case-insensitive). */
    public function find(string $key): ?array
    {
        $key = trim($key);
        if ($key === '' || in_array(mb_strtolower($key), ['general', 'général', 'general', '0'], true)) return $this->general();
        if (ctype_digit($key)) return $this->get((int)$key);
        $s = $this->app->store->q('SELECT * FROM spaces WHERE (slug = ? OR name = ? COLLATE NOCASE) AND kind != ?', [self::slug($key), $key, self::PROJECTS])->fetch() ?: null;
        return $s ? self::castHub($s) : null;
    }

    /** All spaces with their unread count (General first). */
    public function all(bool $archived = false): array
    {
        $st = $this->app->store;
        $rows = $st->q('SELECT * FROM spaces' . ($archived ? '' : ' WHERE archived = 0') . ' ORDER BY name COLLATE NOCASE')->fetchAll();
        $out = [];
        foreach ([$this->general() + ['last_read' => (int)$st->get('space_read_0', '0')], ...$rows] as $s) {
            $s['id'] = (int)$s['id'];
            $s = $this->named(self::castHub($s));
            $last = $s['id'] === 0 ? (int)$st->get('space_read_0', '0') : (int)$s['last_read'];
            $s['unread'] = (int)$st->q("SELECT COUNT(*) FROM messages WHERE space = ? AND id > ? AND role = 'assistant'", [$s['id'], $last])->fetchColumn();
            $s['last_ts'] = (int)$st->q('SELECT COALESCE(MAX(ts),0) FROM messages WHERE space = ?', [$s['id']])->fetchColumn();
            $s['history'] = $s['id'] ? $this->history($s['id']) : [];
            $out[] = $s;
        }
        return $out;
    }

    /** The spaces the person made (and General): what every list shows. all() keeps the Projects conversation, for what guards levels. */
    public function listed(bool $archived = false): array
    {
        return array_values(array_filter($this->all($archived), fn($s) => ($s['kind'] ?? '') !== self::PROJECTS));
    }

    /**
     * The conversation of the Projects page, made the first time it is asked for. Its level is the one a new space starts
     * at in the person's profession, and follows it as long as nothing was said there and the person chose none.
     */
    public function projects(): array
    {
        $st = $this->app->store;
        $level = (string)($this->app->trade()->status()['level'] ?? 'internal');
        $st->q('INSERT OR IGNORE INTO spaces(name, slug, kind, privacy, created) VALUES(?, ?, ?, ?, ?)', ['Projects', self::PROJECTS_SLUG, self::PROJECTS, $level, time()]);
        $id = (int)$st->q('SELECT id FROM spaces WHERE slug = ?', [self::PROJECTS_SLUG])->fetchColumn();
        $s = $this->get($id);
        if ($s['privacy'] !== $level && $st->firstMessageId($id) === 0 && !in_array('privacy', array_column($this->history($id), 'what'), true)) {
            $st->q('UPDATE spaces SET privacy = ? WHERE id = ?', [$level, $id]);
            $st->set('privacy_rev', (string)((int)$st->get('privacy_rev', '0') + 1));
            $s = $this->get($id);
        }
        return $s;
    }

    /**
     * 1.285.0: the conversation of one project of that page, made the first time it is opened, at the level of the page's own
     * conversation. Known by the project's name, whatever its capitals. $make: false to only look for it.
     */
    public function room(string $project, bool $make = true): ?array
    {
        $name = mb_substr(trim($project), 0, self::ROOM_NAME); $slug = self::PROJECTS_SLUG . '-' . substr(sha1(mb_strtolower($name)), 0, 16);
        if ($name === '') throw new \InvalidArgumentException('Give the project a name.');
        $st = $this->app->store;
        if ($make) $st->q('INSERT OR IGNORE INTO spaces(name, slug, kind, privacy, created) VALUES(?, ?, ?, ?, ?)', [$name, $slug, self::PROJECTS, $this->projects()['privacy'], time()]);
        $id = (int)$st->q('SELECT id FROM spaces WHERE slug = ?', [$slug])->fetchColumn();
        return $id ? $this->get($id) : null;
    }

    /** @return array<int, string> the projects that have a conversation: its space, the project's name */
    public function rooms(): array
    {
        return array_column($this->app->store->q('SELECT id, name FROM spaces WHERE kind = ? AND slug != ? ORDER BY id', [self::PROJECTS, self::PROJECTS_SLUG])->fetchAll(), 'name', 'id');
    }

    public function isProjects(int $id): bool { return $id !== 0 && ($this->get($id)['kind'] ?? '') === self::PROJECTS; }

    /** $by: who made the change, kept in the space's history ('app', 'assistant'). */
    private static function ownFolder(string $name): string
    {
        return Library::normalize('/' . trim(str_replace(['/', '\\'], ' ', Library::cleanName($name))));
    }

    /**
     * The space's folder; a Confidential or Secret space without one (made before 1.41.3) is given its own now, so that
     * attachments sent in it are not left in the Inbox, which is read at the Internal level.
     */
    public function folderFor(int $id): string
    {
        $sp = $this->get($id);
        if (!$sp || $id === 0) return '';
        if ((string)$sp['folder'] !== '' || ($sp['privacy'] ?? 'internal') === 'internal') return (string)$sp['folder'];
        $folder = self::ownFolder((string)$sp['name']);
        $this->app->library()->ensureFolder($folder);
        $this->app->store->q('UPDATE spaces SET folder = ? WHERE id = ?', [$folder, $id]);
        $this->app->store->set('privacy_rev', (string)((int)$this->app->store->get('privacy_rev', '0') + 1));
        return $folder;
    }

    public function save(array $d, ?int $id = null, string $by = 'app'): array
    {
        $before = $id ? $this->get($id) : null;
        $projects = ($before['kind'] ?? '') === self::PROJECTS;
        if ($projects) $d = ['name' => $before['name']] + array_intersect_key($d, array_flip(['privacy', 'tier', 'account', 'instructions', 'notes'])) + $before; // its name, address and place are the app's
        $name = trim(mb_substr((string)($d['name'] ?? ''), 0, 60));
        if ($name === '') throw new \InvalidArgumentException('Give the space a name.');
        $slug = $projects ? $before['slug'] : self::slug($name);
        if (in_array($slug, ['general', 'all'], true)) throw new \InvalidArgumentException('That name is reserved.');
        $dup = $this->app->store->q('SELECT id FROM spaces WHERE slug = ? AND id != ?', [$slug, $id ?? 0])->fetchColumn();
        if ($dup) throw new \InvalidArgumentException("A space called \"$name\" already exists.");
        $folder = trim((string)($d['folder'] ?? '')) === '' ? '' : Library::normalize((string)$d['folder']);
        if ($folder === '/') $folder = '';
        $level = array_key_exists('privacy', $d) ? (string)$d['privacy'] : (string)($before['privacy'] ?? 'internal');
        if ($folder === '' && $level !== 'internal') $folder = self::ownFolder($name); // what is sent in it is filed at its level, not left in the Inbox (1.41.3)
        if ($folder !== '') $this->app->library()->ensureFolder($folder);
        $tier = in_array($d['tier'] ?? '', Tier::NAMES, true) ? $d['tier'] : 'standard';
        $color = self::validColor((string)($d['color'] ?? '')) ?? self::validColor((string)($before['color'] ?? '')) // an edit without a colour keeps its own
            ?? self::COLORS[random_int(0, count(self::COLORS) - 1)];
        $fields = ['name' => $name, 'slug' => $slug, 'folder' => $folder, 'instructions' => mb_substr((string)($d['instructions'] ?? ''), 0, 8000),
            'tier' => $tier, 'color' => $color];
        if (array_key_exists('notes', $d)) $fields['notes'] = mb_substr((string)$d['notes'], 0, 20000);
        if (array_key_exists('account', $d)) $fields['account'] = $this->checkAccount((string)$d['account']);
        if (array_key_exists('archived', $d)) $fields['archived'] = $d['archived'] ? 1 : 0;
        if (array_key_exists('privacy', $d)) {
            if (!in_array($d['privacy'], Privacy::LEVELS, true)) throw new \InvalidArgumentException('privacy: internal, confidential or secret');
            $fields['privacy'] = $d['privacy'];
            $this->app->store->set('privacy_rev', (string)((int)$this->app->store->get('privacy_rev', '0') + 1));
        }
        if (trim((string)($d['code'] ?? '')) !== '') {
            $fields['code'] = Board::cleanPrefix((string)$d['code']);
            if ($fields['code'] === 'GEN' || $this->app->store->q('SELECT 1 FROM spaces WHERE code = ? AND id != ?', [$fields['code'], $id ?? 0])->fetchColumn())
                throw new \InvalidArgumentException("The task code {$fields['code']} is already used by another space.");
        }
        $st = $this->app->store;
        if ($id === null) {
            $fields['created'] = time();
            $st->q('INSERT INTO spaces(' . implode(',', array_keys($fields)) . ') VALUES(' . implode(',', array_fill(0, count($fields), '?')) . ')', array_values($fields));
            $id = (int)$st->db->lastInsertId();
        } else {
            if (!$this->get($id) || $id === 0) throw new \InvalidArgumentException('no such space');
            $st->q('UPDATE spaces SET ' . implode(',', array_map(fn($k) => "$k = ?", array_keys($fields))) . ' WHERE id = ?', [...array_values($fields), $id]);
        }
        $after = $this->get($id);
        if (!$before) $this->note($id, 'created', $by);
        else {
            if ($before['name'] !== $after['name']) $this->note($id, 'renamed', $by, $before['name']);
            if ((int)$before['archived'] !== (int)$after['archived']) $this->note($id, $after['archived'] ? 'archived' : 'restored', $by);
            if (($before['privacy'] ?? 'internal') !== ($after['privacy'] ?? 'internal')) $this->note($id, 'privacy', $by, $after['privacy']);
            if ($before['folder'] !== $after['folder']) $this->note($id, 'folder', $by, $after['folder']);
            if (($before['account'] ?? '') !== ($after['account'] ?? '')) $this->note($id, 'account', $by, $after['account'] === '' ? 'main settings' : (string)($this->app->accounts()->get($after['account'])['name'] ?? $after['account']));
        }
        return $after;
    }

    /** What happened to a space (created, renamed, archived, restored...), newest first: [{ts, what, by, detail}]. */
    public function history(int $id): array
    {
        return array_reverse(json_decode($this->app->store->get("space_log_$id", ''), true) ?: []);
    }

    private function note(int $id, string $what, string $by, string $detail = ''): void
    {
        $log = json_decode($this->app->store->get("space_log_$id", ''), true) ?: [];
        $log[] = ['ts' => time(), 'what' => $what, 'by' => $by] + ($detail !== '' ? ['detail' => $detail] : []);
        $this->app->store->set("space_log_$id", json_encode(array_slice($log, -30), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        Log::info("space #$id ($by): $what" . ($detail !== '' ? " ($detail)" : ''));
    }

    /** Delete a space and its conversation (its documents stay in the library). */
    public function delete(int $id): void
    {
        if ($id === 0 || !$this->get($id)) throw new \InvalidArgumentException('no such space');
        if ($this->isProjects($id)) throw new \InvalidArgumentException('The Projects conversation cannot be deleted.');
        $st = $this->app->store;
        $ids = array_column($st->q('SELECT id FROM messages WHERE space = ?', [$id])->fetchAll(), 'id');
        $st->deleteMessages($ids);
        foreach ($st->q('SELECT id FROM summaries WHERE space = ?', [$id])->fetchAll() as $r) $st->deleteDocs(['summary'], (int)$r['id']);
        $st->q('DELETE FROM summaries WHERE space = ?', [$id]);
        $st->q('UPDATE tasks SET space = 0 WHERE space = ?', [$id]);
        $this->app->board(); // its tables exist
        $st->q('UPDATE cards SET space = 0 WHERE space = ?', [$id]); // its tasks keep their codes, in General
        $name = $this->get($id)['name'];
        $this->app->gaps()->forget($id);
        $st->q('DELETE FROM spaces WHERE id = ?', [$id]);
        $st->set("space_log_$id", '');
        Log::info("space #$id deleted ($name)");
        $st->set(Store::summarizedKey($id), '0');
    }

    public function markRead(int $id): void
    {
        $max = (int)$this->app->store->q('SELECT COALESCE(MAX(id),0) FROM messages WHERE space = ?', [$id])->fetchColumn();
        if ($id === 0) $this->app->store->set('space_read_0', (string)$max);
        else $this->app->store->q('UPDATE spaces SET last_read = ? WHERE id = ?', [$max, $id]);
    }

    /** Which space a chat channel (Telegram, Signal, email, terminal) writes to; changed with "/space name". */
    public function forChannel(string $channel): int
    {
        $id = (int)$this->app->store->get("channel_space_$channel", '0');
        return $id && ($s = $this->get($id)) && !$s['archived'] ? $id : 0;
    }

    public function setForChannel(string $channel, int $id): void { $this->app->store->set("channel_space_$channel", (string)$id); }

    /** The two hub grants come back from SQLite as strings; the UI needs real numbers. */
    /** '#rrggbb' in lower case, or null for anything else. */
    public static function validColor(string $c): ?string { return preg_match('/^#[0-9a-f]{6}$/i', $c) ? strtolower($c) : null; }

    /**
     * A row as it leaves this class. 1.91.1: the colour goes into style attributes of the page: only '#rrggbb' leaves, even
     * for a value stored before the check or another way (General has none).
     */
    private static function castHub(array $s): array
    {
        $id = (int)($s['id'] ?? 0);
        $s['color'] = $id === 0 || ($s['kind'] ?? '') === self::PROJECTS ? '' : (self::validColor((string)($s['color'] ?? '')) ?? self::COLORS[$id % count(self::COLORS)]);
        $s['hub_pull'] = (int)($s['hub_pull'] ?? 0);
        $s['hub_contribute'] = (int)($s['hub_contribute'] ?? 0);
        return $s;
    }

    public static function slug(string $name): string
    {
        $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name), '-'));
        return $s !== '' ? substr($s, 0, 40) : 'space-' . substr(md5($name), 0, 6);
    }
}
