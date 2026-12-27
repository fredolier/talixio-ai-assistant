"""
The training clips, made by several processes and kept as files of a few hundred: a run that is stopped goes on from there.
The speakers of the measures are never heard in the training.
"""
import os, time
from multiprocessing import get_context
import numpy as np
from sound import LOUDEST, QUIET, Features, ends, live, noise, scene
from voices import RATE, SENTENCES_EN, SENTENCES_FR, Voices, close_to_talia, talia

HELD_OUT = 0.15
PER_FILE = 250
SHORTEST_WORD, LONGEST_WORD = 0.3, 1.1  # seconds: shorter, nobody calls someone that fast; longer, the voice rambles (some of Piper's do on a single word)
FRENCH_SHARE = 0.25
TRAINING_QUIET = 0.25  # less often near and quiet than in the measures: noise is what is hard
SENTENCES, NEW_SENTENCE = 120, 0.1
READERS = 0.6  # how often the words around are a real reader's
HEARD_AFTER = (0.0, 0.8)  # seconds after the word's end when the phone must have it


def split(speakers, seed):
    """Who trains, who measures; the French voices of a single speaker always train (there is one)."""
    many = [s for s in speakers if sum(o.model == s.model for o in speakers) > 1]
    order = np.random.default_rng(seed).permutation(len(many))
    held = {many[i] for i in order[: int(len(many) * HELD_OUT)]}
    return [s for s in speakers if s not in held], sorted(held)


class Maker:
    def __init__(self, voices, features, readers, held_out, seed):
        self.voices, self.features, self.seed = Voices(voices), Features(features), seed
        train, held = split(self.voices.speakers, seed)
        self.held_out, self.quiet = held_out, QUIET if held_out else TRAINING_QUIET
        # the few French voices speak often; the English ones are given the French sounds
        self.french = [s for s in (held if held_out else train) if s.model.startswith("fr")]
        self.other = [s for s in (held if held_out else train) if not s.model.startswith("fr")]
        rng = np.random.default_rng([seed, int(held_out), len(KINDS)])
        self.sentences = [s for s in (self.sentence(rng) for _ in range(SENTENCES)) if s is not None]  # said around the word, and further away
        # what is said before and after the word is mostly said by real people, as what the word is told from
        self.readers = np.load(os.path.join(readers, "held_readers.npy" if held_out else "readers.npy"), mmap_mode="r")
        self.babble = self.speech(rng, 60)

    def someone(self, rng):
        who = self.french if rng.random() < FRENCH_SHARE and self.french else self.other
        return who[int(rng.integers(0, len(who)))]

    def sentence(self, rng):
        who = self.someone(rng)
        french = who.model.startswith("fr") or rng.random() < 0.5
        text = str(rng.choice(SENTENCES_FR if french else SENTENCES_EN))
        return self.voices.say(who, self.voices.phonemes(text, "fr" if french else "en-us"), rng)

    def any_sentence(self, rng):
        """Four seconds of a real reader; or a synthetic one: already said, or now and then new."""
        if rng.random() < READERS:
            return np.asarray(self.readers[int(rng.integers(0, len(self.readers)))], np.float32) / LOUDEST
        new = self.sentence(rng) if rng.random() < NEW_SENTENCE else None
        return new if new is not None else self.sentences[int(rng.integers(0, len(self.sentences)))]

    def speech(self, rng, seconds):
        parts, n = [], 0
        while n < seconds * RATE:
            s = self.any_sentence(rng)
            gap = np.zeros(int(rng.uniform(0.05, 0.8) * RATE), np.float32)
            parts += [s / (np.abs(s).max() + 1e-9) * rng.uniform(0.4, 1), gap]; n += len(s) + len(gap)
        return np.concatenate(parts)[: int(seconds * RATE)]

    def around(self, word, rng):
        """The word where someone lives; often with other words before it, or right after it."""
        return scene(word, self.any_sentence(rng) if rng.random() < 0.3 else None, self.any_sentence(rng) if rng.random() < 0.4 else None, self.babble, rng, self.quiet)

    def make(self, kind, number):
        """One file: windows (N, 16, 96) and, for the measures, the clip each comes from."""
        rng = np.random.default_rng([self.seed, int(self.held_out), KINDS.index(kind), number])
        x, clip = [], []
        if kind == "speech":
            for i in range(PER_FILE // 25):
                a = self.speech(rng, 30)
                w = self.features.windows(live(a, self.babble, rng, self.quiet) if rng.random() < 0.8 else a * rng.uniform(1000, 25000))
                x.append(w); clip += [i] * len(w)
        elif kind == "noise":
            for i in range(PER_FILE):
                w = self.features.windows(np.clip(noise(3 * RATE, rng) * rng.uniform(3, 4000), -32767, 32767))[::4]
                x.append(w); clip += [i] * len(w)
        else:
            i = 0
            while i < PER_FILE:
                who = self.someone(rng)
                word = self.voices.say(who, talia(rng) if kind == "talia" else close_to_talia(rng), rng)
                if word is None or not SHORTEST_WORD < len(word) / RATE < LONGEST_WORD:
                    continue
                for _ in range(1 if self.held_out else 2):  # the same word in two places
                    a, end = self.around(word, rng)
                    w = self.features.windows(a)
                    if not self.held_out:
                        t = ends(len(w)) - end
                        w = w[(t >= HEARD_AFTER[0]) & (t <= HEARD_AFTER[1])]
                    x.append(w); clip += [i] * len(w)
                    i += 1
        return np.concatenate(x).astype(np.float16), np.array(clip, np.int32)


KINDS = ["talia", "close", "speech", "noise"]
_maker = None


def _start(*how):
    global _maker
    _maker = Maker(*how)


def _file(job):
    kind, number, path = job
    x, clip = _maker.make(kind, number)
    with open(path + ".part", "wb") as f:
        np.savez(f, x=x, clip=clip)
    os.replace(path + ".part", path)
    return path


def made(folder, voices, features, readers, held_out, seed, wanted, workers):
    """The files of each kind, {kind: [paths]}, the missing ones made now. wanted: {kind: how many clips}."""
    os.makedirs(folder, exist_ok=True)
    side = "held" if held_out else "train"
    files = {k: [os.path.join(folder, f"{side}-{k}-{i}.npz") for i in range(max(1, round(n / PER_FILE)))] for k, n in wanted.items()}
    jobs = [(k, i, p) for k, paths in files.items() for i, p in enumerate(paths) if not os.path.exists(p)]
    t = time.time()
    with get_context("spawn").Pool(workers, _start, (voices, features, readers, held_out, seed)) as pool:
        for n, _ in enumerate(pool.imap_unordered(_file, jobs), 1):
            if n % 10 == 0 or n == len(jobs):
                print(f"  {side}: {n} of {len(jobs)} files in {time.time() - t:.0f} s", flush=True)
    return files


def load(paths):
    xs, clips, at = [], [], 0
    for p in paths:
        d = np.load(p)
        xs.append(d["x"]); clips.append(d["clip"] + at); at += PER_FILE
    return np.concatenate(xs), np.concatenate(clips)
