"""The built talia-pc.exe, tried for real on Windows (workflow talia-pc.yml): connected, a turn up to the voice, in a pipe and
in a console of its own. The assistant is a small stand-in; the voice goes to a file, the build's machine has no speakers.

    python desktop/try_exe.py dist/talia-pc.exe
"""
from __future__ import annotations

import ctypes
import http.server
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import threading
import time
import urllib.request

import talia_pc

ANSWER = "C'est prêt → l'été à Orléans 🎤"
CODE = "a-one-use-code"
LIMIT = 180  # seconds for one run of the program


class Stand(http.server.BaseHTTPRequestHandler):
    """What talia-pc asks of an assistant, with fixed answers."""

    def reply(self, data: dict) -> None:
        self.rfile.read(int(self.headers.get("Content-Length") or 0))
        body = json.dumps(data).encode()
        self.send_response(200)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self) -> None:
        self.reply({"/manifest.json": {"talixio": "assistant"}, "/api/status": {"version": "0.0.0"}, "/api/talia/wake": {"available": False}}.get(self.path, {}))

    def do_POST(self) -> None:
        self.reply({"messages": [{"role": "assistant", "content": ANSWER}]} if self.path == "/api/chat" else {"ok": True})

    def log_message(self, *args) -> None:
        pass


def expect(what: str, ok: bool, more: str = "") -> None:
    print(f"{'ok  ' if ok else 'FAIL'} {what}" + ("" if ok else f"\n{more}"), flush=True)
    if not ok:
        sys.exit(1)


def main(exe: str) -> None:
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    exe = os.path.abspath(exe)
    server = http.server.ThreadingHTTPServer(("127.0.0.1", 0), Stand)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    address = f"http://127.0.0.1:{server.server_port}"
    folder = tempfile.mkdtemp()
    wav = os.path.join(folder, "voice.wav")
    env = {**os.environ, "APPDATA": folder, "TALIA_WAV": wav}
    env.pop("TERM", None)  # as in PowerShell: a redirected output is then in the PC's own code page

    def run(*args: str) -> tuple[int, str]:
        p = subprocess.run([exe, *args], env=env, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, timeout=LIMIT, check=False)
        return p.returncode, p.stdout.decode("cp1252", "replace")

    def spoken_to_file() -> bool:
        done = os.path.exists(wav) and os.path.getsize(wav) > 10_000
        if os.path.exists(wav):
            os.remove(wav)
        return done

    os.environ["TALIA_WAV"] = wav
    expect("Windows reads the text, its accents whole", talia_pc.windows_voice("L'été à Orléans") == "15" and spoken_to_file())

    code, out = run("pair", address, CODE)
    expect("connected with a code", code == 0 and address in out, out)
    code, out = run("--say", ANSWER)
    expect("a turn into a pipe, characters it cannot hold included, up to the voice", code == 0 and "Orl" in out and "Traceback" not in out and spoken_to_file(), out)
    p = subprocess.Popen([exe, "--say", ANSWER], env=env, creationflags=subprocess.CREATE_NEW_CONSOLE)
    expect("the same in a console of its own, up to the voice", p.wait(LIMIT) == 0 and spoken_to_file())
    console = ctypes.windll.kernel32
    was = console.GetConsoleOutputCP()
    console.SetConsoleOutputCP(850)  # a French Windows; MobaXterm reads what a program writes in the console's code page
    p = subprocess.run([exe, "--say", ANSWER], env={**env, "TERM": "xterm"}, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, timeout=LIMIT, check=False)
    out = p.stdout.decode(talia_pc.console_encoding())
    console.SetConsoleOutputCP(was)
    expect("in a terminal like MobaXterm, the accents are whole and the rest is spelled out", "C'est prêt -> l'été à Orléans >" in out and spoken_to_file(), out)
    downloads = os.path.join(folder, "downloads")  # a site can drop a « powershell.exe » beside the program: never that one
    os.mkdir(downloads)
    shutil.copy(exe, downloads)
    shutil.copy(os.path.join(os.environ["SystemRoot"], "System32", "whoami.exe"), os.path.join(downloads, "powershell.exe"))
    p = subprocess.run([os.path.join(downloads, os.path.basename(exe)), "--say", ANSWER], env=env, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, timeout=LIMIT, check=False)
    expect("a powershell.exe dropped beside the program is not the one started", spoken_to_file(), p.stdout.decode("cp1252", "replace"))
    code, out = run("--check")
    expect("--check: the assistant, the wake word's engine and the voice", all(re.search(x, out) for x in (re.escape(address), r"onnxruntime \d", r"Voice: OK")), out)
    code, out = run()
    expect("no microphone here: said in words", code == 1 and "microphone" in out.lower() and "Traceback" not in out, out)

    os.remove(os.path.join(folder, "Talia", "config.json"))
    first = os.path.join(folder, "addressed.exe")  # as TaliaPc::download serves it
    with open(exe, "rb") as f, open(first, "wb") as g:
        g.write(f.read() + talia_pc.ADDRESS_MARK + address.encode() + b"\n")
    log = os.path.join(folder, "first.txt")
    with open(log, "wb") as f:
        p = subprocess.Popen([first], env=env, stdin=subprocess.DEVNULL, stdout=f, stderr=subprocess.STDOUT)
    link, end = None, time.monotonic() + LIMIT
    while not link and time.monotonic() < end and p.poll() is None:
        time.sleep(0.5)
        with open(log, "rb") as f:
            link = re.search(re.escape(address) + r"/#talia/pc/(\d+)/([\w-]+)", f.read().decode("cp1252", "replace"))
    expect("started for the first time, it knows the address and opens the assistant", link is not None)
    with urllib.request.urlopen(f"http://127.0.0.1:{link[1]}/connect?state={link[2]}&code={CODE}", timeout=30) as r:
        expect("the page's answer connects it", "connected" in r.read().decode())
    p.wait(LIMIT)
    with open(os.path.join(folder, "Talia", "config.json"), encoding="utf-8") as f:
        expect("and it keeps the address", json.load(f)["server"] == address)


if __name__ == "__main__":
    main(sys.argv[1])
