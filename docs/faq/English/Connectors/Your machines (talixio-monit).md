# Your machines: state, updates and backups

The assistant can tell you how your servers, containers and VMs are doing: which ones need attention,
which security updates are waiting, which services failed, which machine must reboot, and when its last
backup ran. Ask « état du parc », « quelles machines ont un problème ? » or « où en est pve3-caddy ? ».

It **only reads**. It changes nothing on your machines: updates and restarts stay with you.

## « État du parc » at a glance
« état du parc » or « comment vont mes machines ? », written or said to Talia, is answered without the model:
one sentence (how many machines, which need attention), then two cards: a table of the machines, the ones
needing attention first, and the number of known vulnerabilities. On a chat app (Telegram, Signal…) below
the Internal level you get the counts only, no machine named.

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

## What it does not do yet
Act on a machine (update, restart, create): that comes later, always with a dry run shown first and
your approval.
