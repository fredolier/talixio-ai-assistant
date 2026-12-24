<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.248.0 (docs/design/client-offers.md, « The manager's page »): what the manager of a client asks for the people of their own firm,
 * done by the agent. The manager's assistant only writes the request in its own data (Colleagues); it has no way to the agent, to
 * Docker nor to the admin page. The agent comes to read it, and decides here, from fleet.json alone:
 *
 * - seven requests exist: add a person, suspend, resume, send an access link, and (1.257.0) the firm's rules, its AI, its law account.
 *   Nothing deletes, changes an offer or reads anything; what the server or the contract decided is never loosened (FleetRules);
 * - the person must be of the manager's own client, and not a manager: anyone else is answered as unknown;
 * - the number of people is the file's (clients.<slug>.seats); what the request itself says of it is not read;
 * - the access link goes to the address on file for that person, and to nobody else: the manager is told it left, never the link.
 *   Until it is used the person's password stays as it was; two-step sign-in stays on.
 *
 * 1.254.0: it also sends the first access link of the people a client's file made with "welcome", once the server can write emails.
 */
final class FleetColleagues
{
    public const DO = ['add', 'suspend', 'resume', 'access', ...self::HOUSE];
    /** What a manager decides for the whole firm (Fleet::setHouse). */
    public const HOUSE = ['rules', 'ai', 'law'];
    /** The secrets of these requests, sealed by the manager's assistant with the key only it and the server have. */
    public const SEALED = ['ai' => 'key', 'law' => 'secret'];
    private const REQUESTS = '/data/colleagues/requests.json'; // written by Colleagues, in the assistant's volume
    private const READ_MAX = 65536;      // of the file of requests, whatever the assistant wrote there
    public const AT_ONCE = 20;           // requests waiting, for one manager
    private const ADDS_A_DAY = 10;       // per client
    private const LINK_EVERY = 600;      // seconds between two links for one person
    private const JUST_MADE = 3600;      // an assistant made less than an hour ago gets its first link, not a renewed one
    private const WELCOME_EVERY = 600;   // seconds between two tries at a first link that did not leave
    private const WELCOME_FOR = 7 * 86400; // a first link that could not leave for so long never does: they came in otherwise since
    private const LINK_LIFE = 3 * 86400;
    /** Accounts of a client, the suspended included: seats free up when someone is suspended, not without end. */
    private const KEPT = 3;

    private string $file;
    /** @var callable(string $to, string $subject, string $markdown, string $html): void */
    private $mail;

    public function __construct(private Fleet $fleet, private string $stateDir, ?callable $mail = null)
    {
        $this->file = "$stateDir/colleagues.json";
        $this->mail = $mail ?? $this->fleet->mail(...);
    }

    /** One turn: each manager's requests done, their page brought up to date. @return string[] what was done, for the log */
    public function tick(): array
    {
        $log = $this->welcome();
        foreach ($this->fleet->state()['instances'] as $id => $i) {
            if (empty($i['manager']) || !empty($i['suspended'])) continue;
            try { array_push($log, ...$this->turn((string)$id)); }
            catch (\Throwable $e) { $log[] = "$id: " . $e->getMessage(); }
        }
        return $log;
    }

    /** The first access link of those who wait for it, one a turn (their assistant may still be starting); $i['welcome'] is its language. */
    private function welcome(): array
    {
        $s = $this->fleet->state();
        foreach ($s['instances'] as $id => $i) if (($i['welcome'] ?? '') !== '' && (int)$i['created'] < time() - self::WELCOME_FOR) { $this->fleet->note((string)$id, ['welcome' => '']); $s['instances'][$id]['welcome'] = ''; }
        if (!Fleet::mailOn($s['settings']['mail'])) return [];
        $tried = JsonFile::read($this->file)['welcome'] ?? [];
        foreach ($s['instances'] as $id => $i) {
            $id = (string)$id;
            if (($i['welcome'] ?? '') === '' || !empty($i['suspended']) || time() - (int)($tried[$id] ?? 0) < self::WELCOME_EVERY) continue;
            JsonFile::update($this->file, function (array $d) use ($id) { $d['welcome'][$id] = time(); return [$d, null]; });
            try { $answer = $this->fleet->waitHealthy($id, 120) ? $this->link($s, (string)($i['client'] ?? ''), $id, $i['welcome'], true) : 'no_link'; }
            catch (\Throwable $e) { $answer = 'failed'; error_log("welcome $id: " . $e->getMessage()); }
            if ($answer === 'no_email') $this->fleet->note($id, ['welcome' => '']);
            return ["$id welcome $answer"];
        }
        return [];
    }

    private function turn(string $manager): array
    {
        $s = $this->fleet->state(); $client = (string)($s['instances'][$manager]['client'] ?? '');
        if (!isset($s['clients'][$client])) return [];
        [$code, $out] = $this->fleet->exec(Fleet::PREFIX . $manager, ['head', '-c', (string)self::READ_MAX, self::REQUESTS], 10);
        $asked = $code === 0 ? json_decode($out, true) : null;
        $log = []; $done = JsonFile::read($this->file)['done'][$manager] ?? [];
        foreach (is_array($asked) ? array_slice(array_values($asked), 0, self::AT_ONCE) : [] as $r) {
            if (!is_array($r) || !is_string($r['id'] ?? null) || !preg_match('/^[0-9a-f]{16}$/D', $r['id']) || isset($done[$r['id']])) continue; // done already: the assistant was not told yet
            $this->keep($manager, $r['id'], 'failed'); // before it is done: a restart in the middle never does it twice
            try { $answer = $this->do($client, $manager, $r); }
            catch (\Throwable $e) { $answer = 'failed'; error_log("colleagues $manager: " . $e->getMessage()); }
            $this->keep($manager, $r['id'], $done[$r['id']] = $answer);
            $log[] = "$manager " . (in_array($r['do'] ?? '', self::DO, true) ? $r['do'] : '?') . " $answer";
        }
        $this->tell($manager, $client, $done);
        return $log;
    }

    /** The answer kept: 200 a manager, the oldest go. */
    private function keep(string $manager, string $id, string $answer): void
    {
        JsonFile::update($this->file, function (array $s) use ($manager, $id, $answer) {
            $s['done'][$manager][$id] = $answer;
            $s['done'][$manager] = array_slice($s['done'][$manager], -200, null, true);
            return [$s, null];
        });
    }

    /** One request. The answer is one word the page has a sentence for (web/app/499-colleagues.js). */
    private function do(string $client, string $manager, array $r): string
    {
        $s = $this->fleet->state(); $lang = ($r['lang'] ?? '') === 'fr' ? 'fr' : 'en';
        $do = $r['do'] ?? '';
        if ($do === 'add') return $this->add($s, $client, $r, $lang);
        if (in_array($do, self::HOUSE, true)) return $this->house($s, $client, $manager, $do, $r['value'] ?? null);
        $id = $r['who'] ?? null; $i = is_string($id) ? ($s['instances'][$id] ?? null) : null;
        if (!in_array($do, self::DO, true) || !$i || ($i['client'] ?? '') !== $client || !empty($i['manager']) || FleetCommons::is($i)) return 'refused';
        if ($do === 'suspend') { $this->fleet->suspend($id, true); return 'ok'; }
        return $do === 'resume' ? $this->resume($id) : $this->access($id, $lang);
    }

    /** 1.257.0: what the firm decides for all its people. Its secret arrives sealed: one that is not, or not by this manager's assistant, is refused. */
    private function house(array $s, string $client, string $manager, string $what, mixed $value): string
    {
        if (!is_array($value) || ($what === 'ai' && $value && !FleetAi::firmMay($s, $manager))) return 'refused';
        $k = self::SEALED[$what] ?? '';
        if (($value[$k] ?? '') !== '') {
            $value[$k] = is_string($value[$k]) ? Secrets::openWith($value[$k], Fleet::secretKey($s, $manager)) : null;
            if ($value[$k] === null) return 'refused';
        }
        try { $this->fleet->setHouse($client, $what, $value); } catch (\InvalidArgumentException) { return 'refused'; }
        return 'ok';
    }

    /** What the page says of the firm's own choices; a key is never in it. */
    private static function houseOf(array $s, string $client, string $manager): array
    {
        $c = $s['clients'][$client]; $ai = FleetAi::of($s, $manager); $law = FleetRules::law($s, $client); $eu = (string)($s['settings']['eu_provider'] ?? '');
        return ['rules' => (object)($c['rules'] ?? []), 'above' => (object)FleetRules::above($s, $manager), 'europe' => !empty($s['settings']['eu_only']),
            'ai' => ['from' => $ai['from'] ?? ($eu !== '' ? 'server' : ''), 'name' => $ai ? FleetAi::label($ai) : ($eu !== '' ? Sovereign::info($eu)['name'] : ''), 'pack' => ($ai['from'] ?? '') === 'contract' ? $ai['name'] : '',
                'provider' => ($c['ai'] ?? [])['provider'] ?? '', 'url' => ($c['ai'] ?? [])['url'] ?? '', 'open' => FleetAi::firmMay($s, $manager)],
            'law' => ['from' => !empty($c['law']) ? 'firm' : ($law ? 'server' : ''), 'id' => ($c['law'] ?? [])['id'] ?? '']];
    }

    /** An access open again, within the places the client has (1.253.0: the admin page's button too). */
    public function resume(string $id): string
    {
        $s = $this->fleet->state(); $i = $s['instances'][$id] ?? throw new \InvalidArgumentException("no instance $id");
        if (empty($i['suspended'])) return 'ok';
        if (!$this->room($s, (string)($i['client'] ?? ''))) return 'full';
        $this->fleet->suspend($id, false);
        return 'ok';
    }

    /** The access link, sent to the person alone. $new: their assistant was just made, it may still be starting. */
    public function access(string $id, string $lang, bool $new = false): string
    {
        $s = $this->fleet->state(); $i = $s['instances'][$id] ?? throw new \InvalidArgumentException("no instance $id");
        if (!empty($i['suspended'])) return 'suspended';
        $new = $new && ($i['created'] ?? 0) > time() - self::JUST_MADE; // someone already there is always told that a link was asked for
        if ($new && !$this->fleet->waitHealthy($id, 120)) return 'no_link';
        return $this->link($s, (string)($i['client'] ?? ''), $id, $lang, $new);
    }

    /** Someone more in a client, asked from the admin page: the same rules and the same places as the manager's own page. */
    public function addTo(string $client, array $r): string
    {
        $s = $this->fleet->state();
        if (!isset($s['clients'][$client])) throw new \InvalidArgumentException("no client $client");
        return $this->add($s, $client, $r, ($r['lang'] ?? '') === 'fr' ? 'fr' : 'en');
    }

    /** Is there a place left? A client whose file gives no number is not counted (only one with a manager has to have it). */
    private function room(array $s, string $client): bool
    {
        $seats = (int)($s['clients'][$client]['seats'] ?? 0);
        return $seats === 0 || $this->active($s, $client) < $seats;
    }

    private function add(array $s, string $client, array $r, string $lang): string
    {
        $name = is_string($r['name'] ?? null) ? trim($r['name']) : ''; $email = is_string($r['email'] ?? null) ? strtolower(trim($r['email'])) : '';
        if (!self::validName($name) || !self::validEmail($email)) return 'refused';
        if (!Fleet::mailOn($s['settings']['mail'])) return 'no_mail'; // nobody could be given their access
        $own = FleetCommons::people($s, $client);
        foreach ($own as $i) if (strtolower($i['email'] ?? '') === $email) return 'known';
        $seats = (int)$s['clients'][$client]['seats'];
        if (!$this->room($s, $client) || ($seats > 0 && count($own) >= self::KEPT * $seats)) return 'full';
        if (count(array_filter($own, fn($i) => !empty($i['added']) && $i['created'] > time() - 86400)) >= self::ADDS_A_DAY) return 'later';
        $id = self::idFor($name, $s['instances'] + ($s['kept'] ?? []));
        $offer = $s['clients'][$client]['offer'] ?? [];
        // its first password is thrown away: the person chooses theirs with the link
        $this->fleet->create($id, $name, $email, $offer['memory_mb'] ?? null, $offer['cpus'] ?? null, ['client' => $client, 'added' => true] + $offer);
        if (!$this->fleet->waitHealthy($id, 120)) return 'no_link';
        try { $sent = $this->link($this->fleet->state(), $client, $id, $lang, true); } catch (\Throwable $e) { error_log("colleagues $id: " . $e->getMessage()); $sent = ''; }
        return $sent === 'ok' ? 'ok' : 'no_link'; // the person is there; the link can be sent again from the page
    }

    private function link(array $s, string $client, string $id, string $lang, bool $new): string
    {
        $i = $s['instances'][$id]; $to = (string)$i['email'];
        if (!Fleet::mailOn($s['settings']['mail'])) return 'no_mail';
        if (!self::validEmail($to)) return 'no_email';
        if (time() - (int)(JsonFile::read($this->file)['sent'][$id] ?? 0) < self::LINK_EVERY) return 'later';
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        [$code] = $this->fleet->command($id, ['access-link', hash('sha256', $token), (string)(time() + self::LINK_LIFE), $new ? 'new' : 'again']); // the assistant only knows its hash
        if ($code !== 0) return 'no_link';
        $t = fn(string $x) => I18n::tl($lang, $x, ['firm' => ($s['clients'][$client]['name'] ?? '') ?: 'Talixio', 'name' => $i['name']]);
        $title = $t($new ? 'Your assistant is ready' : 'Your access to your assistant');
        $text = $t($new ? 'Hello {name}, {firm} has opened an assistant for you. Choose your password to enter: this link works once, for three days.'
            : 'Hello {name}, {firm} asked for a new access link for you. It lets you choose a new password: it works once, for three days. If you did not expect it, do nothing: your password stays as it is.');
        $url = rtrim($this->fleet->url($id, $s), '/') . Welcome::PATH . $token;
        $foot = $t('This link is for you alone: nobody else received it, not even at {firm}.');
        ($this->mail)($to, $title, "$text\n\n$url\n\n$foot", MailTemplate::page($text, ['title' => $title, 'app' => $s['clients'][$client]['name'] ?? '', 'url' => $url, 'button' => $t('Choose my password'), 'footer' => $foot] + Theme::mailLook($this->stateDir, $i['theme'] ?? [])));
        JsonFile::update($this->file, function (array $d) use ($id) { $d['sent'][$id] = time(); return [$d, null]; });
        if (($i['welcome'] ?? '') !== '') $this->fleet->note($id, ['welcome' => '']); // whoever asked for it, they have their link
        return 'ok';
    }

    /** What the manager's page shows, written when it changed. No use of a colleague's assistant is in it: not when they came, nor what they do. */
    private function tell(string $manager, string $client, array $done): void
    {
        $s = $this->fleet->state(); $c = $s['clients'][$client]; $sent = JsonFile::read($this->file)['sent'] ?? []; $people = [];
        foreach (FleetCommons::people($s, $client) as $id => $i)
            $people[] = ['id' => (string)$id, 'name' => $i['name'], 'email' => $i['email'], 'manager' => !empty($i['manager']), 'suspended' => !empty($i['suspended']), 'since' => (int)$i['created'], 'sent' => $sent[$id] ?? null];
        $page = json_encode(['name' => $c['name'], 'seats' => (int)$c['seats'], 'mail' => Fleet::mailOn($s['settings']['mail']), 'house' => self::houseOf($s, $client, $manager), 'people' => $people, 'done' => (object)array_slice($done, -30, null, true)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $hash = sha1($page);
        if ((JsonFile::read($this->file)['told'][$manager] ?? '') === $hash) return;
        [$code] = $this->fleet->command($manager, ['colleagues', $page]);
        if ($code === 0) JsonFile::update($this->file, function (array $d) use ($manager, $hash) { $d['told'][$manager] = $hash; return [$d, null]; });
    }

    private function active(array $s, string $client): int
    {
        return count(array_filter(FleetCommons::people($s, $client), fn($i) => empty($i['suspended'])));
    }

    /** A person's name goes in an email the server signs: letters and what names are made of, so neither a link nor an address. */
    public static function validName(string $n): bool { return (bool)preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M} '’-]{1,59}\$/uD", $n); }

    public static function validEmail(string $e): bool { return strlen($e) <= 200 && preg_match('/^[a-z0-9._%+-]+@[a-z0-9.-]+$/iD', $e) && filter_var($e, FILTER_VALIDATE_EMAIL) !== false; }

    /** The identifier in the address: from the name, with a few letters more when it is taken. */
    private static function idFor(string $name, array $taken): string
    {
        $plain = (string)preg_replace('/&([a-z]{1,2})(?:acute|grave|circ|uml|cedil|tilde|ring|slash|caron|lig);/i', '$1', htmlentities($name, ENT_NOQUOTES)); // é → e
        $base = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($plain)), '-');
        $base = rtrim(substr($base, 0, 24), '-');
        $base = (string)preg_replace('/^' . FleetCommons::PREFIX . '/', 'p-' . FleetCommons::PREFIX, $base); // those are the common libraries' names
        if (!Fleet::validId($base) || isset($taken[$base])) do { $id = (preg_match('/^[a-z]/', $base) ? $base : 'p') . '-' . bin2hex(random_bytes(2)); } while (isset($taken[$id]) || !Fleet::validId($id));
        return $id ?? $base;
    }
}
