- **The owner's decisions (2026-12-07):**
  - **The Europe lock refuses unknown addresses by default.** `TALIXIO_EU_LOCK_MODE` now defaults to `enforce` (Config,
    Settings, the fleet's container settings, the admin page); `observe` stays available, and any other value counts as
    `enforce`. It only matters with the lock on (`TALIXIO_SOVEREIGN_ONLY=1`), and only for a model, search,
    transcription, search by meaning, forecast or decision address: the European providers, your SearXNG, this server and
    its network, and the addresses you list still pass; updates, notifications, mail, calendars, connectors and the web
    pages you ask for are not concerned.
    - So that your own configured server is not refused by surprise, the Europe card in Settings (*Still outside
      Europe*) now lists the addresses your settings use that the lock does not know (the model's OpenAI-compatible
      address, the voice and embedding accounts, the forecast and decision services), with a link to the Privacy page
      and its **Allow this host** (`Privacy::euConfigured`).
    - An install that already saved `observe` keeps it.
  - **Retention durations are settings.** Settings → Budget, under *Advanced settings*, beside *Keep the log of the
    assistant's actions*, has one duration per kind of record, in days (0 = keep everything):
    - messages between agents (`TALIXIO_AGENT_MESSAGES_DAYS`, 30);
    - questions from other assistants (`TALIXIO_FED_QUESTIONS_DAYS`, 90);
    - what other assistants sent (`TALIXIO_FED_INBOX_DAYS`, 180);
    - observations, decision journals and role runs (`TALIXIO_MIND_DAYS`, 365);
    - each cost line before costs are added up per day (`TALIXIO_USAGE_DETAIL_DAYS`, 90).
    The defaults are the durations used so far. `Store::prune` reads them (`Store::KEEP_DAYS`, `Config::$keepDays`).
  - **A file attached to a chat message stays outside content** (the guard treats what follows as having read content
    written by others), unlike a document you upload to the Library. The FAQ says so (*Confidentiality levels*).
- **Tests:** a fresh config, the fleet and the admin page default to enforce; an unknown mode is enforce and observe can
  still be chosen; the Settings card lists the configured addresses the lock does not know, drops an allowed one, and
  lists none with the lock off; non-default durations prune accordingly, 0 keeps everything, a family left out keeps its
  default, the settings reach the config and the daily clean-up.
