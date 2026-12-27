#!/usr/bin/env python3
"""
Real speech that never says « Talia », as openWakeWord's features: people reading aloud in French (Multilingual LibriSpeech,
CC BY 4.0) and in English (LibriSpeech, CC BY 4.0), from LibriVox. It teaches the wake word what a home hears all day; the French
« test » speakers, whom the training never hears, measure it.

    python3 tools/wakeword/fetch_speech.py --features DIR --out DIR [--shards 2]

Writes speech.npy (N, 96), one embedding every 80 ms, french_validation.npy (the same, of the test speakers), and four seconds
of many readers as sound, for what is said around « Talia » in the clips: readers.npy, held_readers.npy (the test speakers).
"""
import argparse, io, os, re, time, urllib.request
from multiprocessing import get_context
import numpy as np
from sound import Features, live

FRENCH = "https://huggingface.co/datasets/facebook/multilingual_librispeech/resolve/2e83e61823b4c47dcbcb1980bb88601274127609/french/"
ENGLISH = "https://huggingface.co/datasets/openslr/librispeech_asr/resolve/71cacbfb7e2354c4226d01e70d77d5fca3d04ba1/all/train.other.500/"
FRENCH_SHARDS, ENGLISH_SHARDS = 34, 60  # taken far apart: other people read there
WORD = re.compile(r"\bth?al(l?)[iy]a", re.I)
PIECE = 40  # clips in a job
AROUND, READERS, SPEAKS = 4 * 16000, 1500, 0.02  # samples of a reader kept as sound, how many, how loud it starts
RAW = 0.3  # as recorded; the others through a room, a microphone and noise


def fetch(url, path):
    if os.path.exists(path):
        return path
    for attempt in range(5):
        try:
            urllib.request.urlretrieve(url, path + ".part")
            os.replace(path + ".part", path)
            return path
        except OSError as e:
            print(f"  {e}: again", flush=True); time.sleep(15 * (attempt + 1))
    raise SystemExit(f"could not fetch {url}")


def clips_of(table):
    """The sound of each clip that may be used, at full height."""
    import soundfile as sf
    for row in table.to_pylist():
        if WORD.search(row.get("transcript") or row.get("text") or ""):
            continue
        a, rate = sf.read(io.BytesIO(row["audio"]["bytes"]), dtype="float32")
        if rate == 16000 and a.ndim == 1 and np.abs(a).max() >= 1e-4:
            yield a / np.abs(a).max()


def around(paths, count):
    """A few seconds of clips taken all along the files, from where someone speaks."""
    import pyarrow.parquet as pq
    out = []
    groups = [(p, g) for p in paths for g in range(pq.ParquetFile(p).metadata.num_row_groups)]
    each = -(-count // len(groups))
    for p, g in groups:
        t = pq.ParquetFile(p).read_row_group(g)
        for a in clips_of(t.take(np.unique(np.linspace(0, len(t) - 1, each).astype(int)))):
            a = a[int(np.argmax(np.abs(a) > SPEAKS)):]
            if len(a) >= AROUND:
                out.append((a[:AROUND] * 32767).astype(np.int16))
    return np.stack(out)


_features = None


def _start(folder):
    global _features
    _features = Features(folder)


def _embed(job):
    import pyarrow.parquet as pq
    path, group, first, plain = job
    rng = np.random.default_rng([group, first, os.path.getsize(path) % 2 ** 31])
    parts = []
    for a in clips_of(pq.ParquetFile(path).read_row_group(group).slice(first, PIECE)):
        parts.append(np.clip(a * rng.uniform(1500, 26000), -32767, 32767) if plain or rng.random() < RAW else live(a, None, rng))
    return _features.embeddings(np.concatenate(parts)).astype(np.float16) if parts else np.zeros((0, 96), np.float16)


def embed(paths, features, plain, workers):
    import pyarrow.parquet as pq
    jobs = []
    for p in paths:
        m = pq.ParquetFile(p).metadata
        jobs += [(p, g, i, plain) for g in range(m.num_row_groups) for i in range(0, m.row_group(g).num_rows, PIECE)]
    t, out = time.time(), []
    with get_context("spawn").Pool(workers, _start, (features,)) as pool:
        for n, e in enumerate(pool.imap(_embed, jobs), 1):
            out.append(e)
            if n % 50 == 0 or n == len(jobs):
                print(f"  {n} of {len(jobs)} pieces, {sum(map(len, out)) * 0.08 / 3600:.1f} h in {time.time() - t:.0f} s", flush=True)
    return np.concatenate(out)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--features", required=True)
    ap.add_argument("--out", required=True)
    ap.add_argument("--shards", type=int, default=2, help="French files of about 30 h, and as many English ones of about 7 h")
    a = ap.parse_args()
    os.makedirs(a.out, exist_ok=True)
    held = fetch(FRENCH + "test-00000-of-00001.parquet", os.path.join(a.out, "french_test.parquet"))
    np.save(os.path.join(a.out, "french_validation.npy"), embed([held], a.features, True, os.cpu_count() or 2))
    np.save(os.path.join(a.out, "held_readers.npy"), around([held], READERS // 3))
    paths = []
    for i in range(a.shards):
        f, e = i * FRENCH_SHARDS // a.shards, i * ENGLISH_SHARDS // a.shards
        paths += [fetch(f"{FRENCH}train-{f:05d}-of-{FRENCH_SHARDS:05d}.parquet", os.path.join(a.out, f"french_{f}.parquet")),
                  fetch(f"{ENGLISH}{e:04d}.parquet", os.path.join(a.out, f"english_{e}.parquet"))]
    np.save(os.path.join(a.out, "readers.npy"), around(paths, READERS))
    np.save(os.path.join(a.out, "speech.npy"), embed(paths, a.features, False, os.cpu_count() or 2))


if __name__ == "__main__":
    main()
