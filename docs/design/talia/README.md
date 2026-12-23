# Talia and Fleet — the traced PRD

> Status: specification, December 2026. Nothing here is built yet except where a version is named. Written with Fred
> in the project « Talixio-ai-self-managed-business » (16 December 2026), reviewed twice by three independent
> reviewers, and accepted as the plan of record (go-ahead for week zero on 17 December 2026).

**Talia** is the assistant's voice mode: you speak a goal or a question (phone first, Android, then a wake word on the
PC), Talia answers short, shows a card (decision, report, status), and hands long work to agents. **Fleet** is the
agent network (`talixio-ai-agent-network`): long, continuous, parallel work; shown in the interface as « My agent team ».
Rule C19: the assistant is what Fred sees and decides; Fleet is what runs long, continuously or in parallel.

## Files

| File | What it is |
|---|---|
| `prd.html` | The PRD page, self-contained: needs, matrix, conflicts and how they were settled, screens, plan, burndown. Open it in a browser. |
| `rtm-v1.1.json` | The requirements traceability matrix (310 points), the raw data behind the page. |
| `taches.json` | The task list (83 tasks, 309 story points), by milestone, with the matrix points each one closes. |
| `dates.json` | Estimated dates per milestone: planned, probable (×1.6), cautious (×2.5). Start 17/12/2026. |
| `revues/` | The two review passes (product, technical, traceability; then planning, product, technical), published in full. |
| `maquettes/talia-scenes-v2.html` | Animated scenes of the voice interaction (orb, cards, sounds). |

This repository is public: client project names are replaced by « Projet client A/B », a client's fleet by
« client X », internal addresses by `<réseau interne>`, and one secret-handling task is worded without its location.

### Hors du dépôt

Kept in the project's private files, not here: Fred's verbatim messages (`sources-fred.md`), the method notes read in
private repositories (`methode/*.md`), and the machine inventory. Links to them in `prd.html` point to this section.

## Milestones, in order

| | Milestone | Content |
|---|---|---|
| Z | Week zero | Z-1 plan usage on the board (**done in 1.109.0**), Z-2 Remote Control sessions on the agent board, Z-3 the dev projects on the board |
| J0 | Groundwork | voice « yes » bound to the reviewed request (**done in 1.110.0**), phone test page (two transcribers, delay; **done in 1.114.0**), voice choice, proper-noun lexicon (**done in 1.112.0**), scope of the `Fleet.php` rename, this spec |
| A | Project status by voice | Talia screen (six-state orb, sounds), speech loop (**both done in 1.115.0**), « waiting for you » queue (**server side done in 1.113.0**), « status? » per project with freshness (**server side done in 1.111.0**), stop and mode trajet (**done in 1.116.0**), messages marked said aloud (**done in 1.117.0**) |
| B | A first real goal, without Fleet | an existing worksite launched and followed by voice (**code done in 1.121.0**, the real trial is Fred's), decision cards A/B/C (**approvals part done in 1.118.0**), session questions read as cards (**done in 1.119.0**), stop per goal (**done in 1.120.0**), one week of real use |
| J6a | Small Android app | WebView around Talia, native voice, Speak shortcut, headset button (**code done in 1.123.0**, `android/`), permanent notification (**1.124.0**), signed APK from the assistant (**1.126.1**) |
| J6c | Talia on the watch | right after J6a is installed and used (decided by Fred, 17 December 2026); see « J6c » below |
| D1 → D2 | talixio-debian, read then act | one inventory, state collector, CVE per machine without a model, read-only « infra » connector; then actions |
| Sa → Sc → J7 | Fleet | connector, budgets per agent, Claude Code sessions launched by Fleet, self-improvement |
| J2, J3, J6b, J4, J5 | | reports and apps on request (**cards, meeting and reports by voice done in 1.122.0–1.126.2**), generalised goals, Android wake word, PC wake word, the three pilots |

The first real goal named for B: « show my fleet of machines and its CVEs » (talixio-debian D1 feeds it).

## J6c: Talia on the watch (planned, not built)

Decided by Fred on 17 December 2026: a watch app right after the Android app (J6a), not coded before J6a is installed at
his place. The same loop as the phone, one button: tap *Speak*, the sentence goes to the assistant
(`POST /api/talia/hear` then `/api/chat` with `voice:true`), the short answer comes back (the part before « --- »).
No screen of details on the wrist: they stay on the phone.

- **Wear OS first** (Galaxy Watch, Pixel Watch): an Android app, so the phone app's Kotlin carries over: recording on the
  watch, the watch's own voice (TextToSpeech), a tile and a complication for *Speak*, the network through the phone or
  the watch's Wi-Fi/LTE. Same `android/` Gradle project, a `wear` module; signed with the same key.
- **Variant Zepp OS (Amazfit)**: a mini-program in JavaScript, another code base. The watch records with Zepp OS's
  Recorder (API 3.0, only models with a microphone), sends the file to the side service that runs in the Zepp app on the
  phone, which calls the assistant. To check on the chosen model: Recorder available, a speaker; no voice synthesis on
  the watch is known, so the answer would be shown as text with a vibration, or played as an audio file made by the
  server (a TTS on the server, not built). Published through Zepp's developer programme (or installed in developer mode).
- Not on a watch: the wake word, the class B confirmations (they need the phone's screen), class C.

## Decisions taken by Fred (16 December 2026)

- Talia is a client of the assistant's API, not a new product; the code of steps 1–3 lives in this repository.
- Quotas are held by the assistant (€ for paid providers, % of the Max plan), spending smoothed over the week.
- Nothing Confidential goes to the Max plan (already enforced: `src/Privacy/Privacy.php`).
- Money: autonomous within a set budget, blocked above. Tax and legal filings: always blocked (Fred signs).
  LinkedIn and website posts: autonomous.
- Fleet launches Claude Code sessions (containers, branches, in parallel); merging and deploying stay with Fred.
- « Stop » silences Talia and cuts what was just approved. A child agent goes through its parent.
- Android (J6) before the PC wake word (J4); the APK is downloadable from the assistant.
- Fleet is the technical name; the assistant's own `src/Fleet/Fleet.php` (Docker manager) is to be renamed (scope: J0-6).

Open: confidentiality level of the client projects, European-models default for client code, the budget's form, the
cost of one session-day in % of the plan (Z-1 now measures it).
