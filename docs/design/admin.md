# The server's admin page (1.253.0)

One person looks after a server for several people. They want to know who needs them, give an access, take it back, and keep the
machine up to date. They are not at ease with containers, and have no reason to be.

## The rules
- **One line per person, not per container.** Assistants linked by one sign-in are one person's (`people()`, `040-people.js`). The link
  stays the only thing that opens sessions: the grouping is a display and gives no right.
- **One main button by state**: *Reopen the access* when suspended, *Restart it* when it does not answer, else *Send a new access*.
- **Suspend before remove.** Suspending deletes nothing. *Remove* shows once the access is suspended or the assistant is down, asks
  for the identifier, and keeps the data unless told otherwise. Nothing is ever removed by itself.
- **The contract is read only.** For a client made from a file, the profession, the features and the AI allowance come from the file.
- **The page manages the container, never the content.** Nothing here shows a name of file, a message or a use: only whether the
  assistant answers and when it last worked.
- **The administrator never needs to know a password.** The access link goes to the person alone (`FleetColleagues::access`). Without
  a mail account, a first password is shown once.
- **What only concerns the machine is folded**, under *Technical*.

## What applies when
The container's label `talixio.spec` says what it was made from. When it differs from what is set, the row carries `waiting`
(`Fleet::list`). The page then says that the change applies tonight. `FleetNight` makes these assistants again between 2 and 5, once a
night, never during a mission, and leaves alone one that is stopped. *Apply now* does it at once.

## Where it is
| What | Where |
|---|---|
| The page, by subject | `web/admin/app/*.js`, sent as one `admin.js` (`AppScript::ADMIN`), as the assistant's own |
| Its look | `web/public/app.css` (tokens, buttons, cards, menu), then `web/admin/admin.css` for what is its own (`.adm-…`) |
| Its routes | `src/Fleet/AdminWeb.php`: session, allowed addresses, log; then the agent (`deploy/docker/agent.php`) |
| What can be asked for one assistant | `Fleet::ACTIONS`, a closed list read by both |
| Tests | `tests/more/fleet.php` (routes, refusals, the night), `tests/browser/admin1253.mjs` (every page, computer and phone, in French) |

`ADMIN_SHOTS=<folder> SUITES=admin1253 node tests/browser/run.mjs` also writes a picture of every page.

## My account (1.256.0)
The person's side, in the assistant (`web/app/225-account.js`): their linked assistants, ways in, devices, AI left, language and theme.
It adds no route and keeps nothing: it reads what Settings → Security and Usage read, and each line leads to the card where the thing is
changed, so that each has one place. The devices are drawn by one function in both (`[data-devices]`). The line on what the server's
administrator sees shows only where there is one (`TALIXIO_INSTANCE`).

## Rules and AI packs (1.257.0)
*What is decided for them* on a person's page, *Decided by the client* on a client's, *Decided for everyone* and *AI packs* in Settings: the same
dialogs (`web/admin/app/070-rules.js`), sent to three addresses. What they mean, and where each is applied: `house-rules.md`.

## Left
- The « manager » switch, and the places of a client, from the page: today, the client's file only.
- On *My account*: changing one's name or address, asking for more AI. The address opens the account, so its change needs a proof from
  a known device and a word to the old one; asking for more waits for who shares out the allowance.
- Who keeps the files of someone who leaves a firm, and who shares out its AI allowance: to be decided first.
- A trial on a real server: the tests answer in Docker's place.
