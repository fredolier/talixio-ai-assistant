#!/usr/bin/env bash
# Talixio for several people on one server (Docker). Run from the git clone, as root:
#   sudo deploy/docker/install-stack.sh --domain assistant.example.com --email you@example.com [--migrate fred]
#
#   --domain      the address (DNS must point to this server; ports 80 and 443 open)
#   --email       for Let's Encrypt
#   --migrate ID  move an installation made with install.sh (this server) into the assistant "ID",
#                 with its data, settings and password; the old services are stopped (not deleted)
#   --name NAME   the person's name for --migrate
#   --behind-proxy [ADDR:]PORT
#                 another reverse proxy (e.g. Caddy on another machine) does HTTPS and forwards to this server:
#                 the stack then serves plain HTTP on this port only (e.g. 8080), no certificates here.
#                 That proxy:  assistant.example.com { reverse_proxy <this server>:8080 }
#   --whisper-model NAME
#                 the model for transcription on the server (whisper.cpp, shared by everyone): large-v3-turbo-q5_0
#                 by default (about 1 GB of memory while it runs), small (lighter), medium; none = no model
#   --rebuild-base
#                 build the dependencies image again even if base.Dockerfile did not change (e.g. after a
#                 download failed during its build, or for the latest security updates of its packages)
#   --with-models
#                 also build and start the forecasting service (Google TimesFM, CPU, about 2 GB of memory; the
#                 weights download on first use). The assistant then reaches it through its own proxy.
#   --with-collabora
#                 also start Collabora Online (about 2 GB of memory): Word, Excel and PowerPoint files are then edited
#                 in the assistants, under https://<domain>/collabora. Each save is a new version of the file.
#   --without-search | --with-search
#                 leave out the shared memory search (Ollama: 9 GB of disk, 1.5 GB of memory), or put it back
# These can also be turned on and off later in the admin page → Services, without this script: it keeps what was
# chosen there, unless one of the options above is given again.
# Run it again to rebuild the image from this clone and restart the stack (the data stays).
set -euo pipefail
cd "$(dirname "$0")"
STACK="$PWD"; REPO="$(cd ../.. && pwd)"
DOMAIN=""; EMAIL=""; MIGRATE=""; NAME=""; PROXY=""; WMODEL=""; REBUILD_BASE=""; WITH_MODELS=""; WITH_COLLABORA=""; ASKED_WMODEL=""; ASKED_SEARCH=""
while [ $# -gt 0 ]; do
  case "$1" in
    --domain) DOMAIN="$2"; shift 2 ;;
    --email) EMAIL="$2"; shift 2 ;;
    --migrate) MIGRATE="$2"; shift 2 ;;
    --name) NAME="$2"; shift 2 ;;
    --behind-proxy) PROXY="$2"; shift 2 ;;
    --whisper-model) WMODEL="$2"; ASKED_WMODEL="$2"; shift 2 ;;
    --rebuild-base) REBUILD_BASE=1; shift ;;
    --with-models) WITH_MODELS=1; shift ;;
    --with-collabora) WITH_COLLABORA=1; shift ;;
    --with-search) ASKED_SEARCH=1; shift ;;
    --without-search) ASKED_SEARCH=0; shift ;;
    *) echo "unknown option $1" >&2; exit 2 ;;
  esac
done
ASKED_MODELS="$WITH_MODELS"; ASKED_COLLABORA="$WITH_COLLABORA" # before .env is read, which sets the same names
say() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
# these go into commands and into .env, which is read as shell: plain names only (audit, lot 6)
[ -z "$MIGRATE" ] || [[ "$MIGRATE" =~ ^[a-z][a-z0-9-]{1,29}$ ]] || { echo "--migrate: 2 to 30 lower-case letters, digits or dashes, starting with a letter" >&2; exit 2; }
[ -z "$WMODEL" ] || [[ "$WMODEL" =~ ^[A-Za-z0-9._-]{1,60}$ ]] || { echo "--whisper-model: a model name such as large-v3-turbo-q5_0, small or none" >&2; exit 2; }
[ -z "$PROXY" ] || [[ "$PROXY" =~ ^([0-9.]+:|\[[0-9a-fA-F:]+\]:)?[0-9]{1,5}$ ]] || { echo "--behind-proxy: [ADDR:]PORT, e.g. 8080 or 127.0.0.1:8080" >&2; exit 2; }
[ -z "$DOMAIN" ] || [[ "$DOMAIN" =~ ^[A-Za-z0-9.-]{1,253}$ ]] || { echo "--domain: a host name such as assistant.example.com" >&2; exit 2; }
[ -z "$EMAIL" ] || [[ "$EMAIL" =~ ^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+$ ]] || { echo "--email: an address such as you@example.com" >&2; exit 2; }
# what git says, kept only when it is a plain branch name or address (a branch may hold $( ), which .env would run)
plain_branch() { [[ "$1" =~ ^[A-Za-z0-9._/-]{1,100}$ ]] && printf '%s' "$1"; }
plain_url() { [[ "$1" =~ ^[A-Za-z0-9@:/._~%+-]{1,300}$ ]] && printf '%s' "$1"; }
[ "$(id -u)" = 0 ] || { echo "Run as root (sudo)." >&2; exit 1; }

if ! command -v docker >/dev/null || ! docker compose version >/dev/null 2>&1; then
  say "Installing Docker"
  apt-get update -qq
  apt-get install -y -qq docker.io >/dev/null
  # the name of Compose 2: Ubuntu's, Docker's own repository's, Debian 13's (which had none of the other two)
  for p in docker-compose-v2 docker-compose-plugin docker-compose; do apt-get install -y -qq "$p" >/dev/null 2>&1 && break; done
  docker compose version >/dev/null 2>&1 || { echo "Docker Compose 2 was not found in this system's packages: install Docker from docs.docker.com, then run this again." >&2; exit 1; }
  systemctl enable -q --now docker
fi

# the sandbox (admin page → an assistant → Sandbox): its bubblewrap makes user namespaces, which Ubuntu 24.04 and later
# refuse to a program without an AppArmor profile. The same profile as install.sh, only on such a host; the setting
# itself is never changed (a host without it, such as Debian, is left as it is)
if [ "$(cat /proc/sys/kernel/apparmor_restrict_unprivileged_userns 2>/dev/null)" = 1 ] && ! grep -rqs 'bwrap' /etc/apparmor.d/ 2>/dev/null; then
  say "Allowing the sandbox's bubblewrap to create user namespaces (AppArmor)"
  cat > /etc/apparmor.d/talixio-bwrap <<'AA'
abi <abi/4.0>,
include <tunables/global>
profile talixio-bwrap /usr/bin/bwrap flags=(unconfined) {
  userns,
  include if exists <local/talixio-bwrap>
}
AA
  apparmor_parser -r /etc/apparmor.d/talixio-bwrap || echo "    AppArmor did not load the profile: the sandbox may not start (the admin page says so)" >&2
fi

ENV="${TALIXIO_STACK_ENV:-$STACK/.env}" # the package talixio-assistant keeps it in /etc: its own folder is replaced by each version
if [ ! -f "$ENV" ]; then
  [ -n "$DOMAIN" ] || { echo "First run: give --domain (and --email)." >&2; exit 2; }
  say "Writing $ENV"
  GIT_URL="$(plain_url "$(git -C "$REPO" remote get-url origin 2>/dev/null || true)" || true)"
  GIT_BR="$(plain_branch "$(git -C "$REPO" rev-parse --abbrev-ref HEAD 2>/dev/null || true)" || true)"
  ( umask 077; : > "$ENV" ) # private from its first byte: it holds the agent's token
  cat > "$ENV" <<EOF
# Talixio stack. Keep this file private (it holds the agent's token).
DOMAIN=$DOMAIN
ACME_EMAIL=${EMAIL:-admin@$DOMAIN}
AGENT_TOKEN=$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n')
DOCKER_GID=$(getent group docker | cut -d: -f3)
# Updates from the admin page build this repository. A private one needs a read-only token: GIT_TOKEN=
# (GitHub: a fine-grained token on this repository, Contents: Read)
GIT_URL=$GIT_URL
GIT_BRANCH=${GIT_BR:-main}
EOF
  chmod 600 "$ENV"
else # updates from the admin page build the branch this clone is on
  BR="$(plain_branch "$(git -C "$REPO" rev-parse --abbrev-ref HEAD 2>/dev/null || true)" || true)"
  if [ -n "$BR" ] && [ "$BR" != HEAD ]; then
    if grep -q '^GIT_BRANCH=' "$ENV"; then sed -i "s|^GIT_BRANCH=.*|GIT_BRANCH=$BR|" "$ENV"; else echo "GIT_BRANCH=$BR" >> "$ENV"; fi
  fi
fi
case "$ASKED_SEARCH" in 0) sed -i '/^WITHOUT_SEARCH=/d' "$ENV"; echo 'WITHOUT_SEARCH=1' >> "$ENV" ;; 1) sed -i '/^WITHOUT_SEARCH=/d' "$ENV" ;; esac
# Ollama (search by meaning for everyone) gets half the processors: indexing a library would otherwise take them all
grep -q '^OLLAMA_CPUS=' "$ENV" || echo "OLLAMA_CPUS=$(n=$(nproc); [ "$n" -gt 1 ] && echo $((n / 2)) || echo 1)" >> "$ENV"
if [ -n "$PROXY" ]; then # HTTPS is done by another proxy: plain HTTP on this port, 443 kept to this machine
  sed -i '/^BEHIND_PROXY=/d; /^HTTP_PUBLISH=/d; /^HTTPS_PUBLISH=/d' "$ENV"
  printf 'BEHIND_PROXY=1\nHTTP_PUBLISH=%s\nHTTPS_PUBLISH=127.0.0.1:8443\n' "$PROXY" >> "$ENV"
fi
sed -i '/^CADDY_DOMAIN_ALIAS=/d' "$ENV" # 1.102.4 wrote it behind a proxy: the public name does not answer from the server (1.102.5)
set -a; . "$ENV"; set +a

# the services chosen in the admin page (Services) win over what .env says; an option given now wins over both
sed -i 's/^WITH_OFFICE=1$/WITH_COLLABORA=1/' "$ENV" 2>/dev/null || true # 1.96.0 called it --with-office (install.sh's --with-office is LibreOffice)
if docker volume inspect talixio-agent-state >/dev/null 2>&1 && docker image inspect talixio:current >/dev/null 2>&1; then
  CHOSEN="$(docker run --rm --user 0 --entrypoint php -v talixio-agent-state:/state -v "$REPO:/src:ro" talixio:current /src/deploy/docker/fleetctl.php chosen 2>/dev/null || true)"
  case "$CHOSEN" in *models=0*) sed -i '/^WITH_MODELS=/d' "$ENV"; WITH_MODELS="$ASKED_MODELS" ;; *models=1*) WITH_MODELS=1 ;; esac
  case "$CHOSEN" in *collabora=0*) sed -i '/^WITH_COLLABORA=/d' "$ENV"; WITH_COLLABORA="$ASKED_COLLABORA" ;; *collabora=1*) WITH_COLLABORA=1 ;; esac
  [ -n "$WMODEL" ] || WMODEL="$(printf '%s\n' "$CHOSEN" | sed -n 's/^whisper=\([A-Za-z0-9._-]*\)$/\1/p' | head -1)"
fi
[ -n "$WMODEL" ] || WMODEL="large-v3-turbo-q5_0"

# the dependencies (long) are an image of their own, rebuilt only when base.Dockerfile changes; the
# application on top of it takes seconds
BASE_TAG="talixio-base:$(sha1sum "$REPO/deploy/docker/base.Dockerfile" | cut -c1-12)"
if [ -n "$REBUILD_BASE" ] || ! docker image inspect "$BASE_TAG" >/dev/null 2>&1; then
  say "Building the dependencies image $BASE_TAG (several minutes, only when they change)"
  docker build --pull ${REBUILD_BASE:+--no-cache} -t "$BASE_TAG" - < "$REPO/deploy/docker/base.Dockerfile"
fi
if [ -n "$WITH_MODELS" ] || grep -q '^WITH_MODELS=1' "$ENV" 2>/dev/null; then # TimesFM (forecasts): its own small image, kept once asked for
  say "Building the TimesFM forecasting service (several minutes the first time; the 1 GB model downloads at its first start)"
  docker build -t talixio-models:current -f "$REPO/deploy/docker/models.Dockerfile" "$REPO"
  sed -i '/^WITH_MODELS=/d' "$ENV"; echo 'WITH_MODELS=1' >> "$ENV"
fi
if [ -n "$WITH_COLLABORA" ] || grep -q '^WITH_COLLABORA=1' "$ENV" 2>/dev/null; then # Collabora Online (documents): its own image, kept once asked for
  say "Collabora Online will start with the stack (its image downloads the first time)"
  sed -i '/^WITH_COLLABORA=/d' "$ENV"; echo 'WITH_COLLABORA=1' >> "$ENV"
fi
# the optional services asked for, together (compose reads one list)
PROFILES="$(grep -q '^WITH_MODELS=1' "$ENV" && printf 'models,'; grep -q '^WITH_COLLABORA=1' "$ENV" && printf 'collabora,'; [ -n "${WITHOUT_SEARCH:-}" ] || printf 'search,'; true)"
sed -i '/^COMPOSE_PROFILES=/d' "$ENV"; unset COMPOSE_PROFILES; [ -n "$PROFILES" ] && echo "COMPOSE_PROFILES=${PROFILES%,}" >> "$ENV"
set -a; . "$ENV"; set +a
docker tag "$BASE_TAG" talixio-base:current
say "Building the Talixio image"
docker build -t talixio:current --build-arg BASE_IMAGE="$BASE_TAG" \
  --build-arg VERSION_SHA="${TALIXIO_SOURCE_SHA:-$(git -C "$REPO" rev-parse HEAD 2>/dev/null || echo unknown)}" \
  --build-arg VERSION_DATE="${TALIXIO_SOURCE_DATE:-$(git -C "$REPO" log -1 --format=%cI 2>/dev/null || true)}" \
  --build-arg VERSION_SUBJECT="$(git -C "$REPO" log -1 --format=%s 2>/dev/null || true)" "$REPO"

# the whisper.cpp model, in a volume every assistant reads: taken from this server when install.sh put it here
WVOL=talixio-whisper
if [ "$WMODEL" != none ] && ! docker run --rm --entrypoint test -v "$WVOL:/m" talixio:current -s "/m/ggml-$WMODEL.bin" 2>/dev/null; then
  docker volume create "$WVOL" >/dev/null
  if [ -s "/opt/whisper.cpp/models/ggml-$WMODEL.bin" ]; then
    say "Copying the transcription model $WMODEL from this server"
    docker run --rm --user 0 --entrypoint cp -v /opt/whisper.cpp/models:/src:ro -v "$WVOL:/m" talixio:current "/src/ggml-$WMODEL.bin" /m/
  else
    say "Downloading the transcription model $WMODEL (0.2 to 1.5 GB)"
    docker run --rm --user 0 --entrypoint sh -v "$WVOL:/m" talixio:current -c \
      "curl -fL --retry 3 -o /m/ggml-$WMODEL.bin.part https://huggingface.co/ggerganov/whisper.cpp/resolve/main/ggml-$WMODEL.bin && mv /m/ggml-$WMODEL.bin.part /m/ggml-$WMODEL.bin" \
      || echo "    could not download the model: transcription on the server stays off (run this again later)" >&2
  fi
fi

if [ -n "$MIGRATE" ]; then
  [ -d /var/lib/talixio ] || { echo "No installation in /var/lib/talixio to migrate." >&2; exit 1; }
  say "Moving the current installation into the assistant \"$MIGRATE\""
  systemctl disable --now talixio-web talixio-worker talixio-update.path talixio-update.timer 2>/dev/null || true
  docker volume create "talixio-$MIGRATE" >/dev/null
  docker run --rm --user 0 --entrypoint sh -v /var/lib/talixio:/old:ro -v "talixio-$MIGRATE:/data" talixio:current -c '
    cp -a /old/. /data/ && mkdir -p /data/home
    for f in .claude .claude.json .config .cache; do [ -e "/data/$f" ] && mv "/data/$f" /data/home/; done
    rm -rf /data/.local /data/signal/.cache 2>/dev/null; chown -R 1000:1000 /data'
  # as root: talixio.env is readable by root only; the settings file then goes back to the assistant's user
  [ -f /etc/talixio/talixio.env ] && docker run --rm --user 0 --entrypoint sh -v /etc/talixio/talixio.env:/old.env:ro -v "talixio-$MIGRATE:/data" talixio:current \
    -c 'php /opt/talixio/deploy/docker/import-env.php /old.env; chown -R 1000:1000 /data'
  echo "    data copied (the original stays in /var/lib/talixio)"
fi

# the stack takes ports 80/443: a Caddy installed by install.sh has to make room
if systemctl is-active -q caddy 2>/dev/null; then
  say "Stopping the Caddy of the previous installation (the stack has its own)"
  systemctl disable --now caddy
fi
if systemctl is-active -q ollama 2>/dev/null; then
  say "Stopping the Ollama of the previous installation (the stack has its own, shared by everyone)"
  systemctl disable --now ollama
fi

say "Starting the stack"
docker compose -f "$STACK/compose.yml" --env-file "$ENV" up -d --remove-orphans
for i in $(seq 1 30); do docker exec talixio-agent php -r 'exit(0);' 2>/dev/null && break; sleep 1; done

[ -z "$ASKED_SEARCH" ] || docker exec talixio-agent php /opt/talixio/deploy/docker/fleetctl.php choose ollama "$ASKED_SEARCH"
# what was asked with an option is now the choice the admin page shows
[ -z "$ASKED_MODELS" ] || docker exec talixio-agent php /opt/talixio/deploy/docker/fleetctl.php choose models 1
[ -z "$ASKED_COLLABORA" ] || docker exec talixio-agent php /opt/talixio/deploy/docker/fleetctl.php choose collabora 1
[ -z "$ASKED_WMODEL" ] || docker exec talixio-agent php /opt/talixio/deploy/docker/fleetctl.php choose whisper "$ASKED_WMODEL"

if [ -n "$MIGRATE" ]; then
  docker exec talixio-agent php /opt/talixio/deploy/docker/fleetctl.php adopt "$MIGRATE" "$NAME"
  case "$WMODEL" in large*|medium*) # the model needs about 1 GB on top of the app while it transcribes
    docker exec talixio-agent php -r 'require "/opt/talixio/src/autoload.php"; $f = new Talixio\Fleet("/state"); $i = $f->state()["instances"][$argv[1]];
      if ($i["memory_mb"] < 2048) { $f->setLimits($argv[1], 2048, max(2.0, (float)$i["cpus"])); echo "    2 GB and 2 processors for $argv[1] (transcription on the server)\n"; }' "$MIGRATE" ;;
  esac
fi
docker exec talixio-agent php /opt/talixio/deploy/docker/fleetctl.php reload >/dev/null 2>&1 || true
docker exec talixio-agent php /opt/talixio/deploy/docker/fleetctl.php installed "$(git -C "$REPO" rev-parse --abbrev-ref HEAD 2>/dev/null || echo main)" >/dev/null 2>&1 || true
# the existing assistants move to the image just built
docker exec talixio-agent php -r 'require "/opt/talixio/src/autoload.php"; $f = new Talixio\Fleet("/state"); foreach (array_keys($f->state()["instances"]) as $id) { $f->recreate($id); echo "    $id restarted on the new image\n"; }'

# the shared Ollama: off in the admin page = stopped (its memory goes to the assistants); on = its model downloaded
OLLAMA_SET="$(docker exec talixio-agent php -r 'require "/opt/talixio/src/autoload.php"; $s = (new Talixio\Fleet("/state"))->state()["settings"]; echo ($s["ollama"] ? "on" : "off"), " ", $s["ollama_model"];')"
if [ "${OLLAMA_SET%% *}" = off ]; then
  docker stop talixio-ollama >/dev/null 2>&1 || true
  echo "    shared Ollama stopped (turned off in the admin page)"
else
  say "Downloading the embedding model ${OLLAMA_SET#* } for memory search (in the background)"
  ( docker exec talixio-ollama ollama pull "${OLLAMA_SET#* }" >/dev/null 2>&1 && echo "    model ready" ) &
fi

CODE="$(docker logs talixio-admin 2>&1 | grep -o 'setup code: [A-Z0-9]*' | tail -1 | cut -d' ' -f3 || true)"
echo
say "Done"
[ "${BEHIND_PROXY:-0}" = 1 ] && echo "  Your proxy:  $DOMAIN { reverse_proxy <this server>:${HTTP_PUBLISH##*:} }   (HTTPS stays there)"
echo "  Admin page:  https://$DOMAIN/admin/"
[ -n "$CODE" ] && echo "  Setup code:  $CODE   (first visit: you choose the admin password and scan the authenticator code)"
[ -n "$MIGRATE" ] && echo "  Your assistant: https://$DOMAIN/$MIGRATE/  (same password as before; install the app again on your phone from this address)"
[ "$WMODEL" != none ] && echo "  Transcription: on the server (whisper.cpp, $WMODEL). Large models need 2 GB for the person: admin page → People → limits"
[ "${WITH_COLLABORA:-0}" = 1 ] && echo "  Documents:   Collabora Online at https://$DOMAIN/collabora (Word, Excel, PowerPoint edited in the assistants)"
echo "  Signal:      docker exec -it talixio-<person> talixio signal register   (see deploy/docker/README.md)"
echo "  Status:      docker compose -f $STACK/compose.yml ps"
echo "  Logs:        docker logs -f talixio-<person>"
wait
