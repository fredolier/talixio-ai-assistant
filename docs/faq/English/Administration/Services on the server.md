# Services on the server

On a Docker server (several people), the admin page's **Services** tab turns on what the server can do by itself for
every assistant. There is no command to type: the server downloads what it needs, starts it, and connects the assistants.

| Service | What it does | Memory | Disk |
|---|---|---|---|
| **Memory search** (Ollama) | assistants find what they know by meaning, without an API key | up to 1.5 GB, all the time | 0.3 to 1.5 GB |
| **Transcription** (whisper.cpp) | recordings are written down on the server | only while it works | about 0.6 GB |
| **Talia's voice** (Piper) | three French voices and an English one | only while it works | about 0.5 GB |
| **Documents** (Collabora Online) | Word, Excel and PowerPoint edited in the assistants | up to 2 GB, all the time | about 2 GB |
| **Forecasts** (TimesFM, Chronos-2) | better forecasts of figures | up to 2 GB, all the time | about 4.5 GB |

## Turning a service on
1. Admin page → **Services** → **Turn on**. Where there is a choice, pick the model first.
2. Read the confirmation: it says when memory or disk is short on this server.
3. Follow the progress at the top of the tab. You can close the page meanwhile.

- Each assistant restarts for a few seconds at the end: an answer being written is interrupted.
- The best transcription model needs 2 GB for the person while it works: the confirmation offers to give it.
- Forecasts take up to half an hour to prepare the first time.
- Talia's voice is then chosen on Talia's screen, on each device: until then the phone's own voice reads.
- When the disk is too short, the server first removes what nothing uses (see *Updating*, *Free up space*). If that is not
  enough, the service is refused before anything is downloaded. When a service does not start, it is
  turned off again and the tab says so.
- One service is turned on or off at a time.

## Talia's voices
All made on the server: the text to read never leaves it. These may also be used by a server you sell, as long as their authors are named.

| Voice | Whose | Licence of the voice |
|---|---|---|
| **Siwis**, a woman, French | SIWIS corpus, published by the University of Edinburgh | CC BY 4.0 |
| **Gilles**, a man, French | CSS10 corpus, read by Gilles G. Le Blanc for LibriVox | CC0 |
| **UPMC**, a woman and a man, French | MaryTTS, UPMC (Jessica and Pierre) | CC BY-SA 4.0 |
| **Alba**, a woman, English | Alba corpus, published by the University of Edinburgh | CC BY 4.0 |

- The engine is Piper (GPL-3.0, source: github.com/OHF-Voice/piper1-gpl), a newer one since version 1.293.0. On a server where the
  voice was already on, nothing changes until you turn it off, then on again: the voices are then replaced by their new versions,
  Gilles is added, and *Tom* stays if it was there.
- *Tom* is no longer downloaded: its licence (AGPL) does not suit a server that is sold.

## Turning a service off
**Turn off** stops it and gives its memory back. Tick *Also free the disk* to delete what was downloaded; otherwise it is
kept, and turning the service on again is quick. Memory search always keeps its models. Your files, conversations and settings are never touched.

## With install-stack.sh
The options `--with-models`, `--with-collabora` and `--whisper-model` still work. Run without them, the script keeps
what was chosen in the Services tab.

## What the admin page can and cannot start
The page only names one of these five services. The addresses, versions and limits are written in the program, and each
file downloaded for transcription and for the voice is checked before use. No other container or command can be started
from it. Each change is written in the **Activity** tab.
