# Installing Talixio (one person, one server)

On a Debian 12+ or Ubuntu 24.04+ VM:
```bash
git clone https://github.com/fredolier/talixio-ai-assistant.git
cd talixio-ai-assistant
sudo ./install.sh
```
The script installs PHP, creates the `talixio` system user, copies the app to `/opt/talixio`, writes
`/etc/talixio/talixio.env` (with a random password) and starts two services:
`talixio-web` (the app on 127.0.0.1:8080) and `talixio-worker` (Telegram, routines, background tasks).
It starts in "echo" mode (no model) so you can check the install.

## The HTTPS address
- `--domain assistant.example.com` installs Caddy on the VM (DNS pointing to the VM, ports 80 and 443 open).
- `--bind 10.0.0.5:8080` when your proxy runs on another machine; in its Caddyfile:
  `assistant.example.com { reverse_proxy 10.0.0.5:8080 }`. Open port 8080 to the proxy only.

## The web server (for trials, not tested)
The app runs on PHP's built-in server; that does not change unless you ask. FrankenPHP on a simple install has **not
been tested yet** on a clean Debian: try it on a server you can afford to restart. To try it, install FrankenPHP
1.14.0's static binary yourself (the installer never downloads it), checking its checksum:
```
curl -fL -o /tmp/frankenphp https://github.com/php/frankenphp/releases/download/v1.14.0/frankenphp-linux-x86_64
echo "b6cb8617a176387e6b7f1020a776de549e994373b0107b01ba26afad969eb309  /tmp/frankenphp" | sha256sum -c -
sudo install -m 755 /tmp/frankenphp /usr/local/bin/frankenphp
```
On an ARM server: `frankenphp-linux-aarch64`, checksum
`8b9c6be633f7ac5bb6d42cb60bba519d6c31b3ca33b3fb0d0118f2dd77500b3d`. If `sha256sum` does not say `OK`, stop.
These two checksums were computed from one download of each file, when this page was written. Compare them also with
the digest GitHub shows for the file on https://github.com/php/frankenphp/releases/tag/v1.14.0 (under *Assets*): if
they differ, stop and do not install it.
Then run `sudo ./install.sh --web-server frankenphp`. Before restarting anything, the installer checks that the binary's
PHP can run Talixio: thread-safe, recent enough, with the extensions it needs. If not, it says what is missing and
leaves the server as it was. To go back: `sudo ./install.sh --web-server php`. Your data is the same with both.

## Next steps
- Open the app, sign in with the password from `talixio.env`, then set everything up in **Settings**.
- *Run checks* tests the connections and each model tier (like `sudo talixio doctor`).
- Turn on **two-step sign-in** (Settings).
- Forgotten password: `sudo talixio password`. Lost phone: `sudo talixio totp off`.

Data is stored in `/var/lib/talixio`. See also *Optional modules* and *Choosing the model*.
