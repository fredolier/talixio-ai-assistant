#!/bin/bash
# Runs the web app and the worker side by side; if one stops it is started again, and a stop
# signal (docker stop) stops both. Logs go to the container's output.
set -u
mkdir -p "$HOME" "$TALIXIO_DATA_DIR"
cd "$TALIXIO_DATA_DIR"

# TALIXIO_WEB_SERVER=php (the default) or frankenphp: see deploy/talixio-web.sh
web() { TALIXIO_ROOT=/opt/talixio exec sh /opt/talixio/deploy/talixio-web.sh; }
worker() { exec php /opt/talixio/bin/talixio worker; }

[ $# -gt 0 ] && exec php /opt/talixio/bin/talixio "$@"   # a one-off command, e.g. doctor
sh /opt/talixio/deploy/check-php2shell.sh >/tmp/php2shell.txt 2>&1 || [ $? -ne 1 ] || { echo "SECURITY: this PHP is exposed to PHP2Shell (CVE-2026-109618): rebuild the dependencies image (install-stack.sh --rebuild-base)" >&2; cat /tmp/php2shell.txt >&2; }
php /opt/talixio/bin/talixio boot                         # first password / resets asked from the admin page

# tini -g sends docker's stop signal to every process here, these loops included
( while true; do ( web ); echo "web app stopped, restarting in 3 s" >&2; sleep 3; done ) &
( while true; do ( worker ); echo "worker stopped, restarting in 5 s" >&2; sleep 5; done ) &
wait
