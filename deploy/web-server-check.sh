#!/bin/sh
# Can this server run the web app with the web server named? (install.sh, before restarting talixio-web; 1.72.7)
#   web-server-check.sh <php|frankenphp> <path of the frankenphp binary>
# php needs nothing more. frankenphp needs its binary, and a PHP inside it that is thread-safe, recent enough and has
# the app's extensions (deploy/frankenphp/check.php). Nothing is downloaded: the binary is put there by the owner.
set -u
root="${TALIXIO_ROOT:-/opt/talixio}"
case "${1:-}" in
  php) exit 0 ;;
  frankenphp) ;;
  *) echo "TALIXIO_WEB_SERVER must be php or frankenphp, not '${1:-}'" >&2; exit 2 ;;
esac
fp="${2:-/usr/local/bin/frankenphp}"
back="Put it there, or set TALIXIO_WEB_SERVER=php in /etc/talixio/talixio.env (the default) and run install.sh again."
[ -x "$fp" ] || { echo "TALIXIO_WEB_SERVER=frankenphp, but there is no FrankenPHP at $fp. $back" >&2; exit 1; }
"$fp" php-cli "$root/deploy/frankenphp/check.php" || { echo "FrankenPHP at $fp cannot run Talixio (above). $back" >&2; exit 1; }
echo "    web server: $("$fp" version 2>/dev/null | head -n 1)"
