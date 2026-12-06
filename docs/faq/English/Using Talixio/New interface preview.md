# The new interface, in preview

Talixio's interface is being redrawn, one part at a time. While the work goes on, the current interface stays the
default; the new one can be tried on a single browser.

## Turning the preview on and off

- **On:** open the app's address with `?ui=next` before the `#`, for example
  `https://assistant.example.com/?ui=next#chat` (or `…/fred/?ui=next#chat` for an assistant under a folder).
- **Off:** the same with `?ui=old`, for example `https://assistant.example.com/?ui=old#chat`.
- The choice is remembered by this browser, for this assistant only: the next visits keep it without the `?ui=`
  part. Other browsers, other devices and other people are not affected. Clearing the browser's site data turns it off.
- The installed app follows the browser it was installed from: open the address once in that browser with `?ui=next`
  or `?ui=old`.

## What changes for now

- The type is **Geist**, and the colours are the new palette (neutral greys, the teal of the « T. » logo), in light and
  dark, with each space's colour kept.
- A clearer focus ring when you move with the keyboard, and the arrow keys move within menus, tab rows and lists.
- **The controls are redrawn (1.74.0):** buttons (square corners, the main action in teal, quiet actions without a
  border), text fields and lists with a clearer border, tick boxes, the view switches (Today, Board, List…), the tabs
  (underlined), cards, counters and status badges, tables, menus (account, spaces, More), dialogs on a darker
  backdrop, and the messages that confirm an action, now in the bottom right corner with an icon.
- Text is a little smaller (14 px instead of 15 px), on the new interface's type scale.
- **Escape** closes an open menu or dialog, and the keyboard goes back to the button that opened it.
- The pages themselves keep their layout: their arrangement changes one by one in the next versions.
- Nothing is loaded from outside your server: the font and the icons are part of the app.

## The menu on the left and the bar at the bottom (1.75.0)

- **On a computer**, the menu on the left lists every page in groups: *Notifications* at the top, then *Work* (Chat,
  Tasks, Files, People, Mail), *Automate* (Automations, Pilotage, Apps) and *Assistant* (Memory, Privacy, Usage,
  Settings). The space switch sits under the assistant's name; your account stays at the bottom. The button next to the
  name still folds the menu down to its icons, and the choice is remembered.
- **On a tablet or a narrow window** (761 to 1279 pixels wide), the menu shows its icons only; hover one to see its name.
- **On a phone**, a bar at the bottom holds five entries: Chat, Tasks, Notifications, Files and **More**. More opens
  everything else (Automations, Activity, Pilotage, Apps, Mail, People, Memory, Privacy, Settings, Sign out).

## Also new for everyone

- The app icon, the browser tab icon and the notification badge are the new « T. » on a teal square.

## Search everywhere (⌘K) and « + New »

- **Search:** press **⌘K** (Mac) or **Ctrl+K** (Windows, Linux), or click **Search** at the top of the menu on the
  left. Type a few letters to find a page, a space's conversation, a settings section or something to create; the
  arrow keys move, **Enter** opens, **Escape** closes. On a phone, **More → Search** opens it full screen.
- **« + New »**, just above, creates a message, a task, a note, a contact or a space, or uploads files. It opens the
  usual form, which saves nothing until you confirm there; a new note, as in Files, is created empty in the *Notes*
  folder and opened for you to write. On a phone it is **More → New**.

## The chat

- The conversation reads as one column in the middle of the screen. Your messages sit on a light grey background; the
  assistant's answers are plain text, without a frame.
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

## Files (preview)

- **Files** gets the new look: a bar along the top with the folder path, search, the layout switch, **View** and
  **New**; the folder tree in a column on the left (the button at the far left shows or hides it); each file with a
  coloured badge for its type (PDF, DOC, XLS, IMG…), its size, date and a **⋯** menu that is always shown. **Download**
  is now in that menu.
- A file opens in the middle of the window over a darkened page (the whole screen on a phone); **Escape** or the cross
  closes it. A Markdown note opens as a page at a comfortable reading width, in the new type, and **Edit** edits it as
  before.
- Uploading, renaming, moving and deleting work as before, with the same confirmations.

## To handle (preview)

- **To handle** is a new page, first in the sidebar and the third tab of the bar at the bottom of a phone. It gathers
  what waits for you, in every space: the approvals the assistant asks for, the agents' questions (an agent asking for
  permission or waiting for your answer), the mail to answer or to do, and your unread notifications. Its badge is the
  total of all of them.
- Tabs sort them: **Everything**, **Approvals**, **Agent questions**, **Mail** and **Notifications**, each with its
  count. The arrow keys move from one tab to the next.
- Each line has the same buttons as where it comes from: **Approve**, **Reject** or **Always allow** for an approval;
  **Allow**, **Deny** or **Reply** for an agent; **Done**, **→ Task** or **Prepare a reply** for a mail; **Mark as
  read** for a notification. Clicking its title opens it where it comes from: the chat, the session in Pilotage, the
  Mail page or the notification's link.
- The Notifications and Mail pages are unchanged; the links at the bottom of the page open them, with Pilotage. On a
  screen, Notifications stays in the sidebar under To handle (its badge is part of To handle's); on a phone it moves
  into **More**.
- When nothing waits, the page says so, with a link to all your notifications.
