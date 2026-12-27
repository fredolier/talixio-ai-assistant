#!/usr/bin/env python3
"""
Talia's ears on a PC (J4-1, 1.205.0).

The PC listens for the word « Talia » on its own microphone, then sends what you say next to your assistant, and reads
the short answer aloud. Nothing leaves the PC before the word: the sound stays in memory, 80 ms at a time, and goes
through openWakeWord's pipeline (the same models and the same steps as the Android app, served by the assistant).
Without a wake word model on the server yet, press Enter to speak.

    talia-pc                                           # listen; the first time, it opens the assistant to be connected there
    talia-pc pair                                      # connect it again, or to another assistant
    talia-pc pair https://assistant.example.com CODE   # by hand: the command Talia's screen shows (« Connect by hand »)
    talia-pc --say "qu'est-ce qui m'attend ?"          # one turn from typed text (a test, no microphone)

The PC signs in as a device of yours (Settings → Devices lists it and can sign it out); its session cookie is kept in
your profile folder (%APPDATA%\\Talia, or ~/.config/talia), readable by you only. No password is stored.

Needs: numpy, onnxruntime, sounddevice (pip install numpy onnxruntime sounddevice), or the built talia-pc.exe.
"""
from __future__ import annotations

import argparse
import array
import codecs
import ctypes
import hashlib
import hmac
import html
import http.client
import http.cookiejar
import http.server
import io
import json
import math
import os
import queue
import re
import secrets
import subprocess
import sys
import time
import traceback
import unicodedata
import urllib.error
import urllib.parse
import urllib.request
import uuid
import wave
import webbrowser

VERSION = "1.207.0"
RATE = 16000
CHUNK = 1280      # 80 ms at 16 kHz
CONTEXT = 480     # 3 × 160 samples before, as openWakeWord
WINDOW = 76
MAX_MELS = 970
MAX_FEATS = 120
FILES = ("melspectrogram.onnx", "embedding_model.onnx", "talia.onnx")
STOP_WORDS = {"stop", "arrête", "arrete", "annule", "cancel"}
ALONE = re.compile(r"(?:(?:ok|hey|hé|eh|dis)[\s,]+)?(?:talia|thalia|tahlia|talya|dalia)", re.I)  # her name and nothing else
SILENCE_WORDS = {"silence", "tais-toi", "tais toi", "chut", "be quiet", "quiet"}  # R108: « Talia, silence » stops listening until Enter

CONNECT_WAIT = 600  # seconds the assistant's page has to answer
ADDRESS_MARK = b"\nTALIXIO-ADDRESS "  # TaliaPc::MARK: the assistant writes its address at the end of the program it serves

# What a person reads, in French on a French PC; the rest of the program speaks English.
FRENCH = {
    "This PC is not connected to your assistant yet.": "Ce PC n'est pas encore connecté à votre assistant.",
    "Your assistant's address (the one you open in the browser): ": "Adresse de votre assistant (celle que vous ouvrez dans le navigateur) : ",
    "This is not an address. It looks like https://assistant.example.com": "Ce n'est pas une adresse. Elle ressemble à https://assistant.exemple.fr",
    "{address} is not a Talixio assistant.": "{address} n'est pas un assistant Talixio.",
    "Your browser opens on your assistant: sign in if it asks, then accept to connect this PC.": "Votre navigateur s'ouvre sur votre assistant : connectez-vous s'il le demande, puis acceptez de connecter ce PC.",
    "If nothing opens, copy this address into your browser:": "Si rien ne s'ouvre, copiez cette adresse dans votre navigateur :",
    "Nobody answered on the assistant's page. Start talia-pc again.": "Personne n'a répondu sur la page de l'assistant. Relancez talia-pc.",
    "Not connected: {why}": "Pas connecté : {why}",
    "This PC is connected to {address}.": "Ce PC est connecté à {address}.",
    "This PC is connected": "Ce PC est connecté",
    "You can close this page: Talia listens in her window.": "Vous pouvez fermer cette page : Talia écoute dans sa fenêtre.",
    "This PC is not connected": "Ce PC n'est pas connecté",
    "Start talia-pc again.": "Relancez talia-pc.",
    "This PC was signed out of your assistant.": "Ce PC a été déconnecté de votre assistant.",
    "This PC is not connected: start talia-pc alone, or « talia-pc pair ».": "Ce PC n'est pas connecté : lancez talia-pc seul, ou « talia-pc pair ».",
    "To connect: « talia-pc pair », or « talia-pc pair <address> <code> » with the command of Talia's screen.": "Pour connecter : « talia-pc pair », ou « talia-pc pair <adresse> <code> » avec la commande de l'écran de Talia.",
    "{address} does not answer ({why}). Check the address and the connection; to change the address: talia-pc pair": "{address} ne répond pas ({why}). Vérifiez l'adresse et la connexion ; pour changer d'adresse : talia-pc pair",
    "Error: {why}": "Erreur : {why}",
    "Press Enter to close.": "Appuyez sur Entrée pour fermer.",
    "The microphone cannot be used ({why}). Check that one is plugged in, and Windows → Settings → Privacy → Microphone.": "Le micro n'est pas utilisable ({why}). Vérifiez qu'il est branché, et Windows → Paramètres → Confidentialité → Microphone.",
    "Talia cannot be woken by her name yet: your assistant has no wake word model.": "Talia ne se réveille pas encore à son nom : votre assistant n'a pas de modèle de mot d'éveil.",
    "Press Enter, then ask your question at once, without « Talia ». ": "Appuyez sur Entrée, puis posez directement votre question, sans dire « Talia ». ",
    "Yes?": "Oui ?",
    "I did not catch that. Say it again.": "Je n'ai pas compris. Répétez.",
    "The microphone no longer sends any sound.": "Le micro n'envoie plus aucun son.",
    "● Listening for « Talia » (nothing is sent before the word). Ctrl+C to quit.": "● J'écoute « Talia » (rien n'est envoyé avant ce mot). Ctrl+C pour quitter.",
    "🎤 Speak…": "🎤 Parlez…",
    "Nothing was said.": "Rien n'a été dit.",
    "Nothing was recognised.": "Rien n'a été reconnu.",
    "Silence: I no longer listen. Press Enter to listen again.": "Silence : je n'écoute plus. Appuyez sur Entrée pour que j'écoute à nouveau.",
    "Listening again.": "J'écoute à nouveau.",
    "Stopped.": "Arrêté.",
    "No answer came back. Look in the chat: it shows the answer when it arrives, or why it failed.": "Aucune réponse n'est revenue. Regardez dans la discussion : elle montre la réponse dès qu'elle arrive, ou pourquoi elle a échoué.",
    "→ Request #{id}: confirm it with a touch on your phone (its notification) or in the app.": "→ Demande n° {id} : confirmez-la d'un toucher sur votre téléphone (sa notification) ou dans l'appli.",
    "(answered in {s} s)": "(répondu en {s} s)",
    "(answered in {s} s, first word at {first} s)": "(répondu en {s} s, premier mot à {first} s)",
    "(The voice of the server failed: {why})": "(La voix du serveur a échoué : {why})",
    "(The answer could not be read aloud: {why})": "(La réponse n'a pas pu être lue à voix haute : {why})",
    "Something unexpected stopped talia-pc: {why}": "Un problème imprévu a arrêté talia-pc : {why}",
    "The details are in {file}": "Les détails sont dans {file}",
    "Microphone": "Micro",
    "Wake word": "Mot d'éveil",
    "Voice": "Voix",
    "Assistant": "Assistant",
    "not connected": "pas connecté",
}


def language() -> str:
    """The language of this PC's screens: fr or en."""
    if sys.platform == "win32":
        return "fr" if ctypes.windll.kernel32.GetUserDefaultUILanguage() & 0x3FF == 0x0C else "en"
    return "fr" if (os.environ.get("LC_ALL") or os.environ.get("LANG") or "").startswith("fr") else "en"


def tr(text: str, **values: str) -> str:
    s = FRENCH.get(text, text) if language() == "fr" else text
    return s.format(**values) if values else s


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


def written_address() -> str:
    """The address of the assistant this program was downloaded from; empty when it carries none."""
    if not getattr(sys, "frozen", False):
        return ""
    with open(sys.executable, "rb") as f:
        f.seek(0, os.SEEK_END)
        f.seek(max(0, f.tell() - 2048))
        found = f.read().rpartition(ADDRESS_MARK)
    return tidy_address(found[2].decode("utf-8", "replace")) if found[1] else ""


def say_line(text: str) -> None:
    print(text, flush=True)


class Refused(RuntimeError):
    """The server answered with an error; code is the HTTP one."""

    def __init__(self, text: str, code: int):
        super().__init__(text)
        self.code = code


FAILURES = (RuntimeError, OSError, ValueError, http.client.HTTPException)  # the server, the network or its answer


class SignedOut(Exception):
    """The assistant no longer knows this PC: it must be connected again."""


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
                raise SignedOut from None
            raise Refused(msg or f"HTTP {e.code}", e.code) from None
        except (OSError, http.client.HTTPException) as e:
            raise RuntimeError(tr("{address} does not answer ({why}). Check the address and the connection; to change the address: talia-pc pair", address=self.server, why=str(getattr(e, "reason", None) or e))) from None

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


def to_wav(samples: bytes) -> bytes:
    buf = io.BytesIO()
    with wave.open(buf, "wb") as w:
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(RATE)
        w.writeframes(samples)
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


# The text comes in UTF-8 on stdin, never in the command; a voice of the PC's language when Windows has one. TALIA_WAV: to a
# file, for a machine without speakers (the build's own try).
WINDOWS_VOICE = """
$ErrorActionPreference = 'Stop'
$t = (New-Object IO.StreamReader([Console]::OpenStandardInput(), (New-Object Text.UTF8Encoding $false))).ReadToEnd()
Add-Type -AssemblyName System.Speech
$s = New-Object System.Speech.Synthesis.SpeechSynthesizer
if ($env:TALIA_WAV) { $s.SetOutputToWaveFile($env:TALIA_WAV) }
try { $s.SelectVoiceByHints('NotSet', 'NotSet', 0, [Globalization.CultureInfo]$env:TALIA_CULTURE) } catch { }
$s.Speak($t)
$s.Dispose()
[Console]::Out.Write($t.Length)
"""
VOICE_WAIT = 300  # seconds, for the longest answer


def windows_voice(text: str) -> str:
    """Windows reads the text aloud. Every handle is given: those of some terminals cannot be passed on (WinError 50)."""
    env = {**os.environ, "TALIA_CULTURE": "fr-FR" if language() == "fr" else "en-US"}
    # by its full path: Windows would look beside talia-pc.exe first, in the downloads
    powershell = os.path.join(os.environ["SystemRoot"], "System32", "WindowsPowerShell", "v1.0", "powershell.exe")
    done = subprocess.run([powershell, "-NoProfile", "-NonInteractive", "-Command", WINDOWS_VOICE], input=text.encode("utf-8"),
                          stdout=subprocess.PIPE, stderr=subprocess.PIPE, env=env, timeout=VOICE_WAIT, creationflags=subprocess.CREATE_NO_WINDOW, check=False)
    if done.returncode:
        raise RuntimeError(done.stderr.decode("utf-8", "replace").strip().split("\n")[0].strip() or f"powershell {done.returncode}")
    return done.stdout.decode("ascii", "replace")


def speak(api: Assistant, voice: str, text: str) -> None:
    """The server's Piper voice when one is chosen; else Windows' own voice; else the text only. Never stops the program."""
    if not text:
        return
    if voice:
        try:
            play(api.speak(voice, text))
            return
        except Exception as e:  # the PC's voice takes over, as the phone's does in the web app
            say_line(tr("(The voice of the server failed: {why})", why=str(e)))
    if sys.platform == "win32":
        try:
            windows_voice(text)
        except (OSError, RuntimeError, subprocess.SubprocessError) as e:
            say_line(tr("(The answer could not be read aloud: {why})", why=str(e)))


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
        say_line(tr("Stopped."))
        return
    t0 = time.time()
    done = api.chat(text, args.quick, args.space)
    content = answer_of(done)
    timing = done.get("timing") or {}
    if not content.strip():
        msg = tr("No answer came back. Look in the chat: it shows the answer when it arrives, or why it failed.")
        say_line(msg)
        speak(api, args.voice, msg)
        return
    say_line(content)
    confirm = next((m.get("meta", {}).get("confirm") for m in reversed(done.get("messages") or []) if m.get("role") == "assistant"), None)
    if confirm:  # R110: at the office anyone can speak; what leaves the server is confirmed with a touch, on the phone or in the app
        say_line(tr("→ Request #{id}: confirm it with a touch on your phone (its notification) or in the app.", id=str(confirm)))
    took = f"{time.time() - t0:.1f}"
    if timing.get("first_ms") is None:
        say_line(tr("(answered in {s} s)", s=took))
    else:
        say_line(tr("(answered in {s} s, first word at {first} s)", s=took, first=f"{timing['first_ms'] / 1000:.1f}"))
    speak(api, args.voice, spoken(content))


class MicrophoneLost(RuntimeError):
    """Unplugged, or taken away."""


class Microphone:
    """What the microphone hears, in pieces of 80 ms. Kept as it comes: nothing is lost while something else is being done."""

    KEPT = 375  # pieces: 30 s, the longest sentence
    LOST = 5    # seconds without a sound: unplugged

    def __init__(self) -> None:
        import sounddevice as sd
        self.pieces: queue.Queue[bytes] = queue.Queue(self.KEPT)
        self.stream = sd.RawInputStream(samplerate=RATE, channels=1, dtype="int16", blocksize=CHUNK, callback=self.heard)

    def __enter__(self) -> Microphone:
        self.stream.start()
        return self

    def __exit__(self, *_) -> None:
        self.stream.close()

    def heard(self, data, _frames, _time, _status) -> None:
        if self.pieces.full():
            try:
                self.pieces.get_nowait()
            except queue.Empty:
                pass
        self.pieces.put_nowait(bytes(data))

    def read(self) -> bytes:
        try:
            return self.pieces.get(timeout=self.LOST)
        except queue.Empty:
            raise MicrophoneLost(tr("The microphone no longer sends any sound.")) from None

    def waiting(self) -> int:
        return self.pieces.qsize()

    def drop(self) -> list[bytes]:
        """Forgets what was heard until now, and returns it."""
        out: list[bytes] = []
        while len(out) < self.KEPT:
            try:
                out.append(self.pieces.get_nowait())
            except queue.Empty:  # not counted ahead: the microphone takes pieces out too, when it is full
                break
        return out


def loudness(piece: bytes) -> float:
    samples = array.array("h", piece)
    return math.sqrt(sum(v * v for v in samples) / len(samples)) if samples else 0.0


class EndOfSpeech:
    """Finds the end of a sentence, as the Android app does (Listening.kt): a silence once the person spoke. The level that counts
    as a voice follows the noise of the place."""

    VOICE_MS = 160      # a key pressed is not a word
    SILENCE_MS = 1100
    PATIENCE_MS = 8000
    LONGEST_MS = 30000
    NOISIEST = 1600.0
    ABOVE_NOISE = 3
    NOISE_KEPT = 0.9

    def __init__(self, faintest: int, noise: float = 0.0):
        self.faintest, self.noise = faintest, min(noise, self.NOISIEST)
        self.spoke, self.quiet, self.loud, self.elapsed = False, 0, 0, 0

    def feed(self, piece: bytes) -> bool:
        """Whether the sentence is over (or none came)."""
        ms, level = len(piece) // 2 * 1000 // RATE, loudness(piece)
        self.elapsed += ms
        if level > max(self.faintest, self.noise * self.ABOVE_NOISE):
            self.loud, self.quiet = self.loud + ms, 0
            self.spoke = self.spoke or self.loud >= self.VOICE_MS
        else:
            self.loud, self.quiet = 0, self.quiet + ms
            self.noise = min(self.noise * self.NOISE_KEPT + level * (1 - self.NOISE_KEPT), self.NOISIEST)
        return self.spoke and self.quiet >= self.SILENCE_MS or self.elapsed >= (self.LONGEST_MS if self.spoke else self.PATIENCE_MS)


def record(mic: Microphone, end: EndOfSpeech) -> bytes:
    """One sentence; what was said during the signal is kept, but the signal itself is not taken for a voice."""
    out = [mic.read() for _ in range(mic.waiting())]
    while True:
        out.append(mic.read())
        if end.feed(out[-1]):
            return b"".join(out)


def question(api: Assistant, mic: Microphone, args, noise: float) -> str:
    """What the person asks, or nothing. Her name alone, or a sentence not understood, opens the microphone again."""
    again = True
    while True:
        say_line(tr("🎤 Speak…"))
        end = EndOfSpeech(args.level, noise)
        audio = record(mic, end)
        if not end.spoke:
            say_line(tr("Nothing was said."))
            return ""
        text = api.hear(to_wav(audio), args.space)
        if text and not ALONE.fullmatch(text.strip(" .!?,…")):
            return text
        if not text and not again:
            say_line(tr("Nothing was recognised."))
            return ""
        again = again and bool(text)
        reply = tr("Yes?") if text else tr("I did not catch that. Say it again.")
        say_line(reply)
        speak(api, args.voice, reply)
        mic.drop()


def listen(api: Assistant, folder: str, args) -> None:
    import sounddevice as sd
    try:
        listening(api, folder, args)
    except sd.PortAudioError as e:  # none at the start, or unplugged since
        raise RuntimeError(tr("The microphone cannot be used ({why}). Check that one is plugged in, and Windows → Settings → Privacy → Microphone.", why=str(e))) from None


def listening(api: Assistant, folder: str, args) -> None:
    m, info = models(api, folder)
    det = WakeDetector(*m) if m else None
    threshold = args.threshold or float(info.get("threshold") or 0.5)
    patience = int(info.get("patience") or 1)
    if det is None:
        say_line(tr("Talia cannot be woken by her name yet: your assistant has no wake word model."))
    with Microphone() as mic:
        while True:
            noise = 0.0
            if det is None:  # Enter is the signal: no sound that would cover the first word
                input(tr("Press Enter, then ask your question at once, without « Talia ». "))
                noise = min((loudness(p) for p in mic.drop()), default=0.0)
            else:
                say_line(tr("● Listening for « Talia » (nothing is sent before the word). Ctrl+C to quit."))
                wake(mic, det, threshold, patience)
                tone()
            try:
                text = question(api, mic, args, noise)
                if re.sub(r"^talia[ ,]*", "", text.lower().strip(" .!?,")) in SILENCE_WORDS:
                    say_line(tr("Silence: I no longer listen. Press Enter to listen again."))
                    input()
                    say_line(tr("Listening again."))
                elif text:
                    turn(api, text, args)
            except MicrophoneLost:
                raise
            except FAILURES as e:  # this turn is lost, not the next
                say_line(tr("Error: {why}", why=str(e) or type(e).__name__))
            mic.drop()  # what was heard while Talia spoke is not a new word
            if det is not None:
                det.reset()


def wake(mic: Microphone, det: WakeDetector, threshold: float, patience: int) -> None:
    """Until her name is heard, on this PC."""
    import numpy as np
    hits = 0
    while hits < patience:
        hits = hits + 1 if det.feed(np.frombuffer(mic.read(), dtype="<i2")) >= threshold else 0


class Answer(http.server.BaseHTTPRequestHandler):
    """The assistant's page comes back here, on this PC only, with the one-use code the person agreed to give."""

    timeout = 5  # a browser that connects ahead and says nothing

    def do_GET(self) -> None:
        u = urllib.parse.urlsplit(self.path)
        q = dict(urllib.parse.parse_qsl(u.query))
        if u.path != "/connect" or not hmac.compare_digest(q.get("state", "").encode(), self.server.state.encode()):
            self.send_error(404)
            return
        try:
            self.server.api.pair(q.get("code", ""))
            self.server.paired = True
            title, text = tr("This PC is connected"), tr("You can close this page: Talia listens in her window.")
        except RuntimeError as e:
            self.server.failed = str(e)
            title, text = tr("This PC is not connected"), f"{e} {tr('Start talia-pc again.')}"
        page = ("<!doctype html><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width\"><title>Talia</title>"
                "<body style=\"font:16px system-ui,sans-serif;max-width:30em;margin:4em auto;padding:0 1em\">"
                f"<h1>{html.escape(title)}</h1><p>{html.escape(text)}</p>").encode()
        self.send_response(200)
        self.send_header("Content-Type", "text/html; charset=utf-8")
        self.send_header("Content-Length", str(len(page)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(page)

    def log_message(self, *args) -> None:
        """Nothing in the window: the address holds the code."""


def find_assistant(folder: str, address: str) -> Assistant:
    """The assistant at this address, or at the one typed when it is not known or wrong."""
    while True:
        if address:
            api = Assistant(address, folder)
            try:
                if api.recognised():
                    return api
                say_line(tr("{address} is not a Talixio assistant.", address=address))
            except RuntimeError as e:
                say_line(str(e))
        address = tidy_address(input(tr("Your assistant's address (the one you open in the browser): ")))
        if not re.match(r"^https?://[^/]", address):
            say_line(tr("This is not an address. It looks like https://assistant.example.com"))
            address = ""


def connect(folder: str, address: str) -> Assistant | None:
    """Connects this PC with nothing to copy: the assistant opens in the browser, asks, and gives the code back here."""
    api = find_assistant(folder, address)
    with http.server.HTTPServer(("127.0.0.1", 0), Answer) as back:
        back.api, back.state, back.paired, back.failed, back.timeout = api, secrets.token_urlsafe(24), False, "", 1
        url = f"{api.server}/#talia/pc/{back.server_port}/{back.state}"
        say_line(tr("Your browser opens on your assistant: sign in if it asks, then accept to connect this PC."))
        say_line(tr("If nothing opens, copy this address into your browser:") + "\n  " + url)
        webbrowser.open(url)
        end = time.monotonic() + CONNECT_WAIT
        while not back.paired and not back.failed and time.monotonic() < end:
            back.handle_request()
    if back.paired:
        return api
    say_line(tr("Not connected: {why}", why=back.failed) if back.failed else tr("Nobody answered on the assistant's page. Start talia-pc again."))
    return None


def pair_by_hand(folder: str, address: str, code: str) -> Assistant | None:
    api = Assistant(address, folder)
    try:
        if not api.recognised():  # before the code is sent: it is for the assistant only
            say_line(tr("{address} is not a Talixio assistant.", address=api.server))
            return None
        api.pair(code)
    except RuntimeError as e:
        say_line(tr("Not connected: {why}", why=str(e)))
        return None
    return api


def check(api: Assistant | None) -> int:
    """« --check »: what listening and answering need on this PC, one line each."""
    def assistant() -> str:
        if not api:
            raise RuntimeError(tr("not connected"))
        return f"{api.server} ({api.json('GET', 'api/status').get('version')})"

    def microphone() -> str:
        import sounddevice as sd
        return sd.query_devices(kind="input")["name"]

    def wake() -> str:
        import onnxruntime
        return f"onnxruntime {onnxruntime.__version__}"

    def voice() -> str:
        if sys.platform == "win32":
            windows_voice("Talia")
        return "OK"

    bad = 0
    for label, look in (("Assistant", assistant), ("Microphone", microphone), ("Wake word", wake), ("Voice", voice)):
        try:
            say_line(f"✓ {tr(label)}: {look()}")
        except Exception as e:  # each line on its own: the next ones still count
            bad = 1
            say_line(f"✗ {tr(label)}: {e or type(e).__name__}")
    return bad


def own_window() -> bool:
    """Started by a double click: the window closes with the program (the one-file program is two processes)."""
    if sys.platform != "win32" or not getattr(sys, "frozen", False):
        return False
    return 0 < ctypes.windll.kernel32.GetConsoleProcessList((ctypes.c_uint * 8)(), 8) <= 2


def main(argv=None) -> int:
    folder = home()
    cfg_path = os.path.join(folder, "config.json")
    cfg = json.load(open(cfg_path)) if os.path.exists(cfg_path) else {}
    p = argparse.ArgumentParser(prog="talia-pc", description="Talia's ears on this PC: the wake word « Talia », then your assistant answers aloud.")
    p.add_argument("command", nargs="?", choices=["listen", "pair"], default="listen")
    p.add_argument("rest", nargs="*", help="pair: the assistant's address and the code (without them, the assistant's page is opened)")
    p.add_argument("--say", help="one turn from this text (no microphone)")
    p.add_argument("--voice", default=cfg.get("voice", ""), help="a Piper voice of the server (e.g. fr_FR-siwis-medium); empty: this PC's voice")
    p.add_argument("--quick", action="store_true", default=cfg.get("quick", False), help="quick answers: the fast model")
    p.add_argument("--space", type=int, default=cfg.get("space", 0), help="the space to talk in (its number)")
    p.add_argument("--threshold", type=float, default=0.0, help="the wake word's threshold (the server's when not given)")
    p.add_argument("--level", type=int, default=cfg.get("level", 330), help="the faintest level that counts as speaking (0–32767); it rises with the noise of the place")
    p.add_argument("--check", action="store_true", help="what works on this PC: the assistant, the microphone, the wake word, the voice")
    p.add_argument("--version", action="version", version=VERSION)
    a = p.parse_args(argv)

    def keep(api: Assistant | None) -> Assistant | None:
        if api:
            cfg["server"] = api.server
            with open(cfg_path, "w") as f:
                json.dump(cfg, f)
            say_line(tr("This PC is connected to {address}.", address=api.server))
        return api

    if a.command == "pair":
        if len(a.rest) == 1 and "#pair=" in a.rest[0]:  # the address the QR code holds
            a.rest = a.rest[0].split("#pair=", 1)
        if len(a.rest) > 2 or (len(a.rest) == 2 and not re.match(r"^https?://[^/]", tidy_address(a.rest[0]))):
            say_line(tr("To connect: « talia-pc pair », or « talia-pc pair <address> <code> » with the command of Talia's screen."))
            return 2
        if len(a.rest) == 2:
            return 0 if keep(pair_by_hand(folder, tidy_address(a.rest[0]), a.rest[1])) else 1
        if not keep(connect(folder, tidy_address(a.rest[0]) if a.rest else written_address())):
            return 1
    api = Assistant(cfg["server"], folder) if cfg.get("server") else None
    if a.check:
        return check(api)
    if a.say:
        if not api:
            say_line(tr("This PC is not connected: start talia-pc alone, or « talia-pc pair »."))
            return 1
        try:
            turn(api, a.say, a)
        except SignedOut:
            say_line(tr("This PC was signed out of your assistant.") + " " + tr("This PC is not connected: start talia-pc alone, or « talia-pc pair »."))
            return 1
        finally:
            api.save()
        return 0
    while True:
        if not api:
            say_line(tr("This PC is not connected to your assistant yet."))
            api = keep(connect(folder, cfg.get("server") or written_address()))
            if not api:
                return 1
        try:
            listen(api, folder, a)
        except SignedOut:
            say_line(tr("This PC was signed out of your assistant."))
            api = None
        finally:
            if api:
                api.save()


def keep_trace() -> str:
    path = os.path.join(home(), "talia-pc.log")
    with open(path, "w", encoding="utf-8") as f:
        traceback.print_exc(file=f)
    return path


# What a terminal without these characters shows instead: MobaXterm's and Git Bash's read the console's old code page.
PLAIN = {"→": "->", "…": "...", "‘": "'", "“": '"', "”": '"', "–": "-", "—": "-", "œ": "oe", "Œ": "OE", "€": "EUR", "✓": "OK", "✗": "X",
         "\u202f": " ", "🎤": ">"}


def plainer(e: UnicodeError) -> tuple[str, int]:
    """An encoding's error handler: the nearest thing the terminal can show, else « ? »."""
    if not isinstance(e, UnicodeEncodeError):
        raise e
    out = ""
    for c in e.object[e.start:e.end]:
        s = PLAIN.get(c) or unicodedata.normalize("NFKD", c).encode("ascii", "ignore").decode("ascii")
        out += s or "?"
    return out, e.end


def console_encoding() -> str:
    """The code page of the console a program of Windows writes in: such a terminal turns it into its own characters."""
    page = ctypes.windll.kernel32.GetConsoleOutputCP() or ctypes.windll.kernel32.GetOEMCP()
    name = "utf-8" if page == 65001 else f"cp{page}"
    try:
        return codecs.lookup(name).name
    except LookupError:
        return "ascii"


def run() -> int:
    """main(), with what a person reads when it stops, in a window that stays open until they have read it."""
    if not sys.stdout.isatty() and sys.platform == "win32" and os.environ.get("TERM"):
        sys.stdout.reconfigure(encoding=console_encoding())  # a terminal of another kind (MobaXterm, Git Bash)
    codecs.register_error("plainer", plainer)
    sys.stdout.reconfigure(errors="plainer")
    try:
        code = main()
    except KeyboardInterrupt:
        return 0
    except EOFError:  # nobody to type
        code = 1
    except FAILURES as e:
        say_line(tr("Error: {why}", why=str(e) or type(e).__name__))
        code = 1
    except Exception as e:  # no raw traceback in front of the person
        say_line(tr("Something unexpected stopped talia-pc: {why}", why=f"{type(e).__name__}: {e}"))
        say_line(tr("The details are in {file}", file=keep_trace()))
        code = 1
    if code and own_window():
        input(tr("Press Enter to close."))
    return code


if __name__ == "__main__":
    sys.exit(run())
