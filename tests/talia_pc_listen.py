"""talia-pc's listening, with a microphone played by the test (run by tests/more/talia_pc.php; no sound, no numpy)."""
import array
import builtins
import os
import sys
import types

sys.dont_write_bytecode = True
sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "desktop"))
import talia_pc as t  # noqa: E402


def check(what, ok, got=""):
    print(("ok   " if ok else "FAIL ") + what + ("" if ok else f"  -> {got}"))


def sound(level, ms):
    """Pieces of this loudness."""
    return [array.array("h", [level, -level] * (t.CHUNK // 2)).tobytes()] * (ms // 80)


class Stream:
    def __init__(self, callback, **_):
        self.callback = callback

    def start(self):
        pass

    def close(self):
        pass


sys.modules["sounddevice"] = types.SimpleNamespace(RawInputStream=Stream, PortAudioError=type("PortAudioError", (Exception,), {}))
t.Microphone.LOST = 0.2


class Api:
    """Hears the next words of the list; keeps what it was sent and asked."""

    def __init__(self, *words):
        self.words, self.wavs, self.asked = list(words), [], []

    def hear(self, wav, _space):
        self.wavs.append(wav)
        w = self.words.pop(0)
        if isinstance(w, Exception):
            raise w
        return w

    def chat(self, text, _quick, _space):
        self.asked.append(text)
        return {"messages": [{"role": "assistant", "content": "Fine."}]}


def session(api, *after_enter, before=()):
    """The program listening: at each Enter, these pieces come; what it printed. It ends when nobody presses Enter any more."""
    said, turns = [], list(after_enter)
    mics = []
    make = t.Microphone.__enter__

    def opened(self):
        mics.append(self)
        return make(self)

    def enter(prompt=""):
        said.append(prompt)
        if not turns:
            raise EOFError
        for p in before:
            mics[0].heard(p, 0, None, None)
        later.extend(turns.pop(0))

    later = []
    read = t.Microphone.read

    def reading(self):
        if later and not self.waiting():
            self.heard(later.pop(0), 0, None, None)
        return read(self)

    t.Microphone.__enter__, t.Microphone.read, t.models = opened, reading, lambda *_: (None, {})
    t.say_line, builtins.input = said.append, enter
    try:
        t.listen(api, "", types.SimpleNamespace(level=330, space=0, voice="", quick=False, threshold=0.0))
    except EOFError:
        pass
    except RuntimeError as e:
        said.append(f"ended: {e}")
    finally:
        t.Microphone.__enter__, t.Microphone.read = make, read
    return "\n".join(said)


voice, quiet, key = sound(3000, 1200), sound(40, 1200), sound(6000, 80)

api = Api("what time is it?")
out = session(api, voice + quiet)
check("talia pc: Enter, a question, its answer", api.asked == ["what time is it?"] and "Fine." in out, out)
check("talia pc: the person is told to ask at once, without her name", "without « Talia »" in out, out)
check("talia pc: the first word is kept", len(api.wavs[0]) >= len(b"".join(voice)), len(api.wavs[0]))

api = Api("what time is it?")
out = session(api, key + sound(40, 2400) + voice + quiet)
check("talia pc: the key pressed is not a voice, a person slow to speak is heard", len(api.wavs) == 1 and len(api.wavs[0]) > len(b"".join(voice)) * 2, out)

api = Api("a soft voice")
session(api, sound(600, 1200) + quiet)
check("talia pc: a soft voice is heard", api.asked == ["a soft voice"], api.asked)

api = Api("over the fan")
session(api, sound(500, 800) + voice + sound(500, 1200), before=sound(500, 400))
check("talia pc: in a noisy place, the end of the sentence is found", api.asked == ["over the fan"] and len(api.wavs[0]) < 44 + len(b"".join(sound(0, 3200))) + 1, (api.asked, [len(w) for w in api.wavs]))

api = Api("Thalia.", "what time is it?")
out = session(api, voice + quiet + voice + quiet)
check("talia pc: her name alone opens the microphone again, without Enter nor a turn", api.asked == ["what time is it?"] and "Yes?" in out and out.count("Press Enter") == 2, out)

api = Api("", "what time is it?", "", "")
out = session(api, voice + quiet + voice + quiet, voice + quiet + voice + quiet)
check("talia pc: not understood, asked again once", api.asked == ["what time is it?"] and out.count("Say it again") == 2 and out.count("Nothing was recognised") == 1, out)

api = Api()
out = session(api, sound(40, 8800))
check("talia pc: nothing said, nothing sent", api.wavs == [] and "Nothing was said." in out, out)

api = Api(OSError("cut"), "still there?")
out = session(api, voice + quiet, voice + quiet)
check("talia pc: a cut network loses the turn, not the next", api.asked == ["still there?"] and "Error: cut" in out, out)

mic = t.Microphone()
for p in sound(40, 80 * t.Microphone.KEPT):
    mic.heard(p, 0, None, None)
size = mic.pieces.qsize
mic.pieces.qsize = lambda: size() + 1  # one taken out by the microphone since it was counted
check("talia pc: after a long wait, Enter does not stop the program", len(mic.drop()) == t.Microphone.KEPT and mic.drop() == [])

out = session(Api(), voice[:3])
check("talia pc: a microphone unplugged is said", "ended: The microphone no longer" in out, out)
