# People invited to folders (1.240.0)

One assistant belongs to one person. A small firm also needs to give a colleague or a client a folder, with a name, an end
and a trace. `Guests` (accounts, rights, journal) and `GuestPages` (`/guest`) do that, off by default (`TALIXIO_GUESTS`).

## The model
- **Who invites:** the owner, from the app. No tool of the assistant does it.
- **What is opened:** a folder and what is below it, to *read* or to *read and add*. Nobody invited replaces, renames or
  deletes.
- **Until when:** 30, 90, 365 days or no end. Pausing, ending and removing act at the next request.
- **Levels:** Secret never. Confidential with a sign-in code (TOTP) and an end date; checked again at every request.
- **Signing in:** a one-time link (7 days, kept hashed), a password (12 characters), then a session of 12 idle hours and 7
  days at most, in a cookie sent to `/guest` only. The owner's session, API and scripts are not theirs.
- **The assistant:** never reachable from there. A document added has the origin `guest`, kept through a rename, a copy or
  a correction: it is read as written by others. What the assistant writes to an opened folder asks first
  (`Tools::readByGuests`); what it files by itself (long results, reports, recordings, notes, attachments) goes elsewhere.
- **Journal:** one year, by person, CSV.

## Why not something else
- *One assistant shared by the firm:* memory, mail and approvals are one person's; mixing them is the deep change to avoid.
- *Share links only:* no name, no way to add a document, no list of who has what.

## Limits, known
- An Office file added by a guest is not converted by LibreOffice for the guests (simple preview, or download).
- One zip or conversion at a time each; 200 files and 2 GB added a day; 1 GB per zip.
- A document added is indexed as any other: images and recordings use the owner's models and budget.
- Accounts are in the database: an older backup brings them back as they were.
- Next: `docs/ROADMAP.md`, *People invited*.
