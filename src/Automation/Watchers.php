<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The watchers (1.135.0, J3-8; PRD R208–R216): agents without a model. A watcher listens to a webhook, probes a page, a
 * certificate, or waits for a date, and costs nothing while nothing comes: no model is called here. When something
 * comes and passes its filter, it is written in the watcher's box, said in a notice (if asked), and the routine it is
 * tied to runs at once (its parent: the routine's own prompt runs, the event is not handed to it as words; the routine
 * reads the box with watch_events). An incoming event is data from outside: its signature is checked, its rate is
 * limited, a repeat is dropped, and it never carries an instruction nor starts an act by itself.
 *
 * Who makes a watcher (R213, open): you, in Automations (1.280.0: in its one list). The public receiver lives here, in the assistant
 * (R215/R216): POST /api/watch/<token>, signed with the watcher's secret.
 */
final class Watchers
{
    public const KINDS = ['webhook', 'page', 'cert', 'date'];
    /** Events a webhook watcher takes in an hour; more are refused (429) and said once. */
    public const PER_HOUR = 60;
    /** The largest body taken: a webhook is a notice, not a file. */
    public const MAX_BODY = 262144;
    /** How long a delivery is remembered to drop its repeats. */
    public const DEDUP = 7 * 86400;
    /** Events kept per watcher: the oldest go first. */
    public const KEEP = 200;
    /** A page or certificate is looked at this often at most (minutes). */
    public const MIN_EVERY = 5;
    public const MAX_WATCHERS = 50;

    public function __construct(private App $app)
    {
        $db = $app->store->db;
        $db->exec("CREATE TABLE IF NOT EXISTS watchers(id INTEGER PRIMARY KEY, created INTEGER NOT NULL, name TEXT NOT NULL, kind TEXT NOT NULL,
            token TEXT NOT NULL DEFAULT '', secret TEXT NOT NULL DEFAULT '', url TEXT NOT NULL DEFAULT '', at INTEGER NOT NULL DEFAULT 0,
            every INTEGER NOT NULL DEFAULT 15, days INTEGER NOT NULL DEFAULT 14, filter TEXT NOT NULL DEFAULT '', notify INTEGER NOT NULL DEFAULT 1,
            task INTEGER NOT NULL DEFAULT 0, space INTEGER NOT NULL DEFAULT 0, enabled INTEGER NOT NULL DEFAULT 1, checked INTEGER NOT NULL DEFAULT 0,
            state TEXT NOT NULL DEFAULT '', fired INTEGER NOT NULL DEFAULT 0, last_fired INTEGER NOT NULL DEFAULT 0, refused INTEGER NOT NULL DEFAULT 0)");
        $db->exec("CREATE TABLE IF NOT EXISTS watcher_events(id INTEGER PRIMARY KEY, watcher INTEGER NOT NULL, at INTEGER NOT NULL, digest TEXT NOT NULL,
            summary TEXT NOT NULL, body TEXT NOT NULL DEFAULT '', matched INTEGER NOT NULL DEFAULT 1, seen INTEGER NOT NULL DEFAULT 0)");
        $db->exec('CREATE INDEX IF NOT EXISTS watcher_events_w ON watcher_events(watcher, at)');
    }

    /** A new watcher. Returns it with its secret, shown this once (a webhook's). */
    public function create(array $w): array
    {
        $st = $this->app->store;
        if ((int)$st->q('SELECT COUNT(*) FROM watchers')->fetchColumn() >= self::MAX_WATCHERS) throw new \InvalidArgumentException('Too many watchers: delete one first.');
        $kind = in_array($w['kind'] ?? '', self::KINDS, true) ? $w['kind'] : throw new \InvalidArgumentException('Unknown kind of watcher.');
        $f = $this->fields($w + ['notify' => 1], $kind);
        $token = $kind === 'webhook' ? bin2hex(random_bytes(16)) : '';
        $secret = $kind === 'webhook' ? bin2hex(random_bytes(24)) : '';
        $st->q('INSERT INTO watchers(created, name, kind, token, secret, url, at, every, days, filter, notify, task, space) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [time(), $f['name'], $kind, $token, $secret, $f['url'], $f['at'], $f['every'], $f['days'], $f['filter'], $f['notify'], $f['task'], $f['space']]);
        return $this->get((int)$st->db->lastInsertId()) + ['secret' => $secret];
    }

    /** Changes a watcher: name, url, at, every, days, filter, notify, task, enabled. Its kind and token stay. */
    public function update(int $id, array $w): array
    {
        $row = $this->raw($id) ?? throw new NotFound('No such watcher.');
        $f = $this->fields($w + $row, $row['kind']);
        $this->app->store->q('UPDATE watchers SET name=?, url=?, at=?, every=?, days=?, filter=?, notify=?, task=?, space=?, enabled=? WHERE id=?',
            [$f['name'], $f['url'], $f['at'], $f['every'], $f['days'], $f['filter'], $f['notify'], $f['task'], $f['space'], !empty($w['enabled'] ?? $row['enabled']) ? 1 : 0, $id]);
        if (($f['url'] !== $row['url']) || ($f['at'] !== (int)$row['at'])) $this->app->store->q("UPDATE watchers SET state = '', checked = 0 WHERE id = ?", [$id]);
        return $this->get($id);
    }

    /** A new secret for a webhook watcher (the old one stops working at once). */
    public function newSecret(int $id): array
    {
        $row = $this->raw($id) ?? throw new NotFound('No such watcher.');
        if ($row['kind'] !== 'webhook') throw new \InvalidArgumentException('Only a webhook watcher has a secret.');
        $secret = bin2hex(random_bytes(24));
        $this->app->store->q('UPDATE watchers SET secret = ? WHERE id = ?', [$secret, $id]);
        return $this->get($id) + ['secret' => $secret];
    }

    public function delete(int $id): void
    {
        $this->app->gestures()->onEvent($id); // a gesture that waited for it would wait forever: it is due now
        $this->app->store->q('DELETE FROM watcher_events WHERE watcher = ?', [$id]);
        $this->app->store->q('DELETE FROM watchers WHERE id = ?', [$id]);
    }

    private function fields(array $w, string $kind): array
    {
        $name = trim(mb_substr(preg_replace('/\s+/u', ' ', (string)($w['name'] ?? '')), 0, 80));
        if ($name === '') throw new \InvalidArgumentException('A watcher needs a name.');
        $url = trim((string)($w['url'] ?? ''));
        if (in_array($kind, ['page', 'cert'], true)) {
            if ($kind === 'cert' && preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $url)) $url = "https://$url";
            if (!preg_match('~^https?://[^\s<>"]{1,1000}$~i', $url) || !parse_url($url, PHP_URL_HOST)) throw new \InvalidArgumentException('A page or a certificate watcher needs an http(s) address.');
            if ($kind === 'cert' && strtolower((string)parse_url($url, PHP_URL_SCHEME)) !== 'https') throw new \InvalidArgumentException('A certificate is looked at on an https address.');
        } else $url = '';
        $at = (int)($w['at'] ?? 0);
        if ($kind === 'date' && $at <= 0) throw new \InvalidArgumentException('A date watcher needs its date.');
        $task = max(0, (int)($w['task'] ?? 0));
        if ($task && !$this->app->store->task($task)) throw new \InvalidArgumentException('No such routine.');
        $filter = trim(mb_substr(str_replace("\r", '', (string)($w['filter'] ?? '')), 0, 1000));
        foreach (self::rules($filter) as $r) if ($r === null) throw new \InvalidArgumentException('A filter line is « field = value », « field ~ text » or « field != value ».');
        return ['name' => $name, 'url' => $url, 'at' => $kind === 'date' ? $at : 0, 'every' => max(self::MIN_EVERY, min(1440, (int)($w['every'] ?? 15))),
            'days' => max(1, min(90, (int)($w['days'] ?? 14))), 'filter' => $filter, 'notify' => !empty($w['notify']) ? 1 : 0, 'task' => $task, 'space' => max(0, (int)($w['space'] ?? 0))];
    }

    private function raw(int $id): ?array { return $this->app->store->q('SELECT * FROM watchers WHERE id = ?', [$id])->fetch() ?: null; }

    /** A watcher as shown: never its secret. */
    public function get(int $id): ?array
    {
        $w = $this->raw($id);
        if (!$w) return null;
        $new = (int)$this->app->store->q('SELECT COUNT(*) FROM watcher_events WHERE watcher = ? AND seen = 0 AND matched = 1', [$id])->fetchColumn();
        return ['id' => (int)$w['id'], 'name' => $w['name'], 'kind' => $w['kind'], 'url' => $w['url'], 'at' => (int)$w['at'], 'every' => (int)$w['every'],
            'days' => (int)$w['days'], 'filter' => $w['filter'], 'notify' => (bool)$w['notify'], 'task' => (int)$w['task'], 'space' => (int)$w['space'],
            'enabled' => (bool)$w['enabled'], 'checked' => (int)$w['checked'], 'state' => $w['state'], 'fired' => (int)$w['fired'], 'last_fired' => (int)$w['last_fired'],
            'refused' => (int)$w['refused'], 'new' => $new, 'path' => $w['token'] !== '' ? '/api/watch/' . $w['token'] : ''];
    }

    /** A watcher by its number (« 3 », « #3 ») or its name (case ignored). */
    public function find(string $nameOrId): ?array
    {
        $x = trim($nameOrId);
        if (preg_match('/^#?(\d+)$/', $x, $m)) return $this->get((int)$m[1]);
        $id = $this->app->store->q('SELECT id FROM watchers WHERE lower(name) = lower(?) ORDER BY id LIMIT 1', [$x])->fetchColumn();
        return $id ? $this->get((int)$id) : null;
    }

    public function all(): array
    {
        return array_map(fn($r) => $this->get((int)$r['id']), $this->app->store->q('SELECT id FROM watchers ORDER BY id')->fetchAll());
    }

    /** The events of one watcher (or of all), the newest first. $seen marks them read. */
    public function events(int $watcher = 0, int $n = 20, bool $onlyNew = false, bool $seen = false): array
    {
        $where = ['matched = 1']; $args = [];
        if ($watcher) { $where[] = 'watcher = ?'; $args[] = $watcher; }
        if ($onlyNew) $where[] = 'seen = 0';
        $rows = $this->app->store->q('SELECT e.*, w.name FROM watcher_events e JOIN watchers w ON w.id = e.watcher WHERE ' . implode(' AND ', $where) . ' ORDER BY e.id DESC LIMIT ' . max(1, min(100, $n)), $args)->fetchAll();
        if ($seen && $rows) $this->app->store->q('UPDATE watcher_events SET seen = 1 WHERE id IN (' . implode(',', array_map(fn($r) => (int)$r['id'], $rows)) . ')');
        return array_map(fn($r) => ['id' => (int)$r['id'], 'watcher' => (int)$r['watcher'], 'name' => $r['name'], 'at' => (int)$r['at'], 'summary' => $r['summary'], 'body' => $r['body'], 'seen' => (bool)$r['seen']], $rows);
    }

    /** Matched events not read yet, across watchers that do not notify (those that notify are counted as notices). */
    public function unseenQuiet(): int
    {
        return (int)$this->app->store->q('SELECT COUNT(*) FROM watcher_events e JOIN watchers w ON w.id = e.watcher WHERE e.seen = 0 AND e.matched = 1 AND w.notify = 0')->fetchColumn();
    }

    /**
     * A webhook delivery. $token: from the address; $headers: lower-cased names; $body: raw. Returns [http code, answer].
     * The secret is required on top of the address: GitHub's X-Hub-Signature-256, GitLab's X-Gitlab-Token, or
     * X-Talixio-Signature (sha256=<hmac of the body>) / Authorization: Bearer <secret> for anything else.
     */
    public function receive(string $token, array $headers, string $body): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) return [404, ['error' => 'not found']];
        $w = $this->app->store->q("SELECT * FROM watchers WHERE token = ? AND kind = 'webhook'", [$token])->fetch();
        if (!$w) return [404, ['error' => 'not found']];
        if (strlen($body) > self::MAX_BODY) return [413, ['error' => 'too large']];
        if (!self::signed($w['secret'], $headers, $body)) {
            $this->app->store->q('UPDATE watchers SET refused = refused + 1 WHERE id = ?', [$w['id']]);
            Log::warn("watcher {$w['id']}: a delivery without a valid signature was refused");
            return [401, ['error' => 'bad signature']];
        }
        if (!$w['enabled']) return [202, ['ok' => true, 'paused' => true]];
        $id = (int)$w['id'];
        $st = $this->app->store;
        $delivery = (string)($headers['x-github-delivery'] ?? $headers['x-gitlab-event-uuid'] ?? $headers['idempotency-key'] ?? $headers['x-request-id'] ?? '');
        $digest = hash('sha256', $delivery !== '' ? "id:$delivery" : "body:$body");
        if ($st->q('SELECT 1 FROM watcher_events WHERE watcher = ? AND digest = ? AND at > ?', [$id, $digest, time() - self::DEDUP])->fetch()) return [200, ['ok' => true, 'duplicate' => true]];
        if ((int)$st->q('SELECT COUNT(*) FROM watcher_events WHERE watcher = ? AND at > ?', [$id, time() - 3600])->fetchColumn() >= self::PER_HOUR) {
            $key = "watchers.flood.$id";
            if ((int)$st->get($key, '0') < time() - 3600) {
                $st->set($key, (string)time());
                $this->app->notifier()->notify(I18n::t($this->app, 'Watcher « {name} »', ['name' => $w['name']]),
                    I18n::t($this->app, 'More than {n} events in an hour: the next ones are refused for now.', ['n' => self::PER_HOUR]), (int)$w['space'], level: 'internal', type: 'security');
            }
            return [429, ['error' => 'too many events']];
        }
        $data = json_decode($body, true);
        if (!is_array($data)) { parse_str($body, $form); $data = isset($form['payload']) ? (json_decode((string)$form['payload'], true) ?: []) : []; }
        $event = (string)($headers['x-github-event'] ?? $headers['x-gitlab-event'] ?? $headers['x-event'] ?? '');
        $matched = self::matches($w['filter'], $data, $body, $event);
        $this->record($w, $digest, self::summary($data, $event, $body), $body, $matched);
        return [200, ['ok' => true, 'matched' => $matched]];
    }

    /** Whether a delivery carries the watcher's secret: compared in constant time. */
    public static function signed(string $secret, array $h, string $body): bool
    {
        if ($secret === '') return false;
        $mac = 'sha256=' . hash_hmac('sha256', $body, $secret);
        foreach (['x-hub-signature-256', 'x-talixio-signature'] as $k) if (isset($h[$k]) && hash_equals($mac, strtolower(trim((string)$h[$k])))) return true;
        if (isset($h['x-gitlab-token']) && hash_equals($secret, (string)$h['x-gitlab-token'])) return true;
        if (isset($h['authorization']) && preg_match('/^Bearer\s+(\S+)$/i', (string)$h['authorization'], $m) && hash_equals($secret, $m[1])) return true;
        return false;
    }

    /**
     * The filter: one rule a line, all must hold. « field = value » (equal, case ignored), « field != value »,
     * « field ~ text » (contains). A field is a dotted path in the JSON (workflow_run.conclusion), or « event » (the
     * event header), or « body » (the raw text). Empty: every event.
     * @return list<array{0:string,1:string,2:string}|null>
     */
    public static function rules(string $filter): array
    {
        $out = [];
        foreach (preg_split('/\n/', $filter) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) continue;
            $out[] = preg_match('/^([A-Za-z0-9_.\-]+)\s*(!=|=|~)\s*(.*)$/u', $line, $m) ? [$m[1], $m[2], trim($m[3])] : null;
        }
        return $out;
    }

    public static function matches(string $filter, array $data, string $body, string $event): bool
    {
        foreach (self::rules($filter) as $r) {
            if ($r === null) return false;
            [$field, $op, $want] = $r;
            $got = $field === 'event' ? $event : ($field === 'body' ? $body : self::path($data, $field));
            $got = is_scalar($got) ? (is_bool($got) ? ($got ? 'true' : 'false') : (string)$got) : '';
            $ok = match ($op) { '=' => mb_strtolower($got) === mb_strtolower($want), '!=' => mb_strtolower($got) !== mb_strtolower($want), '~' => $want === '' || mb_stripos($got, $want) !== false };
            if (!$ok) return false;
        }
        return true;
    }

    private static function path(array $data, string $path): mixed
    {
        $v = $data;
        foreach (explode('.', $path) as $k) { if (!is_array($v) || !array_key_exists($k, $v)) return null; $v = $v[$k]; }
        return $v;
    }

    /** A line that says what came, without a model: the event and the usual fields of GitHub, GitLab and the like. */
    public static function summary(array $data, string $event, string $body): string
    {
        $pick = [];
        foreach (['repository.full_name', 'project.path_with_namespace', 'workflow_run.name', 'object_attributes.title', 'pull_request.title', 'issue.title',
                  'check_suite.app.name', 'object_attributes.status', 'workflow_run.conclusion', 'check_run.conclusion', 'action', 'status', 'state', 'conclusion',
                  'name', 'title', 'message', 'text', 'ref'] as $k) {
            $v = self::path($data, $k);
            if (is_scalar($v) && ($v = trim((string)$v)) !== '' && !in_array($v, $pick, true)) $pick[] = mb_substr($v, 0, 120);
            if (count($pick) >= 5) break;
        }
        if (!$pick && !$data) $pick[] = mb_substr(trim($body), 0, 200);
        $s = ($event !== '' ? "$event: " : '') . implode(' · ', $pick);
        $s = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $s));
        return mb_substr($s !== '' ? $s : 'event', 0, 300);
    }

    /** Writes an event; a matched one fires: the notice, and the routine it is tied to runs now. */
    private function record(array $w, string $digest, string $summary, string $body, bool $matched): void
    {
        $st = $this->app->store;
        $id = (int)$w['id'];
        $st->q('INSERT INTO watcher_events(watcher, at, digest, summary, body, matched) VALUES(?,?,?,?,?,?)', [$id, time(), $digest, $summary, mb_substr($body, 0, 16000), $matched ? 1 : 0]);
        $st->q('DELETE FROM watcher_events WHERE watcher = ? AND id NOT IN (SELECT id FROM watcher_events WHERE watcher = ? ORDER BY id DESC LIMIT ' . self::KEEP . ')', [$id, $id]);
        if (!$matched) return;
        $st->q('UPDATE watchers SET fired = fired + 1, last_fired = ? WHERE id = ?', [time(), $id]);
        if ($w['notify']) $this->app->notifier()->notify(I18n::t($this->app, 'Watcher « {name} »', ['name' => $w['name']]), $summary, (int)$w['space'], level: 'internal', type: 'agent');
        if ($w['task'] && ($t = $st->task((int)$w['task'])) && $t['enabled']) $st->updateTask((int)$t['id'], ['next_run' => time()]);
        $this->app->gestures()->onEvent($id); // 1.137.0: a gesture of yours that waited for this event is due now
    }

    /** The worker's minute: pages, certificates and dates whose time has come. No model. */
    public function tick(int $now = 0): void
    {
        $now = $now ?: time();
        foreach ($this->app->store->q("SELECT * FROM watchers WHERE enabled = 1 AND kind IN ('page', 'cert', 'date')")->fetchAll() as $w) {
            if ($w['kind'] === 'date') {
                if ((int)$w['at'] <= $now && $w['state'] !== 'done') {
                    $this->app->store->q("UPDATE watchers SET state = 'done', checked = ? WHERE id = ?", [$now, $w['id']]);
                    $this->record($w, hash('sha256', "date:{$w['at']}"), I18n::t($this->app, 'The date has come: {date}.', ['date' => date('Y-m-d H:i', (int)$w['at'])]), '', true);
                }
                continue;
            }
            if ((int)$w['checked'] > $now - 60 * (int)$w['every']) continue;
            try { $this->probe($w, $now); }
            catch (\Throwable $e) { Log::warn("watcher {$w['id']}: {$e->getMessage()}"); }
        }
    }

    /** Looks at a page or a certificate now, for the person who asks; false for one that waits for an event. */
    public function look(int $id): bool
    {
        $w = $this->raw($id) ?? throw new NotFound('No such watcher.');
        if (!in_array($w['kind'], ['page', 'cert'], true)) return false;
        try { $this->probe($w, time()); } catch (\RuntimeException $e) { throw new \InvalidArgumentException($e->getMessage()); }
        return true;
    }

    private function probe(array $w, int $now): void
    {
        $this->app->store->q('UPDATE watchers SET checked = ? WHERE id = ?', [$now, $w['id']]);
        $w['kind'] === 'page' ? $this->page($w) : $this->cert($w, $now);
    }

    /** A page: up (2xx/3xx) or down. It fires when that changes, and the first time if it is down. */
    private function page(array $w): void
    {
        // an address you gave this watcher: approved like a request of yours, and journaled like any outside request
        try { [$code] = Privacy::as('watcher', fn() => Privacy::approved(fn() => Http::request('GET', $w['url'], [], null, 20, [CURLOPT_RANGE => '0-1023']))); $err = ''; }
        catch (\RuntimeException $e) { if (!str_starts_with($e->getMessage(), 'HTTP error')) throw $e; $code = 0; $err = substr($e->getMessage(), 12); } // a refusal of the privacy level is not « down »
        $state = $code >= 200 && $code < 400 ? 'up' : 'down';
        $was = (string)$w['state'];
        $this->app->store->q('UPDATE watchers SET state = ? WHERE id = ?', [$state, $w['id']]);
        if ($state === $was || ($was === '' && $state === 'up')) return;
        $what = $state === 'down'
            ? I18n::t($this->app, '{url} does not answer ({why}).', ['url' => $w['url'], 'why' => $code ? "HTTP $code" : ($err ?: 'no answer')])
            : I18n::t($this->app, '{url} answers again.', ['url' => $w['url']]);
        $this->record($w, hash('sha256', "page:$state:" . time()), $what, '', true);
    }

    /** A certificate: it fires once a day while fewer than « days » days are left. */
    private function cert(array $w, int $now): void
    {
        $host = (string)parse_url($w['url'], PHP_URL_HOST);
        $port = (int)(parse_url($w['url'], PHP_URL_PORT) ?: 443);
        Privacy::as('watcher', fn() => Privacy::approved(fn() => Http::check("https://$host:$port/", 0))); // the level, the Europe lock and the journal
        $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'SNI_enabled' => true, 'peer_name' => $host]]);
        $s = @stream_socket_client("ssl://$host:$port", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$s) throw new \RuntimeException("no TLS answer from $host:$port ($errstr)");
        $cert = stream_context_get_params($s)['options']['ssl']['peer_certificate'] ?? null;
        fclose($s);
        $info = $cert ? openssl_x509_parse($cert) : false;
        if (!$info) throw new \RuntimeException("no certificate from $host");
        $left = (int)floor(((int)$info['validTo_time_t'] - $now) / 86400);
        $this->app->store->q('UPDATE watchers SET state = ? WHERE id = ?', ["$left", $w['id']]);
        if ($left >= (int)$w['days']) return;
        $digest = hash('sha256', 'cert:' . date('Y-m-d', $now));
        if ($this->app->store->q('SELECT 1 FROM watcher_events WHERE watcher = ? AND digest = ?', [$w['id'], $digest])->fetch()) return; // once a day
        $this->record($w, $digest, $left < 0
            ? I18n::t($this->app, 'The certificate of {host} has expired.', ['host' => $host])
            : I18n::t($this->app, 'The certificate of {host} expires in {n} day(s).', ['host' => $host, 'n' => $left]), '', true);
    }

    /** Talia, « qu'est-ce qui m'attend ? » and the tools: one line per watcher with news. */
    public function text(): string
    {
        $lines = [];
        foreach ($this->all() as $w) $lines[] = "#{$w['id']} {$w['name']} ({$w['kind']}" . ($w['enabled'] ? '' : ', paused') . "): {$w['fired']} event(s)" . ($w['new'] ? ", {$w['new']} new" : '')
            . ($w['last_fired'] ? ', last ' . date('Y-m-d H:i', $w['last_fired']) : '') . ($w['task'] ? ", wakes routine #{$w['task']}" : '');
        return $lines ? implode("\n", $lines) : 'No watcher yet (Automations).';
    }
}
