<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.249.0 (docs/design/signin-mail.md): how the people of this server sign in, as the admin page or a client's file says it:
 *
 *   "signin": { "email_code": true, "session_hours": 12, "trust_days": 30 }
 *
 * and the emailed code itself. An assistant has no mail account of the server's: it hands the six digits to the agent through a
 * door of Caddy's of their own, with a key made for that assistant alone. The agent writes the email, a fixed text, to the address
 * on file for that person and to no other: a key that leaked can only send codes to its own person, a few an hour.
 */
final class FleetSignin
{
    public const PORT = 8766;            // Caddy's door for the assistants (Fleet::caddyfile)
    public const PATH = '/signin-code';
    private const SENT_HOUR = MailCode::MAX_SENT_HOUR_ALL;

    public function __construct(private Fleet $fleet, private string $stateDir) {}

    /** The rules, checked. $at: where they are written, for the message. */
    public static function rules(array $r, string $at = 'signin'): array
    {
        foreach (array_diff(array_map('strval', array_keys($r)), ['email_code', 'session_hours', 'trust_days']) as $k) throw new \InvalidArgumentException("$at: unknown key \"" . mb_substr($k, 0, 60) . '" (email_code, session_hours, trust_days)');
        if (isset($r['email_code']) && !is_bool($r['email_code'])) throw new \InvalidArgumentException("$at.email_code: true or false");
        foreach (['session_hours' => Settings::SESSION_CHOICES, 'trust_days' => Settings::TRUST_CHOICES] as $k => $choices)
            if (isset($r[$k]) && (!is_int($r[$k]) || !isset($choices[$r[$k]]))) throw new \InvalidArgumentException("$at.$k: one of " . implode(', ', array_keys($choices)));
        if (($r['session_hours'] ?? 0) === 0) unset($r['session_hours']); // as usual, and the person's to choose
        return $r;
    }

    /** What the container of $id is given: [its environment, the settings its person cannot change]. */
    public static function env(array $s, string $id): array
    {
        $i = $s['instances'][$id]; $r = $i['signin'] ?? []; $env = []; $locked = [];
        foreach (['session_hours' => 'TALIXIO_SESSION_HOURS', 'trust_days' => 'TALIXIO_SIGNIN_TRUST_DAYS'] as $k => $name)
            if (isset($r[$k])) { $env[] = "$name={$r[$k]}"; $locked[] = $name; }
        if (self::codeOn($s, $id)) array_push($env, 'TALIXIO_SIGNIN_EMAIL=' . $i['email'], 'TALIXIO_SIGNIN_MAILER=http://' . Fleet::CADDY . ':' . self::PORT . self::PATH, 'TALIXIO_SIGNIN_KEY=' . self::key($s, $id));
        return [$env, $locked];
    }

    /** Is the code asked of this person? Not before the server can write to them: they could not come in. */
    private static function codeOn(array $s, string $id): bool { return !empty($s['instances'][$id]['signin']['email_code']) && self::missing($s, $id) === '' && !empty($s['secret_root']); }

    /** Why the code asked for by the rules is not asked yet, '' when nothing is missing. */
    public static function missing(array $s, string $id): string
    {
        if (empty($s['instances'][$id]['signin']['email_code'])) return '';
        if (!FleetColleagues::validEmail((string)($s['instances'][$id]['email'] ?? ''))) return "$id: no code by email yet, this person has no email address.";
        return Fleet::mailOn($s['settings']['mail'] ?? []) ? '' : "$id: no code by email yet, the server has no mail account (talixio-assistant mail).";
    }

    private static function key(array $s, string $id): string { return hash_hmac('sha256', "signin:$id", (string)$s['secret_root']); }

    /** An assistant's request to send its person's code. @return bool false: refused (unknown, wrong key, not asked for, too many) */
    public function send(array $b, ?callable $mail = null): bool
    {
        $id = is_string($b['id'] ?? null) ? $b['id'] : ''; $code = is_string($b['code'] ?? null) ? $b['code'] : ''; $key = is_string($b['key'] ?? null) ? $b['key'] : '';
        $s = $this->fleet->state(); $i = $s['instances'][$id] ?? null;
        if (!$i || !empty($i['suspended']) || !self::codeOn($s, $id) || !hash_equals(self::key($s, $id), $key) || !preg_match('/^\d{6}$/D', $code)) return false;
        $ok = JsonFile::update("{$this->stateDir}/signin-codes.json", function (array $d) use ($id) {
            $d = array_filter(array_map(fn($at) => array_values(array_filter((array)$at, fn($t) => $t > time() - 3600)), $d));
            if (count($d[$id] ?? []) >= self::SENT_HOUR) return [$d, false];
            $d[$id][] = time();
            return [$d, true];
        });
        if (!$ok) return false;
        $firm = (string)($s['clients'][$i['client'] ?? '']['name'] ?? '');
        [$subject, $text, $page] = MailCode::message(($b['lang'] ?? '') === 'fr' ? 'fr' : 'en', ($i['theme']['organisation'] ?? '') ?: $firm ?: ($i['name'] ?: 'Talixio'), $code, ($b['what'] ?? '') === MailCode::PEOPLE ? MailCode::PEOPLE : MailCode::SIGNIN);
        ($mail ?? $this->fleet->mail(...))((string)$i['email'], $subject, $text, MailTemplate::page($text, $page + Theme::mailLook($this->stateDir, $i['theme'] ?? [])));
        return true;
    }
}
