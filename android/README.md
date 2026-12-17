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

On first launch it asks for the assistant's address (`https://…`). Its version is the assistant's `VERSION`.

## Building

No Android SDK in the assistant's image: the CI job `android app` (`.github/workflows/tests.yml`) builds the debug APK
with the runner's SDK, JDK 17 and Gradle. Locally, with an Android SDK: `cd android && gradle assembleDebug`.

A release APK is signed only with the owner's key, given to the build through `TALIA_KEYSTORE`,
`TALIA_KEYSTORE_PASSWORD`, `TALIA_KEY_ALIAS` and `TALIA_KEY_PASSWORD`. No key ever goes in this public repository.

## Not yet

- The headset button with the screen off (a media session in a foreground service), and listening without opening
  the screen (the WebView does not record in the background).
- The signed APK downloaded from the assistant, and the update offered (J6-3).
- The wake word (J6b).
