# The library (your documents)

## The page at a glance
- **One slim line at the top**: the path of the open folder (each part is clickable), the search, **⋮** (what you can do
  with this folder, and how the list is sorted) and **＋ New** (upload, new note, new folder). On a phone the search is a
  magnifier that opens over the line; the list starts right under it.
- **The list is a table**: *Name*, *Type*, *Size*, *Modified*, *By* (who last changed the file: you, the assistant, a
  routine…). **Click a column title to sort**, click again to reverse; the choice is remembered on this device. Folders stay on top.
  On a phone, the sort is in **⋮ → Sort by**.
- **Select several files**: tick the boxes (the box in the header selects them all), **Shift-click** a second file to
  select the range, **Ctrl/Cmd-click** to add one, or on a phone tap a file's icon. The line at the top becomes the
  selection bar: **Move to…**, **Download zip**, **Delete** (asks once more). Esc or ✕ clears the selection.
  Dragging one of the selected files to a folder moves them all.
- **Folders in a selection**: tick a folder's box (or Ctrl/Cmd-click it): the bar offers **Download zip** and **Move to…**
  for the folders and their content. To delete a folder, use its own ⋮ menu.
- **Everything below** (View → Show): lists every file under the current folder in one list, with its folder under the name.
- **Favourites and recent files** (at the top of the tree): *Pin to the tree* in a folder's ⋮ menu, or *Add to the
  favourites* in a file's ⋯ menu, puts it there; ✕ removes it. Under them, the last five files you opened. Since
  1.93.0 both lists are kept on the server, so they follow you from one device to another.
  A folder's **Modified** date is that of its newest file.
- **Preview pane** (button next to the layout icons, computer only): a click on a file shows its thumbnail, details and
  a text excerpt on the right instead of opening it; a double click (or Enter) opens it. Open, Full screen and Download are in the pane.
- **Previews load nothing from outside** (since 1.35.35): a saved web page or an email shown in the library displays
  without its pictures and styles hosted elsewhere, so that opening it does not tell their sender you read it.
- **A file's ⋯ menu** (or a right click): *Open*, *Edit*, *Full screen*, *Open in a new tab* (the browser shows the
  file on its own), *Versions* (the file opens with its earlier contents unfolded), *Add to the favourites*, *Rename*,
  *Move to…*, *Duplicate* (a copy beside it, under a free name), *Download*, *Share…*, *Delete*.
- **Navigating like an explorer**: at the left of the path, **Folder tree** shows or hides the tree (hidden by default on a
  narrow window), **Back** and **Up one folder**. **Right click** a file, a folder or the empty list for the same actions
  as ⋮. Keys: **Ctrl/Cmd+A** select all, **Delete**, **F2** rename, **arrows** move, **Enter** open, **Alt+←** back,
  **Alt+↑** or **Backspace** up.
- **Details / Compact list / Tiles** (the three icons next to View): the table, one thin line per file, or a grid
  with thumbnails. Everything else (selection, sorting, filters) works the same; the choice is remembered.
- **View** (next to ⋮): sort, **group** (by type or by date) and **filter** by type, date or state (shared by link,
  unreadable or being read, with a suggested place). The list follows as you click; an active filter shows as a chip on
  the toolbar (✕ removes it), a filter belongs to the folder where you set it, and the grouping is remembered.
- At the bottom: how many folders and files are shown and their size, and the state of the indexing.

## Open files: tabs and full screen
Since 1.92.0, every file you open gets a **tab** above the list, next to a **Library** tab. Click a tab to go back
to that file, ✕ to close it. A file you are editing keeps its changes when you switch tabs (a dot marks it); closing
it asks a second click, so nothing is lost by mistake. Unsaved changes stay in this browser window only: they are
never sent anywhere before you save (a Markdown page saves itself as you type, see *Notes* below). The list of open tabs (not their content) is remembered on this device.

The **Full screen** button (top right of an open file), or the **F** key, gives the file the whole window, for
every kind of file. Since 1.106.0 the document gets the screen: the action buttons, the path, *Masked data* and the
versions wait outside full screen, and one thin bar stays on top with the file's name, the assistant, **Exit full
screen** and the close button. On a computer the tabs stay above it, a Markdown file shows its **outline** on the left
(click a heading to go to it) and a thin bar at the bottom shows the type, the number of words and the
confidentiality level; on a phone the tabs and that bottom bar go too. **Ctrl/Cmd+S** saves, **Esc** leaves full
screen. In the library, F opens the selected file in full screen.

A Word, Excel or PowerPoint file being edited with Collabora (1.103.0) gets the whole screen in full screen: the
library's tabs and bars give way to the editor's own, and only a thin bar stays on top with **Exit full screen**. Esc
does not leave there, because the editor keeps the keyboard: use that button.

## Open a file by its name: Ctrl+P
**Ctrl+P** (Cmd+P on a Mac), anywhere in the app, opens a search box over the page. Your recent files come first;
type a few letters of a name and the files whose name matches show, then those that contain the words; **Enter**
opens the one highlighted, in a tab. The last line, *New file "…"*, creates a file with the name you typed.

## New file
*＋ New → New file…* (or *New file here* in a folder's menu, or the palette's *New file…*) asks for a **kind**, a
**name** and a **folder**: a **note** (Markdown), a **table** (CSV, opened as a table), a **text**, or a note
**drafted by the assistant** (say what it should contain; the request goes to the assistant in the conversation of
the space you are in, and the note is made from its answer, for you to read and change). The file opens in full
screen, ready to write. *New note* is still there for a quick note.
When Collabora Online is set up, the kinds also include a blank **Word document**, **Excel spreadsheet** and
**PowerPoint presentation**: it opens in the document editor (see below). A name already taken gets a free one.

## Filter a table
The box above a table (a CSV file) keeps the rows that have every word you type. It can also ask one column:
- `city:paris`: the word is in that column; `city=paris`: it is the whole cell; `city!=paris`: it is not; `city:` alone: the cell is empty.
- `amount>100`, `amount<=80`, `date>=2027-01-31` (or `31/01/2027`): numbers and dates are compared.
- `city=paris|lyon`: one or the other; `-lyon`: the rows without this word; `"rue haute"`: the words together.
- A column goes by its header, in quotes when it has spaces (`"sale date":2027`), or by its letter (`B>100`).

## The assistant beside a file
The **✦** button at the top of an open file opens the assistant on its right. Ask about the file ("summarise it",
"what does it say about the deadline?", "write a paragraph on the budget"): it reads the file as last saved and
answers under your question. **Copy** puts the answer in the clipboard; **Insert at the end** adds it at the end of a
note or a text you can edit (not a table): the file then has unsaved changes, so you can read them and save, or not (a Markdown
page saves itself: Ctrl+Z takes it back).
Each file keeps its own questions while the page is open; the questions and answers are also kept in the
conversation of the space you are in, like any message.

When the assistant needs your approval to act (run a command, save a file…), the request shows **in the panel**,
under its answer, with **Approve** and **Reject**: you stay on the file (1.105.0). It is also in the chat and in *To
handle*; deciding in one place is enough.

On a Word, Excel or PowerPoint file, ask it to fill or change the file ("create the repayment table in this
workbook"): it writes **a new version of the same file** rather than a new file (the previous content stays in
*Versions*), and the reader shows the new version as soon as it is saved. Since 1.106.1 this also holds when its
command waits for your approval: once approved, the command runs and the changed file is saved as the new version
(before, the change stayed in the assistant's sandbox). Save what you typed in the editor before asking: the new
version replaces what is open.

### Let the assistant change the file
In a note, a text or a table you can edit, write what to change ("shorten the introduction", "put the dates in the
format 12/03/2027", "add a column for the price") and press **Change** (or Ctrl+Enter) instead of **Ask**. The
assistant reads the file as it is in the editor, unsaved changes included, and gives it back changed. Its changes
are listed one by one, with the line they start on: the removed lines in red, the added ones in green, the words that
differ marked. **Accept** or **Refuse** each one, then **Apply the accepted changes**; **Accept all** applies them all
at once and **Refuse all** sets the proposal aside. The accepted changes go into the editor: nothing is saved until you
press **Save**, which keeps the previous version in the file's history as usual (a Markdown page saves them itself). If you typed in the file after asking,
the proposal is not applied: ask again. A change is not kept in the conversation. It follows the same rules as any
question to the assistant: the model of the space, the budget, the masking of personal data, and the level of the
file's folder (a file of a Secret space's folder opened from General only goes to a model Secret allows).

A Markdown page shows these changes in its own text, not in the list: see *Notes* below.

## The same file in several windows or devices
You can open a file in several windows or on several devices (your computer and your phone, two tabs) at the same time.
Under the file's name, the reader then says where else it is open (« Also open on Firefox on Linux »), and whether you
are changing it there (« editing »). It also says when the file was **changed elsewhere** since you opened it: saved
from another window, changed by the assistant, in the document editor or through a share. If you have not changed it
yourself, **Reload** shows the new version.

A new version written by **the assistant** (a command you approved, beside the file or in the chat) shows **by itself**
in the open file, within about twenty seconds, on the **Edit** tab too, in the text editor and in the Word, Excel or
PowerPoint editor, with the word « The assistant saved a new version of this file ». If you have typed something you
have not saved yet, it waits: the reader says so, and **Reload** shows the assistant's version (what you typed since
your last save is then dropped); in the text editor, **Save** merges both as below.

A **Markdown page** needs none of this: the text saved elsewhere comes in by itself, and what both sides changed is merged;
you are asked only when both changed the same lines.

In the other files, if you have unsaved changes, nothing is lost: when you press **Save**, your version and the other one are **merged**.
Changes made in different places are all kept and put in the editor, for you to check before saving again. Where both
changed the same lines, you choose which version wins there (**Keep my version there** or **Keep the other version
there**); everything else from both is kept. **Cancel** leaves your text as it was, unsaved. This works for notes,
texts and tables; Word, Excel and PowerPoint files are shared live in the document editor (below).

## PDF files: reading, annotating, commenting
A PDF opens in a reader inside its tab (or in full screen). The bar above the pages has:
- the **thumbnails** button (the pages on the left; click one to go there), the page number (type one to jump) and
  **zoom** (−, the percentage to fit the width again, +);
- **Find in the document**: the words are marked in the pages; Enter or the arrows go to the next or previous match,
  Shift+Enter goes back;
- the tools to annotate: **Select text**, **Highlight**, **Note** and **Draw**, and the colour (yellow, green,
  blue, pink, red);
- the **comments** button, with their count, which opens the list of annotations on the right, page by page.

To **highlight**, select text (with the Highlight tool, or with Select text then *Highlight* or *Comment* in the
small menu that appears). A **note** is a pin: click where it goes and write it. **Draw** with the mouse, a pen or a
finger; each stroke is kept as you lift it. Click an annotation to open its **thread**: comment and reply
(Ctrl+Enter sends), change its colour, **Resolve** it (resolved ones are hidden from the list unless you tick *Show
resolved*), or delete it. The pencil beside a comment edits it (**Save**, or Ctrl+Enter; Esc cancels); it is then
marked *edited*. In the **Comments** panel, the bin beside each annotation (shown when the pointer is over it, always on
a touch screen) deletes it with its comments, after a second click.

A highlight's text in strange characters (`W□DORUV…`) usually comes from the PDF itself: its font has no table from its
glyphs to letters, so the text it gives is not readable, and **Find** does not find it either. The highlight and its
comments work all the same.

Annotations are kept **beside the file, not in it**: the PDF is not changed, and downloading it gives the original.
They belong to that exact version of the file: when a new version arrives, the list says how many annotations stay on
an older version. Someone whose level only lets them read the file sees the annotations without changing them. The
reader is only loaded when a PDF is opened; if it cannot start, the page images are shown as before.

### Organising the pages of a PDF
**Pages** in the reader's bar shows a card per page. On each card: **Turn left** and **Turn right**, **Move earlier**
and **Move later** (or drag the card where it goes), and **Remove this page**. **Add a PDF from the library** (type
part of its name) or **From this computer** adds the pages of another PDF at the end. Nothing changes until you click
**Save as a new version**: the file then gets the new content, and the earlier one stays in its **versions** (restore
it there if needed). The new content is read and indexed again, so search and the assistant see the new pages.

The annotations follow their pages: a page moved or turned keeps them (turned with it), a removed page's annotations
stay on the earlier version. Tick **Write the annotations into the pages** to draw them into the PDF instead
(highlights, drawings, notes, each thread kept as a note of the PDF that any PDF reader shows): they are then no longer
kept beside the file, and the earlier version keeps them. Resolved annotations are not written. The pages added from
another PDF bring none of its annotations. A protected (encrypted) PDF cannot be changed this way. Pages is only there
for someone whose level lets them change the file.

## Word, Excel and PowerPoint in the app (Collabora Online)
When your server has **Collabora Online** (on a Docker server, turned on in the admin page → **Services**; or
set its address in **Settings → Documents → Collabora Online address**), a Word, Excel, PowerPoint or OpenDocument file
opens on an **Edit** tab: the document editor, inside the reader, with its own menus. Its changes are saved by the
editor itself (and when you close it); each save is a **new version** of the file, the earlier one kept in its
**versions**, and the new content is read and indexed again so that search and the assistant see it. **Full screen**
gives it the whole window. The other tabs (**View**, **Pages**, **Text only**) stay as before.

In a folder you can only read, the tab is called **Document** and the file opens read only. If the editor cannot open
the file, the tab says why, with **Show the preview** to see the usual read-only preview.

Collabora reads each file you open in it: a Collabora on your server (the Docker one) keeps the file there; to install
one, see *Administration / Editing documents with Collabora*. One at
another address is an **outside request**: the level decides (a confidential or secret space refuses it, and so does a file of
such a space's folder opened from another space; the Europe lock applies), and it is written in the journal of outside requests. The editor receives a key valid for
this one file for four hours, never your password.

Opened in several windows or devices at once, the document is edited together, live: each window appears in the
editor under your name and its device (« You (Firefox on Linux) »).

## Adding documents
- **＋ New → Upload** or drag and drop on the Library page, into the open folder.
- Attachments from the chat, Telegram or Signal go to `/Inbox`;
  recordings go to `/Meetings`.
- On Android: **Share → Talixio** from any app. The app then asks *"2 shared files: add them?"* with their names:
  nothing reaches `/Inbox` or your message before you tap **Add**. A share posted by another website is refused.

## Filing
- The app suggests a folder and a clear name for each new document in `/Inbox`
  ("scan_0012.pdf → /Admin/Invoices/EDF invoice 2026-10.pdf"): *File it*, *Change…* or *File them all*.
  It learns from how you file. Settings → *Library and memory* → *Documents* → *Filing new documents (Inbox)*: suggest, file
  the obvious ones, or off. The same tab switches the reading of images and scanned PDFs on or off; the model that does it
  is chosen in *Model and budget* → *Models* → the *Images* card (until then, the fast model).
- Folders: create (＋ New), rename, move, delete (to the trash; ⋮ at the top, or the ⋯ on the folder's row); a folder can be downloaded as a ZIP.
- The folder tree **collapses and expands** (the arrow in front of each folder; the button at the top collapses everything).
  The path of the open folder stays expanded, and the state is remembered on this device. While dragging a file,
  a collapsed folder opens if you hold it there for a moment.

## Finding
- Everything is read and indexed in the background: PDF (including scans), Word/Excel/PowerPoint, emails,
  text, audio (transcribed), photos (described, text read).
- Search on the page, or ask the assistant: "based on my documents in /Clients/Alice, …".
- **"Where is…?"**: the page's search first shows the folders and files whose **name** matches
  (ignoring accents and capitals; clicking a folder opens it), then those whose content
  matches. In the chat, "where is the Dupont contract?" gives the path and the link.
- A link in a reply always opens a document that exists: when a model gets the number wrong, the link is corrected to
  the document it just saved; when it claims a save that never happened, a stronger model is asked to save it. If the
  document is still missing, its name shows in bold with *(not in the library)* instead of a link (since 1.63.0).
- The search runs in two steps: documents that contain **the words** show up right away,
  then the search **by meaning** (local model) completes the list a few seconds later. A spinner
  shows it; *Cancel* (or Esc) stops it and keeps what has already been found. Switching folders or starting
  another search stops the previous one; *Close the search* goes back to the folder.
  It cites the document and the page; a click opens it at that page.
- *Ask about this folder* (in the ⋮ menu at the top) starts a question about its documents.


**Search by name with a regular expression**: tick *Regex* next to the search box to match file and folder names with a pattern (e.g. `facture 2026-0\d`, `\.pdf$`). In the results you can tick several files and **move**, **download as a zip** or **delete** them in one go.
## One name per folder, versions
- A name is used only once in a folder (capitals aside). Uploading a file under a name already there,
  the assistant saving a note again, or saving from the network drive **replaces** that file: same file,
  same links and shares, with the new content.
- What it held is kept as a **version**: the *Versions* section of the open file lists them (date, size),
  with *Download* and *Restore* (the current content becomes a version in turn). Versions are kept **30 days**,
  at most 20 per file. The assistant can list and restore them too ("bring back yesterday's version of the plan").
- *Rename* or *Move* onto a name already used there asks: **Replace** (that file gets this content, its old
  content becomes a version) or **Keep both** (this one is named "name (2)").
- Attachments from the chat keep both ("image.png", "image (2).png").
- Files that had the same name in a folder before version 0.28.29 were merged once: the newest is kept,
  the others are its versions.

## Recent changes
- *Recent changes* (the clock in the Library's bar, or the first entry of the folder tree) lists the files created or changed in the last hour, today, 2 days or
  7 days: folder, what happened (created, changed, moved, renamed, restored), by whom (**you**, **the assistant**,
  **a routine**, **the network drive**) and when. A dot marks a file someone else changed that you have not opened
  since; *Mark all as seen* clears them. Click a file to open it. The number on the clock counts those of the last 7 days.
- **Notifications**: one grouped notification in the app, at most hourly (or once a day, or never: the menu at the
  bottom), for the files *others* changed — never for your own changes. *Acknowledge* clears one file's dot; *Stop notifying* leaves a folder out of the notifications (*Notify again* undoes it).
- The **morning briefing** has a line like "Since yesterday: 3 new and 2 changed files".
- Ask the assistant: "what changed in my library today?".
- Files of a Secret space appear only in that space. Changes made before this feature show their creation date only.

## Deleting, the trash
- *Delete* (on an open file, or on a folder with its files) moves it to the **trash**; it is not
  deleted for good. What is in the trash leaves the searches, the assistant and the share links.
- The **Trash** is at the bottom of the folder tree (on a phone: ⋮ → *Trash*).
  It shows where each file came from, when it was deleted and how many days are left.
- *Restore* puts it back in its place (the folder is created again if needed). A deleted folder comes back
  in one piece, with its files in their subfolders. Nothing is read or transcribed again: it is searchable again right away.
- After **30 days**, a file is erased for good. *Empty the trash* does it right away
  (two clicks). An erased file can then only be found in a nightly backup (7 are kept).
- The assistant sees the trash and can restore: "find the quote I deleted yesterday".
- Files deleted before version 0.19.0 are not there: they were erased right away.

## Notes
*＋ New → New note* creates an editable Markdown note. The assistant can also save notes (`kb_save_note`).

A Markdown file opens as a page, read and written at the same place: click in the text and type.
The bar above the page undoes and redoes, sets the style (paragraph, headings), bold, italic, underline, strikethrough,
highlight and code, and makes lists, check boxes, links and tables; **Insert** adds a quote, a call-out, a block of code
or a divider. On a computer, a selection also shows its own small bar.

- **On an empty line**, type `/` to choose a heading, a list, a table, a call-out…
- **In a table**, a bar above it adds a row or a column and aligns the column; its **⋯** moves or deletes them.
- **A call-out** is a framed text; click its title to choose its kind: Note, Tip, Important, Warning or Caution.
- **A link**: select the words, then Ctrl+K. With the cursor in a link, a small bar shows its address, to open, edit or
  remove it. Ctrl+click opens it too.
- **A picture**: its button takes one from this device or from the library; you can also paste it or drop it where it
  should go. It is kept beside the page, in an *Images* folder. Click it to describe it, open it or remove it.
- **Keys**: Ctrl+B (bold), Ctrl+I (italic), Ctrl+U (underline), Ctrl+Shift+H (highlight), Ctrl+E (code), Ctrl+Z (undo),
  Ctrl+Shift+Z (redo).

The file stays plain Markdown: underline is written `<u>text</u>`, highlight `==text==` and a call-out `> [!NOTE]`.
Saving writes again only what you changed; a file you open without changing it is kept exactly as it was.

- **It saves itself**: there is no Save button. What you type is saved a moment after you stop, and when you leave the page;
  Ctrl+S saves at once. If the connection is lost, the page says **Not saved** and tries again by itself.
- **What it was before** stays in *Versions*: one version for each time you work on the page.

- **Find and replace**: Ctrl+F, or the magnifier. Enter goes to the next match, Shift+Enter to the one before; **Aa**
  matches the case.
- **The outline** lists the headings beside the page; click one to go to it. Its button shows it or puts it away.
- **Reading view**, in the **⋯** menu, takes the tools away: nothing is typed by mistake, a click opens a link, and the
  boxes of a checklist can still be ticked. **Edit** comes back to writing. **Markdown source** is in the same menu.
- **Export to Word** and **Export to PDF**, in the same menu, make a file with the page's pictures, call-outs, tables and
  footnotes, and download it. The page itself does not change. This needs LibreOffice on the server.
- **Appearance**, in the same menu: *Standard*, *Report* (a book face, for a text to read or print) or *Dense* (smaller, for
  notes and long tables). It is kept on this device, applies to every Markdown page, never changes the file, and Word and PDF
  exports follow it.
- **On a phone**, the file opens in the reading view; press **Edit** to write. The tools are then under the page.

**Ask the assistant for a change** with the button with the stars: say what to change, or pick *Shorter*, *Clearer*, *Correct
the mistakes* or *More formal*. Select words first to change only those. Its changes show in the page: what goes is struck
through, what comes is beside it. Accept or refuse each one in the text, or from the bar above the page, which also
accepts or refuses them all. Nothing enters the page before you accept; Ctrl+Z takes it back.

*Full screen* gives the page the whole window; Esc closes a menu or the search first, then leaves it.

A header of properties at the top of the file (`---`, `title: …`, `---`) shows in grey above the text; change it in
the **Markdown** source. A picture kept on another site shows as a button with the site's name: it is loaded only when
you press it, because that site then knows the document was opened.

Pictures of the library also show in the chat's answers and in a shared link. A link shows only the pictures kept in the
document's folder or below it: put there the ones the reader should see.

## CSV files (tables)
A `.csv` or `.tsv` file opens as a table, the way a CSV editor shows it: column letters on top, the header row
(when the first line is one: tick or untick *Header row*), row numbers on the left, numbers aligned to the right.
The separator (comma, semicolon, tab or pipe) is found by itself; change it in the list if the columns look wrong.

- **Edit a cell**: click it and type, or double-click it (or Enter, or F2) to change its text. Enter keeps it and
  goes down, Tab goes right, Escape cancels. Alt+Enter puts a line break inside the cell.
- **Move** with the arrows (Shift selects several cells, Ctrl goes to the edge), Page Up / Page Down, Home / End.
  Click a column letter or a row number to select it all; the top left corner selects everything.
- **Delete** empties the selected cells. **Ctrl+C / Ctrl+X / Ctrl+V** copy, cut and paste as tab-separated text,
  so a block copied from Excel, LibreOffice or Google Sheets lands in the right cells (rows are added if needed).
- **Ctrl+Z / Ctrl+Y** (or *Undo* / *Redo*) undo and redo every change.
- **+ Row**, **+ Column** and **Delete row** work from the selected cell. The **▾** next to a column letter sorts
  the rows by that column (numbers as numbers, empty cells last), inserts a column to its left or right, or
  deletes it. Drag a column letter's right edge to make it wider.
- **Filter rows…** shows only the rows holding what you type (case and accents ignored); the count below says
  how many are shown.
- **Text** shows the file as it will be saved, to edit it by hand; click it again to go back to the table.

**Save** writes the file with its own separator, line ends and quoting; a file you open and save without changing
it is kept byte for byte. Big files stay smooth (only the rows on screen are drawn). Files over 2 MB, and files in
a read-only folder, show as a table you can browse, sort and filter but not change.

## Documents the assistant makes
Ask for a **PDF, Word (.docx), Excel (.xlsx), OpenDocument (.odt/.ods), web page (.html) or Markdown** file and the
assistant builds it on the server with LibreOffice (`kb_make_document`) and saves it to your library, ready to
download, print, sign or send. Nothing is sent to an outside service. For a report, letter or quote it writes
Markdown; for a spreadsheet, a table. This needs LibreOffice (the Docker image has it; otherwise `install.sh
--with-office`).

## The /FAQ folder
It is read-only and refreshed with each version: these pages are part of it. **Duplicate** puts a copy of a page in
/Documents, where you can change it.
