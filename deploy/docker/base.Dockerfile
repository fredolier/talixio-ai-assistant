# The dependencies of the Talixio image (system packages, chromium, LibreOffice, whisper.cpp, signal-cli,
# sqlite-vec, Claude Code), without the application. Long to build, so built only when this file changes:
# its tag is the start of this file's SHA-1 (talixio-base:<12 hex>), see install-stack.sh and Fleet::update.
# The application (../../Dockerfile) starts from it and only copies the code: an update takes seconds.
#   docker build -t talixio-base:current - < deploy/docker/base.Dockerfile
ARG BASE=debian:trixie-slim
# FrankenPHP 1.14.0 with PHP 8.4.28 on Debian trixie (amd64 and arm64): change the tag and the digest together
ARG FRANKENPHP_IMAGE=dunglas/frankenphp:1.14.0-php8.4.28-trixie@sha256:f6a1b0a07da85a4b0b87fad10ee2563fd804d85a5a66c0f7e4bc6f4cf9f61469

# whisper.cpp, built apart so the compilers stay out of the image: transcription on the server. The models
# are not in the image but in the shared volume talixio-whisper (install-stack.sh downloads one).
FROM ${BASE} AS whisper
ARG WITH_WHISPER=1
RUN set -eux; mkdir -p /out; \
    if [ "$WITH_WHISPER" = 1 ]; then \
      apt-get update; apt-get install -y --no-install-recommends build-essential cmake git ca-certificates; \
      { git clone -q --depth 1 https://github.com/ggml-org/whisper.cpp /src \
        && cmake -S /src -B /src/build -DCMAKE_BUILD_TYPE=Release -DBUILD_SHARED_LIBS=OFF -DWHISPER_BUILD_TESTS=OFF -DWHISPER_BUILD_EXAMPLES=ON \
        && cmake --build /src/build -j"$(nproc)" --target whisper-cli \
        && cp /src/build/bin/whisper-cli /out/; } \
      || echo "WARNING: whisper.cpp could not be built; the image has no transcription on the server"; \
    fi

# FrankenPHP (docs/design/frankenphp.md, step 1): the web server used when TALIXIO_WEB_SERVER=frankenphp; php -S stays
# the default. The official image's thread-safe PHP, its version pinned and its digest checked (docker refuses an image
# whose content does not match), with the two extensions it lacks (gd, zip). Its files are copied next to the system PHP:
# the frankenphp binary, libphp.so, its extensions (/usr/local/lib/php) and ini folder (/usr/local/etc/php), and its
# PHP command line as /usr/local/lib/frankenphp/bin/php, off the PATH so `php` stays the system's. packages.txt lists
# the Debian packages its libraries come from, installed below (both images are Debian trixie). `dpkg -S` on a path that
# usr-merge diverted (/lib/…) prints only "diversion by …" lines: those are skipped and the next path is tried (1.72.10).
FROM ${FRANKENPHP_IMAGE} AS frankenphp
RUN set -eux; \
    install-php-extensions gd zip; \
    php -r 'foreach (["curl", "sqlite3", "pdo_sqlite", "mbstring", "gd", "zip", "xml", "dom", "simplexml", "sodium", "openssl", "iconv", "posix", "session", "fileinfo"] as $e) if (!extension_loaded($e)) { fwrite(STDERR, "FrankenPHP: its PHP lacks $e\n"); exit(1); }'; \
    php -r 'exit(PHP_ZTS && version_compare(PHP_VERSION, "8.4.27", ">=") ? 0 : 1);' || { echo "FrankenPHP: its PHP is not thread-safe, or older than 8.4.27 (PHP2Shell)" >&2; exit 1; }; \
    mkdir -p /out/usr/local/bin /out/usr/local/lib/frankenphp/bin /out/usr/local/etc; \
    # without the file capability the official image gives it (cap_net_bind_service): an assistant's container drops every
    # capability (Fleet::spec), and the kernel then refuses to run a binary that asks for one. Talixio listens on 8080.
    cp -a --no-preserve=xattr /usr/local/bin/frankenphp /out/usr/local/bin/; cp -a --no-preserve=xattr /usr/local/bin/php /out/usr/local/lib/frankenphp/bin/php; \
    command -v getcap >/dev/null || { apt-get update && apt-get install -y --no-install-recommends libcap2-bin; }; \
    if [ -n "$(getcap /out/usr/local/bin/frankenphp /out/usr/local/lib/frankenphp/bin/php)" ]; then echo "FrankenPHP: the binary still has a file capability" >&2; exit 1; fi; \
    cp -a /usr/local/lib/libphp.so /usr/local/lib/libwatcher-c.so* /usr/local/lib/php /out/usr/local/lib/; \
    cp -a /usr/local/etc/php /out/usr/local/etc/; \
    for l in $(ldd /usr/local/bin/frankenphp /usr/local/bin/php /usr/local/lib/libphp.so /usr/local/lib/php/extensions/*/*.so | awk '/=> \//{print $3}' | sort -u); do \
      case "$l" in /usr/local/*) continue ;; esac; \
      p="$(for f in "$l" "$(readlink -f "$l")" "/usr$l"; do dpkg -S "$f" 2>/dev/null | grep -v '^diversion ' | head -1 | cut -d: -f1; done | head -1)"; \
      [ -n "$p" ] || { echo "FrankenPHP: no Debian package owns $l" >&2; exit 1; }; \
      echo "$p"; \
    done > /tmp/packages; sort -u /tmp/packages > /out/usr/local/lib/frankenphp/packages.txt; \
    test -s /out/usr/local/lib/frankenphp/packages.txt; cat /out/usr/local/lib/frankenphp/packages.txt

FROM ${BASE}

# Optional parts (each adds size): headless browser, LibreOffice previews, sandboxed shell, Node (MCP + Claude Code),
# whisper.cpp (local transcription), signal-cli (Signal channel), sqlite-vec (fast search by meaning)
ARG WITH_WHISPER=1
ARG WITH_SIGNAL=1
ARG WITH_BROWSER=1
ARG WITH_OFFICE=1
ARG WITH_SHELL=1
ARG WITH_NODE=1
ARG WITH_CLAUDE_CODE=1
ARG WITH_SQLITE_VEC=1
ARG SQLITE_VEC_VERSION=0.1.9

ENV DEBIAN_FRONTEND=noninteractive
COPY --from=frankenphp /out/ /
# signal-cli: the native build (no Java) needs x86_64 and a recent processor (x86-64-v2 or more); a virtual
# machine with an old processor model gets the Java build instead
RUN set -eux; \
    pkgs="php-cli php-curl php-sqlite3 php-mbstring php-gd php-zip php-xml curl ca-certificates git ffmpeg poppler-utils tini tzdata"; \
    [ "$WITH_BROWSER" = 1 ] && pkgs="$pkgs chromium fonts-liberation fonts-noto-color-emoji"; \
    [ "$WITH_SHELL" = 1 ] && pkgs="$pkgs bubblewrap python3 python3-numpy python3-pandas python3-matplotlib python3-openpyxl fonts-dejavu-core"; \
    [ "$WITH_OFFICE" = 1 ] && pkgs="$pkgs libreoffice-writer-nogui libreoffice-calc-nogui libreoffice-impress-nogui fonts-crosextra-carlito fonts-crosextra-caladea fonts-liberation fonts-dejavu-core"; \
    [ "$WITH_NODE" = 1 ] && pkgs="$pkgs nodejs npm"; \
    [ "$WITH_WHISPER" = 1 ] && pkgs="$pkgs libgomp1"; \
    pkgs="$pkgs $(cat /usr/local/lib/frankenphp/packages.txt)"; \
    apt-get update; apt-get install -y --no-install-recommends $pkgs; \
    # FrankenPHP: every library found, its PHP the one checked above, and the same security setting as the system PHP's
    ldconfig; if ldd /usr/local/bin/frankenphp /usr/local/lib/frankenphp/bin/php /usr/local/lib/php/extensions/*/*.so | grep 'not found'; then echo "FrankenPHP: a library is missing" >&2; exit 1; fi; \
    frankenphp version; /usr/local/lib/frankenphp/bin/php -r 'exit(PHP_ZTS && extension_loaded("gd") && extension_loaded("zip") && extension_loaded("pdo_sqlite") ? 0 : 1);'; \
    echo 'session.upload_progress.enabled=0' > /usr/local/etc/php/conf.d/90-talixio-security.ini; \
    # PHP2Shell (CVE-2026-109618, CVE-2026-109619, 2026-10-21): refuse to build with a PHP older than the fix,
    # and turn off the upload-progress handler (one of the two attack paths; Talixio does not use it)
    v="$(dpkg-query -W -f '${Version}' php8.4-cli 2>/dev/null || true)"; [ -z "$v" ] || dpkg --compare-versions "$v" ge 8.4.27-1~deb13u1 || { echo "PHP $v has PHP2Shell: the security update is missing" >&2; exit 1; }; \
    v="$(dpkg-query -W -f '${Version}' php8.2-cli 2>/dev/null || true)"; [ -z "$v" ] || dpkg --compare-versions "$v" ge 8.2.35-1~deb12u1 || { echo "PHP $v has PHP2Shell: the security update is missing" >&2; exit 1; }; \
    for d in /etc/php/*/cli/conf.d; do echo 'session.upload_progress.enabled=0' > "$d/90-talixio-security.ini"; done; \
    if [ "$WITH_SIGNAL" = 1 ]; then \
      assets="$(curl -fsSL https://api.github.com/repos/AsamK/signal-cli/releases/latest | grep -oE '"browser_download_url": *"[^"]*\.tar\.gz"' | cut -d'"' -f4 || true)"; \
      native="$(echo "$assets" | grep -- '-Linux-native\.tar\.gz$' | head -1)"; java="$(echo "$assets" | grep -v -- '-Linux' | grep -E '/signal-cli-[0-9.]+\.tar\.gz$' | head -1)"; \
      install -d /opt/signal-cli; \
      if [ -n "$native" ] && [ "$(dpkg --print-architecture)" = amd64 ] && curl -fsSL "$native" | tar -xz -C /opt/signal-cli \
         && "$(find /opt/signal-cli -type f -name signal-cli -perm -u+x | head -1)" --version; then \
        ln -s "$(find /opt/signal-cli -type f -name signal-cli -perm -u+x | head -1)" /usr/local/bin/signal-cli; \
      else \
        rm -rf /opt/signal-cli; install -d /opt/signal-cli; echo "signal-cli: native build unusable here, using the Java build"; \
        if [ -n "$java" ] && apt-get install -y --no-install-recommends default-jre-headless && curl -fsSL "$java" | tar -xz -C /opt/signal-cli --strip-components=1 \
           && /opt/signal-cli/bin/signal-cli --version; then \
          ln -s /opt/signal-cli/bin/signal-cli /usr/local/bin/signal-cli; \
        else echo "WARNING: signal-cli could not be installed; the image has no Signal channel"; rm -rf /opt/signal-cli; fi; \
      fi; \
    fi; \
    if [ "$WITH_SQLITE_VEC" = 1 ]; then \
      v="$SQLITE_VEC_VERSION"; arch="$(uname -m)"; \
      if curl -fsSL "https://github.com/asg017/sqlite-vec/releases/download/v$v/sqlite-vec-$v-loadable-linux-$arch.tar.gz" | tar -xz -C /tmp \
         && install -D -m 644 /tmp/vec0.so /usr/local/lib/sqlite-vec/vec0.so \
         && for d in /etc/php/*/cli/conf.d /usr/local/etc/php/conf.d; do echo 'sqlite3.extension_dir=/usr/local/lib/sqlite-vec' > "$d/30-sqlite-vec.ini"; done \
         && php -r '$d = new SQLite3(":memory:"); $d->loadExtension("vec0.so"); echo "sqlite-vec ", $d->querySingle("select vec_version()"), "\n";' \
         && /usr/local/lib/frankenphp/bin/php -r '$d = new SQLite3(":memory:"); $d->loadExtension("vec0.so"); echo "sqlite-vec (FrankenPHP) ", $d->querySingle("select vec_version()"), "\n";'; then :; \
      else echo "WARNING: sqlite-vec not installed; search by meaning compares vectors in PHP (slower)"; rm -rf /usr/local/lib/sqlite-vec /etc/php/*/cli/conf.d/30-sqlite-vec.ini /usr/local/etc/php/conf.d/30-sqlite-vec.ini; fi; \
      rm -f /tmp/vec0.so; \
    fi; \
    if [ "$WITH_NODE" = 1 ] && [ "$WITH_CLAUDE_CODE" = 1 ]; then npm install -g --omit=dev @anthropic-ai/claude-code && npm cache clean --force; fi; \
    rm -rf /var/lib/apt/lists/* /root/.npm; \
    useradd --uid 1000 --home-dir /data/home --shell /usr/sbin/nologin talixio; \
    install -d -o talixio -g talixio -m 750 /data /state /admin-data /caddy-config; \
    install -d /opt/whisper.cpp/build/bin /opt/whisper.cpp/models

COPY --from=whisper /out/ /opt/whisper.cpp/build/bin/

# Settings come from the environment and from Settings in the app (stored in /data); keys are each person's own.
ENV TALIXIO_DATA_DIR=/data \
    TALIXIO_WEB_BIND=0.0.0.0:8080 \
    TALIXIO_MANAGED=1 \
    TALIXIO_CLAUDE_BIN=claude \
    TALIXIO_SIGNAL_CLI=signal-cli \
    HOME=/data/home \
    PHP_CLI_SERVER_WORKERS=10

# still root here: the application image (../../Dockerfile) copies the code, then switches to USER talixio
WORKDIR /data
VOLUME /data
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s CMD curl -fsS -o /dev/null http://127.0.0.1:8080/sw.js || exit 1
ENTRYPOINT ["/usr/bin/tini", "-g", "--", "/opt/talixio/deploy/docker/entrypoint.sh"]
