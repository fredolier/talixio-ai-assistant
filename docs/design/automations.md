# Automations (1.280.0)

Second of the four lots of the redesign of *Automate* (`projects.md` holds the first). Three tabs, three engines and three forms became one
list, one page for each, one form.

## Decisions
- One word, **automation**, whatever runs it. « Routine » and « watcher » stay in the code and in the assistant's tools.
- A line says when, what the last time gave, the next time. A state is said in words (paused, over), never by colour alone.
- Made from **a sentence**, read by code and not by a model: it is instant, free, works offline and at every confidentiality level.
  It never saves alone: what was understood is shown in fields, and what the person corrected is not changed by what they write next.
- An event the engines cannot listen to (« when a client writes ») becomes a routine that looks, silent when there is nothing.
- **Only when there is something new**: the model answers `NOTHING_NEW:` with what it looked at; the turn leaves the chat, the run stays in
  the history. Only a routine set so is ever silenced.
- What was due once and ran is « over »: listed last, turned on again only with a new date.
- Editing a paused one leaves it paused. The person's own rewriting of the briefing or the review is edited as text, never put back.
- A webhook's secret is shown once, in the page that just made it, and never sent again.

## How it is made
- `Rhythm.php` (the form's fields and the scheduler's cron, both ways), `Sentence.php` (a sentence, French or English, to a draft): pure.
- `Automations.php`: the list (`t12` a routine, `w3` a watcher, `checks` the regular check), save, pause, delete, run. The engines keep
  their tables; `automation_runs` keeps what each run of a routine gave (filled once from the messages already sent).
- `web/app/487-automations.js` (list, one of them), `488-automation-form.js` (the form). `#tasks`, `#tasks/<id>`, `#tasks/new`.
- Tests: `tests/more/automations.php`, `tests/browser/automations1280.mjs` (what it does), `automations.mjs` (how it looks).
