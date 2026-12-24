<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.248.0: /welcome/<token>, the access link the server emails to one person (FleetColleagues): it lets them choose their password,
 * once, before it ends. Only its hash is kept here. Opening it changes nothing: a mail filter that visits it does not use it up.
 */
final class Welcome
{
    private const KEY = 'access_link';
    public const PATH = '/welcome/';

    public function __construct(private App $app) {}

    /** $first: an assistant just made, whose person has not been here yet. */
    public function open(string $hash, int $until, bool $first): bool
    {
        if (!preg_match('/^[0-9a-f]{64}$/D', $hash) || $until <= time() || $until > time() + 7 * 86400) return false;
        $this->app->store->set(self::KEY, "$hash|$until|" . ($first ? 'new' : 'again')); // the link before this one stops working
        if (!$first) $this->app->notifier()->notify(I18n::t($this->app, 'A new access link was sent to you'),
            I18n::t($this->app, 'The person who manages your firm asked for it; it went to your email address only. If you did not expect it, do nothing: your password stays as it is.'), type: 'security');
        return true;
    }

    private function valid(string $token): bool
    {
        [$hash, $until] = explode('|', $this->app->store->get(self::KEY)) + [1 => '0'];
        return $hash !== '' && (int)$until > time() && hash_equals($hash, hash('sha256', $token));
    }

    public function handle(Web $web, string $method, string $token): void
    {
        header('X-Robots-Tag: noindex, nofollow'); header('Referrer-Policy: no-referrer');
        $lang = I18n::visitor((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')); $t = fn(string $s, array $v = []) => htmlspecialchars(I18n::tl($lang, $s, $v), ENT_QUOTES);
        $page = fn(int $code, string $title, string $body) => $web->shareHtml($code, $lang, I18n::tl($lang, $title), $body, foot: $this->app->theme()->shownName());
        if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) { $page(405, 'Not allowed', ''); return; }
        $post = $method === 'POST';
        if ($post && Auth::fromOtherSite()) { $page(403, 'Not allowed', ''); return; }
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) || !$this->valid($token)) {
            $page(404, 'Link not available', '<p class="muted">' . $t('This link has ended or was already used. Ask the person who manages your firm for a new one.') . '</p>');
            return;
        }
        $error = '';
        if ($post) {
            $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : ''; $again = is_string($_POST['again'] ?? null) ? $_POST['again'] : '';
            $error = $pw !== $again ? 'The two passwords differ.' : (mb_strlen($pw) < Guests::MIN_PASSWORD ? 'The new password must be at least 12 characters.' : '');
            if ($error === '') {
                $this->app->store->set(self::KEY, ''); // used
                $this->app->links()->renewed();
                Settings::setPassword($this->app->cfg->dataDir, $pw); // every device signs in again; two-step sign-in stays as it is
                $auth = new Auth($this->app); // 1.249.0: the link came by email to the address the codes go to: this browser proved it reads it
                if ($auth->signinEmailLocked()) (new KnownBrowsers($this->app, $auth))->remember('');
                header('Cache-Control: no-store'); header('Location: ' . Config::basePath() . '/', true, 303);
                return;
            }
        }
        $in = fn(string $name, string $label, string $more = '') => '<label>' . $t($label) . "<br><input type=\"password\" name=\"$name\" autocomplete=\"new-password\" minlength=\"" . Guests::MIN_PASSWORD . "\" required$more></label>";
        $page($error ? 400 : 200, 'Choose your password', '<p class="muted">' . $t('It opens your own assistant. Nobody else knows it, not even at your firm.') . '</p><form method="post" class="pw">'
            . $in('password', 'New password (12 characters at least)', ' autofocus') . $in('again', 'The same password again') . '<button type="submit">' . $t('Open my assistant') . '</button>'
            . ($error ? '<p class="err" role="alert">' . $t($error) . '</p>' : '') . '</form>');
    }
}
