# Your machines: state, updates and backups

The assistant can tell you how your servers, containers and VMs are doing: which ones need attention,
which security updates are waiting, which services failed, which machine must reboot, and when its last
backup ran. Ask « état du parc », « quelles machines ont un problème ? » or « où en est pve3-caddy ? ».

It **only reads**. It changes nothing on your machines: updates and restarts stay with you.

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

## What it does not do yet
- Act on a machine (update, restart, create): that comes later, always with a dry run shown first and
  your approval.
- List the CVE numbers themselves: for now, `talixio-cli cve <machines>` on the admin machine does it.
