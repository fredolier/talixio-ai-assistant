# Where my data goes

The **Privacy** page shows:
- the overall level: **Local** (nothing leaves), **Business** (only services under business terms,
  with no training on your data) or **Personal**;
- each service in use, with what it receives, what it may do with it, and a button to fix it when possible;
- security: HTTPS, two-step sign-in, backups;
- the **journal** of every request to the outside (service, purpose, size, space; never the content),
  exportable as CSV, kept for 180 days. Since 1.68.3 it also has the ways out that are not web requests: each
  connection to your mail servers (sending and reading), each message sent through Signal (and its polling, once every
  10 minutes), each start of Claude Code (an answer or a code session, at Anthropic), each command run in the sandbox
  when it has internet, each start of a local connector, and, for the web browser, one line per site a page loads from
  (not one per request). For the browser, a page load is a real navigation: a page opened, a link followed, a form sent
  (a redirect to another site adds that site); a click or typing that loads no new page adds no line. Nothing on this
  server itself (a mail relay on this machine, Ollama) is listed. Moving an assistant to another server
  (`talixio transfer-pull`) adds a line *Transfer from* the old server to the new server's journal, whatever its address;
- what the assistant did in the conversation (its tools and their results, in *Activity*) is kept 90 days
  (Settings → Budget, *Keep the log of the assistant's actions*). Beside it, under *Advanced settings*, one duration per
  kind of record, each in days (0 = keep everything):
  - *Keep messages between agents*: messages between your agents and those sent to other assistants, once delivered
    (30 days);
  - *Keep questions from other assistants*: the questions they asked yours, once answered or failed (90 days);
  - *Keep what other assistants sent*: messages and answers received from them (180 days);
  - *Keep observations and decision journals*: what the assistant noticed, its decision journal and the runs of the
    roles in Pilotage (365 days);
  - *Keep each cost line*: after this, costs are added up per day, model and kind; the totals stay (90 days);
- *Keep sorted emails* (Settings → *Your mailbox*): what the email sorting keeps of each email, see *Your emails*
  below (90 days);
- a pre-filled **Record of processing (GDPR)**, to download and complete.

To reach the Business level, you usually need:
- a Gemini key on a paid plan (or local transcription);
- notifications without content if you use Telegram;
- a password on share links.

To keep everything inside Europe: see *Staying in Europe*.

On a shared server (Docker), each person has their own data; the server administrator
can technically access it.

## Your emails
Talixio does not copy your mailbox: your emails stay on your mail server (Gmail, OVH, Outlook…).
- **The sorting** (*Sort new emails*) reads the new emails every 15 minutes and keeps, for each, a card: sender,
  subject, date, the first 600 characters of the text, its label, a one-line summary and a due date. These cards are
  what the Mail page, a contact's page and the morning briefing show. They are removed after *Keep sorted emails*
  (90 days by default; 0 = keep them). What the sorting learned from your corrections stays (as numbers, not text).
- **Reading an email** in full (when the assistant needs it) fetches it from the mail server for that answer; it is
  not stored apart.
- **What leaves:** what is sent to the model (emails to sort, an email read) is masked (*Masked personal data*); so is
  what goes to a search-by-meaning service outside this server. Emails you send go through your mail server; the copy
  is in your own *Sent* folder.

## Saved secrets are encrypted
Your API keys, passwords (email, calendar), sign-in tokens (Google, Microsoft, Spotify, connectors), the two-step
sign-in secret and the secrets of AI accounts and paired assistants are kept **encrypted** in the data folder.
The key is not in that folder: on a simple install it is `/etc/talixio/secret.key` (made by the installer); on a
shared server (Docker) each assistant gets its own, given by the server. A copy of the data folder alone (a backup,
a disk) does not give your secrets.
- **Back up the key apart from the data** (a password manager, a USB key). Without it, a backup restored on
  another server comes back without its secrets: you enter them again (the rest is all there).
- *Settings → Run checks* says whether secrets are encrypted, and how many cannot be opened with this key.
- If the key is missing or wrong, nothing is erased: put the right key back and everything opens again.
- Not encrypted: what other parts keep themselves (Claude Code's own sign-in, the multi-user admin page's own
  files), and the password, kept only as a hash anyway.
