# Your machines: state, updates and backups

The assistant can tell you how your servers, containers and VMs are doing: which ones need attention,
which security updates are waiting, which services failed, which machine must reboot, and when its last
backup ran. Ask « état du parc », « quelles machines ont un problème ? » or « où en est pve3-caddy ? ».

Reading changes nothing on your machines. To update or restart them, the assistant first shows you what
would change, and acts only once you approve (see « Updating and restarting » below).

## « État du parc » at a glance
« état du parc » or « comment vont mes machines ? », written or said to Talia, is answered without the model:
one sentence (how many machines, which need attention), then two cards: a table of the machines, the ones
needing attention first, and the number of known vulnerabilities. On a chat app (Telegram, Signal…) below
the Internal level you get the counts only, no machine named.

## An audit of your machines
Say or write **« lance un audit de mon infra »**, « audite mes serveurs », « optimise mon infra » or « passe en revue mes
machines », with what you want looked at after it if you like (« … based on its current use »). Answered without the model:
- **The first sentence, said aloud**: how many machines, how many need attention, the pending security updates, the failed
  services, the reboots waiting, the backups to check and the high CVEs, as the collector's console reports them.
- **Shown, not read**: a table with, per machine that needs something, what the console reports and what to do. A machine
  with nothing to fix is left out. Below the Internal level on a chat app, the counts only.
- **An audit in depth**, when My agent team is connected: its `infra/watcher` role reads every machine (read only), from
  their current use (load, memory, disks where the collector reports them) and the console's reports, and proposes actions.
  You get one notification at its end, the actions numbered: « prépare l'action 1 » simulates one, carrying it out is asked
  to you, always. One audit at a time.
Nothing is changed on a machine. An audit asked together with an action (« audite et redémarre… ») goes to the model, which asks
first.

## Said aloud: critical CVEs, updating a group
Also answered without the model, written or said:
- « quelles CVE critiques ? »: the high ones (the Debian tracker's top urgency) per machine, over every fleet,
  then a table card.
- « mets à jour le groupe web », « mets à jour la machine pve3-caddy », « applique les correctifs de sécurité
  sur le groupe web », optionally followed by « du parc <name> »: Talia simulates the update first and says how
  many changes it would make (with a card per machine). Nothing changes yet: it waits for your « oui ». A
  « oui » said aloud is held ten seconds (« stop » cancels it), then carried out exactly as simulated. The
  request keeps who said yes, when, and from where (voice, app, chat app).
A group or a machine must be named: « mets à jour le site » is not taken for a machine update.

## Where the state comes from
Your machines report to their **talixio-monit** collector (talixio-debian): every five minutes their
load, memory and disk, and once a day their full state (packages, pending updates with the security
ones flagged, failed services, reboot needed, last backup). A machine needs `talixio-core` and
`talixio-monit` with push turned on (`monit.push.enabled: true`). Until a machine sends its daily state,
the assistant only knows its health and when it last reported.

A pending security update is the fix for known vulnerabilities (CVEs) in that package: installing it
closes them.

## Setting it up
1. On the collector, make a token that can only read:
   `talixio-monit-admin token:create talia reader`.
2. In the assistant, **Settings → Connected accounts → Infrastructure**: the collector's address
   (for example `https://monit.example.com`) and that token.

The address must be reachable from the assistant's server. With the « Europe only » lock, allow the
collector's host on the Privacy page if it is not recognised.

## Known vulnerabilities (CVEs)
Ask « quelles failles sur mes machines ? » or « les CVE de pve3-caddy »: the collector compares each
machine's packages with the Debian security tracker (refreshed every day by
`talixio-monit-admin cve:refresh`) and the assistant gives, per machine, each CVE with the version that
fixes it, or « no fix yet ».

## Alerts
The collector can warn you as soon as a machine changes health (OK → warning, warning → critical, back
to OK): a notification on your usual channels, critical ones as security alerts.
1. In the assistant, **Alert secret** (same page): at least 16 random characters.
2. On the collector, in `/etc/talixio-monit/config.yaml`:
   `alerts: { webhook_url: https://<your assistant>/api/infra/alert, secret: "<the same secret>" }`.

Each alert is signed; an unsigned, forged, old or repeated one is refused.

## Updating and restarting
Ask « installe les correctifs de sécurité sur pve3 », « mets à jour pve3-caddy » or « redémarre caddy sur
pve3-caddy ». It goes in two steps:
1. **The plan**: the action is simulated on each machine (nothing changes) and the assistant shows you,
   machine by machine, the packages and versions that would be installed, or the service that would
   restart. Actions: security fixes only, all pending updates (never a new package), restart a service,
   reboot.
2. **Your approval**: the assistant asks, with that plan in the request. Once you say yes, exactly that
   plan is carried out, once. A machine whose updates changed since the plan is left alone (ask for a new
   plan), and a plan expires after an hour. This approval is always asked, even if you allowed other
   actions to run without asking.

Updating a **backup server** locks the backups it keeps. To open them again, talixio-cli (1.60.0 or later) reads the
backup password on each machine and gives it to the server. The plan and the request for your approval name these
machines, and say which backups stay locked and why.

Setting it up, on the machine that runs talixio-cli:
1. Make a token with the **operator** role in talixio-cli's tokens file (limit it to some machines with
   `hosts:` if you want).
2. In the assistant, same page: **Actions address** (the talixio-cli API) and **Actions token**.

talixio-cli only accepts actions on its own machine (127.0.0.1): run the assistant there, or reach it
through an SSH tunnel. Every plan and every action is written to talixio-cli's journal
(`/var/lib/talixio-cli/actions.jsonl`) and to its audit log.

## Adding a machine to the backups
Say or write **« add web1 to the backups »** (« ajoute web1 à la sauvegarde »). The name does not have to be exact: a name
badly heard is matched with your machines, and the one found is always said back.
1. **What would be saved, said aloud**: the size, the hour, the databases copied whole and, above all, **what is not
   copied whole** (a PostgreSQL database, for instance). Nothing has changed yet.
2. **« oui »**: the backup agent is installed on the machine, which gets an encrypted place of its own on the backup
   server, and its first copy starts.
3. **The proof**: a notification says how that first copy ended: succeeded, incomplete, or failed and why. Without an
   answer after a day, it says that too.

It only adds: a machine already saved is left alone, and nothing is ever deleted or restored this way. When the machine
does not answer, or does not reach the backup server, the assistant says so and changes nothing.

Setting it up, once, by whoever runs the machines: the right to add a machine stays **on the backup server**, which adds at
most a few a day; neither the assistant nor the console holds it. See `docs/backup-protect.md` in talixio-debian
(talixio-cli 1.49 or later).

## Why a backup failed
Ask Talia, or write: **« why did web1's backup fail? »**, « how are my backups? ». The answer starts with the cause: a backup
disk that is not mounted, no room left, a server that was not reached, a busy machine. Then it says which machines are
concerned and what to do. Ask it of a Proxmox host: it answers for the machines it copies.

**You do not have to ask.** The assistant looks every half hour and tells you, once, when a copy failed, when a backup disk
is not mounted, when a copy is too old or when room is about to run out. It says it again after three days if nothing
changed, and tells you when all is back to normal. It explains; it does not repair.

It takes talixio-monit 1.20 or newer on the collector and on the Proxmox hosts. The backups of the Talixio Backup server
are read too when the address for actions is set.

## The infrastructure pilot (My agent team)
With **Infrastructure pilot** on (Settings → Connected accounts → Infrastructure), a machine that turns critical also
becomes a mission for your agent team: its `infra/watcher` role (pack `infra` on the master, read only) reads the
machine's state and CVEs, finds the likely cause and proposes actions. When it is done you get one notification: what it
found, read aloud, and the actions numbered (« 1. restart db1 postgresql.service; 2. security-upgrade db1 »). Say
**« prépare l'action 1 »**: the assistant simulates it with talixio-cli, changing nothing, and shows what it would do;
carrying it out is asked to you, always. The team never holds talixio-cli's token, and a machine gets at most one
mission every 6 hours. Needs the alert secret, the actions address and My agent team.

## Several fleets (yours, a client's)
Each fleet has its own talixio-debian installation: its own collector, talixio-cli, tokens and alert
secret, so one fleet's access never opens another. In the assistant, Settings → Connected accounts →
Infrastructure:
- **Name of this fleet**: the name of the fleet set up above (the same as `alerts.fleet` on its collector).
- **Other fleets**: the others, as JSON, one entry per fleet with its collector address and read token,
  and optionally its alert secret, talixio-cli address and actions token.

Then « état du parc » shows every fleet, with a fleet column; asking about one machine finds it in
whichever fleet has it; you can ask about one fleet by name. An update or a restart always names its
fleet (Talia asks which when several can act), and the approval says which fleet it is. An alert is
filed under the fleet whose secret signed it.

## What it does not do yet
Create a machine, or give a client's fleet its own approval rules (someone else than you approving):
that comes later.
