# Talixio AI assistant — working notes for Claude

A personal/organisational AI assistant. **PHP backend** (`src/`) with a
**vanilla-JS single-page frontend** (`web/app/`, `web/public/app.{html,css}`). No build
step for the frontend — the files are served as-is. UI language is **French**
(English source strings translated at runtime).

## Layout

- `src/<subject>/*.php` — backend, one namespace, folders in `src/README.md`. `Web.php` is the HTTP router (big `match` on
  `$path`/`$m` returning arrays that become JSON). `App.php` wires services
  (`skills()`, `assessor()`, `director()`, `jobs()`, `library()`, `tools`, …).
- `web/app/*.js` — the SPA, one file per subject, sent as one `app.js` (`web/app/README.md`). `api(path,opts)` / `post(path,body)`;
  `api()` throws `Error` with the server's `{error}` message on non-2xx. Views are wired through a `VIEWS` map; each view has a loader function.
- `web/public/app.css` — all styles. Tokenised colours; light/dark.
- `web/public/i18n/fr.js` — the French dictionary (`"English": "Français"`).
- `docs/design/*.md` — design specs (e.g. `pilotage.md`). Read the relevant one
  before changing a feature; it records deliberate divergences from mockups.
- `tools/design-sync/` — the claude.ai design system, built from the code: re-sync after a token or component change.
- `tests/` — see below; guide: `tests/README.md`.

## Running tests (always before you push)

- **PHP suite:** `php tests/run.php` — prints `all passed`. **Slow (minutes)**;
  run it in the background and wait. Pipe its output (`php tests/run.php 2>&1 | cat > log`): redirected
  straight to a file, the first ~400 lines get overwritten by a child process (cause not found yet); the
  final count and exit code are right either way. Covers routes, version/changelog
  consistency (`run.php` ~L397/400), i18n (~L413). One class: `php tests/which.php <Class>`, then `php tests/more/<file>.php`.
- **Browser suite:** `node tests/browser/run.mjs` — prints `all passed (N)`.
  Flows live in `tests/browser/flows.mjs`. Harness boots `php -S` with
  `TALIXIO_PROVIDER=echo`, `TALIXIO_WEB_PASSWORD=pw`; logs in with password `pw`.
- **Web server (1.72.6):** `TALIXIO_TEST_SERVER=frankenphp` runs both suites on FrankenPHP instead of `php -S`
  (default `php`); needs a `frankenphp` binary (`TALIXIO_FRANKENPHP`). `tests/more/servers.php` holds the per-server
  checks; `TALIXIO_SLOW=1` adds the 400 MB upload and the 150 s request.
- Ad-hoc Playwright: `require('/opt/node-tools/node_modules/playwright')`,
  `chromium.launch({ executablePath:'/opt/pw-browsers/chromium' })`. Put scripts
  in the scratchpad.
- **Coverage** of the classes you changed: `php tests/coverage.php --class=Name` (`tests/README.md`); test what they refuse.
- Lint quickly: `php -l <file>`, `node --check <file.js>`.

## Conventions / gotchas

- **Code rules: read `docs/CODE.md` before writing code** (services, repositories, no copy, no hard-coded value, tests).
- **Versioning:** `VERSION` = `^\d+\.\d+\.\d+$` with a trailing `\n`. Each
  delivery bumps it and adds a `CHANGELOG.md` entry `## <version> (<date>)` —
  the space after the version is required by the test. History is forward-only
  (new patch/minor versions, never amend past ones). Feature → minor bump,
  fix → patch.
- **FAQ (`docs/faq/English` + `docs/faq/Français`):** user-facing documentation, indexed in the
  library. Any delivery that changes what a user sees or does (a page, tab, menu, setting, behaviour)
  updates the matching FAQ page **in both languages** in the same commit; a new feature area gets a
  new page. "What's new" pages are generated from `CHANGELOG.md`, but the how-to pages are not.
- **Backlog (`docs/ROADMAP.md`):** the list of what was explored or promised and is not built yet. Read it before
  starting a feature. Each delivery moves what it completes to *Done (version)*, and adds what it leaves for later
  and the ideas set aside.
- **`src/Agent/Tools.php`** is split as we go: the rule is in `docs/ROADMAP.md` (Operations and security leftovers).
- **i18n:** every user-facing string goes through `t('English')`. When you add
  one, add `"English": "Français"` to `web/public/i18n/fr.js` with the **exact**
  English key; `{placeholders}` must match on both sides (a test checks this).
  Use `class="no-i18n"` on dynamic/proper-noun text.
- **CSS specificity trap (seen repeatedly):** menus carry a generic class
  (`.space-menu`) plus a specific positioning class (`.account-menu`/`.more-menu`).
  The generic base rule sits later in the file and overrides the specific one at
  equal specificity. Fix by raising the specific rule's specificity (prefix with
  `.rail`, etc.), not by reordering.
- Reuse existing class names carefully — `.prole-head` is the role *card's* top
  row; don't reuse it for unrelated containers.
- **Scale (1.69.0):** sizes come from the tokens in `:root`: `--fs-1…5`, `--sp-1…6` (4 px steps), `--r-sm`/`--r`/
  `--r-pill`. Buttons are `.btn` (+ `.btn-primary`, `.btn-quiet`, `.small`) at fixed heights (`--h-btn`,
  `--h-btn-sm`). `tests/more/assess_f.php` and `tests/browser/design.mjs` fail on a stray value.

## Invariants (a change must keep them)

- Every outbound call goes through `Http::request`/`Http::sse`, or calls `Http::check` first: the level, the Europe
  lock and the outside-request journal live behind it (`Privacy::outbound`).
- `notify()` passes the level the text was written at and a type (`approval`, `agent`, `reminder`, `security`, `system`).
- Every model call goes through `ShieldedProvider` (masking), the batch API included.
- Every new tool is classified as read or act (`Tools::READS` / `EFFECTS`), and an act tool asks or is gated.
- Every security fix comes with a test that replays the attack and failed before the fix.
- Nothing auto-allows a deletion, an install, an edit of `.claude/settings*` or a push; a named work branch only once the person turned it on.

Agents (Pilotage before 1.287.0: its three pages, loaders and the roles API): `docs/design/pilotage.md`.

## Workflow rules for this repo

- Work on the branch the task assigns; **never** push elsewhere without
  permission. **Do not open a PR unless explicitly asked.**
- End commit messages with the attribution footer the session specifies.
- The cloud container is ephemeral — only committed+pushed work survives.
