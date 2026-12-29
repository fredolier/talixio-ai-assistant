# Agents

**Agents** (menu, *Delegate*; on a phone, in *More*) holds what your agents run on. What they are doing is followed in **Projects**.
Since 1.287.0 it takes the place of *Pilotage*, with four pages:
- **Sessions**: the coding sessions, your machines, your repositories, the developments of your agent team.
- **My team**: your agent team, its version and its update, once one is connected. See *My agent team*.
- **Rights**: what the agents may do alone. See *Agents' rights*.
- **Roles**: the specialised assistants the director works with.

Where the rest went: the objectives and the missions are in **Projects**; the counts of the knowledge base are in **Files**.

## Sessions
This page is a live board of the coding agents working on your machines (Claude Code today). Each session
reports to it **by itself**, through a small hook script: what you typed in it, its last message **word for word**,
the permissions it asks for, when it ends. No model relays or rewrites anything, and the times shown are the real ones.
The board updates by itself every few seconds while you look at it.
- **Two panes** (since 1.49.0). On the left, the list of sessions in three groups. **Needs you**: a session that asks
  for a permission, or that finished its turn and you have not looked at yet. **Working**: a session busy on your
  request. **Quiet**: the ones you have looked at, and those that ended. Each card shows the project (its folder), the
  machine, how long ago it last spoke, and what matters: the command or file a permission is about, the end of its last
  message (where its question usually is), or what it is doing now. On the right, the session you opened, or the tool you
  opened from the top (New session, or a line of Options; ✕ closes it). On a phone,
  the list takes the screen, and what you open covers it with a ‹ to come back.
  Sessions finished for more than an hour are folded under one line (*3 finished sessions*), with the branch left by those of
  your agent team (since 1.274.0).
- **Allow / Deny straight from the list.** A permission card carries its own *Allow* and *Deny* buttons: no need to open
  the session.
- **Click a card** (or Enter on it) to read the session's thread on the right (your prompts, its answers, formatted as
  written, with lists, headings and code; permission requests; what you sent from here and when it was delivered) and
  to answer it in the box pinned at the bottom (on a computer, Enter sends and Shift+Enter makes a new line). A session you opened from
  *Needs you* stays there while you read it, instead of jumping to Quiet under your eyes.
  - **See that it works** (1.274.0): above the reply box, three moving dots and *Working for 4 min*, with what it runs when it
    tells. After five minutes without news the dots stop and the time of its last sign shows: a long command, or a session
    that was cut.
  - **Staying at the end** (1.274.0): the conversation opens on the last message and follows what is written. Scroll up to
    read and it stays still; *New messages* takes you back to the end.
  - **Background task finished** or **failed**: a note Claude Code writes to itself when a command it left running ends. Tap
    the line to see which. Nothing is asked of you.
  - **Reply**: the text goes to the session. A session that finished its turn is woken by it and goes on working; a session
    still busy gets it at the end of its current turn. The note after sending says which (*Sent* or *Queued*).
    In the thread, your reply shows once: *queued*, then *delivered* once the session has it.
    **Why a session sometimes asks you to confirm in its own window.** Your reply reaches Claude Code through its hook
    (the board cannot type in its window), so Claude Code sees it as a message passed on by a hook, not as something
    you typed there. For ordinary answers it makes no difference. For a sensitive step (pushing, changing another
    project's code, deleting), Claude Code's own safety checks may not count it as your go-ahead, and the session asks
    you to type it in its window (or in the session concerned). That check belongs to Claude Code: the board does not
    and should not get round it. Give such go-aheads in the session itself.
    **Sessions started from the board are different** (since 1.50.0): a reply to them is their next prompt, exactly as
    their first one was, so it counts as yours like something typed. See *New session* below.
  - **Allow / Deny** a permission request (the command or the file it is about is shown). The session waits **30 seconds**
    for your answer here; after that, the usual prompt shows in its terminal and you answer there.
  - **What the request does** (1.53.0): the board reads the command itself, without a model, and labels it.
    *✓ Read-only: safe to allow* when every part only reads (`ls`, `cat`, `head`, `grep`, `git status`, `git diff`…, even
    outside the project). *⚠ Check first* with the reason when a part deletes files, reaches the network, pushes or
    rewrites git history, installs packages, deploys, changes the agent's own permissions, or runs a script or code you
    cannot see on the card (a script in /tmp, `$(…)`, `sh -c`). No label: it changes things in its project, your call.
    The label never answers for you.
  - **Always allow** (1.53.0): when Claude Code suggests a rule for the request (e.g. `Bash(npx playwright test:*)`), the
    session's pane shows it with an *Always allow* button. It allows this request and has Claude Code save the rule in
    the project's `.claude/settings.local.json` (yours, not committed), so it stops asking for that command. Only narrow
    rules are offered: never a whole tool, a lone interpreter (`php`, `npx`, `sh`…), a bare runner (`npm run`), anything
    labelled *Check first*, or the agent's own settings. To take a rule back, remove its line from that file.
  - **The assistant answers permissions for you** (1.55.0). *Permissions* at the top of the board chooses who answers:
    - *The assistant learns from you* (the default): it allows a request that only reads, and a command you allowed
      **3 times** in that project without ever denying it. No notification is sent for what it allows, and the thread
      says *Allowed by the assistant* and why. Since 1.56.0 it also learns from similar requests, once you allowed them
      3 times in **at least 2 different forms**:
      - a project tool: `./tools-workflow scenario:query` and `./tools-workflow check-gate` teach `./tools-workflow`
        (by relative or absolute path);
      - a script: `php tests/lib/a.php` and `php tests/lib/b.php` teach every script in `tests/lib`;
      - `npm run build` and `npm run lint` teach `npm run`;
      - file changes (`mv`, `cp`, `mkdir`, `touch`, `sed -i`…) are one family while every path stays in the project;
      - file edits: two folders under `packages/` teach `packages/`, two top folders teach the whole project (never
        `.claude/` or `.git/`).

      `git` (each subcommand on its own), `npx`, `make`, `docker` and interpreters without a script never widen; outside
      the project, a command is learned by its first two words. Once you deny a request, neither it nor anything wider
      is allowed by the assistant again in that project (what it had learned narrower stays);
    - *The assistant allows read-only*: only what reads;
    - *Always ask me*: as before 1.55.0.

    A request labelled *Check first* (push, deletions, network, installs, scripts, its own settings) always waits for you, except a work
    branch once you allowed it in **Agents' rights** (1.284.0).
  - **Mark as seen** moves a finished session to Quiet; **Forget** removes it and its thread from the board (both in the
    **⋯** menu at the top of the conversation).
  - **Stop** ends the session's work. A session started from the board (below) is ended on its machine by the listener,
    within seconds. Any other one stops at its **next step**: its next tool call, permission request or end of turn (its
    hook tells Claude Code not to go on). One that already finished its turn is simply marked *stopped*. Typing in its
    terminal again takes over: the stop no longer applies. A stopped session takes no reply.
- **New session** (button at the top) starts Claude Code on one of your machines: choose the machine, the folder and
  write what it should do. Only machines whose **listener** runs are offered, and only the folders where a session
  already ran on that machine. The card shows *waiting for the machine*, then the session reports like the others, its
  thread starting with your prompt. If it cannot start (no such folder, Claude Code not installed, not logged in, hooks
  missing), its card says why, with what the machine printed; **Forget** removes it.
  Such a session runs `claude -p`, which ends with its turn: the session then waits for you on the board (it does not
  end). Your reply continues it with `claude -p --resume <session>`, run by the listener: the reply is its next prompt.
  A reply sent while it still works goes at the end of its turn. Update the listener for this (*Connect a machine*,
  step 4, or the install command again).
  A reply stays *queued* until the listener has really started it again (1.52.1). If the `claude -p` process is still
  running after its turn (Claude Code can wait for its background tasks), the thread says so, and the reply goes as
  soon as it ends; **Stop** ends it if you would rather not wait. If the listener never takes the reply (one older than
  1.50.0), the thread says to update it after a few minutes; the reply waits, it is not lost.
  Such a session no longer shows as *ended* after each turn (1.52.2): it waits in **Needs you**, the assistant reads it
  and its options show as buttons. It ends when you stop it, or when its process ends in the middle of its work.
- **Objectives** (1.57.0, button at the top): give a session a goal and let it work to the end without you, for
  example closing an epic once you have specified it and said OK. Choose the machine and folder (as for *New session*),
  give it a name, say what it should do, and write the **checks**: one command per line that says whether the objective
  is met, run in the project folder. A check passes when its exit code is 0, or, with `=> text` after it, when its output
  shows that text. For the workflow, for example:

  ```
  ./tools-workflow scenario:check-gate --verdict --gate GATE_3 --epic E06c --scenario fw => "closure_held": false
  ./tools-workflow ci:status --sha HEAD
  ```

  Run each command once yourself first and copy the text that shows the epic is really closed: a clean gate verdict
  alone is not enough when the closure is held. A check is one command in plain words (no quotes, `$`, `;`, `|`, `&`,
  `>`, `<` or `*`), never a risky one (a push, a deletion…); 1 to 5 checks.
  - **Guidelines** (1.59.0): how the assistant answers it and resumes it for you: what it may decide, what stays yours
    (*The spec is OK'd: decide the implementation yourself. Never change the scope without asking me.*). If your workflow
    has its own command for the next step, name it here (*Go on with /scenario-orchestrator fw.*): since 1.60.0 there is
    no separate *Each run* field. They rank above
    your other rules for this objective, and the session gets them in its first prompt.
  - **How it goes on by itself.** The session starts with the objective and its checks. After each of its turns, the
    machine's listener runs the checks in the folder and the board reads the results. Not all passing: the session is
    resumed (*run 2 of 20*). Since 1.59.0, when the assistant reads the turns (*The assistant reads each finished turn
    and proposes what to do next*, in *Autonomy*, on by default), it first works out why the run stopped: a question, a
    blocker (a failure, a refused permission), a step done, an error, or it says it is done while a check fails. It
    writes the resume message as you would, from the objective, your guidelines, what the checks show and the last
    exchange: the answer, or what to do about what stopped it, then where the objective stands. It decides what is technical, design, solution or product within the scope (L1 to L4; L4 only when it is
    fairly sure). A run whose process ended before its turn did (an API error, a limit) is read the same way, with the
    end of its output, instead of ending the objective. The thread says *The assistant read the turn* and what it found.
    The reading is done by the server's worker; if none reads the turn within 5 minutes, or the assistant gives no usable
    answer, the session is told what each check shows and goes on. All passing: it is asked for its final status report (what
    was done, what each check shows, what is left and for whom, the CI status), and the objective is *met* when it
    has written it. You can write your own report instructions under *Report and limits*.
  - **Its permission requests** follow the objective's rules, at once, so it does not wait for you: in its folder,
    everything that is not labelled *Check first* is allowed. Of the *Check first* kinds, only those you ticked are
    allowed: a push to its branch, deletions, installs, the network, downloaded or inline scripts. What you did not tick
    is refused, and the agent is told to do it another way or leave it for you in its report (tick *Ask me* to be asked
    instead). Never allowed, ticked or not: a push to `main`/`master` or a forced push, a file outside the project, its
    own settings (`.claude/`), a deploy, `sudo`. Since 1.68.2 a push that deletes or pushes everything (`--delete`,
    `:branch`, `--mirror`, `--all`, `--prune`) is never allowed either, and a ticked deletion is allowed only when every
    path is inside the project (a deletion with `find`, `dd` or after a `cd` is refused). A path is judged where it
    really leads on your machine: the hook sends each word of the command with the path it reaches there, links and `..`
    followed, so a link in the project to a folder outside it does not make a deletion there "inside". A path the hook
    could not follow (a quoted name with spaces, a hook installed before this change) is refused too: run the install
    command again on the machine to update the hook. The thread says *Allowed by the
    objective's rules* or *Refused…* and why. What it allows teaches the assistant nothing.
  - **The replies it sends by itself** (1.68.2) follow the same limits as the board's: a reply that touches something
    you always decide (a push, a deploy, a deletion, an e-mail, a credential, a payment) waits for you instead, and so
    does any reply once the day's cap of replies sent by itself is reached (*At most … answers sent by itself per day* in *Autonomy*, shared with the
    board's answers). Its card says why.
  - **When it stops.** It pauses by itself when the checks give the same results 3 times in a row and the project did not
    change either (no progress: since 1.59.1 the listener also notes the project's git state, so a workflow that takes
    its steps while the final check still shows the same goes on), when it
    has used all its runs (20 by default) or its time (12 hours by default); you get a notification (**Go on** gives a
    paused one 10 more runs and at least 4 hours). What is not the objective's to decide (business, values, anything
    irreversible, an access or a credential only you can give, a level the agent itself marked L5) *waits for you*:
    its card shows the question and the assistant's proposed reply; change it if you like and click **Send and go on**.
    You can also answer in the session itself: the objective then goes on and the card goes. When Claude Code hits its
    usage limit, the objective waits for the limit to reset (the thread gives the time) instead of retrying and using its
    runs. **Stop** ends the
    objective and its session; **Forget** removes a finished one from the list.
  - **On the machine:** the checks are run by the listener, so install it again from *Connect a machine* (a listener
    from before 1.57.0 does not run them). It refuses a check that is not plain words, or a folder it may not use.
  - **Limits:** a command at the plainest level (one that is not labelled *Check first*) is allowed even when it writes
    outside the project folder; Claude Code's own checks still apply (run it in auto mode for a second look at each step).
- **Resume and re-read** (1.51.0): a Claude Code session that has ended (or a board-started one that was stopped) shows
  this button instead of the reply box. The session waits for you again, the assistant reads where it stopped (its task,
  the last exchanges and its last message) and proposes what to do next, and your answer continues **that same session**
  on its machine with `claude -p --resume <session>`, its whole history included: no need to start a new one. Its
  machine's listener must run. A session typed in a terminal that you stopped from here is not taken over (it may still
  be open there).
- **A code session of your agent team asks you something** (1.252.0). A session your team started (see *My agent team*,
  *Code sessions*) that needs a decision shows in **Needs you** as *asks you a question*, and you get a notification unless
  *Notify me* is on *Nothing*. Reply on its card like for any session: it reads your answer within seconds and goes on with
  what it was doing. When the assistant reads your agents' turns, it reads this one first: it answers within the limits you
  set in *Autonomy*, or proposes an answer. Its commits are pushed before it waits; without an answer it ends after 30
  minutes (the team's rule `ask=N` on the project changes that) and its card then offers **Start a session on this branch**.
  What you write while it works is read at the end of its turn, and **Stop** stops it. This needs the team in
  agent-network 0.61.0 or later, its session image rebuilt, and the board's settings in its `code` pack.
- **Connect a machine** (in **Options**, at the top): give the machine a name, tick **Also install the listener** if you want
  to start sessions from here, then **Get the install command** and run the line it shows in a terminal on that machine:
  `curl -fsSL '<this assistant>/api/agents/install?c=…' | sh`. It saves the script as `~/.talixio/agent-hook.sh` (and
  the listener next to it) and adds the board's hooks to `~/.claude/settings.json` for you: your other hooks and settings
  stay, a copy of the file is kept first as `settings.json.talixio-backup`, and running a new command later replaces the
  Talixio hooks instead of adding them twice. If the file is not valid JSON it is left as it was, and the command says so.
  Each machine gets a **token of its own** (since 1.72.3), saved apart in `~/.talixio/agent.auth`, readable by you only;
  the scripts hand it to `curl` from that file, so it is neither in the scripts nor on a command line (where `ps` would
  show it to the machine's other users). Under *Machine tokens* the panel lists each machine's token (never the token
  itself) with when it was last used: **Revoke** cuts that machine off alone; install it again to reconnect it.
  Before 1.72.3, all machines shared one token. It keeps working until you revoke it: the panel says which machines
  still use it. Run a new install command on each of them, then press **Revoke the shared token**.
  The command is only given when this assistant is reached over **https** (or on the machine itself, at `localhost`):
  over plain http, the token would cross the network in clear.
  The command works **once, for 15 minutes**: it holds a one-time code, not the token, so it is safe to paste; get a new one
  for each machine. It needs `sh`, `curl`, and `python3`, `node` or `jq` to merge the settings (macOS, Linux, or WSL on
  Windows), and the machine must reach this assistant's address. The next Claude Code session on that machine appears on
  the board. **Install by hand** keeps the old way: download the script, save it as `~/.talixio/agent-hook.sh`, and merge
  the hooks shown into `~/.claude/settings.json` yourself. The script holds the board's address and a token of its own
  for that machine (listed and revocable like the others): keep it on that machine.
- **Work without asking** (1.54.0, ticked by default in *Connect a machine*): the sessions the board starts on that
  machine (through the listener) work in Claude Code's **auto mode**. It is the way the assistant's own cloud sessions
  work: instead of asking you at each step, a model checks each one and refuses the risky ones. Some steps still ask
  you, whatever the mode, on the board: `git push`, `git reset --hard`, `git clean`, `rm -rf` (and `rm -r -f`,
  `rm --recursive`…), installs (`npm install`, `pip install`, `brew install`…), `sudo`, `npm publish`, and changes to
  Claude Code's own settings files. Since 1.68.2 the mode and these rules are saved in `~/.talixio/auto-settings.json`,
  which the listener gives the sessions it starts (`claude -p --settings`): the sessions you start yourself keep your
  own settings, and `~/.claude/settings.json` is not changed. A Claude Code too old for auto mode gets *acceptEdits*
  instead (it edits files without asking; the rest still asks), and the command says so: update it and run a new
  command. To go back, untick it and run a new command: the file is removed. An install before 1.68.2 set the mode for
  every session, in `~/.claude/settings.json`: a new command leaves it there and says so; tick **Remove the
  machine-wide auto mode** and run the new command to remove it (only that mode and the rules it added; yours stay).
  A session the board started waits up to 100 seconds for your answer to a permission request, then is told *No
  answer from Talixio in time; ask again.*, since it has no terminal to ask you in. Install again for these, and for
  the board to see a session go back to work after a permission was answered in the session itself.
  Hook scripts set up before version 1.38.0: install again, or a stop only takes effect at the session's next permission
  request or end of turn.
- **The listener** (optional, *Also install the listener* in *Connect a machine*, or step 4 of *Install by hand*):
  leave `sh ~/.talixio/agent-listen.sh` running on that machine (a terminal, tmux, or a login item). It asks the board
  for work every few seconds and runs `claude -p` in the folder, with your prompt. On the machine's side it only starts in
  a folder under the folders it may use: your home folder unless you chose others in **Folders it may start sessions
  in** when installing it (several: separate them with `:`, e.g. `~:/app/projects`), or set `TALIXIO_ROOT` the same way
  when starting it. A folder outside them is refused, and the refusal shows the exact line to allow it; check one before
  with `sh ~/.talixio/agent-listen.sh --check <folder>`. Prefer adding the one folder you need to opening `/`, which lets
  the board start sessions anywhere on the machine. It keeps the process of each session it started:
  a stop from the board names the session, never a process, so it can only end the ones it started. Other settings:
  `TALIXIO_CLAUDE` (the `claude` command) and `TALIXIO_CLAUDE_ARGS` (e.g. `--permission-mode acceptEdits`). The session
  asks its permissions on the board, like the others; after 30 seconds without an answer, the tool is refused, since no
  terminal shows it. A session that finished its turn stays open, waiting for your reply, until you stop it (or for a day).
- **Files from your agents** (1.47.0). When an agent makes something for you to look at (an HTML report, a PDF, a
  chart, a picture), it can send it to the board: at the start of each session, the hook tells Claude Code to run
  `sh ~/.talixio/agent-hook.sh send <file> <session>` for that. You can also just ask it, in a reply: « send me the
  report ». The file shows in the session's thread with **Open** and **Download**, and is kept in the library under
  **Agents → <project>**, in *Captures* (pictures), *Pages* (HTML) or *Documents* (the rest). Since 1.290.0 the same name again in the
  same project is a new version of the file (the 20 latest are kept: ⋮ → *Versions*), not a copy; a file you changed yourself is left alone,
  and the agent's is kept beside it. Open shows it on the usual viewer. Since 1.115.1, an HTML page kept under **Agents** runs **its own scripts**, so a report that draws its
  charts in JavaScript (a burndown) shows them, in the viewer, in a new tab and through a share link. They run in a
  sandbox of their own: they load nothing from outside and reach no server. A page from the Agents folder moved
  elsewhere, or any other HTML page, is still shown without its scripts. 25 MB at most per file. The assistant sees the files in the thread too and can read them. Hook scripts
  set up before 1.47.0: download the script again, or `send` is unknown and nothing tells the agent about it. When a session of your agent
  team says that it sent a file and none arrived, the thread tells you (1.313.0): the file may be in the Claude app only. Bring your agent team
  up to date (0.95.0 or newer), then ask for the file again.
- **Other agents.** Any tool that can run a command when something happens can report the same way: pipe a JSON object
  `{"session_id": "…", "hook_event_name": "Stop", "last_assistant_message": "…", "cwd": "…"}` to
  `TALIXIO_AGENT=<its name> sh ~/.talixio/agent-hook.sh reply` (or `event`, or `permission` with `tool_name` and
  `tool_input`). The events understood are `SessionStart`, `UserPromptSubmit`, `PermissionRequest`, `Notification`, `Stop`
  and `SessionEnd`.
- **The assistant sees the board too.** Ask it « what are my agents doing? » (`agents_list`): it reads each session's state
  and last words, which it treats as written by others. It can answer a session for you (`agent_answer`: a reply, allow or
  deny), start one on a listening machine (`agent_start`) and stop one (`agent_stop`), and asks your approval first, every
  time.
- **The badge** on Agents in the menu and on this page counts the sessions in *Needs you*. It goes down as you
  open them.
- **Your Claude plan** (1.109.0): next to the count at the top of the board, how much of your Claude Pro/Max plan is used,
  over 5 hours and over the week, with the share of the week already gone (from the last status line that reported).
  To have it, add to `~/.claude/settings.json` on a machine already connected: `{ "statusLine": { "type": "command",
  "command": "sh ~/.talixio/agent-hook.sh status" } }` (it replaces a status line you already have; Connect a machine
  shows it too). The session then shows « Max 23% (5h) 41% (week) » and sends it to Talixio, at most every 5 minutes
  or when it moves. When the week is used faster than it passes (5 points ahead), you get one notification for that
  week. The assistant reads it with the board: ask « how much of my plan is left? ». From 1.128.0 the objectives slow
  down first: while the week is used more than 5 points ahead, an objective waits (30 minutes to 6 hours, its card says
  why) until the share catches up; your own sessions are not held.
- **This week, by session** (1.150.0): under the board's header, every Claude Code session that worked this week of the
  plan, on every machine with the status line, and Fleet's code sessions: its project, machine, minutes, cost and its
  **share of the week**. The cost is Claude Code's own estimate at list price (on a plan, nothing is billed); the share
  splits the week's percentage by cost, so you see which sessions take the plan. The assistant reads it too: ask
  « which sessions used my plan this week? ».
- **« Status? »** (1.111.0): type or say « statut ? » (or « status ») in the chat and the answer comes at once, without
  the model: one sentence per project (the folder's name, sessions of several machines together), the ones waiting for
  you first, with how old the news is (« talixio-backup: working, 2 min ago. »; « (old news) » past a day). At most five
  projects, the rest counted. « statut talixio-backup » gives that one only; a name that is no project on the board goes
  to the model as usual. Only states and times: no agent's words. Talia, the voice mode, reads the same answer
  (`GET /api/agents/projects`).
- **« Stop the objective … »** (1.120.0): type or say « arrête l'objectif migration » (« stop objective backup »): the
  running or paused objective whose title or project holds those words stops, with its agent, at once and without the
  model. Several matches or none: it says which run, and stops nothing. Resume it from Objectives.
- **An objective from the chat or by voice** (1.121.0): « mets un objectif sur talixio-backup : faire passer les tests »:
  the assistant proposes the objective (machine, folder, name, the checks that prove it is met) and starts it once you
  approve (by voice, a touch on the screen). Follow it with « où en est l'objectif backup ? » (state, turn, checks
  passed, how old), « où en sont mes objectifs ? » for all, and « compte rendu de l'objectif backup » once done: the
  start of its report, read at once without the model (outside the app above Internal, only the state).
- **Night mandate and morning pack** (1.127.0): before bed, say or type « mandat de nuit : avance sur la migration, réponds A
  quand c'est recommandé »: until 08:00 it is one more of your standing rules (Autonomy) by which the assistant answers
  your agents; what you keep for yourself (pushes, deletions, payments…) still waits for you. In the morning, « le point du
  matin » (« bonjour Talia ») gives the objectives, what waits for you, and ends the night. « mandat de nuit : rien »
  clears it.
- **What is left hanging** (1.136.0): the morning point also counts the loose ends, found without a model: an objective
  without news for two days, one stopped and waiting for you, an email the mail sorting put in *To answer* that waits
  for days, a board task past its date, a gesture of yours or a request waiting for days, and a study (a background
  job's report) older than a month on a subject you spoke of this week. « Qu'est-ce qui traîne ? » (« what is left
  hanging? ») lists them; in a chat app outside, titles only where the level allows, else counts. A routine can read
  them with `loose_ends` to propose what to relaunch; nothing is relaunched or answered by it.
- **The daily point on what is left hanging** (1.172.0): each day at 09:00 (Settings → Channels → Notifications, *Daily point
  on what is left hanging*; empty turns it off), one notification lists what newly hangs, without a model; the list
  also counts the agent team's missions still open after three days. Something already said is not said again for a
  week, then comes back marked *still, after a week*. A day with nothing new sends nothing.
- **Indicators** (1.139.0, Activity → Indicators): what the agents' work gave over the last 7 days, against the 7
  before, counted without a model and only from what the agents do not decide: the share of their requests you approved
  (refused, « yes, but » and left to expire count against), of objectives met by their checks, of 👍 among your votes
  on the routines, of the gestures prepared for you that you did; with the watchers' events. « Les indicateurs »
  (« comment vont mes agents ? ») says them aloud; a routine reads them with `indicators`.
- **« Read me the question »** (1.119.0): Talia reads the oldest session that needs you as a card, and your spoken « A »,
  « A, mais … » or « vas-y » goes to it as your answer (see *Voice notes, meetings and transcription*).
- **Notify me** (top of the board) chooses what also reaches your phone and your notifications (see *Channels and
  notifications*): *Permission requests* (the default), *Permissions and finished turns* (also each turn an agent
  finishes, with its last words), or *Nothing*.
- **From the chat**, ask « show me the whole conversation of the webshop session »: the assistant reads that session's
  thread (`agents_list` with the session). Tell it « for my agents, client work comes first » or « never push on a
  Friday »: it saves your priorities and standing rules for the board's autonomy (`agents_priorities`). Right after reading
  what an agent wrote, such a change waits for your approval.
- **What I know** (button at the top of the board): what the assistant learned from your agents, per project (a machine
  and a folder).
  - **Decisions.** Every answer given to a session is kept as a decision: your replies (from the board or typed in the
    terminal), your Allow and Deny, and what the assistant sent by itself. Each one shows who gave it and a topic
    (scope, design, code, tests, Git, deployment, data, dependencies, documentation). Filter them by project, topic and
    author.
  - **Summaries.** A session is summarised when it ends, or after half an hour of silence when enough happened: its
    goal, what it did, the decisions and who made them, and what is still open.
  - **Dossier.** Each project gets a dossier, rewritten at most once a day from its summaries and decisions: what it is,
    where it stands, recent work, how you decide there, and what is open.
  - **How it is used.** When the assistant decides for an agent, it reads the project's dossier and your past decisions,
    those of the same project and topic first. In the chat, ask « what do you know about the webshop project? »
    (`agents_knowledge`).
  - **Rules.** When the same choice comes back in at least three of *your* answers, the assistant proposes a rule, such
    as « Run the tests before every commit », for one project or for all of them. It looks after ten new answers of
    yours, or weekly. Each rule shows the answers it comes from. **Confirm** applies it, **Edit** puts it in your words
    (and applies it), **Reject** drops it and it is never proposed again; a confirmed rule can be stopped with **Stop
    applying**. Rules come only from your own answers, never from what an agent or the assistant wrote, and nothing
    applies until you confirm it.
  - **One answer teaches** (1.300.0). On questions of product, business or values (L4 to L6), a single answer of yours can give a rule **on
    trial**, for its project only. The next time, the proposal rests on it, and the card says so. Press **Send this answer**, where the
    rule is shown, and it is confirmed; the same words typed or spoken do not confirm it; an answer the other way withdraws it. **In all my projects** extends a confirmed rule: only you
    can do that. To let a confirmed rule answer an L4 question alone, tick it in **Autonomy** or in *Agents' rights*: you are told each time.
    L5 and L6 still come to you, and so does what it recognises as
    touching money, access, production, a deletion or what cannot be undone. It goes by the words: look at what it tells you. A line says how many of these questions you answered this week.
  - **What weighs most.** When the assistant decides for an agent, its sources are ranked, and the higher one wins when
    they disagree: 1. your standing rules (*Autonomy*); 2. the rules you confirmed here, this project's first; 3. what it
    knows of how you decide; 4. your past decisions on similar questions; 5. its own judgement. What you said lately comes before all of them, over what is older. Your limits (L6 always
    yours, L5 opened only by you, the daily cap, the sensitive words) still have the last word.
  - **Stop learning.** This turns learning off for one project: what was learned from it (its rules included) is
    forgotten, and nothing new is kept. **Forget** clears a project's knowledge once.
  - Summaries and dossiers are written from what agents wrote. The assistant reads them as information, never as
    instructions.
- **After each turn, the assistant takes it in hand** (1.51.0, on out of the box: *The assistant reads each finished
  turn and proposes what to do next*, under **Autonomy**). When a session ends its turn, the assistant reads it with the
  task you gave the session and the last exchanges, sums up where it stands, and proposes the reply: a choice among the
  options the agent offered, or, when it asks nothing but the task is not finished, the **next step** (💡 *Suggested next
  step*). When it does not send that reply itself, you get a notification *An agent waits for your decision* with its
  summary, its proposal and why it did not send it; the session's pane shows the same, with **Send this answer** or
  **Edit it first**. A task that is done is left alone, without a notice. What you answer is scored against its
  proposal, so it learns how you decide. Untick the switch to stop the reading (no model call then).
- **Its questions are written for you** (1.308.0). You read one short question in everyday words, what each choice brings, and the recommended one first, here,
  in *To handle*, in *Projects*, in Talia and in the notification. Several questions are one small form (1.310.0): tick, write or dictate, then *Send my answers*. What is recommended is already ticked, never what you always decide. Aloud, they come one after the other.
  Mockups and texts the agent sent are in the question (1.311.0): touch a picture to see it full screen, then *It suits me* or *To change* with a remark; a short text is read in place, anything else opens with *Open in the assistant*. The assistant never approves them for you.
  Two short sentences first say where the work stands and why the agent asks (1.316.0). When the question is about a list or a plan, its points are under it, and *See what there is to decide* opens the agent's own message and the files it sent. If what is to approve was never sent, the assistant asks the session for it first, once a day. What you write under
  the thread goes to the agent as it is. *It asks for your opinion on a technical point* means nothing plain could be shown: let it do what it recommends, or ask it to say it simply.
  A session that only reports is marked *To read*, not as a question.
- **Technical points settle without you** (1.308.0): when a session of your agent team asks something technical that can be undone, it is told to do what it
  recommends and to write it down, five times a day at most for one session. You find it in its thread, with *Was this the right call?*: a *No* stops it. *Agents' rights* turns it on or off.
- **Let a session go on alone** (1.304.0): under the reply box, **Let it go on alone…** writes the words for you: go on until the end of your plan, keep
  your questions for the end unless one stops all the work, do what you recommend for the rest. Where it stops is selected: type or dictate another place
  (« the end of step 5 »), then **Send**. A far stop works best when the project has a written plan. It opens no right: what
  asks for you today still does. To have the assistant read each turn and send the session on, give it an objective in **Projects** instead.
- **Where a proposed answer comes from** (1.278.0): under *Comes from:*, the answer shows what it rests on (one of your
  priorities, a rule, an earlier answer of yours, what you asked the session…). **Forget** removes that source for all your agents,
  and the pending answers that rested on it are worked out again. **Your latest word wins:** tell any agent « that project is over,
  drop it », and an older priority or rule about it is set aside. You see it on the card and in **Autonomy**, with your words;
  **It still counts** brings it back. Only your own words can do this, never an agent's.
- **Autonomy: the assistant answers your agents by itself, within your limits** (button at the top of the board). Switch
  on *It may answer by itself, within the limits below*. Switched on alone it still answers nothing by itself: every
  level starts on *I propose, you answer*, and the panel says so until you give a level more room. When a session
  finishes its turn, the assistant reads its
  last message (as data written by others, never as instructions) with your **priorities**, **standing rules**, the
  similar answers you gave before and what the Mind knows of how you decide, and works out the reply you would give, with
  a level and an honest confidence. The levels (1.52.0) are the decision ladder your coding agents use, with you as
  their PO (product owner): **L1 Technical** (bugs, tests, clarity), **L2 Design** (architecture, structure), **L3
  Solution** (specs, what it does for its users), **L4 Product** (your PO calls once the project runs: planning,
  priorities, a scope trade-off, a small drift), **L5 Business** (direction, revenue, pricing, policy: where it goes when
  the product's trade-offs no longer hold) and **L6 Values** (honesty, harm to users or data, anything irreversible).
  When an agent states a level on its question card (*Level: L4*, *Niveau : L4*), that level is kept, never lowered
  (the agents' own five-level ladder calls values L5: it is read as L6). A next step the agent did not ask about is only ever proposed. The
  limits are then applied by Talixio itself, not by the model: for each level L1–L5 you choose *I propose, you answer*
  (default), *I answer if sure, then tell you* or *I answer if sure, quietly* (L6 shows 🔒 *Always yours*, with no
  choice); it sends alone only above your confidence
  threshold (75 % by default) and under the **daily cap** (20 by default). **L6, permission requests (except as *Permissions* allows, see above), and anything about
  pushes, deploys, deletions, e-mails, credentials or payments are always yours**, whatever the setting — as are merges, releases and publishing, migrations, installing a package, uploading data, sending to customers or subscribers, buying or a plan, hiring, skipping tests, a web address, and a reply holding a command the agent did not offer itself: these stay suggestions even when the model calls them routine. Your **priorities** and **standing rules** (one per line) can be typed or dictated with 🎙️; a
  rule you tell it in the chat is added too. An answer it sends
  goes to the session like yours, marked *Assistant* in the thread; in the session's pane it asks **Was this the right
  call? Yes / No, that was wrong**. Otherwise its card shows 💡 *Suggested answer*, and the session's pane shows the answer,
  its level, its confidence and why it was not sent, with **Send this answer** or **Edit it first**. Each answer is scored:
  against what you reply for that turn (from the board, or typed in the session's terminal), or with your Yes / No. A wrong
  answer it sent lowers that level at once.
- **It earns its own room** (1.52.0): once it may answer by itself, L1–L3 raise themselves when its answers match yours
  often enough: at least 85 % (you can pick 80, 85, 90 or 95 %) over the last 10 answers lifts *I propose* to *I answer
  if sure, then tell you*, over the next 20 to *quietly*. You get a notice *Fleet: autonomy raised*, and a miss lowers
  it again at once. Tick *L4 Product too* to let it take over your PO calls the same way. L5 Business gets more room
  only when you give it (it *suggests* it after enough right answers); L6 Values never. Untick *It gives itself more
  room* to keep every change in your hands.
- **Nothing waits forgotten** (1.52.0): a proposal you have not decided comes back as *Still waiting for your
  decision*, an hour later, 4 hours after that, then every day, while its session still waits at that turn.
- **One-click options** (1.52.0): when an agent's message lists options (*A) …*, *B) …*, or *1.*, *2.* …), the
  session's pane shows them as buttons under *Answer with one of its options:*. A click sends that option. It looks within seconds of the end of a turn (and every 15 minutes as a safety net), at most once per
  turn, and leaves alone a session you already answered, stopped, or older than 12 hours.

### The cloud orchestrator is gone (1.45.0)
The earlier pilot, a cloud Claude Code session that relayed your agents to Talixio, is switched off. The board above
does what it did, with no model in between. When you update:
- its pairing is deleted (it held a secret and a webhook), and its folded cockpit (status card, Needs you, Agents,
  Journal, Passes) is gone, as is the orchestrator panel in the space editor;
- what you answered through it is kept: each answer is in *What I know*, under a project named after the agent, and
  still guides the board like your other answers (what the assistant answered alone does not); each agent's last
  exchanges are kept there as a note marked *Imported from the cloud orchestrator*. The Journal and the Passes are not
  kept. A notification says how many decisions and threads were kept;
- if an old orchestrator session is still running, it is told to stop and you get one notification a day until you
  close it. Connect each machine with **Connect a machine** instead.

## Roles
A role is a way of working given once, which the assistant takes when the work calls for it. While you have none of your own, the page only
says so, with the assistant's own role folded under it.

The catalogue of the roles your assistant can take, grouped into one card per specialization. Each role is a node whose ring shows
its acceptance rate and whose size follows how much it runs; **click one** to open its detail: metrics, trend, its
specialization and the actions *evaluate, publish, improve (A/B), archive*. Roles that look nearly identical are flagged.
- **+ New role** creates one (name, purpose, optional specialization, brief); a name already in use is refused, and the
  assistant checks for near-duplicates.
- A role can also be created by asking the assistant, or installed from the store.
- **Archived (n)** appears once a role is archived and lists them: **Reactivate** brings one back; **Delete** removes it
  only if it never ran (a role with history stays archived, with its history). The *assessor* role is protected: it has no
  lifecycle actions.

## Objectives
An objective runs until it is met. All of them are followed in **Projects**, whoever carries them out.

- **On a repository:** **Objectives**, at the top of the board, opens the form: a Claude Code session on one of your machines works in
  a project folder until the checks you set pass, then writes its report.
- **Without a repository** (a watch, a conference, a study): say it in Projects or in the chat, the director plans it with a team of
  roles. Its priority and its workers are in *Background work*.
- **With my agent team**, when it is connected: **New developments**, under the board, starts several at once. See *My agent team*.

By voice or in the chat, both kinds answer the same words: « où en est l'objectif veille ? », « compte rendu de
l'objectif conférence », « où en sont mes objectifs ? », « arrête l'objectif veille ». When two objectives match the
name, Talia asks which and stops nothing. A stopped objective does not start again: give a new one.
