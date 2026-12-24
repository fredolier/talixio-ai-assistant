<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The firm's common library in a person's own application: /api/commons/… relayed to the library (CommonsApi), which decides. The
 * session, the header against other sites and the size of a request were checked before (Web::handle). Two things are done here, because
 * they touch the person's own documents: put a copy of one there, and take a copy of one here.
 */
final class CommonsPages
{
    private CommonsClient $commons;

    public function __construct(private App $app, private Web $web) { $this->commons = $app->commonsClient(); }

    /** $path: what follows /api/commons. */
    public function handle(string $method, string $path, array $b): void
    {
        if (!CommonsClient::on() || !preg_match('#^/([a-z-]+)(?:/(\d{1,12}))?$#D', $path, $m)) throw new NotFound('not found');
        $what = $m[1]; $id = (int)($m[2] ?? 0);
        if ($method === 'GET' && $id && in_array($what, CommonsApi::FILES, true)) { $this->commons->relay($id, $what); return; }
        $this->web->json(match (true) {
            $method === 'GET' && !$id && in_array($what, CommonsApi::READ, true) => $this->commons->get($what, array_filter($_GET, 'is_string')),
            $method === 'GET' && $id > 0 && in_array($what, CommonsApi::OF_ONE, true) => $this->commons->get("$what/$id"),
            $method === 'POST' && in_array($what, CommonsApi::SEND, true) => $this->send($what),
            $method === 'POST' && in_array($what, CommonsApi::DO, true) => $this->commons->post($what, $b),
            $method === 'POST' && $what === 'put' => $this->put((int)($b['file'] ?? 0), is_string($b['folder'] ?? null) ? $b['folder'] : ''),
            $method === 'POST' && $what === 'take' => $this->take((int)($b['id'] ?? 0), is_string($b['folder'] ?? null) ? $b['folder'] : ''),
            default => throw new NotFound('not found'),
        });
    }

    private function send(string $what): array
    {
        $f = $_FILES['file'] ?? null;
        if (!is_array($f) || !is_string($f['tmp_name'] ?? null) || ($f['error'] ?? -1) !== UPLOAD_ERR_OK) throw new \InvalidArgumentException(I18n::t($this->app, ($f['error'] ?? -1) === UPLOAD_ERR_INI_SIZE ? 'File too large.' : 'Upload failed.'));
        return $this->commons->send($what, $f['tmp_name'], (string)$f['name'], (string)$f['type'], array_filter($_POST, 'is_string'));
    }

    /** A copy of one of the person's documents, in the common library. The person's own stays as it is. */
    private function put(int $id, string $folder): array
    {
        $f = $this->app->files()->get($id) ?? throw new NotFound('not found');
        CommonsClient::mayPut($this->app->privacy()->folderLevel((string)$f['folder']), (string)$this->commons->get('list', ['folder' => $folder])['level']);
        return $this->commons->send('add', (string)$f['path'], (string)$f['name'], (string)$f['mime'], ['folder' => $folder]);
    }

    /** A copy of a common document, in the person's own library: read there as written by others. */
    private function take(int $id, string $folder): array
    {
        $d = $this->commons->get("about/$id"); $folder = Library::normalize($folder !== '' ? $folder : Library::INBOX);
        if ($this->app->privacy()->writeDown($folder, (string)$d['level']) !== null) throw new CommonsRefused(I18n::t($this->app, 'This document is Confidential: copy it to the folder of a space that is at least as protected.'));
        $tmp = $this->commons->fetch($id);
        try { $new = $this->app->files()->save($tmp, (string)$d['file']['name'], '', $folder, false, 'guest'); } finally { if (is_file($tmp)) @unlink($tmp); }
        $this->app->fileRepository()->hasGuestFiles();
        return ['id' => $new, 'folder' => $folder];
    }
}
