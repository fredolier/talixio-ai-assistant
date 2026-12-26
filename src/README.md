# The PHP code, by subject

| Folder | What is in it |
|---|---|
| `Core` | What everything uses: `App` (wires the services), `Config` and `Settings`, `Store` (the database), `Http`, `Secrets`, the spaces, backups, versions |
| `Agent` | The assistant itself: the conversation, the answers given without a model, the tools the model can call, memory, skills, approvals, the shell and the browser |
| `Model` | The AI models: one class per provider, prices, budget, routing, embeddings, transcription |
| `Privacy` | What may leave the server, and what is masked before it does |
| `Connectors` | Outside services: MCP servers, calendars, Spotify, law, Dolibarr, other people's assistants, the small apps |
| `Law` | The legal references of a document, found and looked up at their source |
| `Library` | Files and folders, previews, documents, shares, recordings, the network drive |
| `Channels` | Email, Telegram, Signal, push, and the people behind them |
| `Automation` | What runs by itself: the worker, jobs, routines and the one list of automations, tasks, watchers, business follow-up |
| `Coding` | The board of the coding agents: sessions, objectives, permissions |
| `Team` | The agent team (Talixio Agent Network) |
| `Talia` | The voice: its apps, voices and rules |
| `Web` | The web API's routes, sign-in, devices |
| `Fleet` | The multi-user server and its admin page |

`templates/` holds the blank office files and the demonstration of each profession. `autoload.php` finds a class by its name.

- **Where is a class?** Its file has its name: `src/*/AgentHub.php`. Its tests: `php tests/which.php AgentHub`.
- **All classes share the namespace `Talixio`**: the folders are for the reader, and a class can change folder without a line of
  code changing. So a name is used once in the whole of `src/` (`tests/more/src_folders.php`).
- **A new class** goes in the folder of its subject. In doubt, the folder of the class that calls it most.
- A path from the root of the project is `dirname(__DIR__, 2)`.
