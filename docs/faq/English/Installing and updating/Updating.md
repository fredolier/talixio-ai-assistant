# Updating Talixio

## Simple install
- **From the app**: Settings → *Updates* shows new versions (checked every 6 hours),
  with *Update now* (backup, `git pull`, reinstall, restart) and
  *Back to the previous version*. Automatic updates are turned on in Settings.
- **By hand**: in the repository folder, `git pull && sudo ./install.sh` (settings and data are kept;
  add the same `--with-…` options as the first time if you want to keep them up to date).
- Open apps show "A new version of Talixio is ready. – Reload".
- **Private GitHub repository** (1.217.0): on GitHub, create a token limited to the repository (*fine-grained token*,
  permission *Contents: Read*). On the server, as the account that owns the repository folder, run
  `git config credential.helper store` then `git fetch` once, and give your GitHub login with the token as password
  (kept in that account's `~/.git-credentials`). Then put the same token in Settings → *Backups and updates* →
  *GitHub token for the Talia app*: without it, the Talia app and its wake word stop updating (what is installed keeps
  working). To cut off access, revoke the token on GitHub.

## Server for several people (Docker)
- Admin page → **Updates**: the image is rebuilt from the repository, then each
  assistant is moved to it one after the other. If one does not start, it goes back to the previous version
  and the update stops. *Back to the previous version* undoes the last update.
- **Install updates automatically at night** (1.238.0), in the same tab, off until you tick it: what is merged into the branch
  in service is installed between 2 and 5 in the morning, in your time zone, never while an assistant has a mission
  running. An assistant that does not start goes back to the previous version, and that version is not tried again; a
  version you undo by hand is not installed again either. A download or a build that fails is tried again the next
  night. The assistant you choose tells you in the morning how it went.
- The tab shows whether a newer version exists on the branch, and what changes. At the end of the
  update, the admin page and its agent also move to the new version (since 0.19.6):
  reload the page a few seconds later.
- The image is built in two stages. The **dependencies** (system packages, Chromium, LibreOffice,
  whisper.cpp, signal-cli…) are a separate image, `talixio-base`, rebuilt only when
  `deploy/docker/base.Dockerfile` changes (several minutes). The **application** sits on top of it: an ordinary
  update only copies the code and takes a few seconds, plus the restart of the assistants.
- To rebuild the dependencies too (latest security updates for the packages, or a
  failed download): `sudo deploy/docker/install-stack.sh --rebuild-base`.
- Disk space: since 1.63.0, each update (and each `install-stack.sh`) removes the older dated images
  (`talixio:20260101-120000`) and the older `talixio-base` images, keeping `talixio:current`, `talixio:previous` and
  the dependencies in use. Since 1.234.0 it also removes the build cache not used for a week.
- **Free up space**: admin page → **People** → *Disk*. It removes Docker's whole build cache, the images without a name
  that nothing uses, and the older versions. It never touches the data, the models, the services or the previous version.
  Below 7 GB free, the page shows a warning on every tab with the same button.
- When the disk is too short for an update or a service, the server cleans first. If that is not enough, it refuses before
  moving any assistant and says how much is missing.
- From the command line: `git pull`, then `sudo deploy/docker/install-stack.sh` (no other option needed:
  the stack settings are kept in `deploy/docker/.env`).
- Private GitHub repository: on GitHub, create a read-only token limited to the repository (*fine-grained token*,
  permission *Contents: Read*), add the line `GIT_TOKEN=the_token` to `deploy/docker/.env`, then run
  `sudo deploy/docker/install-stack.sh` again. To cut off access, revoke the token on GitHub.

## Going back to the previous version: the data
- *Back to the previous version* changes the code, not the data: the database stays as the newer version left it.
  An older version reads it (what it does not know, such as a new column, it ignores).
- Since 1.89.1, before a new version changes the database, a copy of it is made in the data folder:
  `backups/talixio-before-update-<date>.db` (the last two are kept; none when the disk is short, with a line in the
  log). On a server for several people, each assistant has its own, in its volume.
- To go back to the data as it was too: stop the assistant, put that copy in place of `talixio.db` (and remove
  `talixio.db-wal` and `talixio.db-shm`), then start it. What was written since the update is lost.
- Masked personal data: going back and forward again is safe. Texts an older version left masked are put back in the
  queue and shown with their real values once the pass has run (Privacy → Masked data shows its progress).

## What changed
The **/FAQ/English/What's new** folder has one page per version (taken from the
changelog). The installed version is shown at the bottom of the menu
and in Settings → *Updates*.

## The app is stuck after an update?
Reload the page (or close and reopen the app). Since 0.12.1, scripts are served from an address
that includes the version: a page can no longer run with scripts from another version.

## What happens to running jobs?
The update first waits up to 10 minutes for running background jobs to finish, and starts no new
one meanwhile. A job still running when the app restarts (or after a server reboot) is started
again once: a research job carries on from the steps it had already done. You get one message
listing the interrupted jobs. Queued jobs and routines simply run once the app is back; an answer
being written in the chat is cut off, so ask again.
