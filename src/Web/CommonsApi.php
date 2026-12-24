<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What a firm's common library answers (Commons), to the assistants of its people: `Authorization: Bearer <person>:<key>`. It is reached
 * from the server's own network only (Fleet::caddyfile), and the container answers nothing else: no page, no session, no other route.
 * The assistants relay these same addresses to their person's browser (CommonsPages).
 */
final class CommonsApi
{
    public const READ = ['home', 'list', 'search', 'trash', 'journal'];                              // GET /api/commons/<one>
    public const OF_ONE = ['about', 'text', 'versions', 'view', 'download', 'thumb'];                          // GET /api/commons/<one>/<document>
    public const FILES = ['view', 'download', 'thumb'];                                               // … of which these answer the document itself
    public const DO = ['note', 'rename', 'move', 'delete', 'version', 'presence', 'folder', 'folder-rename', 'folder-delete', 'share', 'restore']; // POST, JSON
    public const SEND = ['add', 'replace'];                                                           // POST, a form with the document
    private const MAX_JSON = 20_000_000;

    private Commons $commons;

    public function __construct(private App $app, private Web $web) { $this->commons = $app->commons(); }

    public function handle(string $method, string $path): void
    {
        try {
            $who = $this->commons->who((string)preg_replace('/^Bearer\s+/i', '', (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '')));
            if (!$who) { $this->web->json(['error' => 'Your access to the common library is closed.'], 401); return; }
            if (!preg_match('#^/api/commons/([a-z-]+)(?:/(\d{1,12}))?$#D', $path, $m)) throw new NotFound('not found');
            $id = (int)($m[2] ?? 0);
            if ($method === 'GET' && $id && in_array($m[1], self::FILES, true)) { $this->send($who, $id, $m[1]); return; }
            $this->web->json(match (true) {
                $method === 'GET' && !$id && in_array($m[1], self::READ, true) => $this->read($who, $m[1]),
                $method === 'GET' && $id > 0 && $m[1] === 'about' => $this->commons->about($who, $id),
                $method === 'GET' && $id > 0 && $m[1] === 'text' => $this->commons->text($who, $id),
                $method === 'GET' && $id > 0 && $m[1] === 'versions' => ['versions' => $this->commons->versions($who, $id)],
                $method === 'POST' && in_array($m[1], self::SEND, true) => ['file' => $this->receive($who, $m[1])],
                $method === 'POST' && in_array($m[1], self::DO, true) => $this->do($who, $m[1], json_decode((string)(Body::read(self::MAX_JSON) ?? throw new \InvalidArgumentException('Request too large.')), true) ?: []),
                default => throw new NotFound('not found'),
            });
        } catch (NotFound $e) { $this->web->json(['error' => $e->getMessage()], 404);
        } catch (CommonsRefused $e) { $this->web->json(['error' => $e->getMessage()], 403);
        } catch (Conflict $e) { $this->web->json(['error' => $e->getMessage(), 'conflict' => true], 409);
        } catch (\InvalidArgumentException $e) { $this->web->json(['error' => $e->getMessage()], 400);
        } catch (\Throwable $e) { $this->web->json(['error' => Web::internalError($e, 'commons')], 500); }
    }

    private static function given(array $from, string $k): string { return is_string($from[$k] ?? null) ? $from[$k] : ''; }

    private function read(array $who, string $what): array
    {
        return match ($what) {
            'home' => $this->commons->home($who),
            'list' => $this->commons->list($who, self::given($_GET, 'folder')),
            'search' => ['results' => $this->commons->search($who, self::given($_GET, 'q'), (int)($_GET['limit'] ?? 20))],
            'trash' => ['items' => $this->commons->trash($who), 'days' => Library::TRASH_DAYS],
            'journal' => ['log' => $this->commons->journal($who)],
        };
    }

    private function send(array $who, int $id, string $how): void
    {
        $f = $this->commons->file($who, $id);
        if ($how !== 'thumb') $this->commons->opened($who, $f, $how, isset($_SERVER['HTTP_RANGE']));
        $this->web->serveShared($f, $how);
    }

    private function receive(array $who, string $what): array
    {
        $f = $_FILES['file'] ?? null;
        if (!is_array($f) || !is_string($f['tmp_name'] ?? null) || ($f['error'] ?? -1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']))
            throw new \InvalidArgumentException(in_array($f['error'] ?? -1, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'File too large.' : 'Upload failed.');
        return $what === 'add' ? $this->commons->add($who, self::given($_POST, 'folder'), $f['tmp_name'], (string)$f['name'], (string)$f['type'])
            : $this->commons->replace($who, (int)($_POST['id'] ?? 0), $f['tmp_name'], (string)$f['type'], self::given($_POST, 'rev'));
    }

    private function do(array $who, string $what, array $b): array
    {
        $c = $this->commons; $id = (int)($b['id'] ?? 0); $t = fn(string $k) => self::given($b, $k);
        return match ($what) {
            'note' => ['file' => $c->note($who, $t('folder'), $t('name'), $t('text'), $id ?: null, $t('rev'), $t('draft'))],
            'rename' => ['file' => $c->rename($who, $id, $t('name'))],
            'move' => ['file' => $c->move($who, $id, $t('folder'))],
            'version' => ['file' => $c->restoreVersion($who, $id, (int)($b['version'] ?? 0), $t('rev'))],
            'presence' => $c->presence($who, $id, $t('tab'), !empty($b['editing']), !empty($b['gone'])),
            'delete' => (function () use ($c, $who, $id) { $c->delete($who, $id); return ['ok' => true]; })(),
            'folder' => ['folder' => $c->createFolder($who, $t('in'), $t('name'))],
            'folder-rename' => ['folder' => $c->renameFolder($who, $t('folder'), $t('name'))],
            'folder-delete' => ['deleted' => $c->deleteFolder($who, $t('folder'))],
            'share' => ['folder' => $c->share($who, $t('name'), !empty($b['new']), $t('everyone'), $t('level'), is_array($b['people'] ?? null) ? $b['people'] : [])],
            'restore' => ['folder' => $c->restore($who, $id, $t('folder'), (int)($b['at'] ?? 0))],
        };
    }
}
