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

## Files (preview)

- **Files** gets the new look: a bar along the top with the folder path, search, the layout switch, **View** and
  **New**; the folder tree in a column on the left (the button at the far left shows or hides it); each file with a
  coloured badge for its type (PDF, DOC, XLS, IMG…), its size, date and a **⋯** menu that is always shown. **Download**
  is now in that menu.
- A file opens in the middle of the window over a darkened page (the whole screen on a phone); **Escape** or the cross
  closes it. A Markdown note opens as a page at a comfortable reading width, in the new type, and **Edit** edits it as
  before.
- Uploading, renaming, moving and deleting work as before, with the same confirmations.
