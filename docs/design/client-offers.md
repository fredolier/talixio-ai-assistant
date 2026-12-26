# An assistant for a client's offer (1.246.0, 1.248.0)

A new contract is one file: talixio-debian keeps it, creates the machine and the backup, and hands this repository's part
over as JSON. Two things are here: features an offer leaves out, and a server made from a file.

## Features left out
`TALIXIO_FEATURES_WITHHELD`, a list of `Trade::FEATURES` ids, is written by the server in the container's environment. It is
read from the real environment only: saved among the app's settings, it does nothing.

| Out of sight (`trades.md`) | Left out |
|---|---|
| The person's choice | The offer's: the person cannot change it |
| Tools not offered in a conversation | Tools not registered, routines and jobs included |
| API and page still work | Any change refused (403); reading what is there stays possible |
| Settings editable | Settings locked |

Doors that open without a session (a coding agent's hook, the team's reading of the library, another assistant) are closed whatever the
method (`Trade::refused`). `automations` cannot be left out. An unknown name is refused, never ignored.

## A server from a file
`talixio-assistant apply <file|-> [--check]` (package) installs or updates the stack when the version or an option changed, then
gives the document to `fleetctl.php deploy` (`FleetDeployment`, where its form is described). Rules:
- unknown keys stop it, so a key or password written there is refused rather than stored;
- an assistant belongs to the client whose file made it: a file cannot take over another's, nor one made by hand;
- nobody is removed: who left the file is named, the removal stays a person's act on the admin page;
- a name or an email it does not give stays as it is, and only this client's assistants (and those linked to them) are made again;
- first passwords and the setup code stay on the machine, in files of root's; the answer never holds them.

A look (`theme`: name, colour, logo as a data address, organisation) goes to the container as `TALIXIO_THEME`, `_COLOR`, `_LOGO`
and `_ORG`; its form is checked here. Without `theme.organisation`, `_ORG` is the client's `name`.

One server can carry several clients (`clients`), each from their own file. Services and the Europe lock are the server's.

### One address per client (1.254.0)
On a machine of its own, a client's address is the server's `domain`. On a shared one, `clients.<slug>.domain` gives it its own, always a
full host name: a name under the seller's domain or the firm's. Which names are reserved, and the domain they are under, are
talixio-debian's settings: nothing here knows them.
- `Fleet::caddyfile` writes one site per such host: its people, its Collabora, a first page with its name. Not the admin page, nor
  anyone else's assistant; and at the server's own address its people are no longer there. Its people are under a path (`/<id>/`)
  whatever the server's mode.
- Collabora only opens files from the server's own name, so `/<id>/wopi/` alone stays open there: its token is what opens a file.
- Two clients cannot have the same host, nor the server's; under a server in subdomain mode, a name that could be a person's is refused.
  `Fleet::oneHostEach` holds it for the file and for the admin page's settings alike: two sites of one name would stop Caddy for everyone.
- Behind another proxy, that proxy has to send the host here and hold its certificate; alone, Caddy asks for the certificate itself.
- Sub-domains of one domain are *the same site* for a browser: `SameSite` does not separate them. What does: no cookie has a
  `Domain`, the application's API wants its own header, and the plain pages refuse a form from a neighbouring host (`Auth::fromOtherSite`).
  Nothing that a stranger writes should run under a name beside the clients'.

### The first access (1.254.0)
`clients.<slug>.welcome` (`fr` or `en`, the language of the email): the agent sends each person the file makes their access link, one every
ten seconds, once their assistant answers and the server has a mail account; one that did not leave is tried again ten minutes later.
It is dropped once another link or a password was given, or after a week: a mail account set up late writes to nobody already at work.
Without it, first passwords stay in root's files, to be given by hand.

In a firm the assistant is not called after the person (`TALIXIO_PERSON_NAME` says who the account is): it keeps a name of its own.

## Several people in a firm
One container per person, as everywhere: memory, mail and approvals are one person's. The admin page is apart and shows no
content, so no person's container is an administrator's.

### The common library (1.259.0)
`clients.<slug>.library: true` gives the firm a library its people share (`common-library.md`): one more container, made before the people,
which takes no seat. It needs a manager among the people. Taken out of the file, it is named and stays, as people do.

### Rules and AI (1.257.0)
An offer or a person of the file takes `rules` and `ai_pack`; a pack is named, never described: its key would be in the file. An unknown pack or rule
stops the deployment before anything changes. What the firm decided on its page stays when its file is applied again. See `house-rules.md`.

### The manager's page (1.248.0)
`clients.<slug>.seats` and `people.<id>.manager: true` give one person a page, in the account menu, to look after the others: add
someone, suspend or reopen an access, send a new access link. It is called after the firm, else by the profession's word.

- The assistant writes the request in its own volume (`Colleagues`, `colleagues/requests.json`) once a code confirmed
  it: the authenticator app's, or one by email after the password (`signin-mail.md`). It has no way to the agent, Docker or the admin page. No tool of the model reaches it.
- The agent passes every ten seconds (`fleetctl.php colleagues`, `FleetColleagues`), reads at most 64 KB and decides from
  `fleet.json` alone: same client, not a manager, seats, a closed list of seven requests (three hold for the whole firm: rules, AI, law account). Each request is done once.
- A person added gets the client's offer. The next deployment names them (`added`) so the file can take them; until then they
  follow the offer. The file stays the reference: a lower number of seats suspends nobody.
- A suspended person's container is stopped and stays so through updates; their address says so. They free a seat; a client keeps
  three accounts per seat at most, since only the admin page removes data.
- The access link (`Welcome`) is emailed by the server to the address on file, lives three days and works once; the assistant
  keeps its hash. The manager is told that it left, never the link. The old password works until then, two-step sign-in stays on,
  and the person is notified.

What remains possible: a manager who adds someone with an address they read themselves can enter that assistant, then and with a
later link. The address on file shows on the page and is changed by the admin page or the file only, never by the manager.

The server needs a mail account (`talixio-assistant mail`, `fleetctl.php mail`): without one the page only suspends and reopens.

## The published package (1.276.0)
At each new `VERSION` on the main branch, `.github/workflows/package.yml` makes the release `v<version>` with
`talixio-assistant_<version>_all.deb` and `SHA256SUMS`. talixio-debian notes the address and the sha256 of one version, checks the
file and puts it in its private apt repository. It carries the application and, of the
documents, the FAQ only: no working note. The name keeps its shape, and a published version is never replaced: a mistake is corrected
by the next version. By hand: Actions, *package*, *Run workflow*, on the main branch.

## Links and data left behind (1.249.1)
- **An access link never opens more than one assistant.** After a link or a reset, the assistant's tickets carry a mark
  (`Links::renewed`): a linked one refuses them until the person, signed in there with its own password, says yes. Otherwise a manager
  who adds someone with an address they read themselves would enter whatever is linked to that assistant later.
- **Data stays its owner's** (`FleetKept`): someone removed without erasing leaves a volume named after their identifier. Only the same
  address of the same client finds it again; for anyone else the administrator has to say so.

## Signing in (1.249.0)
`signin` in the offer or on a person: a code by email, how long a sign-in lasts, how long a browser stays known
(`docs/design/signin-mail.md`). It needs the server's mail account and an address per person; `warnings` in the answer names who
is without.

## Limits
- Rehearsed on 2026-12-24 with a real Docker, the package, a local mail server and a local HTTPS proxy: two firms on one server, sign-in and
  access links, suspension, Word editing, an update, the whole machine lost and put back, a removal. Not yet with a Debian base image
  (an Ubuntu one stood in for it, without FrankenPHP, local transcription, Signal nor LibreOffice), a public certificate or a real mail service.
- An idle assistant used 50 to 90 MB of memory there, the common part 150 MB, Collabora 500 MB; the image takes 1 to 2 GB of disk. A person at work, a
  local transcription or a browser takes more: the limit per person is what to count on.
- The admin page has one account that can do everything: do not give it to a client.
