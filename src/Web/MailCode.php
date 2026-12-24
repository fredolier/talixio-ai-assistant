<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.249.0 (docs/design/signin-mail.md): the code sent by email after the password, when the browser is not a known one.
 * What waits for its answer is kept in the browser's own session (never in the database): the code only works in the
 * browser that asked for it, for TTL seconds, once, and MAX_TRIES wrong answers end it.
 */
final class MailCode
{
    public const TTL = 600;
    public const MAX_TRIES = 5;
    public const RESEND = 30;             // seconds before another code may be asked for
    public const MAX_SENT_HOUR = 5;       // per address: only someone with the right password gets here
    public const MAX_SENT_HOUR_ALL = 20;  // from all addresses together

    /** What a code is for, said in its email: to sign in, or to look after the people of one's firm (ManagerCode). */
    public const SIGNIN = 'signin';
    public const PEOPLE = 'people';

    public function __construct(private App $app, private Auth $auth) {}

    /**
     * Sends a code to $email unless one was sent less than RESEND seconds ago. $for: what it is good for (the password's
     * generation and the address), so that a code sent before either changed is worth nothing.
     * @param array $pending what the session holds ([] = nothing)
     * @return array what the session must hold from now on
     */
    public function send(string $email, string $for, array $pending, string $ip, string $what = self::SIGNIN): array
    {
        if ($this->alive($pending, $for) && $pending['sent'] > time() - self::RESEND) return $pending;
        if ($this->auth->count("mailcode:$ip", 3600) >= self::MAX_SENT_HOUR || $this->auth->count('mailcode:*', 3600) >= self::MAX_SENT_HOUR_ALL)
            throw new \InvalidArgumentException('Too many codes were sent. Try again in an hour, or use a device already signed in.');
        $this->auth->hit("mailcode:$ip"); $this->auth->hit('mailcode:*');
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->mail($email, $code, $what);
        $salt = bin2hex(random_bytes(16));
        return ['salt' => $salt, 'hash' => self::hash($salt, $code), 'for' => $for, 'sent' => time(), 'tries' => 0];
    }

    /** Is there a code waiting that can still be answered? */
    public function alive(array $pending, string $for): bool
    {
        return ($pending['hash'] ?? '') !== '' && hash_equals((string)$pending['for'], $for) && $pending['sent'] > time() - self::TTL && $pending['tries'] < self::MAX_TRIES;
    }

    /** Is this the code that waits? A wrong answer is counted in $pending; the session must be saved after this. */
    public function check(array &$pending, string $code, string $for): bool
    {
        if (!$this->alive($pending, $for)) return false;
        $pending['tries']++;
        return hash_equals((string)$pending['hash'], self::hash((string)$pending['salt'], (string)preg_replace('/\s+/', '', $code)));
    }

    /** An address as the sign-in page shows it: enough to recognise one's own, not to learn it. */
    public static function hidden(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        return mb_substr($name, 0, 1) . '•••@' . $domain;
    }

    private static function hash(string $salt, string $code): string { return hash('sha256', "$salt|$code"); }

    /** The email: [subject, text, MailTemplate::page options]. $name: the firm, else the assistant. */
    public static function message(string $lang, string $name, string $code, string $what = self::SIGNIN): array
    {
        $people = $what === self::PEOPLE;
        $t = fn(string $s, array $v = []) => I18n::tl($lang, $s, $v);
        return [$t($people ? '{code} is your code to manage your people' : '{code} is your sign-in code', ['code' => $code]),
            $t($people ? 'Your code to manage the people of {name}:' : 'Your code to sign in to {name}:', ['name' => $name]) . "\n\n# $code\n\n" . $t('It works for {n} minutes, once, in the browser that asked for it.', ['n' => intdiv(self::TTL, 60)])
            . "\n\n" . $t('You did not ask for it? Someone knows your password: give this code to nobody, and change your password.'),
            ['title' => $t($people ? 'Your people' : 'Sign-in code'), 'app' => $name, 'url' => '', 'footer' => '']];
    }

    /** By the server's agent when it asks for the code itself (FleetSignin), else with the assistant's own mail account. */
    private function mail(string $email, string $code, string $what): void
    {
        $app = $this->app; $c = $app->cfg; $lang = I18n::lang($app);
        if ($c->signinMailer !== '') {
            [$status] = Http::request('POST', $c->signinMailer, ['Content-Type: application/json'], json_encode(['id' => Links::self(), 'key' => (string)getenv('TALIXIO_SIGNIN_KEY'), 'code' => $code, 'lang' => $lang, 'what' => $what]), 40);
            if ($status !== 200) throw new \RuntimeException("the server's agent answered $status");
            return;
        }
        if (!$app->email()->canSend()) throw new \RuntimeException('no mail server is set up');
        [$subject, $text, $page] = self::message($lang, $app->theme()->organisation() ?: $c->name, $code, $what);
        Privacy::as('signin', fn() => $app->email()->send($email, $subject, $text, [], $page));
    }
}
