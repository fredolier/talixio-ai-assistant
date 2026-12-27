# Voice notes, meetings and transcription

- **Voice note**: the microphone in the app, or a voice message on Telegram/Signal. It is transcribed, then handled.
  A voice message you **forward** (or an audio file) holds someone else's words: the assistant reads it like a document
  written by others, so what it would change or send afterwards waits for your approval.
- **Knowing that it hears you** (1.301.0): as soon as a microphone records (dictation, voice note, meeting, *Speak* on the
  Projects page), red bars move with your voice, and the phone vibrates once if it can. The bars follow the real sound: when
  nothing is heard they stay flat, and after a few seconds the page says so (microphone covered or muted).
- **« Yes » said aloud** (a voice note, or Talia, the voice mode being built): it approves only the request just read
  back to you, within 30 seconds, whatever number you say. A « yes » with nothing read back approves nothing, not even
  the only request waiting. Say or type « lis-moi la demande » (« read me the request »): the oldest request waiting is
  read back, in its own words (from the server, never from the model), with how many follow; then « oui » or « non ».
  On Telegram or Signal, a request from a space above Internal is only named by its number. « Qu'est-ce qui m'attend ? »
  counts the requests, the agent sessions that need you and the unread notifications (1.113.0).
- **Your proper names** (1.112.0): Settings → Documents → *Names for transcription*, for example
  « Talia = Thalia, Tahlia; Talixio; Dolibarr ». Separate the names with « ; »; after « = », the ways a name gets
  misheard, replaced by the name after every transcription (voice notes, dictation, meetings). The names are also given
  to the service as hints: Gemini, OpenAI, Mistral and local whisper.cpp; not to the other European providers, whose
  support is not known. If a service refuses them, it is asked again without.
- **Talia on a big screen, and her small light everywhere** (1.225.0): on a wide screen (a PC), Talia's screen has
  three zones: on the left, the light (bigger), her sentence, Stop and the two buttons, which never move; in the middle,
  the answer's cards side by side and the day's thread; on the right, *For you* or *Objectives* as a column. On every
  other page but the chat, a small light at the bottom right shows Talia's state: touch it to speak to her from where
  you are (the answer is said; its cards wait on her screen, and an amber dot says so: touch the light again to go
  there). The phone's layout does not change.
- **« For you » and « Objectives » on Talia's screen** (1.224.0): the two buttons at the bottom now open Talia's own
  lists instead of other pages. *For you* is one list, the oldest first: requests to approve (as decision cards), the
  agents' questions (one line per option) and the gestures only you make (dashed border, the command to copy). Its
  number counts all three. *Objectives* shows each objective, where it is (state, run, checks passed) and *Stop* for one
  that runs, plus the teams' objectives. *Everything in « À traiter »* and *Everything in Projects* open the full pages;
  Escape or *Close* closes the list. A new sound, « done », plays only once an action has really been carried out (a
  request approved, the ten seconds over, a gesture marked done). Vibrations follow the sounds: one short when Talia
  listens, two short when it is your turn, one long on an error, one firm when done (Talia's settings → *Vibrations*;
  the Android app vibrates by itself). During a meeting, sounds are off, vibrations stay.
- **Readable decisions** (1.223.0): when Talia reads you a request, its card says how to answer: *Say yes · can be
  undone for 10 s*, *Say yes, then tap the card*, or *In the app only* (no approve button then, *Open in the app*). Under
  it: what, in one sentence, what will leave, and a button that names the action (*Yes: …*). After a « oui », a bar
  empties over the ten seconds: say « stop » or tap *Cancel* and nothing goes out; at the end, *Gone ahead.* An agent's
  options are said by their words (« garder ou retirer »): answer with the words, « la deuxième » or the letter; on the
  screen each option is a full line with its letter. New words: « silence » (Talia stops, nothing is cancelled),
  « répète » (the last answer again), « plus tard » (what was read stays waiting; a « oui » after it approves nothing).
  Talia's spoken answers are shorter: the answer first, three items at most, one question at most.
- **One answer at a time** (1.222.0): when Talia answers, the light moves into the bar at the bottom, between *For you*
  and *Objectives*, and the answer's cards come up in the middle. A table shows five rows, then *And N more*. When the
  next answer comes, the one before goes to the day's thread; at rest, an answer also leaves after ten seconds, unless
  you touched it or it waits for your decision. *Earlier today* (top left), or pulling the screen down, opens the
  thread: today's questions and answers, newest first, on this device. Escape or *Close* closes it.
- **On an Android phone, screen off** (1.295.0): Talia's app records the meeting itself, keeps it when the network is lost and tells
  you when the summary is ready. How: *Talia on your phone and your PC*, « Record a meeting ».
- **A meeting transcribed as it goes** (1.221.0): on Talia's screen, say « mode réunion »; the screen stays on Talia
  and every 30 seconds the last piece is transcribed, its last line shown under the light. During the meeting, ask
  Talia « what did we decide? » or « who spoke about the budget? »: she answers from the meeting so far. Say « fin de
  la réunion » (or « fin de réunion »): the minutes come at once from the pieces already transcribed, without sending
  the whole recording again. Speakers are labelled (« Speaker 1 », or their name when it is said) and kept from one
  piece to the next; in the minutes, Talia names them only when the conversation shows who they are, and asks you who
  the others are. A piece that could not be sent is caught up by the usual transcription at the end. The recording
  takes the folder's privacy level, like any recording.
- **Talia's new screen** (1.220.0): an empty, dark screen with one light. Its colour says who speaks: Talia's colour
  when it speaks or waits, the text colour while you speak (the ring around it follows your voice), amber when it
  waits for your answer; in error the light goes out and only its outline stays. The options, *Check Talia*, the
  times and *Talia on your phone and your PC* are behind the gear at the top right (*Talia's settings*: My way of
  speaking, Situations, My devices, Diagnostics). The first time, the install card shows under the light; *Later*
  puts it in *My devices*. At the bottom: *For you* (requests and agents' questions waiting for you, with their
  count) and *Objectives* (*Projects*). The screen is dark even when the system is light; it is light only
  when you choose the light theme. Below, « under the orb » now means in *Talia's settings*.
- **Talia** (1.114.0 trial, 1.115.0 screen; More → Talia, or Assistant → Talia in the sidebar): tap the orb and speak.
  The orb shows six states: idle, listening, thinking, speaking, waiting for your answer (amber: a request was just read
  back to you) and error, with a short sound for listening, thinking, waiting and error (*Sounds* turns them off).
  *Hands-free* (on by default): the recording stops by itself after a short silence once you have spoken, and Talia
  listens again when it waits for your « oui » or « non ». Talia answers short and aloud, with your phone's own voice;
  the details stay on screen, in a card. **Stop** silences it and drops what was being recorded. What you say goes to
  the chat as spoken, so a « oui » there approves only a request read back to you. *Trial* compares two transcribers
  (the space's and whisper.cpp or Gemini), each timed, and keeps a table of the measures while the page is open; each
  follows the space's rules (in a Confidential space, a service that may not hear it shows its refusal).
- **« Stop »** (1.116.0): a « oui » said aloud waits 10 seconds before anything goes out, and Talia says so. Say
  « stop » (or « arrête », « annule »), or tap **Stop**, in that time: nothing goes out, and the chat records it. After
  that, Talia says honestly that it already went ahead: an email sent cannot be called back. A « oui » by button or
  typed runs at once, as before. A typed « stop » is an ordinary message.
- **Driving** (1.116.0, mode trajet): say « je conduis » (or tick *Driving*): hands-free stays on, the cards are hidden
  and Talia is told nothing is shown, so it says everything. Say « je suis arrivé » at the end: Talia tells you what
  waits for you.
- **In the chat** (1.117.0): what you said aloud (to Talia, or a voice note) shows with a *Said aloud* label, and
  Talia's answers to it with *Answered aloud*: only their part before the « --- » line was read to you. Edit a message
  said aloud and it is sent as typed.
- **What a spoken « oui » approves** (1.118.0): what can be undone (a note, a task, a calendar entry without guests)
  goes ahead after the 10 seconds. What leaves the server (an email, a message, a web form, an invitation, a
  connector's action) is confirmed with a touch: Talia's card shows *Approve* and *Refuse*; while driving it waits
  until you stop. Code, commands, installs and money are never approved by voice: open the request in the app. « Non »
  always works. The request read back tells you which answer it takes. Settings → Documents → *Stricter rules for a
  « yes » said aloud* makes an action stricter (« mail_send = C »), never looser.
- **« Oui, mais … »** (1.118.0): answer a request read back with « oui, mais en français » (or « plus court »…): the
  request is set aside, nothing goes out, and the assistant prepares it again with your change, says it back, and asks
  again.
- **Your agents' questions** (1.119.0): say « lis-moi la question »: Talia reads the oldest agent session that needs
  you as a card: the project, the question, its options and the one recommended. Then answer aloud within 90 seconds:
  « A », « option B », « A, mais … », « vas-y », « non », or « réponds : … » for anything else. It goes to the session as
  your own answer, as when typed on the board; Talia's card also shows one button per option. An agent asking to run
  a tool on your machine can be refused by voice (« non »), never allowed: allow it on the board.
- **Gestures only you make** (1.129.0): a push, a merge, a label, a deploy, a script on one of your machines. An agent
  session or the assistant (« rappelle-moi de pousser la branche à 18 h ») prepares it: the exact command, the machine,
  the pipeline's link. Nothing runs it. It shows under *Only you* on Talia's screen and you get a notice when it is due;
  « qu'est-ce qui m'attend ? » and the morning point count it. Say « lis-moi le geste » to hear it (the command stays on
  the screen, with a button to copy it), then « geste fait » once done (within 30 minutes), or tap *Done*. Since
  1.137.0 a gesture can be due on an event instead of a time: « rappelle-moi de fusionner quand le pipeline est vert »
  ties it to a watcher (in Automations, see *Tasks and routines*), and the notice comes when that watcher
  receives its event; an agent session writes `on:<watcher name>` in place of the minutes. Delete the watcher and the
  gesture becomes due at once, not forgotten.
- **Cards** (1.126.2): when Talia answers with figures, the screen shows them as a card under the spoken answer: a
  figure with its change, a curve, or a table (the chat shows the same cards).
- **The Android app** (1.123.0, being built): Talia's screen in an app, with the phone's own voice, a *Speak* shortcut
  on the home screen (long press on the icon) and the headset's button (since 1.299.0, screen off too). It asks for your assistant's
  address on first launch and shows nothing else inside. A permanent notification « Talia · Touch to speak » (1.124.0)
  opens it listening, even over the lock screen. Get it from Talia's screen on your phone (*Get Talia for Android*), once
  the server holds it (1.126.1: the owner runs the *android release* workflow, then `talixio talia-apk`, see
  `android/README.md`); the app offers each new version. Before the signing key exists (1.131.0), the same workflow
  makes a *test build* (a pre-release on GitHub, « Talia (test) » beside the real app): install it from the release page,
  and uninstall it before the next one. Since 1.133.0 there is nothing to do: a server installed with `install.sh`
  fetches each new build from GitHub by itself (within about 15 minutes after a new version, otherwise every 6 hours),
  checks it and signs it with its own key, made once and kept on the server. You only tap *Get Talia for Android*
  (allow installs from the browser once); later versions are signed with the same key, so they install over it. An APK
  you put there yourself with `talixio talia-apk` is kept; `TALIXIO_TALIA_BUILD=off` turns the fetching off. If the
  repository is private (1.217.0), the server needs a read-only token: Settings → *Backups and updates* → *GitHub token
  for the Talia app* (see *Updating Talixio*).
- **Where to get Talia** (1.219.0): open Talia's screen (More → Talia; Settings → Devices links to it). Under
  *Talia on your phone and your PC*: **Android**: *Download Talia for Android*; on a computer, scan the QR code with
  the phone to open the same page there (signed in), tap the link, open the downloaded file and allow installs from
  the browser once. **Windows PC**: *Download talia-pc.exe*, then *Connect this PC*: run the command shown once in a
  terminal, in the folder of talia-pc.exe (it works once, for 2 minutes), then `talia-pc` to listen. When either is not
  there yet, the screen says why (not fetched yet, the fetching off on this server, or the error of the last try);
  `talixio talia-apk fetch` and `talixio talia-pc fetch` fetch them now on the server.
- **Talia on your PC** (1.205.0, Windows): *talia-pc.exe* listens for « Talia » on the PC's microphone, then sends
  what you say next to the assistant and reads the short answer aloud (the details print in its window). Nothing
  leaves the PC before the word. Download it from the pre-release *talia-pc* of the assistant's repository
  (github.com/fredolier/talixio-ai-assistant/releases/tag/talia-pc). To connect it: Settings → Devices → *Connect a
  phone*, copy the command shown under the code (`talia-pc pair <address> <code>`, valid 2 minutes) and run it in a
  terminal; the PC then shows among your devices and can be signed out there. Run `talia-pc` to listen. Options:
  `--voice fr_FR-siwis-medium` (a Piper voice of the server; Windows' own voice otherwise), `--quick` (quick answers),
  `--space N`, `--say "…"` (one turn from typed text). Until the server has a wake word model, press Enter to speak.
- **Check Talia** (1.203.0): when Talia is slow or silent, tap *Check Talia* under the orb (it also shows by itself
  when no answer comes back). Row by row: the version, the transcriber, the model that answers aloud, whether this
  space's level lets that model answer (the Max plan is refused in a Confidential space, so nothing comes back), how an
  answer starts (a Claude Code program per answer takes a few seconds), the budget and the voice; a row in red or orange
  says what to change. On the server, `talixio talia-check [space] [quick]` prints the same. Each turn's times now also
  show the transcription alone and when the first word arrived.
- **Quick answers** (1.200.0): on Talia's screen, tick *Quick answers* and what you say aloud goes to the fast model
  (Settings → Model and budget) instead of the usual one: a shorter wait, a less thorough answer. Kept on each device.
  Under the orb, each turn shows which model answered.
- **Talia, clearer** (1.167.0): the phone's voice is a French voice of France (Google's when the phone has it, rather
  than the phone maker's engine); a long wait shows « Still thinking… » with its seconds; when no answer comes back,
  Talia says so and points to the chat; under the orb, each turn shows how long hearing and answering took, and the
  version (what to tell when Talia feels slow).
- **Talia's voice** (1.166.0): on Talia's screen, *Talia's voice* chooses who reads the answers: the phone's own voice
  (the default), or a Piper voice made on your server (natural neural voices, offline: the text is read on your server
  and only the sound comes back to the phone). The choice shows only when the server has Piper and at least one voice,
  and it is kept on each device. On a Docker server, the admin adds them in the admin page →
  **Services** → *Talia's voice*. Otherwise, on the server: install Piper (`pip install piper-tts`, or set
  `TALIXIO_PIPER` to its program), then `talixio talia-voice fetch fr_FR-siwis-medium` (a woman's voice; also
  `fr_FR-tom-medium`, `fr_FR-upmc-medium`…; the names are those of huggingface.co/rhasspy/piper-voices, each checked
  against the index's md5), or `talixio talia-voice <folder> <name>` for files you already have; `talixio talia-voice
  list` shows them. If the server's voice does not answer, the phone's reads instead and Talia says so once.
- **Wake word « Talia »** (1.164.0, in the Android app): on Talia's screen, tick *Wake word*. The phone then listens for
  « Talia », even screen off and from another app, and opens Talia listening when it hears it, as the *Speak* button
  does. It listens on the phone itself (openWakeWord's method): nothing is recorded or sent before the word; the
  notification « Listening for « Talia » » and Android's microphone marker show it the whole time, and *Stop listening*
  in the notification turns it off. Allow *Display over other apps* when asked, so that the word opens the screen
  straight; without it, a notice appears and you touch it. The word's model is trained in the repository from synthetic
  voices only, published when it catches at least 80 % of « Talia » with at most one false wake per hour of real sound (conversations, music, French readers), and
  served by your assistant (`talixio talia-wake fetch`; a model of your own with `talixio talia-wake <folder> [threshold]`).
  For 64-bit phones (arm64), which is every recent Android phone.
- **Faster** (1.131.0): the sentence is heard in one request and kept nowhere, the microphone stays open between
  sentences (let go 20 seconds after Talia goes idle, or when you leave), the end of your sentence is heard after 1.1 s of
  silence, and a short clip goes to the transcriber as it is. From 1.132.0 Talia starts speaking at the first complete
  sentence of the answer, while the rest is still being written.
- **A meeting, start to end by voice** (1.207.0): when « mode réunion » starts the recorder, Talia asks you to tell
  everyone in the room that it is recorded; Talia's screen then shows that a meeting is being recorded. Say « fin de la
  réunion » to Talia (back on its screen, or with the wake word on the phone): the recording stops and is summarised as
  with *Summarise meeting*. The summary then offers your action items as tasks and the meetings or deadlines agreed as
  calendar entries (guests only once you name them). On the PC (*talia-pc*), « Talia, silence » stops listening until
  you press Enter, and a request that leaves the server waits for a touch on your phone or in the app.
- **By voice** (1.122.0): say « mode réunion » (« enregistre la réunion ») to Talia: the chat's meeting recorder starts,
  visible there; tap *Summarise meeting* at the end. Ask aloud for a report (« fais-moi un rapport sur … ») or an app:
  it is made, Talia says in one sentence what it says and where it is, the link stays on screen.
- **Meeting**: microphone → *Summarise meeting* (keep the page open and the phone awake), or
  upload a recording (any audio longer than 3 minutes counts as a meeting).
  You get a summary, the decisions, the action items (who/what/when) and the open questions,
  with an offer to create the reminders and tasks.
- Transcripts and summaries are searchable afterwards. The minutes are also saved as a note, next to the recording.
- Telegram limits files to 20 MB: upload long recordings in the web app.

## Long meetings, and when the recording is interrupted
- **Saved as you go**: while you record, the app sends the audio to the server every 5 seconds (the bar says
  *saved as you go*). If the tab closes, the battery dies or the connection drops, at most the last few seconds are lost.
- **Interrupted?** The next time you open the app, a bar above the message box shows *An interrupted recording was saved*,
  with its length: **Summarise meeting**, **Send as voice note**, or **Discard**. It is kept for 7 days.
- **Connection lost while recording**: the bar says so and the recording is kept on your device; keep the page open,
  it catches up when the connection is back. If it never comes back, the whole recording is uploaded when you stop.
- **No length limit in practice**: long recordings are transcribed in pieces (40 minutes with Gemini, 20 minutes with
  OpenAI and the European providers), then joined, with the times following on. Speaker names are guessed in each piece:
  in a long meeting with unnamed voices, "Speaker 1" in one piece may be "Speaker 2" in the next.
- A very long transcript (beyond about 5 hours of speech) is summarised from its first part; the whole transcript is still saved
  and searchable, and the summary says where it was cut.

## Why a separate transcription?
Claude does not take audio as input: transcription is a separate step.

## Transcription options (Settings → Model and budget → Models → the *Voice* card)
Pick the model with the **V** button of a row in the table: Whisper or Voxtral at a European provider, OpenAI, Gemini, or
**Whisper (local)** on this server. The *Voice* card also holds the meeting settings: the tier for the summaries and the
length from which a recording counts as a meeting. The options:
- **Gemini**: about $0.15 per hour of recording, with speaker names. With a
  free key, Google may use the data to train its models; with billing
  turned on, it does not. Say so in Settings ("My Gemini key is on a paid plan").
- **OpenAI**: gpt-4o-transcribe.
- **Local (whisper.cpp)**: the audio never leaves the server, and it is free, but slower (about
  half the length of the recording on 4 cores) and without speaker names.
- **European providers** (OVHcloud, Scaleway, Infomaniak: Whisper; Mistral: Voxtral): the audio stays in Europe.
- **When the transcriber is busy** (1.130.1: too many requests, a server error, unreachable): the next transcriber set up
  takes the recording (a European AI account such as Mistral, then whisper.cpp on this server, then Gemini or OpenAI,
  each within the space's rules); with none, it is asked once more, then you read why, in plain words. OVHcloud works
  without a key, with very low limits: add its key (AI accounts) or a second transcriber.
- **No model chosen**: automatic. The European provider first, when it is your main provider or the **Europe lock (GDPR)**
  is on (with the lock on and no European provider ready, only local is used); otherwise Gemini if a key is set; then
  OpenAI if it is your provider; then local if whisper.cpp is installed; otherwise no transcription.
- In a **Confidential** space, transcription is always done locally.

## Which Gemini model? (Settings → Model and budget → Models → the **V** button)
The model is the row you pick with the **V** button; with none chosen, the choice is automatic, which is the right setting in most cases.

**Gemini** (the name starts with `gemini`):

| Model | What for |
|---|---|
| `gemini-2.5-flash` | The default choice. Good quality, speaker names, cheap. |
| `gemini-2.5-flash-lite` | The cheapest. Enough for voice notes; a little less reliable on long meetings with several voices. |
| `gemini-2.5-pro` | More expensive and slower, rarely better for a transcription. |
| `gemini-3-flash-preview`, … | Newer models available with your key work too (the list is in Settings → Model and budget). |

With Gemini but no Gemini model chosen: Gemini's "standard" model if Gemini is your provider, otherwise `gemini-2.5-flash`.

**Local (whisper.cpp)**: the name of a `ggml-<name>.bin` file in `/opt/whisper.cpp/models`, or its path.

| Model | Size | Quality in French | Speed |
|---|---|---|---|
| `large-v3-turbo-q5_0` | 0.55 GB | Very good | The default choice, the best trade-off |
| `large-v3-turbo` | 1.6 GB | Very good | Same as above, more memory |
| `large-v3` | 3.1 GB | The best | About 4 times slower than turbo |
| `medium` (`medium-q5_0`: 0.5 GB) | 1.5 GB | Good | Slower than turbo |
| `small` (`small-q5_1`: 0.2 GB) | 0.5 GB | Fair (proper names and numbers less reliable) | Fast |
| `base`, `tiny` | 0.15 / 0.08 GB | Poor in French | Very fast |

The model must be downloaded to the server: `sudo ./install.sh --with-whisper` (variable
`WHISPER_MODEL=small` to choose another one), or under Docker
`install-stack.sh --whisper-model small`. The files come from
huggingface.co/ggerganov/whisper.cpp. Plan for about twice the model's size in memory.
