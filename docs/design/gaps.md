# What the assistant cannot do yet (1.305.0)

The person should not have to ask elsewhere for what their assistant lacks. A request that cannot be met is noted, then prepared.

- **Noting** (`Gaps::note`, the tool `gap_note`). The model says only what was missing; the request is the person's own last message, read by the server,
  so that a page or a mail cannot write a request in their name. The same want asked again counts, it is not doubled. Writing in this list
  is the tool's only effect: it asks for no approval.
- **« Clean »**: noted by the person's hand, with no one else's words read in the turn, at the Internal level. Only a clean request can start
  by itself. The others are shown with what was missing, and wait for a touch.
- **Preparing** (`Gaps::prepare`) opens a session of the agent team on the repository the person chose, with an objective when they can be followed. Its
  task labels the request as the person's words or data, forbids widening a right, and forbids any of the person's words, names or machines in what it writes: the
  repository may be public. A session merges, installs and deploys no more than any other: its rules are the agent team's.
- **Several repositories** (1.318.0). The person chooses them once, in Projects or by a typed sentence (`choose`, whole names only). The session of the first
  one is told of the others; an `ALSO <repository>: …` line in its answer opens one there (`Gaps::spread`), once for a want, only among those chosen, never for
  a confidential or dropped one. That line is an agent's word: it goes on one line, labelled as data. The touch on « Prepare it » covers these sessions.
  `gap_work` keeps every session, so that none of them merges by itself, even once replaced.
  A want is read again before each opening: taken off meanwhile, nothing more leaves. With « by itself » on, these sessions count in the five a week.
  A session that stopped short and is still open is given its objective again; otherwise a new one gets the whole task, with what the first one said.
- **By itself** is off by default (`TALIXIO_IMPROVE_AUTO`): one at a time, five a week, six hours after a session that would not open. One whose session
  failed or was stopped is not tried again alone.
- **By a sentence** (`Gaps::parse`): « learn to do it » after a request. Typed, it opens the session: the words are the approval. Said aloud, only
  where the voice may open a session; otherwise it is noted.
- A request from a space above Internal is never sent to a session, nor quoted in another conversation: it is counted, and read in Projects. Its words
  go when its space is deleted.
- **Never merged by itself** (`GoalMerge::allowed`, `Gaps::prepares`), even in a repository where the agents may merge: this changes the assistant itself, so the
  person looks first. The session is told not to ask for it either.
- A request of several lines is never « clean »: it is often a pasted mail.

**A pasted error or log** (`Trouble`): recognised without a model. The turn is marked as holding other people's words, so nothing in the log can
make a tool act alone, nor make a request « clean ». Only the failing lines are pointed out, fenced.
