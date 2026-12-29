# Talia for Windows

A real application (1.314.0), in Kotlin and Compose for Desktop. Her screens and her turn are the phone's: `android/screens` and `android/core` are
compiled here as they are. This folder holds what is the PC's own.

| Part | What it holds |
| --- | --- |
| `Main.kt` | The window, the icon near the clock, the bubble; `--hidden`, `--quit`, `--check <file>`. |
| `PcModel.kt` | The PC's side of the turn (`Talk`): the wake word, the connection, what waits. |
| `PcAccount.kt`, `Folder.kt` | The address, the session and the choices: `%APPDATA%\\Talia\\talia.json`. |
| `Given.kt` | Files and pictures pasted, dropped or chosen. |
| `Gestures.kt` | What the assistant may ask of the PC (1.330.0): the closed list, checked here, and Windows' part of it. |
| `Connection.kt` | « Connect this PC »: the assistant's page brings a one-use code back to 127.0.0.1. |
| `Microphone.kt`, `WaveIn.kt`, `Consent.kt`, `Wake.kt`, `WindowsVoice.kt`, `Sounds.kt` | Windows' microphone and voice, the word « Talia ». |
| `ui/` | The window's layouts, the first start, the settings, the bubble. `Pc.kt`: what the shared screens ask of their device. |
| `src/main/words` | What a PC says otherwise than the phone. Every other word comes from the phone's `res/` (`buildSrc`, `Words`). |
| `installer.iss` | The installer (Inno Setup). |

## Rules

- The session goes to the assistant's address only, over https. The page's answer is taken once, with the `state` given to the browser.
- A program of Windows is started by its full path in System32, never by its name. What is said goes to the voice on its input, never in a command.
- `talia.log` says what went wrong, never what was said.
- The installer needs no administrator. `TaliaPc::download` adds the assistant's address at its end (`TaliaPc::MARK`): the installer leaves it for Talia.

- The PC goes for its orders (`/api/talia/pc/orders`, every two seconds), only while « Talia may act on this PC » is on and the session unlocked; nothing comes in.
  `Gestures.kt` refuses what is not on its list, whatever the assistant asks: a new gesture is a decision of the person, with its test of what it refuses.
  No program, no command, no Office file with macros.

## Tests

`gradle test`: the PC's own parts, then the window, clicked against a small assistant. `-Dtalia.shots=<folder>` writes the screens.
The workflow *talia pc* also builds the installer, installs it on a real Windows, connects it, has it answer aloud into a file, installs it over
and removes it (`InstalledTest`). What no test covers: a real microphone, and the word « Talia » said by a person.

To run it from here: `gradle run`.
