# Director knowledge: from agent exchanges to knowledge

Status: levels 1-2 shipped in 1.44.0; level 3 (rules) and the hierarchy (§4) in 1.46.0; the sources of an answer and the latest word (§4.1) in 1.278.0. Scheduled in `relay-retirement.md` §4.

## 1. Why

The assistant is becoming the director of the user's coding agents. It should plan, prioritise,
answer for the user, and decide what each agent does next. To do that it must *know* the agents
and their projects, not only see their last message. Today it has three things:

- the agent board (`AgentHub`): raw events per session (`agent_events`), word for word;
- the board autonomy (`Pilot`): the user's priorities and rules, scored predictions, and
  precedents found by word overlap;
- Mind: beliefs about the user, which board scores feed as `pattern` observations (source `agents`).

What is missing is the step between raw data and decisions. Nothing summarises a session once it
is over, so the board forgets what a project is about. Nothing groups the user's answers by topic
or project, and nothing deduces a rule from answers that keep repeating. Nothing ranks what
should weigh more when two sources disagree. The owner asked for this in his own words
(2026-11-18): *"from the raw data that we have from the exchanges, summarize them. Produce
hierarchy on decisions, on order, classify the different data, so that it becomes knowledge and
not just information."*

## 2. The owner's decisions (2026-11-18)

- **Retire the orchestrator data.** The relay's Journal and Passes are not migrated; they are
  deleted with `conductor.json`.
- **Retire the status file.** `pilot-status.md` and `GET /api/pilot/status.md` go away, and
  `Pilot` stops calling `Conductor` (S1 in the retirement plan).
- **Keep the history as knowledge, not as an archive.** The relay's per-agent threads and its
  decision log are turned into this layer's digests and decisions. No Markdown dump is kept.

## 3. Four levels

Each level is built from the one below it and keeps a link back to its evidence, the same way
Mind beliefs keep their observations.

| Level | What | Built from | When |
|---|---|---|---|
| 0. Raw | `agent_events`, `agent_commands` | the hook | as it happens (exists) |
| 1. Decisions | one row per answer given to an agent: question, answer, **who** (you / assistant / rule), project, level L1-L5, topic | `learnBoard`, `command()`, the relay's `decisions` (migrated once) | at each answer, no model needed |
| 1. Digests | a session's work summarised: goal, what was done, choices made, what is still open | the events since the last digest (fast model) | when a session ends, or after 30 min idle with ≥ 6 new events |
| 2. Dossiers | one per project (machine + folder): what it is, where it stands, recent work, open questions, the rules that apply | its digests and decisions (fast model) | after a new digest, at most once a day per project |
| 3. Rules | rules **deduced** from repeated decisions, e.g. "on this project, always run the tests before a commit" | the user's own decisions (standard model); the code keeps a rule only with ≥ 3 of them as evidence | after 10 new decisions of the user, or weekly with ≥ 3 new, in a worker tick with no other model call |

Topics are a small fixed list so they stay comparable: `scope`, `design`, `code`, `tests`,
`git`, `deploy`, `data`, `dependencies`, `docs`, `other`. A decision gets its topic from the board
model's JSON, which already returns a level. One more field costs nothing.

## 4. The decision hierarchy

When the board (or the assistant in chat) decides for an agent, the sources are ranked. A higher
rank wins on conflict, and the prompt says so:

1. **The user's own rules** (`Pilot` rules, typed by the user).
2. **Confirmed deduced rules** (level 3, accepted by the user), project-specific before global.
3. **Established patterns**: Mind beliefs at confidence ≥ 0.55 with source `agents`.
4. **Precedents**: the user's past decisions on a similar question, same project first, newest
   first. A decision taken *by the user* beats one taken by the assistant and later accepted.
5. **The model's judgement**, with an honest confidence.

`limits()` keeps the last word. Kept levels (L4, L5), the sensitive-words list, the daily cap, and
answers carrying a command the agent did not offer can never be sent alone, whatever the
hierarchy says.

`boardPrompt` gives the sources in this order, each labelled with its rank ("Rank 1" … "Rank 5"). It also adds the
project's dossier as context, before the ranked sources; the user's priorities stay a separate list (what matters
most), not a rank. As shipped (1.46.0), rank 3 is Mind's whole section on the user, not only the `agents` beliefs.

### 4.1 The latest word, and where an answer comes from (1.278.0)

The ranking alone had a fault: an order given to an agent (« that project is over, drop it ») was only a precedent, rank 4,
while the priority it cancelled stayed in a list with no date. `Sources` (`src/Coding/Sources.php`) now gathers all that is
weighed, each with an id for the prompt, a lasting `ref`, and a date:

- **The user's latest words** (`Knowledge::words`: the last 15 within 30 days, any project) come before the ranks. When they drop
  something older, that line no longer counts, whatever its rank. A line typed in *Autonomy* is dated when it appears; one from before
  1.278.0 has no date and counts as older.
- The model says which words set which line aside. **The code accepts it only when they are the user's and newer than the line.** It is kept in
  `pilot.json` (`dropped`), since the words themselves leave the prompt with time. Nothing is deleted: the user forgets or keeps.
- A session's first prompt is not among those words: another agent may have written it.
- The model cites the ids an answer rests on; the card shows them, with *Forget*. Forgetting acts where the source lives (the list,
  the learned rule, the belief, the decision) and removes the undecided proposals that cited it: their turns are read again.

### 4.2 One answer teaches (1.300.0)

Rules waited for three answers that repeat, and even a confirmed one left L4 on « ask ». Questions of product, business and values rarely come back in the
same words, so the user was asked again and again (« levels 4 and 5 must learn », 2026-12-27). `Lessons` (`src/Coding/Lessons.php`):

- **On trial.** Each of the user's answers at L4 to L6 gives at most one rule, for its project. It is a source of the next proposals (kind `trial`, id `E1`), after the ranks.
  An answer that cites one, at any place, is never sent alone, at any level.
  The level is the one the assistant read, or the agent's card. The first pass reads the answers of the last 60 days.
- **Confirmed** when the user presses *Send this answer* on a proposal that cites it first: the card shows the rule and says so, and the button names it with the
  turn. The same words typed, spoken or reported by a machine do not confirm it: the user may not have seen the rule. *Confirm* on the page does it too.
- **Alone.** With `by_rule` on (off at first: *Autonomy*, or `by_rule` in the agents' rights), a confirmed rule cited first answers an L4 question and says so. Every
  other limit holds (`limits()`, the confidence, the daily cap, the sensitive words over the whole message), plus words on money, access, end users and what cannot be taken back (`RESERVED`; a list of words
  is never complete). The rule itself must come from L4: the highest level of the answers behind it, none unknown. So a rule confirmed before 1.300.0 acts only if it does too.
- **A level in words.** « Niveau : métier » is the L4 of the agents' five-level ladder, the one the owner lets a rule answer. It is a floor: a question on direction or prices
  that the assistant reads as L5 stays L5.
- **L5 and L6 never.** A rule drawn there only helps to propose. The owner's choice, 2026-12-27 (his « level 5 », the values, is L6 here).
- **Withdrawn** by a later answer the other way (the model says so, the code checks the order and the project), or when what it sent was wrong.
- **All projects** only by the user, one rule at a time: nothing goes from one client's project to another by itself.

Limits: what a machine reports as typed there can put a rule on trial, and the model may lean on it without citing it: a level already on « tell » may then send. A long message that names a push or a deletion in passing is still left to the user.

## 5. Safety rules (non-negotiable)

- **Agent text never makes a rule.** Agent messages are untrusted. Rules are deduced only from the
  user's own answers (`by = you`). The agent's question can give the topic, but it cannot add
  weight. An agent that writes "the user always wants X" changes nothing.
- **Deduced rules are proposals.** They are shown in Pilotage → Agents with their evidence (the
  decisions behind them), with *Confirm*, *Edit* and *Reject*. Only confirmed ones reach rank 2;
  one on trial (§4.2) is given apart, as not certain.
  A rejected rule is not proposed again (same as Mind's `forget`).
- **Digests and dossiers are data.** They are summaries of untrusted text. In every prompt they sit
  between markers, like the agent's message in `boardPrompt`. When the assistant reads them from
  chat, it marks the turn untrusted (`untrustedSource`), the same as `agents_list`.
- **Confidentiality.** A project folder is internal by default. The rule first planned here (no digest
  for a session whose folder lies inside a confidential space folder) cannot hold: an agent's folder is
  on the user's machine, not in a space. Since 1.44.0 the user has a **Stop learning** switch per
  project instead. It forgets what was learned from the project, and then no digest, dossier or
  decision is kept for it. Its sessions keep their raw events on the board only.
- **Forgetting.** Forgetting a session on the board also forgets its digests. A project's dossier
  can be cleared. Decisions keep only the question and the answer, never the full thread.

## 6. Storage

SQLite, next to the board's tables (`AgentHub` constructor style, `CREATE TABLE IF NOT EXISTS`):

- `fk_decisions(id, ts, project, session, level, topic, question, answer, by, source)`;
  `source` is `board`, `chat` or `relay`.
- `fk_digests(id, project, session, ts_from, ts_to, last_event, text)`.
- `fk_projects(key, machine, cwd, title, dossier, updated)`; `key` = `machine:cwd`.
- `fk_rules(id, project, topic, text, status, evidence, created, decided)`; `status` is
  `proposed`, `confirmed` or `rejected`, and `evidence` is a JSON list of decision ids. `project` is empty for a rule
  that applies to all projects. A proposal that looks like a known or rejected rule of the same scope (most words in
  common) is dropped.

`Pilot::precedents()` reads `fk_decisions` instead of the relay's `decisions()` and the
predictions in `pilot.json`. The predictions keep their own job, which is scoring the autonomy
per level.

## 7. Where it shows

- **Pilotage → Agents**, a new "What I know" section with:
  - projects, each with its dossier and latest digests;
  - proposed rules waiting for a decision;
  - the decision log, filterable by project, topic and who.
- **Chat**, through the tool `agents_knowledge(project?, topic?)`. It returns the dossier, the
  confirmed rules and recent decisions, marked untrusted. Planning questions ("what should the
  agents do next?") use it with the user's priorities.
- **The Director** (later): directives that start agent work read the dossier of their project
  first.

## 8. Not decided yet

- Whether a dossier feeds the library (searchable with the KB) or stays in Pilotage only. It is
  proposed to stay in Pilotage until the owner says otherwise.
- G8 in the retirement plan: whether claude.ai cloud sessions can report to the board. This needs
  a test on a real cloud session.
