"""
What is said in Talia's training, and who says it: Piper's neural voices (a folder of *.onnx with their .onnx.json), given
phonemes and not text, so that an English speaker's voice says « Talia » as a French person does. No real voice is used.
"""
import json, os
from collections import namedtuple
import numpy as np
import onnxruntime as ort

RATE = 16000
Speaker = namedtuple("Speaker", "model id")

# How a French person says it, then the English way for one in seven.
TALIA_FR = ["talja", "tˈalja", "taljˈa", "taljˈa", "taljˈa", "taljaː", "talˈia", "talijˈa", "tˈalia"]
TALIA_EN = ["tˈæliə", "tˈɑːliə", "tˈɑːljə"]
ENGLISH_SHARE = 1 / 7

# What sounds close, in phonemes. Never a word that holds the whole « talia » (Italia, Natalia, « ta lie a… »): it would teach to miss.
CLOSE = ["italˈi", "dˈalja", "dalˈi", "dalidˈa", "natalˈi", "taitˈi", "talˈɔ̃", "tajˈœʁ", "tajˈe", "talˈɛs", "ameljˈa", "ostʁalˈi", "malˈja", "ɡalˈja",
         "tanjˈa", "kaljˈa", "ʒyljˈa", "aljˈa", "valjˈa", "paʁtˈi", "talˈɑ̃", "atalˈɑ̃t", "taljatˈɛl", "tˈaj", "ʁeali", "italjˈɛ̃", "bataljˈɔ̃", "medˈaj",
         "talisˈmɑ̃", "tabljˈɛ̃", "pjˈa", "ilja", "ilijˈa", "sa va", "vwalˈa", "alˈo", "a tabl", "la taj", "ta la", "tylˈa", "tˈali", "tˈæli", "dˈeɪli", "ɪtˈæliən", "tˈælənt",
         "tˈɛl mˌiː", "ðə tˈeɪl", "tˈɑːnjə", "dʒˈuːliə", "əstɹˈeɪliə", "ta li", "ta ljɛ̃", "pˈalja", "talɛʁ", "talˈœ̃", "tajˈa", "taʁjˈa", "tasjˈa", "satja", "fatja"]
VOWELS, CONSONANTS = "aeiouyɛɔøœə", "bdfɡklmnpʁstvzʃʒ"

SENTENCES_FR = """Tu peux me rappeler demain matin pour la facture ? | Il y a déjà quelqu'un dans le bureau. | On part en Italie la semaine prochaine. |
Je t'ai laissé un message hier soir. | La réunion commence à dix heures. | Est-ce que tu as lu le dernier rapport ? | Il faut tailler la haie avant l'hiver. |
C'est la taille au-dessus, je crois. | Le client attend une réponse depuis lundi. | On mange quoi ce soir ? | Mets la table, s'il te plaît. | Le total est à la dernière ligne du tableau. |
Je ne sais pas ce qu'il a dit. | Elle a oublié son téléphone à l'atelier. | Il a plu toute la journée. | Tu l'as vu, toi, le film ? | Nathalie arrive avec Amélie vers midi. |
Le train de Lyon a du retard. | On en parle demain, d'accord ? | Attends, je regarde dans mon agenda. | Ça y est, c'est envoyé. | Voilà, tout est prêt. | Il y a la pluie, là-bas. |
Ils ont travaillé toute la nuit sur le projet. | La salle est réservée jusqu'à midi. | Le chien aboie dès qu'on sonne. | Une bataille se prépare. | J'ai acheté du pain et du fromage. |
Les enfants jouent dans le jardin. | Il a l'air malade aujourd'hui. | Où est-ce que tu as mis les clés ? | On a gagné, trois à deux. | Le serveur redémarre toutes les nuits. | Allez, à la prochaine !""".replace("\n", " ").split(" | ")
SENTENCES_EN = """Can you send me the report before noon? | The italian place is closed on Monday. | We talked about it yesterday. | I'll tell you what happened. | It is totally fine with me. |
She has a real talent for this. | Daily backups run at night. | The tail of the plane was damaged. | Let me know when you arrive. | He lives in Australia now.""".replace("\n", " ").split(" | ")


def close_to_talia(rng):
    """A word that is not « Talia » and sounds like it: one of the list, or « Talia » with one of its sounds changed."""
    if rng.random() < 0.5:
        return str(rng.choice(CLOSE))
    s = list("talja")
    i = int(rng.integers(0, 5))
    s[i] = str(rng.choice([c for c in (VOWELS if s[i] == "a" else CONSONANTS) if c != s[i]]))
    if rng.random() < 0.3:
        s.insert(3, "i")
    return "".join(s)


def talia(rng):
    return str(rng.choice(TALIA_EN if rng.random() < ENGLISH_SHARE else TALIA_FR))


class Voices:
    def __init__(self, folder):
        self.folder, self.config, self.session, self.spoken = folder, {}, {}, {}
        for name in sorted(n[:-5] for n in os.listdir(folder) if n.endswith(".onnx")):
            with open(os.path.join(folder, name + ".onnx.json")) as f:
                self.config[name] = json.load(f)
        if not self.config:
            raise SystemExit(f"no Piper voice in {folder}")
        self.speakers = [Speaker(name, i) for name, c in self.config.items() for i in range(max(1, c["num_speakers"]))]

    def _session(self, name):
        if name not in self.session:
            o = ort.SessionOptions(); o.intra_op_num_threads = 1; o.log_severity_level = 3
            self.session[name] = ort.InferenceSession(os.path.join(self.folder, name + ".onnx"), o)
        return self.session[name]

    def phonemes(self, text, language):
        if (text, language) not in self.spoken:
            from piper_tts.phonemize_espeak import EspeakPhonemizer
            self.spoken[text, language] = "".join("".join(s) for s in EspeakPhonemizer().phonemize(language, text))
        return self.spoken[text, language]

    def say(self, who, phonemes, rng):
        """The sound at RATE, without the silence around it; None when nothing came out."""
        c = self.config[who.model]
        ids = [1, 0]  # « ^ » then a pad between two sounds, « $ » at the end: Piper's own order
        for p in phonemes:
            for i in c["phoneme_id_map"].get(p, []):
                ids += [i, 0]
        ids.append(2)
        ask = {"input": np.array([ids], np.int64), "input_lengths": np.array([len(ids)], np.int64),
               "scales": np.array([rng.uniform(0.4, 0.95), rng.uniform(0.75, 1.45), rng.uniform(0.5, 1.0)], np.float32)}
        if c["num_speakers"] > 1:
            ask["sid"] = np.array([who.id], np.int64)
        a = self._session(who.model).run(None, ask)[0].reshape(-1).astype(np.float32)
        rate = c["audio"]["sample_rate"] * rng.uniform(0.85, 1.18)  # read a little faster or slower: another voice's height
        n = int(len(a) * RATE / rate)
        if n < RATE // 20:
            return None
        a = resample(a, n)
        loud = np.where(np.abs(a) > 0.03 * np.abs(a).max())[0]
        return a[loud[0]: loud[-1] + 1] if len(loud) else None


def resample(a, n):
    """To n samples, the sounds above the new rate's half taken out first."""
    f = np.fft.rfft(a)
    keep = min(len(f), n // 2 + 1)
    g = np.zeros(n // 2 + 1, f.dtype); g[:keep] = f[:keep]
    return (np.fft.irfft(g, n) * (n / len(a))).astype(np.float32)
