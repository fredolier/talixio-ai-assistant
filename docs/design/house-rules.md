# What an organisation decides for its people (1.257.0)

An assistant is one person's. When an organisation gives it, some choices are the organisation's: its AI, what may leave, who may be
invited. This page says who owns each setting, what the rules do, and where each is applied. Without a rule nothing changes: whoever has their
own assistant owns every setting.

## Whose each setting is
`SettingsScope` gives every setting of `Settings::schema()` one owner; a test fails when a new one has none.

| Owner | What | Examples |
|---|---|---|
| The person | what is about them | language, mailbox, calendar, notifications, sign-in, what the assistant is called, tasks |
| The organisation | what it decides once | profession, look, budget, how long things are kept, French law account, Dolibarr, guests |
| The AI | models, transcription, their keys | the organisation's too, with a rule of its own: an assistant is given with its AI, or without |
| The server | what only its installer knows | addresses of programs, shell, updates, OAuth applications |

## The rules
`HouseRules::RULES` is the only list. A rule reaches the container in `TALIXIO_RULES` (`settings;connectors=agenda,crm;sites=example.com`), read
from the real environment only: saved among the app's settings, it does nothing.

| Rule | Applied by |
|---|---|
| `settings` | `Settings::locked()`: the organisation's and the server's settings cannot be written, and what was saved before is not read |
| `ai` | the AI's settings locked; `Accounts`, `Routing`, `ClaudeLogin`, the Europe form refuse |
| `connectors` | `Mcp::servers`, `ConnectorPackage`, `SiteApis`: the others are neither listed, called nor added. A name says nothing of what answers behind it, so with this rule no connector is added and no address, command or package changed; `crm@mcp.example.com` in the list lets each person add that one, at that https site only |
| `sharing` | `Shares`: none made, those sent stop opening |
| `guests` | `TALIXIO_GUESTS=0` |
| `approvals` | nothing allowed in advance; « always » counts for once (`Approvals`), what was granted to a routine, `"trust": "all"`, a « only reads » mark on a tool that looks like it acts and an approved script no longer count, the shell asks |
| `neutral` | `TALIXIO_NOTIFY_NEUTRAL=1` |
| `masking` | `Pii`: on, whatever is saved, and no value sent in clear by choice. A person can still say that a word is not personal data: a mistake of the detection has to be put right |
| `sites` | added to the blocked sites (`Config`) |
| `simple` | the simple display (`Trade`): a comfort, the only one that is not a protection |

A refusal is a `HouseRefused`: 403, with a sentence. Rules are read again at each use and delete nothing: lifted, a link opens again and a
connector answers again. The screen follows (`web/app/485-settings-home.js`) but protects nothing.

## Who sets them
Three voices: the server (Settings on the admin page), the contract (an offer or a person of the client's file, or a person's page), the firm (its
manager, or its page on the admin side). `HouseRules::merged` adds them up and only makes a rule stricter: two lists of connectors
give what both allow, two lists of sites give all of them.

A file that stops naming `rules` or `ai_pack` leaves them in place, and `client:apply` says so: written empty, they are lifted.

The firm's own come through the manager's page: same request file, same confirmation code as for the people (`client-offers.md`). The
server decides again: a manager never loosens what is above them.

## The AI given
`FleetAi`: the contract's pack, else the AI the firm brought, else the server's European provider (a starting point, as before). With one of the
first two, `ai` goes with it. The reverse never holds: `ai` asked for without any AI given waits, and the admin page says so, since the person
would have none at all.
- A pack is data of the server (`settings.ai_packs`): name, provider, key, address, a model per use, how the voice is transcribed (as
  the assistant finds best, by the provider, on this server, not at all). No pack, name or price is in the code.
- The firm's key is tried with its provider by the manager's assistant, sealed with the key that assistant shares with the server only
  (`Secrets::seal`), and opened by the agent. It is never sent back to a browser, nor written in the log.
- The Europe lock wins over all: a pack or a firm's AI outside Europe is refused on such a server.

The French law account (PISTE) follows the same path: the firm's, else the server's.

## The settings' front page
`#settings` opens on one list in plain words (`SET_HOME`): each line leads to a page and a card that already existed, so nothing has two places.
A line is left out when its card is (profession, simple display, rule). A test checks that every page of the Assistant space has its line.
On a phone it replaces the two bars of the space; on a computer they stay beside it.

## Limits
- The administrator of the server can read the keys it holds.
- A rule holds the assistant, not the person: what they copy elsewhere by hand is theirs.
- `masking` finds names as the masking does: see `pseudonymisation.md`.
- Not tried with real keys of each provider, nor on a real server.
