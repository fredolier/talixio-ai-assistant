#!/usr/bin/env python3
"""
Trains Talia's wake word (J6-1, 1.164.0): a small openWakeWord-format model, « Talia » heard in the last 1.3 s.

Positives and negatives are synthetic speech: espeak-ng (always: many languages, voice variants, speeds and pitches)
and, when given, Piper's neural voices (--piper-voices: a folder of *.onnx voices with their .onnx.json; the French
multi-speaker « mls » voice gives the widest range). Each clip is mixed with noise, a random level and sometimes a room
echo, then turned into openWakeWord's features (its own melspectrogram.onnx and embedding_model.onnx, Apache 2.0). A
three-layer network is trained on them with numpy alone and written as talia.onnx (input [1,16,96], output [1,1]).

Held-out voices measure it: the share of « Talia » caught, and false wakes per hour of speech that is not « Talia ».

    python3 tools/wakeword/train.py --features DIR --out DIR [--piper-voices DIR] [--scale 1]

DIR for --features holds melspectrogram.onnx and embedding_model.onnx (openWakeWord's release v0.5.1). Nothing here
reads a real voice.
"""
import argparse, json, os, random, subprocess, sys, tempfile, time, wave
import numpy as np
import onnxruntime as ort

SR = 16000
CLIP = 2 * SR  # the model reads the last 16 embeddings: about 1.96 s

WORDS_FR = """le la les un une des et est sont avec pour dans sur par pas plus tout tous faire dire aller voir savoir pouvoir
vouloir venir prendre donner trouver parler aimer passer mettre demain hier aujourd'hui matin soir semaine mois année
maison travail réunion projet client facture devis serveur machine message appel téléphone voiture route bureau café
bonjour merci salut oui non peut-être alors voilà donc mais parce que quand comment pourquoi combien beaucoup peu très
bien mal grand petit nouveau vieux premier dernier rapide lent chaud froid ouvre ferme lance arrête envoie lis écris
rappelle note calcule cherche montre écoute regarde attends commence termine continue rouge bleu vert noir blanc
italie talon tailleur taille allier tahiti dalida amélia natalie thalès australie atelier tableau total valeur
salade malade balade allô alerte alors là pas là t'as lu t'as vu il y a déjà italien bataille médaille""".split()
WORDS_EN = """the a an and is are with for in on by not more all do say go see know can want come take give find talk
love pass put tomorrow yesterday today morning evening week month year house work meeting project client invoice server
machine message call phone car road office coffee hello thanks hi yes no maybe so well but because when how why much
many very good bad big small new old first last fast slow hot cold open close start stop send read write remember note
italy tally tallied dahlia daily australia italian alien tail tale tailor tile talent trolley
really totally volley""".split()
# never a word that holds the sound « talia » itself (Italia, Natalia, Thalia, « ta lie »): those would teach it to miss
CONFUSABLE = ["Italie", "Dalia", "Dahlia", "Natalie", "Tahiti", "t'as lu ?", "tailler", "Thalès",
              "Amélia", "Australia", "tally", "Daily", "Talent", "Atalante", "Malia", "Galia", "Tania", "Kalia",
              "ça y est", "voilà", "allô", "hallo", "Julia", "Talon", "Tagliatelle", "Taille", "Alia"]
POSITIVE = {"fr": ["Talia", "Talia !", "Talia ?", "Talia,"], "en": ["Talia", "Tahlia", "Talia!"], "other": ["Talia", "Talía"]}
ESPEAK_LANGS = ["fr-fr", "fr-be", "fr-ch", "en-us", "en-gb", "en-gb-x-rp", "it", "es", "pt", "de", "nl", "ca", "ro"]


def espeak_variants():
    out = subprocess.run(["espeak-ng", "--voices=variant"], capture_output=True, text=True).stdout.splitlines()[1:]
    names = [l.split()[3] for l in out if len(l.split()) > 3]
    return sorted(set(names))


def read_wav(path):
    with wave.open(path) as w:
        a = np.frombuffer(w.readframes(w.getnframes()), dtype=np.int16).astype(np.float32)
        sr = w.getframerate()
    if sr != SR:
        from scipy.signal import resample_poly
        g = np.gcd(SR, sr)
        a = resample_poly(a, SR // g, sr // g).astype(np.float32)
    return a


def espeak(text, lang, variant, speed, pitch, tmp):
    f = os.path.join(tmp, "e.wav")
    v = f"{lang}+{variant}" if variant else lang
    r = subprocess.run(["espeak-ng", "-v", v, "-s", str(speed), "-p", str(pitch), "-w", f, text], capture_output=True)
    if r.returncode != 0 or not os.path.exists(f):
        return None
    a = read_wav(f)
    os.unlink(f)
    return trim(a)


class Piper:
    """Piper's neural voices (pip install piper-tts), loaded from a folder of *.onnx voices with their .onnx.json."""
    def __init__(self, folder):
        self.voices, self.loaded = [], {}
        try:
            from piper_tts import PiperVoice, SynthesisConfig
        except ImportError:
            try:
                from piper import PiperVoice, SynthesisConfig
            except ImportError:
                print("Piper is not installed: espeak-ng only", flush=True)
                return
        self.PiperVoice, self.Config = PiperVoice, SynthesisConfig
        for n in sorted(os.listdir(folder)):
            if n.endswith(".onnx") and os.path.exists(os.path.join(folder, n + ".json")):
                cfg = json.load(open(os.path.join(folder, n + ".json")))
                self.voices.append((os.path.join(folder, n), int(cfg.get("num_speakers", 1)), cfg.get("language", {}).get("family", "")))
        if self.voices:  # one try: a Piper that does not run leaves espeak alone, said in the report
            with tempfile.TemporaryDirectory() as t:
                if self.say(self.voices[0][0], 0 if self.voices[0][1] > 1 else None, "Talia", 1.0, t) is None:
                    print("Piper does not run here: espeak-ng only", flush=True)
                    self.voices = []

    def say(self, model, speaker, text, length, tmp):
        try:
            v = self.loaded.get(model) or self.loaded.setdefault(model, self.PiperVoice.load(model))
            f = os.path.join(tmp, "p.wav")
            with wave.open(f, "wb") as w:
                v.synthesize_wav(text, w, syn_config=self.Config(speaker_id=speaker, length_scale=length, noise_scale=random.uniform(0.5, 0.9), noise_w_scale=random.uniform(0.6, 1.0)))
            a = read_wav(f)
            os.unlink(f)
            return trim(a)
        except Exception as e:  # one voice or text that fails is skipped
            print(f"  piper: {type(e).__name__}: {e}"[:200], flush=True)
            return None


def trim(a, floor=0.02):
    if a is None or len(a) == 0:
        return None
    e = np.abs(a) > floor * (np.abs(a).max() + 1e-9)
    idx = np.where(e)[0]
    return a[max(0, idx[0] - 400): idx[-1] + 400] if len(idx) else None


def noise(n, rng):
    kind = rng.integers(0, 4)
    w = rng.standard_normal(n).astype(np.float32)
    if kind == 0:
        return w
    f = np.fft.rfft(w)
    k = np.arange(len(f)) + 1.0
    f = f / (np.sqrt(k) if kind == 1 else k if kind == 2 else 1.0 + (k > len(k) * 0.05) * 3)
    x = np.fft.irfft(f, n).astype(np.float32)
    return x / (x.std() + 1e-9)


def room(a, rng):
    rt = rng.uniform(0.1, 0.6)
    n = int(rt * SR)
    ir = rng.standard_normal(n).astype(np.float32) * np.exp(-6.9 * np.arange(n) / n).astype(np.float32)
    ir[0] = 1.0
    y = np.convolve(a, ir)[: len(a)]
    return y * (np.abs(a).max() / (np.abs(y).max() + 1e-9))


def place(speech, rng, babble=None, end_gap=None):
    """A 2 s clip: noise, the speech ending end_gap seconds before the end (or anywhere), a level, sometimes a room."""
    s = speech[: CLIP - 800]
    if rng.random() < 0.5:
        s = room(s, rng)
    out = np.zeros(CLIP, np.float32)
    gap = int((end_gap if end_gap is not None else rng.uniform(0.05, 0.35)) * SR)
    start = max(0, CLIP - gap - len(s))
    out[start: start + len(s)] += s[: CLIP - start]
    peak = rng.uniform(1500, 22000)
    out *= peak / (np.abs(out).max() + 1e-9)
    snr = rng.uniform(5, 35)
    sig = np.sqrt(np.mean(out[out != 0] ** 2)) if np.any(out) else 1000.0
    out += noise(CLIP, rng) * sig / (10 ** (snr / 20))
    if babble is not None and rng.random() < 0.3:
        b = babble[rng.integers(0, max(1, len(babble) - CLIP)):][:CLIP]
        out[: len(b)] += b * rng.uniform(0.05, 0.3) * sig / (np.abs(b).max() + 1e-9)
    return np.clip(out, -32768, 32767)


class Features:
    def __init__(self, folder):
        o = ort.SessionOptions(); o.intra_op_num_threads = os.cpu_count() or 2
        self.mel = ort.InferenceSession(os.path.join(folder, "melspectrogram.onnx"), o)
        self.emb = ort.InferenceSession(os.path.join(folder, "embedding_model.onnx"), o)

    def embeddings(self, audio):
        """All embeddings of a clip (stride 80 ms), as openWakeWord computes them on a whole clip."""
        m = self.mel.run(None, {"input": audio.astype(np.float32)[None]})[0].reshape(-1, 32) / 10 + 2
        if len(m) < 76:
            return np.zeros((0, 96), np.float32)
        wins = np.stack([m[i: i + 76] for i in range(0, len(m) - 75, 8)])[:, :, :, None].astype(np.float32)
        out = []
        for i in range(0, len(wins), 256):
            out.append(self.emb.run(None, {"input_1": wins[i: i + 256]})[0].reshape(-1, 96))
        return np.concatenate(out)

    def last16(self, clip):
        e = self.embeddings(clip)
        return e[-16:] if len(e) >= 16 else None


# ---- the network: 1536 → 64 → 64 → 1, numpy only ----
def init(rng, h=64):
    g = lambda a, b: (rng.standard_normal((a, b)) * np.sqrt(2.0 / a)).astype(np.float32)
    return {"W1": g(1536, h), "b1": np.zeros(h, np.float32), "W2": g(h, h), "b2": np.zeros(h, np.float32), "W3": g(h, 1), "b3": np.zeros(1, np.float32)}


def forward(p, x):
    h1 = np.maximum(0, x @ p["W1"] + p["b1"])
    h2 = np.maximum(0, h1 @ p["W2"] + p["b2"])
    z = (h2 @ p["W3"] + p["b3"])[:, 0]
    return h1, h2, z


def train(p, X, y, w, rng, epochs=30, lr=1e-3, bs=512, l2=1e-4, ckpt=""):
    """ckpt: a file the state is saved to after each epoch, and taken back from: a run killed midway goes on from there."""
    m = {k: np.zeros_like(v) for k, v in p.items()}; v = {k: np.zeros_like(v) for k, v in p.items()}; t = 0; start = 0
    if ckpt and os.path.exists(ckpt + ".done.npz"):
        d = np.load(ckpt + ".done.npz")
        print(f"  {os.path.basename(ckpt)}: done before, taken back", flush=True)
        return {k: d[k] for k in p}
    if ckpt and os.path.exists(ckpt + ".npz"):
        d = np.load(ckpt + ".npz")
        p = {k: d[k] for k in p}; m = {k: d["m_" + k] for k in p}; v = {k: d["v_" + k] for k in p}; t = int(d["t"]); start = int(d["ep"])
        print(f"  {os.path.basename(ckpt)}: going on from epoch {start + 1}", flush=True)
    for ep in range(start, epochs):
        order = rng.permutation(len(X))
        loss = 0.0
        for i in range(0, len(X), bs):
            idx = order[i: i + bs]; xb, yb, wb = X[idx].astype(np.float32), y[idx], w[idx]
            h1, h2, z = forward(p, xb)
            s = 1 / (1 + np.exp(-np.clip(z, -30, 30)))
            loss += float(np.sum(wb * -(yb * np.log(s + 1e-7) + (1 - yb) * np.log(1 - s + 1e-7))))
            dz = (wb * (s - yb) / len(idx))[:, None].astype(np.float32)
            g = {"W3": h2.T @ dz, "b3": dz.sum(0)}
            d2 = (dz @ p["W3"].T) * (h2 > 0)
            g["W2"] = h1.T @ d2; g["b2"] = d2.sum(0)
            d1 = (d2 @ p["W2"].T) * (h1 > 0)
            g["W1"] = xb.T @ d1; g["b1"] = d1.sum(0)
            t += 1
            for k in p:
                gk = g[k] + (l2 * p[k] if k.startswith("W") else 0)
                m[k] = 0.9 * m[k] + 0.1 * gk; v[k] = 0.999 * v[k] + 0.001 * gk * gk
                p[k] -= (lr * (m[k] / (1 - 0.9 ** t)) / (np.sqrt(v[k] / (1 - 0.999 ** t)) + 1e-8)).astype(np.float32)
        print(f"  epoch {ep + 1}/{epochs} loss {loss / len(X):.4f}", flush=True)
        if ckpt:
            np.savez(ckpt + ".tmp.npz", t=t, ep=ep + 1, **p, **{"m_" + k: m[k] for k in p}, **{"v_" + k: v[k] for k in p})
            os.replace(ckpt + ".tmp.npz", ckpt + ".npz")
    if ckpt:
        np.savez(ckpt + ".tmp.npz", **p); os.replace(ckpt + ".tmp.npz", ckpt + ".done.npz")
    return p


def score(p, X):
    out = []
    for i in range(0, len(X), 20000):
        xb = np.asarray(X[i: i + 20000], dtype=np.float32).reshape(-1, 1536)
        out.append(1 / (1 + np.exp(-np.clip(forward(p, xb)[2], -30, 30))))
    return np.concatenate(out) if out else np.zeros(0, np.float32)


def wakes(sc, th, patience, gap=25):
    """How many times the phone would wake on these scores (one every 80 ms): patience chunks in a row at th or above,
    then nothing for 2 s."""
    ok = (sc >= th).astype(np.int32)
    run = np.convolve(ok, np.ones(patience, np.int32), "valid") >= patience if len(ok) >= patience else np.zeros(0, bool)
    n, last = 0, -10 ** 9
    for j in np.where(run)[0]:
        if j - last > gap:
            n += 1; last = j
    return n


def export(p, path):
    import onnx
    from onnx import helper, TensorProto, numpy_helper
    init_ = [numpy_helper.from_array(v, k) for k, v in p.items()] + [numpy_helper.from_array(np.array([1, 1536], np.int64), "shape")]
    nodes = [helper.make_node("Reshape", ["x", "shape"], ["f"]),
             helper.make_node("Gemm", ["f", "W1", "b1"], ["g1"]), helper.make_node("Relu", ["g1"], ["r1"]),
             helper.make_node("Gemm", ["r1", "W2", "b2"], ["g2"]), helper.make_node("Relu", ["g2"], ["r2"]),
             helper.make_node("Gemm", ["r2", "W3", "b3"], ["g3"]), helper.make_node("Sigmoid", ["g3"], ["score"])]
    g = helper.make_graph(nodes, "talia", [helper.make_tensor_value_info("x", TensorProto.FLOAT, [1, 16, 96])],
                          [helper.make_tensor_value_info("score", TensorProto.FLOAT, [1, 1])], init_)
    m = helper.make_model(g, opset_imports=[helper.make_opsetid("", 13)], producer_name="talixio-wakeword")
    m.ir_version = 7  # read by ONNX Runtime 1.8 and later, Android's included
    onnx.checker.check_model(m)
    onnx.save(m, path)


def sentences(rng, n, words):
    return [" ".join(rng.choice(words, rng.integers(3, 11))) for _ in range(n)]


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--features", required=True)
    ap.add_argument("--out", required=True)
    ap.add_argument("--piper-voices", default="")
    ap.add_argument("--negatives", default="", help="real speech, music and noise as features (N, 16, 96): fetch_negatives.py")
    ap.add_argument("--validation", default="", help="openWakeWord's validation stream (N, 96): the false wakes per hour, measured on it")
    ap.add_argument("--cache", default="", help="a folder where the synthetic features are kept between runs")
    ap.add_argument("--base", type=int, default=400000, help="real windows in the first round; the rest is mined for the hardest")
    ap.add_argument("--scale", type=float, default=1.0, help="more or fewer clips (1 = the full run)")
    ap.add_argument("--seed", type=int, default=7)
    a = ap.parse_args()
    rng = np.random.default_rng(a.seed); random.seed(a.seed)
    os.makedirs(a.out, exist_ok=True)
    t0 = time.time()
    n = lambda k: max(10, int(k * a.scale))
    cached = os.path.join(a.cache, f"synthetic-{a.seed}-{a.scale}.npz") if a.cache else ""
    if cached and os.path.exists(cached):
        d = np.load(cached, allow_pickle=True)
        Xs, ys, held_pos, held_hard, held_stream, info = d["Xs"], d["ys"], list(d["held_pos"]), d["held_hard"], d["held_stream"], d["info"].item()
        print(f"synthetic features from {cached}", flush=True)
    else:
        Xs, ys, held_pos, held_hard, held_stream, info = synthesise(a, rng, n)
        if cached:
            os.makedirs(a.cache, exist_ok=True)
            np.savez(cached, Xs=Xs, ys=ys, held_pos=np.array(held_pos, dtype=object), held_hard=held_hard, held_stream=held_stream, info=np.array(info, dtype=object))

    more = int(os.environ.get("MORE_POSITIVES", "0"))  # more « Talia » clips: the held-out voices are caught better
    if more:
        mp = os.path.join(a.cache, f"positives-{a.seed}-{more}.npy") if a.cache else ""
        if mp and os.path.exists(mp):
            Xp = np.load(mp)
        else:
            random.seed(a.seed)  # the same speakers held out as in the first synthesis
            Xp = synthesise(a, np.random.default_rng(a.seed + 1000), n, only_positives=more)
            if mp:
                np.save(mp, Xp)
        Xs, ys = np.concatenate([Xs, Xp]), np.concatenate([ys, np.ones(len(Xp), np.float32)])
        print(f"{len(Xp)} more positive examples", flush=True)

    real = np.load(a.negatives, mmap_mode="r") if a.negatives else None
    base = min(len(real), int(a.base * min(1.0, a.scale))) if real is not None else 0
    X = np.concatenate([Xs, np.asarray(real[:base], dtype=np.float16).reshape(base, -1)]) if base else Xs
    y = np.concatenate([ys, np.zeros(base, np.float32)]) if base else ys
    negw = float(os.environ.get("NEG_WEIGHT", "10"))
    weights = lambda y: np.where(y == 1, 1.0, y.sum() / max(1.0, len(y) - y.sum()) * negw).astype(np.float32)
    print(f"{int(y.sum())} positive, {int(len(y) - y.sum())} negative ({base} of real audio) in {time.time() - t0:.0f} s", flush=True)
    epochs = int(os.environ.get("EPOCHS", "30"))
    ck = os.path.join(a.out, "checkpoint") if os.environ.get("CHECKPOINT") else ""  # CHECKPOINT=1: a killed run goes on
    p = train(init(rng), X, y, weights(y), rng, epochs=epochs, ckpt=ck and ck + "-r1")

    # rounds of mining: the real windows not yet seen that the model scores highest come back as negatives
    for r in range(int(os.environ.get("ROUNDS", "2")) if real is not None and len(real) > base else 0):
        sc = score(p, real[base:])
        hard = np.where(sc > 0.05)[0]
        hard = hard[np.argsort(-sc[hard])][:150000]
        print(f"round {r + 2}: {len(hard)} hard real windows (of {len(sc)}), {int(np.sum(sc > 0.5))} over 0.5", flush=True)
        if len(hard) == 0:
            break
        X = np.concatenate([X, np.asarray(real[base:][np.sort(hard)], dtype=np.float16).reshape(len(hard), -1)])
        y = np.concatenate([y, np.zeros(len(hard), np.float32)])
        p = train(p, X, y, weights(y), rng, epochs=max(5, epochs // 2), lr=5e-4, ckpt=ck and f"{ck}-r{r + 2}")

    model = os.path.join(a.out, "talia.onnx")
    export(p, model)

    # ---- measures: held-out voices (each « Talia » scored as the phone would, chunk by chunk) and real audio ----
    print("measuring…", flush=True)
    ths, pats = (0.5, 0.7, 0.8, 0.9, 0.95, 0.98), (1, 2, 3)
    pos_scores = [score(p, c) for c in held_pos]
    vsc = None
    if a.validation:
        v = np.load(a.validation, mmap_mode="r").astype(np.float32)
        vsc = score(p, np.lib.stride_tricks.sliding_window_view(v, (16, 96))[:, 0])
        vh = len(v) * 0.08 / 3600
    ssc = score(p, np.lib.stride_tricks.sliding_window_view(held_stream, (16, 96))[:, 0]) if len(held_stream) > 16 else np.zeros(0)
    sh = len(held_stream) * 0.08 / 3600
    hard_sc = score(p, held_hard) if len(held_hard) else np.zeros(0)
    grid = []
    for th in ths:
        for pat in pats:
            caught = float(np.mean([wakes(s, th, pat) > 0 for s in pos_scores])) if pos_scores else 0.0
            grid.append({"threshold": th, "patience": pat, "caught": round(caught, 4),
                         "false_wakes_per_hour_real_audio": round(wakes(vsc, th, pat) / vh, 2) if vsc is not None else None,
                         "false_wakes_per_hour_synthetic_speech": round(wakes(ssc, th, pat) / sh, 2) if sh else None})
    bar = "false_wakes_per_hour_real_audio" if vsc is not None else "false_wakes_per_hour_synthetic_speech"
    ok = [g for g in grid if g[bar] is not None and g[bar] <= 1.0]
    best = max(ok, key=lambda g: (g["caught"], -g[bar])) if ok else max(grid, key=lambda g: (-g[bar], g["caught"]))
    report = {"threshold": best["threshold"], "patience": best["patience"], "caught": best["caught"], "false_wakes_per_hour": best[bar],
              "bar": "real audio" if vsc is not None else "synthetic speech", "grid": grid,
              "hard_negatives_over_0.5": round(float(np.mean(hard_sc >= 0.5)), 4) if len(hard_sc) else None,
              "real_audio_hours": round(vh, 1) if vsc is not None else 0, "examples": {"positive": int(y.sum()), "negative": int(len(y) - y.sum())},
              "speakers": info, "seconds": round(time.time() - t0)}
    json.dump(report, open(os.path.join(a.out, "report.json"), "w"), indent=2)
    print(json.dumps({k: v for k, v in report.items() if k != "grid"}, indent=2))
    for g in grid:
        print(g)


def synthesise(a, rng, n, only_positives=0):
    """The synthetic part: training examples, and for the measures held-out « Talia » clips, single words and speech.
    With only_positives, that many more « Talia » clips from the same training speakers, and nothing else (same split)."""
    feat = Features(a.features)
    tmp = tempfile.mkdtemp()
    variants = espeak_variants()
    speakers = [("espeak", l, v) for l in ESPEAK_LANGS for v in [""] + variants]
    piper = Piper(a.piper_voices) if a.piper_voices else None
    if piper and piper.voices:
        for model, k, fam in piper.voices:
            for s in (range(k) if k > 1 else [None]):
                speakers.append(("piper", model, s, fam))
    random.shuffle(speakers)
    cut = len(speakers) // 5
    held, trainers = speakers[:cut], speakers[cut:]
    info = {"train": len(trainers), "held_out": len(held), "piper": bool(piper and piper.voices)}
    print(f"{len(trainers)} training speakers, {len(held)} held out ({'with' if info['piper'] else 'without'} Piper)", flush=True)

    def synth(sp, text):
        if sp[0] == "espeak":
            return espeak(text, sp[1], sp[2], int(rng.integers(110, 210)), int(rng.integers(25, 75)), tmp)
        return piper.say(sp[1], sp[2], text, rng.uniform(0.8, 1.3), tmp)

    def words(sp):
        lang = sp[1] if sp[0] == "espeak" else sp[3]
        return "fr" if str(lang).startswith("fr") else "en" if str(lang).startswith("en") else "other"

    def wordlist(sp):
        return WORDS_FR if words(sp) == "fr" else WORDS_EN

    babble = []
    for sp in random.sample(trainers, min(40, len(trainers))):
        s = synth(sp, " ".join(sentences(rng, 3, wordlist(sp))))
        if s is not None:
            babble.append(s)
    babble = np.concatenate(babble) if babble else None

    def talia(sp):
        s = synth(sp, random.choice(POSITIVE[words(sp)]))
        if s is None or len(s) > CLIP - 1600:
            return None
        if rng.random() < 0.3:  # sometimes after other words, as in « bon, Talia »
            lead = synth(sp, random.choice(wordlist(sp)))
            if lead is not None:
                s = np.concatenate([lead, np.zeros(int(rng.uniform(0.05, 0.4) * SR), np.float32), s])
        return s

    def stream_of(sps, k):
        out = []
        for i in range(k):
            sp = sps[i % len(sps)]
            s = synth(sp, sentences(rng, 1, wordlist(sp))[0])
            if s is not None:
                out.append(s); out.append(np.zeros(int(rng.uniform(0.1, 1.0) * SR), np.float32))
        return np.concatenate(out) if out else np.zeros(CLIP, np.float32)

    if only_positives:
        print(f"synthesising {only_positives} more « Talia » clips…", flush=True)
        X = []
        for i in range(only_positives):
            s = talia(trainers[(i * 7919) % len(trainers)])
            for _ in range(2 if s is not None else 0):
                e = feat.last16(place(s, rng, babble))
                if e is not None:
                    X.append(e)
        return np.stack(X).astype(np.float16).reshape(len(X), -1)

    print("synthesising and computing features…", flush=True)
    X, y = [], []
    for i in range(n(4000)):
        s = talia(trainers[i % len(trainers)])
        for _ in range(2 if s is not None else 0):
            e = feat.last16(place(s, rng, babble))
            if e is not None:
                X.append(e); y.append(1)
    for i in range(n(12000)):  # single words placed as « Talia » is: a quarter confusable, the rest any word
        sp = trainers[i % len(trainers)]
        s = synth(sp, random.choice(CONFUSABLE) if rng.random() < 0.25 else random.choice(wordlist(sp)))
        e = feat.last16(place(s, rng, babble)) if s is not None else None
        if e is not None:
            X.append(e); y.append(0)
    full = stream_of(trainers, n(3000))
    for i in range(0, len(full) - CLIP, 30 * SR):  # the other speech, every window of noisy 30 s pieces
        piece = full[i: i + 30 * SR]
        piece = piece * (rng.uniform(1500, 20000) / (np.abs(piece).max() + 1e-9)) + noise(len(piece), rng) * rng.uniform(10, 300)
        e = feat.embeddings(np.clip(piece, -32768, 32767))
        X += [e[j: j + 16] for j in range(0, len(e) - 15)]; y += [0] * max(0, len(e) - 15)
    for _ in range(n(1000)):  # noise alone
        e = feat.last16(np.clip(noise(CLIP, rng) * rng.uniform(5, 2000), -32768, 32767))
        if e is not None:
            X.append(e); y.append(0)
    Xs = np.stack(X).astype(np.float16).reshape(len(X), -1); ys = np.array(y, np.float32)

    held_pos = []  # each held-out « Talia » in 3 s, all its windows, scored in a row as on the phone
    for i in range(n(600)):
        s = talia(held[i % len(held)])
        if s is None:
            continue
        clip = np.concatenate([place(s, rng, babble, end_gap=rng.uniform(0.3, 0.8)), np.zeros(0, np.float32)])
        clip = np.concatenate([clip, np.clip(noise(SR, rng) * 30, -32768, 32767)])
        e = feat.embeddings(clip)
        if len(e) >= 16:
            held_pos.append(np.lib.stride_tricks.sliding_window_view(e, (16, 96))[:, 0].astype(np.float16))
    held_hard = []
    for i in range(n(1200)):
        sp = held[i % len(held)]
        s = synth(sp, random.choice(CONFUSABLE) if rng.random() < 0.5 else random.choice(wordlist(sp)))
        e = feat.last16(place(s, rng, babble)) if s is not None else None
        if e is not None:
            held_hard.append(e)
    hfull = stream_of(held, n(800))
    hfull = np.clip(hfull * (8000 / (np.abs(hfull).max() + 1e-9)) + noise(len(hfull), rng) * 50, -32768, 32767)
    held_stream = feat.embeddings(hfull).astype(np.float32)
    return Xs, ys, held_pos, np.array(held_hard, np.float16), held_stream, info


if __name__ == "__main__":
    main()
