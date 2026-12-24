# Several people on one server (Docker)

One assistant per person, each in its own container, with its own data, keys (and costs) and
password; a shared Ollama for search by meaning; an admin page with no need for SSH.

## Installing
```bash
sudo deploy/docker/install-stack.sh --domain assistant.example.com --email you@example.com
```
The script installs Docker, builds the image (several minutes, ~2.5 GB), starts Caddy (HTTPS),
Ollama, the agent and the admin page, then shows a **setup code**.

## The admin page (`https://<domain>/admin/`)
- First visit: the code, then your admin password and the authenticator app.
- Three places (since 1.253.0): **People**, **Server** (status, services, updates, activity) and **Settings** (general, security,
  store). On a phone they are at the bottom of the screen.
- You manage the accesses. No screen here shows what people write or keep.
- **Security** holds the allowed addresses and the password of this page.
  The allowed addresses apply to every visitor; only the admin container's own health check, from inside the container,
  gets past them, and it receives nothing but « ok ».
  Behind a second proxy (one of your own in front of the server), the page sees the address of the person, not the
  proxy's: an entry with the proxy's address, or a private range around it, lets in only people on that network
  (before 1.68.3 it let in everyone who came through the proxy). The page warns about an entry that holds the
  address of a proxy your own request came through.
  Locked out? On the server, `docker exec talixio-admin php /opt/talixio/deploy/docker/admin.php clear-allow-ips` empties the list (and
  only the list: the password and the code stay as they are); the change is in the activity log.
  If the page answers « The admin settings do not read », its settings file (`admin.json` in the admin container's
  data) is damaged: the page stays closed rather than starting a new setup without your allowed addresses. The
  container log says which file; mend it, or remove it to set the admin page up again with a new setup code.

## The people (since 1.253.0)
There is one line per person: assistants linked by one sign-in are together. Who needs you comes first, under *To look at*.
Press a name to open the person's page. It says how their assistant is, and gives the one button that helps now:
*Send a new access*, *Restart it* or *Reopen the access*.
- **Add**: a name and an email address. When the server has a mail account (**Settings** → *Emails of the server*), the person gets a
  link to choose their password, and you never see it. Without one, the page shows a first password to pass on, once.
- **Lost phone or password**: say what was lost. A lost phone loses its code, its passkeys and every open session at once.
- **Suspend**: the person cannot enter any more, and their reminders and routines stop. Nothing is deleted. *Reopen the access*
  brings everything back.
- **Remove**: offered once the access is suspended, or when the assistant no longer answers. You choose whether the data goes
  too. Data left behind is only given back to the same person: for someone new with the same identifier, the page asks first.
- **What applies when**: the sign-in, the name and the limits apply at once. The profession, the AI allowance, the features, the
  sandbox and the web server apply at night, between 2 and 5, when no mission runs. *Apply now* does it at once: the assistant
  restarts for a few seconds.
- **Technical**, folded at the end of the page: memory and processors, programs, web server, check, backup, log.
- *Bring an assistant from another server*, under the list: see *Moving an assistant to another server*.

**A client** (a firm set up from a file) has its own page: its places, its people, and what its contract fixes, which
is read only. *Add a person* gives the offer of the contract, within the places.

## Is the server the right size?
**Server** → *Status* shows:
- memory, processors (load over 1, 5 and 15 minutes) and disk (images, data, build cache);
- the **shared services** (Caddy, Ollama, agent, admin): whether they answer, how fast,
  their restarts and their memory;
- a **diagnosis** (Well sized, Tight, Undersized). It compares the promised limits
  (people, shared services and system) with the real memory, and checks processor load,
  swap and free disk. It also says how many more people you can add.

For each person: whether their assistant answers, the time of its last check, its restarts, and
whether it was stopped for lack of memory. If so, raise its limit (the person's page → *Technical* → *Memory and processors*).

## Addresses
`https://<domain>/<person>/` by default, or `https://<person>.<domain>/` (this needs a wildcard DNS record).
With one address, every assistant and the admin page share one web origin, so the browser does not
keep them apart: someone who can run code in their own assistant could reach another person's session.
Choose **subdomains** unless everyone on the server trusts each other. Local connectors always run in
the sandbox on a shared server.

## The sandbox, assistant by assistant
The sandboxed shell and local connectors run in a sandbox (bubblewrap) inside the assistant's
container. For it to start, the container needs a weaker kernel boundary: no AppArmor profile, a
seccomp profile that allows the sandbox, and its own `/proc`. So it is set for each assistant:
the person's page → *Technical* → *Run programs*.
- **On**: the shell and local connectors work. The container has those weaker protections.
- **Off** (the default for a new assistant): the container keeps Docker's own protections. The shell
  and local connectors are refused, with a message telling the person to ask you to turn the sandbox on.
  Remote connectors (an address) and the browser still work.
- The change applies at night, or at once with *Apply now*.
- Ubuntu 24.04 and later refuse the sandbox's user namespaces to a program without an AppArmor profile.
  Since 1.72.23, `install-stack.sh` installs one for bubblewrap on such a server (the same as `install.sh`); it never
  changes the server's setting, and does nothing on a server without it (Debian).
- An assistant whose sandbox cannot start says *the sandbox cannot start on this server* under that choice, followed by
  bubblewrap's own message. Where the server restricts user namespaces, it also says *run install-stack.sh once*:
  do so, then press *Make its container again*. Elsewhere (Debian), the cause is something else: the message says what, and
  points to this page.
- The check is the assistant's own sandbox, started with nothing to run. You can run it yourself on the server:
  `docker exec talixio-<id> php /opt/talixio/bin/talixio sandbox-check` (exit 0: it starts; 1: bubblewrap was refused,
  with its message; 3: it cannot be told). Only a refusal from bubblewrap itself shows the warning.

Assistants that existed before version 1.70.0 kept what the old server-wide AppArmor setting gave them
(on, unless you had turned it off). If you had turned it off, turn the sandbox on for the assistants that use the
shell or local connectors: before 1.70.0 they still had the seccomp profile and their own `/proc`, which is enough for
the sandbox on a server without AppArmor, so their shell worked; it is refused now. Every capability stays dropped, with no new privileges, a read-only
system and an unprivileged user, whether the sandbox is on or off.

## The web server, assistant by assistant
Since 1.72.9, each assistant can be served by FrankenPHP instead of `php -S`, one assistant at a time:
the person's page → *Technical* → *Web server*.
- **php -S** (the default, and the setting of every assistant made before 1.72.9): nothing changes.
- **FrankenPHP**: the same image, the same limits and protections; only the web server differs.
- The change applies at night, or at once with *Apply now*.
- The way back: choose *php -S* again. The person cannot change it from their own
  assistant.

## Profession, features and AI allowance, assistant by assistant
On the person's page, under *Offer* (since 1.244.0). For someone in a client's file, the contract sets it and it is read only:
- **Profession**: what the person's assistant starts with (see *Your profession*). They can change it.
- **Features** (since 1.246.0): untick what is not part of their offer. Unlike the profession, it is a limit: the server refuses
  it, its settings are locked, and their page *Your profession* shows it as not part of their assistant. What was already
  there is kept and can still be read. Automations cannot be left out.
- **AI allowance**: the AI you give them each month, in dollars at the providers' list prices. They see the share left, not
  the amount, and cannot raise it. When it is used up, the assistant stops calling models until the 1st. Empty: no
  allowance, they bring their own AI.
- Give an allowance only with a model whose price Talixio knows: a model without a price is not counted. What the person
  spends on a key of their own counts too.
- The change applies at night, or at once with *Apply now*.

## Signing in, assistant by assistant (since 1.249.0)
On the person's page, under **Sign-in**:
- **Code by email**: a browser the assistant does not know gives, after the password, a code sent to the person's address. The
  server sends it, with its own mail account (**Settings** → *Emails of the server*, or `talixio-assistant mail`). Without that account, or without an address, the code is
  not asked, and the page says so.
- **How long a sign-in lasts**, and for how long a browser stays known.

What you choose here is locked in the person's Settings. The assistant restarts. A client's file sets the same with `signin`.

## A server set up from a client's file (since 1.246.0)
The Debian package `talixio-assistant` installs this server and its assistants from one file, without the admin page:
`sudo talixio-assistant apply client.json --check` says what would change, and the same without `--check` does it.
talixio-debian writes that file from a client's configuration.
- Applied again, it changes only what differs. Nobody is ever removed: who left the file is named in the answer.
  A name or an email the file does not give is left as it is.
- The first passwords are in `/etc/talixio-assistant/first-passwords/`, which only root reads. Delete each once it is given.
- The admin page still works. For someone who belongs to a client, change the file too: the next deployment puts back
  what the file says.
- Updates come with the package (`apt upgrade`, then `apply` again), not from the admin page.
- **An address of its own** (since 1.254.0): `domain` on a client, `durand.example.com` for instance. Its people are then at
  `https://durand.example.com/<person>/` and nowhere else; the other clients and the admin page are not there. The name must point to
  this server, and to a proxy in front of it if there is one. Someone who already had an assistant has to use the new address.
- **The first access by email** (since 1.254.0): `welcome: fr` or `en` on a client. Each new person receives a link to choose their
  password, as soon as the server has its mail account. After a week without one, send the link from the person's page.
- **A common library** (since 1.259.0): `library: true` on a client gives its people a library they share, beside their own documents. One of
  them must have `manager: true`. It is one more container, which takes no place of the offer; the client's page on the admin page shows its state.
- **To save the whole server**: `/var/lib/docker/volumes`, `/etc/talixio-assistant` and `/var/lib/talixio-assistant`. On a new machine, put
  them back before Docker starts, install the package and run `apply` with the same file: everyone finds everything again, their
  password included.

## Several assistants for one person, one sign-in
A person can have more than one assistant: a work one and a private one, for example, each with its
own data, keys and provider. Talixio then has two levels: the **assistant** (a separate container,
nothing shared) and, inside it, its **spaces** (one memory and library, with the rules of their
confidentiality level).
- On the admin page, on the person's page: **Add an assistant** makes one more, already linked. To link assistants that
  exist, press *One sign-in for several assistants*, then tick those it opens. Only for one same person. A link works both ways, and the affected assistants restart.
  Links also pass through: link *Work* and *PIA* to *Private*, and *Work* opens *PIA* too, so every
  assistant lists all of the person's others.
- In the app, the assistant's name (top left, or in *More* on a phone) lists the others. Choosing
  one opens it in the same tab, already signed in. With the menu folded, the round badge at the top
  opens the same list.
- In the installed app, switching stays in the app's window when the assistants share one address
  (`assistant.example.com/alex-work/`, `…/alex-private/`). If a bar with the address and a ✕
  still appears, close the app and open it again once, so it picks up the change. With one address
  per assistant (`alex-work.example.com`), the browser always shows that bar: install each one.
- Each assistant has a coloured badge with its initials, taken from its id (`alex-acme` → AA): the
  same colour and letters on every assistant, so you can tell at a glance which one you are in.
  The list shows each assistant's name and id, the current one first.
- The names in that list come from the admin page, and are also each assistant's own name (in
  emails and notifications): its *Name* in Settings shows it, read-only. To change one, open the person's page on the admin page, then **Name and email**
  (`Alex — Work`, `Alex — Private`): that assistant and the ones linked to it restart, a few
  seconds each, to show the new name.
- The browser carries a ticket signed for that assistant only, valid once and for one minute. The
  assistants never talk to each other.
- The sign-in to the first assistant counts: the second one does not ask again for its password or
  its authenticator code. Each assistant keeps its own password, which still works on its own.
- **One sign-in for all of them (1.100.0):** signing in to one assistant with its password also
  signs in to all its linked ones, in the background. Open another one afterwards (from the list,
  its address or its installed app): it is already open. Signing out still signs out of that one
  only. This works between assistants under one address (`…/alex-work/`, `…/alex-private/`) and
  between subdomains of one domain; between two different domains, the browser refuses it, and the
  list in the app still opens the other one signed in.
- **Signed out of one, still signed in to another:** its sign-in page shows *Signed in to another of
  your assistants? Come in through it*, with a button for each linked assistant. The button opens
  that one, which sends you back signed in. The page knows them once this device has been signed in
  to that assistant before.
- **The server's root (`https://<domain>/`)** lists the assistants this device has opened, the last
  one first. The list is kept by the browser, not by the server: a new device shows only *Open the
  address you were given.* With one address per assistant (`alex-work.example.com`), the root cannot
  see them and keeps that sentence.
- **After an access link or a password reset (1.249.1):** that assistant no longer opens the others by itself. The first time, the
  other one asks for its own sign-in, then whether to let it in again. Accept only if you are the one who renewed the access.
- Removing a link changes the keys of the assistants concerned: tickets made before no longer work.

## Rules and AI packs (1.257.0)
- **Settings → Rules** hold for everyone on the server. **Rules**, on a person's page, hold for them; on a client's page, for that firm. They add
  up: one never loosens another. Without any, each person sets everything themselves.
- **Only these connectors**: nobody can add a connector or change where one leads. To let people add one themselves, write its site after its name:
  `crm@mcp.example.com`. **Always ask before acting** also suspends what was allowed before it: routines, trusted connectors, approved scripts.
- **Settings → AI packs**: a provider, its key, its models and how the voice is transcribed. Give a pack on a person's page, or name it in a
  client's file (`ai_pack`). The person then has nothing to set up and cannot use another AI. The key stays on the server.
- On a client's page you can also paste the AI the client brings, and its French law account (PISTE).
- *AI chosen by the organisation* waits until an AI is given: the page says so.
- A change restarts the assistants concerned for a few seconds.

## Good to know
- Each assistant is limited (1 GB and 1.5 processors by default); Ollama takes up to 1.5 GB and half the processors; turned off in **Services**, it is stopped.
- Local transcription (large model) needs 2 GB for the person.
- The administrator can technically access the data volumes.
