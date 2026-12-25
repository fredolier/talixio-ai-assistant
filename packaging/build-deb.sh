#!/usr/bin/env bash
# The Debian package talixio-assistant, from the last commit: packaging/build-deb.sh [folder]   (docs/design/client-offers.md)
# It carries the application's source and the command; the image is built on the machine by install-stack.sh.
# One commit gives one file (its dates are the commit's): built twice with the same tools, the bytes are the same.
set -euo pipefail
cd "$(dirname "$0")/.."
OUT="$(realpath "${1:-.}")"; V="$(cat VERSION)"; W="$(mktemp -d)"; trap 'rm -rf "$W"' EXIT
[ -z "$(git status --porcelain)" ] || echo "note: what is not committed is not in the package" >&2
LIB="$W/usr/lib/talixio-assistant"; mkdir -p "$LIB" "$W/usr/sbin" "$W/DEBIAN"
git archive HEAD | tar -x -C "$LIB"
rm -rf "$LIB"/{tests,android,packaging,research,tools,.github,.claude,CLAUDE.md,.gitignore}
# of the documents, only the ones people read in the application: a new working note stays out without a line here
find "$LIB/docs" -mindepth 1 -maxdepth 1 ! -name faq -exec rm -rf {} +
git show HEAD:packaging/talixio-assistant > "$W/usr/sbin/talixio-assistant"
chmod -R u=rwX,go=rX "$W"; chmod 755 "$W/usr/sbin/talixio-assistant" "$LIB/deploy/docker/install-stack.sh"
cat > "$W/DEBIAN/control" <<C
Package: talixio-assistant
Version: $V
Section: admin
Priority: optional
Architecture: all
Depends: php-cli, php-mbstring, ca-certificates, curl
Maintainer: Talixio <admin@talixio.com>
Description: Talixio AI assistant, for several people on one server (Docker)
 Installs nothing by itself: "talixio-assistant apply <file>" builds and starts the server
 and makes the assistants a client's file declares. Docker is installed when it is missing.
C
SOURCE_DATE_EPOCH="$(git log -1 --format=%ct)"; export SOURCE_DATE_EPOCH
dpkg-deb --root-owner-group -Zxz --build "$W" "$OUT/talixio-assistant_${V}_all.deb"
