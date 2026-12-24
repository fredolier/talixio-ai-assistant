# Talixio for several people (Docker)

Each person gets their own assistant: their own container, data, settings, API keys (their own
costs) and password. They don't see each other. You manage the assistants from a web page
(`https://<domain>/admin/`) without SSH, and never see what is inside them.

```
Internet ──► Caddy (HTTPS) ── /admin/ ──► admin page ──► agent ──► Docker
                │  /alice/  ──► talixio-alice   (own network, own volume)
                │  /bob/    ──► talixio-bob     (own network, own volume)
                └─ :11434 (embeddings only) ──► Ollama, shared
```

- **Caddy** is the only door (ports 80/443, certificates). It also lets assistants reach Ollama,
  for embeddings only (Ollama has no password: nothing else gets through).
- **Each assistant has its own network**, shared only with Caddy: assistants can't reach each
  other, the admin page, the agent or Ollama.
- **The agent** is the only part with Docker access, and it only knows fixed actions (create,
  start, stop, remove an assistant, reset a password, update, reload Caddy). It builds every
  container from one locked template (`src/Fleet/Fleet.php`): no privileges, read-only system, memory and
  CPU limits, its own volume and network. The admin page can't pass it any Docker option.
- **The admin page** talks to the agent only. Password and authenticator code are both required;
  optional list of allowed addresses; every action is logged (Activity tab). Locked out by that list:
  `docker exec talixio-admin php /opt/talixio/deploy/docker/admin.php clear-allow-ips` empties it.

## Install

On the server (Ubuntu 24.04 or Debian 12+, 4 GB of memory or more; 8 GB is comfortable for 4
people with Ollama), with a DNS record of the domain pointing to it and ports 80/443 open:

```bash
git clone <this repository> && cd talixio-ai-assistant
sudo deploy/docker/install-stack.sh --domain assistant.example.com --email you@example.com
```

It installs Docker if needed, writes `deploy/docker/.env` (private: it holds the agent's token),
builds the image (a few minutes; ~2.3 GB), starts the stack and prints the admin page's address
and a one-time **setup code**. Open the page, enter the code, choose the admin password and scan
the authenticator code. Then **People → New person**: an identifier (`alice` gives
`https://assistant.example.com/alice/`), a name; you get a first password to send them. They add
their own API keys in their Settings.

### Behind a reverse proxy you already have

When another machine already does HTTPS (a Caddy, nginx or Traefik in front of this server), the
stack doesn't take ports 80/443 nor get certificates: its Caddy serves plain HTTP on one port.

```bash
sudo deploy/docker/install-stack.sh --domain assistant.example.com --behind-proxy 8080
```

On the proxy in front: `assistant.example.com { reverse_proxy <this server>:8080 }` (for the
subdomain mode, also `*.assistant.example.com` with a wildcard certificate). Allow that port only
from the proxy (`ufw allow from <proxy-ip> to any port 8080`).

### Moving an existing installation (made with install.sh)

```bash
sudo deploy/docker/install-stack.sh --domain assistant.example.com --email you@example.com --migrate fred --name "Frédéric"
```

The data of `/var/lib/talixio` is copied into the assistant `fred` (the original stays where it
is), the settings of `/etc/talixio/talixio.env` are imported, the password stays the same. The old
services (talixio-web, talixio-worker, Caddy, Ollama) are stopped and disabled, not removed. The
address becomes `https://assistant.example.com/fred/`: open it once and install the app again on
your phone. A transcription model already installed by `install.sh --with-whisper` is reused, and the
person gets 2 GB and 2 processors so that it fits.

### Services, on and off from the admin page
Admin page → **Services**: memory search (Ollama), transcription (whisper.cpp), Talia's voice (Piper), documents
(Collabora Online) and forecasts (TimesFM). The page names one of these five; the agent does the rest from what is
written in `src/Fleet/FleetServices.php` (images, pinned files and their SHA-256, limits), and refuses anything else. What was
chosen there is kept in the agent's state and wins over `.env`; `install-stack.sh` reads it back (`fleetctl.php chosen`),
unless one of its options (below) is given again.

### Transcription on the server (whisper.cpp)

The image includes whisper.cpp. The model is in the volume `talixio-whisper`, shared read-only by every
assistant: `install-stack.sh` fills it (`--whisper-model large-v3-turbo-q5_0` by default, `small`, `medium`,
or `none`). With Transcription on "auto", an assistant without a Gemini key transcribes on the server; a
Confidential space always does. The large model needs about 1 GB while it runs: give the person 2 GB
(admin page → People → limits), or choose `small`. A one-hour meeting takes 30 to 60 minutes on 2 processors.

### Forecasts (TimesFM, Chronos-2)
`install-stack.sh --with-models` builds `deploy/docker/models.Dockerfile` (Google TimesFM 2.5 and Amazon Chronos-2 on the processor, chosen with the setting `TALIXIO_FORECAST_MODEL`, about 2 GB of memory;
the weights download on the first forecast and stay in the volume `models`) and starts it with the profile `models`. The instances
reach it through Caddy on `http://talixio-caddy:8765`, which lets only `/forecast` and `/health` through. Without it the `forecast`
tool uses a built-in method. Decision models (Jev, Kev…) are not part of the stack: set their address in the settings.

### Documents (Collabora Online)
`install-stack.sh --with-collabora` (called `--with-office` in 1.96.0) starts Collabora Online (`collabora/code`, profile `collabora`, about 2 GB of memory; set
`COLLABORA_IMAGE` in `.env` to pin a version). It has no port of its own: Caddy serves it under
`https://<domain>/collabora` for the browsers, and lets the instances reach only its discovery on
`http://talixio-caddy:9980`. Each instance gets `TALIXIO_COLLABORA_URL` and `TALIXIO_COLLABORA_INTERNAL_URL`, so a
Word, Excel or PowerPoint file opens on an Edit tab; each save is a new version of the file. Collabora fetches and saves
files at the instances' own address (WOPI): on their shared network the domain is an alias of Caddy (1.102.4: not
through the host, whose firewall may drop it). Behind `--behind-proxy` Caddy has no HTTPS, so each instance gets
`TALIXIO_COLLABORA_WOPI_URL=http://<domain>/<name>` (1.102.5, path mode only). Its `aliasgroup1` allows `https://` and
`http://` on `<domain>` and `*.<domain>`. A client with an address of its own (1.254.0) reads and saves through `<domain>` too. Being on this server, it is not an outside request for the levels.

### Signal

signal-cli is in the image (x86_64 servers). Its registration lives in the person's volume
(`/data/signal`). Put the assistant's number and yours in Settings → Signal, then:
```bash
docker exec -it talixio-fred talixio signal register        # captcha asked: see the main README (Signal)
docker exec -it talixio-fred talixio signal verify 123456   # the code received by SMS
docker exec -it talixio-fred talixio signal updateProfile --given-name Talixio
docker restart talixio-fred
```

### From another server

Admin page → People → **From another server**: the old assistant's address, its transfer code (made in
that assistant: Settings → Move to another server), the identifier here. Test copies arrive paused and
can be repeated (an existing identifier gets the fresh copy); tick *Final move* for the last one, which
pauses the old assistant. Progress shows in the Updates tab.

## Updates

Admin page → **Updates**: the image is built from the git repository (`GIT_URL` in `.env`; for a
private repository, set a read-only token in `GIT_TOKEN` there and run `install-stack.sh` again),
then each assistant is moved to it one by one. If one doesn't start, it goes back to the previous
version and the update stops. **Back to the previous version** undoes the last update.
Running `install-stack.sh` again from an up-to-date clone does the same from the command line.

**Security updates of PHP and the system packages** come with the dependencies image, which is rebuilt
only when `base.Dockerfile` changes. When a fix is urgent and the file did not change, run
`install-stack.sh --rebuild-base`. For PHP2Shell (CVE-2026-109618, CVE-2026-109619, October 2026) the file
changed, so the next update rebuilds it, and the build stops if Debian's fixed PHP is missing. Without
Docker (install.sh), run `apt update && apt upgrade` and restart `talixio-web`.

To confirm a running server is not exposed, run `deploy/check-php2shell.sh` on it (or
`docker exec talixio-<name> sh /opt/talixio/deploy/check-php2shell.sh`): it reports the PHP patch level
and whether the mitigation is on.

## Addresses

Settings → Addresses: `assistant.example.com/<person>/` (default, nothing to do in DNS) or
`<person>.assistant.example.com` (a DNS record `*.assistant.example.com` to this server; Caddy gets
a certificate for each person at their first visit, and only for people that exist).

## Good to know

- Memory: ~30-50 MB per assistant at rest, more while the browser, LibreOffice or a transcription
  runs (limit 1 GB each by default, changeable per person). Ollama up to 1.5 GB. The Ollama image
  takes ~9 GB of disk (it ships GPU libraries).
- The assistants keep their own sandboxes (shell, browser) inside the containers, thanks to
  `seccomp-sandbox.json` (Docker's default profile plus the namespace calls) and, on Ubuntu, no
  AppArmor profile for those containers (Settings → Sandboxes).
- Backups: each assistant backs itself up every night into its own volume (`talixio-<person>`);
  copy the Docker volumes elsewhere to survive losing the server. Admin → Actions → Back up now.
- Claude Code (subscription) in an assistant: the person runs `claude setup-token` on their own
  computer and pastes the token in their Settings.
- You, as administrator of the server, can technically read the volumes: tell the people.
- Trade-offs to know: the fleet agent holds the Docker socket (it creates the assistants' containers
  with their volumes, which a socket proxy would have to allow anyway, so the agent is as powerful as
  root: it listens only on the internal `control` network, behind its token). On Ubuntu the
  assistants run without an AppArmor profile so their sandboxes can mount (turn it off in Settings →
  Sandboxes if you don't need the shell or the browser). The Caddy and Ollama images follow their
  tags: pin them by digest in `compose.yml` if you want updates only when you choose.
- Web server (1.72.5): the image carries PHP's built-in server (`php -S`, the default) and FrankenPHP
  (`deploy/frankenphp/Caddyfile`, PHP 8.4 built for threads, version and digest pinned in `base.Dockerfile`).
  `TALIXIO_WEB_SERVER=frankenphp` in the container's environment, then a restart, moves it; `php` (or no value)
  moves it back. Same data folder, nothing to migrate. For one assistant without the stack (below), add
  `-e TALIXIO_WEB_SERVER=frankenphp` to its `docker run`. In the stack, the fleet agent writes each assistant's
  environment and has no switch for it yet: the admin page gets one in a later version. Still a trial: see
  `docs/design/frankenphp.md` for what is tested and what is not.
- Commands: `docker compose -f deploy/docker/compose.yml ps`, `docker logs -f talixio-<person>`,
  `docker exec talixio-<person> php /opt/talixio/bin/talixio doctor`.

## One assistant without the stack

```bash
docker build -t talixio-base:current - < deploy/docker/base.Dockerfile   # the dependencies (long, once)
docker build -t talixio .
docker run -d --name talixio-fred --restart unless-stopped -v talixio-fred:/data \
  -e TALIXIO_WEB_PASSWORD='first password' -e TALIXIO_BASE_PATH=fred \
  --memory 1g --read-only --tmpfs /tmp --cap-drop ALL --security-opt no-new-privileges \
  --security-opt seccomp=deploy/docker/seccomp-sandbox.json --security-opt systempaths=unconfined \
  -p 127.0.0.1:8081:8080 talixio
```

Behind a proxy that strips the prefix (Caddy: `redir /fred /fred/` and
`handle_path /fred/* { reverse_proxy 127.0.0.1:8081 }`).
