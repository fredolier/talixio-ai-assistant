#!/usr/bin/env python3
"""
Trains Talia's wake word (J6-1, 1.151.0): a small openWakeWord-format model, « Talia » heard in the last 1.3 s.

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


def train(p, X, y, w, rng, epochs=30, lr=1e-3, bs=512, l2=1e-4):
    m = {k: np.zeros_like(v) for k, v in p.items()}; v = {k: np.zeros_like(v) for k, v in p.items()}; t = 0
    for ep in range(epochs):
        order = rng.permutation(len(X))
        loss = 0.0
        for i in range(0, len(X), bs):
            idx = order[i: i + bs]; xb, yb, wb = X[idx], y[idx], w[idx]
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
    return p


def score(p, X):
    return 1 / (1 + np.exp(-np.clip(forward(p, X.reshape(len(X), -1))[2], -30, 30)))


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
    ap.add_argument("--scale", type=float, default=1.0, help="more or fewer clips (1 = the full run)")
    ap.add_argument("--seed", type=int, default=7)
    a = ap.parse_args()
    rng = np.random.default_rng(a.seed); random.seed(a.seed)
    feat = Features(a.features)
    os.makedirs(a.out, exist_ok=True)
    tmp = tempfile.mkdtemp()
    t0 = time.time()

    # speakers: espeak (language, variant) pairs and Piper (voice, speaker); a fifth held out for the measures
    variants = espeak_variants()
    speakers = [("espeak", l, v) for l in ESPEAK_LANGS for v in [""] + variants]
    piper = Piper(a.piper_voices) if a.piper_voices else None
    if piper and piper.voices:
        for model, n, fam in piper.voices:
            for s in (range(n) if n > 1 else [None]):
                speakers.append(("piper", model, s, fam))
    random.shuffle(speakers)
    cut = len(speakers) // 5
    held, trainers = speakers[:cut], speakers[cut:]
    print(f"{len(trainers)} training speakers, {len(held)} held out ({'with' if piper and piper.voices else 'without'} Piper)", flush=True)

    def synth(sp, text):
        if sp[0] == "espeak":
            lang = sp[1]
            return espeak(text, lang, sp[2], int(rng.integers(110, 210)), int(rng.integers(25, 75)), tmp)
        return piper.say(sp[1], sp[2], text, rng.uniform(0.8, 1.3), tmp)

    def words_for(sp):
        lang = sp[1] if sp[0] == "espeak" else sp[3]
        return "fr" if str(lang).startswith("fr") else "en" if str(lang).startswith("en") else "other"

    babble = []
    for sp in random.sample(trainers, min(40, len(trainers))):
        s = synth(sp, " ".join(sentences(rng, 3, WORDS_FR if words_for(sp) == "fr" else WORDS_EN)))
        if s is not None:
            babble.append(s)
    babble = np.concatenate(babble) if babble else None

    def build(sps, n_pos, n_hard, n_neg_sent, aug):
        X, y = [], []
        for i in range(n_pos):
            sp = sps[i % len(sps)]
            s = synth(sp, random.choice(POSITIVE[words_for(sp)]))
            if s is None or len(s) > CLIP - 1600:
                continue
            if rng.random() < 0.3:  # sometimes after other words, as in « bon, Talia »
                lead = synth(sp, random.choice(WORDS_FR if words_for(sp) == "fr" else WORDS_EN))
                if lead is not None:
                    s = np.concatenate([lead, np.zeros(int(rng.uniform(0.05, 0.4) * SR), np.float32), s])
            for _ in range(aug):
                e = feat.last16(place(s, rng, babble))
                if e is not None:
                    X.append(e); y.append(1)
        for i in range(n_hard):  # single words placed as « Talia » is: a quarter confusable, the rest any word
            sp = sps[i % len(sps)]
            s = synth(sp, random.choice(CONFUSABLE) if rng.random() < 0.25 else random.choice(WORDS_FR if words_for(sp) == "fr" else WORDS_EN))
            if s is None:
                continue
            e = feat.last16(place(s, rng, babble))
            if e is not None:
                X.append(e); y.append(0)
        stream = []
        for i in range(n_neg_sent):
            sp = sps[i % len(sps)]
            s = synth(sp, sentences(rng, 1, WORDS_FR if words_for(sp) == "fr" else WORDS_EN)[0])
            if s is not None:
                stream.append(s); stream.append(np.zeros(int(rng.uniform(0.1, 1.0) * SR), np.float32))
        return X, y, stream

    n = lambda k: max(10, int(k * a.scale))
    print("synthesising and computing features…", flush=True)
    X, y, stream = build(trainers, n(4000), n(12000), n(3000), 2)
    # the stream of other speech, cut in windows: every embedding window of noisy 30 s pieces
    neg_windows = []
    full = np.concatenate(stream) if stream else np.zeros(CLIP, np.float32)
    for i in range(0, len(full) - CLIP, 30 * SR):
        piece = full[i: i + 30 * SR]
        piece = piece * (rng.uniform(1500, 20000) / (np.abs(piece).max() + 1e-9)) + noise(len(piece), rng) * rng.uniform(10, 300)
        e = feat.embeddings(np.clip(piece, -32768, 32767))
        neg_windows += [e[j: j + 16] for j in range(0, len(e) - 15)]
    for _ in range(n(1000)):  # noise alone
        e = feat.last16(np.clip(noise(CLIP, rng) * rng.uniform(5, 2000), -32768, 32767))
        if e is not None:
            neg_windows.append(e)
    X += neg_windows; y += [0] * len(neg_windows)
    X = np.stack(X).astype(np.float32).reshape(len(X), -1); y = np.array(y, np.float32)
    if a.negatives:  # real speech, music and noise (ACAV100M), the bulk of what the phone will hear
        real = np.load(a.negatives, mmap_mode="r")
        take = min(len(real), int(400000 * a.scale) if a.scale < 1 else len(real))
        R = np.asarray(real[:take], dtype=np.float32).reshape(take, -1)
        X = np.concatenate([X, R]); y = np.concatenate([y, np.zeros(take, np.float32)])
        print(f"{take} windows of real audio added as negatives", flush=True)
    pos = float(y.sum()); neg = float(len(y) - pos)
    w = np.where(y == 1, 1.0, pos / neg * 3).astype(np.float32)  # false wakes cost more than a missed word
    print(f"{int(pos)} positive and {int(neg)} negative examples in {time.time() - t0:.0f} s", flush=True)

    p = train(init(rng), X, y, w, rng, epochs=int(os.environ.get("EPOCHS", "30")))
    model = os.path.join(a.out, "talia.onnx")
    export(p, model)

    # ---- measures on the held-out speakers, through the exported model and the streaming path ----
    print("measuring on held-out speakers…", flush=True)
    sess = ort.InferenceSession(model)
    Xp, yp, hstream = build(held, n(600), n(1200), n(800), 1)
    caught = {}
    for th in (0.3, 0.5, 0.7, 0.8, 0.9):
        pos_s = [float(sess.run(None, {"x": e[None].astype(np.float32)})[0][0][0]) for e, t in zip(Xp, yp) if t == 1]
        caught[th] = float(np.mean([s >= th for s in pos_s])) if pos_s else 0.0
    hard = [float(sess.run(None, {"x": e[None].astype(np.float32)})[0][0][0]) for e, t in zip(Xp, yp) if t == 0]
    hfull = np.concatenate(hstream) if hstream else np.zeros(CLIP, np.float32)
    hfull = np.clip(hfull * (8000 / (np.abs(hfull).max() + 1e-9)) + noise(len(hfull), rng) * 50, -32768, 32767)
    e = feat.embeddings(hfull)
    hs = np.array([float(sess.run(None, {"x": e[j: j + 16][None].astype(np.float32)})[0][0][0]) for j in range(0, len(e) - 15)])
    hours = len(hfull) / SR / 3600
    fa = {}
    for th in caught:
        wakes, last = 0, -100
        for j, s in enumerate(hs):  # one wake per 2 s at most, as on the phone
            if s >= th and j - last > 25:
                wakes += 1; last = j
        fa[th] = wakes / hours if hours > 0 else 0.0
    fa_real = {}
    if a.validation:  # about 11 h of real audio, one window every 80 ms, as the phone sees it
        v = np.load(a.validation, mmap_mode="r").astype(np.float32)
        wins = np.lib.stride_tricks.sliding_window_view(v, (16, 96))[:, 0]
        sc = np.concatenate([score(p, np.ascontiguousarray(wins[i: i + 20000])) for i in range(0, len(wins), 20000)])
        vh = len(v) * 0.08 / 3600
        for th in caught:
            wakes, last = 0, -100
            for j in np.where(sc >= th)[0]:
                if j - last > 25:
                    wakes += 1; last = j
            fa_real[th] = wakes / vh
        print(f"real audio: {vh:.1f} h", flush=True)
    report = {"caught": caught, "false_wakes_per_hour": fa, "false_wakes_per_hour_real_audio": fa_real, "hard_negatives_over_0.5": float(np.mean([s >= 0.5 for s in hard])) if hard else 0.0,
              "held_out_speech_hours": round(hours, 3), "examples": {"positive": int(pos), "negative": int(neg)},
              "speakers": {"train": len(trainers), "held_out": len(held), "piper": bool(piper and piper.voices)}, "seconds": round(time.time() - t0)}
    # the threshold: the lowest that keeps false wakes under 1 per hour of non-stop speech (a day holds far less)
    bar = fa_real or fa  # the real audio when given: the synthetic speech is made of near-misses on purpose
    th = next((t for t in sorted(caught) if bar[t] <= 1.0), 0.9)
    report["bar"] = "real audio" if fa_real else "synthetic speech"
    report["threshold"] = th
    json.dump(report, open(os.path.join(a.out, "report.json"), "w"), indent=2)
    print(json.dumps(report, indent=2))


if __name__ == "__main__":
    main()
