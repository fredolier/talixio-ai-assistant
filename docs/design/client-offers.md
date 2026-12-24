# An assistant for a client's offer (1.246.0)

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
- first passwords and the setup code stay on the machine, in files of root's; the answer never holds them.

A look (`theme`: name, colour, logo as a data address) goes to the container as `TALIXIO_THEME`, `_COLOR` and `_LOGO`; its form is
checked here, what shows it comes in 1.247.0.

One server can carry several clients (`clients`), each from their own file. Domain, services and the Europe lock are the server's.

## Several people in a firm
One container per person, as everywhere: memory, mail and approvals are one person's. The admin page is apart and shows no
content, so no person's container is an administrator's.

## Limits
- Tested against a fake Docker, not yet on a real machine.
- The admin page has one account that can do everything: do not give it to a client.
