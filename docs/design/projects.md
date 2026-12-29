# Projects (1.279.0)

One conversation that steers every agent (the owner's words: « un fil de discussion où je peux piloter tous les agents »). First of
four lots of the redesign of *Automate*; the mock-up was accepted on 2026-12-26.

## Decisions
- The menu group is **Delegate**: Projects, Automations, Agents (Pilotage before 1.287.0, `pilotage.md`). Apps goes to *Work*. Two red
  counts in the rail since 1.326.0, asked by the owner: To handle's, and the agents that wait for an answer beside Projects.
- One vocabulary: project, mission, agent, automation. A new engine feeds this list; it adds no tab and no word.
- States: `wait` (question), `read`, `bad` (stuck), `work`, `done`, `stop`. Always an icon and a word.
- No pause: no engine can hold a mission, so only *Stop* is offered, asked twice.
- Never one yes for several requests: approvals stay one by one.
- A step, a cost or a cap is shown only when the engine gives it. Nothing is estimated except a session's cost, and it says so.

- **Clean up** (1.282.0): off the list is a mark (`mission_marks.aside`), not a deletion. Only what is finished and read; in one go, never a
  session still open. A mission that moves after the mark is back by itself.
- A session's title is the first thing asked that says what the work is (`MissionWords.php`, no model); its first words when none does.

- **It speaks first** (1.285.0, `MissionNews.php`, by the worker every 30 s): a mission that starts to wait, ends or gets stuck. Written by the
  app, no model. Only the title, the state, the link and the document: what an agent wrote is not put in the assistant's mouth, since the
  conversation is read by the model afterwards. One message while the person says nothing (`meta.replaces`), nothing between a message
  and its answer. A mission started from this conversation already brings its report there: it is not said twice. Folded in the
  conversation since 1.326.0; *where everything stands* is a view of its own, never in the thread.
- **One conversation per project** (1.285.0): a space of the same kind, `_projects-<hash of the name>`, made when the project is opened. The page's
  own conversation is told everything, a project's what belongs to it. A project talked about stays in the list without missions.

- **The morning point** (1.302.0, `MorningPoint`): pushed once a day at `TALIXIO_MORNING_AT`, after the quiet hours, never more than three
  hours late. Numbers only, no model. It stands for the agents' notices the night held when they go to the same channels
  (`HeldNotices::takeAs`): one ring, not two; security and the system's still ring. « Alone » = since 19:00 the evening before: missions
  ended well, the assistant's own answers (`predictions` sent), merges. The page shows it until noon (`484-morning.js`), never in a project's conversation.

- **What I cannot do yet** (1.305.0): `gaps.md`; folded under where everything stands (`483-gaps.js`).

- **Work is given whole** (1.304.0, `Goals::ALONE`). Seen on real sessions: the one told how far to go, and to keep its questions for the end, worked for hours;
  those sent one step at a time waited between each. So the proposed answer, the resumed objective and the opened session say the same words. They change
  how an agent asks, never what it may do. *Let it go on alone…* (`abAlone`) only writes them in the reply box: the person sends.

- **A question is written for the person** (1.308.0, `PlainAsk`). Seen on real sessions: a setting's name to confirm, « nothing to do » recommended among internal numbers, « your six
  answers » without the questions, a report shown as a question. One reading (`Pilot::decideBoard`, `asks`), one card, every display. The model writes, the code refuses: technical words
  (`TECHNICAL`), plain words that hide what the agent says of a deletion or a payment (`GRAVE`), a list it cannot show whole. The agent receives the words the person read, never others the model wrote.
  A key names its question (`2A`), so a card left on a screen never answers the next one.
- **What is technical and can be undone goes back** (`Pilot::settles`, on at the start). Only to a session of the agent team (its own branch, its own container), L1 to L3, nothing `sensitive`
  in the question nor in what it recommends, five a day per session, within the daily cap. The text is fixed (`PlainAsk::SETTLE`): whatever an agent wrote, all it can obtain is « do
  what you recommend, nothing that cannot be undone ».

- **What the code holds in it** (security review of 1.308.0). Every paragraph that asks, offers a choice, recommends or announces what comes next is weighed, in the turn and in the message before it, not only the last question. « The rest is technical »
  goes back with the person's answers only where the session might settle it by itself; otherwise the card is refused as incomplete. Plain words must speak of the same thing as the agent (a deletion, money, going
  online, an access, a merge, a message, a move of data, a contract), each family for itself. A choice that does one of these is never marked « recommended ». Advice that disagrees with itself is none. An answer
  names the question it was read for (`seq`, and the step when read aloud). `SETTLE` says that it is no approval to merge.
- **Several questions are a form** (1.310.0, `PlainAsk::form`, `fill`, `web/app/385-ask-form.js`, `FormCard` on Android). The card says every question left (one choice, `many`, or words), with what is ticked
  beforehand; the answers go back as letters and words, checked against the questions kept on the server, in one message. An answer given meanwhile elsewhere makes the form refuse to send. A voice, and
  an app older than this, keep one question at a time. A single question with one choice stays a touch.
- **A question written in the text is asked too** (1.326.0, `PlainAsk::closing`). Seen on a real session: a mockup, then « shall I code it? » as its last line, read as a report, and nothing to touch. The questions a turn
  ends on are taken word for word when the reading is off, failed, saw none or was refused: « yes » and « no » where they answer it (`OPEN` says where not), else one's own words; several make a form. The same refusals hold
  for technical words; a deletion, a payment or a release said elsewhere in the message does not hide the question, it narrows its answer (`further` weighs the whole message and
  the one before): no « yes » by a touch nor aloud, one's own words, sent with what they do not allow (`narrow`, `NARROW`), or *Ask for it again, in full* (`IN_FULL`). The paragraph of the question and the one before it are quoted above
  it word for word (`around`), or the card says that the message says more: « does that suit you? » means them. The summary goes above the question too (`context`), never in it. Nothing is recommended and nothing is learnt from the answer (`bare`), and nothing is ever sent alone from it. « Anything else? » is no question.
- **What is to be looked at is in the question** (1.311.0, `AgentFiles::toLookAt`, `web/app/386-ask-look.js`, `Looks.kt`). The files a session sent since the person's last words are named to the model as F1, F2…; it
  only says which question is about which (`shows`). The code draws: a picture full screen, a short text through the same Markdown as the thread, anything that may run a script (SVG, HTML) in the reader only.
  Each has its own answer, none given beforehand. The file's hash is kept with the question: changed since, it cannot be approved. `PlainAsk::toLookAt` keeps such a question for the person: never settled,
  never answered alone by a level nor by an objective. `toSee` closes the same doors as soon as a file was sent since their last words, whatever the words: a screenshot sent as a proof costs a question too many.
  For an objective (`toSeeFirst`), a file sent by a message that asks nothing is that proof; anything else gives `met: false`, and `GoalMerge` asks no merge. A confirmed rule counts only when its text speaks
  of what is looked at. Changed since: the card only offers to see it again, for the voice too. The same name keeps its file number, so its hash is in the address (`v`): a page left open would show the older one.
- **What there is to decide is on the card** (1.316.0, `web/app/387-ask-see.js`, `ToDecide.kt`). A reworded question dropped the message it came from: « do you approve the whole list? », and no list. `points` is the
  model's: the list in everyday words, whole or not at all. `see` is the code's: the message says more than the card, and `PlainAsk::material` gives it with the files sent, read when the button is touched. `context` is the reading's summary, which a reworded question also dropped: asked by the owner on the same day (« it lacks the context »). When the model says
  that what is to approve is nowhere (`missing`), `Pilot::claims` has the session send it (`SHOW`, a fixed text that approves nothing), whatever the level: once a day, not when it sent a file, within the limits
  of what goes back by itself. The person then gets the question in any case, and what is missing is never approved alone. The points are not read aloud, so they never count as having named a deletion (`hides`), and one
  that does it takes the advice away (`advisable`).
- **« What does it want? » is about what is in front of the person** (1.321.0, `InFront`). Seen on a phone: a message open, « what does it want? », and an assistant that asked which one. The apps send what is open
  (`about`: `question:<session>` or `approval:<id>`), looked up among what this conversation may speak of, and only while it waits. Read back without a model when its card is in everyday words; otherwise the model gets the
  whole message as data (the turn is untrusted). A sentence on another subject takes nothing from the screen. A name bent by the transcription is matched for reading only: an answer still needs the name itself, or the question read.
- **What is left to the person is asked** (1.321.0, `PlainAsk::LEFT`). « What is left is yours: open the request, then merge it » holds no question mark, so it passed for a report. The assistant's reading comes first; these words
  count only for a turn it has not read. What the message says of a deletion or a payment is weighed as for any question.
- **An open session gets an objective** (1.288.0, `Goals::follow`). The sessions of the agent team have no listener here, so no command can check:
  the assistant judges from the answer, and says « reached » only when it shows a proof for each part (`Pilot::goalResume`, `met`, at 0.7 at
  least). Without a reading it sends nothing and tells the person. The limits of every objective hold: levels, what always stays theirs, the
  daily cap, the plan's share; plus 20 rounds and a day. Given from the page or by talking (`goal_follow`, approved first).
  Opening a session with what must be true at the end (`team_session_open`, `done`) does both with one approval: the objective waits for its
  session's first report (`Goals::opening`), half an hour at most.
  With an objective, a spoken yes is not enough (class B). What waits for the person stays theirs until they answer: a turn they did not
  start (the team's wake-up, a notice of type `woken`) changes nothing to it.

- **A second pair of eyes** (1.291.0, `GoalReview`): « reached » opens one session more at the agent team, from the branch of the first
  (`reviewing`, one hour at most). It gets the objective, what must be true, and the last answer as data; it is asked to change nothing (a rule
  given to the model: what it would write stays on its own branch). Its last line is a verdict. Remarks go back once, as data; no verdict, no
  session or no branch ends the objective on the assistant's reading, and says so: a review never holds the work, and never passes for one that
  was made. The reviewer is no mission, nobody answers it, and it is closed once read. One review for each objective: a session more is spent.
- **To the merge** (1.292.0, `GoalMerge`): reviewed, and only in a repository where the person turned merging on, the session is told to ask for
  its merge (`merging`, an hour and a half at most). The agent team decides, as for any merge. Without the review, nothing is asked from here. The
  session is told not to ask before. Production is never started; *Check what is installed* gives the session one more objective, looking only.
- **What the others do** (1.291.0, `AgentHub::others`): each report of a team session brings back the other open ones of its project: title,
  branch, at work or waiting. Never what they answered: a session does not speak to another through the board.

- **Said sent, not here** (1.313.0, `AgentFiles::announced`): a session's files come before its answer, so an answer that says a file was sent, with none since the person's last words, gets a notice in the thread. The cause is Claude Code's own `SendUserFile`, which reaches the Claude app alone; my agent team (0.95.0) copies what it sends to here.
- **What the agents make** (1.290.0, `AgentFiles`): `/Agents/<project>/Captures`, `Pages`, `Documents`, words that are the same in both languages.
  No date in the name: a name is a document, its versions carry the dates. The project is the one the person filed the session in, or its
  folder. A file from the team's machines has the origin `session`: outside writing for what reads it, its page scripted in the sandbox.
  A file of a mission (`team`) never runs scripts.

- **Steered by a sentence** (1.301.0, `MissionTalk`, called by `QuickAnswers`, no model): « where are we? » and « answer <name>: … », typed or
  said, in the French or English a person uses. The bare « where are we? » is taken only here and aloud in the general conversation:
  elsewhere it is about what was being said. What an agent asks is quoted there, short and between « », as Talia already did when she reads
  a question; the news still never quotes it: the page shows the question itself under the news (`pjNews`).
  A short answer (« A », « yes », a place) is kept to the turn last said in a conversation (`Missions::told`, `turn`); a request to approve is pinned to
  its turn too. Titles come from a machine's report: with a project of the same name, both are named and nothing is sent. These messages carry `trust`.
- **The person's words go without an approval** when they name the agent themselves, as when they type on its card. Not from an e-mail, a
  scheduled task or a relayed message, not while other people's words are at hand, not from a conversation above Internal, not aloud when
  `agent_answer` was made stricter: the model then asks first (`mission_answer`). A name that fits two agents sends nothing. A permission is
  never given by a sentence. The name is looked for before the answer to a question read aloud, so that « answer X » never goes to Y.
- **« Yes, that suits me » with the question on the screen** (1.326.0, `QuickAnswers::answerOnScreen`, `TaliaQuestions::assent`). The app says which question it shows (`about`) and which turn of it (`about_turn`); a plain yes or no
  then goes as the person's words, without an approval. Everything else goes to the model and asks first: another sentence, an app that sends no turn, driving, other people's words at hand, a request just read back, `agent_answer`
  made stricter. A « yes » is sent only when the card says all that it decides (`PlainAsk::whole`): not a question in technical words, a list not shown, a narrowed one, nor a turn not read yet that speaks
  of what the person always decides. It is taken for the assistant's when her last message was said within two minutes, or asks something within the hour (`otherTalk`), unless that message was this question's card or an answer just sent.
  A turn that changed sends nothing and says so; several questions are read one after the other; a permission is never given that way.
- **All at once** (1.315.0, `AllAlone`): « let all my agents go on alone », or the button under where everything stands, gives each open session the words of
  *Let it go on alone…*, as the person's, with the guards above. They answer no question (`plain`: nothing is learnt). A permission, something to
  look at (`toSee`), a question on what the person always decides (`Pilot::sensitive`) and a form already begun get nothing and are named; the page
  lists only those it goes to (`may`). These words never count as seeing a mockup sent before them (`PlainAsk::lastWord`). An objective already works this way and is not told.
- ***Speak*** (`web/app/486-projects-voice.js`) is Talia's own ear and voice, with this conversation as the space: no second voice engine.

## One conversation per agent (1.326.0)
Chosen by the owner on 2026-12-29 among three mock-ups. What was wrong: state, news and talk in one thread; words written to an agent while thinking of another; a stopped
session that seemed to have received a message; commands taken for things to do.
- **Its conversation is the one of Agents**, lent to the page (`481-projects-agent.js` moves `#ab-detail`, as the chat's thread is moved): one conversation of a session, one way to answer.
- **The count is the list's** (`Missions::waiting`, `missions_wait` in the status): the number in the menu is the number of dots. Computed at each status: 8 ms with 200 sessions.
- **Answered means it no longer waits**, even before the session read it (`MissionSources::sessions`, `pending`): the dot goes with the answer, not at the session's next turn.
- **Opening is not answering**: a question stays counted until it is answered or put away with *Nothing to answer*. A report is read by opening it.
- **No box for a session that reads nothing**: *Reopen and go on*, or a new session.
- What an agent wrote stays text; code blocks are folded and said to need nothing. A numbered list made of questions is never shown as choices (`abOptions`).
- Drafts are kept per session, on the page only; the last event seen, per device.

## How it is made
- `src/Automation/MissionSources.php`: one method per engine (jobs, roles, objectives, sessions, developments, team, visibility),
  read only. `Missions.php`: the list, the words, the marks (`mission_marks`: project, read), what the person decides, sent to
  the engine. `MissionTools.php`: what the assistant reads and does there (`missions`, `mission_stop`, `mission_project`).
- What ended before the page was first opened is not « to read » (`missions.since`).
- The conversation is a space (`spaces.kind = projects`, slug `_projects`) made at first use, in no list, that cannot be renamed, moved or
  deleted. Its level follows the profession's until something is said in it. The tool only tells it missions of spaces it may read.
- `web/app/492-projects.js`: the page borrows the chat's thread, requests and message box (`pjEnter`, `pjLeave`), so there is one
  conversation engine. The space one comes from is not forgotten (`switchSpace(…, { passing: true })`).
- The address says what is open: `#projects`, `#projects/p/<project>`, either with `/talk` or `/table`, `#projects/m/<id>` (an agent's conversation when it has one, else its pane),
  `#projects/m/<id>/details` (the pane beside it).
- On a phone, Tasks keeps its place in the bottom bar and Projects is in *More*.

## Differences with the mock-up
- The pane says « It is good » whatever the mission, not a sentence per kind.
- The history of background work keeps its page (`#jobs`), a link under the table.
- *Change the rights* leads to the page of the agents' rights (1.284.0, `agent-rules.md`): the rules hold for every project, not one.
