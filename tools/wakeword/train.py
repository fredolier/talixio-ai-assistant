#!/usr/bin/env python3
"""
Trains Talia's wake word: a small model in openWakeWord's format, « Talia » heard in the last two seconds.

It learns « Talia » said by about a thousand synthetic voices (voices.py) in many places (sound.py), against words that sound
close, real audio (fetch_negatives.py) and real people reading aloud (fetch_speech.py). After each round, the real sound it was
wrong about comes back more often. It is measured on voices it never heard, on 7 h of real audio (conversations, music) and 10 h of
French readers it never heard either, each cut in two: the threshold is chosen on one half, the false wakes are counted on the
other. The first third of that real audio trains: no other here holds people talking together.

    python3 tools/wakeword/train.py --features DIR --voices DIR --negatives acav.npy --validation validation.npy \\
        --speech speech.npy --french french_validation.npy --out DIR

With --rounds 0, the weights of --start are only measured. A run that is stopped goes on from the clips and the rounds already in --out. No real « Talia » is
read: how it hears one person in one room is known only on their phone.
"""
import argparse, json, os, time
import numpy as np
import network
from clips import load, made
from sound import windows_of

BATCH = 1024
# What a batch is made of; « hard » is the real audio the model was most wrong about, from the second round.
SHARES = {"talia": 0.22, "close": 0.12, "speech": 0.06, "noise": 0.02, "real": 0.24, "read": 0.24, "talk": 0.10}
LATER = {"talia": 0.22, "close": 0.12, "speech": 0.04, "noise": 0.02, "real": 0.10, "read": 0.10, "talk": 0.08, "hard real": 0.12, "hard read": 0.12, "hard talk": 0.08}
REAL = {"real": 60_000, "read": 60_000, "talk": 10_000}  # after each round, how many of what the model is most wrong about come back
THRESHOLDS = (0.3, 0.4, 0.5, 0.6, 0.7, 0.8, 0.85, 0.9, 0.93, 0.95, 0.97, 0.98, 0.99)  # the server takes none above 0.99 (TaliaWake::threshold)
PATIENCES = (1, 2, 3, 4)
HEAVIER = 12  # how much more a false wake costs at the end of a round, at most
MEASURED = 4500  # how many « Talia », and close words, are said by the voices kept for the measures
MOST_FALSE_WAKES = 0.5  # an hour of real audio, when the threshold is chosen
HOUR = 3600 / 0.08


class Stream:
    """The windows of one long stream (N, 96), read as they are asked for: thirty times less memory than all of them."""
    def __init__(self, e):
        self.e = e

    def __len__(self):
        return len(self.e) - 15

    def __getitem__(self, at):
        at = np.arange(*at.indices(len(self))) if isinstance(at, slice) else at
        return self.e[at[:, None] + np.arange(16)]


def wakes(score, threshold, patience, gap=25):
    """How many times the phone would wake on these scores, one every 80 ms: patience of them in a row, then 2 s of nothing."""
    ok = (score >= threshold).astype(np.int32)
    if len(ok) < patience:
        return 0
    row = np.convolve(ok, np.ones(patience, np.int32), "valid") >= patience
    n, last = 0, -10 ** 9
    for j in np.where(row)[0]:
        if j - last > gap:
            n += 1; last = j
    return n


def one_round(p, pools, shares, steps, peak, heavier, rng, seed):
    """heavier: how much more a false wake costs at the end of the round than at its start."""
    begin, step = network.trainer(steps, peak)
    state = begin(p, seed)
    parts = [(k, round(BATCH * s)) for k, s in shares.items() if s and len(pools[k])]
    y = np.concatenate([np.full(n, 1.0 if k == "talia" else 0.0, np.float32) for k, n in parts])
    t, total = time.time(), 0.0
    for i in range(steps):
        # in order and not one by one: the real audio is on the disk
        x = np.concatenate([np.asarray(pools[k][np.sort(rng.integers(0, len(pools[k]), n))], np.float32) for k, n in parts])
        weight = np.where(y > 0, 1.0, 1 + (heavier - 1) * i / steps).astype(np.float32)
        state, value = step(state, x, y, weight)
        if (i + 1) % 1000 == 0:
            print(f"  step {i + 1} of {steps}: {float(value):.4f}, {time.time() - t:.0f} s", flush=True)
    return {k: np.asarray(v) for k, v in state[1].items()}


def look_again(p, pools):
    """The real sound that woke it wrongly, or nearly, comes back in the next round."""
    for k, hardest in REAL.items():
        s = network.score(p, pools[k])
        pools["hard " + k] = np.asarray(pools[k][np.sort(np.argsort(-s)[:hardest])])
        print(f"  {k}: {int(np.sum(s > 0.5))} of {len(s)} windows over 0.5; the worst come back", flush=True)


def measure(p, held, validation, french):
    """For each threshold and patience: how many « Talia » are caught, how many close words and hours of real sound wake it."""
    halves = lambda e: [network.score(p, windows_of(h)) for h in (e[: len(e) // 2], e[len(e) // 2:])]
    real, read = halves(validation), halves(french)
    an_hour = lambda s, th, pat: round(wakes(s, th, pat) / (len(s) / HOUR), 2)
    heard = {k: network.score(p, x) for k, (x, _) in held.items()}
    each = {k: [heard[k][clip == c] for c in np.unique(clip)] for k, (_, clip) in held.items()}
    grid = []
    for th in THRESHOLDS:
        for pat in PATIENCES:
            row = {"threshold": th, "patience": pat}
            for k, name in (("talia", "caught"), ("close", "close_words_that_wake")):
                row[name] = round(float(np.mean([wakes(s, th, pat) > 0 for s in each[k]])), 4)
            row["false_wakes_per_hour_choosing"] = max(an_hour(real[0], th, pat), an_hour(read[0], th, pat))
            row["false_wakes_per_hour"] = an_hour(real[1], th, pat)
            row["false_wakes_per_hour_french"] = an_hour(read[1], th, pat)
            grid.append(row)
    ok = [g for g in grid if g["false_wakes_per_hour_choosing"] <= MOST_FALSE_WAKES]
    best = max(ok, key=lambda g: (g["caught"], -g["false_wakes_per_hour_choosing"])) if ok else min(grid, key=lambda g: g["false_wakes_per_hour_choosing"])
    return best, grid


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--features", required=True, help="melspectrogram.onnx and embedding_model.onnx of openWakeWord v0.5.1")
    ap.add_argument("--voices", required=True, help="Piper's voices")
    ap.add_argument("--negatives", required=True, help="real audio as features (N, 16, 96): fetch_negatives.py")
    ap.add_argument("--validation", required=True, help="the real audio of the measures, one stream (N, 96)")
    ap.add_argument("--speech", required=True, help="real people reading, one stream (N, 96): fetch_speech.py")
    ap.add_argument("--french", required=True, help="French readers of the measures, the same")
    ap.add_argument("--out", required=True)
    ap.add_argument("--clips", default="", help="where the synthetic clips are kept (default: OUT/clips)")
    ap.add_argument("--scale", type=float, default=1.0, help="fewer clips and steps, to try the chain")
    ap.add_argument("--start", default="", help="weights to go on from (start.npz), instead of from nothing: keep the seed and the list of voices they were made with, or voices they learnt would measure them")
    ap.add_argument("--rounds", type=int, default=5, help="0, with --start: these weights are only measured")
    ap.add_argument("--seed", type=int, default=7)
    a = ap.parse_args()
    if not a.rounds and not a.start:
        ap.error("--rounds 0 measures the weights of --start")
    os.makedirs(a.out, exist_ok=True)
    t = time.time()
    n = lambda k: max(1, int(k * a.scale))
    make = lambda held, wanted: made(a.clips or os.path.join(a.out, "clips"), a.voices, a.features, os.path.dirname(os.path.abspath(a.speech)), held, a.seed, wanted, os.cpu_count() or 2)
    train = make(False, {"talia": n(80000), "close": n(24000), "speech": n(12000), "noise": n(1000)}) if a.rounds else {}
    held = {k: load(f) for k, f in make(True, {"talia": n(MEASURED), "close": n(MEASURED)}).items()}
    pools = {k: load(f)[0] for k, f in train.items()}
    validation, french = (np.load(f).astype(np.float32) for f in (a.validation, a.french))
    third = len(validation) // 3
    talk, validation = validation[:third], validation[third:]
    if a.rounds:
        pools |= {"real": np.load(a.negatives, mmap_mode="r"), "read": Stream(np.load(a.speech)), "talk": Stream(talk)}
    print({k: len(v) for k, v in pools.items()}, f"windows in {time.time() - t:.0f} s", flush=True)

    rng = np.random.default_rng(a.seed)
    if a.start:
        p = {k: v.astype(np.float32) for k, v in np.load(a.start).items()}
        if a.rounds:
            look_again(p, pools)
    else:
        p = network.start(a.seed)
        sample = np.asarray(pools["real"][:20000], np.float32).reshape(-1, 96)
        p["mean"], p["scale"] = sample.mean(0), 1 / (sample.std(0) + 1e-6)
    for r in range(a.rounds):
        kept = os.path.join(a.out, f"round-{r + 1}.npz")
        if os.path.exists(kept):
            p = dict(np.load(kept))
        else:
            print(f"round {r + 1}", flush=True)
            new = r == 0 and not a.start
            p = one_round(p, pools, SHARES if new else LATER, n(10000 if new else 7000), 1e-3 if new else 8e-4, 1 if new else HEAVIER if a.start else min(4 * r, HEAVIER), rng, a.seed + r)
            np.savez(kept, **p)
        best, grid = measure(p, held, validation, french)
        print(json.dumps(best), flush=True)
        for g in grid:  # what another threshold would give, to read in the log
            if g["caught"] >= 0.6 and g["false_wakes_per_hour_choosing"] <= 2:
                print("   ", *g.values(), flush=True)
        if r + 1 < a.rounds:
            look_again(p, pools)

    network.export(p, os.path.join(a.out, "talia.onnx"))
    best, grid = measure(p, held, validation, french)
    report = best | {"bar": "real audio", "grid": grid, "real_audio_hours": round(len(validation) / HOUR, 1), "french_hours": round(len(french) / HOUR, 1), "windows": {k: len(v) for k, v in pools.items()}, "seconds": round(time.time() - t)}
    with open(os.path.join(a.out, "report.json"), "w") as f:
        json.dump(report, f, indent=1)
    print(json.dumps({k: v for k, v in report.items() if k != "grid"}, indent=1))


if __name__ == "__main__":
    main()
