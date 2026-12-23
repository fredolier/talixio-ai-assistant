# Moving the web server from `php -S` to FrankenPHP (U2)

Status: plan, written at 1.72.3 from a code reading. Step 1 built in 1.72.4 to 1.72.7, with `php -S` still the default;
FrankenPHP not yet run (see those changelog entries). Line numbers drift; the names do not.

Today every assistant serves HTTP with PHP's built-in server: `php -S <bind> -t web/public web/router.php`, with
`PHP_CLI_SERVER_WORKERS=10` forked workers and the limits passed as `-d` flags. The same command is in three places:
`deploy/docker/entrypoint.sh` (`web()`), `deploy/talixio-web.service` (single-server install) and the test harnesses
(`tests/helpers.php` `web_app()`, `tests/browser/run.mjs`, `tests/browser/flows.mjs`). The fleet agent and the admin page
(`deploy/docker/agent.php`, `admin.php`) also run on `php -S`; they stay there in this plan.

FrankenPHP is a PHP server built on Caddy. Its threads run PHP's embedded SAPI (ZTS) instead of forked CLI workers.

## Step 1: FrankenPHP next to `php -S`, chosen per assistant

- **The choice:**
  - A setting `TALIXIO_WEB_SERVER=php|frankenphp` (default `php`), read by `entrypoint.sh` and the systemd unit's
    wrapper.
  - The image carries both servers. A fleet assistant moves by changing that variable and restarting its container,
    one at a time, and moves back the same way. There is no data migration: the data folder is the same.
- **Classic mode only.** Each request is a fresh PHP request, as today. Worker mode keeps the app in memory between
  requests; it is not part of this plan.
- **A Caddyfile of our own** (`deploy/frankenphp/Caddyfile`), the same for Docker and systemd:
  - `admin off`: no Caddy admin API on port 2019. Otherwise it is a local door to reconfigure the server.
  - `auto_https off` and no ACME: the server never calls out. The TLS stays with the Caddy in front.
  - Bind to `TALIXIO_WEB_BIND`; `num_threads` ≥ 10, since a chat stream holds its thread for minutes.
  - The routes of `web/router.php` written as Caddy matchers, or every request rewritten to `router.php`. A router
    script's `return false` (static files) only works in `php -S`, so `router.php` needs a FrankenPHP branch or the
    Caddyfile serves static files itself.
  - The same php.ini values as the `-d` flags today: `variables_order=EGPCS`, `upload_max_filesize=500M`,
    `post_max_size=510M`, `memory_limit=512M`, `session.upload_progress.enabled=0`, `max_execution_time=0`. They go in
    a php.ini through `php_ini`, plus `request_body max_size 510MB`.
- **The PHP inside:**
  - FrankenPHP's static binary embeds its own PHP. It must have the extensions the base image installs today: curl,
    sqlite3/pdo_sqlite, mbstring, gd, zip, xml.
  - Build it with exactly that list, its version pinned and its checksum checked in the Dockerfile. Otherwise we use
    the official image's ZTS PHP and add the extensions there.
  - `deploy/check-php2shell.sh` must run against that PHP too.
- **Both suites pass against both servers:**
  - `web_app()` and `tests/browser/run.mjs` start the server named by `TALIXIO_TEST_SERVER` (default `php`).
  - `tests/run.php` and the browser suite are run once with each value.
  - Until FrankenPHP is the default, the second run is a manual step before a delivery that touches HTTP. The CI has
    no FrankenPHP binary yet.

## Step 2: FrankenPHP by default, then `php -S` removed

- The default becomes `frankenphp` in the image and the systemd unit. `TALIXIO_WEB_SERVER=php` stays for one minor
  version as the way back, and the changelog says so.
- The version after that removes the `php -S` branch from `entrypoint.sh`, the unit and the test harnesses, and makes
  FrankenPHP the only server the suites run against.

## What can break, and the test that catches it

| Risk | Why | The test |
|---|---|---|
| **Sessions** | Same `files` handler, but `session.save_path` comes from FrankenPHP's php.ini. Under systemd, `PrivateTmp=true` and another default path could log everyone out at each restart or share sessions between instances. `session_name()` per instance (`Web.php`, cookie `talixio`) must still separate assistants under one address. | Sign in, restart the server, the session still works. Two instances under one address (`TALIXIO_BASE_PATH`) keep separate sessions. Both run against each server. |
| **SSE / streaming and output buffering** | `chatStream()` empties the buffers and calls `flush()` after each event. FrankenPHP's default `output_buffering` and Caddy's own buffering may hold events until the end. The Caddy in front already flushes `text/event-stream`. | The first `event:` of `/api/chat/stream` (echo provider, slowed by a test hook) arrives well before `done`. New: no current test checks the timing of the stream. |
| **The router** | `return false` for static files is `php -S` only. The `.html` refusal (1.67.4: `app.html` must go through `Web::handle` for its CSP and `X-Frame-Options`) and the `..` check must be kept. The versioned `/v/<hash>/app.js` and the linked-instance `manifest.json` must still be answered. | A route test per server: `/app.html` gets the CSP header and never the raw file; `/v/<hash>/app.js` gets `no-cache`; `/sw.js` and `/icon.svg` are served; `/../src/Core/App.php` and `/.htaccess`-like paths are refused; the route census (`tests/run.php`) runs over HTTP against both. |
| **Request size and time** | The `-d` flags become php.ini values plus Caddy's `request_body`. FrankenPHP may apply `max_execution_time` where the CLI server did not. Caddy read and write timeouts could cut a 500 MB upload or a long model call. | Upload a 400 MB file (the size test runs only with `TALIXIO_SLOW=1`); a request that sleeps 150 s still answers; a 600 MB upload gets 413 and not a crash. |
| **REMOTE_ADDR and forwarded headers** | `Auth::clientIp()` walks `X-Forwarded-For` only from trusted proxies. If FrankenPHP's Caddy were given `trusted_proxies`, it would put the client in `REMOTE_ADDR` itself, and the walk would see a second, wrong hop. The admin page's `/health` answers loopback only, without `X-Forwarded-For` (`AdminWeb.php`). | The Caddyfile sets no `trusted_proxies`. Per server: a forged `X-Forwarded-For` from an untrusted address is ignored, and one from a trusted proxy is believed (the `Auth` checks, run over HTTP against each server). The login rate limit keys on the right address. |
| **Healthchecks** | The image checks `http://127.0.0.1:8080/sw.js`; the fleet agent and the admin page check `/health` on their own `php -S`. | The image's `HEALTHCHECK` command run in the test container against each server. `tests/more/fleet.php` and `admin_health.php` already check the healthcheck rewrite and the loopback-only `/health` (1.69.3); they stay on `php -S`. |
| **The Caddy in front** | It proxies to `<container>:8080` (`Fleet::caddyfile`, written by the agent) and on the single server (`install.sh --domain`). It does not change, but HTTP/1.1 keep-alive, `Connection` headers and streaming now meet another server. | A fleet stack smoke run (`install-stack.sh` in a VM): sign in, chat with streaming, upload, share link, agent hook. A manual step, listed in the delivery's "Tested". |
| **systemd (single server)** | `talixio-web.service` runs `/usr/bin/php -S …`. It becomes `frankenphp run --config /opt/talixio/deploy/frankenphp/Caddyfile` with the same user, `EnvironmentFile`, `ProtectSystem=full` and `PrivateTmp`. `install.sh` must install the pinned binary. | `install.sh` in a clean Debian VM with each choice, then `systemctl restart talixio-web` and the same smoke run. Not automatable here: a manual step. |
| **Threads instead of processes** | PHP calls that change the whole process now affect the requests running beside them. `Settings::apply` calls `putenv` on every request. `JsonFile` switches `umask` around a write, so another thread can create a file with the wrong mode during that window. `proc_open` and `exec` from a threaded process. | A concurrency test per server: 20 parallel requests that save settings and write JSON files. No crash, no value from one request seen in another, every file created `0600`. The `umask` switch is replaced by an explicit `chmod` before the content is written; that is the one code change step 1 already needs. |
| **Logs** | `Fleet::logs()` drops `php -S` request lines with a regex. FrankenPHP writes Caddy's JSON access log. | `Fleet::logs` test fed with FrankenPHP lines: request noise is dropped, PHP errors kept. Access log off by default in our Caddyfile. |
| **Outbound calls** | Caddy may reach out (ACME, OCSP) unless told not to; every outbound call must go through `Http` (invariant). | Boot with egress denied: the server serves, and the outside-request journal stays empty. |

## Effort (rough)

- **Step 1: about 5 to 8 days.**
  - Caddyfile and router branch: 1 day.
  - Image and pinned binary with the extensions: 1 to 2 days.
  - Test harness switch and the new per-server tests listed above: 2 to 3 days.
  - `umask` fix and the concurrency test: half a day.
  - systemd and `install.sh`: half a day.
  - One stack smoke run in a VM: 1 day.
- **Step 2:**
  - Default switch: half a day, after at least one version with assistants running on FrankenPHP without a regression.
  - Removal of `php -S` one minor version later: 1 day.

## What the owner decides or does

- **Whether to start.** Decided 2026-12-03: FrankenPHP is adopted, steps 1 and 2. Step 2 still waits for the
  conditions below (the step-1 PR merged, and the owner's assistants one version on FrankenPHP with no regression and no
  way-back used). The gain is concurrency without forked workers, HTTP/2 and early hints, and later worker mode. The
  cost is a second server to keep up to date (its own security releases, next to PHP's).
- **The build route:** decided 2026-12-03: the official image's ZTS PHP, pinned by digest (1.72.5). A single server
  without Docker uses the static binary, installed by hand with its version and checksum pinned (the FAQ); the
  installer never downloads it.
- **Which assistants move first** in the fleet. Suggested: the owner's own, then one at a time over a week, each
  moved back if anything in the table above shows up.
- **A test VM** for the stack and single-server smoke runs, which cannot run in this repository's CI.
  Decided 2026-12-03: the suites run against both servers in GitHub Actions (`.github/workflows/tests.yml`, 1.72.8). The
  owner's servers all run the Docker stack; the systemd route is secondary and untested.
- **When step 2 happens,** and when `php -S` goes. Suggested: one minor version after the last fleet assistant moved
  with no way-back used.
