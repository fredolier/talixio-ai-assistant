<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.254.0 (docs/design/client-offers.md): how the manager of a firm confirms a change to its people. With an authenticator app, its
 * code, each time. Else, where sign-in codes come by email, the password and a code of its own kind sent to the same address: they
 * open the page for OPEN seconds, in the browser that asked. An open session is never enough, nor is an open mailbox beside it.
 */
final class ManagerCode
{
    public const OPEN = 600;
    private const KEY = 'manager_code'; // in the browser's session

    public function __construct(private Auth $auth, private MailCode $codes) {}

    /** 'app', 'mail', or '' when this person signs in with a password alone: they cannot change anything here. */
    public function way(): string { return $this->auth->totpEnabled() ? 'app' : ($this->auth->signinEmail() !== '' ? 'mail' : ''); }

    /** Was the emailed code given here a short while ago? Not any more once the password or the address changed. */
    public function open(array $session): bool
    {
        $o = $session[self::KEY]['open'] ?? [];
        return $this->way() === 'mail' && ($o['until'] ?? 0) > time() && hash_equals((string)$o['for'], $this->for());
    }

    /** Sends the code (the password was checked by the caller). @throws as MailCode::send */
    public function send(array &$session, string $ip): void
    {
        $session[self::KEY] = ['code' => $this->codes->send($this->auth->signinEmail(), $this->for(), $session[self::KEY]['code'] ?? [], $ip, MailCode::PEOPLE)];
    }

    /** The emailed code: right, it opens the page and is used up; wrong, it is counted. */
    public function give(array &$session, string $code): bool
    {
        $pending = $session[self::KEY]['code'] ?? [];
        $right = $this->way() === 'mail' && $this->codes->check($pending, $code, $this->for());
        $session[self::KEY] = $right ? ['open' => ['until' => time() + self::OPEN, 'for' => $this->for()]] : ['code' => $pending];
        return $right;
    }

    /** A sign-in code is worth nothing here, nor this one at sign-in. */
    private function for(): string { return hash('sha256', MailCode::PEOPLE . '|' . $this->auth->mailStepFor($this->auth->signinEmail())); }
}
