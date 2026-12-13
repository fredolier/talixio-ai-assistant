<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.96.0 (docs/design/explorateur.md, step 3): Word, Excel and PowerPoint files edited in Collabora Online, through WOPI.
 *
 * The browser opens Collabora in a frame (a form posted to the address its discovery gives for the file's extension,
 * with a short token); Collabora then calls this server back (/wopi/files/<id>…, no session: the token instead) to read
 * the file's details (CheckFileInfo), its content (GetFile), to lock it (Lock) and to save it (PutFile: a new version,
 * read, indexed and masked again, Files::replace). Collabora is optional: without TALIXIO_COLLABORA_URL, or when it does
 * not answer, the read-only preview stays.
 *
 * - TALIXIO_COLLABORA_URL: Collabora's address as the browser opens it (https://office.example.com, or
 *   https://example.com/collabora in the Docker stack). TALIXIO_COLLABORA_INTERNAL_URL: where this server reads its
 *   discovery when that differs (http://talixio-caddy:9980/collabora in the stack). The addresses in the discovery are
 *   given back with the browser's address.
 * - Confidentiality (3.3): Collabora reads the whole file, so opening one is an outside request like any other, for
 *   the purpose « office »: Http::check (the level of the space, the Europe lock, the journal) runs before a token is
 *   given, and again when Collabora fetches the content. A Collabora on this server (a local address, a Docker service)
 *   stays on the server.
 * - Tokens (3.2): random, kept only as their SHA-256 (kv), for one file, write or read only, 4 hours. Each WOPI call
 *   checks the token, its file, its time, and that the file may still be changed (not the FAQ, not deleted).
 */
final class Collabora
{
    public const TTL = 4 * 3600;            // a token's life: an editing session
    public const LOCK_TTL = 30 * 60;        // WOPI: a lock lasts 30 minutes unless refreshed
    private const DISCOVERY_TTL = 3600;     // the discovery is read again after an hour
    private const FAIL_TTL = 300;           // a Collabora that did not answer is asked again after 5 minutes (1.102.1: each try made an opening wait)
    private const WAIT = 4;                 // 1.102.1: seconds the discovery is waited for (10 before: a Word file took that long to open)
    public const MAX_BYTES = 200 * 1024 * 1024;
    /** The usual office extensions (when the discovery cannot be read because the level refuses Collabora). */
    public const OFFICE = ['docx', 'doc', 'odt', 'rtf', 'xlsx', 'xls', 'ods', 'pptx', 'ppt', 'odp'];

    public function __construct(private App $app) {}

    /** Collabora's address for the browser, '' when it is not set up. */
    public function url(): string { return rtrim((string)$this->app->cfg->collaboraUrl, '/'); }

    /** Where this server reads the discovery. */
    public function internal(): string { return rtrim((string)$this->app->cfg->collaboraInternalUrl, '/') ?: $this->url(); }

    public function on(): bool { return $this->url() !== ''; }

    /** The origin (scheme://host[:port]) of Collabora's address: the frame and the form the app's page allows. */
    public function origin(): string
    {
        $u = parse_url($this->url());
        if (!$u || empty($u['host']) || !in_array($u['scheme'] ?? '', ['http', 'https'], true)) return '';
        return $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
    }

    /**
     * What Collabora opens: extension => [action => address] (edit, view…), from its discovery, kept an hour.
     * [] when it is not set up or does not answer. $fresh: read again now.
     */
    public function actions(bool $fresh = false): array
    {
        if (!$this->on()) return [];
        $key = $this->cacheKey();
        $c = json_decode($this->app->store->get($key), true);
        if (!$fresh && is_array($c) && ($c['at'] ?? 0) > time() - (($c['map'] ?? []) ? self::DISCOVERY_TTL : self::FAIL_TTL)) return (array)$c['map'];
        $map = []; $err = '';
        try {
            [$code, $xml] = Privacy::as('office', fn() => Http::request('GET', $this->internal() . '/hosting/discovery', [], null, self::WAIT));
            if ($code === 200) { $map = self::parse($xml, $this->internal(), $this->url()); if (!$map) $err = 'its discovery lists no document'; }
            else $err = "HTTP $code";
        } catch (PrivacyBlocked $e) { throw $e; }
        catch (\Throwable $e) { $err = $e->getMessage(); }
        if ($err !== '') Log::warn('collabora discovery: ' . $err);
        $this->app->store->set($key, json_encode(['at' => time(), 'map' => $map, 'err' => $err]));
        return $map;
    }

    /** Where the discovery is kept; the 2 (1.102.3) drops the maps read before https addresses were given back. */
    private function cacheKey(): string { return 'collabora_discovery2:' . sha1($this->internal() . '|' . $this->url()); }

    /** 1.102.1: why Collabora opens nothing although it is set up: the address asked and what went wrong ('' when it works or
     *  is not set up), for the reader. */
    public function problem(): string
    {
        if (!$this->on()) return '';
        try { if ($this->actions()) return ''; } catch (PrivacyBlocked) { return ''; } // opening says why it is refused
        $c = json_decode($this->app->store->get($this->cacheKey()), true);
        return $this->internal() . ' — ' . (mb_substr((string)($c['err'] ?? ''), 0, 200) ?: 'no answer');
    }

    /** The discovery's actions by extension; addresses on $internal are given back on $public. */
    public static function parse(string $xml, string $internal = '', string $public = ''): array
    {
        $prev = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($prev);
        if ($doc === false) return [];
        $map = [];
        foreach ($doc->xpath('//app/action') ?: [] as $a) {
            $ext = strtolower((string)$a['ext']); $name = strtolower((string)$a['name']); $src = (string)$a['urlsrc'];
            if (!preg_match('/^[a-z0-9]{1,8}$/', $ext) || !in_array($name, ['edit', 'view', 'view_comment'], true) || !preg_match('#^https?://#i', $src)) continue;
            if ($internal !== '' && $public !== '' && $internal !== $public) {
                $io = self::originOf($internal); $po = self::originOf($public);
                // the host and port decide, not the scheme: behind ssl.termination Collabora gives https:// addresses on the
                // plain-http address it is asked on (1.102.3)
                $hp = preg_replace('#^https?://#i', '', $io);
                if ($io !== '' && preg_match('#^https?://' . preg_quote($hp, '#') . '(?=[/?]|$)#i', $src, $sm)) $src = $po . substr($src, strlen($sm[0]));
            }
            $map[$ext][$name] ??= $src;
        }
        return $map;
    }

    private static function originOf(string $url): string
    {
        $u = parse_url($url);
        return $u && !empty($u['host']) ? ($u['scheme'] ?? 'http') . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '') : '';
    }

    /** The file's extension, when Collabora opens it ('' otherwise). */
    public function handles(array $f): string
    {
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        if ($ext === '') return '';
        try { return isset($this->actions()[$ext]) ? $ext : ''; }
        catch (PrivacyBlocked) { return in_array($ext, self::OFFICE, true) ? $ext : ''; } // opening it then says why it is refused
    }

    /**
     * Open a file: the address to post the form to, a token and its life in milliseconds (WOPI's access_token_ttl).
     * $wopiBase: this server's address as Collabora reaches it (TALIXIO_PUBLIC_URL, else the address the app is opened with).
     */
    public function open(int $id, string $wopiBase, string $lang = 'en', string $device = ''): array
    {
        if (!$this->on()) throw new \InvalidArgumentException('Collabora is not set up: set its address in Settings → Documents.');
        $f = $this->app->files()->get($id) ?? throw new NotFound('This file no longer exists.');
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        $acts = $this->actions()[$ext] ?? throw new \InvalidArgumentException('Collabora does not open this kind of file.');
        $write = !Library::readonly((string)$f['folder']) && isset($acts['edit']);
        $src = $write ? $acts['edit'] : ($acts['view'] ?? $acts['view_comment'] ?? $acts['edit']);
        // 3.3: the whole file goes to Collabora: checked and written in the journal like any outside request
        // where the file goes is where this server reaches Collabora (the stack's, on this server, is not an outside request)
        Privacy::raise($this->app->privacy()->folderLevel((string)$f['folder'])); // 1.97.0: the file's folder's level, whatever space it is opened from
        Privacy::as('office', fn() => Http::check($this->internal(), (int)$f['size']));
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->app->store->set('wopi_tok:' . hash('sha256', $token), json_encode(['f' => (int)$f['id'], 'w' => $write, 'exp' => time() + self::TTL, 'space' => $this->app->space, 'd' => Presence::device($device), 'c' => (int)$f['created'], 'o' => self::pageOrigin()]));
        $this->forgetExpired();
        $wopiSrc = rtrim($wopiBase, '/') . '/wopi/files/' . (int)$f['id'];
        $url = preg_replace('/<[^>]*>/', '', $src); // the discovery's optional <name=VALUE&> parts, left out
        $url .= (str_contains($url, '?') ? (str_ends_with($url, '?') || str_ends_with($url, '&') ? '' : '&') : '?')
            . 'WOPISrc=' . rawurlencode($wopiSrc) . '&lang=' . rawurlencode($lang === 'fr' ? 'fr' : 'en');
        return ['url' => $url, 'token' => $token, 'ttl' => (time() + self::TTL) * 1000, 'mode' => $write ? 'edit' : 'view'];
    }

    /** 1.107.0: the address the page that opens the editor is on (scheme://host[:port]): Collabora posts its messages to it
     *  (WOPI PostMessageOrigin: the document loaded, unsaved changes), or to no one when it is not known. */
    private static function pageOrigin(): string
    {
        $host = Auth::host();
        return $host !== '' && preg_match('/^[A-Za-z0-9.-]+(:\d{1,5})?$|^\[[0-9A-Fa-f:.]+\](:\d{1,5})?$/', $host) ? (Auth::https() ? 'https' : 'http') . '://' . $host : '';
    }

    /** 1.97.0 (task 3.6): the kinds « New » makes, and the blank each one starts from (src/templates/office). */
    public const BLANKS = ['docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation'];

    /** A new Word, Excel or PowerPoint file in $folder, from a blank one; a name already taken gets a free one. */
    public function create(string $folder, string $name, string $kind): array
    {
        if (!$this->on()) throw new \InvalidArgumentException('Collabora is not set up: set its address in Settings → Documents.');
        $mime = self::BLANKS[$kind] ?? throw new \InvalidArgumentException('Only a Word, Excel or PowerPoint file can be made here.');
        $base = trim((string)preg_replace('/\.' . $kind . '$/i', '', trim($name)));
        if ($base === '') $base = ($this->app->cfg->lang === 'fr' ? ['docx' => 'Document', 'xlsx' => 'Classeur', 'pptx' => 'Présentation'] : ['docx' => 'Document', 'xlsx' => 'Spreadsheet', 'pptx' => 'Presentation'])[$kind];
        $tmp = tempnam(sys_get_temp_dir(), 'blank');
        if (!copy(__DIR__ . "/templates/office/blank.$kind", $tmp)) throw new \RuntimeException('could not copy the blank file');
        try { $id = $this->app->files()->save($tmp, "$base.$kind", $mime, $folder === '' ? '/Documents' : $folder, false, 'upload'); } // the guard refuses a read-only folder
        finally { if (is_file($tmp)) @unlink($tmp); }
        return $this->app->files()->get($id) ?? throw new NotFound('This file no longer exists.');
    }

    /** 1.99.1: a file erased for good: its tokens and its lock go with it (its id may be given to a new file). */
    public function forget(int $id): void
    {
        $this->app->store->q('DELETE FROM kv WHERE k = ?', ["wopi_lock:$id"]);
        foreach ($this->app->store->q("SELECT k, v FROM kv WHERE k LIKE 'wopi_tok:%'")->fetchAll() as $r)
            if ((int)(json_decode((string)$r['v'], true)['f'] ?? 0) === $id) $this->app->store->q('DELETE FROM kv WHERE k = ?', [$r['k']]);
    }

    /** The tokens past their time, removed (a few at a time). */
    private function forgetExpired(): void
    {
        $rows = $this->app->store->q("SELECT k, v FROM kv WHERE k LIKE 'wopi_tok:%' LIMIT 200")->fetchAll();
        foreach ($rows as $r) if ((json_decode((string)$r['v'], true)['exp'] ?? 0) < time()) $this->app->store->q('DELETE FROM kv WHERE k = ?', [$r['k']]);
    }

    /** The token's grant for this file, or null (unknown, expired, another file). */
    public function grant(string $token, int $id): ?array
    {
        if ($token === '' || strlen($token) > 200) return null;
        $g = json_decode($this->app->store->get('wopi_tok:' . hash('sha256', $token)), true);
        if (!is_array($g) || ($g['f'] ?? 0) !== $id || ($g['exp'] ?? 0) < time()) return null;
        return $g;
    }

    // ---------- the WOPI side: Collabora calling this server ----------

    /** /wopi/files/<id>[/contents]: the answer as [code, headers, body]. */
    public function wopi(string $method, string $sub): array
    {
        if (!preg_match('#^/(\d+)(/contents)?$#', $sub, $m)) return [404, [], ''];
        $id = (int)$m[1]; $contents = isset($m[2]);
        $g = $this->grant((string)($_GET['access_token'] ?? ''), $id);
        if ($g === null) return [401, [], ''];
        $this->app->setSpace((int)($g['space'] ?? 0));
        $f = $this->app->files()->get($id);
        if ($f === null || !is_file((string)$f['path'])) return [404, [], ''];
        // 1.99.1: the file the token was given for, not another under its id: one merged into another (Library::absorb
        // gives the other back) or a new one that took the id of an erased one
        if ((int)$f['id'] !== $id || (isset($g['c']) && (int)$g['c'] !== (int)$f['created'])) return [404, [], ''];
        $write = $g['w'] && !Library::readonly((string)$f['folder']);
        $override = strtoupper((string)($_SERVER['HTTP_X_WOPI_OVERRIDE'] ?? ''));
        $lockHdr = (string)($_SERVER['HTTP_X_WOPI_LOCK'] ?? '');
        try {
            if (!$contents && $method === 'GET') return [200, ['Content-Type: application/json'], json_encode($this->fileInfo($f, $write, (string)($g['d'] ?? '')) + (($g['o'] ?? '') !== '' ? ['PostMessageOrigin' => (string)$g['o']] : []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];
            if ($contents && $method === 'GET') {
                Privacy::raise($this->app->privacy()->folderLevel((string)$f['folder'])); // as at opening: the folder's level counts too
                Privacy::as('office', fn() => Http::check($this->internal(), (int)$f['size'])); // the content leaves for Collabora
                return [200, ['Content-Type: application/octet-stream', 'X-WOPI-ItemVersion: ' . $this->version($f)], (string)file_get_contents((string)$f['path'])];
            }
            if ($method !== 'POST') return [405, [], ''];
            if ($contents) return $override === 'PUT' || $override === '' ? $this->put($f, $write, $lockHdr) : [501, [], ''];
            return match ($override) {
                'LOCK' => $this->lock($f, $write, $lockHdr, (string)($_SERVER['HTTP_X_WOPI_OLDLOCK'] ?? '')),
                'GET_LOCK' => [200, ['X-WOPI-Lock: ' . ($write ? $this->currentLock($id) ?? '' : '')], ''], // 1.99.1: a reader is not given the editor's lock
                'REFRESH_LOCK' => $write ? $this->refresh($f, $lockHdr) : [409, ['X-WOPI-Lock: ', 'X-WOPI-LockFailureReason: read only'], ''],
                'UNLOCK' => $write ? $this->unlock($f, $lockHdr) : [409, ['X-WOPI-Lock: ', 'X-WOPI-LockFailureReason: read only'], ''],
                default => [501, [], ''], // PUT_RELATIVE, RENAME_FILE…: not offered (UserCanNotWriteRelative)
            };
        } catch (PrivacyBlocked $e) {
            return [403, [], ''];
        }
    }

    /** 1.99.0 (task 4.2): one person per assistant, but one name per device, so two windows editing together are told apart in Collabora. */
    private function fileInfo(array $f, bool $write, string $device = ''): array
    {
        $who = $this->app->cfg->lang === 'fr' ? 'Vous' : 'You';
        return [
            'BaseFileName' => (string)$f['name'], 'Size' => (int)filesize((string)$f['path']), 'Version' => $this->version($f),
            'OwnerId' => 'talixio', 'UserId' => 'talixio-user' . ($device !== '' ? '-' . substr(hash('sha256', $device), 0, 8) : ''),
            'UserFriendlyName' => $who . ($device !== '' ? " ($device)" : ''),
            'UserCanWrite' => $write, 'ReadOnly' => !$write, 'SupportsUpdate' => $write, 'SupportsLocks' => true,
            'UserCanNotWriteRelative' => true, 'UserCanRename' => false, 'SupportsRename' => false,
            'LastModifiedTime' => $this->modified($f), 'DisablePrint' => false, 'HideExportOption' => false,
            'EnableOwnerTermination' => false, 'IsAdminUser' => false,
        ];
    }

    private function version(array $f): string { clearstatcache(true, (string)$f['path']); return (string)filesize((string)$f['path']) . '-' . (string)hash_file('xxh3', (string)$f['path']); } // the content, not its time: two saves in a second differ

    private function modified(array $f): string { clearstatcache(true, (string)$f['path']); return gmdate('Y-m-d\TH:i:s.000\Z', (int)filemtime((string)$f['path'])); }

    private function currentLock(int $id): ?string
    {
        $l = json_decode($this->app->store->get("wopi_lock:$id"), true);
        return is_array($l) && ($l['exp'] ?? 0) > time() ? (string)$l['lock'] : null;
    }

    private function setLock(int $id, ?string $lock): void
    {
        if ($lock === null) $this->app->store->q('DELETE FROM kv WHERE k = ?', ["wopi_lock:$id"]);
        else $this->app->store->set("wopi_lock:$id", json_encode(['lock' => $lock, 'exp' => time() + self::LOCK_TTL]));
    }

    private function conflict(int $id, string $why = ''): array
    {
        return [409, array_filter(['X-WOPI-Lock: ' . ($this->currentLock($id) ?? ''), $why !== '' ? 'X-WOPI-LockFailureReason: ' . $why : '']), ''];
    }

    private function lock(array $f, bool $write, string $lock, string $old): array
    {
        $id = (int)$f['id'];
        if (!$write) return [409, ['X-WOPI-Lock: ', 'X-WOPI-LockFailureReason: read only'], ''];
        if ($lock === '' || strlen($lock) > 1024) return [400, [], ''];
        $cur = $this->currentLock($id);
        if ($old !== '') { // UNLOCK_AND_RELOCK
            if ($cur !== $old) return $this->conflict($id, 'lock mismatch');
            $this->setLock($id, $lock); return [200, [], ''];
        }
        if ($cur !== null && $cur !== $lock) return $this->conflict($id, 'locked by another session');
        $this->setLock($id, $lock);
        return [200, ['X-WOPI-ItemVersion: ' . $this->version($f)], ''];
    }

    private function refresh(array $f, string $lock): array
    {
        $id = (int)$f['id'];
        if ($this->currentLock($id) !== $lock || $lock === '') return $this->conflict($id, 'lock mismatch');
        $this->setLock($id, $lock); return [200, [], ''];
    }

    private function unlock(array $f, string $lock): array
    {
        $id = (int)$f['id'];
        if ($this->currentLock($id) !== $lock || $lock === '') return $this->conflict($id, 'lock mismatch');
        $this->setLock($id, null);
        return [200, ['X-WOPI-ItemVersion: ' . $this->version($f)], ''];
    }

    /** PutFile: the saved content, a new version of the file (read, indexed and masked again in the background). */
    private function put(array $f, bool $write, string $lock): array
    {
        $id = (int)$f['id'];
        if (!$write) return [401, [], ''];
        $cur = $this->currentLock($id);
        if ($cur !== null && $cur !== $lock) return $this->conflict($id, 'locked by another session');
        if ($cur === null && (int)filesize((string)$f['path']) > 0) return $this->conflict($id, 'not locked'); // WOPI: only an empty file is written unlocked
        // Collabora says which version it started from: a file changed meanwhile (another way) is not overwritten
        $ts = (string)($_SERVER['HTTP_X_COOL_WOPI_TIMESTAMP'] ?? $_SERVER['HTTP_X_LOOL_WOPI_TIMESTAMP'] ?? '');
        if ($ts !== '' && $ts !== $this->modified($f))
            return [409, ['Content-Type: application/json'], json_encode(['COOLStatusCode' => 1010, 'LOOLStatusCode' => 1010])];
        $dir = $this->app->cfg->filesDir(); @mkdir($dir, 0750, true);
        $tmp = $dir . '/.wopi-' . bin2hex(random_bytes(6));
        $in = fopen('php://input', 'rb'); $out = fopen($tmp, 'wb'); $n = 0;
        if (!$in || !$out) return [500, [], ''];
        while (!feof($in)) {
            $chunk = (string)fread($in, 1 << 16); $n += strlen($chunk);
            if ($n > self::MAX_BYTES) { fclose($in); fclose($out); @unlink($tmp); return [413, [], '']; }
            fwrite($out, $chunk);
        }
        fclose($in); fclose($out);
        try { $this->app->files()->replace($id, $tmp, (string)$f['mime'], false, 'upload'); }
        catch (\RuntimeException $e) { Log::warn('collabora save: ' . $e->getMessage()); return [500, [], '']; }
        finally { if (is_file($tmp)) @unlink($tmp); } // 1.99.1: never left behind
        $f = $this->app->files()->get($id) ?? $f;
        return [200, ['Content-Type: application/json', 'X-WOPI-ItemVersion: ' . $this->version($f)], json_encode(['LastModifiedTime' => $this->modified($f)])];
    }
}
