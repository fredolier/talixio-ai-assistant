# Tests

| What | Command | Time |
|---|---|---|
| One subject | `php tests/more/<file>.php` | seconds |
| Everything in PHP | `php tests/run.php 2>&1 \| cat > /tmp/tests.log` | many minutes |
| The interface, in a real browser | `node tests/browser/run.mjs` | many minutes |

Each file of `tests/more/` runs on its own and exits 1 when a check fails. `run.php` holds the oldest checks, then runs all
of `tests/more/`. Both must say `all passed` before a push.

## Where is the test of this class?

`php tests/which.php AgentHub` lists the files that name a class of `src/`, the closest first.

The files are named after their subject, not after a class:

| Prefix | Subject |
|---|---|
| `agent_*`, `pilot_*`, `board_eval` | the board of the coding agents, and what the assistant decides there |
| `team*` | the agent team (Talixio Agent Network) |
| `talia_*`, `spoken_yes`, `meeting_live` | the voice |
| `pii*`, `confidential`, `isolation`, `eulock`, `outbound_s2`, `untrusted`, `secrets` | what may leave, and what is hidden |
| `ui_*`, `assess_f`, `controls`, `selects` | the page's HTML and CSS, read without a browser |
| `servers`, `frankenphp_config`, `web_*`, `threadsafe`, `bodycap` | the web server |
| `fleet`, `admin*`, `stack_*`, `dockerignore` | the multi-user server |
| `web1`, `web2`, `routes_census` | the routes of the web API |
| `assess_*`, `sec_s1`, `lowsec` | the attacks found by a review, each replayed |

`tests/fakes/` holds stand-ins for the outside services (mail, Google, a model…); nothing here calls a real one.

## Writing one

- Start with `require_once __DIR__ . '/../helpers.php';`, then `check('subject: what must be true', $ok, $detail)`.
- `test_dir('name')` gives a folder removed at the end, `web_app($dir)` the web app on a free port, `FakeModel` a model.
- Put back every environment variable you set: the files share one process in `run.php`.
- A security fix comes with a check that replays the attack, seen failing before the fix.
- A check that reads the code goes through `src_files()`, so that it still sees everything if a file moves.
