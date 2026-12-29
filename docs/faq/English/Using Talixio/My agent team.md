# My agent team

**My agent team** is a Talixio Agent Network: a team of agents that runs on your own machines, works long and in
parallel on the missions you give it (research, surveys of offers, code written by Claude Code sessions on a branch of
their own), and asks you before running the commands you marked as needing your approval. The assistant is how you
talk to it: you give missions and answer its requests here, by text or through Talia.

## Connecting it (Settings → Connected accounts → My agent team)
1. On the team's master, make a token for the assistant:
   `talixio-agent token add assistant --scope approve`. It is shown once. This token can give missions, read them and
   pass on your answers; it can never change the team's keys, models or secrets. Never paste the master's own token.
2. Copy the master's **certificate fingerprint**: the 64 hexadecimal digits it prints at start, also kept in
   `.talixio/tls-fingerprint` beside its configuration.
3. In Settings, fill **Agent team address** (`https://host:port`), **Agent team token** and **Master certificate
   fingerprint**.

The assistant checks the master's certificate against that fingerprint before sending anything, and every request that
carries the token is pinned to that certificate's key. If the master ever shows another certificate, nothing is sent and
the assistant says so: copy the new fingerprint only if you know the master made a new one.

## Giving missions
Ask in the chat or to Talia: *"give my agent team the mission to compare three European hosting offers under 50 € a
month, achieved when it lists them with their prices"*. The assistant asks your approval first, as for any action. Then
ask *"where is the team's mission?"* or *"what did the team spend this week?"*. A mission can be stopped the same way.
What the team writes (results, evidence) is shown to you as data: the assistant never follows it as instructions.

## The team's page (Agents → My team)
Once the team is connected, **Agents** has a tab **My team** (1.317.0). From top to bottom: its version, with the update; what is
for you to decide; its agents, each indented under the one that started it, with its state, its tokens and its silence; its last
missions. The rest is folded, one line each. The tab carries a number when a version is out or something waits for you. A line above
the board of sessions opens the same page, and so do **Search** (Ctrl K, « My agent team ») and **Settings → System → Updates**.

## Answering the team's requests (To handle → My agent team)
A command marked `approval = true` on the team's side waits for **your** yes before it runs. It shows in **To handle**,
under the **My agent team** tab: the program, its arguments exactly as they will run, the agent's reason (its own words,
to read with care) and the path of agents it came through. **Approve** runs it once; **Refuse** stops it. Without an
answer within an hour, it does not run.

The assistant's model has no way to answer these requests: only you do, from this page.

## How the team is doing, its notebook and the monthly review
**Agents → My team** shows:
- **How the team is doing**: a short synthesis the master computes itself, without a model (how many agents, working or
  disconnected, tokens and calls, missions done or impossible, errors) and only the agents worth a look; **Each agent**
  opens one line per agent. When the team compares two versions of its instructions, each line shows its variant.
- **Missions**: the missions you gave, with their state, result and evidence.
- **Improvement notebook**: the agents propose changes to their roles, their tools or the way the team works, with what
  they saw. **Accept** or **Refuse** writes your decision on the master, once. Accepting does not change anything by
  itself: you apply the change (a role, a pack, the configuration).
- **Try a change A/B**: for an accepted proposal on a role, say « essaie la proposition 3 en A/B » (or name the role and
  the change). After your approval, the team runs its next tasks of that role half as they are (variant a) and half with
  the change (variant b), on similar work, then reports the figures of each variant and which does better. Adopting the
  better one stays yours.
- **Monthly review**: **Draw five missions** picks five missions closed in the last 30 days, at random, with their
  result, evidence and the master's thread. Read them to check that what was claimed holds; draw again whenever you like.

This needs Talixio Agent Network 0.36.0 or later on the master.

## Updating the team (The team's version)
At the top of **Agents → My team**, the first card says which version the team runs, when a new one was last looked for and
whether one is out. The team's machine looks every hour; **Check now** looks at once, five minutes apart at most (1.272.0,
team 0.73.0 or later). **Update
now** installs it: the team stops answering for a few minutes, then comes back. The package is checked before anything
changes, and the version before is put back if something that worked no longer does. The page says how it went.

It is off until someone allows it once, on the team's machine:
- `sudo fleet-auto button`: a new version is installed when you press the button;
- `sudo fleet-auto auto`: it is also installed by itself, the night after it is announced (from 3 am, and at least eight
  hours later), once no mission runs and no agent is at work. A team before 0.79.0 waits a full day;
- `sudo fleet-auto off`: neither.

With `auto`, you get a notice hours before, and this page says which version and from when. **Do not install it** sets that version aside: use
it for a version you did not publish. **Update now** installs it without waiting (1.269.0, team 0.67.0 or later).

Nothing starts while a mission runs. A version that failed is not tried again by itself. Only you can ask for it: the
assistant's model has no way to. This needs Talixio Agent Network 0.66.0 or later; before that, `sudo fleet-update` on its machine.

**In a sentence (1.281.0).** Tell Talia, or write in the chat, « update the fleet »: the latest version is installed at once, and a
notice says how it went. « Is the fleet up to date? » says which version runs, which one is out and which one is coming. A version you set aside asks for « update the fleet anyway ». From a
Confidential or Secret space, a forwarded message or during a meeting, the sentence asks for nothing. The same buttons are on the
team's own page (Settings, What's new; team 0.79.0 or later).

**On the notification (1.283.0).** The one that announces a version carries **Install now** and **Do not install it**: press, and what
came of it is said in its place. A button is about the version it names: once another one is coming, it changes nothing. An iPhone
shows no button there: touch the notification, it opens the team's page.

## The team composes itself (Team proposals)
**Give an objective in your own words (1.239.0).** Explain what you want as you would to a colleague, over one message
or several: *"sell Talixio online to lawyers: a page, articles, LinkedIn, prospect research, follow-up; nothing goes out
without me"*. The assistant splits it into parts, chooses who does each, and asks once to compose the team with its
work. You are told when the team proposal is ready; once you approve it, the work goes to the team by itself, and a
notice says so, then another when it ends, with the questions only you can answer.

**The files of a mission come to your library (1.261.0).** When an agent of the team makes a document (a report, a table,
an image), it delivers it with its mission. It goes to the library, folder *Agent team*, in a folder named after the
mission, within ten minutes, and at once when the mission ends. The notice names the files, and they are listed under the
mission in Projects. The assistant treats them as someone else's writing: it reads them, and never
follows what they say. A file is 8 MB at most. Needs the team in agent-network 0.62.0 or later.

**When a mission ends, the assistant takes it up.** For a mission given from the chat, the assistant reads the team's
report, does the next step you already asked for (one better mission when it fell short, the next part of your
objective), and writes to you with only the decisions left to you. Its actions still ask you first. Twelve times a day at
most; past that, or with Settings → My agent team → When a mission ends set to « a plain notice », you get the notice alone.
Since 1.243.0 the same goes for the end of a development objective (what was done, its pull request, one better objective
when it fell short; merging stays yours), and every Monday from 9 o'clock the assistant goes over all your running
objectives: where each one stands, what it changes when one drifts, and the decisions left to you, in one message. A
visibility publication that did not go out is taken up too (a corrected text when the cause is in the text). The choice
« the assistant takes it up with its strongest model » uses your deep tier for these turns only.

**What is left to code in a project (1.319.0).** Write or say « what is left to code in my-project? ». Add other questions to
the sentence and the assistant shows you the request first, for your approval. Your agent team reads the code of that repository without changing anything, and checks what the documents claim. When it has finished, the
assistant tells you what is missing, what costs you most first, what was only read in the documents, and what it advises to start with. The two-page
report is in the library. Your answer starts the work, nothing starts by itself. It takes one Claude Code session, and one such request at a time per project.

**The point of an objective, and its decisions (1.243.0).** Ask « fais le point sur l'objectif avocats »: the assistant
gives its state, the missions given for it, the team proposals waiting for you and the decisions taken (who, when). What
you decide on an objective (« pas de prix sur le site pour l'instant ») is noted, and an approved or refused team proposal
is noted by itself, so that you are not asked again.

You do not write the team's roles. Tell the assistant or Talia: *"compose the team to inventory the Talixio fleet and
run it from talixio-debian"*. You can add where to look or what already exists. After your approval, the team works in
three steps:
1. its **architect** proposes the roles, using the roles already installed as templates: what each one does, its
   commands, and its advised model and budget;
2. its **reviewer** checks the proposal: rights, cost, overlapping roles, useless roles, measurable result;
3. the proposal waits for you in **Agents → My team**, under *For you to decide*. You see each role, its instructions,
   the reviewer's verdict, and what keeps it from being applied if there is a problem.

**Approve the team** makes its roles (`team/…`) available at once, as a new version. **Refuse** changes nothing. A
proposal that has not been reviewed yet can only be approved with **Approve without review**. Then give the team the
work as a mission. To change the team (a missing role, two roles doing the same work, one that serves nothing), ask the
same way. The team's auditors may also propose it on their own.

A team role only uses commands already installed on the master. It brings no new right, folder or secret. It keeps the
secrets of the role it starts from only for the commands they share, and the card says so. *"Read me the team
proposal"* has the assistant read it to you. Approving stays your own act, on this page: no tool of the assistant can do
it.

This needs Talixio Agent Network 0.51.0 or later on the master.

### The team in figures, the reviewer tested, A/B trials
With Talixio Agent Network 0.53.0, the same section shows three things you read as figures:
- **The team in figures (30 days)**: per role and version, the missions, the share achieved, the retries (a mission
  given again after a failure), and the tokens and minutes a mission. The difficulty compares the tokens spent with the
  budget the proposal estimated ("harder than estimated", "easier than estimated"). The cost a mission and per team is
  an estimate in euros: each model's tokens at the price of what that model cost the team over 30 days (your prices,
  Settings → Models, and the euro-dollar rate). An asterisk marks a model without a known price.
- **A/B trials**: when you approve a new version of a role already in force, it does not replace the old one at once.
  Both run side by side on similar missions. You see their figures, then choose **Adopt the new version** or **Keep the
  version in force**. Three missions on each side are needed. Before that, the button reads **Adopt it now**.
- **The reviewer, tested**: **Run a drill** has the team file a proposal with a planted defect (a command too many, a
  role twice, instructions without a measure, an absurd budget) or none. The reviewer cannot tell it from a real one.
  It is never applied and does not show among the proposals to approve. Its score says how many defects the reviewer
  caught, how many it named, and its false alarms on clean proposals.
- **The auditors, tested**: **Run an auditor drill** has an auditor read the figures of a made-up branch. One agent to
  stop is planted in it (idle for hours, or failing again and again), or none. Its score says how many planted agents
  it caught, and how often it wanted to stop a healthy one.

## Your library as the team's memory
The team can read one folder of your library, so its agents start from what you already wrote (plans, notes, transcripts).
In Settings → My agent team, set a **token for the team to read the library** (32 characters or more) and the **folder**
to open (for example `/Talixio`; empty means the whole library). On the master, install the `assistant` pack and give its
command the same token (`ASSISTANT_LIBRARY_TOKEN`) and your assistant's address (`ASSISTANT_URL`). The team searches by
keywords and reads one file at a time; it sees only Internal content (a Confidential or Secret space's folder stays
closed), as stored: with pseudonymisation on, names stay masked. It writes nothing. The tab shows how many times it read
and when. Empty the token to close it at once.

### One token per agent or role
Under Agents → My team → *Your library, as the team's memory*, **Make its token** gives one agent or role of the
team its own token: its name, its folders (one per line) and its mode. *Reads at once* serves what it asks; *Asks for each
file* makes each file it has not read yet wait for your answer (a notification says who asks for what; **Allow for 7
days** or **Refuse**, in the same place; it counts in To handle); in that mode a search names the files but shows
none of their text until you allow them. The token is shown once: give it to that role on the
master as `ASSISTANT_LIBRARY_TOKEN`. Every request is in *Last reads*, with the agent, what it looked for and whether it
was served; **Revoke** closes a token at once. Whatever the grant, a Confidential or Secret space stays out, even inside
a folder you named.

## A development objective, by voice
Say or write « lance un objectif de dev sur le projet demo : ajouter l'export CSV, c'est fini quand les tests passent ».
The assistant asks your approval (by voice: said, then a touch on the screen), then gives the team's lead the objective:
it runs Claude Code sessions on one branch `fleet/<topic>-<date>`, at most three unless you say another number (six at
most), until the objective is met. With the pack's `CODE_OPEN_PR` setting (agent-network 0.42.0), each session opens or
updates the branch's pull request; merging stays yours. When the lead reports, a notification says it in a few sentences,
with the pull request. « Où en est l'objectif export ? » reads where it stands (and those sentences once it has ended,
the pull request shown below them), without a model; « arrête l'objectif export » stops it. The morning point lists it.
The objective is followed every two minutes while it runs, with one call to the team.

### Several at once, and who codes
Since 1.264.0, Agents → **New developments**, under the board, starts up to six in one go: for each, the
project, a short name, what to do and how to tell it is done. The chat does it too (« lance ces trois développements »),
with one approval that shows them all. Each works on its own branch: do not give two that change the same files. The team
runs a few at once (`CODE_MAX_PARALLEL` on its side) and the others wait their turn.

*Who codes* is chosen for each:
- **Claude Code** (the default): sessions on your plan.
- **Our own agent**: the team's `code/worker`, with the model you choose among the team's, at that model's price. The project's
  files go to that model's provider. It needs agent-network 0.64.0 or later, and the project marked `worker` in `CODE_PROJECTS`;
  otherwise the team says so and does not give the work to another.
- **Both, to compare**: the same work given to each, shown side by side; it counts for two.

The list gives each development's state, how long it worked, its pull request, what was asked and the report, and a **Stop**. The
tokens are what the whole team spent while it ran, Claude Code's sessions apart: to compare costs, run one at a time.

## The visibility objective (LinkedIn and your site)
Say or write « lance l'objectif visibilité » with your editorial line (who you speak to, about what, in which voice, what
never to say, your site's address) and your targets in figures (for example « 800 visitors a month by 18 March »). The
assistant asks your approval once, then works without asking: on Monday, Wednesday and Friday at 8:00 (three posts a week
by default, up to five) a LinkedIn post goes out, on Tuesday a site article (one a week by default, up to two). Each time,
one mission goes to the team's `publish/publisher` (agent-network's `publish` pack, which holds the LinkedIn token, the
site's secret, the cap a day and the journal). It takes the next text waiting in the library, in name order, in
`/Visibility/posts` or `/Visibility/articles` (made for you; another folder can be named), and publishes it as written
after its own checks; when none waits, it writes a new one on your line that does not repeat the recent titles. A
publication that did not go out (a cap, a token refused, a text that breaks a rule) is said at once. By default each
publication is first prepared and goes out 30 minutes later: a notification says what goes out and when, with the text;
say « annule la publication » to hold it (it never goes out, the next one follows). Give another delay when you start
the objective (0 to 120 minutes; 0 publishes at once). Every Monday a
notification gives the week: what went out, the totals, the texts still waiting, the visibility figures (Business
figures, when set) and your targets. « Où en est l'objectif
visibilité ? » says how many went out and the last one (the links shown below); « arrête l'objectif visibilité » stops
it. One visibility objective runs at a time. No model runs on the assistant's side; the team spends its own.

By voice you cannot dictate a long editorial line: put it in the library as `/Visibility/ligne-editoriale.md` (a name with
« ligne éditoriale » or « editorial line ») and say « la ligne éditoriale est dans la bibliothèque »: it is read from there.
A site article travels whole in one mission of the team, so it holds about 6 500 characters at most; a longer text waiting
is skipped and a notification names it, to be shortened and put back. While the team rehearses (`PUBLISH_DRY_RUN=1` on its
master), nothing goes out: each text is checked, a notification says it was a rehearsal, and the text stays waiting.

## Code sessions
With the team's `code` pack installed, **Code sessions** starts a Claude Code session on one of its projects: the
project's name (as in the pack's `CODE_PROJECTS`), the brief, and optionally a branch `fleet/…` to go on with. The team
runs it in a disposable container, on a branch `fleet/<topic>-<date>`, and pushes only that branch: merging stays yours.
The session shows in Agents (with the pack's board settings), with its brief, result, branch and cost. When it
needs a decision it asks you there, waits for your reply and goes on (1.252.0, see *Agents*). When it
has ended, its card there offers **Start a session on this branch**: write what comes next (your remarks after a review,
a next step) and a new session reads the branch's last commits and your brief, then pushes the branch again. This is how
the team replaces companion containers. In the chat: « have my team fix … in demo » (the assistant asks you first).
After a team update, « rebuild the session image » (or « run code-image ») has the team rebuild the image its
sessions run in; the assistant asks you first, and the team reports the image it built or the error.

## Sessions that stay open
Say it to Talia, or type it: « open a session on demo ». Your team opens a Claude Code session on that repository, and you talk to
it in the Claude app (tab Code), on your phone or your computer. Its link comes as a notice about half a minute later. Nothing asks
for your approval: your sentence is the go-ahead.

- **Several at once**, also on one project: « another session on demo », « a session on demo from the branch develop », « a session
  on demo named export », « a session on demo to add the total ». Each has its own branch `fleet/<name>` and its own conversation.
- **The name can be said loosely**: « anki » finds the one repository that holds it. When several do, you are asked which;
  when a letter differs, the project found is read back to you and waits for your yes.
- From a Confidential or Secret space, a forwarded message or during a meeting, the sentence opens nothing by itself.
- « **Which sessions are open?** » lists them with their links. « **Stop the session export** » (or « … export on demo ») pushes its
  work, then ends it. Opened again under the same name, it takes up its conversation.
- They also show in Agents, where you can answer them. Merging stays yours.
- Said in other words, the assistant understands too, and asks for your approval first.

What it takes, once: version 0.71.0 of the team, one Claude sign-in on the sessions machine (`sudo bash fleet-live-login.sh`), and
the repositories you open below. One line in the team's `CODE_PROJECTS` opens a whole account at once:
`mine=https://github.com/<you>/*|companion|pr=draft`; write a client's repository on a line of its own, with `client`: it is then never opened this way. A restart of the sessions machine ends
the sessions; ask for them again.

### Which repositories
Agents, **+ Git repository** (version 0.75.0 of the team): every repository the team's git tokens reach, on GitHub and GitLab.
Look for one by its name, then:

- **Open**: sessions may be opened on it. Each works on its own branch, and merging stays yours.
- **Close**: no new session. Those already open go on until you stop them.
- **A client's**: closed, and marked so. Opening it later asks you once more, since its code would go through your Claude account.

You can also say it: « add the repository cards », « close cards to sessions », « cards belongs to a client ». You approve first, on the screen.

- « Set in the team's own settings »: a line of `CODE_PROJECTS` refuses it, and only that line changes it.
- Opening a GitLab repository may use the token you gave for another project: the question says which. If it is your personal token, it can
  write to every branch: protect `main` in GitLab.
- A repository is missing? No token reaches it: give one in **Git access**, below the list.

### Give the team a git token
Agents, **+ Git repository**, then **Git access** (version 0.77.0 of the team): GitHub, GitLab, and the forges your team already knows.

1. **Give a token** or **Replace**, then **Make one**: the link opens the right page of the forge, and says what to tick. Give it a last day.
2. Paste it, type your Talixio password, **Try it and keep it**. The forge must accept it; otherwise the one before stays.

- The token goes straight to your agent team and stays on its machine. Talixio does not write it down and never shows it again.
- Never write a token in a conversation, nor say one: the assistant has no way to take it, and the conversation would keep it.
- **Remove** forgets it: the one in the team's own settings, if there is one, serves again. Then delete it at the forge too.
- « Ends on… »: make a new one before that day, or sessions can no longer send their work.
- « Only for the project… »: a token that the team's settings give one project; it is only changed there.
- A forge of your own is not in the list? Write one of its repositories in the team's `CODE_PROJECTS` first.

### Connect Google, for Gemini
Agents, **AI sign-ins** (version 0.90.0 of the team). Your Google plan (AI Pro or Ultra) can code too, through Google's own program.

1. **Connect Google**, then your Talixio password: it only confirms that it is you. You give Google's to Google alone, on its own page, at the next step. The first time takes a minute or two: Google's program comes to the team's machine.
2. **Open the page of Google**, sign in, copy the code it shows, paste it and press **Continue**. If a question comes next (which plan), type your answer. You have fifteen minutes, and each page gives one code: if it is refused, the form says why and starts again.

Then say « have Gemini add the total on demo », with the whole task: Gemini works alone, on its own branch, and you approve first. Follow it in Agents.

- On a personal plan, Google may keep, read and learn from what Gemini is shown. So only **public repositories** are given to it. The rule `gemini` on a project's
  line in the team's `CODE_PROJECTS` allows one more. A client's repository, or one that stays in Europe, is always refused.
- Better connect an account that holds nothing else you care about. While it works, a session holds a copy of the sign-in: your team looks for it in all that goes out,
  and lets nothing leave when it is there, but could not see one that was disguised.
- One account only: Google does not allow the plans of several people to be put together.
- Your plan has a quota. Past it, the session ends and says so; what it did is on its branch. No paid credit is used.
- **Disconnect** removes the sign-in from the team's machine, once no Gemini session runs. You can also remove Antigravity's access in your Google account.
- The code is only for this page. Never write it in a conversation.

**Claude** is on the same page: **Renew** when its sign-in has ended, with the same account as before. Its very first sign-in is made on the sessions machine.

## Models and routes
The same tab lists the team's **routes**: a route names several models in order of preference (for example a European
model first, then another provider). For each model: its region (Europe or outside Europe), the calls and tokens it took
today against its daily cap, and whether it is **at its daily cap** (then skipped). A route marked **Europe only** never
sends to a model outside Europe: if none is left, the call is refused. Routes and caps are set in the master's
configuration (`[routes.<name>]`, `max_calls_per_day`, `max_tokens_per_day`). In the chat, ask « which models does my
team use? »: the assistant reads the same list. This needs Talixio Agent Network 0.37.0 or later.

**Quota alerts.** When a model of the team reaches 80 % of its daily cap (calls or tokens), or the cap itself, the
assistant tells you, once a day and level, in your notifications: which model, how much it used, and that its routes go
to their next model. It checks every ten minutes; a model in several routes is said once.

## Limits
- The space you are in does not block these calls: what goes out is a mission you approved, or a yes or a no. In a
  Confidential space, the assistant does not give the team a mission (the team may use outside models).
- The badge counts the team's requests every two minutes.
