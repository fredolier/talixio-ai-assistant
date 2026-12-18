# Talia's wake word on Android: choosing the engine (J6-4)

> Status: study, 18 December 2026. Nothing is built. Decides what J6-1 (the wake word « Talia » in the Android app)
> is coded with. The targets come from the PRD: 9 times out of 10 at 2 m, fewer than one false wake a day, offline,
> nothing sent anywhere before the word is heard.

## The candidates

| Engine | Licence | Custom word « Talia » | On Android | Accuracy (published) | Cost |
|---|---|---|---|---|---|
| **Picovoice Porcupine** | proprietary | yes, in their console | official SDK | the best known | **out**: the free tier stopped on 30 June 2026, keys disabled, the SDK will not start without one; « no non-commercial tier planned » |
| **openWakeWord** (ONNX) | Apache 2.0 | yes: trained from synthetic voices (Piper TTS, French voices exist), free Colab notebook | ONNX Runtime Android; a Kotlin wrapper exists (openwakeword-android-kt, Apache 2.0, young: ~20 stars) | 46 % at 0.5 false wakes/hour on LiveKit's own noisy « party » benchmark (biased towards LiveKit's models) | free |
| **livekit-wakeword** (ONNX, Apache 2.0) | Apache 2.0 | yes: synthetic, 1,000 clips; training needs a CUDA GPU or an Apple-silicon Mac and a LiveKit Cloud account for the voices (~1 h on an M4 Pro) | no Android runtime shipped: the ONNX model (~7 MB) runs on ONNX Runtime Android, the audio features to port in Kotlin | 89 % at 0.5 false wakes/hour on the same benchmark | free, a LiveKit Cloud account for training |
| **microWakeWord** (TFLite) | Apache 2.0 | yes, trained like openWakeWord | TFLite runs on Android; made for ESP32 | close to openWakeWord | free |
| **Vosk** keyword spotting | Apache 2.0 | no training: a grammar `["talia", "[unk]"]` over the French model (~40 MB) | official Android library | not measured for one word; a full recogniser listening: more CPU, more false wakes | free |

## Recommendation

1. **openWakeWord format on ONNX Runtime Android**, one model « Talia » trained with French and English synthetic voices.
   Free, no account, a Kotlin wrapper to start from, the same ONNX runtime as option 2.
2. Measured on Fred's phone against the targets (9/10 at 2 m, < 1 false wake a day, battery over a day in the
   foreground service of 1.124). If it misses them, **train a livekit-wakeword model** for the same runtime (better
   published accuracy; needs a GPU and a LiveKit Cloud account for one training).
3. Not Porcupine (no free key any more), not Vosk as the main engine (CPU, false wakes), kept as a fallback to
   **confirm** the word after a wake (two stages: a cheap detector, then « was it really Talia? » for 1 s).

## What J6-1 then builds
- A foreground listener (the permanent notification of 1.124) feeding 16 kHz audio frames to the detector, only
  while the user has turned it on; a visible marker while it listens; nothing recorded or sent before the word.
- On the word: the same flow as the talk button (POST /api/talia/hear), with a sound.
- A sensitivity setting and a « false wake » button that keeps nothing but a counter (to tune the threshold).
- The model file shipped in the APK (Apache 2.0 licences listed in the app's About).

Sources: Picovoice's end of the free tier (Home Assistant community, 2026); the openwakeword-android-kt and
livekit-wakeword repositories on GitHub (licences, training, benchmark).
