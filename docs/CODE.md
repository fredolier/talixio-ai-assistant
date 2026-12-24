# Code rules

What the code of this repository holds to, decided in the quality review of 2026-12-23. The aim, in one line: **a developer
with a few years of experience finds their way in it.** Most of these rules are checked by a test: when one fails, it names
the file and the line.

## Where things go

| Rule | Where | Checked by |
|---|---|---|
| One folder per subject, one class per file, the file has the class's name | `src/README.md` | `tests/more/src_folders.php` |
| The interface: one file per subject, 500 lines at most | `web/app/README.md` | `tests/more/app_script.php` |
| A route reads the request, asks a service, returns an array. No SQL and no business rule in `Web.php` | `src/Web/Web.php` | `tests/more/sql_places.php` |
| The logic is in a service, a class of the subject's folder, reached through `App` | `src/Core/App.php` | |
| A table that several classes need is read and written by one repository | `FileRepository` (the files), `Goals` (the objectives) | `tests/more/file_repository.php`, `sql_places.php` |
| An outside service, or anything replaced in the tests, is behind an interface | `Provider`, `ClaudeCli` | |

A new feature is a new class in the folder of its subject, not a longer `Web.php`, `Tools.php` or `Fleet.php`: these three
are still too long, and each change there is an occasion to take something out.

## Written once

- **No value written twice, none in the middle of the code.** A setting is read in `Config::fromEnv()`, not with a `getenv`
  elsewhere (some are left, mostly what must be known before `Config` exists); the
  addresses and default models are constants of `Config`; the prices are in `ModelCatalog` (`tests/more/settings_known.php`).
  A number that means something is a named constant, next to what it limits.
- **Every setting can be found by the person**: on the Settings page, or in `config/talixio.env.example` (same test).
- **No copy.** Before writing a helper, look for it: `Http` (calls), `JsonFile` (a settings file), `Secrets` (what is
  sealed), `Notifier`, `Log`, `I18n`, and in the page `010-core.js`. The second time something is needed, it becomes shared.
- **Nothing about a customer, a person or a machine** in the code, the tests or the documents: this repository is public.

## Reading it

- A name says what the thing is; a comment says why, never what the line does.
- `declare(strict_types=1)` in every PHP file, the types of the parameters and of what is returned.
- An error is told (a message for the person, a line in `Log`) or passed on. A silent `catch` says why it is silent.
- What is no longer used is deleted: git keeps it.

## Tests

- **All of them pass before a push**, and none is removed or loosened to get there. A changed behaviour changes its test in the
  same commit.
- **What a change touches is tested**: what it must do, what it must refuse, and the error in between. A bug fixed comes with
  the test that failed; a security fix replays the attack.
- **Coverage is measured, not guessed**: `php tests/coverage.php` (`tests/README.md`). On 2026-12-24 the PHP tests go through
  95.7 % of the lines of `src/`. A change does not lower the figure of the class it touches; first the branches that refuse, in
  what is reached from outside or decides who may do what.
