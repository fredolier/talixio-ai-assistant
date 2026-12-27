#!/usr/bin/env python3
"""
The real-speech negatives for tools/wakeword/train.py: openWakeWord's precomputed features (Hugging Face dataset
davidscripka/openwakeword_features, from ACAV100M: speech, music and noise, CC BY 4.0 / research licences as listed
there), only the first windows of the 17 GB file, read with an HTTP range, written as a normal .npy (N, 16, 96) float16;
and its validation set (about 11 h of audio as one stream of embeddings, (N, 96)) for the false-wake measure.

    python3 tools/wakeword/fetch_negatives.py --out DIR [--windows 400000]
"""
import argparse, ast, os, sys, urllib.request
import numpy as np

BASE = "https://huggingface.co/datasets/davidscripka/openwakeword_features/resolve/985bf1b47e7f19c07741af82bfe32d5a9dc56096/"


def get(url, start=None, end=None):
    r = urllib.request.Request(url, headers={"User-Agent": "talixio-wakeword"} | ({"Range": f"bytes={start}-{end}"} if start is not None else {}))
    return urllib.request.urlopen(r, timeout=600)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--out", required=True)
    ap.add_argument("--windows", type=int, default=400000)
    a = ap.parse_args()
    os.makedirs(a.out, exist_ok=True)
    v = os.path.join(a.out, "validation_set_features.npy")
    if not os.path.exists(v):
        with get(BASE + "validation_set_features.npy") as r, open(v + ".tmp", "wb") as f:
            while (b := r.read(1 << 20)):
                f.write(b)
        os.rename(v + ".tmp", v)
    print("validation:", np.load(v, mmap_mode="r").shape, flush=True)

    name = "openwakeword_features_ACAV100M_2000_hrs_16bit.npy"
    with get(BASE + name, 0, 4095) as r:
        head = r.read()
    if head[:6] != b"\x93NUMPY":
        sys.exit("not a .npy file")
    hlen = int.from_bytes(head[8:10], "little")
    meta = ast.literal_eval(head[10:10 + hlen].decode("latin1"))
    total, w, d = meta["shape"]
    assert meta["descr"] == "<f2" and (w, d) == (16, 96), meta
    n = min(a.windows, total)
    row = w * d * 2
    out = np.lib.format.open_memmap(os.path.join(a.out, "acav_negatives.npy"), mode="w+", dtype=np.float16, shape=(n, w, d))
    flat = out.reshape(-1).view(np.uint8)
    pos, start, end = 0, 10 + hlen, 10 + hlen + n * row - 1
    with get(BASE + name, start, end) as r:
        while pos < n * row:
            b = r.read(min(1 << 22, n * row - pos))
            if not b:
                sys.exit(f"cut short at {pos} of {n * row} bytes")
            flat[pos: pos + len(b)] = np.frombuffer(b, np.uint8)
            pos += len(b)
    out.flush()
    print("negatives:", out.shape, "of", total, flush=True)


if __name__ == "__main__":
    main()
