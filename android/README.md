# Talia for Android

Talia's own app (1.266.0): her screens and her voice are on the phone; what she knows and does stays on the person's
assistant, reached through its API. No page of the assistant is shown inside.

| Part | What it holds |
| --- | --- |
| `core/` | Plain Kotlin, no Android: the pairing, the API, the answer cut into cards, the end of speech. The watch will share it. |
| `app/TaliaModel.kt` | The phone's side of the turn: lock screen, headset, microphone, meetings. |
| `app/Session.kt` | The assistant's address, its session and the person's choices, in the app's own files. |
| `app/Ear.kt`, `Headset.kt`, `Voice.kt`, `Tones.kt` | The microphone, a Bluetooth headset's, the phone's voice, the small sounds and vibrations. |
| `app/Notices.kt`, `WakeService.kt` | The permanent notification; the wake word. |
| `core/Sound.kt`, `Meeting.kt`, `app/Encoder.kt`, `MeetingService.kt` | A meeting: written on the phone as AAC, sent piece by piece, then its summary. |
| `app/Watch.kt`, `Quick.kt` | What waits, looked at every quarter of an hour; the side button, the tile, the widget. |
| `screens/Draft.kt`, `ui/Writing.kt` | The message being written and its files (1.324.0): held on the device until it is sent, then `POST /api/files` and their ids with `/api/chat`. |
| `screens/` | The screens and the turn (`Talk`) themselves, compiled into the phone's app and into the PC's (`desktop/`). Each side brings what is its own: `TaliaModel` and `Phone.kt` here. |
| `app/ui/` | The screens that are the phone's only. Colours: `res/values/colors.xml`, those of the dark theme of `web/public/app.css`. |

## Connecting

The code of `POST /api/devices/pair` (two minutes, one use) is exchanged for a session by `POST /api/pair`. It comes by:

- the QR code (`<address>/#pair=<code>`), read by the camera: connected at once, the person aimed at their own screen;
- the short code of six signs, typed with the address (five wrong tries end it);
- a link from the assistant's page (`talia://pair`): any page can make one, so the app shows the address and asks first.

The assistant writes its address into the app it serves (`assets/assistant.txt`, `ApkSigner::ADDRESS`), so it is already there
when it has to be typed. An address is kept only when `<address>/manifest.json` holds the member `talixio`
(`AssistantAddress.check`). The session goes to that address only, over https, and no redirect is followed. An update from the app
before 1.266.0 takes its session over (`Session.adoptEarlier`). The app's version is the assistant's `VERSION`.

## Dictating (1.327.0)

`core/Dictation` cuts the sound into parts at the pauses. The part being said goes to `POST /api/talia/hear?live=1` as it grows (1.5 s apart, one at a
time) and at each short pause, so its words show; a closed part, or the end, goes without `live`. What was sent in the last pause is not sent again. The
server answers `later` when it only writes down what is over (`Transcriber::live`: whisper.cpp, a provider without its key, a busy service): the parts are
then longer. `Talk.dictated` holds the turn: touched, it waits for `submit` or `correct`; called by name, by the headset or for an answer, it ends after
`EndOfSpeech.SILENCE_MS`. `onTaken` of `AssistantApi.chat` is the moment the assistant has the message.

## Tests

`gradle :core:test :app:testDebugUnitTest`: `core` against a small assistant (`FakeAssistant`), then the screens on the computer
(Robolectric). `-Dtalia.shots=<folder>` also writes each screen as a picture. What no test here covers: a real microphone, voice,
camera, and the wake word.

## A meeting (1.295.0)

`MeetingService` (a foreground service, started by a touch only) has two threads: one writes the sound to the app's own files, the other
sends it (`core/Meeting`): pieces of about five seconds to `/api/recordings/<id>/chunk`, and every half minute to `/live` for its words. Where it
stands is kept beside the sound (`meeting.json`): the network or the app can stop at any moment, the next step takes it up again. The sound is
deleted from the phone once the assistant has the whole of it. `GET /api/talia/meeting/<file>` says whether the summary is ready.

Every notification can be read on a locked phone: none says anything of the person's affairs, only that something waits or is ready.

## On a locked phone

The side button, the wake word and the permanent notification open the app over the lock screen, in whoever's hand. While the phone is
locked, `MainActivity` shows `ui/Covered` whatever the screen (the light and the app's own words), no card can be decided, and a sentence is
sent to the assistant only once unlocked (`TaliaModel.cover`, `unlocked`). Only stopping, and ending a meeting, work at once. What waits for the
unlocking is dropped when the code is refused, when the app leaves the screen, or after 30 seconds; nothing said to a locked phone is kept offline.

**The headset's button** (1.299.0). Android passes a long press on as `VOICE_COMMAND` (Bluetooth) or `VOICE_SEARCH_HANDS_FREE` (screen dark or
phone locked): the app opens over the lock screen, the screen lit for the turn, since Android gives the microphone only to what is visible.
`Headset` takes the Bluetooth microphone for one sentence. Behind the lock screen, `KeyguardManager.isDeviceLocked` can be false (a trusted
headset, a screen just gone dark, no code): whoever holds the phone only has to slide. Then, for a turn the headset called and only for it, the
answer is said (`TaliaModel.hidden`); the screen stays covered and no card can be touched. Whoever wears the headset may be far from the phone: when
a « yes » would decide something (`asked` of `GET /api/approvals`), the sentence waits for the unlocking, and she says so. The sentences that go carry `locked`: the server then does nothing by itself
(`QuickAnswers::mustUnlock`), and a tool that changes something becomes a request (`Tools::whileLocked`). Any app can send the
two intents, so they count only while a headset is there; when it goes, she stops talking and the earlier rule is back. The screen stays lit for
the turn, not for the card it leaves.

## Building

No Android SDK in the assistant's image: the CI job `android app` (`.github/workflows/tests.yml`) builds the app and
runs its tests with the runner's SDK, JDK 17 and Gradle. Locally, with an Android SDK: `cd android && gradle assembleDebug`.

A release APK is signed only with the owner's key, given to the build through `TALIA_KEYSTORE`,
`TALIA_KEYSTORE_PASSWORD`, `TALIA_KEY_ALIAS` and `TALIA_KEY_PASSWORD`. No key ever goes in this public repository.

## Signed by your assistant, nothing to set up (1.133.0)

On each push to `main` that touches `android/` or `VERSION`, the workflow *android build* publishes the unsigned
release APK and a description (`talia-unsigned.json`: version, sha256) in the pre-release `talia-build`. A server
installed with `install.sh`, or run with Docker (1.258.0), fetches it (`TaliaApp::refresh`, from the worker and from
*Download Talia*, `TaliaGet`; at once with `talixio talia-apk fetch`), checks the sha256, signs it with its own key (`ApkSigner`: RSA 3072, made once in
`<data>/android/`, never leaves the server) and serves it. Android installs it from the link; the next versions carry
the same key and install over it.

The signature is the JAR (v1) scheme, which Android accepts only for `targetSdk` ≤ 29: the app targets 29 for that
reason. The CI job `android app` verifies the PHP signature with `apksigner verify`. `TALIXIO_TALIA_BUILD` = `off`, `on`
or another description URL; an APK installed by hand with the owner's key (below) is never replaced.

## A test build, before the key exists (1.131.0)

Actions → *android release* → *Run workflow* without the secrets below makes a pre-release `talia-<VERSION>-test`: the
debug APK (id `com.talixio.talia.test`, version `<VERSION>-test`), signed with the runner's throwaway key. Open it on the
phone from the release page and install it (allow installs from the browser once). It sits beside the signed app; each
test build has another key, so uninstall it before installing the next one. The assistant does not serve it.

## The signed APK, served by the assistant (1.126.1)

1. Once: make a keystore (`keytool -genkeypair -v -keystore talia.jks -alias talia -keyalg RSA -keysize 4096 -validity
   10000`), keep it safe, and add the repository secrets `TALIA_KEYSTORE_B64` (`base64 -w0 talia.jks`),
   `TALIA_KEYSTORE_PASSWORD`, `TALIA_KEY_ALIAS`, `TALIA_KEY_PASSWORD`.
2. Actions → *android release* → *Run workflow*: a release `talia-<VERSION>` holds the signed APK.
3. On the assistant's server: `talixio talia-apk talia-<VERSION>.apk <VERSION>`. Talia's screen then shows *Get Talia for
   Android* on an Android phone, and the app shows the update when the server holds a newer version.

## Not yet

The watch, notifications at once (they come within a quarter of an hour, later while the phone sleeps), what is said offline sent with
the app closed: `docs/ROADMAP.md`.

## The wake word « Talia » (1.164.0)

`WakeService` (a foreground service, only while the person has *Answer when I say « Talia »* on) reads the microphone
80 ms at a time and gives each chunk to `WakeDetector`: openWakeWord's pipeline on ONNX Runtime (melspectrogram →
embedding → the word's model), the same arithmetic as openWakeWord's Python streaming code. The three models come from
the assistant (`GET /api/talia/wake`, then `/api/talia/wake/<name>.onnx`, with the app's session) and are kept
by their sha256 in the app's files. On the word, the service releases the microphone and opens Talia listening
(straight with *Display over other apps*, otherwise through a full-screen notice); it listens again when Talia is back to rest (`WakeService.resume`). Only `arm64-v8a` is built (ONNX Runtime's
native library); it is compressed in the APK so that the server's re-signing keeps it valid.

The model is trained by `tools/wakeword/train.py` in the workflow *talia wake word*, which publishes it on the pre-release `talia-wake` only
when it holds the bar. It learns « Talia » from about a thousand synthetic voices (Piper's, given the French sounds) against 44 h of real audio
and 78 h of people reading aloud in French and English. What the training taught us, to check before changing it:

- **listen to what a voice says, or at least measure it**: two of Piper's French voices ramble for several seconds on a single word. More than a
  third of the examples said something else than « Talia », and no model could learn from them (`clips.SHORTEST_WORD`, `LONGEST_WORD`);
- **the place must never tell the word**: when every « Talia » came with an echo and noise, one said in a quiet room was missed
  (`sound.QUIET`); the words around it are mostly real people's, as in what it is told from;
- **what a home hears is speech**: without real French readers, French speech woke it three times as often;
- **look at which « Talia » are missed**: at 70 % caught, it was 88 % near the phone in a quiet place and 59 % in noise. A wider network alone
  changed nothing; twice the examples, more of them in noise, and learning the word up to 0.8 s after its end, did (`clips.HEARD_AFTER`,
  `clips.TRAINING_QUIET`). The measures keep their own places (`sound.QUIET`): change them, and the figures no longer compare;
- **the weights are in `tools/wakeword/start.npz`**, and the workflow only measures them (`--rounds 0`, 1.312.0): 80.0 % on 4,500 « Talia » made there, 81.2 % on those made aside, so no margin above the bar. They are the mean
  of three stages trained aside by the same code. More rounds in the workflow (its *rounds* input), on examples all made anew, fell to 61-70 %, whatever
  the share of close words: compare before keeping a round. The voices of the measures come from `--seed` and from the list of voices: change
  either, and a voice they learnt would measure them. Start from nothing then.
