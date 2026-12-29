# Roadmap

Features of Talixio, what is being built and what comes next. Kept up to date with each release.

**How this file is used.** The **Backlog** below lists what was explored, specified or promised and is not built
yet, with where it came from. Before each new feature, read it: build on what it records, and avoid redoing or
contradicting an open item. With each delivery:
- move what it completes to *Done (version)*;
- add what it leaves for later (a "next phase", a "not built", a limit);
- add every idea discussed and set aside.

The **Open decisions** are yours. **To check on a real setup** lists what the tests could not prove.
Last full pass: 1.67.1 (2026-11-30), over `docs/design/*.md`, `docs/audit/`, the CHANGELOG and the code.

## Backlog: not built yet

### The interface, reviewed page by page (`docs/design/ui-audit.md`)
- Done (1.317.0): the agent team's own page, its update in sight; one subject reviewed every two days, with `tests/browser/shots.mjs`.
- Left: the list at the end of that document, kept there.

### Decisions that teach (`docs/design/director-knowledge.md` §4.2)
- Done (1.300.0): one answer at L4 or above gives a rule on trial, one confirmation makes it count, and L4 may then be answered alone.
- Left: the rules given to the sessions themselves (their hook, the agent team), so that they do not even ask; reading the question apart from the
  report, so that a word in passing does not hold an answer back; a second agent's opinion on hard choices; Talia saying which rule a proposal rests on.

### Working with the sessions as well as in Claude's own app
- Done (1.289.0): fewer notifications (`HeldNotices`): news grouped, a silent night.
- Done (1.290.0): what the agents make, put away by project and kind (`AgentFiles`), shown in Projects.
- Done (1.291.0): a second session reviews before « done » (`GoalReview`); the sessions of one project know what the others do.
- Done (1.292.0): an objective goes on to its merge (`GoalMerge`), and what is installed is looked at on demand (`Goals::check`).
- Left: knowing by itself that a version was published and installed, instead of being told; a page behind a sign-in cannot be checked. Set aside: a different night for each person's days off.

### Questions to the person (`PlainAsk`)
- Done (1.308.0): everyday words, one question at a time, technical points settled by the session, a report is not a question.
- Done (1.310.0): a small form when there are several questions, sent at once, drawn from structured questions, never from an agent's HTML.
- Done (1.311.0): mockups and texts looked at in the question, full screen, « it suits me » or « to change » with a remark for each; a long document opened in the assistant.
- Done (1.313.0, my agent team 0.95.0): a file said sent and not received is told in the thread (`AgentFiles::announced`, words only: an announcement said another way passes); the same file asked for again shows again.
- Done (1.316.0): the points of a list under its question, the agent's own message and files behind a button, and what was never sent asked of its session first. Not measured with a real model: whether `missing` and the points are filled in well.
- Done (1.321.0): « what does it want? » about the message open on the screen, or an agent whose name the voice bent (`InFront`, for reading only); the message stays on the screen of
  the apps meanwhile; what is left to the person without a question is asked (`PlainAsk::LEFT`). Not measured with a real model.
- Known: such a message that also reports a deletion already made has no choices of its own when the plain words do not name it, only « ask it to say it simply »: kept, since the code cannot tell done from to do.
- Done (1.323.0, agent-network 0.104.0): one merge accepted by a touch, for a repository where merging is off (`MergeAsks`). The person chose that a change of the rules, the rights or the
  secrets stays at the forge: it comes as a gesture with its link. Left: a try with a real team; a session closed meanwhile takes no yes; a no is not told to the session;
  the board takes the word of any paired machine for a session of the team (`agent` in the hook): it could show a wrong title, never merge something else, since the team checks the commit.
- Left on Talia's speed: she waits behind a scheduled task or a report (`agent.lock`, one turn at a time), now measured (`queue`); a message reaches the Android app at its next look, a quarter of an hour or more.
- Left: a deletion in a list far above the question, when the reading gives no point: `PlainAsk::asked` should keep the numbered and bulleted lines of the message.
- Left on mockups: drawing on the picture to show what to change; the version before beside the new one. A page (HTML) opens in the assistant, never inside a question.
- Known: any file sent since the person's last words brings the next question to them, a proof included; to measure on real sessions, then tell the two apart by what the session declares.
- Left: an objective's question is in plain words but keeps its free answer; not measured on real sessions yet.
- Known: a Talia for Android older than 1.308.0 does not say which turn it answers; a single question left open on it may answer the next one, until the app is updated.

### Projects (1.279.0, `docs/design/projects.md`)
- Done (1.279.0): the first of four lots: the page (conversation, list, table, one mission), the menu *Delegate*.
- Done (1.280.0, `docs/design/automations.md`): 2. one list of automations (On a schedule, Periodic checks, Watchers), made from a sentence.
- Left on automations: a sentence that names two times or an event the assistant would have to look for (« when a client writes ») becomes a
  routine that looks every so often, it does not listen; the regular check has one list for the whole assistant, not one a space.
- Done (1.285.0): 4. the conversation speaks first when a mission asks, ends or gets stuck; a conversation per project.
- Left there: a project renamed as a whole (its conversation is known by its name); an advice written by the assistant with the news
  (a model call each time); the news read aloud by Talia.
- Done (1.305.0, `docs/design/gaps.md`): what was asked and cannot be done is noted, and a session prepares the improvement; « did it get my
  message? »; Talia's version on the phone; a pasted error or log.
- Done (1.318.0): an improvement prepared in several repositories; the choice asked in Projects.
- Done (1.319.0): « what is left to code in X? » goes to the agent team with a frame (reading only, checked in the code, ordered by what it costs,
  what to start with). Left: the same frame for other short asks (« review this », « compare these offers »); only the mission's words keep it to reading.
- Left there: never tried with a real model or a real session; a « never merge » given when a session is opened, kept by the agent team itself (today the
  assistant does not ask, and the session is told not to); installing the pieces in the right order once merged.
- Left there: telling the person that something they once asked for is now possible, after the update that brings it; the model decides alone when to
  note, how often it forgets has not been measured; a phone's version is that of the last phone seen, not of each one.
- Done (1.301.0): steering by a sentence, typed or said (`MissionTalk`), and *Speak* on the page.
- Left there: a name the voice heard almost right is guessed for reading only (1.321.0), never to send an answer; the next question
  read by itself once one is answered; the Android app speaks in the general conversation, not in that of Projects.
- Done (1.315.0): every open agent told at once to go on alone, by a sentence or a button (`AllAlone`); a proposed answer promises nothing in the person's name.
- Left there: another sentence for several agents than « go on alone »; what only the person can do, asked by a session, kept as a gesture with its reminder;
  an agent at rest with work left in its plan is not started again by itself; these words, sent while it works, are still handed over when it ends on a
  question about a deletion or a merge: they tell it to ask again, nothing in the code holds them back.
- Done (1.284.0, `docs/design/agent-rules.md`): 3. *Agents' rights*, the page and the same by talking.
- Done (1.286.0): the agent team merges its own work, repository by repository (with agent-network 0.85.0).
- Left on the rights: a stricter rule for one project; the brief and rules of the agent team's sessions on the same page.
- Done (1.287.0): Pilotage is gone: *Agents* (sessions and machines, rights, roles); objectives and missions in Projects only.
- Left there: starting an objective on a repository from Projects, with its checks; the board's *Autonomy* pane repeats the levels of the
  rights' page: keep one.
- Done (1.288.0): an open session of the agent team gets an objective, followed until it is reached.
- Done (1.304.0): work is given whole, with where to stop and the questions kept for the end (`Goals::ALONE`); « Let it go on alone… » on a session.
- Left there: a session closed and opened again has a new number, so its objective stops; checks run by the agent team itself, so that
  « reached » rests on a command and not on a reading.
- Done (1.282.0): finished missions leave the list and come back; a session named by its work.
- Left: rename a mission by hand.
- Left, from the readers of the mock-up: due dates; « Asks you » by default for a profession bound to secrecy; what waits on Today,
  To handle and Projects counted the same way; an objective's question and a proposed team in To handle too.
- Faults seen, not fixed: « its session is gone » and the names of
  the roles stay in English.

### Sources of a proposed answer (1.278.0)
- Done (1.278.0): your latest words over older sources, « Comes from » on the card with *Forget*, what was set aside in *Autonomy* (`Sources`).
- Left: Talia's spoken card does not say the sources; an objective's resume follows your latest words but does not show its sources; a
  dossier is not corrected by *Forget* (it is rewritten from its sessions, once a day at most).

### Speed (1.237.0)
- Done (1.237.0): indexes that hold all a frequent query needs (`Store::COVERING`; built beside the worker on a big database), the memory search in two steps
  (`Recall::search`), Claude Code's text as it is written, the start's requests sent together, scripts kept by the browser,
  the embedding model loaded when a conversation opens. `tests/more/speed.php` keeps it so.
- Done (1.241.0): vectors compared on one byte per number (`embeddings_small`, kept beside the full ones by triggers), the
  board's « nothing new since revision N », masking counted from indexes, the server's own figures (`SpeedCheck`,
  Settings → Speed). `tests/more/speed_check.php` keeps it so.
- Left: a Claude Code program is still started for each answer (the first word's time is now measured: read it on the real
  server before deciding); without sqlite-vec (an install outside Docker) the vectors are still compared whole, in PHP; Today
  and Talia's cards ask for the whole board of the agents.

### Review of the code (1.234.1)
- Done (1.234.1): the faults found, each with its test; the tests' safety net (`src_files()`, files that fail alone,
  `tests/README.md`, `tests/which.php`); one price per model; addresses, default models and ports written once.
- Done (1.234.2): `src/` in 13 folders by subject (`src/README.md`), one namespace kept.
- Done (1.234.3): `FileRepository` (the only class that queries `files`), `OAuthTokens`, `Goals` (out of `AgentHub`),
  `QuickAnswers` (out of `Agent`), no SQL in `Web.php`; tests keep it so (`file_repository.php`, `sql_places.php`).
- Done (1.234.4): `web/public/app.js` cut in 59 files by subject (`web/app/`, `AppScript`, `app_script.php`), sent as one.
- Left, not started (your choice): the longest functions of the interface (`renderWeek`, `abWire`,
  `openFile`); the routes of `Web`, `Tools` and `Store` cut further; the other tables whose queries are spread (`approvals`, `tasks`, `agent_sessions`).
- Left (small, found on the way): `Pii::redo()` puts every masked document back in the queue when the form has no
  placeholder: more work than needed, nothing lost.
- Left (small): the list of loose ends takes each email as Internal; `getenv` is still used for what the server sets for
  one assistant (`TALIXIO_INSTANCE*`, `TALIXIO_MANAGED`…), on purpose.

### Night audit of my agent team's connector (1.218.1)
- Done (1.218.1): missions refused past the master's limits instead of cut; fences of dashes broken in the person's text;
  long reports kept by their start and end; approval cards say what they leave out; pull requests from GitHub or GitLab only.
- Left (found by the same audit, on the team's side): a wait command for `code/lead` (Fleet 0.57.0); the reviewer reads a
  team proposal only through the master's retelling (give it a read-only `team_view`); a mission the master never closes
  stays « running » for seven days with nothing said (notify after some hours without change); the master's thread is
  never compacted.

### Updates at night on the Docker server (1.238.0)
- Done (1.238.0): `FleetNight`, the clock in the agent (`fleetctl.php night`), the box and the result on the admin page.
- Left: with several assistants, those moved before the one that fails stay on the new version (as with the button); the
  tests of the branch are not looked at before installing; not tried on a real server yet.

### An agent's question in one touch (1.238.0)
- Done (1.238.0): its options as buttons, a reply written in the row, refused when the session has moved on.
- Left: the assistant's own suggested answer is only in Pilotage; Pilotage itself does not send the question's number.

### Dashboards on request (1.238.0)
- Done (1.238.0): `Figures` (thirteen read-only blocks, among them the invoices and the machines) and `Dashboard` (an app
  laid out from their names), from Talia, the chat or a dialog.
- Left: no choice of a period or of one customer in a block; no size nor drag to move a block; no block for the mail, the
  calendar or a connector (a mini-app does it); a dashboard cannot be shown on the Today page.

### Today, the page (1.236.0)
- Done (1.236.0): requests, agents at work, the day and its numbers on one page (`HomePage`, `web/app/495-home.js`).
- Left: it is read every 20 seconds, not pushed; no choice of what it shows; the figures of the invoices and of the
  machines are on a dashboard (1.238.0), not on it.

### Comfort of use (1.235.0)
- Done (1.235.0): recent changes in one click with their count, approval cards that keep their buttons and speak the
  person's language, several approvals at once (never class C), More as tiles, Talia's light out of the way, hours in words.
- Left: the request's details stay JSON; the summaries of the rarer actions stay in English; the count reads up to 200
  changes; no « next change » button in the reader; approving together has no voice form.

### A private repository (1.217.0)
- Done (1.217.0): the Talia app and its wake word are fetched through GitHub's API with a read-only token
  (`TALIXIO_TALIA_BUILD_TOKEN`), sent to the API's host only; the FAQ says how to give `git fetch` the same token.
- Left: the updater does not read the token itself (git's own credential store does it); a GitLab build address
  (generic packages, `PRIVATE-TOKEN`) is not handled, for the day the repository moves there.

### Privacy and pseudonymisation (`docs/design/pseudonymisation.md`)
- Done: 1.65.0 masking for the models, 1.66.0 "Mask the selection" in the rendered view, 1.67.0 conversation and
  activity log stored masked, with highlights in chat, 1.67.2 everyday words never masked, the list one click away, 1.67.3 the list by page and by letter.
- ~~**Phase 2, dictionaries:** INSEE first names, SIRENE and GLEIF companies (optional download); merge two values
  into one.~~ Done in P2: INSEE's first names as an optional download from Settings → Security (through `Http`, size
  and SHA-256 shown, `PiiDict`), and **Merge…** in Privacy → Masked data (`Pii::merge` rewrites the stored markers).
- ~~**Phase 4, model-based detection** (PII Shield's GLiNER engine or a local Ollama model), at storage time only.~~
  Done in P2: an optional Ollama model named in Settings (`TALIXIO_PII_MODEL`, off by default) reads each library
  document once in the worker's pass (`PiiModel`, through `App::provider()` so `ShieldedProvider`; a non-local address
  is refused).
- Left from P2:
  - SIRENE and GLEIF company registers not built: SIRENE's legal-units stock is about 30 million rows (a zip of several
    hundred MB, several GB unpacked; Licence Ouverte), GLEIF's golden copy about 2.9 million LEI records (hundreds of MB
    zipped; CC0): too big for a sensible local index on a small server. Sizes from the publishers' pages as known, not
    measured here (the build container's proxy refuses insee.fr; the others could not be tried). A French-only
    GLEIF extract (tens of thousands of names) could be next if wanted.
  - The first-names file's address is INSEE's 2023 edition (`nat2022_csv.zip`); a new edition moves it:
    `TALIXIO_PII_FIRSTNAMES_URL` (server setting, https only) points elsewhere. Not downloaded once for real.
  - PII Shield's GLiNER engine: needs a Python runtime, not added.
  - The detection model reads library documents only (the first ~48,000 characters of each); chat messages and tool
    results get what it found in documents, not a reading of their own (it would slow every stored message).
  - A text masked before a merge and not stored (an answer being written at that moment) keeps the old marker, shown
    as is.
- Pictures and scanned pages sent to a vision model are not masked.
- Set aside in 1.67.3: grouping the table by value with collapsible sections (pages and letters were chosen).
- Set aside in 1.67.2: unmasking several values at once (a checkbox per row), and a filter for one-word values;
  the everyday-word list is fixed in the code, not editable (the "never mask" list covers the rest).
- Known limits (§10):
  - ~~a text that itself looks like a marker is shown with that marker's real value;~~ Done in P1: a text known to be
    real is masked as is (its look-alikes escaped), and the screens' safety net leaves the look-alikes a real text gave
    back; a note's source, a memory file and a rendered page are escaped for it.
  - ~~a question made only of a masked name cites a less precise page.~~ Done in P1: the page is chosen in the
    restored text.
- ~~Still stored real (masked only when sent): memory files, conversation summaries, message meta.~~ Done in P1:
  summaries and message meta stored masked, restored where read, in the switch's background pass. **Memory files stay
  real on disk** (owner's decision, pseudonymisation.md §9 step 3: the user edits them); masked when sent.
- Left from P1:
  - a look-alike marker in a tool result (Activity) is still restored before masking (a result can quote the masked
    library, so it is not known to be real);
  - a routine's 👍/👎 keys in a message's meta are the item's real text (the page matches them by text);
  - an answer that holds both a look-alike given back as written and the same marker unrestored shows the marker.
- Left from 1.89.1: a real text (pii 0) holding a look-alike of a known value's marker, at the moment a new version
  updates the schema, is redone like a text older code left masked: its look-alike is read as that marker (the limit
  1.89.0 closed, for those rows only). The copy before an update is restored by hand (no button).

### People invited (`docs/design/guests.md`)
- Done (1.240.0): accounts for people invited, folder by folder, off by default.
- Left (for a firm of 2 to 10 people): a colleague's own assistant reading a folder you share with it; shared tasks and
  answers; roles (partner, associate, secretary); one AI key and one budget for the firm; the invitation sent by the app
  instead of a link to copy.
- Left (small): LibreOffice run without access to the data folder nor the network, so that guests' Office files can be
  shown as PDF; a choice not to have guests' images and recordings read by a model.

### The firm's common library (`docs/design/common-library.md`)
- Done (1.259.0): the library, its rights, search, the assistant's tools, versions, trash, journal, made by the client's file.
- Left: Word, Excel and PowerPoint edited there with Collabora; a network drive; a folder as a zip; notices when a document changes;
  no limit of size per person; not tried on a real Docker server yet.
- Done (1.260.1): a request keeps the confidentiality level of the work that made it, until the approval (`tests/more/approval_level.php`).

### Client offers (`docs/design/client-offers.md`)
- Done (1.246.0): features an offer leaves out, refused by the server; a server and its assistants made from a client's file; the
  Debian package `talixio-assistant`.
- Done (1.248.0): the page where a firm's manager looks after its people, the access link sent to each, the server's mail account.
- Done (1.249.0): the code by email and the length of a sign-in, set from the file or the admin page (`docs/design/signin-mail.md`); a
  lost phone loses every way in.
- Done (1.254.0): the emailed code on the manager's page; an address per client on a shared server; the first access link sent by itself.
- Left (sign-in): a trial with a real mail service.
- Done (1.249.1): an access link or a reset no longer opens the linked assistants; data left behind is not handed to the next
  person of the same identifier; a file keeps the names it does not give and restarts only its own assistants.
- Done (1.253.0): the admin page by person and by client, the access link and the mail account from it (`docs/design/admin.md`).
- Done (1.256.0): *My account*, the person's own page. Left there: changing one's name or address, asking for more AI.
- Done (1.257.0): the settings' front page, the rules of an organisation, AI packs, the AI a firm brings, one law account per client (`docs/design/house-rules.md`).
- Left (rules): how long recordings and conversations are kept, web search allowed or not, learning allowed or not; a rule that a person
  asks to see lifted; the cost of a pack compared with what the client pays; a trial of each provider with a real key.
- Set aside: a second « expert » mode in the settings (the simple display and the search are enough); prices or names of offers in the code.
- Done (1.276.0): the package published as a release per version (`.github/workflows/package.yml`), for talixio-debian's apt repository.
- Left: a trial on a real machine; the « manager »
  switch on the admin page; the date a person was last there, set aside on purpose (it would watch them); linking an assistant to its fleet from the file; a folder shared by a whole firm.
- To check: a full installation from the package on a real machine (rehearsed in a container with a real Docker, see *Limits*).
- Left (seen in the rehearsal): on a server from the package, the admin page still offers an update it cannot do; under the Europe lock, the
  note « No AI model is set up yet » names Claude, Gemini and OpenAI; a new Word file is marked as English; Collabora's free edition opens on its own welcome window.

### Professions and the AI gauge (`docs/design/trades.md`)
- Done (1.244.0): a profession chooses what shows, the starting settings and the words, *Lawyer* first; the gauge of the AI
  left; a profession and an AI allowance per person on the admin page.
- Done (1.247.0): the simple display (nothing technical in sight for a lawyer), the first steps on Today, the mailbox in three
  questions, and a look per customer (five themes, colour, logo, name).
- Left (look): themes drawn for other professions; server messages that name a model or a setting; Google and Microsoft sign-in ready for every customer without a step of theirs.
- Done (1.255.0): the look on the installed app's icon and name, and in the emails; the server's sentences in the profession's words;
  the lawyer's pages gone over on a phone.
- Done (1.260.0): the legal references of a document looked up at their source (`docs/design/law-references.md`).
- Done (1.260.0): a made-up matter to try the assistant on (`DemoMatter`; its texts in `src/templates/demo/<profession>/`), in French only.
- Left (references): a document of the common library (copy it to your own first); the European Court of Human Rights and the administrative courts of first instance, which no source here holds; an article
  of a law, read in its text; the reference shown in the document itself; the same check asked in the conversation or by voice.
- To check: the references with a real PISTE account (the names of its search fields come from public documentation).
- Done (1.294.0): *Wealth adviser* and *Accountant*, each with a made-up client file.
- Left: other professions (architects next); a meeting's minutes and the list of missing documents as ready-made forms; an allowance that does not count the person's own
  key; topping up an allowance; a model without a known price refused when an allowance is given; folders and tasks a new
  matter starts with.
- To check: the lawyer's profile with a practising lawyer and a real European model; the admin dialog on a real server.

### Library (`docs/design/bibliotheque.md`)
- Regex-search results joining the main selection bar (they still have their own bar).
- Done (1.115.1): an agent's HTML page (kept under `/Agents/`) runs its own inline scripts, in a sandbox of its own
  origin with no network. Left: scripts it loads from elsewhere (a chart library from a CDN) stay blocked; the viewer has
  no "Mask the selection" and no masked-values marks on such a page; in the viewer (1.124.1: srcdoc frame, the app's
  nonce) its inline event attributes (`onclick=`) do not run, only its `<script>` blocks; a page moved out of `/Agents/`
  loses its scripts.
- Knowledge freshness (audit 8.6, accepted in D10): "replaced by" links, dates in citations, contradictions
  flagged.
- Left from the CSV table (1.90.0): find and replace; filtering one column (the filter looks at every cell);
  moving a column or a row by dragging it; columns kept on the left while scrolling sideways; writing the file with
  another separator (changing it in the list reads the file again, it does not convert it); undo across a separator
  change or a return from *Text*; dates sorted as dates when they are not written year first; the library's side
  preview still shows the static table (`Preview::csv`, first 2,000 rows). Set aside: formulas and cell formats
  (that is a spreadsheet, the .xlsx route), editing .xlsx/.ods sheets in place.

### Apps
- **E.** Write actions with confirmation.
- **F.** `talixio.ask()`.
- **G.** Background watch with a threshold notification.
- **H.** Read-only snapshot sharing. (Details under *Apps → Next* below.)

### Pilot, fleet and agent board (`relay-retirement.md`, `pilotage.md`, `director-knowledge.md`)
- **Per-agent quotas** ("agents may spend only X % of the quota per day"): needs each agent's consumption
  reported. Today there is a daily cap on answers sent alone, but no per-agent tracking.
- **Standing rules handed to the orchestrator** (step 5 of the autonomous pilot): partly covered by the deduced
  rules (1.46.0).
- **G5:** search, filters and grouping by machine on the agent board.
- **G8:** check whether claude.ai cloud and Remote Control sessions can report to the board. Until it is checked,
  they have no way to report. Remote Control runs the user's own `claude` on the machine, so its sessions go through the
  same `~/.claude/settings.json` hooks: to confirm on a real machine (PRD Talia/Fleet, task Z-2). Cloud sessions still
  have no way.
- Done (1.150.0): the week's plan shared among every session (status line's `cost.total_cost_usd` per session, Fleet's
  code sessions from their result), in Pilotage → Agents and for the assistant. Left: cloud sessions (no status line,
  no hook) are still not counted; the share is by cost at list price, not by the plan's own accounting.
- **Cost of a closed point** (PRD Talia/Fleet, Z-1): from 1.109.0's plan readings (`agent_usage`, kept as a history),
  compute the share of the plan a closed point costs, and spread the week's spending. Only the reading is built.
- Done (1.109.0): the Claude plan's usage on the board, from Claude Code's status line (`agent-hook.sh status`), read by
  the assistant, with one notification a week when it runs ahead of the week.
- **Step 7 of the relay retirement:** remove the 410 tombstones and the one-time relay cleanup code
  (`src/Web/Web.php`).
- Board decisions grounded in the knowledge base (recall hits in the board prompt): to decide, then build.
- Pilotage slice 7 leftovers:
  - snooze a question;
  - a one-line "next step for you" banner;
  - what the pilot did alone versus what waits for you (unsure: the 1.49/1.51 board may cover part of it).
- Voice in Pilotage: live transcription, "send on release" or read back (only record-then-transcribe exists).
- The Director reads a project's dossier before starting agent work (`director-knowledge.md` §7).
- Objectives: the "context commands and decision log" idea discussed for 1.60.0.
- Board pairing token: rotation with a "last used" date (unsure).
- Done (1.226.0): the missions back in Pilotage → Objectives (my agent team's and the background helpers'), and a
  notice when a team mission started from the chat ends. Left: a mission's result is shown as text only (no link to the
  team's thread); the team's missions started elsewhere than the chat (infra, dev, visibility objectives) keep their own
  notices and are listed here too without being told twice.
- Done (1.261.0): the files a team mission delivers (agent-network 0.62.0) go to the library (`TeamFiles`). Left: sending a
  file of the library to the team with a mission (its agents read the library through `assistant-library`, text only).
- Agent factory frozen (assessor, 2026-12-02): spawning and orchestrating teams of agents is to come from
  talixio-ai-agent-network; the assistant keeps the board, hook, listener and objectives. Decide later: connect to the
  agent network's API, then retire Director/Assessor/Relay/Conductor.

### Talia (voice mode) and Fleet (`docs/design/talia/`)
- The traced PRD (310 matrix points, 83 tasks) is in `docs/design/talia/`; its task list `taches.json` is the backlog of
  this area, in milestone order: Z week zero, J0 groundwork, A project status by voice, B a first real goal without
  Fleet, J6a small Android app, then J2, J3, J6b, J4, J5; the talixio-debian lane D1 → D2 and the Fleet lane Sa → Sc → J7.
- Done: Z-1 (1.109.0, the plan's usage on the agent board), J0-1 (1.110.0, a spoken « yes » approves only the request
  read back in the last 30 seconds, `POST /api/approvals/N/read`).
- Left from J0-1: the 30-second window is fixed in the code (`Approvals::SPOKEN_WINDOW`); the web app's own microphone
  button still dictates into the text box (you read it before sending: typed rules).
- Done: J1-4's server side (1.113.0): « lis-moi la demande » reads the oldest request back, « qu'est-ce qui m'attend ? »
  counts. Left: the queue's screen in Talia, and the questions of Talixio Code's « À vous » screen (not on the board).
- Done: J1-5's server side (1.111.0): « status? » project by project with freshness, `GET /api/agents/projects`.
- Left from J1-5: the voice itself (Talia's screen, J1-1/J1-2) is not built; the « project » is the folder's last part, so
  two different repositories with the same folder name are one; CI state per project is not read (the board has none).
- Done: J0-4 (1.112.0, proper names for transcription: hints to the service, misheard forms corrected after).
- Left from J0-4: Mistral's `context_bias` is sent as one comma-separated field, written from its documentation's
  title only (the page could not be read from the build container): to check on a real Voxtral call (the fallback
  without names keeps it working); Scaleway, OVHcloud and Infomaniak get no hint.
- Done: J0-2 (1.114.0, the voice trial page: two transcribers timed, the answer read by the phone's voice).
- Left from J0-2: no measure taken on a real phone yet; the voice is the phone's (J0-3 compares three, Piper not
  installed); the answer is read once complete (no streaming of the voice).
- Done: J0-3 (1.166.0): Talia's voice, the phone's or a Piper voice of the server (`TaliaVoice`, `POST /api/talia/say`,
  `talixio talia-voice`), chosen on Talia's screen and kept per device; the phone's voice reads when the server's fails.
- Done (1.167.0, Fred's first try on 18/12: no answer seen, slow start, a Spanish-accented French voice): the phone's
  voice chosen (French of France, Google's first), an answer that does not come back said aloud, the wait and each
  turn's times shown. Left: the cause of the missing answer on Fred's server is not known yet (his version and what
  showed are asked); the slow start with Claude Code (a program per answer): its text is said as it is written since 1.235.0.
- Done (1.200.0): *Quick answers*, what is said aloud to the fast tier, and the model shown each turn.
- Done (1.203.0): *Check Talia* (`TaliaCheck`, `GET /api/talia/check`, `talixio talia-check`): the chain read without a
  model call, the space's level against the model (the likely cause of « no answer » with the Max plan in a
  Confidential space); each turn's transcription time and first word, measured by the server. Left: no timed test call
  of the model from the check (it would cost a turn); the measures are not kept (no history of turns' times).
- Done (1.293.0): the server's voices are the new Siwis, Gilles, UPMC and Alba (`FleetServices::VOICES`), all usable on a server that is
  sold. Left: which one is the first choice (still Siwis, not heard by Fred yet); the engine follows the image's Python (3.13), so an
  image on another Python needs its wheels; not run on an ARM server; `onnxruntime` stays at 1.28.0, later ones report to Microsoft.
- Wake word (1.296.0, 1.298.0, 1.312.0): a new trainer (`tools/wakeword/`, what it taught us in `android/README.md`). 24 % caught on 18/12 at 1.8 false
  wakes an hour; 80.0 % on 27/12 at 0.84 (French readers 0.2), on 4,500 « Talia » made on GitHub: just the bar, no margin (81.2 % at 0.56 on those made aside). The weights (`start.npz`) are trained aside, in stages; the workflow
  measures them and decides whether they are published. Left: the workflow's own rounds, on examples made anew, fell to 61-70 % and why is not known
  (not the share of close words: three were tried); words close to it wake it about one time in seven; the figures are a little kind, since
  recipes were compared on the voices and the hours that measure them, and no real voice has. Next, if it is needed: a check of the word by the
  phone's own recogniser (Android 13), then a few dozen « Talia » of the owner's voice.
- Done (1.231.0): the admin page's Services tab turns on Ollama, whisper.cpp, Piper, Collabora and TimesFM (`FleetServices`).
  Left: a single server made with `install.sh` has no such page (its options stay the way); Signal still needs its
  registration by command; a person's device does not switch to the server's voice by itself.
- Left from J0-3: `install.sh` has no Piper step (Docker: the Services tab); a voice is read sentence by
  sentence, each a request (no streaming of the sound inside a sentence); the voices are not compared side by side on a
  real phone (Fred's ear decides); no cloud voice (Mistral, ElevenLabs: confidentiality first).
- Done (1.219.0, Fred could not find where to get Talia): Talia's screen offers the Android app and talia-pc.exe (served
  by the assistant, `TaliaPc`, `/api/talia/pc(.exe)`) with the command that connects the PC, and says why either is
  missing. Left: no installer for the PC (a plain program, no start menu entry); the QR code opens the page, not the APK.
- Done (1.258.0): the same downloads on a Docker server (`TaliaGet`), taken at the press of the button; links from My account
  and Settings (`#talia/get`); downloads inside the Android app. Left: each assistant of a server keeps its own copy and
  its own signing key; Google extends its developer verification to every Android in 2027: an APK that is not registered may
  then need Android's « advanced flow » to install, so the owner should register the app (or put it on Google Play) before
  Talia is sold.
- Done (1.265.0, after the first installation on a real phone): the app knows the address of the assistant that served it, checks
  one that is typed and lets it be changed anywhere; QR codes with the standard's border. The single QR code that also signs
  the phone in came with 1.266.0.
- Done (1.309.0): talia-pc connects through the browser (`#talia/pc/<port>/<state>`, the code goes back to 127.0.0.1), knows the
  address of the assistant that served it, and speaks French.
- Done (1.330.0): Talia opens and shows on the PC (`PcOrders`, `PcTools`, `desktop/` `Gestures.kt`): a page, a library document, an app, a web site, a file of
  Documents or the Desktop, the sound, the lock. The PC comes for its orders and holds its own list. Left, each to be decided by the owner: programs to
  start from a list the person writes, the screen shown on the phone, files moved, an installation, waking the PC. Never a terminal while a PC holds keys
  to servers. Also left: a try on a real PC, a shortcut that stops it from anywhere, the full screen for a dashboard.
- Done (1.327.0): dictating to Talia, written as it is said, sent by a touch (`core/Dictation`, `/api/talia/hear?live=1`), on the phone and the PC.
  1.328.0: the words as they are said on the web page and in the fields (`083-hearing.js`). Left: on the web, the whole sound goes again each time,
  up to five minutes of it, not cut in parts as in the app; `/api/transcribe` serves only pages opened before 1.328.0; the phone's own recogniser (Android 13, on the phone only) for the words one by one;
  the sound sent compressed (`Encoder`) once a real phone has recorded a meeting; a try on the owner's phone.
- Done (1.324.0): several lines, pictures and files pasted in Talia's field, on the phone and the PC (`Draft`, `Given`). Left: « Share » to Talia from
  another Android app; to be tried on the owner's phone with its keyboard's own clipboard.
- Done (1.314.0, `desktop/`, Fred expected the phone's screens and not a terminal): Talia for Windows, a real application on the phone's own
  screens and turn (`android/screens`), with its installer, its place near the clock, the bubble and the start with Windows; `talia_pc.py` is gone.
  Left: meetings (no AAC encoder on the JVM: pieces of WAV, or Windows' own encoder), the update by itself (today a download from the assistant),
  a signature (Windows warns at the first opening), a licence of Inno Setup before selling (asked of companies, not required), the voice of the server, and a try with a real microphone and a real « Talia » on a PC.
- Next (review of the application for Windows): sha256 of the Gradle dependencies (`gradle/verification-metadata.xml`), Android and `desktop/`: their
  versions are fixed, their files are not checked, and their code ends in the programs.
- Next, `TaliaPc` (review of 1.309.0): one lock around `download` and `refresh` (together they can cut a new program at the old size); the sha256
  of `info()` is the built program's, not the served one's (the address is added at its end).
- Done (1.266.0, `android/`, Fred expected a real app and not a page): step 1 « Speak » of Talia's own Android app, in Kotlin and Compose:
  pairing by QR code, short code or link, home, voice, answers as cards, decisions, settings, wake word. `:core` holds what the
  watch will share. Left: step 5, the watch (once the
  app is on the owner's phone). Also left: the server's
  Piper voices and the day's thread are not in the app; the page's `TaliaNative` bridge serves only the apps before 1.266.0,
  to delete once they are gone; voice, camera and wake word are to be tried on Fred's phone.
- Done (1.267.0): « For you » and « Objectives » in the Android app; `TaliaGoals` (`GET /api/talia/goals`) puts every objective in one
  list, whoever works on it. Left: the web page's « Objectives » still makes its own list (`taliaGoalList`), without my agent team's.
- Done (1.295.0), steps 2 to 4 of the Android app: a notification when something new waits (`Watch`), the side button, a tile and a widget
  (`Quick.kt`), meetings recorded with the screen off (`MeetingService`, `core/Meeting`, `TaliaMeeting`). Left: to be tried on the owner's
  phone (microphone, encoder, Samsung's side button); a look every quarter of an hour, later while the phone sleeps (instant
  notifications need Google's service, or a connection kept open); what is said offline leaves only while the app is open; the wake word is
  silent during a meeting (one microphone).
- Done (1.225.0, Talia's redesign, lot 5 of `docs/design/talia/presence.md`, the last): on a screen of 1 100 px and more,
  three zones (the presence on the left, 200 px light that never moves, the sentence at 24 px; the canvas in the middle,
  the answer's cards side by side; « For you » / « Objectives » as a right column); on a phone the wrappers vanish
  (display: contents) and nothing changes. Talia's small light on every view but hers and the chat: her state, a touch
  speaks from where you are, an amber dot when an answer waits on her screen. Left: no card panel over the other pages
  (the cards wait on her screen); no keyboard (space held to speak, Escape to stop) nor full-screen button on the PC;
  Talia as the assistant's home and out of « More » on the phone is still Fred's decision (D6).
- Done (1.224.0, Talia's redesign, lot 4 of `docs/design/talia/presence.md`): « For you » and « Objectives » open
  Talia's own lists on her screen (`GET /api/talia/todo`, `App::taliaTodo`: requests, agents' questions and gestures in
  one list, the oldest first; objectives with state, runs, checks and Stop, the teams' directives too); the « done »
  sound and vibration only once an action is really done; vibrations in the sounds' grammar (`TaliaNative.vibrate` in the
  Android app, VIBRATE permission; `navigator.vibrate` in a browser), a setting to turn them off; sounds quiet during a
  meeting. Left: the vibrations are not tried on Fred's S25 yet; the sounds keep their pure tones (a warmer timbre,
  wood or glass, is for later); no « cancelled » sound; « For you » does not list unread notifications (the inbox does).
- Done (1.223.0, Talia's redesign, lot 3 of `docs/design/talia/presence.md`): readable decisions. A request read back
  on the web comes with its card (`Approvals::card`: how to say yes written, what, what leaves, a button naming the
  action; in the app only, no approve button); the ten seconds after a « oui » as a bar emptying, with Cancel; after a
  « oui » to a request that leaves the server, « Tap to confirm »; options said by their words and answered by words,
  place or letter (`TaliaQuestions::byWord`), one full line each on screen; « silence », « répète », « plus tard »
  (`Agent::isLater`, the window closes); the rules of a sentence written to be heard in `SPOKEN_STYLE`. Left: the button
  names the action with the request's own summary (no per-tool verb and recipient); « silence » cannot cut Talia while
  she speaks (no listening while she speaks: the orb's touch stops her, and cancels as « stop » does); the 10 s bar
  starts when the answer has been said, so it may show less than ten seconds.
- Done (1.222.0, Talia's redesign, lot 2 of `docs/design/talia/presence.md`): one answer at a time, the light steps
  aside into the dock (64 px) while the cards come up (320 ms, 60 ms apart; out in 200 ms), the answer before goes to the
  day's thread (« Earlier today », or pull down; today only, on the device), at rest an untouched answer leaves after
  10 s and one waiting for a decision stays, tables show five rows then « and N more », the line card gets its area,
  cards lose coloured edges and shadows. Left: the cards come up when the answer is complete, not line by line in step
  with the voice; the figure is 32 px (the scale's largest step), not 48; the thread is on the device only (the chat
  keeps the history); several cards side by side on a big screen wait for lot 5.
- Done (1.221.0, Fred, 20/12: « important »): a meeting started on Talia's screen is transcribed as it goes (30 s
  pieces, `Recordings::live`, the end of the previous pieces given to the next so the speaker labels carry over), Talia
  answers « what did we decide? » from it during the meeting, and the minutes come from the pieces without sending the
  whole recording again. Left: live only for a meeting started from Talia (not from the chat's record button); a word
  cut at a piece's boundary may be lost or doubled; speakers are told apart by the transcriber per piece, not by their
  voice (no diarization such as pyannote on the server yet: a heavy install; whisper.cpp gives no labels); a voiceprint
  that recognises a known person from one meeting to the next only with that person's consent (GDPR, biometric data).
- Done in part (1.220.0, Talia's redesign, lot 1 of `docs/design/talia/presence.md`): an empty, dark screen, a light
  whose colour says who speaks and whose ring follows the microphone, the settings in a sheet (four groups), the install
  card once under the light, « For you » and « Objectives » under the thumb. All five lots built (lot 2 in 1.222.0, lot 3 in 1.223.0, lot 4 in 1.224.0, lot 5 in 1.225.0):
  [done] lot 3, readable approvals (the gesture written, the button naming the action and its
  recipient, the 10 s ring, class C without a button, options said by their word, spoken-style rules, « silence »,
  « répète », « plus tard », « fin de réunion »); lot 4, « For you » and « Objectives » as Talia's own lists, the « done »
  sound, vibrations in the Android app; lot 5, the PC in three zones and a small light everywhere in the assistant.
  Waiting for Fred: Talia as the assistant's home and out of « More » on the phone (the bottom bar of five is a design
  decision, D6). Set aside: a face or an avatar, settings on the main screen, a permanent dashboard.
- Done: J4-1 (1.205.0) and J4-4: Talia on a Windows PC, a real application since 1.314.0 (`desktop/`, decided by Fred to stay in this repository).
  Left: J4-2 the office station and its 9-out-of-10 measure; no echo cancellation (Talia's own voice is not heard as a new word because the
  listening pauses).
- Done: J1-1 and J1-2 (1.115.0, the Talia screen: six states, four sounds, hands-free with silence detection, short
  spoken answers with details after « --- »).
- Left from J1-1/J1-2: the silence threshold is fixed (level 6 of 128, 1.3 s), not tuned on a real phone; no wake word
  (J4/J6b); the screen keeps no history across visits (the chat has it); the trial's two transcriptions double the
  transcription cost of a turn.
- Done: J1-6 (1.116.0): a « oui » said aloud is held 10 s, « stop » or the Stop button cancels it, Talia says when it is
  too late; mode trajet (« je conduis » / « je suis arrivé »).
- Left from J1-6: the hold is fixed (`Approvals::HOLD`, no setting); « stop » cuts approvals only, not an agent session
  or a job (« stop per objective » is B-2); no interruption by voice while Talia speaks (J4, echo cancellation); the
  mode trajet is told by voice or a box, not by the car's Bluetooth (needs the Android app, J6); classes A/B/C (J1-3)
  will decide what may go out on a « oui » while driving. Set aside: « stop everything » (a general pause), not asked.
- Done: J1-7 (1.117.0): messages said aloud, and the answers to them, are labelled in the chat.
- Left from J1-7: Telegram and Signal show nothing of it (their own voice messages are their mark).
- Done: J1-3, for approvals (1.118.0): classes A/B/C for a spoken « oui » (`VoiceRules`), a touch for B on Talia's card,
  a setting that only narrows, « oui, mais … ».
- Left from J1-3: report cards (a goal's report read as a card) and decision cards with lettered options from an
  agent's proposal (J3-5 reads the sessions' questions); the classes are by tool, not by content (an email to yourself
  is B like any email); no screen to set them per kind (a text setting, R283 has no mockup); in mode trajet, B requests
  are not yet gathered into « to see when stopped » (they wait in the approvals list).
- Done: J3-5 (1.119.0): the sessions' questions read as cards, answered aloud (or by a button per option) as yours.
- Left from J3-5: Talixio Code's own « À vous » screen is not read (its questions reach the board only through the
  hooks); R191 on Talixio Code's side (a relayed answer refused there) is in that repository; options are parsed from
  « A) … » lines only.
- Done: B-2 (1.120.0): « arrête l'objectif … » stops one objective and its agent.
- Left from B-2: per pilot (Business, Infra, Dev) needs the pilots first; Fleet agents are not reached (Fleet's own stop).
- Done: B-1's code (1.121.0): `goal_start`, « où en est l'objectif … », « compte rendu de l'objectif … ».
- Left from B-1: the real trial (an existing worksite of Fred's made an objective, B-3's week of use); Worksites
  (directives) do not become objectives by themselves (R160, the tab rename, is a decision); the report is read from the
  session's last message, not a separate document.
- Done: J3-1 (1.165.0, R160 decided by Fred on 18/12): Pilotage's « Missions » (« Worksites ») tab is **Objectives** for
  good: the objectives on a repository (the board's) and those without one (the director's directives, a team of
  roles) side by side, each with its *New objective* button; « où en est / compte rendu / arrête l'objectif … » reach
  both kinds.
- Left from J3-1: the internal names stay (`data-ptab="chantiers"`, `pilotChantiers`, the `directives` table, the
  `Director` class); an objective without a repository has no checks (its result is the director's aggregate), and one
  cannot move from one kind to the other; Fleet's objectives (J3 with Sa) will be a third source in the same tab.
- Done in part: J2-5 and J2-4 (1.122.0): « mode réunion » starts the meeting recorder; a report or an app asked aloud is
  made and said in one sentence.
- Done (1.207.0, R252/R253): « fin de la réunion » ends and summarises the meeting, the people in the room are to be
  told at the start, Talia's screen shows the recording, the summary offers calendar entries. Left: the people's names
  in a local transcription (R252); « fin de la réunion » is heard only on Talia's screen (the recorder lives in the
  chat), not on the PC; consent is asked to be said, not recorded.
- Done: J2-1 (1.126.2): cards (figure, curve, table) in answers, the chat's and Talia's.
- Left from J2-1: the cards are asked of the model for spoken answers only; no bar chart or several curves.
- Done: J3-7 (1.127.0): the night mandate (a rule until 08:00) and the morning pack.
- Done (1.302.0): the morning pack is pushed at a set time, as one notification that opens Projects.
- Left from J3-7: the mandate is one rule for
  every agent, not per project.
- Planned (decided by Fred, 17 December 2026): J6c, Talia on the watch, right after J6a is installed: Wear OS first, a Zepp
  OS (Amazfit) variant noted; spec in `docs/design/talia/README.md`. Not coded before J6a is in use.
- Done: J3-6 (1.129.0): the gestures only Fred makes, prepared by a session (`agent-hook.sh gesture`) or the assistant
  (`gesture_prepare`), reminded when due, read aloud without the command, marked done by him; nothing runs them.
- Left from J3-6: Talixio Code's own « À vous » gestures are not imported. (Done in 1.137.0: « the right time » can be a
  watcher's event, the pipeline turning green, instead of a time.)
- Done: J3-8 (1.135.0): the watchers, without a model (Automations): a webhook signed with the watcher's
  secret (GitHub, GitLab, Bearer or HMAC), a page that must answer, a certificate that expires, a date; a filter;
  repeats dropped, 60 an hour; a notice and the chosen routine run at once (its own prompt; it reads `watch_events`,
  marked as outside content). R213 and R215 taken the safe way, to confirm with Fred: you alone make watchers; the
  public receiver is the assistant's.
- Done: J3-9 (1.136.0): the loose ends without a model (`LooseEnds`): objectives without news or waiting, emails to
  answer, tasks past their date, gestures and requests waiting, studies to relaunch; in the morning point, « qu'est-ce
  qui traîne ? », the read tool `loose_ends`.
- Done: J3-10 (1.139.0): the indicators from truths outside the agents (`Indicators`): your decisions on their
  requests, objectives met by their checks, your votes on routines, gestures done; week against week, on the Activity
  page, « les indicateurs », the read tool `indicators`.
- Done: J2-3 (1.141.0): Dolibarr read (`Dolibarr`, Settings → Connected accounts → Dolibarr): unpaid and late
  invoices, open quotes, one customer, the month's invoicing, the read tool `dolibarr`; « qui me doit de l'argent ? »
  without the model (customers named on the web app or at internal level).
- Done: J2-2 (1.142.0): « état du parc » answered without the model, a sentence then a table card of the machines
  (needing attention first) and a CVE card; the late invoices as a card in « qui me doit de l'argent ? ».
- Done: J6-1's code (1.164.0): the wake word « Talia » in the Android app: openWakeWord's pipeline on ONNX Runtime
  (`WakeDetector`, checked equal to openWakeWord's Python), a foreground service while the user has it on
  (`WakeService`), the switch on Talia's screen, the models served by the assistant (`TaliaWake`, `/api/talia/wake`,
  `talixio talia-wake`), trained by `tools/wakeword/train.py` and the workflow *talia wake word*
  (published only at 80 % caught and at most one false wake per hour of speech).
- Left from J6-1: the PRD's targets (9/10 at 2 m, under one false wake a day) measured on Fred's phone; a « false wake »
  button that counts; a model trained with real recordings of the user's voice (none is used today); the battery over a
  day; 32-bit phones (arm64 only).
- Done: J6-4 (1.142.1, study): the Android wake-word engine, `docs/design/talia/wake-word-android.md`: openWakeWord
  format on ONNX Runtime Android, livekit-wakeword if it misses the targets; Porcupine is out (no free key since
  30 June 2026). J6-1 is coded once the choice is confirmed and the app is installed on the phone.
- Left from J2-2: no curve over time (the collector's history is not drawn); one machine's detail stays text.
- Left from J2-3: checked against a fake Dolibarr only (the field names `remaintopay`, `fin_validite` and the filter
  syntax are to confirm on Fred's own Dolibarr); the level of business figures (R307, open); no card (curve of
  collections) yet; supplier invoices and bank lines not read.
- Done: J5-2 (1.204.0): payment reminders prepared from the late invoices (`dolibarr_reminders`, a read; each email goes
  through `mail_send`, approved) and draft invoices (`dolibarr_invoice_draft`, always asked, class C by voice) with a
  second key `TALIXIO_DOLIBARR_DRAFT_KEY`. Left: checked against a fake Dolibarr only (`POST /invoices` returning the
  id, the fields `subprice`/`tva_tx`/`note_public` to confirm on Fred's Dolibarr); no product from the catalogue (free
  lines only); no recurring invoice; the reminder's PDF of the invoice is not attached; no follow-up of the reminders
  sent (a reminder twice in a week is not stopped). Set aside: validating or sending an invoice from the assistant.
- Done: J7-2 (1.213.0): A/B trials of a role's instructions (`team_ab_trial`), from an accepted proposal or the person's
  change, as a team mission; the verdict comes in the mission's report. Left: no button on the notebook (by voice or
  chat); the split rests on the lead following its mission (Fleet does not enforce half and half); no adoption from the
  assistant (editing the role's pack stays the person's).
- Done: J5-5 (1.212.0): money within a budget (`money_spend`, `money_spend_over` always asked and class C, `money_list`,
  `money_end`, « combien reste-t-il dans le budget ? »). Left: the assistant decides and records, it does not pay (the
  capped virtual card does; no bank or card API is connected); spends are not matched with the bank's lines or Dolibarr's
  supplier invoices; Fleet's agents ask for money through their mission's report, not a command of their own.
- Done: Business pilot, prospects and deadlines (1.210.0): a pipeline of prospects with dated follow-ups (`prospect_save`,
  `prospects`, « qui relancer ? », the daily point), the administrative deadlines (`TALIXIO_DEADLINES`, `deadlines`,
  « les échéances », a week before and the day before, the period's invoicing from Dolibarr; never declared nor signed),
  and an invoice reminded once a week at most. Left: no page or card for the pipeline (chat only); no link between a
  prospect and its contact card or its emails (a reply does not move it to « replied » by itself); deadlines are fixed
  rules (no public holiday shift, no list of forms per legal status: R307 and the legal status are open); the figure
  shown is what was invoiced, not what was collected (Dolibarr payments are not read); Fleet's search for prospects is
  an ordinary mission, with no dedicated role yet.
- Left from J3-10: per agent or per role (today the figures are for all); Fleet's own event codes (R089, J7); a
  replayed check on frozen cases (J7's audit); the weekly three-line notebook read by Talia.
- Left from J3-9: the promises said in a conversation (« je te rappelle demain ») are not read (only gestures and
  requests count); a ready-made routine « proactive review » in Automations; the studies are matched by words of their
  title, not by meaning.
- Left from J3-8: a watcher proposed by an agent and accepted by Fred; waking an objective (Pilotage) and not only a
  routine; Fleet's watchers as nodes of its tree
  (R216) fed by this receiver; other sources (a mailbox, an RSS feed, a CVE list, the quota at 70 %: R214 to list with
  Fred); a cost envelope per objective (R210: today the routine's model call is counted as background work).
- Done: S-5 (1.130.0): the quota register (Activity → Quotas): spend by provider × call type (conversation, voice,
  background), monthly limits per provider and for background work, notices at 80/100 %, background stopped at 100 %,
  the objectives' share of the Claude plan's week.
- Left from S-5 (R246 still open with Fred): no share per pilot (Dev/Business/Infra) nor for Fleet (its calls do not
  reach the assistant yet); the Claude plan is one figure for the week, not split by type; a limit in € (it is in $ like
  the budget).
- Done: S-13 for the Claude plan (1.128.0): objectives wait while the week is used ahead of its share.
- Left from S-13: the month and the paid providers (€) are not smoothed (S-5, the quota register, first); routines and
  jobs are not slowed.
- Done: J6-0's code (1.123.0, `android/`, decided by Fred: in this repository): WebView app, native voice, Speak
  shortcut, headset button. Not built here (no Android SDK in the container): the CI job builds it.
- Done in part: J6-2 (1.124.0): the permanent notification opens Talia listening over the lock screen.
- Done: S-11's assistant side (1.138.0): My agent team (`AgentNetwork`, `TeamTools`), the master's certificate pinned,
  its approvals answered from To handle → My agent team by the person only.
- Done: J7's assistant side (1.138.0): under To handle → My agent team, how the team is doing (the master's synthesis,
  R219: the master audited from the assistant), its missions, the improvement notebook decided by the person, the
  monthly review of five missions drawn at random (J7-3).
- Done: the team factory's assistant side (1.216.0, with agent-network 0.51.0, decision 70 there): « compose l'équipe
  pour … » (`team_compose`), « lis-moi la proposition d'équipe » (`team_proposals`), To handle → My agent team → Team
  proposals, approved or refused by the person only (force for one not reviewed), team roles in force with their version.
- Done with it (1.216.0, agent-network 0.53.0): the audit of the audit's figures: the team in figures per role and
  version, A/B trials adopted or dropped by the person, the reviewer's drills and score.
- Left from the team factory: deciding by voice (today the page only, as for the notebook); a notification when a
  reviewed proposal waits. Done since: the cost in euros per team and per role (estimated, 1.216.0) and drills for the
  auditors (`oversight/auditor`).
- Done: the team's update from To handle → My agent team (1.268.0, with agent-network 0.66.0, decision 89 there), by the
  person only. A team that updates by itself: a notice a day before, and a stop (1.269.0, agent-network 0.67.0, decision 90).
  By a sentence, « mets à jour la flotte » (`TeamUpdateAsk`), and the night after the notice (1.281.0, agent-network 0.79.0,
  decision 101). « Install now » and « Do not install it » on
  the notification itself (1.283.0). Left: opening a repository to the agents who code (`worker`) from here.
  Its version first on the page, the last look and « Check now » (1.272.0, agent-network 0.73.0, decision 95).
  Left: asking for it by voice, and a notice when a new version is out and only the button installs it.
- Done: the visibility objective (1.206.0): `team_visibility_objective`, a mission a publication day for the team's
  `publish/publisher` (text waiting in `/Visibility/posts|articles` or a new one), refusals said, a delay with a hold (J5-4a: prepared,
  said, « annule la publication », then out as written), a point every Monday
  with the visibility figures (`Visibility`, 1.202.0) when they are set. Left: a page for it in Pilotage; an article and
  the post that points to it on the same day are not linked yet; the publisher does not read the figures to choose its
  subjects.
- Done: an objective in free words, one approval of the team (1.239.0): `team_compose` then, the proposal announced, the work
  started once approved, and the assistant woken when a mission given from the chat ends (TALIXIO_TEAM_WAKE). Done since (1.243.0): the same wake
  for the development objectives, Monday's point of all running objectives taken up by the assistant, `goal_point` and `goal_decision`.
  Also a wake for a visibility publication that failed, and TALIXIO_TEAM_WAKE=deep. Left: the decisions shown in Pilotage; deep by default (Fred's choice). Done (1.250.0): provider-independent coordination, first part: tool calls written in the text, repaired arguments, the closest tool names, the coordination bench (tests/more/coordination.php). Left: a live run of the bench per provider (API calls: Fred's choice), a shorter system prompt for small-context models. Done too: prospects from the team's reports into the
  follow-up (the stages new → won/lost already existed).
- Done: the stage signed_up (waiting list or trial) and the pipeline in one line (1.242.0); the team told how to write the
  site's page for one audience (« Page: avocats » through site-publish, served by the site kit at /avocats/, names allowed by the
  site's owner). Done too (1.245.0): the prospects of the missions Claude gives through the Fleet connector. Left: a form on the site for the waiting list (today: the contact address); signed-up people coming in by themselves.
- Done: the visibility objective checked before its launch (1.230.1): prepared articles read whole, articles too long for one
  mission skipped and said, the editorial line read from the library by voice. Left: a page of the texts waiting and prepared
  in Pilotage. Done since (1.230.1): a rehearsal (`PUBLISH_DRY_RUN=1`) gives the text back.
- Done: J5-4c's assistant side, the visibility figures (1.202.0, `Visibility`): the site's own figures (GET /_stats
  of the site kit, counted from Caddy's access log without cookie, daily), LinkedIn impressions said by the person (member analytics are for approved tools only; asked on
  Mondays at 09:00 when a LinkedIn target is set), GitHub stars of listed repositories; monthly targets
  (`TALIXIO_VISIBILITY_TARGETS`); « les chiffres de visibilité » without a model; tool `visibility`. Left: the site
  itself (none online today), LinkedIn by an approved tool (paid, to budget) if the spoken figure is
  not enough, qualified contacts and articles published as figures, a card or chart on a page.
- Done: J5-1, the infrastructure pilot (1.209.0, `InfraTeam`, with agent-network 0.46.0 pack `infra`): a CRITICAL alert
  becomes a mission for the team's `infra/watcher` (opt-in `TALIXIO_INFRA_TEAM`, one per machine per 6 hours); its
  `Proposed action:` lines are said numbered, « prépare l'action N » simulates one (infra_plan), infra_execute always asks.
  Left: the weekly check is not scheduled by the assistant (a routine giving the mission works); group targets are
  not proposed (one machine per action); a recovery (back to OK) does not close the mission.
- Done: J3-2, my agent team on the Agents board (1.208.0, `GET /api/team/overview`): a strip above the board with each
  agent (indented by depth, state, tokens, silence, errors), today's tokens, missions open and what waits for the person,
  read at most once a minute, each part failing on its own. Left: the team's agents are not columns of the board (they
  are not Claude Code sessions and are not answered there); no per-agent stop from the strip (stopping stays a mission).
- Done: J3-4, the read gate for the team (1.201.0, with agent-network 0.43.0): `team_grants` (one token per agent or
  role, kept hashed, shown once; its folders; mode read or ask, a yes holding 7 days) and `team_reads` (each request
  journaled: agent, search or file, results, served/refused/pending/approved/denied), under To handle → My agent team;
  Internal only even inside a named folder (tested against a Confidential space). Left: grants on other sources than
  the library (mail, calendar: not open to the team at all today), a grant that expires by itself.
- Done: a development objective by voice, end to end (1.173.0, with agent-network 0.42.0): `team_dev_objective`
  (« lance un objectif de dev sur le projet X », voice class B), the team's `code/lead` runs up to N sessions on one
  branch, the session opens the pull request (`CODE_OPEN_PR`), `TeamDev` follows the mission every 2 minutes while it
  runs and says its end once (the lead's « Aloud: » paragraph + the pull request); « où en est / arrête l'objectif X »
  and the morning point cover it. Done (1.264.0): several at once
  (`team_dev_group`, `TeamDev::startAll`), who codes each (Claude Code, or the team's own `code/worker` with a model of the team, or
  both to compare: `DevTask`), and their list in Pilotage → Objectives. Left: the team's projects read from the master (it keeps
  `CODE_PROJECTS` as a secret: those already used are offered), the tokens of one mission alone (the master counts the whole team's while
  it runs), these missions also listed under Missions, the pull request's review comments brought back to a next session.
- Done: proactive analyses (1.172.0, PRD Fleet): the loose ends said each day at `TALIXIO_LOOSE_ENDS_AT` (09:00), only
  what is new, again after a week, the team's missions open for 3 days included; no model. Left: follow-ups owed by
  others (an email you sent without an answer: needs the sent folder in the mail sorting), drafting the reminder email
  itself (a model call, to be proposed as an approval).
- Done: quota alerts for the team (1.171.0, PRD Fleet): a team model at 80 % of a daily cap or at it is notified once a
  day and level (checked every 10 minutes from `/api/models` routes). Left: a weekly or monthly cap on the team (the
  master only counts per day), alerts on paid providers' € for the team (needs the master's prices).
- Done: the library as the team's memory (1.170.0, PRD Fleet): `GET /api/team/library` with the team's own token, one
  folder, Internal only, as stored, read only, counted (agent-network pack `assistant`). Left: search by meaning for
  the team (keywords only, so no embeddings call is made on its behalf); chats and memory notes stay closed on purpose.
- Done: sessions that stay open, asked for by a sentence (1.271.0, agent-network 0.71.0): open, list, stop, from the voice or the
  chat (`CodeSessionAsk`, `CodeSessions`, tools `team_session_*`). Left: the sessions opened again after a restart of their machine; several machines for sessions, and the load between
  them; a list with buttons on Pilotage → Agents.
- Done: the Google account Gemini codes with, connected in « AI sign-ins », Claude's renewed there too, and a task given to Gemini by a
  sentence (1.303.0, agent-network 0.90.0, `CodeSignIns`). Left: a real trial against Claude Code; what is left of the Google plan's
  quota; Claude's very first sign-in from here; an objective followed with Gemini, whose sessions do not stay open.
- Done: the team's git tokens, given in « Git access » with the password and passed on without being written here (1.277.0, agent-network
  0.77.0, `CodeTokens`). Left: signing in to GitHub and GitLab instead of a token (short-lived ones); GitLab's fine-grained tokens, to try.
- Done: the repositories those sessions may be opened on, chosen on Pilotage → Agents, « + Git repository », or by a sentence (1.273.0,
  agent-network 0.75.0, `CodeRepositories`). Left: a session opened from the list with one button; whether `main` is protected, said for each repository.
- Done: a session's screen on a phone (1.274.0): the sign that it works, staying at the end, Claude Code's notes to itself told apart
  (`HarnessNote`). Left: what a session open in the Claude app runs right now (agent-network does not say it yet); the first message
  as its title; projects in the manner of Claude's.
- Done: code sessions on the team from the assistant (1.160.0): To handle → My agent team → Code sessions, a Fleet
  session's card on the board goes on with its branch, tool `team_code_session` (approved first). Done (1.252.0): a session asks its question on the board
  and goes on with the reply (agent-network 0.61.0, `ask=N`). Left: a second coding tool than Claude Code in those
  sessions (OpenCode first), then a provider per project; the list of the team's projects is typed, not read from the master (CODE_PROJECTS is a secret setting there).
- Done: the routes over several LLM providers, assistant side (1.145.0): To handle → My agent team lists each route,
  its models in order with their region, daily caps and today's use; `team_missions` with `routes` reads them.
- Left from the routes: caps in euros and the plan's % (the registry of 1.130.0) are not yet pushed to the master as
  caps; a route per space level (Confidential → Europe only) is not chosen by the assistant yet.
- Left from S-11: the tunnel from a VM to the house (infrastructure); Talia does not yet read the team's requests aloud
  (they are class C for now: a touch on the page); the team's missions are in To handle → My agent team but not yet on
  the burndown nor in Pilotage; a mission per pilot (Business, Infra, Dev) once the pilots exist; the team's spend
  is not yet in the plan registry (S-5).
- Done: J6-3 (1.126.1): the release workflow signs the APK with the owner's key, `talixio talia-apk` puts it on the
  server, Talia's screen offers it and the update.
- Done: J6-3 without a gesture (1.133.0): CI publishes the unsigned build (`android-build.yml`, release `talia-build`),
  the assistant fetches it, checks its sha256 and signs it with its own key (`ApkSigner`, JAR v1 signature, made once
  in the data folder); `targetSdk` 29 so Android accepts that signature. The owner's keystore path stays as an option.
- Done (1.299.0): the headset's button with the screen off (`Headset.kt`, `android/README.md`). Left: a try with real headsets (Galaxy Buds keep
  their long press for what their own app says); a wired headset's long press while the screen is on (Android then asks for a web search);
  answering on a locked phone without a trusted headset, for questions that only read.
- Left from J6a: a test on a real phone; an APK v2 signature in PHP (would
  allow `targetSdk` ≥ 30 and Play-style installs); the key's backup goes with the data folder's.
- Next: Z-2 (Remote Control sessions on the board, needs a real session), Z-3 (backup, the client projects and debian
  on the board).

### Roles and the agent factory (`docs/design/agent-factory.md`)
- Teams (`kind: team`, a saved set of roles).
- Tier C, the disposable desktop environment (phase 5).
- Raising a directive's priority actually slowing the others (today it is stored and shown only).
- Hands-free "talk to the director" (send on silence).
- A skill map (clusters, duplicates in red) and the Teams ▸ roles ▸ skills library level.
- A "show individual workers" toggle on Activity.
- A skill showing every role that uses it (unsure).

### Orchestration and hub (`docs/design/orchestration.md`)
- **Phase 3, the conductor on Claude Code's documented commands:** `--cloud`, `claude agents --json`, `logs`.
  Local sessions are covered differently, by the agent board.
- **Phase 6, "ask the company brain":** a hub turn scoped to its company knowledge base. Federation questions
  (1.33.0) are person to person only.
- One space linked to several hubs (the contractor case).
- An audit log of each cross-edge message with the budget it carried (unsure whether it exists).

### Federation (`docs/design/federation.md`)
- More kinds of shares (a space's board, a document): today only the digest can be shared.
- A per-message HMAC signature, needed only behind untrusted proxies.
- Multi-hop forwarding: excluded by design. If it is ever added, it reuses the relay's envelope.

### Models and budget
- Forecast models marked *soon*: Granite TTM-r2, Toto, TiRex (`src/Model/ModelCatalog.php`).
- The Chronos-2 / TimesFM image, tried with real weights (audit 9.3).
- Done (1.262.0): new default models (AKI.IO DeepSeek V4.1 Flash 1214; Mistral 5 Flash and Large 4) and a tier set to a
  model the provider stops is asked about (`Sovereign::RETIRED`; 1.264.1: nothing dearer, or from an unknown region, without a yes).
- Done (1.263.0): the stop dates, prices and replacements are read from a model inventory (`src/Model/ModelUpdates.php`,
  talixio-cloud-inventory); `RETIRED` stays for an assistant without one. Left: a space cannot choose a different replacement
  from the others; the embedding model is only marked as stopping (a new one means indexing the library again).
- Done (1.275.0): the inventory knows which models are in use and what the assistant is made of (`src/Core/Components.php`), for the
  published flaws of its libraries. Left: PHP, the web server and Claude Code, which come from the machine or the image, are not in that list.
- Done (1.320.0): the inventory set once on the admin page for every assistant (`src/Fleet/FleetInventory.php`), with its private address;
  from the command line for talixio-debian (1.322.0, `fleetctl.php inventory`). Left: the assistants of one server share one key, so the inventory shows the models in use of the last one that asked.
  AKI.IO ids come from its API docs: whether the older names without `-tl5` still answer is to confirm on a real key.
  Other stops seen by the inventory and not handled here (dates disputed between sources): Gemini 2.5, gpt-5.1, the
  Mistral `-latest` aliases, voxtral-mini-latest.

### Mail, calendar, contacts, channels
- Audit 8.4 (D8): mail, calendar and contacts at the centre:
  - follow-ups ("awaiting a reply", "promised by me");
  - context per thread;
  - meeting preparation from a person's card;
  - easier own OAuth apps.
- Discord, Slack, WhatsApp and Teams channels: only web, e-mail, Telegram and Signal exist.
- Spoken replies (text to speech).
- Sign in with Google (OAuth, XOAUTH2) for Gmail mailboxes, set aside in 1.90.1: Gmail works with an app password;
  Google's mail scope is restricted (security review, weekly re-consent while the Google app is in testing).
- Done (1.91.1): the three details of 1.89.1's review: `docs/design` out of the Docker image, a space's colour only
  `#rrggbb` when it leaves the server (and escaped in the page), the first names' zip limited on its real unpacked size.
- Done (1.91.0): emails and privacy: what goes to a search-by-meaning service outside this server is pseudonymised
  (`Embeddings::$mask`, Pii::forModel at the current level), so an email's sender, subject and start no longer leave in
  clear when the sorting compares it; the sorting's cards (`mail_triage`) are removed after *Keep sorted emails*
  (`TALIXIO_MAIL_DAYS`, 90 days, Store::KEEP_DAYS). FAQ *Where my data goes* → *Your emails*. Left: the vectors already
  computed from clear text stay until their text is indexed again; contacts made from senders are kept.
- Done (1.90.1): Gmail mailboxes: Google's "Application-specific password required" refusal (IMAP and SMTP) is
  explained in plain words with the app-password steps; an empty SMTP host next to imap.gmail.com becomes
  smtp.gmail.com; Gmail hints in Settings; FAQ section *Gmail mailboxes*. Left: a Workspace account whose admin turned
  off IMAP or app passwords gets Google's own message only.

### Quality and onboarding
- Audit 8.3 (D7), answer quality:
  - 👍/👎 and "wrong source" on chat answers (today only routine items are rated);
  - a nightly replay of 50 questions.
- Audit 8.7 (D10): a five-step first-run wizard, "a first useful briefing in 15 minutes", with provider and model
  setup.

### Interface (audit 5.4, 5.6, waiting for D9)
- U17: one name per page (Utilisation/Activité, Fichiers/Bibliothèque, Calendrier/Agenda,
  jobs/travaux/chantiers).
- U30-U36:
  - one tab component;
  - one badge per Pilotage tab;
  - a single mic button;
  - the Library toolbar, the navigation and the Settings header;
  - less wasted space.

### Interface redesign (`docs/design/redesign/`: `tech-components.md`, `maquettes/socle/`)
- Done (1.226.1): the design system built from the code for claude.ai (`tools/design-sync/`). What building it showed:
  the lists, the fields, the states and the table heads were each dressed page by page. Done in 1.226.2 (`:root select`,
  `.small`) and 1.226.3 (`:root input`, `:root textarea`, the state chip, `th`) and 1.226.5 (`.chip`, `.tag`,
  `.privacy-badge`, the model cards' titles). Left: the small headings of the menus and side panels, in capitals.
- Done 1.73.0 (D1, foundations): the `?ui=next` / `?ui=old` flag (class `ui-next` on `<html>`, kept per browser and
  instance); the socle's tokens under `:root.ui-next` in shadcn's names, light, dark and space colour, the old tokens
  fed from them under the flag; Geist 5.3.0 and Geist Mono self-hosted (`vendor/geist-5.3.0/`); the Lucide subset
  (`icons.js`, 110 icons, lucide-static 1.88.0, its generator in `web/vendor-src/lucide/`) and `icon()`; `ui.js`
  (arrows in menus, tabs and lists, Tab kept in a dialog, toasts, `commandfor` fallback); both in the service worker;
  the teal « T. » app icons, favicon and badge for everyone (E7). Tests: `tests/more/ui_next.php`,
  `tests/more/vendoring.php`, a second `?ui=next` pass in `tests/browser/design.mjs`.
- Done 1.74.0 (D2, components, under the flag): the type-scale decision (the socle's 7 steps and its other sizes in
  `:root.ui-next`, the old 5 steps outside, both stated in `assess_f.php`); the socle's look on the app's buttons,
  fields, tick boxes, cards, badges and pills, `.seg`, tabs, tables, banner, empty states, menus (`.space-menu`),
  dialogs, the Install sheet and `#toast`; the missing components with the socle's names (secondary, destructive, icon
  and link buttons, radio, switch, status badges, `.menu`, popover, tooltip, dialog parts, `<dialog class="sheet">`,
  skeleton, progress); `ui.js`: tooltips, popover placement, `closedby="any"`; contrast, menus and dialogs with the
  keyboard checked in the browser in light and dark; the old interface's computed styles pinned
  (`tests/browser/old-ui-styles.json`); `TALIXIO_TEST_UI=next` runs the flows under the flag. Tests:
  `tests/more/ui_components.php`, `design.mjs`'s `components()`.
- Left from D2:
  - **Combobox** (Basecoat's `combobox.min.js`, vendored à la carte): no screen needs a rich select yet. The ⌘K
    palette (D4) did not bring it: it is the app's own (see Done (D4)).
  - **Tooltips in use:** `[data-tooltip]` works but no button carries it yet; the icon buttons get it with the shell
    (D3), replacing their `title`.
  - The socle's `--h-nav`, layout widths and breakpoints: with the shell (D3).
  - The pages' own field and button rules (sizes, a few colours) stay until each page is redone: the D2 rules only
    replace the base look (`:where(.ui-next)`). The old `.chip`, `.count`, `.meter` and the chart `.tip` keep their
    look until their page; the socle's `.status`, `.avatar`, `.ft`, `.kv`, approval card and steps come with the pages
    that use them (D5+).
  - ~~`TALIXIO_TEST_UI=next` is not in CI: the flows run once per release under the flag by hand (about 3 minutes).~~
    Done in D15b: there is no flag any more; the flows run in the one interface.
  - ~~Contrast is checked for text and the primary button; the 3:1 of control borders on every surface is checked from
    the tokens (`docs/design/redesign/maquettes/socle/contrast.mjs`), not yet in the browser.~~ Done in D14: text and
    field edges are measured in the browser on every view, both themes, five widths (`tests/browser/a11y.mjs`).
- Still open from D1:
  - ~~**Two names taken:** shadcn's `--accent` (hover grey) and `--muted` (calm surface) are `--sc-accent` and `--sc-muted`
    while ~400 old rules read `--accent` (the app's colour) and `--muted` (secondary text); renamed at the switch-over.~~
    Done in C1: one set of names, `--accent` and `--muted` are shadcn's.
  - The socle's `--space-1…6` colours were not brought over: spaces keep the colours the person chose.
  - A space colour as the brand: white text on it is not checked at 4.5:1 (as for the old `--accent-ink`).
  - The in-app logo (`.mark`, drawn in CSS) is still the old one in both interfaces: with the shell (D3/D13).
  - ~~A Settings → Appearance toggle « New interface (preview) » (tech-components §5)~~: done in D9 (Interface: New
    (preview) / Classic).
  - ~~Basecoat's command script, vendored à la carte, with the palette (D4)~~: not needed, the palette is the app's
    own (`TalixioUI.command` in `ui.js`, D4).
  - `vendor/qrcode.js` has no version in its name (it is qrcode-generator 1.4.4): renaming it touches the admin page's
    route (`src/Fleet/AdminWeb.php`); `tests/more/vendoring.php` lists it as the one exception.
- Done 1.75.0 (D3, shell): under the flag, the sidebar in groups (Notifications; Work: Chat, Tasks, Files, People,
  Mail; Automate: Automations, Pilotage, Apps; Assistant: Memory, Privacy, Usage, Settings) with Lucide icons, built
  in `app.js` (`shellNext()`) from the existing links so ids, `data-view` and badges are kept; icons only from 761 to
  1279 px (the fold button hidden there); a bottom bar of five (Chat, Tasks, Notifications, Files, More) at 760 px
  and below, targets ≥ 40 px; account, space and More menus placed inside the viewport at each width. The old
  interface is unchanged (its rail layout is compared with one captured from 1.73.0). Tokens `--sidebar-w`,
  `--sidebar-w-collapsed`, `--h-nav`, `--h-topbar`, `--h-topbar-mobile`, `--h-tabbar` defined in the shell section.
  Tests: `tests/more/ui_shell.php`, `tests/browser/shell.mjs` (+ `rail-old.json`).
- Left from D3:
  - The pages' own headers (`.page-head`) keep their old look: restyled with each page. Only the chat's topbar
    takes the socle's height.
  - ~~The ⌘K palette and the « + New » button~~ (done in D4, in the sidebar, not the topbar); the inspector.
  - On a phone, the Pilotage badge is not shown: Pilotage lives in More (a dot on More would carry it).
  - The account menu still lists Settings, Memory, Privacy and Usage, now also in the sidebar; the socle has a
    shorter account menu.
  - The « Worker offline » line stays in the sidebar foot; the socle puts presence on the avatar.
  - Menu items themselves (padding, hover) are D2's; D3 only places the menus.
  - Seen in both interfaces, not caused by D3: at 390 px the chat's empty welcome block (420 px wide) is cut on the
    right; at 1024 px the board's columns scroll sideways (the board: fixed under the flag in D7). With the pages.
  - `rail-old.json` holds pixel positions measured with the bundled fonts: a font change in the old interface
    means capturing it again.
- Done (D4, palette and « + New », under the flag): « + New » and « Search ⌘K » under the context at the top of the
  sidebar (square icons on the icon rail, their names as tooltips; on a phone the first two entries of More); the ⌘K /
  Ctrl+K palette, a modal `<dialog>` with a combobox driving a listbox in labelled groups (Go to: the 14 views; Create;
  Conversations: one per space, 5 until you type; Settings: the 9 sections, 4 until you type), filtered as you type
  (case and accents ignored, the English names also match), arrows, Enter, a click, Escape, ⌘K again to close, focus
  back to where it was; a full-screen sheet with a Close button at 760 px and less; not over another open dialog. The
  New menu (message, task, note, upload, contact, space) holds the palette's create actions; each navigates and does
  what the view's own button does (`#board-new`, Files' « New note », which creates an empty note in /Notes, and
  upload, `#people-new`, the space editor). The palette
  is the app's own (`TalixioUI.command` in `ui.js`, about 120 lines) rather than Basecoat's `command.min.js`: that one
  expects Basecoat's markup and stylesheet, which the app does not load (tech-components §4), so nothing was vendored.
  Tokens `--w-command`, `--h-command-input`, `--h-command-list`, `--command-top`, `--h-kbd` in the palette section.
  Tests: `tests/more/ui_palette.php`, `tests/browser/palette.mjs`.
- Left from D4:
  - **Search results in the palette** (ux-architecture §3.4, sections 3-5): messages and memory (`api/search`), files
    (`api/library/search?mode=quick`), tasks and contacts. They need results that arrive while you type and the
    space's privacy level applied; the palette only navigates and creates for now.
  - The `/` shortcut outside a field, the assistants in « Go to », and the actions of §3.4 that are settings (theme,
    language, run the checks, record a meeting): not listed yet.
  - On a phone, Search and New are in More: the socle's magnifier and « + » in the top bar wait for the pages' headers.
  - « Conversations » are the spaces (one conversation each), in the space list's order, not by last activity.
  - ~~The palette's field shows no focus ring (the caret and the open dialog show where the focus is), as in shadcn's
    command: to confirm with the accessibility audit.~~ Done in D14: the field's line turns to the ring colour, 2 px.
  - The inspector (was D4 in the plan of D3's leftovers): with the pages that use it.

- Done (D5, chat, under the flag): the thread as one reading column (`--reading-w` 720 px, the socle's); your message on
  the calm surface (`--sc-muted`), the answer as text with no bubble; the composer as the socle's card (box on top,
  Attach left, Dictate / Record / Send right, a focus ring, the level borders kept); Lucide icons in the bar and the
  composer (`chatNext()`, and `sendMode()` for Send/Stop; `audio-lines` added to `icons.js` for Record); the approval
  card with a « Waiting for approval » status and its icon, the request as its title, the folded arguments kept, the
  actions at the foot (primary last; first and full width on a phone); steps (`.activity`, `.jobcard`) as the socle's
  live pill and folded card; technical details (`.tech`, an answer's model and tokens) hidden unless `html.show-tech`;
  the 390 px welcome no longer cut (D3's leftover), its suggestions wrapping; targets of 44 px on a phone. Tokens
  `--reading-w`, `--w-bubble`, `--h-status`, `--caret-w`, `--dur-blink`, `--wide-room` in the chat section. Tests:
  `tests/more/ui_chat.php`, `tests/browser/chat.mjs` (+ `chat-old.json`).
- Left from D5:
  - The conversation list column and the inspector of `discussion.html` (with D4's inspector).
  - Approvals stay docked above the composer (`#approvals`); the socle shows them inline in the thread, at the point of
    the request. Moving them changes `loadApprovals()` and the flows that read `#approvals`.
  - The composer's note under the box (the socle's « where this goes » line): its claim is to be checked against what
    the app actually sends before it is written.
  - ~~The assistant's avatar beside an answer (with the in-app logo, D13).~~ Done in D13, from 1024 px; see *Left from D13*
    for the phone.
  - No setting shows technical details yet: `html.show-tech` has no toggle in the app (a Settings entry, later).

  - The assistant's avatar beside an answer (with the in-app logo, D13).
  - ~~No setting shows technical details yet~~: done in D9 (Settings › Essentials › Appearance › Show technical details).
  - `icons.js` was regenerated with `audio-lines`: another step adding icons regenerates it too (merge by rebuilding
    with `web/vendor-src/lucide/build-icons.mjs`, not by hand).
  - `chat-old.json` holds computed styles of the old chat: a change to the old interface's chat means capturing it
    again.

- Done (D7, Tasks, under the flag): the Tasks view (Today, Board, List, Week, Month, Overall order) after
  `maquettes/pages/taches/`, at 1440, 1024 and 390 px, light and dark: one bar (title, the modes as underlined tabs,
  Changes, Trash, New task) over the tools (space, search, Filters, which now opens the tag and priority filters at
  every width); neutral cards, P1 and P2 as danger and warning badges, Blocked no longer red; the board as one
  sideways scroller (`#board`) whose columns are `minmax(200px,1fr)` and snap, with no scrollbar per row of spaces and
  the space's name sticky; Today in flat sections with a round check and the agenda in a card; List's filters as a
  segmented control; Week's blocks and Month's cells on the tokens; the editor (`#card-dialog`), the move sheet and the
  Trash and Changes dialog restyled; on a phone one column at a time (mandatory snap), every target ≥ 44 px, and a
  « · » never starts a line (each meta part `nowrap`, a break allowed only after the dot). CSS only: no markup, id or
  script change. Tokens `--board-col-min`, `--w-agenda`, `--w-tray`, `--w-search`, `--w-progress`, `--tck`, `--rail`,
  `--h-row` with the mockup's values. The old interface's computed styles for the whole view and its dialogs are
  pinned (`tests/browser/tasks-old.json`). Tests: `tests/more/ui_tasks.php`, `tests/browser/tasks.mjs`.
- Left from D7:
  - The « ⋯ » menu of the mockup's bar (Overall order, Changes, Trash in it): the three stay as a tab and two buttons;
    moving them needs markup and script (`app.js` binds them by id) and is left to the page's script pass.
  - Filters as a popover (the mockup): done as a disclosure of the existing `#board-filters` (`.open`), which every
    test and handler already uses.
  - The column headers shown once above all spaces (mockup) with per-column hours: the headers stay in each row, built
    by `app.js`.
  - The mockup's phone board as one status at a time behind a segmented control: here the columns scroll and snap.
  - The editor as an inspector panel with the mockup's layout (properties list, activity): with the inspector (D4);
    D7 only restyles the existing dialog.
  - Week's day strip and Month's « +n more » as in the mockup: the existing markup is kept and only restyled.
  - The icons in Today's meta lines (clock, hourglass, lock) as in the mockup: the script writes text there.

- Done (D8, Files, under the flag): `#view-library` and the reader restyled after
  `maquettes/pages/fichiers/fichiers.html`, markup, ids and handlers unchanged. The toolbar is the socle's top bar
  (56 px, 52 px on a phone) with Lucide icons (`libNext()`, `libSvg()` in `app.js`); the tree a column of `--tree-w`
  with a rule, the preview pane one of `--inspector-w`; the list a card of 48 px rows with the socle's `.ft` type
  badges (`fileFt()`: pdf, doc, xls, md, img; three-letter labels), checkboxes and ⋯ always shown, Download moved into
  the ⋯ menu when there is one; tiles with a calm top and the badge; the selection bar on `--brand-soft` in the
  toolbar's place. The reader is an overlay in the middle of the window over `--overlay` (full screen on a phone), its
  body on `--sc-muted` at `--reading-w`; Milkdown as a page on `--card` with Geist and the heading steps, its popups
  on `--popover` (the vendored CSS untouched). On a phone: two-line rows of 56 px, 44 px targets, only the current
  folder in the bar. Tokens in the files section: `--tree-w`, `--inspector-w`, `--reading-w` (the socle's), `--w-viewer`,
  `--w-filter`, `--row-h`, `--row-h-mobile`, `--ft-size`, `--ft-size-sm`, `--tile-badge`, `--h-tile-thumb`,
  `--ft-foreground`, `--col-*`. Tests: `tests/more/ui_files.php`, `tests/browser/files.mjs` (+ `files-old.json`).
- Left from D8:
  - **The filter field in the list** (« Filtrer ce dossier… », `/` to focus) and the count line above the list: the
    toolbar's search stays where it was (it searches the whole library, with its scope and regex options).
  - **The reader's actions in its title row** (Ask, Download, Share, ⋮): the reader carries up to twelve actions and
    the inline rename/move form, so they stay on a second row; the socle's ⋮ menu for the rest is to design.
  - The mockup's inspector content (a page preview, the key/value list, « Lu par l'assistant », the extract) and its
    tablet drawer: the preview pane keeps its content, restyled only.
  - The tree's *Shared links* and *Recent changes* entries, the pinned folders' dots, and the folder icon of the
    current folder opened (`folder-open`).
  - The type column is folded into the badge (sort by type stays in **View**); « By » goes below 1280 px and with the
    preview pane; with the tree and the preview pane both open, the date goes below 1500 px and the size below
    1280 px (a resizable list, or the mockup's tablet drawer for the inspector, would keep them).
  - The breadcrumb is squeezed to its first letters at 1024 px while the toolbar's search is open.
  - Status in tiles: « reading… » is not shown on a tile (it is in the list); « unreadable » still is.
  - The page preview in tiles (`.lib-row .ico img`) for documents other than pictures and PDFs, and the mockup's page
    navigator (« Page 1 sur 2 ») in the reader.
  - Milkdown's own `--crepe-*` colours come from the old token names (the bridge of D1); naming them from the new
    tokens directly waits for the switch-over (custom properties are only defined in `:root.ui-next` blocks).
  - Search results (`#lib-results`) and the trash dialog keep their D2 look.
- Done (D11, Automations and Background work, under the flag): `#view-tasks` and `#view-jobs` restyled after
  `maquettes/pages/automatiser/automatisations.html` and `travaux.html`, ids and handlers unchanged; only labels are
  renamed (Routines → Automations, Missions → Background work). Each page has the socle's top bar (`.au-bar`, sticky):
  its name (its own subtab), the other page's subtab as a link at the end, and one action (Ask in the chat, or Archive
  finished). Automations gets two tabs, On a schedule (with the count) and Periodic checks: the periodic checks move
  from Usage (the same nodes `#hb-run`, `#hb-info`, `#heartbeats`, moved by `automationsNext()`). Short headers (one
  sentence; the h2 is in the bar); the three templates in a grid (one column at 1279 px and less) above « Your
  automations »; rows in one bordered list with a Lucide icon and a state with its icon (Planned or Paused, no fading);
  a job's state with its icon, its cost against its cap with a bar (red when reached), Continue in the row for a job
  stopped by its cap, Run again, Archive and Delete in its details; the search with its icon. One empty state per page
  (`auEmpty()`: icon, title, sentence, Ask in the chat; on Jobs it also names the teams). On a phone the tabs take a
  second row of the bar and every target is 44 px. Tokens in the automations section: `--au-w-cost`, `--au-w-search`,
  `--au-w-filter`, `--au-tile`, `--au-tile-hb`, `--au-h-status` (since 1.226.3 the common `--h-status`), `--au-intro` (the mockup's values). Tests:
  `tests/more/ui_automations.php`, `tests/browser/automations.mjs` (+ `automations-old.json`).
- Left from D11:
  - **The inspector** of both mockups (an automation's or a job's details in a side panel, with its history, its next
    runs and its steps): the details stay in the row (`<details>`), restyled only.
  - **Active / Archived as tabs** in the bar (the mockup's « Actifs 7 · Archivés 12 »): it stays the
    `#jobs-archived` select, which the flows and the saved filter use; the counts need the API.
  - **Jobs in the sidebar:** the shell (D3) has one Automations entry for both pages; the other page is reached from
    the bar's link. A second entry, or the « Plus » sheet of `plus.html` (Automatisations and Travaux side by side), is
    the shell's to decide.
  - **Periodic checks under Usage:** under the flag the whole block (heading, Check now, info, list) moves to
    Automations, so Usage no longer shows it; the step that restyles Usage should link to the new tab if wanted.
  - From the Automations mockup: the space filter above « Your automations », the list's column headers (Automation,
    When, State, Actions), « Next: » as its own line, Running as a state, a template's state (« Active · Edit » once
    set up, else its default and « Set up »), the checks' summary line (« Today · 7 checks · 1 message »), the tools
    looked at as chips and « Reconnect » on a failed check, the « turned off » card with « Choose a frequency ».
  - From the Background work mockup: the list's column headers, the note linking jobs to Pilotage's projects
    (« Voir dans Pilotage »), a job's progress (« 9 CV sur 23 ») and its model tier in words, costs in euros.
  - The heartbeat list's columns are per row (`auto`), so the time column is not aligned when the states differ in
    width.

- Done (D13, Apps, sign-in, the assistant's mark, under the flag): the Apps view after
  `maquettes/pages/fichiers/apps.html`. Its head is the socle's top bar (Apps, « Made from the chat », Add an app from a
  file, Ask the assistant for app ideas), the sentence under it; the apps as a grid of cards (a Lucide tile from the
  app's emoji, `appIconName()`; the name, what it does, **what it reads**: a host, a folder or a connector from the new
  `reads` field of `api/apps`, `Apps::reads()`, never a full address; its space and when it changed); an app waiting for
  approval has the « Waiting for approval » status (hand) and a dimmed tile; the examples as dashed cards with Try; the
  store's items with tiles; the empty state the socle's. An open app fills the whole main area under its own top bar
  (back, tile, name and space, Change in the chat, Share, Submit to the store, Delete with icons; icons only below
  1280 px); an app waiting for approval is the socle's approval card (status, what it will read with icons, the code
  folded, Approve as the primary). The sign-in screen: the sprite's « T. » logo, the card on `--card` over `--sc-muted`,
  Geist at `--fs-7`, fields at `--h-input` (44 px on a phone); `html.ui-next` is set by the first lines of `app.js`, so
  it already applies when the screen first shows, from `?ui=next` or the stored choice. The assistant's « T. » mark
  beside each answer, in the margin of the reading column, from 1024 px (D5's leftover). Fixed on the way, in both
  interfaces: Approve, Change in the chat, Share and Delete did nothing on an app waiting for approval (`openApp()`
  stopped on the missing frame before it set them); the store listed twice when the list loaded twice. Tokens in the
  section: `--app-tile`, `--app-card-min`, `--list-max` (the socle's), `--w-login`, `--logo-avatar`. The PWA already
  uses the socle's « T. » icons (D1): pinned by the test, manifest unchanged. Tests: `tests/more/ui_apps.php`,
  `tests/browser/apps.mjs` (+ `apps-old.json`).
- Left from D13:
  - ~~The admin page has its own look.~~ Done (1.253.0): it loads `app.css` and the icons (`docs/design/admin.md`).
  - The PWA icons with no socle source: `icon-maskable-192.png`, `apple-touch-icon.png` and `badge-96.png` (the socle
    has a maskable 512 only, and no touch icon or notification badge); the manifest's colours stay those of the old
    interface until the switch-over.
  - The mockup's « À propos » inspector of an open app (version, created in which chat, sharing, what it reads with
    links), with D4's inspector; and the « ⋯ » menu of the open app's bar (reload, share, store, delete): the browser
    flows click `#app-to-store` in the bar, so the four actions stay buttons.
  - Inside the app's frame, `appkit.js` keeps its own palette (teal cards, uppercase headings): giving apps the new
    tokens is a change to the kit, for every app.
  - The approval card's fields (« Ce qu'elle fait / ne fait pas ») and the conversation it was made in: the app record
    has no such fields yet.
  - On a phone the answer has no mark (the socle puts a 20 px logo in a head line above the answer); the rail's
    `#brand-mark` is still D3's drawn mark, not the sprite's logo.

- Done (D12, Mail and Contacts, under the flag): People (`#view-people`) restyled after
  `maquettes/pages/fichiers/contacts.html`, Mail (`#view-mail`, no mockup of its own) on the same list-and-detail
  pattern, markup and ids unchanged. Each head is the socle's top bar with a count (« 3 people », « 3 to handle ») and
  its main action (New contact, primary; Check now); the list a card of rows with initials (People: name and address,
  company, last exchange under column heads; Mail: one card per group, each email a row button with sender, time,
  subject, summary and its due/handled badges); the detail (`#person`, the new `#mail-detail`) a column of
  `--inspector-w` with the socle's inspector parts: the contact's card (Ask primary, Edit, Write an email, the
  details as key/value rows, What you know, recent emails, documents and conversations as row links; the form only
  under Edit or New contact), an email's subject, sender, summary and text, its group and its actions (Prepare a
  reply, Done/Reopen, Make it a task). From 1280 px the first contact or email opens by itself; on a phone the detail
  takes the whole screen with a back button, rows are 56 px and targets 44 px. Empty states are the socle's (no
  mailbox, sorting off, nothing waiting, no one yet, no match), with a link to the mailbox settings. `loadMail()` keeps
  its signature and request; the old rows' handlers moved to `mailWire()`, shared by both interfaces. Tokens in the
  section: `--contact-avatar`, `--contact-avatar-lg`, `--contact-row-h`, `--contact-row-h-mobile`,
  `--contact-col-last`, `--w-contact-search`, `--mail-avatar`; icon added: `reply`. Tests: `tests/more/ui_mail.php`,
  `tests/browser/mail.mjs` (+ `mail-old.json`).
- Left from D12:
  - **The « À traiter » inbox** (D6) is not built here: Mail keeps its groups; D6 can reuse `mailListNext()` /
    `mailShow()` or replace them, `loadMail()` and `mailWire()` stay as they are.
  - An email's full text and thread: the API gives a snippet and a summary only, so the detail shows those; « Prepare
    a reply » still goes to the chat.
  - The mockup's contact tabs or filters (all, companies, recent), sorting by column and a selection: the list keeps
    the search only.
  - « Last exchange » shows only when the API gives `last_ts`; the contact list's API sends no last subject, so the
    row has no second line about the last email.
  - The card's « meeting preparation » and follow-ups (audit 8.4, *Mail, calendar, contacts, channels*).
  - Avatars are initials on the calm surface; photos or a colour per person are not done.
  - The delete confirmation is still the old two-click button (« Confirm delete »), not the socle's dialog.

- Done (D9, the Assistant space, under the flag): Settings, Memory, Privacy and Usage after
  `maquettes/pages/assistant/` (reglages, memoire, confidentialite, utilisation), the routes, views, ids and loaders
  unchanged. One sub-navigation of two levels in the four (`asstNext()`, `asstNav()` in `app.js`): the four pages, the
  current one open on its sections with each section's word on its state; a column of `--asst-nav-w` from 1440 px, a
  bar (the pages, then the sections as chips) below. The moves of ux-architecture §5 rows 7-10 are made in the
  navigation only: Library and memory (« Search and documents ») and Learning under Memory, Security (« Sign-in and
  permissions ») under Privacy, the budget's limits under Usage, each opening its Settings section (the rail and the
  navigation stay on the page it belongs to). Privacy's and Usage's blocks are wrapped in sections (moved, not copied)
  that the navigation scrolls to, with a scroll spy. The page head is the socle's top bar with a breadcrumb; settings
  are rows (label and help left, control right at `--asst-ctl-w`, a container query), the Save bar floats on
  `--popover`. Settings › Essentials › Appearance gains **Interface** (New (preview) / Classic, through `?ui=old`: D1's
  leftover) and **Show technical details** (`html.show-tech`, kept per device: D5's leftover). Tokens `--asst-nav-w`,
  `--asst-form-w`, `--asst-ctl-w`, `--asst-find-w`. Tests: `tests/more/ui_assistant.php`, `tests/browser/assistant.mjs`
  (+ `assistant-old.json`).
- Left from D9:
  - **The pages' contents are not moved:** Library and memory, Learning, Security and the budget fields still live in
    Settings' view (the navigation opens them there). Moving them into Memory, Privacy and Usage means moving their
    cards and loaders between views (`loadSettings()` builds them) and the flows that reach them by `#settings/…`.
  - **Settings keeps three levels:** page › section › the cards as tabs (`sectionTabs()`, `.set-tabs`); the flows click
    those tabs. The mockup's two levels (all groups of a section one under the other) mean dropping the tabs.
  - **Privacy and Usage show every section at once**, the navigation scrolling to them; the mockup shows one section at
    a time. The flows read the masked data table and the incidents on the same page.
  - The navigation's search (« Chercher un réglage » across the four pages, with grouped results): `#set-search` and
    `#search-q` stay in the top bar, each on its own page.
  - On a phone, the mockup's list → detail (the sections as a list, then a section full screen with Back): here the
    sections are chips under the pages.
  - Usage's KPI tiles, the euro amounts and the chart of the mockup; the masked data's A-Z letters replaced by filters;
    Privacy's banner shown only when something needs a look: the blocks keep their content, restyled only by the
    shared rules.
  - **Periodic checks** stay in Usage: they belong to Automations (D11).
  - The page descriptions (`.page-head p`) are hidden under the flag (Settings' shows with the technical details) and
    Usage's link to Pilotage (`.pilot-xlink`) with them: Pilotage is in the sidebar.
  - Seen, not caused by D9: `id="sh-title"` is used twice in `app.html` (Settings' health band and the share dialog).

- Done (D6, « To handle », under the flag): a new page `#inbox` (`#view-inbox`, built by `inboxNext()` in `app.js`; no
  markup in `app.html`) that gathers what waits for the user in every space: the approvals waiting, the agents'
  questions (the board's sessions in « Needs you »: a permission asked, or a turn ended on a question), the mail sorted
  « to answer » or « to do », and the unread notifications. Tabs by kind with their counts (Everything, Approvals,
  Agent questions, Mail, Notifications; arrow keys, Home/End), one bordered list of rows (the kind's icon, the title
  as a link over the row that opens the source, a muted line, the status and time, the source's own actions), the
  socle's empty state, links to Notifications, Mail and Pilotage at the foot. Every action goes through the route its
  source page calls (`api/approvals/{id}/…`, `api/agents/s/{id}/allow|deny`, `api/mail/{uid}/done`,
  `api/notifications/read`; → Task and Prepare a reply reuse the Mail view's), nothing new on the server. Its entry
  `#nav-inbox` comes first in the sidebar with one badge (`#inbox-count`, the sum of the four; the notifications'
  badge folds into it) and is the phone bar's third tab (ux-architecture §3.5), Notifications moving into More on a
  phone. In the palette as « To handle ». Tokens: `--inbox-w`, `--ix-tile`. Tests: `tests/more/ui_inbox.php`,
  `tests/browser/inbox.mjs` (+ `inbox-old.json`); `tests/browser/shell.mjs` now expects To handle in the phone bar.
- Left from D6:
  - **The History tab** (ux-architecture §3.2: what was handled, with who decided): the server keeps no such list
    across kinds; the foot links to the full Notifications page instead.
  - **The space filter and the inspector pane** of §3.2 (a row opening in a side panel instead of its source).
  - **`#notifications` and `#mail` as aliases of this page** (§3.2): both pages stay as they are (D12 restyles Mail).
  - **Pilotage's « À vous » count linking here**: Pilotage (D10) is not touched by D6; the link is one line in the
    director's cockpit once D10 lands.
  - Failed agent jobs and objectives waiting for a decision are not listed (they have no answer to give from a row);
    the badge counts only what the page lists.
  - The mail count needs a connected mailbox: it is read at most every five minutes, and is 0 without mail sorting.
  - A grouped « Today / Earlier » split, and swipe actions on a phone.

- Done (D10, Pilotage, under the flag): `#view-pilotage` restyled after `maquettes/pages/automatiser/pilotage.html`,
  markup, ids, tabs, loaders and the roles API unchanged (`docs/design/pilotage.md`'s divergences stand). Under the flag
  `pilotNext()` (`app.js`) orders the tabs as the mockup (Agents, Worksites, Roles, Knowledge base, « Knowledge » on a
  phone; the work sites keep « Missions », audit 8.5's vocabulary, not the mockup's « Chantiers »), and gathers Autonomy, What I know, Notify me and Permissions in a settings
  menu (`#ab-set-btn`, `#ab-set-menu`: Escape and a click outside shut it, the focus goes back to the button); the
  agents' columns take Lucide icons. The title and the underlined tabs make one bar; the board is a list of
  `--pl-list-w` | the open session (the old full-screen overlay on a phone); a work site is a card with its workers as
  rows and P1–P3 as square badges; the role detail sits beside the specialization cards from 1280 px, the selected role
  on `--brand-soft`; the knowledge base is one card of three tiles. Tokens: `--pl-list-w`, `--pl-list-w-md`,
  `--pl-role-w`, `--pl-menu-w`, `--pl-prio`, `--pl-prog-w`, `--pl-row-h`. Tests: `tests/more/ui_pilotage.php`,
  `tests/browser/pilotage.mjs` (+ `pilotage-old.json`); the flows open the settings menu first under the flag.
- Left from D10:
  - **The « À traiter » badge** on the Pilotage tab and its link to the inbox: D6's.
  - The mockup's « Parler au pilote » (push-to-talk) in the bar.
  - Amounts in € (the app writes $ everywhere; a currency setting is to decide).
  - Status icon badges on the session cards, and the « À vous » question block above a session's journal (the
    question stays in the thread, the suggested answer in the dock).
  - The four metric tiles of the mockup's role detail (the metrics stay a line of text and the sparkline).
  - A work site's workers as a table with column headers, and the card's footer (Open, Pause, Stop): the actions stay
    in the card's head.
  - « Savoir » for the Knowledge base's short name: the « Knowledge » key is shared and already says « Connaissances ».
- Done (D14, accessibility and responsive pass, under the flag): every view of `VIEWS` (To handle included) audited at
  1440, 1280, 1024, 768 and 390 px in light and dark, the dialogs and menus (palette, New, account, space, card editor,
  move sheet, reader, Pilotage's settings, More) at 1440, 1024 and 390, reduced motion, and 200 % zoom (640 × 430), with
  checks written in Playwright (no axe-core). Fixed: a skip link (« Skip to content ») first in the shell; `main` named
  after the page and `aria-current="page"` on the navigation's current entry (`route()` wrapped, not rewritten); More lit
  on a phone when the page lives in it; the reader takes the
  focus, keeps Tab inside and gives it back to the file; the sign-in's field takes the focus (its autofocus fired while
  the page was hidden); the never-mask list named; field edges at 3:1 (`#set-search`, `#search-q`, `#jobs-search`,
  `#cd-dep-q`, the watch card's fields kept `--line` from an old id rule); Privacy's chips (3.84:1) and chosen letter
  (1.86:1 in dark) at 4.5:1; the palette's field ring; 44 px targets on a phone in Notifications, Memory, Privacy, Usage,
  Settings (its colour swatches too), the composer and the board's view switch; People's description no longer squeezed at 768 and 1024; nothing
  moves under reduced motion. One section of `app.css` (`--a11y-line-min`), `a11yNext()` in `app.js`. Tests:
  `tests/more/ui_a11y.php`, `tests/browser/a11y.mjs` (+ `a11y-old.json`), with one keyboard journey (sign in, chat,
  palette, Tasks, a task, Files, a file, To handle, Pilotage, Settings › Appearance, Classic and back).
- Left from D14:
  - ~~The pages' titles stay `h2`: `main` is named instead of adding an `h1` (a page's own heading level is the
    pages').~~ Done in C2: one `h1` per page, out of sight, named like `main`; the visible titles keep their `h2`.
  - ~~A click behind the reader's darkened page still reaches the page (the reader is an `aside`, not a modal dialog);
    only the keyboard is kept inside.~~ Done in C2: a click on the darkened page shuts the reader and goes no further.
  - ~~Classic has no setting to come back to the new interface: the address with `?ui=next` (the journey uses it).~~
    Done in D15a: Classic's Appearance has the same Interface field (the journey comes back with it, by keyboard).
  - ~~At 200 % zoom the chat with an approval docked leaves little room for the thread (nothing is lost; it
    scrolls).~~ Done in C2: the approvals take a fifth of a short window and scroll; the thread went from 24 to 117 px.
  - ~~A chart's axis labels may run past their narrow column into the empty space beside them (checked as
    allowed).~~ Done in C2: each date keeps to its own run of days (an ellipsis if need be); the audit no longer
    allows a spill into an empty neighbour.
  - The quick add's compact field (« + Add a task ») and the palette's field have no edge of their own by design: their
    line or box shows them.
  - ~~The palette lists Background work under its old name « Missions » (D4's list; the page and the sidebar say
    « Background work »).~~ Done in C2 (« missions » still finds it).
  - ~~Settings' section tabs are 40 px on a phone (the minimum, not the 44 px aim); the board's view switch and the
    composer were raised to 44 px.~~ Done in C2: 44 px.
  - Not run under FrankenPHP; the audit does not cover the old interface (unchanged, checked against `a11y-old.json`).
- Done (D15a, the switch, 1.87.0): the new interface is the default. A browser with no stored choice opens in it, the
  sign-in screen and the installed app included (they read the same flag; `admin.css` has no flag of its own: the admin
  page was never part of the redesign). `?ui=old` and Settings › Appearance › Interface › Classic bring the old one back,
  now stored as `old` (it used to be stored as nothing); `?ui=next` stores `next`. A browser used before 1.87.0 with
  nothing stored (Classic was then kept that way, like no choice at all) opens in the new interface and is told once,
  « The new interface is now the default. », with **Back to Classic**. Classic's Appearance gained the same Interface
  field. « New (preview) » became « New (default) »; the FAQ page *New interface preview* became *The interface*
  (*L'interface*). The browser suites run in the new interface by default (`TALIXIO_TEST_UI=old` for Classic); every
  `*-old.json` check asks for `?ui=old` itself.
- Done (D15b, the removal, 1.88.0): one interface. Classic, the Interface setting, `?ui=` and the `ui-next` class are
  gone: an address with `?ui=next` or `?ui=old` opens as usual (the part is taken out) and the choice a browser kept is
  cleared. `.ui-next X` became `X`, the `:root.ui-next` blocks merged into `:root` (one type scale, the socle's seven
  steps), the sections' headers read `section: …`. The old-only code (the old rows, cards, menus, the rail's inline
  pictures, the switch's notice) and a first batch of CSS nothing names any more went with it. The old interface's
  fixtures (`*-old.json`, `old-ui-styles.json`) and the checks on them were removed; `TALIXIO_TEST_UI` is gone. The FAQ
  page *The interface* (*L'interface*) no longer offers another interface; `docs/design/screens-1.69.0` was redrawn.
  - ~~D15b removes Classic, the flag and the `ui-next` class (one overlap version, tech-components §5).~~ Done.
- Done (C2, markup, icons and accessibility leftovers): `app.html` draws no picture (8 inline `<svg>` before) and
  `app.js` none of its own beyond the logo marks and the two Pilotage charts (31 before): the shell's, the chat's
  messages and pills, the board's badges, the account menu's, the spinners and the level shields are the sprite's
  (`icon()`; `panel-left-close`, `cloud`, `server`, `timer`, `calendar` added to `build-icons.mjs`), at the sizes and
  colours they had (a few size tokens in the section). The palette lists Background work under its name. From the D14
  audit: one `h1` per page, out of sight, named like `main`; a click on the reader's darkened page shuts it (a clear
  layer under the box), the focus back on the file; Settings' section tabs at 44 px on a phone; at 200 % zoom
  (640 × 430) the docked approvals take a fifth of the window and scroll; the Usage chart's dates keep to their own
  run of days, cut with an ellipsis and the whole date as tooltip. CSS: one section, `/* === section: cleanup (C2) ===
  */`, at the end of `app.css`. Tests: `tests/more/ui_cleanup.php`, `tests/browser/a11y.mjs` (`cleanupC2`, and the
  audit's spill check tightened), `tests/browser/palette.mjs`.
- Left from C2:
  - The pages' visible titles stay `h2` under the hidden `h1`: making the visible title the `h1` touches 13 rules of
    the sections that style titles through `h2` (and the chat's title sits in a button); to do when the page headers
    are reworked, with a style comparison.
  - The Usage chart's « Aujourd'hui » is cut to « Aujour… » at a phone's width (the whole word is the tooltip); the
    first date now starts at the chart's left edge and the fourth sits half a day left of its bar, to leave Today room.
  - The approvals stay docked above the composer at 200 % zoom (D5's leftover: in the thread, at the request); the
    buttons of a long request are reached by scrolling the approvals.
  - The converted pictures take Lucide's stroke (2 px) instead of the hand-drawn 1.8, and the account menu the
    sidebar's icons (brain for Memory, languages, the gear).
- Done (C1, the stylesheet, 1.88.2): one set of colour names. The older ones that fed shadcn's (`--bg`, `--surface`,
  `--sunk`, `--ink`, `--muted`, `--line`, `--accent`, `--accent-ink`, `--accent-soft`, `--warn`, `--danger`, `--sans`,
  `--serif`, `--mono`) and the two prefixed ones (`--sc-muted`, `--sc-accent`) were renamed in every rule (light, dark,
  each space's tint), in the inline styles `app.js` writes and in the tests: `--background`, `--card`, `--muted`,
  `--foreground`, `--muted-foreground`, `--border`, `--brand`, `--brand-foreground`, `--brand-soft`, `--warning`,
  `--destructive`, `--font-sans`, `--font-mono`, `--muted`, `--accent`. Two names nothing defined were fixed (`--fg` on a
  quote in the directory hint, now the plain quote colour; `--ok` on the green dots of Pilotage and the knowledge hub, now
  `--success`, which follows the theme). Dead CSS: 173 old base rules that the sections fully override and 6 rules
  that repeated the global `[hidden]` went (`app.css`: 4179 lines and 401,890 bytes before, 4022 and 393,520 after).
  Proved by a computed-style comparison of 865 states (17 views at 1440, 1024 and 390 px, light and dark; every element
  a `:hover` rule names, hovered; the menus, dialogs, palette, task editor with a field focused and its sections open,
  move sheet, trash, reader and its menu; a drag on the board; the sign-in screen; a space tint): no difference but the
  noise two runs of the same tree show. Tests: `tests/more/ui_next.php` (no older name left, `--muted`/`--accent` never a
  text colour, every token read is defined, no rule hides `X[hidden]` again).
- Left from C1:
  - ~~Rerun the computed-style comparison of 1.88.0 against C1 over all 865 states. The prune tested one rule at a
    time, so two rules that each gave the same style both looked dead (the Sign out item's red; fixed). The run after
    the fix was not finished at delivery.~~ Done after 1.88.2 was pushed: 1.88.1 against 1.88.2, all 865 states, no
    difference but noise (Milkdown's random ids, and the task history's time column, 3 px wider or narrower with the
    time it shows).
  - Base rules that no captured state matches (about 1,230, before the first section) stay: each names a class the
    markup or `app.js` still writes (errors, rows with data the comparison does not seed, phone-only and wide-screen
    media), so nothing proves them dead without the state they style. A prune of those needs fixtures per state.
  - Base rules that change nothing but carry a transition, an animation or a `:focus`/`:active` state (7) stay: the
    comparison runs with reduced motion and focuses only a few fields, so it cannot show their effect.
  - Section rules that change nothing in any captured state (about 80) stay: several sections' rules repeat each other,
    and removing one of a pair needs a per-pair review.
  - `admin.css`, `appkit.js` (the apps' kit), `src/Library/Preview.php`, the share page in `src/Web/Web.php` and `docs/features.html`
    are separate documents with their own `:root` and keep the older names: they are not read with `app.css`.
- Left from D15:
  - ~~The older colour names still feed the new ones (`--accent`, `--muted`, `--line`, `--ink`… beside the shadcn names
    `--sc-accent`, `--sc-muted`): renaming them to one set touches every rule of the base, left for its own step.~~
    Done in C1.
  - ~~Dead CSS: old base rules the sections fully override are still in `app.css` (only rules whose classes nothing
    names were removed); a prune needs a computed-style comparison per view.~~ Done in C1.
  - ~~A few inline pictures stay in the markup (the space button, the sidebar's fold button, sign-out, the privacy
    badge's shield, the task editor's close button): they still draw, to move to `icons.js` when touched.~~ Done in
    C2, with the ones `app.js` still drew.
  - `docs/design/screens-1.69.0` keeps its « before » names (other pages point to them), now with the current
    interface and the echo provider's answer in the chat pictures.
  - ~~The weight `.ui-next` gave was checked by a computed-style comparison of the views as they open and by the browser
    suite (focus, an open reader, typing); states neither opens (hover, drag and drop, the task editor's fields) were
    reviewed from a list of the rules that could now win, not measured. A comparison that also drives those states
    would close it.~~ Done in C1: 1.87.0 and 1.88.0 compared in 865 states, with
    hover on every element a `:hover` rule names, the task editor with a field focused, the move sheet, the reader, the
    menus and dialogs, a drag on the board, the sign-in screen and a space tint: no difference but the inline pictures
    D15b removed, a toast still on screen in one run and the width of a time in the task history.

### Code quality (`docs/CODE.md`)
- Done (1.234.1 to 1.234.4, 1.247.1): the review of 2026-12-23 (folders, repositories, `app.js` in files), its rules written, the
  coverage measured.
- Left: `Web.php`, `Tools.php`, `Fleet.php` and `AgentHub.php` are still over 1,200 lines, taken apart as they are changed; the
  least covered classes are `Cli`, `TeamTools` and `Updater`; the lines reached by the browser suite are not counted.

### Operations and security leftovers (`docs/audit/2026-11-12-plan.md`)
- Done (1.214.0): security review of the day's agent-team surfaces (library gate, visibility, infrastructure pilot,
  `/api/team/*`, the team overview): an ask-mode search gave file text without asking (fixed), the visibility tool was
  not an untrusted source (fixed). Left: who besides the person can write into `/Visibility/posts|articles`, which the
  visibility objective publishes from on its own (synced or imported files), not reviewed yet.
- 7.2: a real web server (FrankenPHP, D3). `php -S` still runs in the systemd unit and the Docker entrypoint.
- 7.5: reproducible images, with pinned versions and checksums, and optional build failures made visible.
- The agent board hook passes its token on `curl`'s command line (visible in the process list):
  `deploy/agent-hook.sh`.
- ~~Q25: the silent `catch` blocks in app.js and the PHP `@` lines were never reviewed.~~ Done in S3: 187 `@` in
  `src/*.php` and 138 silent catches in app.js reviewed one by one; 10 fixed (a broken `admin.json` opened the admin
  setup to anyone, a failed sign-out showed the sign-in screen, a Europe lock swap refused in silence, an unreadable
  settings file overwritten, the trust file shared with the tools, token files left at disconnect), the others kept.
- ~~4.5: the retention durations were chosen without you~~ Done in D (owner's decision, 2026-12-07): one setting per
  family in Settings → Budget (advanced), same defaults, 0 = keep everything; `Store::prune` reads them.
- 4.5 (kept): the Recall PHP fallback is capped at 20,000 vectors.
- `php tests/run.php` redirected straight to a file loses its first lines (cause not found; piping works).
- Left from D (owner's decisions, 2026-12-07):
  - an install whose saved settings (the person's Settings, or the fleet's admin state) already hold
    `observe` keeps it: the new default only applies where nothing was saved (no migration, as asked);
  - the Europe card lists the addresses of the main settings, the voice and embedding accounts, the forecast and decision
    services; a tier routed to another AI account's address is only seen once refused (Privacy page list);
  - an address listed there counts in the card's "outside" number even when it is in fact in Europe, until allowed;
  - no browser test for the new retention fields or the card's new lines (source and routes checked in PHP).
- Internal: a bug hunt on the app.js lines no test runs (`MISSED=<file>`).
- Done 1.67.4: the assessor's batch A (notifications without confidential text, agent board answers voided, `env`/
  `xargs`/`sed`/`git -c` permission bypasses, account keys, sessions after 2FA changes, `/app.html` headers,
  10-character Confidential share passwords, batch masking, Claude Code approval and sovereignty, Secret space mail,
  settings files kept when broken).
- Done 1.68.0: the assessor's batch B (a type per notification and channels per type in Settings, no "yes N" in the
  approval notice, one request per identical action, an approved command not asked again, read-only browser tools).
- ~~Left from 1.68.0: only `shell_run` was checked for a second approval after the Confidential gate (`script_run` was
  not looked at).~~ Done in S1: an approved `script_run` (its script changed since approved: the request carries its
  code) or `script_save` runs without a second request, and an approval holds the whole command or code it is for
  (`shell_run`'s was cut at 3,000 characters, `script_save`'s and `script_run`'s held only the name or command).
- Left from S1:
  - `shell_run "python3 /tools/<name>.py"` runs a saved script without its code being shown (the command is approved,
    not the script); in "ask" mode the command still asks.
  - The sandbox tools (`registerShell`, `shellRun`, `scriptSave`, `scriptRun`) were changed but not moved out of
    `src/Agent/Tools.php` (three agents worked in it at once); the next change to them should move them.
  - An approved action that asks inline (a browser form, a changed script) from inside another approved action would
    hold the web request; only `script_run` now answers no instead.
  - Deletions on real paths: the owner's machine must run the install command again (an older hook sends no paths, so
    every deletion an objective asks for is refused or sent to you, `git clean` included); a quoted path with spaces is refused (the hook
    splits words on spaces); `rm <link>` (the link itself) is refused when the link points out; edits (`Edit`/`Write`)
    and the learned « file changes (in project) » keys still read paths as written; the auto settings' *ask* rules are
    Claude Code's own and judge no path, so there was nothing to resolve there.
- Done 1.68.1: the assessor's batch C (CLAUDE.md invariants, the relay's tombstone routes, import and status-file
  cleanup removed, `learnAnswer` removed, no `.pyc` in git, `FakeClaudeCli` in `tests/fakes`, node skips counted).
- Done 1.68.2: the assessor's batch D (« Work without asking » only for the board's sessions, with a way to remove the
  older machine-wide mode, and more asks; objectives refuse pushes that delete and deletions outside the project, and
  their replies follow the board's limits and daily cap; a board session is told no after 100 s; one resume per turn;
  a permission answered in the session sets the card back to working).
- Left from 1.68.2:
  - ~~a deletion is judged on its paths as written: a link inside the project that points out of it is not followed;~~
    Done in S1: `agent-hook.sh` sends each word of a Bash request with the path it reaches on the machine (links and
    `..` followed); an objective allows a deletion only when every path, so resolved, is inside the project as it
    really is; a path not resolved is refused (see Left from S1).
  - deletions with `find`, `dd` or `mkfs`, or after a `cd`, are refused rather than judged;
  - machines installed before 1.68.2 need a new install command for the auto-settings file, the 100 s answer and the
    `PostToolUse` hook.
- Done 1.68.3: the assessor's batch E (journal lines for mail servers, Signal, Claude Code starts, the sandbox with
  internet, local MCP servers and the browser's sites; `Http::raw` for every curl call but the Docker socket;
  `X-Forwarded-For` read from the right; sessions only with a cookie, strict mode; case-sensitive folder prefixes).
- Left from 1.68.3:
  - ~~the transfer download (command line) is checked but not journaled;~~ Done in S2: `Transfer::journal` writes a
    `transfer:<host>` line into the journal of what stays here (the copy, or what was there when it fails);
  - Signal polling is journaled once every 10 minutes, not each poll;
  - ~~the browser journals hosts per action, not per real navigation (a click that does not navigate counts as one).~~
    Done in S2: a page load starts on a main-frame document request (not a redirect of it), seen in `Browser::event`.
- Done 1.69.0: the assessor's batch F, Q8 (type, spacing and radius tokens; one button at two fixed heights,
  `.btn-primary`/`.btn-quiet`; the flat EU badge; new screenshots) and Q6 (the browser tests wait on conditions: 283 s
  to about 165 s).
- Left from 1.69.0:
  - margins are not on the spacing scale yet; paddings above 24 px and display titles stay as they were;
  - the selects in the privacy page's masked-data toolbar are unstyled.
- Done 1.69.1: the assessor's follow-up (the Europe lock chip on one line, the model table fits its card, the routing
  values aligned, the board's five columns fit at 1440 px with its buttons on the title row, the month calendar's today
  cell; screenshots with the worker running).
- Left from 1.69.1:
  - other bare state classes (`.on`, `.off`, `.sel`) may still match rules meant for other components; only `.today`
    was checked.
- Done 1.69.2: the stack's `.env` and the agent's state files (`fleet.json`, …) stay out of the image and out of git.
- Left from 1.69.2:
  - images built by `install-stack.sh` before 1.69.2 hold `deploy/docker/.env`: a new agent token and removing those
    images is the owner's call;
  - ~~a build from a developer's checkout also copies `.claude/` (agents' worktrees); not excluded, as no server has it.~~
    Done in S3: `.dockerignore` leaves out `.claude/` (anywhere), `.ev-*`, `.logs*` and every `.env*`; checked in
    `tests/more/dockerignore.php`.
- Done 1.69.3: the admin container's healthcheck answers through allowed addresses (loopback only, `/health`, no data),
  and an update or the agent's start moves an existing admin container's healthcheck to it.
- Left from 1.69.3:
  - the *Services* list's own probe of the admin page still asks for `/icon.svg` and counts a 403 as answering; it
    says the page answers, not that it serves.
- Done 1.69.4: the admin page warns about an allowed address that is a proxy's own (changed by 1.68.3), and
  `admin.php clear-allow-ips` empties the list from the server.
- Done 1.69.5: the warning flags only an entry that holds a proxy the request came through.
- Left from 1.69.4:
  - ~~the admin page has no browser test, so the warning is checked through its API only.~~ Done (1.253.0): `tests/browser/admin1253.mjs`.
- Done 1.70.0: the sandbox's relaxed container options are set per assistant (W3); new assistants start without them.
- Left from 1.70.0:
  - checked on real Docker without AppArmor only; on an AppArmor host (Ubuntu), check that *off* gets `docker-default`
    and that the shell gives the message;
  - ~~with the sandbox off, Chromium runs without its own sandbox (its fallback), held by the container's defaults; a
    per-assistant browser switch was not asked for;~~ Looked at in S3: not possible with the container's defaults (see
    Left from S3), so the fallback stays;
  - `tests/run.php`'s « a muted folder is left out of the digest » failed once, not reproduced: its detail now says
    what was counted.
- Left from S3:
  - Chromium keeps no sandbox of its own when the assistant's sandbox is off. Tried with Docker's defaults reproduced
    (uid 65534, no-new-privileges, no capabilities, the default seccomp profile's namespace rules; `bwrap` gives the
    same « No permissions to create new namespace » as the 1.70.0 Docker run): Chromium stops with « No usable
    sandbox! » with every sandbox flag but `--no-sandbox` (`--disable-setuid-sandbox`, `--disable-namespace-sandbox`,
    both, `--no-zygote-sandbox`); with user namespaces allowed it starts with its own seccomp layer. Keeping it would
    need user namespaces (the sandbox's seccomp profile, i.e. the sandbox on) or a setuid helper (against
    no-new-privileges): the owner's call, no new setting made. Not run on a real Docker daemon here (the check that
    would start one got no verdict), and not on an AppArmor host;
  - Q25 fixes without a test: the transfer key and the Claude sign-in token left on disk are now logged (WARN), not
    tested (root removes any file; the transfer and sign-in flows were not staged);
  - the admin page's other `conf()` reads during a request (after the first) give a 500 rather than the 503 page if
    `admin.json` breaks mid-request; `admin.php clear-allow-ips` on a broken file stops with PHP's own error.
- Done 1.71.0: the Europe lock as an allowlist (P7), `TALIXIO_EU_LOCK_MODE` observe (default) or enforce, the Privacy
  page's list with *Allow this host*.
- Left from 1.71.0:
  - ~~switching the default to enforce, once owners have looked at their list;~~ Done in D (owner's decision, 2026-12-07):
    enforce is the default (Config, Settings, Fleet, the admin page); observe stays; the Europe card in Settings lists the
    person's own configured addresses the lock does not know, with the Privacy page to allow them;
  - the Privacy list has no browser test (checked by hand); no way to remove an allowed host from the page (Settings
    holds the list);
  - ~~connectors and web pages are not checked by the lock (as asked); a remote connector's address could be next.~~
    Done in S2: a remote connector's host (`mcp:<name>`, purpose connector) goes through the allowlist in
    `Privacy::outbound`; web pages (fetch_url, the browser) and connectors learned from a site stay outside, as asked.
- Done 1.71.1: the note for installs that had turned the old AppArmor setting off (their sandbox is off since 1.70.0).
- Done 1.72.0: the admin's Europe lock can no longer be undone by the person (general `TALIXIO_ADMIN_LOCKED`, the lock's
  mode and hosts on the admin page, `eu_only` without a provider, the routes refused).
- Left from 1.72.0:
  - no browser test for the locked fields (routes and source checked).
- Done 1.72.1: a local connector's writable folders are resolved and kept to its own folders; a `cwd` that is absolute
  or goes up is refused at save time.
- Left from 1.72.1: no test with a real bubblewrap here (the stand-in records the command line); a `cwd` saved earlier
  as an absolute path on a self-hosted server without the sandbox is accepted until the file is saved again.
- Done 1.72.2: documents uploaded by the person count as their own for the guard (A4); the library records where a
  document's content came from (`files.origin`).
- Left from 1.72.2: ~~a file attached to a chat message still counts as outside content when attached (kept as is; to
  decide)~~ Decided by the owner (2026-12-07, D): it stays outside content (said in the FAQ, *Confidentiality levels*);
  documents from before 1.72.2 count as outside content until uploaded again.
- Done 1.72.3: one agent token per machine, issued at install, revocable one by one on the board; the scripts hand it to
  curl from a 600 file (-H @file), never on a command line; no install command over plain http except loopback; the
  old shared token works until the owner revokes it (G6).
- Left from 1.72.3: the shared token is not revoked automatically once no machine uses it (the owner decides); a token
  is not rotated on its own (revoke and reinstall); old machine tokens are kept (revoked) in the table.
- Done 1.72.4: FrankenPHP step 1a: saved settings in the request's memory (Env), no putenv() or umask() in src/.
- Left from 1.72.4: FrankenPHP step 1 goes on in 1.72.5 to 1.72.7 (Caddyfile and image, test harness, systemd and
  install.sh); the default stays php -S until the owner switches.
- Done 1.72.5: FrankenPHP step 1b: the image carries both servers, TALIXIO_WEB_SERVER=php|frankenphp (default php),
  deploy/frankenphp/Caddyfile, the router's static-file branch.
- Left from 1.72.5: FrankenPHP neither run nor built here (docker run refused by the session's safety check); a switch
  per assistant on the admin page (the fleet agent writes each container's environment); the router's headers outside
  php -S, checked over HTTP in 1.72.6.
- Done 1.72.6: FrankenPHP step 1c: TALIXIO_TEST_SERVER=php|frankenphp in both harnesses, tests/more/servers.php (routes and
  headers, sessions across a restart, stream timing, forwarded headers, egress, logs, size limits); oversized posts and
  JSON bodies get 413 instead of running out of memory.
- Left from 1.72.6: both suites run against FrankenPHP (not run here); the SLOW checks again on both servers; the admin
  page (AdminWeb.php) and WebDAV (Dav.php) still read a whole body into memory; Caddy's request_body caps a WebDAV PUT
  at 510 MB where php -S does not; a switch per assistant on the admin page.
- Done 1.72.7: FrankenPHP step 1d: the systemd unit starts deploy/talixio-web.sh; install.sh --web-server php|frankenphp,
  checked before any restart (deploy/web-server-check.sh, deploy/frankenphp/check.php); FrankenPHP is never downloaded.
- Left from 1.72.7: install.sh and the unit run in a clean Debian VM with each choice; the stack smoke test; how a single
  server gets the FrankenPHP binary (the image route does not apply without Docker: the owner decides).
- Done 1.72.8: GitHub Actions runs both suites against both servers (.github/workflows/tests.yml); the delegated Claude
  Code session and `talixio signal` get the keys saved in the app; FrankenPHP adopted (decision recorded, step 2 waits).
- Left from 1.72.8: the CI's first results on FrankenPHP; caching the dependencies image build in CI; the frankenphp
  job made required (owner); step 2 once its conditions are met.
- Done 1.72.9: the per-assistant web server switch (admin page, Actions → Web server…; fleet.json `web_server`, read by
  Fleet::spec; php by default, the same container as before).
- Left from 1.72.9: an assistant of the owner's run on FrankenPHP for one version (the condition for step 2).
- Done 1.72.10: the image build skips usr-merge "diversion" lines when it looks up FrankenPHP's library packages (the
  first CI run stopped there).
- Done 1.72.11: the FAQ asks to compare the FrankenPHP checksums with GitHub's release page too (they come from one download).
- Done 1.72.12: the PHP suite runs in CI with the sandbox's protections and as a single-server install; the digest test
  no longer depends on timing.
- Left from 1.72.12: why the rag check fails with sqlite-vec (CI shows the detail); on a fleet host with Ubuntu 24.04+,
  `install-stack.sh` does not allow bubblewrap's user namespaces the way `install.sh` does: check whether a sandbox-on
  assistant's sandbox starts there.
- Done 1.72.13: local connectors and their installs run in the sandbox on usr-merged systems (Debian trixie); the rag
  check's tie; the CI test image (git, jq); FrankenPHP speaks HTTP/1.1 only.
- Left from 1.72.13 and 1.72.15: why the pii flow's rendered view once showed nothing in 6 s on FrankenPHP (it passed
  in the 1.72.14 and 1.72.15 runs; the detail shows if it comes back); the per-server log check allows 3 lines and FrankenPHP still logs 3 at start and stop ("admin endpoint
  disabled", "$HOME is empty" in the test, "exiting"): decide whether the admin page should filter them.
- Done 1.72.14: the sandbox judges command-line files by their real path alone; the rag check names the right chunk;
  the browser flow's route race (Playwright's unroute does not wait for a handler in flight).
- Done 1.72.16 to 1.72.18: the FrankenPHP 200 in place of a 413 (PHP's warnings printed before the status: the
  Caddyfile turns display_errors off from the start of each request); the agent hook fails on a 200 that names no file.
- Done 1.72.22: every request body read whole is read up to a limit (src/Web/Body.php, Web::jsonBody's approach): the admin
  page 1 MB, WebDAV PROPPATCH 1 MB, a recording piece 16 MB, an agent event 16 MB, a job report 1 MB, 413 above; a
  check report is read up to 1 MB and kept as before (its first 40,000 characters).
- Left from 1.72.22: Caddy's request_body still caps a WebDAV PUT at 510 MB where php -S does not; the agent hook and
  listener say nothing when an event or a report gets 413 (they go on, as on any refusal).
- Done 1.72.23: install-stack.sh installs install.sh's bubblewrap AppArmor profile on a host that restricts user namespaces
  (the setting is never changed; Debian untouched); the admin page tries bubblewrap once per start of a sandboxed container
  and says on its row when the sandbox cannot start.
- Left from 1.72.23: whether the host profile attaches to bubblewrap run inside a container started with apparmor=unconfined
  is not tried on a real Ubuntu 24.04 host (the row's warning says if it does not); the admin warning does not yet suggest
  the fix itself beyond running install-stack.sh.
- Left from 1.72.24: the pii flow's intermittent "Loading…" is still open. Its timeout now lists the requests in PHP
  (src/Web/InFlight.php). If a run shows the server with no free thread, the owner decides: more threads (memory) or
  FrankenPHP's max_wait_time.
- Done 1.72.25: CI starts the image as the fleet does (tests/fleet-smoke.sh); FrankenPHP copied without its file
  capability; the admin page's sandbox warning carries bubblewrap's message and names install-stack.sh only where the
  host restricts user namespaces.
- Left from 1.72.25: why bubblewrap failed on the Debian 13 server (waiting for CI and the server's probe output).
- Done 1.72.26: the admin page's sandbox check is the real sandbox's command line (`talixio sandbox-check`): the Debian 13
  warning was the check's missing /lib64 link, not the sandbox. Only bubblewrap's own refusal counts as "cannot start".
- Left from 1.72.26: tests/fleet-smoke.sh still writes the fleet's container options by hand (a test compares them with
  `Fleet::spec`); creating the smoke containers from `Fleet::spec`'s own JSON would remove that copy.
- Left from S2:
  - the Europe lock checks a remote connector at its own host only: its OAuth sign-in at another host (an authorization
    server) is not checked, and a connector whose address is a host Talixio already names (Google, Microsoft…) is
    judged as that service;
  - a connector learned from a website (`SiteApis`) is left outside the lock with the web pages: whether it should be
    checked is the owner's call;
  - the transfer download is still not checked by the lock on the command line (no app, so no `Http::$hook`); it sends
    only the code. Its line is kept for any host, this machine's network included;
  - the browser test runs on `*.localhost` (Chromium's own loopback names); navigations in a frame inside the page are
    part of the page's load, and a page restored from the back-forward cache (no request) adds no line.
- Tools.php is split as we go: a tool group moves to its own class when it is changed for another reason; no dedicated
  split.

## Open decisions (yours)
- D9, page names (blocks U17 and U30-U36).
- D6, the Pilotage target.
- Signed commits for auto-update (it installs the branch as root).
- Should project dossiers feed the library, or stay in Pilotage?
- Agent factory §12:
  - metric promotion (automatic or one click);
  - map clustering;
  - the library section's name;
  - where teams live;
  - status cadence;
  - the voice default.
- Hub (§10):
  - may the curator approve low-risk assets alone?
  - an explicit "new version of…" link, or the automatic supersede?
- The monitoring routine waiting for a connector (audit 9.1). Done (1.125.0): the connector, read only (`infra_state`,
  talixio-monit). Left: the routine itself (a daily « état du parc » with only the problems); actions on machines
  (D-7/D-8, dry run then approval); `infra_state` / `infra_cve` in the voice scenes. Done (1.126.0): CVE numbers
  (`infra_cve`, matched by the collector) and the collector's signed alerts (`/api/infra/alert`). Done (1.163.0): actions
  on machines (`infra_plan` simulated, `infra_execute` always approved, talixio-cli D-8). Left: a card that shows the
  plan as a table (machines × packages) instead of text; long upgrades run in talixio-cli's request (no job queue yet).
  Done (1.190.0): several fleets (D-11), each its own collector, talixio-cli, tokens and alert secret. Left: a client's
  fleet with its own approvers; the fleets in a form instead of JSON; a daily « état du parc » per fleet.
  Done (1.215.0): « quelles CVE critiques ? » and « mets à jour le groupe … » said aloud (D-12), the update simulated
  then approved by « oui ». Left: « redémarre … » aloud; reading the plan out loud beyond its count.
  Done (1.306.0): « ajoute web1 à la sauvegarde » (`BackupProtect`, talixio-cli `backup-protect`): simulated aloud, one « oui », then the end of
  the first copy told. Left: PostgreSQL, and in Docker anything but MariaDB and MySQL (said, not copied whole); a new machine declared by voice; the same
  sentence shape for « restaure … », which must never be only a « oui ».
  Done (1.307.0): « pourquoi la sauvegarde de web1 a échoué ? » and the notice without asking (`BackupFaults`, `BackupWatch`, talixio-monit 1.20).
  Left: mending it from here (mount the disk, run the copy again), which talixio-cli has no action for yet; a machine called by its
  inventory name when it reports under another; UrBackup's copies.
- Signing in (`docs/design/connexion.md`): decided 2026-12-12, one sign-in for all spaces, all three steps, in the order
  C (done in 1.100.0), A (done in 1.102.0), B. Still open: path mode or subdomains on Frédéric's server; which phone
  browser.
- Collabora's WOPI address when `TALIXIO_PUBLIC_URL` is empty: today it is taken from the request's Host header (the
  stack's `aliasgroup1` limits it to the domain). Refuse to open a document until the public address is set, except in
  the fleet where the domain is known? That would change single-server and local setups (review of PR 72).

## To check on a real setup
What the tests could not prove (the CHANGELOG's *Not tried* lines):
- **Watch: the two suites run in parallel** (seen once, during 1.72.2): the browser suite failed 26 flows ("idle:
  still waiting for api/approvals", one shard ran 1/7945 lines of app.js), then passed alone and in every parallel
  run since. Cause not found; note it if it comes back.
- **Phones and browsers other than Chromium:** Safari and Firefox for the 1.62.0 layout and 1.66.0 selection.
- **The emails' layout in real mail apps (1.245.1):** checked in Chromium at phone and computer widths, also without the
  styles some apps remove; not in AquaMail, Outlook nor Gmail themselves.
- **Pseudonymisation at scale:** the pass on thousands of messages (1.67.0); Telegram, e-mail and Signal end to
  end.
- **Real Claude Code sessions on your VM:**
  - the listener, the hooks and auto mode (1.48.0-1.59.1);
  - `claude -p --settings ~/.talixio/auto-settings.json` and the hook's deny after 100 s (1.68.2);
  - `claude -p --resume`;
  - a skill run through `claude -p` (1.58.0);
  - usage-limit messages.
- **Real models:**
  - mistral4-119b and gpt-oss-120b on AKI.IO, and a real outage there (1.47.1, 1.63.x, 1.64.0);
  - the board's deduced rules and level descriptions (1.46.0, 1.52.0).
- **Behind nginx or Apache:** the body size limit for large uploads (1.47.0).
- **Collabora before `--with-collabora` is offered in production** (review of PR 72, nothing tried yet):
  - pin `collabora/code` to a version and its digest, as FrankenPHP is, and say how to check it in the FAQ;
  - `cap_drop: [ALL]` plus only the capabilities CODE's documentation names for its jails (to read there, not
    guessed), then try a document on a real stack;
  - run it with the `cool-seccomp-profile.json` its image ships (namespaces allowed with no capability), so that
    `no-new-privileges` can come back: 1.102.2 removed it, as the coolforkit-caps helper cannot start under it
    (seen on a real stack: "Waiting for a new child", no answer, not even the discovery);
  - whether it needs the `ollama` network, where it can reach Ollama without authentication;
  - GetFile reads the whole file into memory (up to 200 MB, with `memory_limit` at 512 MB): send it in chunks;
  - WOPI proofs (`X-WOPI-Proof`) are not checked (the tokens carry 256 bits); the image test leaves Collabora out.

## Library

- Planned (2026-12-22): **the Markdown editor redone**, 96 points in 7 deliveries: (0) its two faults; (1) Milkdown
  without Crepe, underline, highlight and call-outs, only the changed blocks rewritten; (2) one page to read and write;
  (3) automatic saving, one version per session; (4) pictures, sharing, exports; (5) the assistant's changes in the text;
  (6) the same editor for tasks and memory, the old one (`makeRte`) removed. Left out: fonts and colours per word,
  columns, page breaks (Collabora does them); comments in the margin and live co-writing are for later.
- Done (1.226.4): delivery 0: the header of properties kept as it was, pictures from other sites loaded on demand.
- Done (1.227.0): delivery 1: the engine (`web/public/mdedit.js` over Milkdown 7.26.1 without Crepe), its bar, bubble,
  « / » menu, table bar and link bar; `Markdown::document` shows underline, highlight and call-outs.
- Done (1.228.0): delivery 2: one page to read and write (no View and Edit tabs), reading view, find and replace, the
  outline beside the page, the tools under the page on a phone. Left: a search that ignores accents; the iPhone, whose
  keyboard covers the bottom of the page (`interactive-widget` is Chrome's only).
- Done (1.229.0): delivery 3: a Markdown page saves itself (`mdAutosave` in app.js, `Library::saveNote` with `$draft`,
  `files.stale`), one version per session, the other window's text comes in by itself. Left: the same for `.txt` and tables.
- Done (1.230.0): delivery 4: pictures (`Files::picture`, `Preview::pictures`, `mdPictures` in app.js), exports to Word and
  PDF (`Documents::export`), footnotes in `Markdown::document`, the same writing in the chat's `md()`. LibreOffice was
  tried: it fetches no outside picture itself, but a Word file kept the link to it, now taken out. Left: the size of a
  picture (Markdown has none), a caption under it, an export with the space's own letterhead.
- Done (1.232.0): delivery 5: the assistant in the text (`changes()` and `review` in mdedit.js, `DocEdit` with `$passage`).
  Left: ready-made requests of one's own; the answer shown as it is written.
- Done (1.233.0): delivery 6: one editor (`mdField` in app.js) for the task card and the memory files, `makeRte` removed;
  three appearances (`MD_LOOKS`, `Documents::LOOKS`). Left: the appearance chosen per file; the same editor for a
  space's instructions and a skill.
- Planned (2026-12-12): **a real file explorer**, 111 points in 4 steps: (1) explorer and full screen for the current
  editors (tabs, preview pane, context menu, Ctrl P, New dialog, assistant beside the file, favourites); (2) PDF.js
  with annotations, comments and page operations; (3) Word, Excel and PowerPoint through an optional Collabora Online
  (WOPI); (4) later, the assistant editing the open file and co-editing. Plan, tasks and follow-up:
  `docs/design/explorateur.md`, mockup `explorateur-maquette.html`, burndown `explorateur-burndown.html`.
- Done (1.108.0): step B of the sign-in proposal: passkeys (WebAuthn, the person's check required): offered once after
  a password sign-in, then first on the sign-in page; Settings → Security → Passkeys lists and deletes them; a password
  change deletes them all. Left for later: autofill sign-in (conditional mediation: the passkey offered in the password
  field); a passkey for each linked assistant at once (today one each, the path mode shares the RP ID); a name of your
  own for a passkey; attestation (which maker's device) is not checked. Not tried on a real phone.
- Done (1.107.0): a new version written by the assistant shows by itself in the open file (text editor and Collabora),
  unless something typed is unsaved (then a notice with Reload); the page now listens to Collabora (`PostMessageOrigin`,
  `Doc_ModifiedStatus`). Left for later: the assistant typing live inside the Collabora document (its UNO commands)
  instead of a new version; `Doc_ModifiedStatus` to check on a real Collabora; the reload comes at the next presence
  beat (up to 20 s), not pushed by the server.
- Done (1.106.1): an approved command of the assistant beside a file writes the changed file back as a new version
  (`shell_run` `version_of`). Left for later: the assistant's changes shown live in the Collabora editor (see 1.105.0).
- Done (1.106.0): full screen gives the screen to every type of file, on a computer and a phone: one thin bar (name,
  assistant, way out, close); on a phone no tabs or status bar. Left for later: the actions (Download, Share, More…) from
  inside full screen (today: leave it first), and a bar that hides itself while scrolling on a phone.
- Done (1.105.0): approvals decided in the assistant panel beside a file; the assistant writes a new version of the file
  being edited (`shell_save` `file_id`). Left for later: telling Collabora to reload in place (today the reader reopens the
  file, and what was typed but not yet saved in the editor can be lost), and « Always allow » in the panel as in the chat.
- Done (1.104.0): PDF comments edited in their thread, annotations deleted from the Comments panel. Left for later:
  showing who edited a comment once several people annotate the same PDF (today every comment is « you »).
- Done (1.103.0): full screen on the Collabora editor gives it the whole screen, a thin bar with the way out.
- Done (1.102.5): behind another proxy, Collabora reaches the assistants on Caddy in plain HTTP
  (`TALIXIO_COLLABORA_WOPI_URL`). Left for later: subdomain mode, behind a proxy or not (`<name>.<domain>` has no
  name on Caddy's network: Fleet could add each name as an alias of Caddy when it connects it).
- Done (1.102.4): Collabora reaches the assistants (WOPI) on Caddy by the domain name, not through the host.
- Done (1.102.3): the editor's address is given back on the public address when Collabora lists it in https.
- Done (1.102.2): Collabora starts in the Docker stack (its jail helper was stopped by `no-new-privileges`).
- Done (1.102.1): a Collabora that does not answer no longer slows every opening (4 s wait, failure kept 5 minutes),
  and the reader says why the Edit tab is missing. Left for later: the same notice in Settings → Documents and in the
  checks (Doctor); reading the discovery in the background rather than during an opening.
- Done (1.102.0): step A of the sign-in proposal: a phone paired by QR code (one-time code, 2 minutes, no password nor
  authenticator code on the phone), and the list of devices (name, how it came in, last activity), each signed out on
  its own, or all the others at once. Left for later: (B) passkeys; a paired phone opens only this assistant (the
  linked ones through « come in through »); a notice when a new device signs in; renaming a device; the place it signed
  in from (only its address is kept, not shown). Not tried on a real phone.
- Done (1.101.0): the logo is the bubble (icon study, piste A), the same drawing for the app's icons, the favicon, the
  badge, the sign-in, the answers and the menu's mark. Set aside: a second study on the colour (this teal is common).
- Done (1.100.0): one sign-in for all linked assistants (the password on one opens the others in the background); the
  sign-in page offers to come in through a linked assistant already signed in; the server's root lists the assistants
  this device opened. Left for later: (A) pairing a phone by QR code with a list of devices, each revocable; (B) passkeys;
  signing out of all of them at once; the portal in subdomain mode (another origin: it would need the server to know the
  device, not the browser). Not tried on a real phone.
- Done (1.99.2): the session cookie is Lax, so the app installed on a phone keeps the sign-in when opened from the
  home screen; cross-site and neighbouring-subdomain API requests are refused by `Sec-Fetch-Site`; the sign-in says when
  a window does not keep it. Not tried on a real phone. Proposed next (`docs/design/connexion.md`, decision pending):
  (A) pairing a phone by QR code with a list of devices, each revocable; (B) passkeys; (C) a portal at the domain's
  root for several assistants (one installed app in path mode, `Links` tickets between them).
- Done (1.99.1): review of the explorer (functional, interface, code): Collabora read-only tokens and erased files,
  erasing a file cleans favourites, recents and presence, note saves checked under a lock, PDF annotations saved with
  the version they were read at, FAQ copies in /Documents, merge and reader fixes. Set aside: the Collabora lock is
  read then written without a transaction (two windows taking it at the same instant); the WOPI address falls back on
  the request's Host header when `TALIXIO_PUBLIC_URL` is empty (to warn in Settings); the journal of outside requests
  when the level blocks Collabora's discovery; no automated test of two note saves at the same instant.
- Done (1.99.0): explorer, eighth and last delivery (8 points, 111 of 111 done): co-editing for one person on several
  windows and devices. The reader says where else a file is open and when it changed elsewhere (another window, the
  assistant, Collabora, a share); a save made meanwhile is refused by the server and merged in the browser (three-way,
  by lines), the person choosing where both changed the same lines; in Collabora each window carries its device's name.
  Set aside for a decision: **co-editing by several people** needs user accounts (Talixio has one person per instance,
  one password); **live co-editing of Markdown** (a CRDT such as Yjs, a websocket) rather than merge on save; a merge
  by words inside a line rather than by whole lines.
- Done (1.98.0): explorer, seventh delivery (8 points, 103 of 111 done): the assistant beside a file proposes a change
  to it (« Change »), shown change by change to accept or refuse, applied to the editor and saved as usual. Left for
  later: Word, Excel and PowerPoint files (Collabora's document is not reachable from the page); a PDF; a document over
  100 000 characters (the model gives the whole document back: a longer one would need a patch format); the changes
  shown inside the editor itself rather than in the panel; a proposal kept after the page is closed.
- Done (1.97.0): explorer, sixth delivery (12 points, 95 of 111 done): new Word, Excel or PowerPoint from « New »;
  security fix (the level of the file's folder counts when it goes to a Collabora elsewhere); WOPI locks as the spec
  asks (no unlocked save over content, 30-minute expiry); masking, trash and token tests; the stack option renamed
  `--with-collabora`; install guide (FAQ *Editing documents with Collabora*). Left for later: still not tried against
  a real Collabora (the stack, a single server, `--behind-proxy`); the blanks are English-locale files (Collabora uses
  the reader's language for its menus, not for the document's defaults); the status flag and the frame's CSP are read
  at page load. Next: step 4 (the assistant editing the open document with a diff to accept; co-editing), not
  scheduled.
- Done (1.96.0): explorer, fifth delivery (21 points, 83 of 111 done): Collabora Online, optional (`install-stack.sh
  --with-office`, or its address in Settings → Documents), its discovery, WOPI (CheckFileInfo, GetFile, PutFile,
  locks) with a short token per file, each save a new version read, indexed and masked again; Collabora elsewhere than
  this server checked and journalled as an outside request; an Edit tab in the reader with full screen and a fallback
  to the preview. Left for later: new Word, Excel or PowerPoint from « New » (3.6, 1.97.0); the stack's Collabora
  fetches files at the assistants' public address (through Caddy on the host: `extra_hosts`), not tried behind another
  proxy (`--behind-proxy`) nor on a real server yet; the editor shows « You » as the author (one user per instance);
  no save-as (PutRelativeFile) nor rename from the editor; the frame's CSP is set at page load, so a newly set address
  needs a reload; the version check compares the content, the conflict check Collabora's time to the second. Next
  (1.97.0): new office files, security pass, install guide.
- Done (1.95.0): explorer, fourth delivery (13 points, 62 of 111 done): « Pages » in the PDF reader (turn, remove,
  reorder by buttons or drag and drop, add the pages of another PDF from the library or this computer), saved with
  pdf-lib as a new version (`POST /api/files/{id}/pdf-save`), read, indexed and masked again; the annotations follow
  their pages (turned with them) or are written into the pages. Left for later: pages added from another PDF bring
  none of its annotations; resolved annotations are not written into the pages; no page duplication nor split into a
  new file; an encrypted PDF is refused; fillable PDF forms were not tried with a save (pdf-lib copies the pages, not the form). Next
  (1.96.0): Collabora (service, WOPI, tab).
- Done (1.94.0): explorer, third delivery (16 points, 49 of 111 done): PDF.js reader (pages, zoom, find, thumbnails),
  annotations (highlight, note, drawing) kept beside the file for each version, a comment thread per annotation and
  the comments panel. Left for later: a highlight that spans two pages is kept on the first one; comments are all
  signed « you » (one user per instance for now); no way to see an older version's annotations next to the new
  version (the count only); the PDF's own annotations and forms are drawn but not editable; annotations are not yet
  searchable nor read by the assistant.
- Done (1.93.0): explorer, second delivery (19 points, 33 of 111 done): the file menu completed (edit, full screen,
  new tab, versions, favourites, duplicate), favourites and recent files kept on the server, Ctrl/Cmd+P quick open with
  name and content results and « create », the New file dialog (note, CSV, text, drafted by the assistant) opening in
  full screen, the assistant beside an open file (Copy, Insert at the end). Left for later: the assistant editing the
  file itself (step 4), streaming its answers in the side panel, a thread kept per file after a reload (it lives in the
  page; the conversation keeps the exchange), Insert at the cursor rather than at the end, Insert into a CSV table.
- Done (1.92.0): explorer, first delivery (14 of 111 points): tabs for open files (restored on reload, unsaved dot,
  draft kept in memory only, second click to close a changed file), full screen for every file type (F / Esc, outline
  of a Markdown file, status bar with type, words and level, Ctrl/Cmd+S), Full screen in the preview pane. Left for
  1.93.0: context menu, Ctrl P, New dialog, assistant beside the file, favourites and recents. Set aside: making the
  preview pane the default (it stays opt-in), a warning when the browser tab closes with unsaved drafts.
- Done (1.270.0): the table's filter asks a column (`TalixioCsv.filter`), and long texts are compared line by line (`docdiff.js`:
  a merge keeps both sides, the assistant's changes show one by one). Left: nothing says what the side not chosen loses.
- Done (1.90.0): **CSV files as a table** (`web/public/csv.js`), in the spirit of Smooth CSV: separator found, header
  row, row numbers, numbers on the right, cells edited in place, keyboard as in a spreadsheet, copy and paste with
  Excel or Sheets, sort, filter, rows and columns added or removed, undo and redo, the text one click away, only the
  rows on screen drawn, the file written back in its own style. With it, a text file over 200,000 characters opened
  for editing comes whole (it came cut, and saving lost its end).
- Done (0.28.65): **Recent changes** — who changed which file and when (you, the assistant, a routine, the network
  drive), a view for the last hour / today / 2 days / 7 days with "not opened since" dots, a grouped in-app
  notification (hourly, daily or off, folders can be muted), a morning-briefing line, and `changed` in an app's
  folder source.

## Apps

The rule: **an app never gets more power than its declaration, you approve that declaration, and every new ability
goes through the Talixio page or the server, never straight from the app.**

### Done (0.28.63)

- **A. More read sources**: library folder and search, calendar, contacts.
- **B. Looser parameters**: a source's `{param}` may hold accents, dashes, `/`, `@` and the like (still no markup).
- **C. Built-in visual components**: figures with change and trend, stacked bars, pie and donut, gauge, ranked bars,
  progress, heatmap, timeline, badges, tabs. Written in-house, no third-party library.
- **D. Export**: tables as CSV, charts as PNG, any data through `talixio.download()`, handed to the Talixio page.
- **Connector (MCP) source**: read-only, only for tools you ticked *No approval* in Settings → Connectors (the
  server's own hint is not enough), tool and arguments fixed at approval, refused in Secret spaces, cached and
  limited per hour.

### Done (0.28.71)

- **Sharing an app**: copy it to another of your assistants, or download it as a file anyone can add. The copy
  carries the code, what it reads and how to install its connectors, never data or keys; it waits for approval on
  the other side, which installs the connectors with its own account.

### Done (0.28.76-0.28.80)

- The store fills itself with the FAQ's connectors at each agent start; tabs in every Settings section.
- Store connectors grouped in tabs by theme; an open app takes the whole page.
- **The assistant makes document files** — PDF, Word, Excel, OpenDocument, HTML, Markdown — locally with LibreOffice, saved to the library (nothing sent outside).
- PHP2Shell (CVE-2026-109618/109619): patched PHP in the rebuilt image, upload-progress mitigation, and a check script.
- **French & EU law search** built in: Légifrance + JudiLibre (via a free PISTE account) and EUR-Lex (no key); the EU AI Act MCP (Lexbeam) added to the connector list.

### Done (0.28.75)

- **FAQ connectors in the store** in one click, and Brevo, Jira and Confluence in the connector list.

### Done (0.28.73)

- **Store always visible**, with a direct “Submit to the store” button on each app; an agent made by an older
  update adds the store to itself at start and remakes the assistants.

### Done (0.28.72)

- **Store** (several people on one server): people send apps and connectors for review; the admin approves or
  rejects them in the admin page's Store tab, or publishes some directly. Every assistant installs, updates and
  uninstalls them from Apps and Settings → Connectors; an installed app still waits for its owner's approval.

### Next

- **E. Write actions with confirmation**: an app declares an action (add a task, save a file); each use asks you in
  the Talixio page.
- **F. `talixio.ask()`**: an app asks the assistant a question, within its space.
- **G. Background watch**: an app's sources checked on a schedule, with a notification when a threshold is crossed.
- **H. Read-only snapshot sharing**: share a picture of an app's current state, never the live app.

### Kept closed

- Free network access from an app.
- Code running on the server outside the script sandbox.
- Access to keys, tokens and settings.
- Reading another space.
- Public sharing of a live app.
- Writing through a connector.

## The autonomous pilot — towards a fleet that decides like you do

The goal: the pilot and the assistant **learn how you decide**, so that when an agent comes back with a question or a
blocker, the system can take the decision itself and unblock the situation — within limits you set, and getting more
autonomous as it proves it understands you.

### Who does what

- The **assistant decides**: it has the memory of your decisions (Mind), the budget, the priorities and the roles.
- The **orchestrator relays and executes**: it puts the question to the agents, pastes their answers verbatim and
  delivers the decision. For speed the assistant may hand it *standing rules* (« if an agent asks to continue on a task
  already approved, say yes »); the orchestrator applies them without asking, but they always come from the assistant.
- **You** keep every decision the assistant is not trusted with yet — and always the top ladder levels (L4 values and
  business, L5), pushes, deploys, deletions, e-mails and credentials; approvals are never routed.

### Steps

1. **Done (1.17.x)**: a blocked agent's question reaches the cockpit as text; the « route questions » circuit (hook per
   session, off by default → pilot pastes the question verbatim → answer back with `agent` and `decision_id`).
2. **Done (1.18.0)**: the cockpit rebuilt for a fleet — tabs *À vous / Agents / Journal*, one conversation per agent in its own
   scrolling pane, so the page never grows with the number of messages.
3. **Done (1.26.0)**: `fleet_inbox` — the assistant can *read* the pending questions and the agents' threads (today it can only
   send and check status, so the deciding step cannot close by itself) — and a **decision journal**: for each question,
   the options, what was chosen, by whom, why, and whether you corrected it afterwards.
4. **Done (1.27.0)**: **Learning**: before asking, the assistant **writes down what it expects you to answer, with a confidence**, then
   compares with your real answer. That gives an accuracy per ladder level, and similar past decisions are retrieved as
   precedents for new questions.
5. **Done (1.27.0; deduced rules 1.46.0; standing rules for the orchestrator still to come, see Backlog)**: **Graded autonomy**: per level, ask → decide and tell you afterwards once the accuracy is reliable → standing rules
   for the orchestrator. You can take it back at any time. A rule or decision that was corrected lowers the level again.
6. **Constraints and priorities** (priorities done; per-agent quotas in the Backlog): « the agents may spend only X % of the quota per day », an ordered list of priorities
   the assistant consults to arbitrate between agents. This needs the orchestrator to report each agent's consumption
   (a field in the roster); the assistant already refuses to dispatch when its own budget is exhausted.

Open point: what wakes the assistant when a question arrives (a routine that checks the inbox every few minutes, or a
trigger on arrival).
