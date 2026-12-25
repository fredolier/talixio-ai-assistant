<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The firm's common library (docs/design/common-library.md), seen from a person's own assistant: it asks the library's container in
 * their name, with this assistant's own key. Nothing is kept here: a right taken back holds at the next request.
 * Off unless the server says where the library is.
 */
final class CommonsClient
{
    private const TIMEOUT = 60;
    private const TIMEOUT_FILE = 900;            // a large document
    private const PASSED = ['content-type', 'content-disposition', 'content-length', 'content-range', 'accept-ranges', 'content-security-policy', 'x-content-type-options', 'cache-control', 'etag', 'referrer-policy'];

    public function __construct(private App $app) {}

    /** Said by the server only (Fleet::spec), never by a saved setting. */
    public static function on(): bool { return self::url() !== ''; }

    private static function url(): string { return (string)getenv('TALIXIO_COMMONS_URL'); }

    private function headers(): array { return ['Authorization: Bearer ' . Links::self() . ':' . getenv('TALIXIO_COMMONS_KEY')]; }

    public function get(string $what, array $query = []): array { return $this->answer($this->ask('GET', $what . ($query ? '?' . http_build_query($query) : ''))); }

    public function post(string $what, array $body): array { return $this->answer($this->ask('POST', $what, ['Content-Type: application/json'], json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE))); }

    /** A document sent: 'add' with a folder, 'replace' with an id and its rev. */
    public function send(string $what, string $path, string $name, string $type, array $fields): array
    {
        $r = Http::raw(self::url() . "/api/commons/$what", [CURLOPT_POST => true, CURLOPT_HTTPHEADER => $this->headers(), CURLOPT_TIMEOUT => self::TIMEOUT_FILE,
            CURLOPT_POSTFIELDS => ['file' => new \CURLFile($path, $type !== '' ? $type : 'application/octet-stream', $name)] + $fields], (int)filesize($path));
        return $this->answer([$r[0], $r[1]]);
    }

    /** The document itself, given to $write as it comes; $head gets the status and the headers first. Returns the status. */
    private function stream(string $what, array $headers, callable $head, callable $write): int
    {
        $code = 0; $got = []; $started = false;
        $start = function () use (&$started, &$code, &$got, $head) { if (!$started) { $started = true; $head($code, $got); } };
        [$status] = Http::raw(self::url() . "/api/commons/$what", [CURLOPT_HTTPHEADER => [...$this->headers(), ...$headers], CURLOPT_TIMEOUT => self::TIMEOUT_FILE,
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$code, &$got) {
                if (preg_match('#^HTTP/\S+ (\d{3})#', $line, $m)) { $code = (int)$m[1]; $got = []; }
                elseif (str_contains($line, ':')) { [$k, $v] = explode(':', $line, 2); if (in_array($k = strtolower(trim($k)), self::PASSED, true)) $got[$k] = trim($v); }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, string $piece) use ($start, $write) { $start(); return $write($piece) === false ? 0 : strlen($piece); }]);
        if ($status === 0 && !$started) throw new \RuntimeException('The common library does not answer. Try again in a moment.');
        $start();
        return $status;
    }

    /** A document to the browser, as the library sends it: its headers say it runs nothing. */
    public function relay(int $id, string $how): void
    {
        $pass = [];
        foreach (['HTTP_RANGE' => 'Range', 'HTTP_IF_NONE_MATCH' => 'If-None-Match'] as $k => $h) if (is_string($_SERVER[$k] ?? null) && !preg_match('/[\r\n]/', $_SERVER[$k])) $pass[] = "$h: {$_SERVER[$k]}";
        $this->stream("$how/$id", $pass, function (int $code, array $h) {
            while (ob_get_level() > 0) ob_end_clean();
            http_response_code($code);
            foreach ($h + ['content-security-policy' => "default-src 'none'; sandbox", 'x-content-type-options' => 'nosniff'] as $k => $v) header("$k: $v");
        }, function (string $piece) { echo $piece; flush(); return !connection_aborted(); });
    }

    /** A document in a temporary file, for a copy in this person's own library. The caller removes it. */
    public function fetch(int $id): string
    {
        $tmp = (string)tempnam(sys_get_temp_dir(), 'commons'); $to = fopen($tmp, 'wb'); $said = '';
        try { $code = $this->stream("download/$id", [], function (int $c) use (&$ok) { $ok = $c === 200; }, function (string $piece) use ($to, &$ok, &$said) { return $ok ? fwrite($to, $piece) === strlen($piece) : ($said .= $piece) !== null; }); }
        catch (\Throwable $e) { fclose($to); unlink($tmp); throw $e; }
        fclose($to);
        if ($code !== 200) { unlink($tmp); $this->answer([$code, $said]); }
        return $tmp;
    }

    /** Whether what this work read may go there: nothing goes down a level, nothing Secret is shared. @throws CommonsRefused */
    public static function mayPut(string $from, string $to): void
    {
        if ($from === 'secret') throw new CommonsRefused('This comes from a Secret space: it is not shared.');
        if (Privacy::rank($to) < Privacy::rank($from)) throw new CommonsRefused('This comes from a Confidential space: it only goes to a Confidential folder of the common library.');
    }

    /** @return array{0:int,1:string} */
    private function ask(string $method, string $what, array $headers = [], ?string $body = null): array
    {
        try { return array_slice(Http::request($method, self::url() . "/api/commons/$what", [...$this->headers(), ...$headers], $body, self::TIMEOUT), 0, 2); }
        catch (PrivacyBlocked $e) { throw $e; }
        catch (\RuntimeException $e) { Log::warn("common library: {$e->getMessage()}"); return [0, '']; }
    }

    /** The answer, or the library's refusal as this assistant's own. */
    private function answer(array $r): array
    {
        $d = json_decode($r[1], true); $said = is_array($d) && is_string($d['error'] ?? null) ? $d['error'] : '';
        if ($r[0] === 200 && is_array($d)) return $d;
        $said = I18n::t($this->app, $said !== '' ? $said : 'The common library does not answer. Try again in a moment.');
        throw match (true) {
            $r[0] === 404 => new NotFound($said), $r[0] === 409 => new Conflict($said), in_array($r[0], [401, 403], true) => new CommonsRefused($said),
            $r[0] === 400 => new \InvalidArgumentException($said), default => new \RuntimeException($said),
        };
    }
}
