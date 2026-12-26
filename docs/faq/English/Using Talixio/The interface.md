# The interface

Since 1.87.0 Talixio opens in its new interface: the Geist type, the new palette, a sidebar in groups, « To handle »,
search everywhere (⌘K) and every page redrawn, as described below. Since 1.88.0 it is the only one: there is no other
interface to choose, in the settings or in the address.

- A browser that had kept another choice forgets it at its next visit, and an old address or bookmark that chose an
  interface opens as usual.
- The installed app opens in this interface too.

## The look

- The type is **Geist**, and the colours are the new palette (neutral greys, the teal of the logo), in light and
  dark, with each space's colour kept.
- A clearer focus ring when you move with the keyboard, and the arrow keys move within menus, tab rows and lists.
- **The controls are redrawn (1.74.0):** buttons (square corners, the main action in teal, quiet actions without a
  border), text fields and lists with a clearer border, tick boxes, the view switches (Today, Board, List…), the tabs
  (underlined), cards, counters and status badges, tables, menus (account, spaces, More), dialogs on a darker
  backdrop, and the messages that confirm an action, now in the bottom right corner with an icon.
- Text is a little smaller (14 px instead of 15 px), on the new interface's type scale.
- **Escape** closes an open menu or dialog, and the keyboard goes back to the button that opened it.
- Nothing is loaded from outside your server: the font and the icons are part of the app.

## Today (1.236.0)

The *Today* page, first in the menu (in *More* on a phone), says where things stand in one look:

- **Waiting for you**: the three oldest requests, approved or rejected right there, and the count of the others.
- **Your agents, live**: every agent at work (coding sessions, the assistant's missions, my agent team) and what it is
  doing. Touch one to open it. The page reads itself again every 20 seconds.
- **Your day**: late tasks, events and today's tasks. The circle ticks a task; *Undo* puts it back.
- **Today's numbers**: tasks done, agents at work, the share of the Claude plan, the day's spending, files others changed
  that you have not opened. Each number opens its page.
- Tick *Open the assistant on this page* at the bottom to land on it each time, on this device only.

## The menu on the left and the bar at the bottom (1.75.0)

- **On a computer**, the menu on the left lists every page in groups: *Today*, *To handle* and *Notifications* at the top, then
  *Work* (Chat, Tasks, Files, People, Mail, Apps), *Delegate* (Projects, Automations, Pilotage) and *Assistant* (Memory, Privacy, Usage,
  Settings). The space switch sits under the assistant's name; your account stays at the bottom. The button next to the
  name still folds the menu down to its icons, and the choice is remembered.
- **On a tablet or a narrow window** (761 to 1279 pixels wide), the menu shows its icons only; hover one to see its name.
- **On a phone**, a bar at the bottom holds five entries: Chat, Tasks, To handle, Files and **More**. More opens
  everything else (Search, New, Projects, Automations, Activity and costs, Pilotage, Apps, Mail to handle, Notifications, People,
  Memory, Privacy, Settings, Sign out).

## Also new for everyone

- The logo is a **speech bubble with a T** on a teal square (since 1.101.0; before, a « T. »). It is the app icon, the
  browser tab icon, the notification badge, the mark at the top of the menu and in an empty chat. An app already
  installed may keep the old icon until the phone refreshes it: if it does, remove the app and install it again.

## Search everywhere (⌘K) and « + New »

- **Search:** press **⌘K** (Mac) or **Ctrl+K** (Windows, Linux), or click **Search** at the top of the menu on the
  left. Type a few letters to find a page, a space's conversation, a settings section or something to create; the
  arrow keys move, **Enter** opens, **Escape** closes. On a phone, **More → Search** opens it full screen.
  Background work is listed under that name, as in its page (typing « missions » still finds it).
- **« + New »**, just above, creates a message, a task, a note, a contact or a space, or uploads files. It opens the
  usual form, which saves nothing until you confirm there; a new note, as in Files, is created empty in the *Notes*
  folder and opened for you to write. On a phone it is **More → New**.

## The chat

- The conversation reads as one column in the middle of the screen. Your messages sit on a light grey background; the
  assistant's answers are plain text, without a frame, and show while they are being written. A conversation opens on its
  last 60 messages; *Show earlier messages*, at the top, brings the others.
- The box where you write is a card at the bottom: you type on top, and the buttons sit underneath it: the paper clip
  (attach a file) on the left; Dictate, Record a voice note or a meeting, and Send on the right.
- An action waiting for your approval shows « Waiting for approval », what the assistant wants to do, and **Show the
  details** to read everything before you choose. **Approve** is the coloured button; on a phone it comes first and
  spans the card.
- Technical details (the model and the size of an answer, the request's number) are hidden in this view.
- On a phone, the welcome screen's suggestions fit the screen, and every button is large enough for a finger.

## The Tasks page

- **One bar:** the title, the views as tabs (Today, Board, List, Week, Month, Overall order), then Changes, Trash and
  **New task** on the right. Below it: the space, the search and **Filters**, which shows the tag and priority
  filters when you need them.
- **Board:** the cards are plain, P1 in red and P2 in amber; Blocked is no longer red. When the columns do not fit (a
  narrow window, a tablet), the whole board slides sideways in one piece and each column snaps into place; on a phone
  you see one column at a time with the next one peeking.
- **Today:** flat sections with a round box to tick a task done, and the agenda in a card on the right (under the list
  on a narrower screen).
- **On a phone**, every button, box and field of the page, the task editor and the move sheet is at least 44 pixels,
  and a task's details never start a line with a « · ».

## Files

- **Files** gets the new look: a bar along the top with the folder path, search, the layout switch, **View** and
  **New**; the folder tree in a column on the left (the button at the far left shows or hides it); each file with a
  coloured badge for its type (PDF, DOC, XLS, IMG…), its size, date and a **⋯** menu that is always shown. **Download**
  is now in that menu.
- A file opens in the middle of the window over a darkened page (the whole screen on a phone); **Escape**, the cross or
  a click on the darkened page closes it (that click does nothing else on the page behind). A Markdown note opens as a page at a comfortable reading width, in the new type, and **Edit** edits it as
  before.
- Uploading, renaming, moving and deleting work as before, with the same confirmations.

## Apps, the sign-in screen and the assistant's mark

- **Apps** shows your apps as cards: an icon, the name, what the app does, **what it reads** (a site, a folder, your
  tasks, your calendar…) and its space. An app that waits for your approval says so with a hand and a dimmed icon.
  **Add an app from a file** and **Ask the assistant for app ideas** are in the bar at the top; the examples are cards
  with a **Try** button.
- An app you open fills the whole page under a bar with the back arrow, its name and space, and its actions: **Change
  in the chat**, **Share**, **Submit to the store** and **Delete** (icons only on a narrower screen). An app that waits
  for your approval shows a card with what it will read, its code (folded) and **Approve**; approving it now runs it
  straight away.
- The **sign-in screen** has the logo and the new look as soon as it shows.
- In the chat, the logo sits beside each of the assistant's answers, on a computer or a tablet.

## People and Mail

- **People** is a list with a card beside it. The bar along the top shows how many people there are and **New
  contact**. Each person is a row with their initials, name, address, company and last exchange. Click a row and
  their card opens on the right: **Ask** (a question about them in the chat), **Edit**, **Write an email**, their
  details, what the assistant knows about them, and their recent emails, documents and conversations. The form shows
  only when you press **Edit** or **New contact**. On a wide screen the first person opens by itself.
- **Mail** works the same way: the emails sorted into groups (To answer, To do, To read, Low priority), each a row
  with the sender, the time, the subject and the summary. Click one to see it on the right, change its group, and
  **Prepare a reply**, mark it **Done** or **Make it a task**. **Check now** is at the top right; **show handled**
  brings back the emails already dealt with.
- When there is nothing to show (no mailbox, sorting off, nothing waiting, no one found) the page says so and offers
  the next step, such as **Connect a mailbox**.
- On a phone, the card or the email takes the whole screen; the arrow at the top left brings you back to the list.

## Settings, Memory, Privacy and Usage

- **One menu for the four pages:** Settings, Memory, Privacy and Usage share the same menu, beside the page on a wide
  screen and as a bar above it on a narrower one. It lists the four pages; the one you are on is open on its sections,
  each with a word on its state (« 2 points to review », « 4 files »…). The bar along the top says where you are
  (« Settings › Essentials »).
- **What moved in the menu:** *Search and documents* (Settings › Library and memory) and *Learning* now show under
  **Memory**; *Sign-in and permissions* (Settings › Security) under **Privacy**; *Budget limits* (Settings › Model and
  budget) under **Usage**. They open the same settings as before, nothing is lost or reset.
- **Privacy and Usage** keep every block on one page; a section of the menu takes you to it, and the menu follows as
  you scroll.
- **Settings:** each setting is a row, its name and help on the left and its box on the right. **Save** floats at the
  bottom when something changed, as before.
- **Settings › Essentials › Appearance** now has:
  - **Show technical details:** model names, setting names and markers, for whoever runs the server. Remembered on
    this device.

## Automations and Background work

- **Routines** is called **Automations**, and **Missions** is called **Background work**; the pages and their
  addresses stay the same. Since 1.279.0, background work is followed in **Projects**; its history opens under the table there.
- **Automations** has two tabs. **On a schedule** (with the number of automations) shows the ready-to-use templates
  (Morning briefing, Weekly review, Watch and draft) three across, then **Your automations**, one per line with its
  state, **Planned** or **Paused**, and its buttons. **Periodic checks**, until now under Usage, is the second tab:
  its settings, **Check now** and the latest checks. **Ask in the chat** in the bar opens the chat, ready to type.
- **Background work**: a short sentence says how many jobs run at once and their cost cap. **Archive finished** is in
  the bar; the search has its icon. Each job shows its state with an icon and its cost against its cap, with a bar
  that turns red when the cap is reached; a job stopped by its cap offers **Continue** in its line. Run again,
  Archive and Delete are in the job's details.
- When a page is empty, one message says what it is for and offers **Ask in the chat**.
- On a phone, the tabs take a second line of the bar, and every button and field is at least 44 pixels.

## To handle

- **To handle** is a new page, first in the sidebar and the third tab of the bar at the bottom of a phone. It gathers
  what waits for you, in every space: the approvals the assistant asks for, the agents' questions (an agent asking for
  permission or waiting for your answer), the mail to answer or to do, and your unread notifications. Its badge is the
  total of all of them.
- **Several at once** (1.235.0): with two requests or more, *Approve them together…* shows the list of what will be done, then
  approves only those, in order, and stops at the first failure. Commands, money and installs are approved one by one.
- Tabs sort them: **Everything**, **Approvals**, **Agent questions**, **Mail** and **Notifications**, each with its
  count. The arrow keys move from one tab to the next.
- Each line has the same buttons as where it comes from: **Approve**, **Reject** or **Always allow** for an approval;
  **Allow**, **Deny** or **Reply** for an agent; **Done**, **→ Task** or **Prepare a reply** for a mail; **Mark as
  read** for a notification. Clicking its title opens it where it comes from: the chat, the session in Pilotage, the
  Mail page or the notification's link.
- **An agent's question** (1.238.0) is answered there, and in *Today*: when the agent offers options, each is a button and
  the one it recommends is marked; one touch sends it. **Another answer** or **Reply** opens a box in the line itself. If the
  agent has moved on since the page was read, nothing is sent and the page says so.
- The Notifications and Mail pages are unchanged; the links at the bottom of the page open them, with Pilotage. On a
  screen, Notifications stays in the sidebar under To handle (its badge is part of To handle's); on a phone it moves
  into **More**.
- When nothing waits, the page says so, with a link to all your notifications.

## Pilotage

- **One bar:** the title and the tabs side by side, in a new order: **Agents**, **Objectives**, **Roles**, **Knowledge
  base** (« Knowledge » on a phone). The tab you are on is underlined.
- **Agents:** the toolbar keeps **New session**, **Objectives** and **Connect a machine**; **Autonomy**, **What I know**,
  **Notify me** and **Permissions** are now in the settings menu behind the sliders button on the right (**Escape** or
  a click outside closes it). The sessions are listed on the left, grouped as before (needs you, working, calm), and
  the one you open shows beside the list; on a phone it covers the screen, and the arrow brings you back.
- **Objectives** (« Worksites » before 1.165.0): those on a repository first, then those without one; each of these is
  a card with its priority (P1 to P3), its progress and its cost; its workers are listed underneath, each with its
  status. The arrow folds or unfolds them.
- **Roles:** the specializations are cards, two by two; a role you pick is highlighted and its detail shows on the
  right on a wide screen (under the cards otherwise).
- **Knowledge base:** one card with the three counts.
- Everything works as before: the same buttons, settings and confirmations.

## Keyboard, screen readers and small screens

- **Skip to content:** the first press of **Tab** on a page shows **Skip to content**; **Enter** takes you past the
  menu, straight to the page.
- The menu marks the page you are on for screen readers, and the page itself is named after it (« Tasks »,
  « Pilotage »…), with a main heading of that name that screen readers find first (nothing changes on screen). On a
  phone, when the page lives in **More**, More is highlighted.
- Every button, link and field shows a ring when the keyboard reaches it, the search box of ⌘K included.
- A file opened in **Files** takes the keyboard: **Tab** goes round its buttons without leaving it, and **Escape**
  closes it and brings you back to the file in the list.
- The sign-in page puts the keyboard in the password field, so you can type it straight away.
- The text and the edges of the fields are readable in light and dark (Privacy's labels and letters included), and on a
  phone the buttons and fields of Notifications, Memory, Privacy, Usage and Settings are at least 44 pixels high,
  Settings' section tabs included.
- Zoomed in to 200 % on a laptop, the chat keeps room for the conversation when an approval is waiting: the approval
  takes a fifth of the window and scrolls on its own.
- The dates under the Usage chart stay within the chart; one too long for its place ends with « … », and pointing at
  it shows the whole date.
- When your system asks for reduced motion, nothing in the new interface slides or fades.
