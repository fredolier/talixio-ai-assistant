<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.170.0 (PRD Talia/Fleet: Fleet uses the assistant's base as its memory): my agent team reads the library, from its
 * own side, with a token made for it here. Read only, and narrow on purpose:
 *
 * - One folder of the library (Settings → My agent team), never above it; only what is Internal (a Confidential or Secret
 *   space's folder inside it stays out), as for another person's assistant (Privacy::confined).
 * - Keyword search and the text of one file, both as stored: masked when pseudonymisation is on (the team's models may be
 *   outside Europe), never restored. Nothing else: no chat, no mail, no memory notes, no writing.
 * - Every read is counted for the person (Settings shows the last one), and a wrong token is refused in constant time.
 */
final class TeamLibrary
{
    public const MAX_TEXT = 20000;

    public function __construct(private App $app) {}

    public function enabled(): bool { return strlen($this->app->cfg->teamLibraryToken) >= 32; }

    /** The folder the team may read, normalised; '/' for the whole library. */
    public function folder(): string { return Library::normalize($this->app->cfg->teamLibraryFolder !== '' ? $this->app->cfg->teamLibraryFolder : '/'); }

    public function allowed(string $bearer): bool
    {
        return $this->enabled() && $bearer !== '' && hash_equals(hash('sha256', $this->app->cfg->teamLibraryToken), hash('sha256', $bearer));
    }

    /** [code, body] for GET /api/team/library?q=… and GET /api/team/library?file=N. */
    public function serve(array $q, string $bearer): array
    {
        if (!$this->enabled()) return [404, ['error' => 'The library is not open to the agent team.']];
        if (!$this->allowed($bearer)) return [401, ['error' => 'unauthorized']];
        $root = $this->folder();
        return Privacy::confined($root, function () use ($q, $root) {
            if (isset($q['file'])) return $this->file((int)$q['file'], $root);
            $query = trim(mb_substr((string)($q['q'] ?? ''), 0, 300));
            if ($query === '') return [400, ['error' => 'q: what to look for']];
            $limit = max(1, min(20, (int)($q['limit'] ?? 8)));
            $hits = $this->app->privacy()->readable($this->app->library()->search($query, $root, $limit, false));
            $this->count('search');
            return [200, ['folder' => $root, 'results' => array_map(fn($h) => ['file' => $h['id'], 'path' => Library::join($h['folder'], $h['name']), 'page' => $h['page'],
                'snippet' => $h['snippet']], $hits)]];
        });
    }

    private function file(int $id, string $root): array
    {
        $f = $id > 0 ? $this->app->files()->get($id) : null;
        $inside = $f && ($root === '/' || $f['folder'] === $root || str_starts_with((string)$f['folder'], rtrim($root, '/') . '/'));
        if (!$inside || !$this->app->privacy()->readable([['folder' => (string)$f['folder']]])) return [404, ['error' => 'no such file in the folder open to the team']];
        if ($f['status'] !== 'ready' || $f['text'] === null) return [409, ['error' => 'this file is not read yet: try again later']];
        $text = (string)$f['text']; // as stored: masked when pseudonymisation is on, never restored for the team
        $this->count('file');
        return [200, ['file' => (int)$f['id'], 'path' => Library::join((string)$f['folder'], (string)$f['name']), 'truncated' => mb_strlen($text) > self::MAX_TEXT,
            'text' => mb_substr($text, 0, self::MAX_TEXT)]];
    }

    private function count(string $what): void
    {
        $db = $this->app->store;
        $db->set('team.library.last', time() . ' ' . $what);
        $db->set('team.library.reads', (string)((int)$db->get('team.library.reads') + 1));
    }

    /** For the settings page: how often the team read, and when last. */
    public function stats(): array
    {
        $last = explode(' ', (string)$this->app->store->get('team.library.last')) + [0 => 0, 1 => ''];
        return ['enabled' => $this->enabled(), 'folder' => $this->folder(), 'reads' => (int)$this->app->store->get('team.library.reads'), 'last' => (int)$last[0], 'last_kind' => (string)$last[1]];
    }
}
