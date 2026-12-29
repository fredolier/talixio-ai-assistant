# The interface, by subject

The browser receives **one script, `app.js`**: these files one after the other, in the order of their numbers
(`src/Web/AppScript.php`). No build step: save a file, reload the page.

- **A function can be called from any file**, whatever its place: it is one script. A name is used once in the whole.
- **What runs at once** (a `const`, a `$('#x').onclick = …`) runs in the order of the numbers: it may use the constants of
  the files before it, not of those after. `590-boot.js` starts the app and stays the last.
- **A new subject** is a new file, with a number between its neighbours'. Its first line says what it holds. 500 lines at most
  (`tests/more/app_script.php`).
- **An error in the browser's console** gives a line of the whole: click it, the `======== web/app/… ========` line above says
  the file. Or look for the function's name here.
- Loaded only when needed, or on their own: `web/public/` (`csv.js`, `mdedit.js`, `pdfview.js`, `ui.js`, `icons.js`…).

| File | What it holds |
|---|---|
| `010-core.js` | The address of the app, api() and post(), the toast, esc() |
| `020-markdown.js` | Safe Markdown for the answers (md), the cards of a « ```card » block |
| `030-messages.js` | The conversation: a message drawn, its buttons, older messages, the polling of new ones |
| `035-thread-place.js` | The reader's place: following what is written, or staying where one reads; the button to what came |
| `040-spaces.js` | The spaces: their menu, their editor, moving one to another assistant |
| `050-privacy.js` | What leaves the server, masked personal data, the folder picker |
| `060-appearance.js` | Light, dark, automatic, the accent colour |
| `070-composer.js` | Find in the conversation, send(), the messages that wait their turn, drafts, approvals, attachments |
| `080-recording.js` | Voice notes, meeting recordings, dictation in any field |
| `082-voice-meter.js` | The bars that move with the voice, beside every microphone |
| `090-automations.js` | The jobs, the teams' directives, the page of background work |
| `100-tasks-board.js` | The tasks: loading, filters, the board, the list, the overview |
| `110-tasks-today.js` | Dates, the quick-add line, Today |
| `120-tasks-week.js` | The week: blocks of time to book and to drag |
| `130-tasks-card.js` | One task: the move sheet, the card's dialog |
| `140-tasks-calendar.js` | The month, the calendar's link, the trash, the recent changes |
| `150-settings-channels.js` | Push, the other channels, updates |
| `160-settings-fields.js` | One setting: its input, its value, its first value |
| `170-settings.js` | The settings page: sections, one Save, search |
| `175-speed.js` | Settings → Speed: the server's own figures, to compare and copy |
| `180-models-providers.js` | Model & budget: the tabs, the accounts of the providers, the budget |
| `190-models-table.js` | Model & budget: the catalogue's table, the model of each use |
| `195-models-updates.js` | Model & budget: the models that stop, what replaces them |
| `200-settings-services.js` | Signing in with Claude, moving to another server, Spotify, Google, Outlook |
| `210-connectors.js` | Connectors (MCP), their store, the sandbox and its scripts |
| `220-settings-security.js` | Two-step sign-in, devices, passkeys |
| `225-account.js` | My account: the person's assistants, sign-in, devices, AI left, language and theme, on one page |
| `230-settings-accounts.js` | The network drive, Europe only, AI accounts |
| `240-memory.js` | The memory page: skills, scripts, digest, notes |
| `250-library.js` | The library: folders, tree, pins, preview pane, trash, recent changes |
| `260-library-shares.js` | Links for people outside |
| `265-library-guests.js` | People invited to folders: accounts, rights, journal |
| `270-library-list.js` | The library's rows: menus, sort, filters, selection, upload |
| `272-commons.js` | The firm's common library: folders, documents, search, what is done to them |
| `274-commons-doc.js` | One common document: read, written by several people, its versions |
| `276-commons-manage.js` | The common library's rights, trash and journal, for the firm's manager |
| `280-viewer.js` | A file open in the reader (openFile), a citation opened |
| `290-viewer-pdf-office.js` | The PDF reader, Word, Excel and PowerPoint in Collabora, tables, comparisons |
| `300-editor.js` | The Markdown editor: loading, saving by itself, closing |
| `310-editor-coediting.js` | One file open in several windows: who is there, merging |
| `320-viewer-tabs.js` | The files open as tabs, the outline |
| `330-viewer-new.js` | Ctrl+P, the New dialog |
| `340-viewer-assistant.js` | The assistant beside a file: changes proposed, read and applied |
| `345-viewer-references.js` | The legal references of the open file, looked up at their source |
| `350-people-mail.js` | People, mail to handle |
| `360-activity.js` | The charts of the Activity page |
| `370-apps.js` | The small apps: list, store, sharing, the frame they run in |
| `380-pilotage.js` | Agents: its three pages, the agents' autonomy |
| `385-ask-form.js` | Several questions of an agent on one form: choices, boxes, words |
| `386-ask-look.js` | Mockups and texts an agent asks you to look at: full screen, « it suits me » or what to change |
| `387-ask-see.js` | What a question is about: its list, and the agent's own message and files |
| `390-agents.js` | The agent board: wiring, refresh, team, new session |
| `400-agents-sessions.js` | The agent board: objectives, a session's card and its pane |
| `401-ai-sign-ins.js` | The agent board: the Google and Claude accounts the team's sessions run on |
| `402-repositories.js` | The agent board: the repositories my agent team may open sessions on |
| `403-git-tokens.js` | The same page: the git tokens of the team, given and never shown |
| `404-agents-sources.js` | The agent board: what a proposed answer comes from, to forget or to keep |
| `405-agents-thread.js` | The agent board: a session's conversation, what it is doing, staying at its end |
| `406-agent-team.js` | Agents → My team: what it asks, its agents, its missions, the rest folded |
| `410-pilotage-roles.js` | Agents: the roles |
| `412-developments.js` | Agents: the developments given to my agent team, who codes each |
| `420-talia.js` | Talia: tones, voices, its state, its thread |
| `430-talia-cards.js` | Talia: lists, decisions, gestures, what is held |
| `440-talia-turn.js` | Talia: listening, a turn, the answer read aloud |
| `450-talia-page.js` | Talia: its page, meeting bar, voices, the apps to download |
| `460-navigation.js` | The address (route), your other assistants, the account menu, the menu on the left |
| `470-shell.js` | The command palette, New, the icons of each page |
| `480-assistant-space.js` | The Assistant space: settings, memory, privacy, activity under one menu |
| `481-projects-agent.js` | Projects: one agent's own conversation, with its question and the box that writes to it |
| `482-all-alone.js` | Projects: every open agent told at once to go on alone |
| `483-gaps.js` | Projects: what the assistant was asked and cannot do yet, and its improvement |
| `484-morning.js` | Projects in the morning: what the agents did alone since the evening |
| `485-settings-home.js` | The settings' front page, and what an organisation decided for its people |
| `486-projects-voice.js` | Projects: speaking to all the agents, the answer read aloud |
| `487-automations.js` | Automations: the one list, one of them in full |
| `488-automation-form.js` | An automation made from a sentence, or changed: its form |
| `489-agent-rules.js` | Agents' rights: every rule imposed on the agents, and the choice |
| `490-inbox.js` | To handle: approvals, questions, notifications, mail |
| `491-team-update.js` | Agents → My team: its version and its update, said in Settings → Updates too |
| `492-projects.js` | Projects: the conversation that steers every agent, the list, where everything stands |
| `493-projects-mission.js` | Projects: one mission in full, the table |
| `494-demo.js` | The demonstration of a profession: made, opened, taken away |
| `495-home.js` | Today: what waits, the agents at work, the day and its numbers, on one screen |
| `496-look.js` | The customer's look: theme, colour, logo, name of their organisation, and its card |
| `497-trade.js` | The profession (what is out of sight, its words, its card) and the gauge of the AI left |
| `498-simple.js` | The simple display a profession asks for and the first steps on Today |
| `499-colleagues.js` | The manager's page: the people of their firm, under the name the firm chose |
| `505-house.js` | The manager's page: the firm's rules, its AI, its law account |
| `500-accessibility.js` | The agent board's settings menu, the accessibility pass, one heading per page |
| `510-signin.js` | The start after sign-in, the sign-in form, the composer's and the search's wiring |
| `520-quotas.js` | Real costs, indicators, quotas |
| `530-memory-forms.js` | The forms of the memory page: skill, script, notes |
| `540-library-search.js` | The library's buttons and its search, regular expressions included |
| `550-viewer-actions.js` | The reader's buttons: rename, move, replace, versions, delete |
| `560-install.js` | The More menu, the installed app, offline, the badge |
| `570-notifications.js` | The notifications page, what another app or a shortcut opened |
| `580-capture.js` | Quick capture: a task or a note |
| `590-boot.js` | A document full screen, then the start: this file stays the last |
