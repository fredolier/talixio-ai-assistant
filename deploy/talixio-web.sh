#!/bin/sh
# Starts Talixio's web app with the server TALIXIO_WEB_SERVER names (docs/design/frankenphp.md, step 1):
#   php         PHP's built-in server, php -S (the default)
#   frankenphp  FrankenPHP with deploy/frankenphp/Caddyfile
# Moving back is the same: set the variable to php and restart. The data folder is the same for both.
# Used by deploy/docker/entrypoint.sh and deploy/talixio-web.service. TALIXIO_ROOT is the code (/opt/talixio).
# TALIXIO_PHP and TALIXIO_FRANKENPHP name the programs (default: found on the PATH); the systemd unit gives full paths.
set -eu
root="${TALIXIO_ROOT:-/opt/talixio}"
bind="${TALIXIO_WEB_BIND:-127.0.0.1:8080}"
case "${TALIXIO_WEB_SERVER:-php}" in
  php)
    exec "${TALIXIO_PHP:-php}" -d variables_order=EGPCS -d upload_max_filesize=500M -d post_max_size=510M -d memory_limit=512M -d session.upload_progress.enabled=0 -d max_execution_time=0 \
      -S "$bind" -t "$root/web/public" "$root/web/router.php" ;;
  frankenphp)
    port="${bind##*:}"; host="${bind%:*}"; host="${host#[}"; host="${host%]}"
    case "$port" in ''|*[!0-9]*) echo "TALIXIO_WEB_BIND must be host:port, not '$bind'" >&2; exit 2 ;; esac
    [ "$host" != "$bind" ] && [ -n "$host" ] || { echo "TALIXIO_WEB_BIND must be host:port, not '$bind'" >&2; exit 2; }
    export TALIXIO_ROOT="$root" TALIXIO_WEB_HOST="$host" TALIXIO_WEB_PORT="$port"
    # Caddy's own folders, outside the data folder: with admin off, persist_config off and no certificates, it keeps nothing
    export XDG_CONFIG_HOME="${XDG_CONFIG_HOME:-/tmp/talixio-caddy}" XDG_DATA_HOME="${XDG_DATA_HOME:-/tmp/talixio-caddy}"
    # TALIXIO_CADDYFILE: another config, for the tests only (tests/helpers.php web_server_cmd)
    exec "${TALIXIO_FRANKENPHP:-frankenphp}" run --config "${TALIXIO_CADDYFILE:-$root/deploy/frankenphp/Caddyfile}" --adapter caddyfile ;;
  *) echo "TALIXIO_WEB_SERVER must be php or frankenphp, not '${TALIXIO_WEB_SERVER}'" >&2; exit 2 ;;
esac
