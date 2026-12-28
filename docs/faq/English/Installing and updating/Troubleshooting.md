# Troubleshooting

## First step
Settings → *Run checks* (or `sudo talixio doctor`, under Docker
`docker exec talixio-<you> talixio doctor`): each line in red tells you what is wrong.

## You have an error in front of you
Paste the message or the log in the conversation, or attach a screenshot with « what should I do? ». The assistant says what failed, one next step, and
offers to have the project fixed when it is about code. It works for the log of a GitLab job too. (1.305.0)

## The assistant is slow
Settings → *Speed*, beside *Run checks*: how long a memory search, a page or the first word of an answer takes on this
server, with the figures of the version before and a verdict (fast, slow, too slow). The assistant measures itself about
15 minutes after each update, and calls no paid model. *Measure now* does it again; *Copy the figures* gives a text to send.
- *One write to the disk* is slow: the disk is the limit (an old hard disk, or a copy or a backup running).
- *First word of an answer* alone is slow: it is the AI model, not the server. Claude Code takes a few seconds to start.
- *Understanding a sentence said to Talia* is slow: it is the transcription, before any answer. (1.321.0)
- *Longest wait behind other work* is long: a scheduled task or a report went before your question. (1.321.0)
- « The database is still being prepared »: an update adds indexes in the background; measure again a few minutes later.

## "Crash dumps in the data folder"
A program crashed and left a `core.<number>` file (tens of MB each) in the data folder. The line says which program
(php, soffice.bin for LibreOffice, whisper-cli…), how many, the latest date and what ended it (for example "SIGSEGV,
memory fault"): if it keeps happening, report it with that line. Since 1.35.50 the headless browser (chromium) writes
no dumps any more and gets time to close, which was when it crashed; older chromium dumps can simply be deleted. *Delete the crash dumps* next to it (or `talixio cleanup`, under Docker
`docker exec talixio-<you> talixio cleanup`) frees the room. They are not copied by `talixio-hostbackup.sh`.

## "No AI model is set up yet"
The assistant has no API key and no Claude sign-in. A box in the chat offers
*Sign in with Claude* or *Use an API key*. After a move to Docker, the import of the settings
may have failed: see *Administration / Switching to multi-user*.

## My documents no longer show up or no longer open after a move
Since 0.16, file paths are updated automatically at startup when the data folder
has changed (simple install → Docker, transfer). If a document still cannot be found, check
that it is in the volume (`docker exec talixio-<you> ls /data/files`).

## "Worker offline"
Routines, Telegram and background tasks are stopped. Simple install:
`systemctl status talixio-worker` and `journalctl -u talixio-worker -n 50`. Docker: `docker logs talixio-<you>`.

## The app no longer responds or stays on an old version
Reload, or close and reopen the app. If nothing helps: in the browser, site settings → clear data.

## I can no longer sign in
- Forgotten password: `sudo talixio password` (Docker: admin page → the person → *Lost phone or password*).
- Lost phone (two-step sign-in): `sudo talixio totp off` (Docker: *Turn off two-step sign-in (lost phone)*).
  Since 1.249.0 every device is signed out and the passkeys stop working. If the phone was unlocked, change the password too.
- The code by email does not arrive: look in the junk mail, then ask for another one. Mailbox lost: `sudo talixio signin-email off`
  (Docker: admin page → the person → *Sign-in*, or correct the address with *Name and email*).
- After 5 failed attempts in 15 minutes, the address is blocked for a while.

## The app on my phone asks for the password every time, or « Sign in » does nothing
Before 1.99.2, the sign-in's cookie was not sent when the app was opened from the home screen, on some phones and
browsers; since 1.99.2 it is. Update, open the app and sign in once. If the sign-in says « this window does not keep
the sign-in », open the same address in the phone's browser, sign in there, then install the app again from the
browser's menu (⋮ → *Install app*), after removing the old one.

## Documents stay on "reading…"
Reading happens in the background, in the worker: check that it is running. For an "unreadable" file:
open it and choose *Read again*.

## Local transcription fails
- "not enough memory": under Docker, give the person 2 GB (admin page → the person → *Technical* → *Memory and processors*),
  or choose the `small` model.
- "model file not found": run `sudo ./install.sh --with-whisper` again (under Docker: admin page → Services → Transcription).

## An email or Signal channel does not answer
**Settings → Channels**: the last error of each channel is shown there. Check that the sender is on the allowed list.
