#!/bin/sh
# What the PHP suite (php tests/run.php) needs on a machine that only has PHP, Node and Chromium: written for the
# agents' containers, which run « tools.sh setup » before they start. A person reads this file before it is merged,
# because every session runs it: that is why it is in a commit of its own.
#
#   sh tools.sh setup   installs what is missing, without root, and can be run again (what is there is left alone)
#
# - ffmpeg: the suite makes its audio samples with it (voice notes, meetings). Without it run.php stops half-way.
#   Taken from PyPI (imageio-ffmpeg, a static build), linked as ~/.local/bin/ffmpeg.
# - pdftotext (poppler-utils): two checks on PDF text need it. It has no build on PyPI: installed only where apt
#   works without asking for a password; otherwise it is named as missing, and those two checks fail.
set -eu

BIN="$HOME/.local/bin"
TOOLS="$HOME/.local/share/talixio-tools"

setup() {
    mkdir -p "$BIN"
    if command -v ffmpeg >/dev/null 2>&1; then
        echo "ffmpeg: already there ($(command -v ffmpeg))"
    else
        python3 -m venv "$TOOLS/venv"
        "$TOOLS/venv/bin/pip" install --quiet --disable-pip-version-check 'imageio-ffmpeg==0.8.2'
        exe=$("$TOOLS/venv/bin/python" -c 'import imageio_ffmpeg; print(imageio_ffmpeg.get_ffmpeg_exe())')
        ln -sf "$exe" "$BIN/ffmpeg"
        echo "ffmpeg: installed ($BIN/ffmpeg)"
    fi
    if command -v pdftotext >/dev/null 2>&1; then
        echo "pdftotext: already there"
    elif command -v sudo >/dev/null 2>&1 && sudo -n true 2>/dev/null; then
        sudo -n apt-get install -y --no-install-recommends poppler-utils >/dev/null && echo "pdftotext: installed"
    else
        echo "pdftotext: missing (poppler-utils needs apt): the two PDF text checks of tests/run.php will fail"
    fi
    case ":$PATH:" in *":$BIN:"*) ;; *) echo "add $BIN to PATH" ;; esac
}

case "${1:-}" in
    setup) setup ;;
    *) echo "usage: sh tools.sh setup"; exit 2 ;;
esac
