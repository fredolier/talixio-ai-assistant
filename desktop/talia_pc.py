#!/usr/bin/env python3
"""
Talia's ears on a PC (J4-1, 1.205.0).

The PC listens for the word « Talia » on its own microphone, then sends what you say next to your assistant, and reads
the short answer aloud. Nothing leaves the PC before the word: the sound stays in memory, 80 ms at a time, and goes
through openWakeWord's pipeline (the same models and the same steps as the Android app, served by the assistant).
Without a wake word model on the server yet, press Enter to speak.

    talia-pc pair https://assistant.example.com CODE   # once: the command Settings → Devices → « Connect a phone » shows
    talia-pc                                           # listen
    talia-pc --say "qu'est-ce qui m'attend ?"          # one turn from typed text (a test, no microphone)

The PC signs in as a device of yours (Settings → Devices lists it and can sign it out); its session cookie is kept in
your profile folder (%APPDATA%\\Talia, or ~/.config/talia), readable by you only. No password is stored.

Needs: numpy, onnxruntime, sounddevice (pip install numpy onnxruntime sounddevice), or the built talia-pc.exe.
"""
from __future__ import annotations

import argparse
import hashlib
import http.client
import http.cookiejar
import io
import json
import os
import re
import subprocess
import sys
import time
import urllib.error
import urllib.request
import uuid
import wave

VERSION = "1.207.0"
RATE = 16000
CHUNK = 1280      # 80 ms at 16 kHz
CONTEXT = 480     # 3 × 160 samples before, as openWakeWord
WINDOW = 76
MAX_MELS = 970
MAX_FEATS = 120
FILES = ("melspectrogram.onnx", "embedding_model.onnx", "talia.onnx")
STOP_WORDS = {"stop", "arrête", "arrete", "annule", "cancel"}
SILENCE_WORDS = {"silence", "tais-toi", "tais toi", "chut", "be quiet", "quiet"}  # R108: « Talia, silence » stops listening until Enter


def home() -> str:
    base = os.environ.get("APPDATA") or os.path.join(os.path.expanduser("~"), ".config")
    d = os.path.join(base, "Talia" if os.environ.get("APPDATA") else "talia")
    os.makedirs(d, mode=0o700, exist_ok=True)
    return d


def tidy_address(typed: str) -> str:
    """« assistant.example.com/me/#talia » → « https://assistant.example.com/me »"""
    s = typed.strip()
    if "://" not in s:
        s = "https://" + s
    return re.split(r"[?#]", s, maxsplit=1)[0].rstrip("/")


def say_line(text: str) -> None:
    print(text, flush=True)


class Refused(RuntimeError):
    """The server answered with an error; code is the HTTP one."""

    def __init__(self, text: str, code: int):
        super().__init__(text)
        self.code = code


class Assistant:
    """The assistant's web API, signed in as a paired device (its session cookie)."""

    def __init__(self, server: str, folder: str):
        self.server = server.rstrip("/")
        self.jar_path = os.path.join(folder, "cookies.txt")
        self.jar = http.cookiejar.MozillaCookieJar(self.jar_path)
        if os.path.exists(self.jar_path):
            self.jar.load(ignore_discard=True, ignore_expires=True)
        self.http = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))

    def save(self) -> None:
        self.jar.save(ignore_discard=True, ignore_expires=True)
        try:
            os.chmod(self.jar_path, 0o600)
        except OSError:
            pass

    def request(self, method: str, path: str, body: bytes | None = None, ctype: str = "application/json", accept: str = "application/json", timeout: int = 120):
        req = urllib.request.Request(self.server + "/" + path.lstrip("/"), data=body, method=method,
                                     headers={"X-Talixio": "1", "Accept": accept, "User-Agent": f"Talia-PC/{VERSION}", **({"Content-Type": ctype} if body is not None else {})})
        try:
            return self.http.open(req, timeout=timeout)
        except urllib.error.HTTPError as e:  # it answered, with a refusal
            try:
                msg = json.loads(e.read().decode("utf-8", "replace")).get("error", "")
            except Exception:
                msg = ""
            if e.code == 401 and path != "api/pair":
                raise SystemExit("Not signed in (or signed out): pair this PC again with « talia-pc pair <address> <code> ».")
            raise Refused(msg or f"HTTP {e.code}", e.code) from None
        except (OSError, http.client.HTTPException) as e:
            raise RuntimeError(f"{self.server} does not answer ({getattr(e, 'reason', None) or e}). Check the connection; if the address is wrong, change it: talia-pc pair <address> <code>") from None

    def recognised(self) -> bool:
        """A Talixio assistant answers at this address (its manifest says so); nothing of the person's is sent."""
        try:
            m = self.json("GET", "manifest.json")
        except ValueError:  # a page, not JSON
            return False
        except Refused as e:
            if e.code >= 500:  # a server that restarts, say
                raise
            return False
        return isinstance(m, dict) and "talixio" in m

    def json(self, method: str, path: str, data: dict | None = None):
        with self.request(method, path, None if data is None else json.dumps(data).encode()) as r:
            return json.loads(r.read().decode("utf-8") or "{}")

    def pair(self, code: str) -> None:
        self.json("POST", "api/pair", {"token": code.strip()})
        self.save()

    def hear(self, wav: bytes, space: int = 0) -> str:
        """The sentence, transcribed by the assistant (the audio is not kept there)."""
        b = uuid.uuid4().hex
        body = (f"--{b}\r\nContent-Disposition: form-data; name=\"space\"\r\n\r\n{space}\r\n"
                f"--{b}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"talia-pc.wav\"\r\nContent-Type: audio/wav\r\n\r\n").encode() + wav + f"\r\n--{b}--\r\n".encode()
        with self.request("POST", "api/talia/hear", body, f"multipart/form-data; boundary={b}") as r:
            return (json.loads(r.read().decode("utf-8")).get("text") or "").strip()

    def chat(self, text: str, quick: bool, space: int = 0) -> dict:
        """A spoken turn, streamed; the final answer (its messages) once done."""
        data = {"text": text, "voice": True, "stream": True, "space": space, **({"tier": "fast"} if quick else {})}
        with self.request("POST", "api/chat", json.dumps(data).encode(), accept="text/event-stream", timeout=600) as r:
            if "application/json" in (r.headers.get("Content-Type") or ""):
                return json.loads(r.read().decode("utf-8"))
            return read_stream(r)

    def speak(self, voice: str, text: str) -> bytes:
        with self.request("POST", "api/talia/say", json.dumps({"voice": voice, "text": text}).encode(), accept="audio/wav") as r:
            return r.read()

    def download(self, path: str) -> bytes:
        with self.request("GET", path, accept="application/octet-stream", timeout=300) as r:
            return r.read()


def read_stream(r) -> dict:
    """Server-sent events: text, tool, done, fail. Returns the done event's data."""
    event, done = None, None
    for raw in r:
        line = raw.decode("utf-8", "replace").rstrip("\r\n")
        if line.startswith("event: "):
            event = line[7:]
        elif line.startswith("data: ") and event:
            d = json.loads(line[6:])
            if event == "done":
                done = d
            elif event == "fail":
                raise RuntimeError(d.get("error") or "the answer failed")
        elif line == "":
            event = None
    if done is None:
        raise RuntimeError("The connection was cut before the answer: it will show in the chat when ready.")
    return done


def answer_of(done: dict) -> str:
    for m in reversed(done.get("messages") or []):
        if m.get("role") == "assistant":
            return str(m.get("content") or "")
    return ""


def spoken(content: str) -> str:
    """What is said aloud: the part before « --- », without Markdown marks, cards or links' addresses."""
    s = re.split(r"\n-{3,}\s*\n", content, maxsplit=1)[0]
    s = re.sub(r"```.*?```", " ", s, flags=re.S)
    s = re.sub(r"\[([^\]]+)\]\([^)]+\)", r"\1", s)
    s = re.sub(r"[*_`#>|]", "", s)
    return re.sub(r"\s+", " ", s).strip()


def to_wav(samples) -> bytes:
    buf = io.BytesIO()
    with wave.open(buf, "wb") as w:
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(RATE)
        w.writeframes(samples.astype("<i2").tobytes())
    return buf.getvalue()


class WakeDetector:
    """openWakeWord's streaming pipeline, step for step as the Android app's (WakeDetector.kt) and its Python code."""

    def __init__(self, mel: bytes, emb: bytes, word: bytes):
        import numpy as np
        import onnxruntime as ort
        self.np = np
        o = ort.SessionOptions()
        o.intra_op_num_threads = 1
        self.mel = ort.InferenceSession(mel, o, providers=["CPUExecutionProvider"])
        self.emb = ort.InferenceSession(emb, o, providers=["CPUExecutionProvider"])
        self.word = ort.InferenceSession(word, o, providers=["CPUExecutionProvider"])
        shape = self.word.get_inputs()[0].shape
        self.frames = shape[1] if len(shape) > 1 and isinstance(shape[1], int) and shape[1] > 0 else 16
        self.reset()

    def reset(self) -> None:
        np = self.np
        self.raw = np.zeros(0, dtype=np.float32)
        self.mels = [np.ones(32, dtype=np.float32) for _ in range(WINDOW)]
        self.feats: list = []
        self.fed = 0

    def feed(self, chunk) -> float:
        np = self.np
        assert len(chunk) == CHUNK
        self.raw = np.concatenate([self.raw[-CONTEXT:], chunk.astype(np.float32)])
        m = self.mel.run(None, {self.mel.get_inputs()[0].name: self.raw[None, :]})[0]
        for row in np.asarray(m, dtype=np.float32).reshape(-1, 32):
            self.mels.append(row / 10 + 2)
        del self.mels[:-MAX_MELS]
        win = np.stack(self.mels[-WINDOW:])[None, :, :, None]
        e = self.emb.run(None, {self.emb.get_inputs()[0].name: win})[0]
        self.feats.append(np.asarray(e, dtype=np.float32).reshape(-1)[:96])
        del self.feats[:-MAX_FEATS]
        self.fed += 1
        if len(self.feats) < self.frames or self.fed <= 5:
            return 0.0
        x = np.stack(self.feats[-self.frames:])[None, :, :]
        return float(np.asarray(self.word.run(None, {self.word.get_inputs()[0].name: x})[0]).reshape(-1)[0])


def models(api: Assistant, folder: str):
    """The wake word's models from the assistant, kept by their sha256; None when the server has none yet."""
    info = api.json("GET", "api/talia/wake")
    if not info.get("available"):
        return None, info
    d = os.path.join(folder, "models")
    os.makedirs(d, exist_ok=True)
    out = []
    for name in FILES:
        sha = (info.get("files") or {}).get(name, {}).get("sha256", "")
        if not re.fullmatch(r"[0-9a-f]{64}", sha):
            return None, info
        p = os.path.join(d, name)
        b = open(p, "rb").read() if os.path.exists(p) else b""
        if hashlib.sha256(b).hexdigest() != sha:
            b = api.download("api/talia/wake/" + name)
            if hashlib.sha256(b).hexdigest() != sha:
                raise RuntimeError(f"{name}: not the file the server describes (sha256)")
            with open(p, "wb") as f:
                f.write(b)
        out.append(b)
    return out, info


def play(wav: bytes) -> None:
    import numpy as np
    import sounddevice as sd
    with wave.open(io.BytesIO(wav)) as w:
        rate, n = w.getframerate(), w.getnchannels()
        a = np.frombuffer(w.readframes(w.getnframes()), dtype="<i2")
    sd.play(a.reshape(-1, n) if n > 1 else a, rate)
    sd.wait()


def speak(api: Assistant, voice: str, text: str) -> None:
    """The server's Piper voice when one is chosen; else Windows' own voice; else the text only."""
    if not text:
        return
    if voice:
        try:
            play(api.speak(voice, text))
            return
        except Exception as e:  # the PC's voice takes over, as the phone's does in the web app
            say_line(f"(server voice failed: {e})")
    if sys.platform == "win32":
        ps = "Add-Type -AssemblyName System.Speech; $s = New-Object System.Speech.Synthesis.SpeechSynthesizer; $s.Speak([Console]::In.ReadToEnd())"
        subprocess.run(["powershell", "-NoProfile", "-Command", ps], input=text.encode("utf-8"), check=False)  # the text on stdin, never in the command


def tone(freq: float = 880, ms: int = 120) -> None:
    try:
        import numpy as np
        import sounddevice as sd
        t = np.arange(int(RATE * ms / 1000)) / RATE
        sd.play((0.2 * np.sin(2 * np.pi * freq * t)).astype(np.float32), RATE)
        sd.wait()
    except Exception:
        pass


def turn(api: Assistant, text: str, args) -> None:
    """One spoken turn: the sentence to the assistant, the short answer said aloud, the details on screen."""
    say_line(f"« {text} »")
    if text.lower().strip(" .!?,") in STOP_WORDS:
        api.json("POST", "api/talia/stop", {})
        say_line("Stopped.")
        return
    t0 = time.time()
    done = api.chat(text, args.quick, args.space)
    content = answer_of(done)
    timing = done.get("timing") or {}
    if not content.strip():
        msg = "No answer came back. Look in the chat: it shows the answer when it arrives, or why it failed."
        say_line(msg)
        speak(api, args.voice, msg)
        return
    say_line(content)
    confirm = next((m.get("meta", {}).get("confirm") for m in reversed(done.get("messages") or []) if m.get("role") == "assistant"), None)
    if confirm:  # R110: at the office anyone can speak; what leaves the server is confirmed with a touch, on the phone or in the app
        say_line(f"→ Request #{confirm}: confirm it with a touch on your phone (its notification) or in the app.")
    say_line(f"(answered in {time.time() - t0:.1f} s" + (f", first word at {timing['first_ms'] / 1000:.1f} s" if timing.get("first_ms") is not None else "") + ")")
    speak(api, args.voice, spoken(content))


def record(stream, level: int):
    """After the word: until 1.1 s of silence once you spoke, 8 s if you say nothing, 30 s at most."""
    import numpy as np
    out, spoke, quiet, start = [], False, 0, time.time()
    while True:
        a, _ = stream.read(CHUNK)
        a = a.reshape(-1)
        out.append(a.copy())
        loud = float(np.sqrt(np.mean(a.astype(np.float32) ** 2))) > level
        spoke = spoke or loud
        quiet = 0 if loud else quiet + 80
        el = time.time() - start
        if (spoke and quiet >= 1100) or el > 30 or (not spoke and el > 8):
            return np.concatenate(out), spoke


def listen(api: Assistant, folder: str, args) -> None:
    import numpy as np
    import sounddevice as sd
    m, info = models(api, folder)
    det = WakeDetector(*m) if m else None
    threshold = args.threshold or float(info.get("threshold") or 0.5)
    patience = int(info.get("patience") or 1)
    with sd.InputStream(samplerate=RATE, channels=1, dtype="int16", blocksize=CHUNK) as stream:
        while True:
            if det is None:
                input("No wake word model on the server yet: press Enter, then speak. ")
            else:
                say_line(f"● Listening for « Talia » (nothing is sent before the word). Threshold {threshold}, Ctrl+C to quit.")
                hits = 0
                while True:
                    a, _ = stream.read(CHUNK)
                    hits = hits + 1 if det.feed(a.reshape(-1)) >= threshold else 0
                    if hits >= patience:
                        break
            tone()
            say_line("🎤 Speak…")
            audio, spoke = record(stream, args.level)
            if not spoke:
                say_line("Nothing was said.")
            else:
                try:
                    text = api.hear(to_wav(audio), args.space)
                    if not text:
                        say_line("Nothing was recognised.")
                    elif re.sub(r"^talia[ ,]*", "", text.lower().strip(" .!?,")) in SILENCE_WORDS:
                        say_line("Silence: I no longer listen. Press Enter to listen again.")
                        input()
                        say_line("Listening again.")
                    else:
                        turn(api, text, args)
                except RuntimeError as e:
                    say_line(f"Error: {e}")
            stream.read(stream.read_available or 0)  # what was heard while Talia spoke is not a new word
            if det is not None:
                det.reset()


def main(argv=None) -> int:
    folder = home()
    cfg_path = os.path.join(folder, "config.json")
    cfg = json.load(open(cfg_path)) if os.path.exists(cfg_path) else {}
    p = argparse.ArgumentParser(prog="talia-pc", description="Talia's ears on this PC: the wake word « Talia », then your assistant answers aloud.")
    p.add_argument("command", nargs="?", choices=["listen", "pair"], default="listen")
    p.add_argument("rest", nargs="*", help="pair: the assistant's address and the code")
    p.add_argument("--say", help="one turn from this text (no microphone)")
    p.add_argument("--voice", default=cfg.get("voice", ""), help="a Piper voice of the server (e.g. fr_FR-siwis-medium); empty: this PC's voice")
    p.add_argument("--quick", action="store_true", default=cfg.get("quick", False), help="quick answers: the fast model")
    p.add_argument("--space", type=int, default=cfg.get("space", 0), help="the space to talk in (its number)")
    p.add_argument("--threshold", type=float, default=0.0, help="the wake word's threshold (the server's when not given)")
    p.add_argument("--level", type=int, default=cfg.get("level", 1500), help="the voice level that counts as speaking (0–32767)")
    p.add_argument("--version", action="version", version=VERSION)
    a = p.parse_args(argv)
    if a.command == "pair":
        if len(a.rest) == 1 and "#pair=" in a.rest[0]:  # the address the QR code holds
            a.rest = a.rest[0].split("#pair=", 1)
        if len(a.rest) != 2 or not re.match(r"^https?://[^/]", tidy_address(a.rest[0])):
            p.error("pair <address> <code>: the command Settings → Devices → « Connect a phone » shows")
        api = Assistant(tidy_address(a.rest[0]), folder)
        try:
            if not api.recognised():  # before the code is sent: it is for the assistant only
                say_line(f"Not paired: {api.server} is not a Talixio assistant. Copy the whole command from « Connect this PC ».")
                return 1
            api.pair(a.rest[1])
        except RuntimeError as e:
            say_line(f"Not paired: {e}")
            return 1
        cfg["server"] = api.server
        with open(cfg_path, "w") as f:
            json.dump(cfg, f)
        say_line(f"This PC is signed in to {api.server} (Settings → Devices lists it). Now run: talia-pc")
        return 0
    if not cfg.get("server"):
        p.error("pair this PC first: talia-pc pair <address> <code>")
    api = Assistant(cfg["server"], folder)
    try:
        if a.say:
            turn(api, a.say, a)
        else:
            listen(api, folder, a)
    except KeyboardInterrupt:
        pass
    except RuntimeError as e:
        say_line(f"Error: {e}")
        return 1
    finally:
        api.save()
    return 0


if __name__ == "__main__":
    sys.exit(main())
