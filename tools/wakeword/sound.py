"""The place where « Talia » is said: a room, a microphone, a distance, noise and other voices; then openWakeWord's features."""
import os
import numpy as np
import onnxruntime as ort
from voices import RATE

CLIP = int(3.4 * RATE)
STEP, FIRST_END = 0.08, 0.76 + 15 * 0.08  # seconds: between two windows, and where the first window of 16 embeddings ends
LOUDEST = 32767
QUIET = 0.4  # as often as this, nothing but the word near the microphone: the room must never be what tells « Talia » from the rest


def noise(n, rng):
    """From white to deep, sometimes with a slow swell, as a street, a fan or a car."""
    f = np.fft.rfft(rng.standard_normal(n))
    k = np.arange(len(f)) + 1.0
    x = np.fft.irfft(f / k ** rng.uniform(0, 1.2), n)
    if rng.random() < 0.4:
        x *= 1 + 0.8 * np.sin(2 * np.pi * (rng.uniform(0.1, 2) * np.arange(n) / RATE + rng.random()))
    return (x / (x.std() + 1e-9)).astype(np.float32)


def room(a, rng):
    """Said from further away: the walls answer. The direct sound keeps its place, the tail is let ring."""
    n = int(rng.uniform(0.08, 0.7) * RATE)
    echo = rng.standard_normal(n) * np.exp(-6.9 * np.arange(n) / n) * rng.uniform(0.02, 0.25)
    echo[: int(rng.uniform(0.002, 0.02) * RATE)] = 0
    echo[0] = 1.0
    size = 1 << int(np.ceil(np.log2(len(a) + n)))
    return np.fft.irfft(np.fft.rfft(a, size) * np.fft.rfft(echo, size), size)[: len(a)].astype(np.float32)


def microphone(a, rng):
    """A tilt, and a band that some microphones or hands over them leave."""
    f = np.fft.rfft(a)
    hz = np.fft.rfftfreq(len(a), 1 / RATE)
    gain = (np.maximum(hz, 50) / 1000) ** rng.uniform(-0.35, 0.35)
    if rng.random() < 0.3:
        gain = gain / (1 + (hz / rng.uniform(2500, 6000)) ** 4)
    if rng.random() < 0.4:
        gain = gain * (hz > rng.uniform(80, 350))
    return np.fft.irfft(f * gain, len(a)).astype(np.float32)


def scene(word, before, after, babble, rng, quiet=QUIET):
    """The word in 3.4 s of a place, sometimes with speech right before or after it; and when it ends, in seconds."""
    a = np.zeros(CLIP, np.float32)
    end = int(rng.uniform(2.1, 2.7) * RATE)
    word = word[-end:]
    start = end - len(word)
    level = np.abs(word).max() + 1e-9
    a[start:end] = word / level
    if before is not None:
        stop = start - int(rng.uniform(0.02, 0.6) * RATE)
        b = before[-max(0, stop):] if stop > 0 else before[:0]
        a[stop - len(b): stop] += b / (np.abs(before).max() + 1e-9) * rng.uniform(0.4, 1.1)
    if after is not None:
        go = end + int(rng.uniform(0.0, 0.5) * RATE)
        b = after[: CLIP - go]
        a[go: go + len(b)] += b / (np.abs(after).max() + 1e-9) * rng.uniform(0.5, 1.1)
    return live(a, babble, rng, quiet, (start, end)), end / RATE


def live(a, babble, rng, quiet=QUIET, said=None):
    """The same sound where someone lives: the room, the microphone, noise, other people, the level. Or, as often as « quiet »,
    close and quiet."""
    quiet = rng.random() < quiet
    if not quiet and rng.random() < 0.6:
        a = room(a, rng)
    if not quiet or rng.random() < 0.5:
        a = microphone(a, rng)
    part = a[said[0]: said[1]] if said else a
    voice = np.sqrt(np.mean(part ** 2)) + 1e-9
    a = a + noise(len(a), rng) * voice / 10 ** (rng.uniform(*((25, 65) if quiet else (2, 38))) / 20)
    if babble is not None and not quiet and rng.random() < 0.35:
        at = int(rng.integers(0, len(babble) - len(a)))
        b = babble[at: at + len(a)]
        a = a + b * voice / (np.sqrt(np.mean(b ** 2)) + 1e-9) / 10 ** (rng.uniform(4, 22) / 20)
    top = 10 ** rng.uniform(np.log10(400), np.log10(26000))
    return np.clip(a * top / (np.abs(a).max() + 1e-9), -LOUDEST, LOUDEST).astype(np.float32)


class Features:
    def __init__(self, folder, threads=1):
        o = ort.SessionOptions(); o.intra_op_num_threads = threads
        self.mel = ort.InferenceSession(os.path.join(folder, "melspectrogram.onnx"), o)
        self.emb = ort.InferenceSession(os.path.join(folder, "embedding_model.onnx"), o)

    def embeddings(self, audio):
        """One embedding every 80 ms, as openWakeWord computes them on a whole clip."""
        m = self.mel.run(None, {"input": audio.astype(np.float32)[None]})[0].reshape(-1, 32) / 10 + 2
        if len(m) < 76:
            return np.zeros((0, 96), np.float32)
        w = np.lib.stride_tricks.sliding_window_view(m, 76, axis=0)[::8].transpose(0, 2, 1)[..., None].astype(np.float32)
        return np.concatenate([self.emb.run(None, {"input_1": w[i: i + 128]})[0].reshape(-1, 96) for i in range(0, len(w), 128)])

    def windows(self, audio):
        """What the word's model reads at each 80 ms: (N, 16, 96); the first one ends at FIRST_END seconds."""
        e = self.embeddings(audio)
        return windows_of(e) if len(e) >= 16 else np.zeros((0, 16, 96), np.float32)


def windows_of(stream):
    return np.lib.stride_tricks.sliding_window_view(stream, (16, 96))[:, 0]


def ends(n):
    return FIRST_END + STEP * np.arange(n)
