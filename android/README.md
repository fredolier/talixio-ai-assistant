# Talia for Android

A small app around the assistant's Talia screen (task J6a, `docs/design/talia/`): the page `#talia` of your assistant in
a WebView, signed in like in the browser, plus what a WebView cannot do by itself:

- the phone's voice (Android TextToSpeech), offered to the page as `window.TaliaNative` (`ready()`, `speak(text, lang,
  id)`, `stop()`); the page is told when the voice ends with `taliaSpokenNative(id)`;
- the microphone permission, for the assistant's own address only;
- a **Speak** shortcut on the home screen (long press on the icon), and the headset's button while the app is open:
  both call `taliaToggle()`;
- only your assistant's `https` address is shown inside; any other link opens in the browser;
- a permanent notification « Talia · Touch to speak » (1.124.0), in the shade and on the lock screen: a touch opens Talia
  over the lock screen, listening. Posted by the app itself: no service, nothing runs in the background.

The assistant writes its own address into the app it serves (`assets/assistant.txt`, `ApkSigner::ADDRESS`): the first launch
opens on it. A build without it asks. An address typed is kept only when `<address>/manifest.json` holds the member `talixio`
(`AssistantAddress.check`); it can be changed from Talia's settings and the sign-in page (`TaliaNative.changeAddress()`), a long
press on the icon, and whenever the page cannot be reached or is not an assistant's. Its version is the assistant's `VERSION`.

## Building

No Android SDK in the assistant's image: the CI job `android app` (`.github/workflows/tests.yml`) builds the debug APK
with the runner's SDK, JDK 17 and Gradle. Locally, with an Android SDK: `cd android && gradle assembleDebug`.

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

- The headset button with the screen off (a media session in a foreground service), and listening without opening
  the screen (the WebView does not record in the background).
- The wake word (J6b).

## The wake word « Talia » (1.164.0)

`WakeService` (a foreground service, only while the user has ticked *Wake word* on Talia's screen) reads the microphone
80 ms at a time and gives each chunk to `WakeDetector`: openWakeWord's pipeline on ONNX Runtime (melspectrogram →
embedding → the word's model), the same arithmetic as openWakeWord's Python streaming code. The three models come from
the assistant (`GET /api/talia/wake`, then `/api/talia/wake/<name>.onnx`, with the page's session cookie) and are kept
by their sha256 in the app's files. On the word, the service releases the microphone and opens Talia listening
(straight with *Display over other apps*, otherwise through a full-screen notice); Talia's page calls
`TaliaNative.wakeIdle()` when it is back to rest, and the service listens again (after a minute at most otherwise).
The page's bridge: `wakeSupported()`, `wakeIsOn()`, `wake(on)`, `wakeIdle()`. Only `arm64-v8a` is built (ONNX Runtime's
native library); it is compressed in the APK so that the server's re-signing keeps it valid.

The model is trained by `tools/wakeword/train.py` (synthetic voices: espeak-ng, and Piper's when present) in the
workflow *talia wake word*, which publishes it on the pre-release `talia-wake` only when it holds the bar.
