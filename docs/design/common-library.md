# The firm's common library (1.259.0)

What a client asked for: each person keeps their own documents, and all of them reach the firm's library from their own assistant.
Off unless the client's file says `clients.<slug>.library: true`; without it nothing changes, containers included.

## Where it starts from
« Share to the company knowledge base » (`asset_publish`, 0.28.93, `orchestration.md` §4) had the right gesture, with something else behind:
a *copy* of a text or an image, approved by whoever runs the **server**, offered to everyone on that server, that each person then
installs one by one. No Word or PDF, no folder, no right, no search before installing. On a server shared by several firms, the seller would
read the documents of one and offer them to the others.

With a common library, the same button and the same words of the user lead to it: *Put in the common library…*. The `asset_*` tools and
that route are then off. The store stays what it is for apps, connectors, roles, and for servers without a common library.

## One more container
Documents that belong to the firm cannot live in one person's assistant: it stops when they are suspended, its administrator is a colleague,
and its backup holds their private life. So the library is a container of its own, from the same image, in the client's name
(`lib-<slug>`, `library: true` in `fleet.json`):

- it has no session, no page, no assistant and no AI key. `Web::handle` answers `CommonsApi` and `/sw.js`, nothing else; its `Worker` only
  indexes, empties the trash, trims the journal and makes the nightly backup;
- it has no address outside. Caddy opens a door for it inside the server (`FleetCommons::PORT`, 8767): `/<id>/api/commons/*`, the rest 403;
- its volume is saved and moved like the others; it takes no place of the offer and shows apart on the admin page.

| Side | Classes |
|---|---|
| Library | `Commons` (what one may do), `CommonsRepository` (its tables), `CommonsApi` (its routes) |
| Person's assistant | `CommonsClient` (asks), `CommonsPages` (`/api/commons/…` to the browser), `CommonsTools` (the assistant), `web/app/272-…276-commons*.js` |
| Server | `FleetCommons` (made, keys, door, people), `FleetDeployment` (the file) |

## Who is asking
Each assistant has a key of its own: HMAC of its identifier *and the date it was made*, under a secret only the library has, itself derived from
the server's. An identifier given again to someone else opens nothing. A stolen key opens what that person may open, and nothing once they
are off the list.

The agent tells the library who the people are (`talixio commons-people`), at once when someone is suspended, let back in or removed, and
otherwise within ten seconds. It says it again when the library's container started again, and every ten minutes: a volume put back from a
backup holds the people of that day. Someone who is not in the list is refused at the next request. What they shared stays, signed with their name: it is the firm's.

## Who may do what
Decided in the library at each request, never in the browser nor in the person's assistant.

- Rights are on the folders at the **top** and hold for all that is inside: *everyone* sees nothing, reads or edits; some people are
  given more by name. One rule per folder, readable in one line: rights set at several depths are what people get wrong.
- The person who manages the firm's access (`manager`) creates, shares, renames and deletes those folders, sees them all, the trash and the
  journal. A folder one may not read answers as if it did not exist, in the lists, the search and the errors.
- A folder is Normal or Confidential. A Confidential document does not move to a folder that is not. Secret is one person's: never here.
- A folder brought back from the trash comes back closed.
- A new folder cannot take the name of one whose documents are still in the trash, renamed since or not: whoever reads the new one would read them.
- Saving a folder's rights drops those of people who are suspended or gone: reopened later, they do not find them again unseen.
- A name too long is refused, never cut: a cut name could be another document's.

## Two people on one document
A save names the content it started from (`rev`). If a colleague saved meanwhile it is refused, and the person chooses: keep both, or theirs.
A text open on the screen follows what the others save, and says who has it open and who writes. What is replaced is kept 30 days.
A save the network cut is tried again, the page left or not; one refused for good (a right taken back) hands the text back to its author.
A document sent never replaces one of the same name.

## The assistant
`common_search`, `common_list`, `common_read` look there with the person's own rights. What they read was written by others: it is data, and
what follows it asks as after an email (`Tools::untrustedSource`). A Confidential folder is read under the rules of a Confidential space.
`common_save` writes a new note, after the person's agreement each time; a Secret space shares nothing, a Confidential one only to a
Confidential folder. The level of what the work has read is kept with the request and checked again when the person agrees,
even much later. A copy taken in one's own library stays marked as written by others.

## Not built
Editing Word documents there with Collabora (they are downloaded, and sent back as a new version); the common library as a network drive;
a whole folder as a zip; notices when a document changes; the common library in the spaces' own search; firms on two servers.

## Tests
`tests/more/commons.php` (the library and three assistants, real servers), `tests/more/fleet.php` (what the agent makes),
`tests/browser/commons1259.mjs` (three people, one on a phone).
