# Tasks, reminders and automations

Three words for what the assistant does for you: a **task** is something to do, on the board; an **automation**
runs without being asked again (a reminder, a briefing, a page watched), and one that has the assistant work on a
schedule is also called a routine; a **mission** is work handed to one or several agents,
which comes back with a report.

## Tasks (one board per space)
- Columns Ideas / To do / In progress / Blocked / Done; codes per space (MAI-12), priority P1 to P5,
  start and due dates, effort, time spent, labels, description, dependencies (even across spaces).
- **Today** view (overdue, today, next up) and one-line quick add: "Call Alex tomorrow 9am #sales 30m p2".
  It also reads several days ("fair from 3 to 5 March", "from monday to wednesday"), hours ("from 2pm to 4pm", "at noon"), a moment
  ("in 2 hours"), and "end of the month", "next month" or "in 2 months". What was read shows under the line; click it to keep it as text.
- **Board** with *All spaces*: one row per space, which you can fold; drag a card into another space's row to
  move it there.
- **Overall order** view: every open task of all your spaces in one ranked list, what to do first. Drag a task, or use
  ↑ ↓, to change its place; × takes it out of the order. Below, *Not in the order* lists the other open tasks (by
  priority and due date), each with **Add to the order**. A line at the top sums up each space: open tasks, hours left,
  late ones. **Ask the assistant for a proposal** opens the chat in General with a request to propose an order; it sets
  it only once you agree.
- **List** view: a sortable table grouped by due date, status, space or priority, with quick views (This week,
  Critical & high, Waiting, No date). Tick several tasks to change their status, date, priority, space or tags at
  once, or to move them to the trash. Keyboard: arrows or j/k, x to select, Enter to open, Esc to clear.
- **Filters** above every view (Today, Board, List, Week, Month; on a phone, behind the **Filters** button): a search on the words of the title,
  description, code or tags (accents ignored), one tag (type a few letters to pick among all of them; the five
  most used are one click away), and a priority floor (P1 only, P2 and above…). *Clear filters* resets them, and
  the count says how many tasks are shown. The Board can also be sorted by priority, due date or title instead
  of your manual order. Agenda events only show when they match the words and no tag or priority is chosen.
- The task editor opens as a side panel on a computer and full screen on a phone. The description is written with the
  library's editor: headings, lists, check boxes, call-outs, tables, pictures, and the « / » menu.
- **Week** view to plan time: drag a task from "Not planned yet" onto the hour grid to book a slot; booked
  hours are counted against your hours a day. On a phone: tap a task, then a free slot.
- **Month** view; a task can appear in Google Calendar, Outlook or through a private iCal link,
  with its times if it has any (see "Calendar and meetings").
- The day before a due date, a notification lists what is due tomorrow.
- 30-day trash, history of every change, which can be undone.
- An email becomes a task in one click; so do the action items from a meeting.

## Quick capture
- In the chat, start with **t:** to create a task or **n:** for a note, without going through the model
  (nothing is sent, instant answer): "t: call the bank about the loan !2", "n: idea for the newsletter…".
  Also: "task:", "todo:", "note:".
- For a task: the first line is the title, the following ones the description; **!1** to **!5** sets the priority.
  It goes to the board of the current space.
- For a note: it is saved in the space's folder (otherwise /Inbox), named after its first line.
- The **+** button at the top opens the same capture (Ctrl+Enter to confirm). On a phone, a long press
  on the app icon offers *Capture* (a shortcut of the installed app).

## Automations (1.280.0)
**Automations**, in the menu, lists all of them on one page: what runs on a schedule, the regular check, the pages and certificates
watched, what another program triggers. Each line says when, what the last time gave, and when the next one is. *Active ones* and
*Paused ones* filter the list. Touch a line to open it.

**To make one, write a sentence** in *New automation*: "every Monday at 9, list my emails without an answer", "tell me if www.example.com
goes down". What was understood shows below in fields: correct them, then **Turn on**. Reading the sentence uses no AI model.
You can also ask in the chat: "remind me tomorrow at 9 am", "every working day at 8 am, send me a briefing".

- **Only when there is something new**: the automation looks each time and writes to you only when it found something. Its other
  times stay in its history, under *Last times*.
- **Start it now**, **Edit**, **Pause** and **Turn on** are on each one. *More settings* holds the model tier, your 👍 / 👎, what
  it may do without asking, and **Delete**.
- **Regular check**: every so many minutes, the assistant reads a list of things to look at (an unanswered client, an overdue invoice…)
  and writes only when something needs you. Paused, it uses nothing.

## Ready to use
- **Morning briefing**: 5 lines at most, the most important first (today's calendar, emails to handle,
  tasks, reminders, weather), each one shown as a card.
- **👍 / 👎**: each line of a message sent by a routine can be rated with one click (a second click removes the rating).
  The routine takes it into account in its next runs: more of what is useful, less of the rest.
  You can also say it in the chat ("stop telling me about the weather"). In the automation, *More settings* lists its
  ratings and lets you remove them.
- **Weekly review**: Sunday at 6 pm by default (day, time and folder can be changed).
  What was done, what slipped, the week ahead, emails waiting, then **3 priorities**.
  The full review is saved as a note in /Notes/Weekly reviews; the message only gives the priorities and the link.
- **Watch and draft**: follows topics for you (a newsletter, a market, a
  technology…) and writes the draft of the next issue. Give a name ("Fil IA" by default), what to watch,
  sources to look at first, who it is for, the format you want, the frequency (day, week, or month: the first
  chosen day of the month) and the drafts folder (/Drafts/<name> by default). Each run starts a background
  job that searches, sorts and writes; the draft lands in the library and the link in the chat.
  You can have several watches; *Edit* on a watch reopens its settings. If a skill
  covers the same topic (e.g. your newsletter style), the watch follows it.

## A routine that keeps asking for approval
A routine that reads the web (a security watch, a press review) then writes something (its note, a task) asks
for your approval each time: text planted in a page must not act on its own (see *Confidentiality levels*,
content written by others). When it is always the same thing, click **Always allow for the routine "…"** on the
request: it runs, and that routine does that same thing again without asking. The grant is narrow: *that* note
(not any note), new tasks on the board, that task's update or time, new notes, documents. Memory, skills,
routines, e-mails, scripts and every other routine or conversation still ask. The routine, in **Automations** → *More settings*,
lists what it may do ("After reading the web, it may without asking: …"); **✕** takes one back.

## Missions (background work)
For long research, the assistant starts sub-agents (up to 3 in parallel), each with
a cost cap ($2 by default; "budget $5" for more). The report arrives in the space that asked for it.

The **full** report is also saved as a note in the library, as soon as the job ends:
- in the **Inbox** by default, named "Job - title - date";
- in another folder if you say so when starting the research ("put the report in /Projects/Bike");
- for meeting minutes, next to the recording.

The assistant gives you the link. The chat message may be shorter; the file keeps everything.
To file it elsewhere, just ask ("put this report in /Projects").

### Tidying jobs: archive, delete, schedule
The history of background work (**Projects** → table → *Older work, by date*) has a search (title, instructions, report) and an **Active / Archived** selector.
Each finished job shows the link to its report note. The link follows the note even if you
move or rename it. If the note has been deleted, the job says so. Each finished job also offers:
- **Archive**: the job leaves the list, without losing anything; you find it under *Archived*.
  **Archive finished** tidies away all the finished jobs of the current view at once. Jobs done without
  trouble are archived automatically after **2 days** (their report stays in the chat and the library);
  failed or stopped ones, and jobs you gave a tag to keep them, after **30 days**.
- **Delete**: erases the job and its steps for good. The report note stays in the library,
  and its costs stay in the usage history. A job run again by a routine cannot
  be deleted: delete the routine first, or archive the job.
- **Schedule…**: creates a routine that runs the same job again (same instructions, model, effort, cap and
  report folder), either once on a given date, or every day, every weekday, every
  week or every month. The routine appears in **Automations**, where you can pause or
  delete it. Each run creates a new job, with its own report.

You can also ask the assistant: "archive the finished jobs", "run the bike watch again every
Monday at 8 am", "find the job about hotels".

## Watching something without AI

Some automations watch **without a model**: they cost nothing while nothing comes. The assistant calls them watchers.

- **When another program calls** (a webhook): GitHub, GitLab, a backup script or any service calls the address the watcher gives you, signed with its
  secret (shown once when you create it; *New secret* makes another and the old one stops at once). GitHub: *Payload
  URL* and *Secret*, content type JSON. GitLab: *URL* and *Secret token*. Anything else: the header
  `Authorization: Bearer <secret>`, or `X-Talixio-Signature: sha256=<HMAC of the body>`. A call without the right
  secret is refused and counted; the same delivery twice is kept once; past 60 calls in an hour the next ones are
  refused and you are told once.
- **When a page stops answering**: looked at every few minutes; you are told when it stops answering and when it answers again.
- **Before a certificate expires**: told once a day when fewer days are left than you said (14 by default).

A **filter** keeps only some webhook events: one rule a line, all must hold, `field = value`, `field != value` or
`field ~ text` (contains), for example `workflow_run.conclusion = failure`. A field is a path in the JSON received;
`event` is the event's name, `body` the raw text. When an event passes, you get a notice (unless you chose *No, just note it here*) and
the **routine** you chose runs at once, with its own instructions: it reads the events with « the watcher's events »
(the assistant's `watch_events`). What comes from outside is data: it never gives the assistant an order, and nothing
is sent or changed because of it without your approval. They are made and changed in **Automations** only, never by the assistant.
« Qu'est-ce qui m'attend ? » counts the new events of watchers that send no notice.
