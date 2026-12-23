#!/usr/bin/env bash
# Install or update Talixio on Debian/Ubuntu.
#   sudo ./install.sh                         first install, or update after `git pull`
#   sudo ./install.sh --domain bot.example.com   also set up HTTPS with Caddy (DNS must point here)
#   sudo ./install.sh --bind 10.0.0.5:8080      listen on this address (when another machine runs your reverse proxy)
#   sudo ./install.sh --web-server frankenphp   the web server: php (php -S, the default) or frankenphp (the binary at
#                                             /usr/local/bin/frankenphp, put there by you; nothing is downloaded)
#   sudo ./install.sh --with-claude-code      also install the Claude Code CLI (use a Claude Pro/Max plan)
#   sudo ./install.sh --with-signal           also install signal-cli (Signal channel)
#   sudo ./install.sh --with-browser          also install Chromium/Chrome (headless browser tools)
#   sudo ./install.sh --with-ollama           also install Ollama + a local embedding model for memory search
#                                             (--with-ollama=docker to run it in Docker instead; OLLAMA_EMBED_MODEL to pick the model)
#   sudo ./install.sh --with-shell            also install the sandbox (bubblewrap, Python with numpy/pandas/matplotlib) for shell commands
#   sudo ./install.sh --with-node             also install Node.js (for MCP connectors started with npx)
#   sudo ./install.sh --with-office           also install LibreOffice (faithful pages for Word/Excel/PowerPoint, older .doc/.xls/.ppt)
#   sudo ./install.sh --with-whisper          also install whisper.cpp: transcription on this server, audio never sent out
#                                             (WHISPER_MODEL to pick the model: large-v3-turbo-q5_0 by default, medium, small)
set -euo pipefail
[ "$(id -u)" -eq 0 ] || exec sudo "$0" "$@"
ORIG_ARGS="$(printf '%q ' "$@")"   # remembered for updates from the web app

DOMAIN="" ; WEB_SERVER_ARG="" ; WITH_CLAUDE=0 ; WITH_SIGNAL=0 ; WITH_BROWSER=0 ; WITH_OLLAMA="" ; BIND_ARG="" ; WITH_SHELL=0 ; WITH_NODE=0 ; WITH_OFFICE=0 ; WITH_WHISPER=0
while [ $# -gt 0 ]; do
  case "$1" in
    --domain) DOMAIN="${2:?--domain needs a value}"; shift 2 ;;
    --bind) BIND_ARG="${2:?--bind needs host:port}"; shift 2 ;;
    --web-server) WEB_SERVER_ARG="${2:?--web-server needs php or frankenphp}"; shift 2 ;;
    --with-claude-code) WITH_CLAUDE=1; shift ;;
    --with-signal) WITH_SIGNAL=1; shift ;;
    --with-browser) WITH_BROWSER=1; shift ;;
    --with-shell) WITH_SHELL=1; shift ;;
    --with-node) WITH_NODE=1; shift ;;
    --with-office) WITH_OFFICE=1; shift ;;
    --with-whisper) WITH_WHISPER=1; shift ;;
    --with-ollama) WITH_OLLAMA=native; shift ;;
    --with-ollama=*) WITH_OLLAMA="${1#*=}"; shift ;;
    -h|--help) sed -n '2,18p' "$0"; exit 0 ;;
    *) echo "unknown option: $1" >&2; exit 2 ;;
  esac
done

SRC="$(cd "$(dirname "$0")" && pwd)"
APP=/opt/talixio DATA=/var/lib/talixio ETC=/etc/talixio ENV=/etc/talixio/talixio.env
[ -n "$DOMAIN" ] && [ -n "$BIND_ARG" ] && { echo "use either --domain (Caddy on this VM) or --bind (proxy elsewhere), not both" >&2; exit 2; }
say() { printf '\033[1;32m==>\033[0m %s\n' "$*"; }
case "$WEB_SERVER_ARG" in ''|php|frankenphp) ;; *) echo "--web-server must be php or frankenphp, not '$WEB_SERVER_ARG'" >&2; exit 2 ;; esac

say "Installing system packages"
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq php-cli php-curl php-sqlite3 php-mbstring php-gd php-zip php-xml rsync curl ca-certificates git ffmpeg poppler-utils >/dev/null
php -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);' || { echo "PHP 8.2+ required (found $(php -r 'echo PHP_VERSION;')). Use Debian 12+ or Ubuntu 24.04+." >&2; exit 1; }
# sqlite-vec: SQLite compares the vectors of search by meaning in C (much faster than PHP); optional
VEC=0.1.9
if [ ! -f /usr/local/lib/sqlite-vec/vec0.so ] && case "$(uname -m)" in x86_64|aarch64) true ;; *) false ;; esac; then
  T="$(mktemp -d)"
  if curl -fsSL "https://github.com/asg017/sqlite-vec/releases/download/v$VEC/sqlite-vec-$VEC-loadable-linux-$(uname -m).tar.gz" | tar -xz -C "$T" 2>/dev/null; then
    install -D -m 644 "$T/vec0.so" /usr/local/lib/sqlite-vec/vec0.so
  else echo "    sqlite-vec could not be downloaded: search by meaning compares vectors in PHP (slower)"; fi
  rm -rf "$T"
fi
if [ -f /usr/local/lib/sqlite-vec/vec0.so ]; then
  for d in /etc/php/*/cli/conf.d; do echo 'sqlite3.extension_dir=/usr/local/lib/sqlite-vec' > "$d/30-sqlite-vec.ini"; done
  php -r '$d = new SQLite3(":memory:"); $d->loadExtension("vec0.so");' 2>/dev/null || { echo "    sqlite-vec does not load here: left out"; rm -f /etc/php/*/cli/conf.d/30-sqlite-vec.ini; }
fi

say "Creating user and directories"
id talixio >/dev/null 2>&1 || useradd --system --home-dir "$DATA" --shell /usr/sbin/nologin talixio
install -d -o talixio -g talixio -m 750 "$DATA"
install -d -m 755 "$ETC"

say "Copying the app to $APP"
if [ -d "$APP" ]; then rm -rf "$APP.prev"; cp -a "$APP" "$APP.prev"; fi   # for "Restore previous version"
# 1.234.2: the classes moved to folders of src/. The old files stay until the restart: the worker still running loads its
# classes as it needs them, and would not find them any more
rsync -a --delete --filter 'protect /src/*.php' --exclude .git --exclude data --exclude '*.deb' "$SRC/" "$APP/"
chown -R root:root "$APP"
chmod 755 "$APP/deploy/talixio-update.sh"
ln -sf "$APP/deploy/talixio-cli" /usr/local/bin/talixio
# version and source repository, for updates from the web app
OWNER="$(stat -c %U "$SRC")"
gitsrc() { runuser -u "$OWNER" -- git -C "$SRC" "$@"; }   # as the clone's owner: git refuses root on someone else's repository
if command -v git >/dev/null && gitsrc rev-parse HEAD >/dev/null 2>&1; then
  php -r 'file_put_contents($argv[1], json_encode(["number" => trim((string)@file_get_contents(dirname($argv[1]) . "/VERSION")), "sha" => $argv[2], "short" => substr($argv[2], 0, 7), "branch" => $argv[3], "date" => $argv[4], "subject" => $argv[5], "installed_at" => time()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));' \
    "$APP/VERSION.json" "$(gitsrc rev-parse HEAD)" "$(gitsrc rev-parse --abbrev-ref HEAD)" "$(gitsrc log -1 --format=%cI)" "$(gitsrc log -1 --format=%s)"
  install -d -m 755 "$ETC"
  printf 'SRC=%q\nOWNER=%q\nBRANCH=%q\nARGS=%q\n' "$SRC" "$OWNER" "$(gitsrc rev-parse --abbrev-ref HEAD)" "$ORIG_ARGS" > "$ETC/install.conf"
  chmod 644 "$ETC/install.conf"
else
  echo "    (not a git clone: updates from the web app are off; use git clone + install.sh to get them)"
fi

NEW_PASSWORD=""
if [ ! -f "$ENV" ]; then
  say "Writing default config to $ENV"
  NEW_PASSWORD="$(head -c 18 /dev/urandom | base64 | tr -d '/+=' | head -c 20)"
  sed "s|^TALIXIO_WEB_PASSWORD=.*|TALIXIO_WEB_PASSWORD=$NEW_PASSWORD|" "$SRC/config/talixio.env.example" > "$ENV"
  TZ_GUESS="$(timedatectl show -p Timezone --value 2>/dev/null || cat /etc/timezone 2>/dev/null || echo UTC)"
  sed -i "s|^TALIXIO_TIMEZONE=.*|TALIXIO_TIMEZONE=${TZ_GUESS:-UTC}|" "$ENV"
fi
# add settings introduced by newer versions (keeps existing values)
while IFS= read -r line; do
  key="${line%%=*}"
  case "$line" in [A-Z]*=*) grep -q "^$key=" "$ENV" || { echo "$line" >> "$ENV"; echo "    added new setting $key"; } ;; esac
done < "$SRC/config/talixio.env.example"
[ -n "$BIND_ARG" ] && sed -i "s|^TALIXIO_WEB_BIND=.*|TALIXIO_WEB_BIND=$BIND_ARG|" "$ENV"
if [ -n "$WEB_SERVER_ARG" ]; then # the web server (1.72.7): a line of its own, replaced if there, added if not
  sed -i '/^TALIXIO_WEB_SERVER=/d' "$ENV"; echo "TALIXIO_WEB_SERVER=$WEB_SERVER_ARG" >> "$ENV"
fi
chown root:talixio "$ENV"; chmod 640 "$ENV"
# the key that encrypts the saved secrets (API keys, passwords, sign-in tokens), kept out of the data folder: a copy of
# $DATA alone (a backup, a disk) does not give them. Back it up separately. Made once, never replaced.
if [ ! -s "$ETC/secret.key" ]; then
  say "Making the key that encrypts saved secrets ($ETC/secret.key; back it up apart from the data)"
  ( umask 077; head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$ETC/secret.key" )
fi
chown root:talixio "$ETC/secret.key"; chmod 640 "$ETC/secret.key"

if [ "$WITH_CLAUDE" = 1 ] && [ -x "$DATA/.local/bin/claude" ]; then
  echo "    Claude Code already installed (it updates itself)"
elif [ "$WITH_CLAUDE" = 1 ]; then
  say "Installing Claude Code CLI for the talixio user"
  runuser -u talixio -- env HOME="$DATA" bash -c 'curl -fsSL https://claude.ai/install.sh | bash' || echo "Claude Code install failed; see https://docs.claude.com/en/docs/claude-code/setup" >&2
fi

if [ "$WITH_SIGNAL" = 1 ] && [ -x /usr/local/bin/signal-cli ]; then
  echo "    signal-cli already installed"
elif [ "$WITH_SIGNAL" = 1 ]; then
  say "Installing signal-cli (native build, no Java needed)"
  if [ "$(uname -m)" != "x86_64" ]; then
    echo "signal-cli's native build is x86_64 only. On $(uname -m), install signal-cli with Java 21+ manually: https://github.com/AsamK/signal-cli" >&2
  else
    URL="$(curl -fsSL https://api.github.com/repos/AsamK/signal-cli/releases/latest | grep -oE '"browser_download_url": *"[^"]*Linux-native\.tar\.gz"' | head -1 | cut -d'"' -f4)"
    if [ -z "$URL" ]; then
      echo "Could not find the latest signal-cli native release; see https://github.com/AsamK/signal-cli/releases" >&2
    else
      TMP="$(mktemp -d)"; curl -fsSL "$URL" -o "$TMP/signal-cli.tgz"
      install -d /opt/signal-cli && tar -xzf "$TMP/signal-cli.tgz" -C /opt/signal-cli && rm -rf "$TMP"
      BIN="$(find /opt/signal-cli -type f -name signal-cli -perm -u+x | head -1)"
      ln -sf "$BIN" /usr/local/bin/signal-cli
      install -d -o talixio -g talixio -m 700 "$DATA/signal"
      sed -i "s|^TALIXIO_SIGNAL_CLI=.*|TALIXIO_SIGNAL_CLI=/usr/local/bin/signal-cli|" "$ENV"
      echo "    $(/usr/local/bin/signal-cli --version 2>/dev/null || echo 'signal-cli installed')"
      echo "    Next: register the assistant's number, see README (Signal)."
    fi
  fi
fi

if [ "$WITH_BROWSER" = 1 ]; then
  say "Installing a headless browser"
  . /etc/os-release
  if [ "${ID:-}" = debian ]; then
    apt-get install -y -qq chromium fonts-liberation fonts-noto-color-emoji >/dev/null && echo "    Chromium installed"
  elif [ "$(uname -m)" = x86_64 ]; then
    # Ubuntu's chromium package is a snap, which doesn't work well for system services: use Google Chrome's .deb
    TMP="$(mktemp -d)"
    curl -fsSL https://dl.google.com/linux/direct/google-chrome-stable_current_amd64.deb -o "$TMP/chrome.deb" \
      && apt-get install -y -qq "$TMP/chrome.deb" fonts-liberation fonts-noto-color-emoji >/dev/null && echo "    Google Chrome installed"
    rm -rf "$TMP"
  else
    echo "    No packaged browser for $(uname -m) on ${ID:-this system}: install Chromium yourself and set TALIXIO_CHROME_BIN" >&2
  fi
fi

if [ "$WITH_SHELL" = 1 ]; then
  say "Installing the sandbox for shell commands"
  apt-get install -y -qq bubblewrap python3 python3-numpy python3-pandas python3-matplotlib python3-openpyxl python3-pip fonts-dejavu-core >/dev/null
  # Ubuntu 24.04+ forbids unprivileged user namespaces unless an AppArmor profile allows the program
  if [ "$(cat /proc/sys/kernel/apparmor_restrict_unprivileged_userns 2>/dev/null)" = 1 ] && ! grep -rqs 'bwrap' /etc/apparmor.d/ 2>/dev/null; then
    cat > /etc/apparmor.d/talixio-bwrap <<'AA'
abi <abi/4.0>,
include <tunables/global>
profile talixio-bwrap /usr/bin/bwrap flags=(unconfined) {
  userns,
  include if exists <local/talixio-bwrap>
}
AA
    apparmor_parser -r /etc/apparmor.d/talixio-bwrap && echo "    AppArmor: allowed bubblewrap to create its sandbox"
  fi
  if runuser -u talixio -- bwrap --ro-bind /usr /usr --symlink usr/bin /bin --symlink usr/lib /lib --proc /proc --dev /dev --unshare-all --die-with-parent /bin/true 2>/dev/null; then
    echo "    Sandbox works. Turn shell commands on in Settings → Sandboxed shell."
  else
    echo "    The sandbox cannot start on this system (user namespaces disabled?): shell commands stay off." >&2
  fi
fi

if [ "$WITH_OFFICE" = 1 ]; then
  say "Installing LibreOffice (document previews)"
  # without the desktop parts; Carlito/Caladea/Liberation have the same sizes as Calibri/Cambria/Arial, so pages lay out as in Office
  apt-get install -y -qq --no-install-recommends libreoffice-writer-nogui libreoffice-calc-nogui libreoffice-impress-nogui \
      fonts-crosextra-carlito fonts-crosextra-caladea fonts-liberation fonts-dejavu-core >/dev/null 2>&1 \
    || apt-get install -y -qq --no-install-recommends libreoffice-writer libreoffice-calc libreoffice-impress fonts-crosextra-carlito fonts-crosextra-caladea fonts-liberation >/dev/null
  echo "    $(soffice --version 2>/dev/null | head -1)"
  rm -f "$DATA"/previews/*-pdf-*.pdf 2>/dev/null || true
fi

if [ "$WITH_WHISPER" = 1 ]; then
  W=/opt/whisper.cpp WMODEL="${WHISPER_MODEL:-large-v3-turbo-q5_0}"
  if [ ! -x "$W/build/bin/whisper-cli" ]; then
    say "Building whisper.cpp (local transcription, a few minutes once)"
    apt-get install -y -qq build-essential cmake git >/dev/null
    [ -d "$W/.git" ] || git clone -q --depth 1 https://github.com/ggml-org/whisper.cpp "$W"
    cmake -S "$W" -B "$W/build" -DCMAKE_BUILD_TYPE=Release -DBUILD_SHARED_LIBS=OFF -DWHISPER_BUILD_TESTS=OFF -DWHISPER_BUILD_EXAMPLES=ON >/dev/null
    cmake --build "$W/build" -j"$(nproc)" --target whisper-cli >/dev/null
  fi
  install -d -m 755 "$W/models"
  if [ ! -s "$W/models/ggml-$WMODEL.bin" ]; then
    say "Downloading the speech model $WMODEL (0.2 to 1.5 GB, once)"
    curl -fL --retry 3 -o "$W/models/ggml-$WMODEL.bin.part" "https://huggingface.co/ggerganov/whisper.cpp/resolve/main/ggml-$WMODEL.bin" \
      && mv "$W/models/ggml-$WMODEL.bin.part" "$W/models/ggml-$WMODEL.bin"
  fi
  chmod -R a+rX "$W"
  echo "    whisper.cpp ready with $WMODEL: choose Settings → Audio → Transcription → Local (automatic when no Gemini key is set)"
  if [ "$WMODEL" != "large-v3-turbo-q5_0" ] && grep -qE '^TALIXIO_TRANSCRIBE_MODEL=$' "$ENV"; then
    echo "    (set Transcription model to $WMODEL in Settings to use it)"
  fi
fi

if [ "$WITH_NODE" = 1 ]; then
  say "Installing Node.js (MCP connectors)"
  apt-get install -y -qq nodejs npm >/dev/null && echo "    Node.js $(node --version 2>/dev/null) installed"
fi

if [ -n "$WITH_OLLAMA" ]; then
  MODEL="${OLLAMA_EMBED_MODEL:-qwen3-embedding:0.6b}"
  case "$WITH_OLLAMA" in
    docker)
      if ! command -v docker >/dev/null; then say "Installing Docker"; apt-get install -y -qq docker.io >/dev/null; systemctl enable -q --now docker; fi
      if ! docker inspect ollama >/dev/null 2>&1; then
        say "Starting Ollama in Docker (port 11434, this machine only)"
        docker run -d --name ollama --restart unless-stopped -v ollama:/root/.ollama -p 127.0.0.1:11434:11434 ollama/ollama >/dev/null
      else
        docker start ollama >/dev/null 2>&1 || true
      fi
      OLLAMA_CMD=(docker exec ollama ollama) ;;
    native|1|yes)
      if ! command -v ollama >/dev/null; then
        say "Installing Ollama (official script, systemd service on 127.0.0.1:11434)"
        apt-get install -y -qq zstd >/dev/null 2>&1 || true
        curl -fsSL https://ollama.com/install.sh | sh
      fi
      systemctl enable -q --now ollama 2>/dev/null || true
      OLLAMA_CMD=(ollama) ;;
    *) echo "unknown --with-ollama=$WITH_OLLAMA (use native or docker)" >&2; exit 2 ;;
  esac
  for i in $(seq 1 60); do curl -fsS http://127.0.0.1:11434/api/version >/dev/null 2>&1 && break; sleep 1; done
  if curl -fsS http://127.0.0.1:11434/api/version >/dev/null 2>&1; then
    say "Downloading the embedding model $MODEL (about 0.6 GB, once)"
    "${OLLAMA_CMD[@]}" pull "$MODEL" >/dev/null && echo "    $MODEL ready"
    # use it for memory search unless something else was chosen in the config file
    if grep -qE '^TALIXIO_EMBEDDINGS=(auto)?$' "$ENV"; then
      sed -i "s|^TALIXIO_EMBEDDINGS=.*|TALIXIO_EMBEDDINGS=ollama|; s|^TALIXIO_EMBEDDINGS_MODEL=.*|TALIXIO_EMBEDDINGS_MODEL=$MODEL|; s|^TALIXIO_OLLAMA_URL=.*|TALIXIO_OLLAMA_URL=http://127.0.0.1:11434|" "$ENV"
      echo "    memory search now uses Ollama ($MODEL); existing memory is re-indexed in the background"
    fi
  else
    echo "    Ollama did not answer on 127.0.0.1:11434: check 'systemctl status ollama' (or 'docker logs ollama')" >&2
  fi
fi

say "Installing services"
# the web server the config names, checked before anything restarts: frankenphp needs its binary and a thread-safe PHP
WEB_SERVER="$(grep -E '^TALIXIO_WEB_SERVER=' "$ENV" | tail -n 1 | cut -d= -f2- || true)"
TALIXIO_ROOT="$APP" sh "$APP/deploy/web-server-check.sh" "${WEB_SERVER:-php}" /usr/local/bin/frankenphp
install -m 644 "$APP/deploy/talixio-worker.service" "$APP/deploy/talixio-web.service" /etc/systemd/system/
install -m 644 "$APP/deploy/talixio-update.service" "$APP/deploy/talixio-update.path" "$APP/deploy/talixio-update.timer" /etc/systemd/system/
systemctl daemon-reload
systemctl enable -q talixio-worker talixio-web
[ -f "$ETC/install.conf" ] && systemctl enable -q --now talixio-update.path talixio-update.timer
systemctl restart talixio-worker talixio-web
find "$APP/src" -maxdepth 1 -name '*.php' ! -name autoload.php -delete

BIND="$(grep -E '^TALIXIO_WEB_BIND=' "$ENV" | cut -d= -f2-)"; BIND="${BIND:-127.0.0.1:8080}"
PORT="${BIND##*:}"
URL="http://$BIND"

if [ -n "$DOMAIN" ]; then
  say "Setting up HTTPS for $DOMAIN with Caddy"
  apt-get install -y -qq caddy >/dev/null
  CADDYFILE=/etc/caddy/Caddyfile
  if [ ! -s "$CADDYFILE" ] || grep -q '# managed by talixio' "$CADDYFILE" || grep -qE '^:80\s*\{' "$CADDYFILE"; then
    printf '# managed by talixio\n%s {\n\treverse_proxy 127.0.0.1:%s\n}\n' "$DOMAIN" "$PORT" > "$CADDYFILE"
    systemctl reload caddy || systemctl restart caddy
    URL="https://$DOMAIN"
  else
    echo "Your $CADDYFILE is customised; add this block yourself:"
    printf '  %s {\n    reverse_proxy 127.0.0.1:%s\n  }\n' "$DOMAIN" "$PORT"
  fi
fi

sleep 1
echo
say "Done. Status:"
systemctl --no-pager --lines=0 status talixio-worker talixio-web | grep -E '●|Active:' || true
echo
echo "  Web app:   $URL"
[ -n "$NEW_PASSWORD" ] && echo "  Password:  $NEW_PASSWORD   (stored in $ENV)"
case "$BIND" in
  127.0.0.1:*|localhost:*) [ -z "$DOMAIN" ] && echo "  From your computer: ssh -L $PORT:127.0.0.1:$PORT <user>@<this-vm>  then open http://localhost:$PORT" ;;
  *) TARGET="$BIND"; case "$BIND" in 0.0.0.0:*) TARGET="$(hostname -I 2>/dev/null | awk '{print $1}'):$PORT" ;; esac
     echo "  Reverse proxy (Caddy on another machine):  your.domain { reverse_proxy $TARGET }"
     echo "  Firewall tip: allow port $PORT only from the proxy, e.g. ufw allow from <proxy-ip> to any port $PORT" ;;
esac
echo "  Config:    sudo nano $ENV   then  sudo systemctl restart talixio-worker talixio-web"
echo "  Check:     sudo talixio doctor"
echo "  Logs:      journalctl -u talixio-worker -u talixio-web -f"
echo "  Update:    Settings → Updates in the app (or: git pull && sudo ./install.sh)"
