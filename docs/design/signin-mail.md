# Signing in: a code by email, and how long it lasts (1.249.0)

A law firm's assistant was opened by a password alone unless the person turned on an authenticator app, which few do. The code
by email asks nothing to install, and a server can require it for a client.

## The rule
After the right password, a browser the assistant does not know gives a 6-digit code sent to the address on file.
- It comes **in addition** to the password: an open mailbox alone opens nothing.
- A browser that gave one is known for 30 days (`TALIXIO_SIGNIN_TRUST_DAYS`, 0 = asked every time), unless its owner unticks the box.
- A passkey needs no code. With an authenticator app on, its code is asked and no email leaves; a known browser never replaces it.
- The access link (`Welcome`) comes to the same mailbox: the browser that used it is known.

## What holds it (`MailCode`, `KnownBrowsers`, `Auth`)
| Attack | Answer |
|---|---|
| Guess the code | 5 tries, 10 minutes, then another code; a wrong one also counts as a wrong password |
| Use a code seen elsewhere | It belongs to the browser that asked: only a salted hash is kept, in that session |
| Reuse it, or after a password change | One use; it holds the password's generation and the address |
| Flood the mailbox | Nothing leaves without the right password; 30 s between two, 5 an hour per network address, 20 an hour in all |
| Learn the address from the sign-in page | `m•••@firm.example`, and only after the right password |
| A stolen session turns the code off or sends it elsewhere | The password is asked, and a code from the new address |
| Copy the known-browser cookie | HttpOnly; its hash is kept; dropped with the device, a password change, another address |

The address is part of `Auth::generation()`: turning the code on signs the other devices out once.

## How long a sign-in lasts
`TALIXIO_SESSION_HOURS`: 0 (30 days without use, as before), 8, 12, 24, 168 or 2160. Counted from the sign-in, whatever the
activity, by the server (`Devices::seen`), so a copied cookie ends too.

## Set by the server
In a client's file, for everybody (`defaults`) or for one person: `signin: {email_code, session_hours, trust_days}`
(`FleetSignin`, form checked there). Also on the admin page, *Sign-in…*. What the server sets is locked in the assistant.

- The container never holds the mail account. It asks the agent, by a port of Caddy that serves one address
  (`/signin-code`), with a key of its own derived from `secret_root`. The agent writes to the address **on file** only.
- Without a mail account or an address the code is not required, since nobody could come in: the deployment's `warnings` and the
  admin page say so.

## The manager's page (1.254.0, `ManagerCode`)
Without an authenticator app, the emailed code confirms what a manager changes for their people (`client-offers.md`). An open session is
not enough, nor is an open mailbox beside it: the password is asked first, then a code of its own kind (`MailCode::PEOPLE`, worth nothing at
sign-in, as a sign-in code is worth nothing there), whose email says what it is for. It opens the changes for ten minutes, in the browser
that asked, until the password or the address changes. A stolen session within those ten minutes can add or suspend someone; every one
of these can be undone, and no colleague's link is ever shown.

## A lost phone
*Turn off two-step sign-in (lost phone)* and `talixio totp off` removed the authenticator only: the phone's passkey, its open
session and its notifications stayed. They now change an epoch every way in is made under (`Settings::lostPhone`), and drop the
devices and the notifications. A reset asked on the admin page, this one or the password, is told to the person.

An address set by the server stays required after a reset. A phone left unlocked also holds the mailbox and maybe the password:
give a new password too.

## Not done
- A ticket from a linked assistant (`/sso`) opens a session without a code: it carries the trust of the assistant it comes from.
- An assistant that reads the same mailbox can read the codes. They are of no use outside the browser that asked.
- Tested against a fake mail server and a fake Docker.
