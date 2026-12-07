# Pseudonymisation — masking personal data before it reaches a model

> Status: phase 1 delivered in 1.65.0 (2026-11-30). Phases 2–4 are forward plan.
> Background study: PII Shield (github.com/gregmos/PII-Shield, MIT), read but not run here; its engine is the
> candidate for phase 4. Mockup: `scratchpad/pii-mockup.png` (not in the repo).

## 1. Decisions (from the owner)

- **Global**, one switch for the whole server, **on by default**.
- **Masked at storage, restored at display.** What Talixio keeps of a library document (its extracted text, search
  chunks) holds placeholders such as `<PERSON_12>`; every screen shows the real values.
- **One placeholder per value for the whole database**, all spaces, forever (never reused).
- **Reversible**: switching off restores every stored text; switching on masks everything again; a background pass
  with a progress bar does it, and nothing leaks while it runs.
- **A send policy per value**: masked for the model, or sent as is. Default by type and space level; companies are
  sent as is in Internal spaces.
- **Visible**: the masked values are highlighted in documents, listed in a table, and a selection can be masked by
  hand (in view and in edit).
- **Rules and dictionaries first** (phase 1–2); a detection model later (phase 4).

## 2. Model

```
pii_entities(id, type, key, label, policy, source, created)   UNIQUE(type, key)
pii_forms(id, entity, form, variant)                          UNIQUE(form), UNIQUE(entity, variant)
pii_doc_forms(file, form, entity)                             PRIMARY KEY(file, form)   -- "only in this document"
files.pii                                                     0/1: is files.text masked
```

- Placeholder = `<TYPE_<entity id><variant>>`: `Jean Dupont` → `<PERSON_12>`, `M. Dupont`'s `Dupont` → `<PERSON_12a>`.
  The variant gives back **exactly** the form the text had; the model sees one person.
- Types: PERSON, ORG, EMAIL, PHONE, IBAN, CARD, NIR, SIRET, ADDRESS, PROJECT, OTHER. Placeholders are in English
  whatever the UI language (they are for the model).
- Uniqueness is the database's: `INSERT OR IGNORE` + `SELECT`, retried on a variant clash, so the web process and
  the worker can't create two placeholders for one value.
- Text that already looks like a placeholder is escaped at masking (a word joiner after `<`) and unescaped at
  restoring: `restore(mask(t)) === t` byte for byte (tested).
- Since the privacy leftovers after 1.72 (P1), a look-alike survives the whole way to the screen. A text known to be
  real (just extracted from a file, a chat message, a summary, the meta) is masked as is, never restored first, so its
  look-alikes are escaped, not read as markers (`storeText`, `storeRow(…, real: true)`; the pass masks rows with
  `pii = 0` as is and restores first only those marked `pii = 2`, "masked, to redo"). On the way out, `restore()` notes
  the look-alikes it gives back as written, and the web answer's safety net (`restoreDeep`) leaves those; a real text
  read from disk for a screen (a note's source, a memory file, a rendered page) is escaped with `asWritten()` and
  `restoreDeep` takes the escape off. A tool result is still restored before it is masked (it can quote the masked
  library), so a look-alike there is not kept.
- Civility stays outside the placeholder (`M. <PERSON_12a>`): the model keeps the gender for French agreement.

## 3. Detection (phase 1: PHP rules + what Talixio already knows)

- Structured, validated: email; French phones (`06 12 34 56 78`, `+33 6…`, `0033…`) and `+xx` international;
  IBAN (mod 97); card numbers (Luhn, 15–16 digits); NIR (key); SIREN/SIRET (Luhn, with "SIREN/SIRET/RCS" nearby or
  the 3-3-3-5 layout); French street addresses (number + street type + name, optional postcode and city).
- Persons: civility + name (`M.`, `Mme`, `Me`, `Dr`, `Madame`…, with a list of titles that are not names: Maire,
  Président…); a list of common French and European first names + a capitalised surname; a display name before an
  email address (`Jean Dupont <jd@…>`); the names in the contacts. A surname found with its first name becomes a
  form of the same person, so `Dupont` alone is masked too.
- Companies: capitalised words + legal form (SAS, SASU, SARL, EURL, SA, SCI, SNC, GmbH, BV, Ltd, LLC…), and
  `société|entreprise|cabinet` + name; the name without its legal form becomes a form of the same entity.
- Every form already in the table is masked wherever it appears (whole words; a hyphen counts as part of the
  word, so `Saint-Martin` is not `Martin`). Since 1.67.2: several words, or a value masked by hand, whatever the
  case; one word found by the rules only with its own case or in capitals (`Martin`, `MARTIN`, not `martin`).
- Everyday words (`COMMON`, with `NOT_NAMES` and `LEADERS`) are never a name, a surname variant or a short
  company form (1.67.2: a heading "Marie Avec" had made `avec` a masked surname). Forms of that kind stored
  before are no longer detected; the texts holding their markers are redone, then the forms are dropped once no
  text holds them (`Pii::cleanCommon`, once, flag `pii_common`).
- Nothing inside a web address is masked (it would break links the model must open).
- A "never mask" list (Claude Code, Talixio…; editable) and values marked *not personal data* are never detected.

## 4. Where it applies

| Path | Phase 1 |
|---|---|
| Library extracted text (`files.text`) and its search chunks/embeddings | **Stored masked** (`files.pii = 1`), rebuilt by the pass |
| Original files on disk, previews, downloads, shares, note sources | **Real** (never touched) |
| Everything sent to a model (system prompt, context, history, tool results) | **Masked on the fly** by `ShieldedProvider` (in `App::provider()`), then the policy puts back what may be sent |
| Model answers, streamed text, tool-call events | **Restored** (lenient: `PERSON_12`, `[PERSON_12]` too) |
| Tool arguments | **Restored before the tool runs** (approvals show real values) — except tools that send them to the web (below) |
| Every JSON answer of the web app | **Restored** (safety net: no screen shows a placeholder) |
| Chat messages (`messages.content`) and their search entries | **Stored masked** since 1.67.0 (`messages.pii = 1`); `Store` restores them in `messagesAfter/Before`, `history`, `realRows` (search, undo, summaries, space export) |
| Tool steps (`tool_log.args`, `tool_log.result`) | **Stored masked** since 1.67.0 (`tool_log.pii = 1`; each string argument masked on its own, so the JSON stays valid); restored in `toolLog`, `jobSteps`, `realRows` |
| Conversation summaries (`summaries.text`, `summaries.pii`) and message `meta` (each string masked on its own, under `messages.pii`) | **Stored masked** since P1; restored in `realRows` (digest, merges, the Mind, space export), the pass handles them |
| Memory files (`workspace/*.md`) | Real (the user edits them, §9 step 3), masked when sent |

Claude Code (CLI provider): the prompt is built from what `complete()` receives, so it is masked; its tools run in
`talixio mcp`, which gets `TALIXIO_PII_SHIELD=1` and applies the same tool hook.

A local model (Ollama on this server) gets real values: nothing leaves the server.

## 5. Policy

Per value: `default`, `send`, `mask`, `ignore` (not personal data: restored everywhere and never detected again).
`default` = mask, except **companies in Internal spaces: sent**. Secret spaces only use local models, so real values.

## 6. Security

- **Exfiltration through tools.** A page or a mail read by the model could ask it to put `<PERSON_12>` in a web
  address or a search. Restoring would hand the real value to that site. So for `web_search`, `fetch_url`,
  `browser_*`, `legifrance_search`, `eurlex_search`, `judilibre_search`, an argument holding a value the policy
  masks is **refused** with an explanation; it is not restored. Other tools are restored: they act for the user and
  the ones that send something out already ask for approval, which shows the real values.
- The mapping holds the real values: same database, same backups, never sent anywhere. Its API is for the owner
  only (`Auth`, like Settings).
- A misdetection never damages data: originals on disk are untouched; stored text is restored exactly; `ignore`
  undoes a false positive everywhere.
- **The viewer's frame script (1.66.0).** The rendered view is a sandboxed srcdoc frame with its own opaque origin (never
  `allow-same-origin`). For "Mask the selection" it gets `allow-scripts` and one script that posts the selected text to
  the app. The frame's policy is the first thing in the document and allows that script by its SHA-256 hash only (no
  `'self'`, no inline code, no event handlers); the app page's policy, which srcdoc frames inherit, adds the same hash.
  Both policies apply, so a document's own scripts (inline, handlers, or one loaded from this server) never run. The
  app accepts the message only from the viewer's frame and shows the text with `textContent`.
- Limits: a missed name stays real; this lowers exposure but does **not** relax the levels (a Confidential space
  gains no model). Images and PDF page images sent to vision models are not masked.

## 7. Reversibility

`Pii::tick()` (worker, every minute): when on, masks up to 40 files whose `files.pii = 0` and re-indexes them; when
off, restores files whose `files.pii = 1` and re-indexes them. The Privacy page shows the progress. Mapping tables
are kept when off (switching on again reuses placeholders and choices); "Forget the masked values" empties them
once everything is restored. Adding a value or marking one *not personal data* sets `pii = 0` on the files that
contain it so the next ticks redo them.

1.67.0: once every file is done, the same tick handles up to 200 chat messages and tool steps (`messages.pii`,
`tool_log.pii`); a message's search entry is rebuilt from its new text (its vectors are dropped and computed
again). Adding a value marks the messages and steps that hold it too. "Forget" waits for these rows as well
(`progress().rows_left`). A change made while masking is off marks nothing to redo: the off-pass would skip it.
A space moved to another assistant carries the real text and is masked again with the receiving assistant's
placeholders.

## 8. UI (phase 1)

- **Privacy page → Masked data**: the switch, the pass's progress, counts by type, the table (real value, type,
  placeholder, forms, documents, source, policy selector), search and type filter, "+ Add", "never mask" list.
  Since 1.67.2: opened directly by `#privacy/masked` (account menu **Masked data**, Settings → Security card),
  **Show all** past the 200 most recent values (`GET /api/pii` returns `matched`). Since 1.67.3: the wide page
  layout, 50 values a page (`limit`, `offset`), a letter bar (`letter`; the response's `letters` counts per first
  letter of the shown text, `#` for the rest) and an order (`sort=recent|alpha`). The everyday-word cleanup runs
  again whenever `COMMON` changes (`pii_common` holds a hash of the list).
- **Library viewer**: masked values highlighted (yellow: masked for the model; blue dotted: sent as is) in the
  rendered note view and in "Text only"; hover shows type and placeholder. A **Masked data** panel under the
  document lists its values with their policy. **Mask the selection** (in the rendered view, Edit or Text only; since 1.66.0 the rendered view's frame runs one script, allowed by its hash, that posts the selected text: see §6): type +
  scope (everywhere / only this document). **As the model sees it** shows the text sent.

- **Chat** (1.67.0): `GET /api/messages` rows carry `pii_marks` (form, type, placeholder without `< >`, sent);
  `piiMarkNodes()` wraps the forms in the rendered bubble (not in code), same colours and tooltip.

## 9. Phases

1. (1.65.0) all of the above.
2. Dictionaries: INSEE first names, SIRENE and GLEIF companies (optional download); merge two values.
   Delivered in P2 (§11): the first names and the merge; SIRENE and GLEIF left (too big for a local index).
3. (1.67.0) Chat and tool results masked at storage; highlighting in chat messages. Memory files stay real on
   disk (the user edits them) and are masked when sent.
4. Model-based detection (PII Shield's GLiNER engine or a local Ollama model), at storage time only.
   Delivered in P2 (§11) with a local Ollama model; GLiNER left (it needs a Python runtime).

## 10. Known limits of phase 1

- ~~A real text that itself contains a look-alike written exactly like a marker (`<PERSON_12>`) is shown with the
  real value of that marker~~ (P1: shown as written, §2), except in a tool result (restored before it is masked, since
  it can quote the masked library), and when the same answer also holds that marker unrestored (shown as the marker).
- ~~Page citations matched the question's words in the stored (masked) text~~ (P1: matched in the restored text).
- A routine's 👍/👎 are kept in the message's meta keyed by the item's text: the keys stay real (the page matches them).
- The cost of a stronger detection (dictionaries, a model) is phase 2 and 4.

## 11. Stronger detection (P2: phases 2 and 4)

- **First names (`PiiDict`).** INSEE's *Fichier des prénoms* (national file, Licence Ouverte), downloaded only when the
  owner presses **Download the first names** (Settings → Security). The request goes through `Http::request`
  (purpose `dictionary`, run as approved: the owner asked; redirects followed by hand so each address is checked);
  at most 40 MB, https only. Births are added up per name over the years; `_PRENOMS_RARES`, names given fewer than
  500 times and everyday words (`Pii::everyday`) are left out. Kept folded in `pii_dict(kind, word)`; the size,
  SHA-256, count and date in `kv.pii_dict_firstnames`, shown on the card. `Pii::detect` adds a rule "a listed first
  name (each part of a hyphenated one) + a surname", source `dictionary`, priority 5 like the built-in list, and
  `propagate` treats it as a first name. A download (or a new one) marks the library to be masked again.
  `TALIXIO_PII_FIRSTNAMES_URL` (https) replaces INSEE's address when a new edition moves it.
- **Merge (`Pii::merge`, `POST /api/pii/{from}/merge {into}`).** The forms of `from` become variants of `into` (next
  free variants), with `into`'s type and policy; "by hand" wins as the source. In one transaction every stored text
  that holds a marker of `from` (`Pii::MASKED_COLUMNS`: `files.text`, `messages.content`, `tool_log.args/result`) gets
  the new marker, then the file and message search entries are rebuilt. A column added later that keeps masked text
  must be listed there. UI: **Merge…** on a row, then **Same as this one** on the other.
- **Local detection model (`PiiModel`, `TALIXIO_PII_MODEL`, off by default).** The worker's pass, once every file and
  row is done (`Pii::tickDeep`), reads up to two library documents a minute with the named Ollama model
  (`files.pii_deep`; another model name resets it). The call goes through `App::provider()` with a config whose
  OpenAI-compatible address is `TALIXIO_OLLAMA_URL/v1`, so through `ShieldedProvider` (with `local = true`: real
  values, nothing leaves) and `Http` (journal: Ollama, local); if `Privacy::service()` does not say local, nothing is
  called. The text is cut at paragraphs, 6,000 characters a call, 8 calls at most. The answer must be JSON
  `[{text, type}]` (PERSON or ORG; thinking and fences skipped); a form is kept only if written as such in the text,
  checked like the rules' names, at the lowest priority (2), source `model`. A failure waits 30 minutes. Chat messages
  and tool results are not read by it (the forms it found match them).

