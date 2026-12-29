# The regular review of the interface

Asked for on 2026-12-28: every page simple and well made, one after the other, by small steps that never stop. Every two days one
subject is reviewed, in this order, then from the start again. A page the person complained about goes first.

| Subject | Pages | Last review |
|---|---|---|
| Agents | `#agents`, `#agents/team`, `#rules`, `#agents/roles` | 1.325.0 |
| Projects and automations | `#projects`, its table, a mission, `#tasks`, `#jobs` | |
| What waits | `#home`, `#inbox`, `#notifications` | |
| Settings | `#settings` and each of its sections, `#account` | |
| Conversation | `#chat`, the menus, New, Search | |
| Files | `#library`, a file open, `#commons` | |
| Tasks, mail, people | `#board`, `#mail`, `#people`, `#apps` | |
| Talia and the rest | `#talia`, `#memory`, `#privacy`, `#activity` | |
| Administration | the admin page of the server | |

## How one goes
1. **Look, do not read the code first.** `node tests/browser/shots.mjs <folder> <pages>` draws each page in French on a computer and a
   phone, with an agent team played. Look at every picture.
2. **Answer five questions for each page.** What does the person come for? Do they see it at once, without scrolling? Is it under the
   word they would look for, in the menu they would open? What on this page is not for them, or said twice? Does it say what to do when it is empty or broken?
3. **Ask for the three commonest gestures** of the page and count the touches, from the page the app opens on. More than two is a fault.
4. **Correct the worst faults**, three at most, in one version: move, remove, fold or rename before adding. No new setting. What would change
   what the person decides is asked for with a picture; the rest is done.
5. **Prove it**: the same pictures after, the tests, the French, the FAQ in both languages. Fill in the table above, and write what is left under it.

A review that finds nothing worth changing says so and changes nothing.

## Left to do
- Agents, sessions: *Objectives* here and in Projects are two things under one name; *New session* and *New developments* open the same form for who has a team.
- Agents: *Autonomy* (in Options) repeats part of *Rights*: its own settings (priorities, sources, what it learns) should move there.
- « My agent team » in English still says « team » where people say « fleet ».
- To handle: a team that is proposed waits on the team's page, not in the list.
