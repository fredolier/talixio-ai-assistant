<?php
declare(strict_types=1);
namespace Talixio;

/** SQLite storage shared by the worker, job processes and the web app (WAL mode). */
final class Store
{
    public \PDO $db;

    /**
     * Indexes that hold every column a frequent query needs, so it never opens the rows: a file's row carries its whole text,
     * a passage's its text, a vector's 2 KB. Without them, the folder list or a message's memory search read 130 MB of the disk.
     * On a big database they are built after the start, in the background (buildIndexes): until then the queries work, slower.
     */
    private const COVERING = [
        'usage_ts_cost' => 'usage(ts, account, cost_usd)',
        'messages_space_ts' => 'messages(space, ts)',
        'messages_answers' => "messages(space, id) WHERE role = 'assistant'",
        'files_list' => 'files(deleted_at, folder, name, mime, kind, size, duration, path, note, created, changed, changed_by, status)',
        'notifications_unread' => 'notifications(id) WHERE read_at IS NULL',
        'embeddings_model' => 'embeddings(model)',
        'docs_meta' => 'docs(id, kind, ref, space)',
        'files_masking' => 'files(pii, pii_deep) WHERE ' . FileRepository::HAS_TEXT,
        'messages_masking' => 'messages(pii)', 'tool_log_masking' => 'tool_log(pii)', 'summaries_masking' => 'summaries(pii)',
        'embeddings_small_model' => 'embeddings_small(model)',
    ];
    /** Up to this size the covering indexes are built with the schema: it takes a moment. */
    private const SMALL = 32 << 20;

    public function __construct(public readonly string $path)
    {
        if ($path !== ':memory:' && !is_dir(dirname($path))) mkdir(dirname($path), 0750, true);
        $this->db = new \PDO("sqlite:$path", null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        $this->db->exec('PRAGMA busy_timeout=15000'); // first: switching to WAL may itself wait for another process
        // a new database turned to WAL by several processes at once: the switch does not always wait (busy_timeout), so retry
        for ($try = 0; ; $try++) {
            try { if ($this->path === ':memory:' || strtolower((string)$this->db->query('PRAGMA journal_mode')->fetchColumn()) !== 'wal') $this->db->exec('PRAGMA journal_mode=WAL'); break; }
            catch (\PDOException $e) { if ($try >= 50 || !str_contains($e->getMessage(), 'locked')) throw $e; usleep(100_000); }
        }
        // a WAL database stays whole after a power cut without waiting for the disk at each write (each wait is 10 to 25 ms on a
        // hard disk, and an answer makes a dozen); only the last moments before the cut could be missing
        $this->db->exec('PRAGMA synchronous=NORMAL');
        $this->migrateOnce();
    }

    /**
     * The schema is brought up to date by one process at a time, in one transaction (its back-fills with it), and not at
     * all when it already is: PRAGMA user_version holds a fingerprint of this file's migration code (audit Q2, Q22).
     */
    private function migrateOnce(): void
    {
        $want = crc32((string)@file_get_contents(__FILE__)) & 0x7fffffff;
        $have = fn() => (int)$this->db->query('PRAGMA user_version')->fetchColumn();
        if ($this->path !== ':memory:' && $have() === $want) return;
        if ($this->path !== ':memory:' && $have() !== 0) $this->copyBeforeUpdate($have, $want);
        $this->db->exec('BEGIN IMMEDIATE'); // waits (busy_timeout) for another process migrating the same database
        try {
            if ($this->path === ':memory:' || $have() !== $want) { $this->migrate(); $this->db->exec("PRAGMA user_version = $want"); }
            $this->db->exec('COMMIT');
        } catch (\Throwable $e) {
            try { $this->db->exec('ROLLBACK'); } catch (\Throwable) {} // opened with exec(): PDO's inTransaction() does not know
            throw $e;
        }
    }

    private function migrate(): void
    {
        $this->db->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS messages(id INTEGER PRIMARY KEY, role TEXT NOT NULL, channel TEXT NOT NULL, content TEXT NOT NULL, ts INTEGER NOT NULL);
            CREATE TABLE IF NOT EXISTS tasks(id INTEGER PRIMARY KEY, title TEXT NOT NULL, prompt TEXT NOT NULL, cron TEXT, next_run INTEGER, enabled INTEGER NOT NULL DEFAULT 1, created INTEGER NOT NULL, last_run INTEGER);
            CREATE TABLE IF NOT EXISTS tool_log(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, tool TEXT NOT NULL, args TEXT NOT NULL, result TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS usage(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, model TEXT NOT NULL, input_tokens INTEGER NOT NULL, output_tokens INTEGER NOT NULL, cost_usd REAL, source TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS kv(k TEXT PRIMARY KEY, v TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS jobs(id INTEGER PRIMARY KEY, title TEXT NOT NULL, instructions TEXT NOT NULL, tier TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'queued', result TEXT, cost_usd REAL NOT NULL DEFAULT 0, max_cost_usd REAL NOT NULL,
                created INTEGER NOT NULL, started INTEGER, finished INTEGER);
            CREATE TABLE IF NOT EXISTS summaries(id INTEGER PRIMARY KEY, from_id INTEGER NOT NULL, to_id INTEGER NOT NULL, ts_from INTEGER NOT NULL, ts_to INTEGER NOT NULL, text TEXT NOT NULL);
            -- RAG: every searchable item is a doc; FTS5 for keywords, embeddings for meaning
            CREATE TABLE IF NOT EXISTS docs(id INTEGER PRIMARY KEY, kind TEXT NOT NULL, ref INTEGER NOT NULL, ts INTEGER NOT NULL, label TEXT NOT NULL, text TEXT NOT NULL);
            CREATE INDEX IF NOT EXISTS docs_kind_ref ON docs(kind, ref);
            CREATE VIRTUAL TABLE IF NOT EXISTS docs_fts USING fts5(text, content='docs', content_rowid='id', tokenize='unicode61 remove_diacritics 2');
            CREATE TRIGGER IF NOT EXISTS docs_ai AFTER INSERT ON docs BEGIN INSERT INTO docs_fts(rowid, text) VALUES (new.id, new.text); END;
            CREATE TRIGGER IF NOT EXISTS docs_ad AFTER DELETE ON docs BEGIN INSERT INTO docs_fts(docs_fts, rowid, text) VALUES('delete', old.id, old.text); END;
            CREATE TABLE IF NOT EXISTS files(id INTEGER PRIMARY KEY, name TEXT NOT NULL, mime TEXT NOT NULL, kind TEXT NOT NULL, size INTEGER NOT NULL,
                path TEXT NOT NULL, duration REAL, text TEXT, created INTEGER NOT NULL);
            CREATE TABLE IF NOT EXISTS approvals(id INTEGER PRIMARY KEY, tool TEXT NOT NULL, args TEXT NOT NULL, summary TEXT NOT NULL,
                status TEXT NOT NULL, result TEXT, created INTEGER NOT NULL, decided INTEGER);
            CREATE TABLE IF NOT EXISTS push_subs(endpoint TEXT PRIMARY KEY, p256dh TEXT NOT NULL, auth TEXT NOT NULL, ua TEXT NOT NULL, created INTEGER NOT NULL);
            CREATE TABLE IF NOT EXISTS notifications(id INTEGER PRIMARY KEY, title TEXT NOT NULL, body TEXT NOT NULL, url TEXT NOT NULL, space INTEGER NOT NULL DEFAULT 0, created INTEGER NOT NULL, read_at INTEGER);
            CREATE TABLE IF NOT EXISTS embeddings(doc_id INTEGER PRIMARY KEY, model TEXT NOT NULL, vec BLOB NOT NULL);
            -- the same vectors on one byte per number instead of four: the ones compared at each message (Recall::similarities)
            CREATE TABLE IF NOT EXISTS embeddings_small(doc_id INTEGER PRIMARY KEY, model TEXT NOT NULL, vec BLOB NOT NULL);
            CREATE TRIGGER IF NOT EXISTS embeddings_small_gone AFTER DELETE ON embeddings BEGIN DELETE FROM embeddings_small WHERE doc_id = old.doc_id; END;
            CREATE TRIGGER IF NOT EXISTS embeddings_small_old AFTER INSERT ON embeddings BEGIN DELETE FROM embeddings_small WHERE doc_id = new.doc_id; END;
            SQL);
        $this->addColumn('messages', 'meta', 'TEXT');
        $this->addColumn('messages', 'files', 'TEXT');
        $this->addColumn('approvals', 'mode', "TEXT NOT NULL DEFAULT 'deferred'");
        $this->addColumn('approvals', 'channel', "TEXT NOT NULL DEFAULT ''");
        $this->addColumn('files', 'folder', "TEXT NOT NULL DEFAULT '/Inbox'");
        if ($this->addColumn('files', 'status', "TEXT NOT NULL DEFAULT 'pending'")) { // pending | processing | ready | failed
            $this->db->exec("UPDATE files SET status = 'ready'"); // files from before the library: never re-read (no surprise transcription costs)
        }
        $this->addColumn('files', 'note', 'INTEGER NOT NULL DEFAULT 0');
        if ($this->get('fix.html_notes') === '') { // before 0.28.28, a note renamed page.html stayed a Markdown note
            $this->db->exec("UPDATE files SET note = 0, kind = 'text', mime = CASE WHEN lower(name) LIKE '%.htm' OR lower(name) LIKE '%.html' THEN 'text/html' ELSE mime END
                WHERE note = 1 AND lower(name) NOT LIKE '%.md' AND lower(name) NOT LIKE '%.markdown' AND lower(name) NOT LIKE '%.txt'");
            $this->set('fix.html_notes', '1');
        }
        $this->addColumn('files', 'suggestion', 'TEXT'); // where to file it (Filing): JSON, or {"done":true} / {"dismissed":true}           // 1 = Markdown note editable in the app
        $this->db->exec("CREATE TABLE IF NOT EXISTS folders(path TEXT PRIMARY KEY, created INTEGER NOT NULL);
            CREATE INDEX IF NOT EXISTS files_folder ON files(folder);");
        $this->addColumn('files', 'deleted_at', 'INTEGER');   // in the trash since (Library::trash)
        $this->addColumn('files', 'deleted_with', 'TEXT');    // the folder deleted with it ('' = deleted on its own)
        // last change (Library::touch): when, by whom (you | assistant | routine | webdav | share), what (created | changed | moved | renamed | restored); seen = opened since
        $this->addColumn('files', 'changed_by', "TEXT NOT NULL DEFAULT 'you'");
        $this->addColumn('files', 'change', "TEXT NOT NULL DEFAULT 'created'");
        $this->addColumn('files', 'seen', 'INTEGER');
        if ($this->addColumn('files', 'changed', 'INTEGER')) $this->db->exec("UPDATE files SET changed = created");
        // 1.72.2: where its content came from, set when the content is stored. 'upload' = the person uploaded it from the
        // app; '' = anything else, and every file from before (not recorded then): written by others for the guard
        $this->addColumn('files', 'origin', "TEXT NOT NULL DEFAULT ''");
        // 1.229.0: when the text and the search index are behind the content, a file being edited and saved as it is typed
        // (Library::saveNote, $draft): the time of the last such save, 0 when they are up to date
        $this->addColumn('files', 'stale', 'INTEGER NOT NULL DEFAULT 0');
        // earlier contents of a file, kept Library::TRASH_DAYS days when it is replaced (Files::replace); ids of files merged into another
        $this->db->exec('CREATE TABLE IF NOT EXISTS file_versions(id INTEGER PRIMARY KEY, file_id INTEGER NOT NULL, path TEXT NOT NULL, size INTEGER NOT NULL,
                mime TEXT NOT NULL, created INTEGER NOT NULL, replaced INTEGER NOT NULL);
            CREATE INDEX IF NOT EXISTS file_versions_file ON file_versions(file_id);
            CREATE TABLE IF NOT EXISTS file_aliases(id INTEGER PRIMARY KEY, file_id INTEGER NOT NULL);');
        // spaces: separate threads (0 = General), each with a library folder, instructions and notes
        $this->db->exec("CREATE TABLE IF NOT EXISTS spaces(id INTEGER PRIMARY KEY, name TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, folder TEXT NOT NULL DEFAULT '',
            instructions TEXT NOT NULL DEFAULT '', notes TEXT NOT NULL DEFAULT '', tier TEXT NOT NULL DEFAULT 'standard', color TEXT NOT NULL DEFAULT '',
            archived INTEGER NOT NULL DEFAULT 0, last_read INTEGER NOT NULL DEFAULT 0, created INTEGER NOT NULL)");
        foreach (['messages', 'tasks', 'summaries', 'jobs', 'approvals', 'docs'] as $t) $this->addColumn($t, 'space', 'INTEGER NOT NULL DEFAULT 0');
        $this->addColumn('spaces', 'code', "TEXT NOT NULL DEFAULT ''"); // prefix of the space's task codes (MAI-12)
        $this->addColumn('spaces', 'kind', "TEXT NOT NULL DEFAULT ''"); // 1.279.0: 'projects' = the conversation of the Projects page (Spaces::projects)
        // 1.279.0: what the person decided about a mission, whoever carries it out: the project it belongs to, when they read its result
        $this->db->exec("CREATE TABLE IF NOT EXISTS mission_marks(id TEXT PRIMARY KEY, project TEXT NOT NULL DEFAULT '', read INTEGER NOT NULL DEFAULT 0)");
        $this->addColumn('mission_marks', 'aside', 'INTEGER NOT NULL DEFAULT 0'); // 1.282.0: when it was taken off the list
        // 1.305.0: what the assistant was asked and could not do (Gaps)
        $this->db->exec("CREATE TABLE IF NOT EXISTS gaps(id INTEGER PRIMARY KEY, created INTEGER NOT NULL, updated INTEGER NOT NULL, asked TEXT NOT NULL, missing TEXT NOT NULL, times INTEGER NOT NULL DEFAULT 1,
            clean INTEGER NOT NULL DEFAULT 0, secret INTEGER NOT NULL DEFAULT 0, state TEXT NOT NULL DEFAULT 'noted', session TEXT NOT NULL DEFAULT '', why TEXT NOT NULL DEFAULT '', space INTEGER NOT NULL DEFAULT 0)");
        // 1.318.0: the sessions that prepare one, by repository; gaps.session (1.305.0) held the only one
        $this->db->exec('CREATE TABLE IF NOT EXISTS gap_work(id INTEGER PRIMARY KEY, gap INTEGER NOT NULL, repository TEXT NOT NULL, session TEXT NOT NULL, at INTEGER NOT NULL,
            origin TEXT NOT NULL DEFAULT \'\', needs TEXT NOT NULL DEFAULT \'\')'); // origin: the repository whose session asked for this one, and what it needs
        $this->db->exec("INSERT INTO gap_work(gap, repository, session, at) SELECT id, '', session, updated FROM gaps WHERE session != '' AND id NOT IN (SELECT gap FROM gap_work)");
        $this->db->exec('CREATE INDEX IF NOT EXISTS messages_space ON messages(space, id)');
        $this->automationRuns();
        $this->addColumn('summaries', 'level', 'INTEGER NOT NULL DEFAULT 1'); // 1 stretch, 2 week, 3 month
        $this->addColumn('summaries', 'merged_into', 'INTEGER');               // set once folded into a higher level
        $this->addColumn('tasks', 'tier', "TEXT NOT NULL DEFAULT 'standard'");
        $this->db->exec('CREATE TABLE IF NOT EXISTS heartbeats(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, outcome TEXT NOT NULL, note TEXT NOT NULL,
            tools TEXT NOT NULL DEFAULT \'[]\', cost REAL, model TEXT)');
        $this->addColumn('jobs', 'kind', "TEXT NOT NULL DEFAULT 'agent'");
        $this->addColumn('jobs', 'file_id', 'INTEGER');
        $this->addColumn('jobs', 'tags', "TEXT NOT NULL DEFAULT ''"); // ',research,bikes,'
        $this->addColumn('jobs', 'effort', "TEXT NOT NULL DEFAULT ''"); // '' = TALIXIO_JOB_EFFORT
        $this->addColumn('jobs', 'parent', 'INTEGER'); // the job this one continues
        $this->addColumn('jobs', 'folder', "TEXT NOT NULL DEFAULT ''"); // where its report is saved ('' = the Inbox)
        $this->addColumn('jobs', 'report_file', 'INTEGER'); // the library note holding its full report
        $this->addColumn('jobs', 'archived', 'INTEGER NOT NULL DEFAULT 0'); // put away: hidden from the list, kept for history
        $this->addColumn('jobs', 'directive', 'INTEGER'); // the agent-factory directive this worker job belongs to
        $this->addColumn('jobs', 'role', "TEXT NOT NULL DEFAULT ''"); // the worker role this job runs (kind='worker')
        $this->addColumn('jobs', 'session', "TEXT NOT NULL DEFAULT ''"); // a Tier-D delegated code session's handle (kind='conductor', Conductor)
        // what is read often: the costs of the day and month (every status call), the queue, a directive's workers, the routines due (audit Q18)
        $this->db->exec('CREATE INDEX IF NOT EXISTS jobs_status ON jobs(status);
            CREATE INDEX IF NOT EXISTS jobs_directive ON jobs(directive) WHERE directive IS NOT NULL; CREATE INDEX IF NOT EXISTS tasks_next_run ON tasks(next_run) WHERE enabled = 1;');
        $this->addColumn('jobs', 'trust', "TEXT NOT NULL DEFAULT ''"); // what the job read (Privacy::snapshot as JSON): carried into the work that follows it
        // the sorted inbox (Triage); also read by a contact's page, so it exists from the start
        $this->db->exec("CREATE TABLE IF NOT EXISTS mail_triage(uid INTEGER PRIMARY KEY, message_id TEXT NOT NULL DEFAULT '', ts INTEGER NOT NULL,
            sender TEXT NOT NULL, email TEXT NOT NULL, subject TEXT NOT NULL, snippet TEXT NOT NULL, label TEXT NOT NULL, summary TEXT NOT NULL DEFAULT '',
            due TEXT NOT NULL DEFAULT '', by TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'open', seen INTEGER NOT NULL DEFAULT 0, created INTEGER NOT NULL);
            CREATE INDEX IF NOT EXISTS mail_triage_status ON mail_triage(status, label);");
        $this->addColumn('tasks', 'job', 'INTEGER'); // a routine that runs this job again, instead of a prompt
        $this->addColumn('tasks', 'quiet', 'INTEGER NOT NULL DEFAULT 0'); // 1.280.0: it speaks only when there is something new (Automations::run)
        $this->addColumn('tasks', 'allow', "TEXT NOT NULL DEFAULT ''"); // what it may do without asking after reading the web (Routines::allows)
        $this->addColumn('approvals', 'routine', 'INTEGER NOT NULL DEFAULT 0'); // asked by this routine, after reading the web: "always" grants it
        $this->addColumn('approvals', 'taint', 'INTEGER NOT NULL DEFAULT 0'); // the level of what the work had read when it asked: it holds when the person agrees, in another request
        $this->addColumn('approvals', 'read_at', 'INTEGER'); // read back aloud by Talia (1.110.0): a spoken « yes » answers this one only
        $this->addColumn('approvals', 'read_channel', "TEXT NOT NULL DEFAULT ''");
        $this->addColumn('approvals', 'hold_until', 'INTEGER'); // a « yes » said aloud waits until then; « stop » cancels it (1.116.0)
        $this->addColumn('approvals', 'decided_channel', "TEXT NOT NULL DEFAULT ''");
        // monthly watches were written "M H 1-7 * D" until 1.35.7, which cron reads as "days 1-7 OR every D": the first D of the month
        foreach ($this->db->query("SELECT id, cron FROM tasks WHERE cron GLOB '[0-9]* [0-9]* 1-7 [*] [0-7]'")->fetchAll() as $t) {
            $cron = preg_replace('/^(\d+ \d+) 1-7 \* ([0-7])$/', '$1 * * $2#1', (string)$t['cron']);
            $this->db->prepare('UPDATE tasks SET cron = ?, next_run = ? WHERE id = ?')->execute([$cron, Cron::next($cron, time()), $t['id']]);
        }
        // the assistant's mind (Mind): observations from the history, beliefs built from them, a journal of how it changes
        $this->db->exec("CREATE TABLE IF NOT EXISTS mind_obs(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, kind TEXT NOT NULL, text TEXT NOT NULL, strength INTEGER NOT NULL DEFAULT 1,
                space INTEGER NOT NULL DEFAULT 0, source TEXT NOT NULL DEFAULT 'chat', messages TEXT NOT NULL DEFAULT '[]', processed INTEGER NOT NULL DEFAULT 0);
            CREATE INDEX IF NOT EXISTS mind_obs_pending ON mind_obs(processed);
            CREATE TABLE IF NOT EXISTS mind_beliefs(id INTEGER PRIMARY KEY, kind TEXT NOT NULL, space INTEGER NOT NULL DEFAULT 0, text TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'emerging', confidence REAL NOT NULL DEFAULT 0, support INTEGER NOT NULL DEFAULT 0, days INTEGER NOT NULL DEFAULT 0,
                last_seen INTEGER, created INTEGER NOT NULL, merged_into INTEGER);
            CREATE TABLE IF NOT EXISTS mind_links(belief INTEGER NOT NULL, obs INTEGER NOT NULL, polarity INTEGER NOT NULL, PRIMARY KEY(belief, obs));
            CREATE TABLE IF NOT EXISTS mind_journal(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, kind TEXT NOT NULL, text TEXT NOT NULL);");
        $this->addColumn('mind_journal', 'space', 'INTEGER NOT NULL DEFAULT 0');
        // links to library documents for people outside (Shares)
        $this->db->exec("CREATE TABLE IF NOT EXISTS shares(id INTEGER PRIMARY KEY, token TEXT NOT NULL UNIQUE, file_id INTEGER, folder TEXT, label TEXT NOT NULL DEFAULT '',
                message TEXT NOT NULL DEFAULT '', created INTEGER NOT NULL, expires INTEGER, password TEXT, download INTEGER NOT NULL DEFAULT 1,
                notify INTEGER NOT NULL DEFAULT 1, created_by TEXT NOT NULL DEFAULT 'you', revoked INTEGER NOT NULL DEFAULT 0, views INTEGER NOT NULL DEFAULT 0, last_access INTEGER);
            CREATE TABLE IF NOT EXISTS share_access(id INTEGER PRIMARY KEY, share_id INTEGER NOT NULL, ts INTEGER NOT NULL, ip TEXT NOT NULL, agent TEXT NOT NULL, action TEXT NOT NULL, file_id INTEGER);
            CREATE INDEX IF NOT EXISTS share_access_share ON share_access(share_id);");
        // confidentiality: a level per space, and the journal of what went out (Privacy)
        $this->addColumn('spaces', 'privacy', "TEXT NOT NULL DEFAULT 'internal'");
        $this->addColumn('spaces', 'account', "TEXT NOT NULL DEFAULT ''"); // its AI account (Accounts), '' = the main settings
        $this->addColumn('spaces', 'hub_pull', 'INTEGER NOT NULL DEFAULT 0');       // may pull published assets from the company knowledge base (default closed)
        $this->addColumn('spaces', 'hub_contribute', 'INTEGER NOT NULL DEFAULT 0'); // may submit assets to it for review (default closed)
        $this->db->exec('CREATE TABLE IF NOT EXISTS egress(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, service TEXT NOT NULL, purpose TEXT NOT NULL, bytes INTEGER NOT NULL,
                space INTEGER NOT NULL DEFAULT 0, level TEXT NOT NULL, blocked INTEGER NOT NULL DEFAULT 0);
            CREATE INDEX IF NOT EXISTS egress_ts ON egress(ts);');
        $this->addColumn('egress', 'host', "TEXT NOT NULL DEFAULT ''");          // 1.71.0: the address it went to
        $this->addColumn('egress', 'eu_would', 'INTEGER NOT NULL DEFAULT 0');      // 1.71.0: 1 = the Europe lock in enforce mode would refuse it
        $this->addColumn('messages', 'pii', 'INTEGER NOT NULL DEFAULT 0'); // 1.67.0: 1 = stored masked (Pii), the pass masks or restores the others
        $this->addColumn('tool_log', 'pii', 'INTEGER NOT NULL DEFAULT 0');
        foreach (['pii', 'pii_deep'] as $c) $this->addColumn('files', $c, 'INTEGER NOT NULL DEFAULT 0');
        $this->addColumn('summaries', 'pii', 'INTEGER NOT NULL DEFAULT 0'); // summaries stored masked too (and messages.meta, under messages.pii)
        if ($this->addColumn('tool_log', 'job_id', 'INTEGER')) $this->db->exec('CREATE INDEX IF NOT EXISTS tool_log_job ON tool_log(job_id) WHERE job_id IS NOT NULL');
        $this->addColumn('usage', 'tier', "TEXT NOT NULL DEFAULT ''");
        $this->addColumn('usage', 'job_id', 'INTEGER');
        $this->addColumn('usage', 'cache_read', 'INTEGER NOT NULL DEFAULT 0');
        $this->addColumn('usage', 'cache_write', 'INTEGER NOT NULL DEFAULT 0');
        $this->addColumn('usage', 'account', "TEXT NOT NULL DEFAULT ''"); // the AI account billed ('' = the main settings, '-' = another service)
        if ($this->path === ':memory:' || (int)@filesize($this->path) + (int)@filesize($this->path . '-wal') <= self::SMALL) $this->createIndexes(); // else: buildIndexes()
        // the user's 👍/👎 on what routines send (Routines), fed back into their next runs
        $this->db->exec('CREATE TABLE IF NOT EXISTS routine_feedback(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, task INTEGER NOT NULL DEFAULT 0, title TEXT NOT NULL,
                item TEXT NOT NULL, vote INTEGER NOT NULL, note TEXT NOT NULL DEFAULT \'\', message INTEGER);
            CREATE INDEX IF NOT EXISTS routine_feedback_task ON routine_feedback(task);');
        // the agent factory's role registry (see docs/design/agent-factory.md): what each worker role produced
        // (the anchor metric: was it accepted, at what cost, plus any proxy score), and the golden cases it is judged on
        $this->db->exec('CREATE TABLE IF NOT EXISTS role_runs(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, role TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1,
                case_ref TEXT NOT NULL DEFAULT \'\', accepted INTEGER, cost_usd REAL NOT NULL DEFAULT 0, score REAL, note TEXT NOT NULL DEFAULT \'\');
            CREATE INDEX IF NOT EXISTS role_runs_role ON role_runs(role);
            CREATE TABLE IF NOT EXISTS role_cases(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, role TEXT NOT NULL, title TEXT NOT NULL,
                input TEXT NOT NULL DEFAULT \'\', rubric TEXT NOT NULL DEFAULT \'\');
            CREATE INDEX IF NOT EXISTS role_cases_role ON role_cases(role);
            -- a directive: one goal the director is driving; its workers are jobs with directive = this id (see Director)
            CREATE TABLE IF NOT EXISTS directives(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, title TEXT NOT NULL, goal TEXT NOT NULL DEFAULT \'\',
                priority INTEGER NOT NULL DEFAULT 2, space INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT \'running\',
                result TEXT, cost_usd REAL NOT NULL DEFAULT 0, finished INTEGER);');
        // the inter-agent messaging backbone (orchestration.md §3, Relay): a durable, append-only mailbox per address,
        // reachable only through a scoped, revocable grant (default closed), carrying a budget envelope + loop guard.
        $this->db->exec('CREATE TABLE IF NOT EXISTS relay_messages(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, sender TEXT NOT NULL, recipient TEXT NOT NULL,
                scope TEXT NOT NULL DEFAULT \'message\', body TEXT NOT NULL, envelope TEXT NOT NULL DEFAULT \'{}\', space INTEGER NOT NULL DEFAULT 0, delivered INTEGER);
            CREATE INDEX IF NOT EXISTS relay_messages_box ON relay_messages(recipient, id);
            CREATE TABLE IF NOT EXISTS relay_grants(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, owner TEXT NOT NULL, peer TEXT NOT NULL,
                scope TEXT NOT NULL, UNIQUE(owner, peer, scope));');
        // assistant-to-assistant federation (docs/design/federation.md): paired peers (each direction has its own secret,
        // the one that calls me is kept only as a hash), what arrived (untrusted), and what is queued for a peer to pull.
        $this->db->exec('CREATE TABLE IF NOT EXISTS fed_peers(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, name TEXT NOT NULL, url TEXT NOT NULL, out_secret TEXT NOT NULL DEFAULT \'\',
                in_hash TEXT NOT NULL DEFAULT \'\', give TEXT NOT NULL DEFAULT \'[]\', they_give TEXT NOT NULL DEFAULT \'[]\', accept TEXT NOT NULL DEFAULT \'[]\',
                status TEXT NOT NULL DEFAULT \'active\', last_in INTEGER NOT NULL DEFAULT 0, last_out INTEGER NOT NULL DEFAULT 0);
            CREATE TABLE IF NOT EXISTS fed_inbox(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, peer INTEGER NOT NULL, mid TEXT NOT NULL, kind TEXT NOT NULL,
                title TEXT NOT NULL DEFAULT \'\', body TEXT NOT NULL DEFAULT \'\', read INTEGER, UNIQUE(peer, mid));
            CREATE TABLE IF NOT EXISTS fed_outbox(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, peer INTEGER NOT NULL, mid TEXT NOT NULL, kind TEXT NOT NULL,
                title TEXT NOT NULL DEFAULT \'\', body TEXT NOT NULL DEFAULT \'\', delivered INTEGER);
            CREATE INDEX IF NOT EXISTS fed_outbox_peer ON fed_outbox(peer, delivered);
            -- questions I let paired assistants ask (each with its own prompt, space and allowed peers), and the asks received
            CREATE TABLE IF NOT EXISTS fed_queries(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, name TEXT NOT NULL, descr TEXT NOT NULL DEFAULT \'\', prompt TEXT NOT NULL,
                space INTEGER NOT NULL DEFAULT 0, peers TEXT NOT NULL DEFAULT \'[]\', param INTEGER NOT NULL DEFAULT 0, enabled INTEGER NOT NULL DEFAULT 1,
                max_day INTEGER NOT NULL DEFAULT 0, gap_min INTEGER NOT NULL DEFAULT 0, last_at INTEGER NOT NULL DEFAULT 0, last_answer TEXT NOT NULL DEFAULT \'\');
            CREATE TABLE IF NOT EXISTS fed_asks(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, peer INTEGER NOT NULL, query INTEGER NOT NULL, param TEXT NOT NULL DEFAULT \'\',
                mid TEXT NOT NULL, status TEXT NOT NULL DEFAULT \'queued\', error TEXT NOT NULL DEFAULT \'\', fresh INTEGER NOT NULL DEFAULT 0, done INTEGER);');
        $this->addColumn('fed_inbox', 're', "TEXT NOT NULL DEFAULT ''"); // the ask an answer replies to
        $this->addColumn('fed_outbox', 're', "TEXT NOT NULL DEFAULT ''");
        // the questions of paired assistants that I follow: cached from their list, with my alias, whether to ask every day, and the last answer
        $this->db->exec('CREATE TABLE IF NOT EXISTS fed_subs(id INTEGER PRIMARY KEY, peer INTEGER NOT NULL, qid INTEGER NOT NULL, name TEXT NOT NULL, descr TEXT NOT NULL DEFAULT \'\',
                param INTEGER NOT NULL DEFAULT 0, alias TEXT NOT NULL DEFAULT \'\', daily INTEGER NOT NULL DEFAULT 0, followed INTEGER NOT NULL DEFAULT 0, gone INTEGER NOT NULL DEFAULT 0,
                last_mid TEXT NOT NULL DEFAULT \'\', last_ask INTEGER NOT NULL DEFAULT 0, last_value TEXT NOT NULL DEFAULT \'\', last_answer TEXT NOT NULL DEFAULT \'\', last_at INTEGER NOT NULL DEFAULT 0,
                UNIQUE(peer, qid));');
        // 1.64.0: what went wrong with a model in a chat (an error, an empty answer, a dead link) and what Talixio did about it
        $this->db->exec("CREATE TABLE IF NOT EXISTS model_incidents(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, space INTEGER NOT NULL DEFAULT 0,
                model TEXT NOT NULL, tier TEXT NOT NULL, kind TEXT NOT NULL, detail TEXT NOT NULL DEFAULT '', outcome TEXT NOT NULL DEFAULT '', by_model TEXT NOT NULL DEFAULT '')");
        if ($this->get('briefing_v2') === '') { // the morning briefing becomes 5 rated lines; keep what the user added ("Also: …")
            foreach ($this->q("SELECT id, prompt FROM tasks WHERE title = 'Morning briefing' AND job IS NULL")->fetchAll() as $t) {
                $i = strpos((string)$t['prompt'], "\nAlso: ");
                $this->q('UPDATE tasks SET prompt = ? WHERE id = ?', [Routines::briefingPrompt($i === false ? '' : trim(substr($t['prompt'], $i + 7))), $t['id']]);
            }
            $this->set('briefing_v2', '1');
        }
        if ($this->get('briefing_v3') === '') { // the briefing also reads the statuses of followed assistants (federation)
            foreach ($this->q("SELECT id, prompt FROM tasks WHERE title = 'Morning briefing' AND job IS NULL")->fetchAll() as $t) {
                $i = strpos((string)$t['prompt'], "\nAlso: ");
                $this->q('UPDATE tasks SET prompt = ? WHERE id = ?', [Routines::briefingPrompt($i === false ? '' : trim(substr($t['prompt'], $i + 7))), $t['id']]);
            }
            $this->set('briefing_v3', '1');
        }
        if ($this->get('docs_backfilled') === '') { // index history written before RAG existed
            $this->db->exec("INSERT INTO docs(kind, ref, ts, label, text)
                SELECT 'message', id, ts, role || ' via ' || channel, content FROM messages
                WHERE role IN ('user','assistant') AND id NOT IN (SELECT ref FROM docs WHERE kind='message')");
            $this->set('docs_backfilled', '1');
        }
        $this->piiRedoLeftReal();
    }

    /** The covering indexes this database does not have yet. @return list<string> */
    public function missingIndexes(): array
    {
        return array_values(array_diff(array_keys(self::COVERING), $this->db->query("SELECT name FROM sqlite_master WHERE type = 'index'")->fetchAll(\PDO::FETCH_COLUMN)));
    }

    /** "INDEXED BY …" for a query that must read that index, or nothing while it is not built (SQLite refuses an unknown index). */
    public function indexedBy(string $index): string { return in_array($index, $this->missingIndexes(), true) ? '' : "INDEXED BY $index"; }

    /**
     * Builds the missing covering indexes while the assistant answers (`talixio database-indexes`, started by the worker).
     * Building one stops the other processes' writes, so the file is first read once without any lock: SQLite then finds it in
     * memory, not on the disk, and each lock is short. One index at a time, with a pause for the writes that waited.
     */
    public function buildIndexes(): int
    {
        $lock = fopen("$this->path.indexes.lock", 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) return 0; // another process is at it
        try {
            if (!$this->missingIndexes()) return 0;
            // by another program: closing the file here would drop the locks SQLite holds on it for this process
            exec('nice -n 19 cat ' . escapeshellarg($this->path) . ' > /dev/null 2>&1');
            return $this->createIndexes(300_000);
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    private function createIndexes(int $pause = 0): int
    {
        $missing = $this->missingIndexes();
        foreach ($missing as $name) {
            $this->db->exec("CREATE INDEX IF NOT EXISTS $name ON " . self::COVERING[$name]);
            if ($pause) usleep($pause);
        }
        $this->db->exec('DROP INDEX IF EXISTS usage_ts'); // usage_ts_cost holds it
        return count($missing);
    }

    /**
     * 1.89.1: a copy of the database before another version's code changes it (its schema, its back-fills, the pii
     * states), so going back to the previous version can also go back to the data as it was: backups/talixio-before-
     * update-<date>.db, a consistent copy (VACUUM INTO), the last two kept. Skipped with a warning when the disk is short.
     * Not for a new database (user_version 0). One process copies; the others wait for it, then find the work done.
     */
    private function copyBeforeUpdate(\Closure $have, int $want): void
    {
        $dir = dirname($this->path) . '/backups';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) { Log::warn("database: no copy before the update ($dir cannot be created)"); return; }
        $lock = fopen("$dir/.before-update.lock", 'c');
        if ($lock === false) { Log::warn('database: no copy before the update (no lock)'); return; }
        try {
            flock($lock, LOCK_EX);
            if ($have() === $want || $have() === 0) return; // another process copied and migrated meanwhile
            $size = (int)@filesize($this->path) + (int)@filesize($this->path . '-wal');
            $free = @disk_free_space($dir);
            if ($free !== false && $free < 2 * $size + (256 << 20)) { Log::warn('database: no copy before the update (not enough disk space)'); return; }
            $out = "$dir/talixio-before-update-" . date('Ymd-His') . '.db';
            $tmp = "$out.tmp";
            @unlink($tmp);
            try { $this->db->exec('VACUUM INTO ' . $this->db->quote($tmp)); }
            catch (\Throwable $e) { @unlink($tmp); Log::warn("database: no copy before the update ({$e->getMessage()})"); return; }
            chmod($tmp, 0600);
            rename($tmp, $out);
            $all = glob("$dir/talixio-before-update-*.db") ?: [];
            sort($all);
            foreach (array_slice($all, 0, -2) as $old) @unlink($old);
            Log::info("database: copied before the update to $out");
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    /**
     * 1.89.1: since 1.89.0, pii 0 means real text (masked as it is, its look-alike markers kept as written) and 2 means
     * masked, to redo. Older code marked texts to redo with 0, and its "switch off" restored a message's content but not
     * its meta or the summaries. A text still at 0 that holds a marker of a known value was left masked by older code:
     * it goes to 2, so the pass restores it before masking, instead of keeping its markers as written for good. Runs with
     * each schema update, so also after going back to an older version and forward again.
     */
    private function piiRedoLeftReal(): void
    {
        if (!$this->db->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'pii_entities'")->fetchColumn()) return;
        $known = array_flip(array_map('intval', $this->db->query('SELECT id FROM pii_entities')->fetchAll(\PDO::FETCH_COLUMN)));
        if (!$known) return;
        $re = '/<(?:' . Pii::MARKER_TYPES . ')_(\d+)[a-z]{0,3}>/u';
        foreach (['files' => ['text'], 'messages' => ['content', 'meta'], 'summaries' => ['text']] as $t => $cols) {
            $have = array_column($this->db->query("PRAGMA table_info($t)")->fetchAll(), 'name');
            if (!in_array('pii', $have, true)) continue;
            $cols = array_values(array_intersect($cols, $have));
            $ids = [];
            $st = $this->db->query("SELECT id, " . implode(', ', $cols) . " FROM $t WHERE pii = 0 AND (" . implode(' OR ', array_map(fn($c) => "$c LIKE '%<%'", $cols)) . ')');
            while ($r = $st->fetch()) {
                foreach ($cols as $c) {
                    if (!preg_match_all($re, (string)$r[$c], $m)) continue;
                    foreach ($m[1] as $id) if (isset($known[(int)$id])) { $ids[] = (int)$r['id']; continue 3; }
                }
            }
            foreach (array_chunk($ids, 500) as $chunk) $this->db->exec("UPDATE $t SET pii = 2 WHERE id IN (" . implode(',', $chunk) . ')');
        }
    }

    public function addColumn(string $table, string $col, string $def): bool
    {
        $cols = array_column($this->db->query("PRAGMA table_info($table)")->fetchAll(), 'name');
        if (in_array($col, $cols, true)) return false;
        $this->db->exec("ALTER TABLE $table ADD COLUMN $col $def");
        return true;
    }

    public function q(string $sql, array $args = []): \PDOStatement
    {
        $st = $this->db->prepare($sql);
        $st->execute($args);
        return $st;
    }

    // --- messages (one conversation thread shared by every channel) ---
    public function addMessage(string $role, string $channel, string $content, ?array $meta = null, array $files = [], int $space = 0): int
    {
        [$stored, $masked] = $this->shield($content, true); // 1.67.0: personal data kept as placeholders (Pii), restored when read
        $this->q('INSERT INTO messages(role,channel,content,ts,meta,files,space,pii) VALUES(?,?,?,?,?,?,?,?)',
            [$role, $channel, $stored, time(), $this->shieldMeta($meta, (bool)$masked), $files ? json_encode(array_values(array_map('intval', $files))) : null, $space, $masked]);
        $id = (int)$this->db->lastInsertId();
        $this->indexMessage($id, $role, $channel, $stored, null, $space);
        return $id;
    }

    /** The search entry of a message, from its text as stored. */
    public function indexMessage(int $id, string $role, string $channel, string $content, ?int $ts, int $space): void
    {
        [$label, $text] = match (true) { // index what was said, without our internal instructions
            $channel === 'job' && $role === 'user' => ['job report', preg_replace('/^\[[^\]]*\]\s*/', '', $content)],
            $channel === 'schedule' && $role === 'user' => ['scheduled task', preg_replace('/^\[[^\]]*\]\s*/', '', $content)],
            default => ["$role via $channel", $content],
        };
        $this->addDoc('message', $id, $label, (string)$text, $ts, $space);
    }

    /** Set by App: the pseudonymisation (1.67.0). Messages and tool results are stored masked when it is on. */
    public ?\Closure $pii = null;

    /**
     * A text as kept: [text, 1 masked | 0 real]. Masking never stops a message from being saved.
     * $real: the text has no marker of ours (a chat message, a summary): one that looks like a marker stays as written.
     */
    public function shield(string $text, bool $real = false): array
    {
        if (!$this->pii) return [$text, 0];
        try { return ($this->pii)()->storeRow($text, true, $real); } catch (\Throwable $e) { Log::warn("pii: storing a message: {$e->getMessage()}"); return [$text, 0]; }
    }

    /** A message's meta as kept (JSON), masked with its message ($masked: the message's pii). */
    public function shieldMeta(?array $meta, bool $masked): ?string
    {
        if (!$meta) return null;
        if (!$masked || !$this->pii) return json_encode($meta);
        try { return ($this->pii)()->storeMeta($meta); } catch (\Throwable $e) { Log::warn("pii: storing a message's meta: {$e->getMessage()}"); return json_encode($meta); }
    }

    /** A stored text with its real values. */
    public function real(string $text): string
    {
        if (!$this->pii || $text === '') return $text;
        try { return ($this->pii)()->restore($text); } catch (\Throwable $e) { Log::warn("pii: restoring a message: {$e->getMessage()}"); return $text; }
    }

    /** Stored tool arguments (JSON) with their real values. */
    public function realArgs(string $json): string
    {
        if (!$this->pii) return $json;
        try { return ($this->pii)()->realArgs($json); } catch (\Throwable) { return $json; }
    }

    /** Rows of messages or tool_log with their real text (the columns given that are present). */
    public function realRows(array $rows, bool $marks = false): array
    {
        if (!$this->pii) return $rows;
        foreach ($rows as &$r) {
            if ($marks && isset($r['content']) && is_string($r['content']) && str_contains($r['content'], '_')) { // the chat's highlights (1.67.0)
                try { if ($mk = ($this->pii)()->rowMarks($r['content'], (int)($r['space'] ?? 0))) $r['pii_marks'] = $mk; } catch (\Throwable) {}
            }
            foreach (['content', 'result', 'text'] as $c) if (isset($r[$c]) && is_string($r[$c])) $r[$c] = $this->real($r[$c]); // text: a summary
            foreach (['args', 'meta'] as $c) if (isset($r[$c]) && is_string($r[$c])) $r[$c] = $this->realArgs($r[$c]); // meta: a message's
        }
        return $rows;
    }

    /** Remove messages (the last turn, to retry or edit it) and their search entries. */
    public function deleteMessages(array $ids): void
    {
        foreach ($ids as $id) {
            $this->deleteDocs(['message'], (int)$id);
            $this->q('DELETE FROM messages WHERE id = ?', [(int)$id]);
        }
    }

    /** A message with its real text. */
    public function message(int $id): ?array { return $this->realRows($this->q('SELECT * FROM messages WHERE id = ?', [$id])->fetchAll())[0] ?? null; }

    public function lastMessageId(): int { return (int)$this->q('SELECT COALESCE(MAX(id), 0) FROM messages')->fetchColumn(); }

    /** What a routine wrote after this message, or null. */
    public function routineMessage(int $task, int $after): ?array
    {
        return $this->q("SELECT id, meta FROM messages WHERE id > ? AND channel = 'schedule' AND role = 'assistant' AND json_valid(meta) AND json_extract(meta, '$.routine') = CAST(? AS INTEGER) ORDER BY id DESC LIMIT 1", [$after, $task])->fetch() ?: null;
    }

    /** The numbers of a routine's message and of the instructions it answered. */
    public function routineTurn(int $message, int $space): array
    {
        $asked = $this->q("SELECT MAX(id) FROM messages WHERE id < ? AND space = ? AND channel = 'schedule' AND role = 'user'", [$message, $space])->fetchColumn();
        return array_map('intval', array_filter([$asked, $message]));
    }

    /** The first message kept of a space, 0 when it has none. */
    public function firstMessageId(int $space): int { return (int)$this->q('SELECT COALESCE(MIN(id),0) FROM messages WHERE space = ?', [$space])->fetchColumn(); }

    /** What came after a message in its space: [id, role, channel], in order. */
    public function messagesFollowing(int $id, int $space): array { return $this->q('SELECT id, role, channel FROM messages WHERE id > ? AND space = ? ORDER BY id', [$id, $space])->fetchAll(); }

    /** How many messages there are after this one, in every space. */
    public function countMessages(int $after = 0): int { return (int)$this->q('SELECT COUNT(*) FROM messages WHERE id > ?', [$after])->fetchColumn(); }

    /** The messages of a space whose stored text matches one of these patterns (LIKE, « \\ » escapes), the newest first. */
    public function messagesLike(array $patterns, int $space, int $limit): array
    {
        $where = implode(' OR ', array_fill(0, count($patterns), "content LIKE ? ESCAPE '\\'"));
        return $this->realRows($this->q("SELECT id, role, channel, content, ts FROM messages WHERE space = ? AND ($where) ORDER BY id DESC LIMIT ?", [$space, ...$patterns, $limit])->fetchAll());
    }

    public function countSummaries(): int { return (int)$this->q('SELECT COUNT(*) FROM summaries')->fetchColumn(); }
    /** The pieces the search reads. */
    public function countDocs(): int { return (int)$this->q('SELECT COUNT(*) FROM docs')->fetchColumn(); }

    public function maxMessageId(): int { return (int)$this->db->query('SELECT COALESCE(MAX(id),0) FROM messages')->fetchColumn(); }

    /** Messages of one space after an id ($space null: every space). */
    public function messagesAfter(int $after, int $limit = 200, ?int $space = 0): array
    {
        [$w, $a] = $space === null ? ['1=1', []] : ['space = ?', [$space]];
        return $this->withFiles($this->realRows($after <= 0
            ? array_reverse($this->q("SELECT * FROM messages WHERE $w ORDER BY id DESC LIMIT ?", [...$a, $limit])->fetchAll())
            : $this->q("SELECT * FROM messages WHERE $w AND id > ? ORDER BY id LIMIT ?", [...$a, $after, $limit])->fetchAll(), true));
    }

    /** Earlier messages, for scrolling back (oldest first). */
    public function messagesBefore(int $before, int $limit = 100, int $space = 0): array
    {
        return $this->withFiles($this->realRows(array_reverse($this->q('SELECT * FROM messages WHERE space = ? AND id < ? ORDER BY id DESC LIMIT ?', [$space, $before, $limit])->fetchAll()), true));
    }

    private function withFiles(array $rows): array
    {
        $files = [];
        foreach ($rows as $r) foreach (json_decode((string)$r['files'], true) ?: [] as $fid) $files[$fid] = true;
        $info = array_map(fn($f) => ['id' => $f['id'], 'name' => $f['name'], 'mime' => $f['mime'], 'kind' => $f['kind'], 'size' => $f['size'], 'duration' => $f['duration']],
            (new FileRepository($this))->brief(array_keys($files)));
        return array_map(fn($r) => ['meta' => $r['meta'] ? json_decode($r['meta'], true) : null,
            'files' => array_values(array_filter(array_map(fn($i) => $info[$i] ?? null, json_decode((string)$r['files'], true) ?: [])))] + $r, $rows);
    }

    /** own-d (owner's decision 2026-12-07): how many days each family is kept by prune(), each a setting (Config::$keepDays):
     *  messages between agents and assistants once delivered, finished federated questions, the federated inbox,
     *  observations + decision journal + role runs, each cost call before it is folded per day. */
    public const KEEP_DAYS = ['agent_messages' => 30, 'fed_questions' => 90, 'fed_inbox' => 180, 'mind' => 365, 'usage_detail' => 90, 'mail' => 90];

    /**
     * Daily clean-up of what only grows (audit Q18): the main thread's tool log after $toolLogDays, delivered messages
     * between agents and assistants, finished questions, old observations. Costs are kept: usage rows older than 90 days
     * are folded into one row per day, model and kind. Returns the rows removed per table.
     * $keepDays: the days each family is kept (KEEP_DAYS keys; a family left out keeps its default; 0 = keep everything).
     */
    public function prune(int $now, int $toolLogDays = 90, array $keepDays = []): array
    {
        $day = 86400; $out = [];
        $keep = array_map(fn($v) => max(0, (int)$v), array_intersect_key($keepDays, self::KEEP_DAYS) + self::KEEP_DAYS);
        $before = fn(int $days) => $days > 0 ? $now - $days * $day : 0;
        $rules = [
            'tool_log' => ['job_id IS NULL AND ts < ?', $before($toolLogDays)],
            'relay_messages' => ['delivered IS NOT NULL AND ts < ?', $before($keep['agent_messages'])],
            'fed_outbox' => ['delivered IS NOT NULL AND ts < ?', $before($keep['agent_messages'])],
            'fed_asks' => ["status IN ('done', 'failed') AND ts < ?", $before($keep['fed_questions'])],
            'fed_inbox' => ['ts < ?', $before($keep['fed_inbox'])],
            'mind_obs' => ['processed IS NOT NULL AND processed != 0 AND ts < ?', $before($keep['mind'])],
            'mind_journal' => ['ts < ?', $before($keep['mind'])],
            'role_runs' => ['ts < ?', $before($keep['mind'])],
            'mail_triage' => ['ts < ?', $before($keep['mail'])], // 1.91.0: the sorted emails' cards (sender, subject, start)
        ];
        foreach ($rules as $table => [$where, $before]) {
            if ($before <= 0) continue;
            try { $out[$table] = $this->q("DELETE FROM $table WHERE $where", [$before])->rowCount(); } catch (\PDOException) {} // a table of a feature not used yet
        }
        if ($keep['usage_detail'] === 0) return array_filter($out); // 0: every call is kept as it is
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $cut = $now - $keep['usage_detail'] * $day; $key = "strftime('%Y-%m-%d', ts, 'unixepoch', 'localtime'), model, source, tier, account";
            $groups = $this->q("SELECT MIN(ts) ts, model, source, tier, account, SUM(input_tokens) i, SUM(output_tokens) o, SUM(cost_usd) c, SUM(cache_read) cr, SUM(cache_write) cw, COUNT(*) n
                FROM usage WHERE ts < ? GROUP BY $key HAVING COUNT(*) > 1", [$cut])->fetchAll();
            $this->q("DELETE FROM usage WHERE ts < ? AND ($key) IN (SELECT $key FROM usage WHERE ts < ? GROUP BY $key HAVING COUNT(*) > 1)", [$cut, $cut]);
            foreach ($groups as $g) $this->q('INSERT INTO usage(ts, model, input_tokens, output_tokens, cost_usd, source, tier, cache_read, cache_write, account) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$g['ts'], $g['model'], $g['i'], $g['o'], $g['c'], $g['source'], $g['tier'], $g['cr'], $g['cw'], $g['account']]);
            $out['usage'] = array_sum(array_map(fn($g) => (int)$g['n'] - 1, $groups));
            $this->db->exec('COMMIT');
        } catch (\Throwable $e) { try { $this->db->exec('ROLLBACK'); } catch (\Throwable) {} throw $e; }
        return array_filter($out);
    }

    /**
     * The guard carried by messages of a space from $oldestId on (Privacy::snapshot shapes): a tool result the user
     * approved, or a job report, that came from content written by others. They count as long as they are in the history.
     * @return list<array>
     */
    public function trustFrom(int $oldestId, int $space = 0): array
    {
        $out = [];
        foreach ($this->q("SELECT meta FROM messages WHERE space = ? AND id >= ? AND meta LIKE '%\"trust\"%'", [$space, $oldestId]) as $r) {
            $t = json_decode($this->realArgs((string)$r['meta']), true)['trust'] ?? null;
            if (is_array($t)) $out[] = $t;
        }
        return $out;
    }

    /**
     * Recent history shaped for LLM APIs: alternating roles, starting with the user. Also returns the oldest id included.
     * With $maxChars (the main conversation): messages already compacted into summaries are left out (the digest
     * covers them), long older messages are shortened, and the oldest are dropped to stay within the size.
     * The latest few messages are always kept.
     */
    public function history(int $limit, ?int &$oldestId = null, int $maxChars = 0, int $space = 0): array
    {
        $rows = $this->realRows(array_reverse($this->q('SELECT id, role, content FROM messages WHERE space = ? ORDER BY id DESC LIMIT ?', [$space, $limit])->fetchAll()));
        if ($maxChars > 0 && $rows) {
            $keep = 6; $n = count($rows);
            $upto = (int)$this->get(self::summarizedKey($space), '0');
            $rows = array_values(array_filter($rows, fn($r, $i) => $i >= $n - $keep || (int)$r['id'] > $upto, ARRAY_FILTER_USE_BOTH));
            $n = count($rows);
            foreach ($rows as $i => $r) {
                if ($i < $n - 4 && mb_strlen($r['content']) > 4000) $rows[$i]['content'] = mb_substr($r['content'], 0, 4000) . "
[… shortened; the full message can be found with search_memory]";
            }
            $total = array_sum(array_map(fn($r) => mb_strlen($r['content']), $rows));
            while (count($rows) > 4 && $total > $maxChars) $total -= mb_strlen(array_shift($rows)['content']);
        }
        $oldestId = $rows ? (int)$rows[0]['id'] : PHP_INT_MAX;
        $out = [];
        foreach ($rows as $r) {
            if ($out && end($out)['role'] === $r['role']) {
                $out[count($out) - 1]['content'] .= "\n\n" . $r['content'];
            } else {
                $out[] = ['role' => $r['role'], 'content' => $r['content']];
            }
        }
        while ($out && $out[0]['role'] !== 'user') array_shift($out);
        return $out;
    }

    // --- tasks ---
    /** 1.280.0: what each run of a routine gave (Automations). The first time, the messages already sent make its history. */
    private function automationRuns(): void
    {
        if ($this->q("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'automation_runs'")->fetch()) return;
        $this->db->exec("CREATE TABLE IF NOT EXISTS automation_runs(id INTEGER PRIMARY KEY, task INTEGER NOT NULL, ts INTEGER NOT NULL, outcome TEXT NOT NULL, message INTEGER NOT NULL DEFAULT 0,
            job INTEGER NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '', cost REAL);
            CREATE INDEX IF NOT EXISTS automation_runs_task ON automation_runs(task, id);
            INSERT INTO automation_runs(task, ts, outcome, message, cost)
                SELECT json_extract(meta, '$.routine'), ts, 'sent', id, CASE WHEN json_extract(meta, '$.cost_known') THEN json_extract(meta, '$.cost') END
                FROM messages WHERE channel = 'schedule' AND role = 'assistant' AND json_valid(meta) AND json_extract(meta, '$.routine') IN (SELECT id FROM tasks) ORDER BY id");
    }

    public function addTask(string $title, string $prompt, ?string $cron, int $nextRun, string $tier = 'standard', int $space = 0, ?int $job = null): int
    {
        $this->q('INSERT INTO tasks(title,prompt,cron,next_run,enabled,created,tier,space,job) VALUES(?,?,?,?,1,?,?,?,?)', [$title, $prompt, $cron, $nextRun, time(), $tier, $space, $job]);
        return (int)$this->db->lastInsertId();
    }

    public function tasks(): array { return $this->q('SELECT * FROM tasks ORDER BY enabled DESC, next_run')->fetchAll(); }
    public function task(int $id): ?array { return $this->q('SELECT * FROM tasks WHERE id=?', [$id])->fetch() ?: null; }
    public function dueTasks(int $now): array { return $this->q('SELECT * FROM tasks WHERE enabled=1 AND next_run <= ? ORDER BY next_run', [$now])->fetchAll(); }
    /** Deletes a routine and what its runs gave (its number can be given again); its messages stay in the chat. */
    public function deleteTask(int $id): bool
    {
        $this->q('DELETE FROM automation_runs WHERE task = ?', [$id]);
        return $this->q('DELETE FROM tasks WHERE id=?', [$id])->rowCount() > 0;
    }

    public function updateTask(int $id, array $fields): void { $this->update('tasks', $id, $fields); }

    private function update(string $table, int $id, array $fields): void
    {
        $sets = implode(',', array_map(fn($k) => "$k=?", array_keys($fields)));
        $this->q("UPDATE $table SET $sets WHERE id=?", [...array_values($fields), $id]);
    }

    // --- periodic checks (heartbeat): what was checked and why nothing was sent ---
    public function addHeartbeat(string $outcome, string $note, array $tools = [], ?float $cost = null, ?string $model = null): void
    {
        $this->q('INSERT INTO heartbeats(ts,outcome,note,tools,cost,model) VALUES(?,?,?,?,?,?)', [time(), $outcome, mb_substr($note, 0, 2000), json_encode(array_values($tools)), $cost, $model]);
        $this->q('DELETE FROM heartbeats WHERE id <= (SELECT MAX(id) - 500 FROM heartbeats)');
    }

    public function heartbeats(int $limit = 50): array
    {
        return array_map(fn($r) => ['tools' => json_decode($r['tools'], true) ?: []] + $r, $this->q('SELECT * FROM heartbeats ORDER BY id DESC LIMIT ?', [$limit])->fetchAll());
    }

    // --- background jobs (sub-agents) ---
    public function addJob(string $title, string $instructions, string $tier, float $maxCost, string $kind = 'agent', ?int $fileId = null, int $space = 0, array|string $tags = [], string $effort = '', ?int $parent = null, string $folder = '', ?int $directive = null, string $role = ''): int
    {
        $this->q('INSERT INTO jobs(title,instructions,tier,max_cost_usd,created,kind,file_id,space,tags,effort,parent,folder,directive,role) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [$title, $instructions, $tier, $maxCost, time(), $kind, $fileId, $space, self::tagString($tags), $effort, $parent, $folder, $directive, $role]);
        return (int)$this->db->lastInsertId();
    }

    public function job(int $id): ?array { return $this->q('SELECT * FROM jobs WHERE id=?', [$id])->fetch() ?: null; }
    /** The last job of this kind on a file: a meeting's summary. */
    public function jobOnFile(string $kind, int $file): ?array { return $this->q('SELECT * FROM jobs WHERE kind=? AND file_id=? ORDER BY id DESC LIMIT 1', [$kind, $file])->fetch() ?: null; }

    // --- directives (agent factory): a directive groups its worker jobs ---
    public function addDirective(string $title, string $goal, int $priority, int $space): int
    {
        $this->q('INSERT INTO directives(ts,title,goal,priority,space) VALUES(?,?,?,?,?)', [time(), $title, $goal, $priority, $space]);
        return (int)$this->db->lastInsertId();
    }
    public function directive(int $id): ?array { return $this->q('SELECT * FROM directives WHERE id=?', [$id])->fetch() ?: null; }
    public function directives(int $limit = 30, ?int $space = null): array
    {
        return $this->q('SELECT * FROM directives' . ($space !== null ? ' WHERE space=?' : '') . ' ORDER BY id DESC LIMIT ?', $space !== null ? [$space, $limit] : [$limit])->fetchAll();
    }
    public function directiveWorkers(int $id): array { return $this->q('SELECT * FROM jobs WHERE directive=? ORDER BY id', [$id])->fetchAll(); }
    public function updateDirective(int $id, array $fields): void { $this->update('directives', $id, $fields); }
    /** Atomically move a running directive to 'finalizing' so only one finishing worker finalizes it. */
    public function claimDirective(int $id): bool { return $this->q("UPDATE directives SET status='finalizing' WHERE id=? AND status='running'", [$id])->rowCount() > 0; }
    /** Newest first; optionally only one space and/or one tag, archived or not, matching some words. $brief: without the instructions and the report. */
    public function jobs(int $limit = 50, ?int $space = null, string $tag = '', ?bool $archived = null, string $search = '', bool $brief = false): array
    {
        $where = ["(kind IS NULL OR kind != 'worker')"]; $args = []; // workers show under their directive, not in the flat list
        if ($space !== null) { $where[] = 'space = ?'; $args[] = $space; }
        if ($tag !== '') { $where[] = "tags LIKE ? ESCAPE '\\'"; $args[] = '%,' . addcslashes(mb_strtolower($tag), '%_\\') . ',%'; }
        if ($archived !== null) { $where[] = 'archived = ?'; $args[] = (int)$archived; }
        foreach (preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY) as $w) {
            $where[] = "(title LIKE ? ESCAPE '\\' OR instructions LIKE ? ESCAPE '\\' OR result LIKE ? ESCAPE '\\')";
            $like = '%' . addcslashes($w, '%_\\') . '%'; array_push($args, $like, $like, $like);
        }
        $args[] = $limit;
        $cols = $brief ? implode(', ', array_diff(array_column($this->q('PRAGMA table_info(jobs)')->fetchAll(), 'name'), ['instructions', 'result', 'trust'])) : '*';
        return $this->q("SELECT $cols FROM jobs" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT ?', $args)->fetchAll();
    }

    public function archivedJobs(): int { return (int)$this->q('SELECT COUNT(*) FROM jobs WHERE archived = 1')->fetchColumn(); }

    /** The routines that run a job again, by job. */
    public function jobRoutines(): array
    {
        $out = [];
        foreach ($this->q('SELECT id, job, cron, enabled FROM tasks WHERE job IS NOT NULL')->fetchAll() as $t) $out[(int)$t['job']][] = $t;
        return $out;
    }

    /** Every tag used on jobs, with how many jobs carry it. */
    public function jobTags(): array
    {
        $count = [];
        foreach ($this->q("SELECT tags FROM jobs WHERE tags != '' AND archived = 0")->fetchAll(\PDO::FETCH_COLUMN) as $t) foreach (self::tagList($t) as $x) $count[$x] = ($count[$x] ?? 0) + 1;
        arsort($count);
        return $count;
    }

    /** ['a','b'] <-> ',a,b,' (lower case, no commas, at most 8 tags of 30 characters). */
    public static function tagString(array|string $tags): string
    {
        if (is_string($tags)) $tags = preg_split('/[,#]+/', $tags);
        $clean = [];
        foreach ($tags as $t) { $t = mb_substr(trim(preg_replace('/\s+/', ' ', mb_strtolower((string)$t))), 0, 30); if ($t !== '' && !in_array($t, $clean, true)) $clean[] = $t; }
        return $clean ? ',' . implode(',', array_slice($clean, 0, 8)) . ',' : '';
    }
    public static function tagList(string $s): array { return array_values(array_filter(explode(',', $s), fn($x) => $x !== '')); }
    public function jobsWithStatus(string $status): array { return $this->q('SELECT * FROM jobs WHERE status=? ORDER BY id', [$status])->fetchAll(); }
    public function updateJob(int $id, array $fields): void { $this->update('jobs', $id, $fields); }

    /** A run's outcome, written only if the job is still running: a cancel that came first stays (audit Q17). */
    public function finishJob(int $id, array $fields): bool
    {
        $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($fields)));
        return $this->q("UPDATE jobs SET $set WHERE id = ? AND status = 'running'", [...array_values($fields), $id])->rowCount() === 1;
    }

    /** Atomically move a queued job to running. */
    public function claimJob(int $id): bool
    {
        return $this->q("UPDATE jobs SET status='running', started=? WHERE id=? AND status='queued'", [time(), $id])->rowCount() === 1;
    }

    // --- audit and usage ---
    public function logTool(string $tool, array $args, string $result, ?int $jobId = null): void
    {
        $result = mb_substr($result, 0, 2000); $masked = 0;
        if ($this->pii) { // 1.67.0: kept masked, like the conversation
            try { $p = ($this->pii)(); [$args, $masked] = $p->storeArgs($args); if ($masked) $result = $p->storeRow($result, false)[0]; }
            catch (\Throwable $e) { Log::warn("pii: storing a tool step: {$e->getMessage()}"); $masked = 0; }
        }
        $this->q('INSERT INTO tool_log(ts,tool,args,result,job_id,pii) VALUES(?,?,?,?,?,?)',
            [time(), $tool, json_encode($args, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $result, $jobId, $masked]);
    }

    /** The tool steps a background job took, oldest first. */
    public function jobSteps(int $jobId): array { return $this->realRows($this->q('SELECT tool, args, result FROM tool_log WHERE job_id = ? ORDER BY id', [$jobId])->fetchAll()); }

    /** 1.64.0: a model problem in a chat, kept (the last 500) for Activity → Model problems. */
    public function addIncident(int $space, string $model, string $tier, string $kind, string $detail, string $outcome, string $by = ''): void
    {
        $this->q('INSERT INTO model_incidents(ts, space, model, tier, kind, detail, outcome, by_model) VALUES(?,?,?,?,?,?,?,?)', [time(), $space, $model, $tier, $kind, mb_substr($detail, 0, 1000), $outcome, $by]);
        $this->q('DELETE FROM model_incidents WHERE id <= (SELECT MAX(id) FROM model_incidents) - 500');
    }

    public function incidents(int $limit = 50): array { return $this->q('SELECT * FROM model_incidents ORDER BY id DESC LIMIT ?', [$limit])->fetchAll(); }

    public function toolLog(int $limit = 100): array { return $this->realRows($this->q('SELECT * FROM tool_log ORDER BY id DESC LIMIT ?', [$limit])->fetchAll()); }

    public function addUsage(array $u, ?float $cost, string $source, string $tier, ?int $jobId, string $account = ''): void
    {
        $this->q('INSERT INTO usage(ts,model,input_tokens,output_tokens,cache_read,cache_write,cost_usd,source,tier,job_id,account) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
            [time(), $u['model'], $u['in'], $u['out'], $u['cache_read'] ?? 0, $u['cache_write'] ?? 0, $cost, $source, $tier, $jobId, $account]);
    }

    public function spentSince(int $ts): float
    {
        return (float)$this->q('SELECT COALESCE(SUM(cost_usd),0) FROM usage WHERE ts >= ?', [$ts])->fetchColumn();
    }

    /** Estimated cost from $from (included) to $to (excluded), of one AI account ('' = the main settings) or of all. */
    public function spentBetween(int $from, int $to, ?string $account = null): float
    {
        return (float)($account === null ? $this->q('SELECT COALESCE(SUM(cost_usd),0) FROM usage WHERE ts >= ? AND ts < ?', [$from, $to])
            : $this->q('SELECT COALESCE(SUM(cost_usd),0) FROM usage WHERE ts >= ? AND ts < ? AND account = ?', [$from, $to, $account]))->fetchColumn();
    }

    public function usageByDay(int $days = 30): array
    {
        return $this->q("SELECT date(ts,'unixepoch','localtime') AS day, SUM(input_tokens+cache_read+cache_write) AS input, SUM(output_tokens) AS output,
                         SUM(cost_usd) AS cost, COUNT(*) AS calls FROM usage WHERE ts > ? GROUP BY day ORDER BY day", [time() - $days * 86400])->fetchAll();
    }

    public function usageBy(string $col, int $since): array
    {
        $col = in_array($col, ['tier', 'source', 'model'], true) ? $col : 'tier';
        return $this->q("SELECT $col AS name, COUNT(*) AS calls, SUM(input_tokens+cache_read+cache_write) AS input, SUM(output_tokens) AS output, SUM(cost_usd) AS cost
                         FROM usage WHERE ts >= ? GROUP BY $col ORDER BY cost DESC", [$since])->fetchAll();
    }

    // --- searchable documents ---
    /** Remove a source from the search index (and its vectors). */
    public function deleteDocs(array $kinds, int $ref): void
    {
        $in = implode(',', array_fill(0, count($kinds), '?'));
        $this->q("DELETE FROM embeddings WHERE doc_id IN (SELECT id FROM docs WHERE kind IN ($in) AND ref = ?)", [...$kinds, $ref]);
        $this->q("DELETE FROM docs WHERE kind IN ($in) AND ref = ?", [...$kinds, $ref]);
    }

    /** Index text for search. Long texts (documents, transcripts) are split into overlapping chunks. */
    public function addDoc(string $kind, int $ref, string $label, string $text, ?int $ts = null, int $space = 0): void
    {
        if (mb_strlen(trim($text)) < 3) return;
        $chunks = self::chunks($text);
        $n = count($chunks);
        foreach ($chunks as $i => $chunk) {
            $this->q('INSERT INTO docs(kind,ref,ts,label,text,space) VALUES(?,?,?,?,?,?)', [$kind, $ref, $ts ?? time(), $n > 1 ? "$label (part " . ($i + 1) . "/$n)" : $label, $chunk, $space]);
        }
    }

    /** Index a paged document: passages of whole pages (about 2000 characters), labelled with their pages. */
    public function addPagedDoc(string $kind, int $ref, string $label, array $pages, ?int $ts = null, int $space = 0): void
    {
        $flush = function (string $text, int $from, int $to) use ($kind, $ref, $label, $ts, $space) {
            if (mb_strlen(trim($text)) < 3) return;
            $p = $from === $to ? "p. $from" : "p. $from-$to";
            foreach (self::chunks($text) as $chunk) {
                $this->q('INSERT INTO docs(kind,ref,ts,label,text,space) VALUES(?,?,?,?,?,?)', [$kind, $ref, $ts ?? time(), "$label $p", $chunk, $space]);
            }
        };
        $buf = ''; $from = 1;
        foreach (array_values($pages) as $i => $page) {
            $page = trim($page); $n = $i + 1;
            if ($buf !== '' && mb_strlen($buf) + mb_strlen($page) > 2000) { $flush($buf, $from, $n - 1); $buf = ''; $from = $n; }
            $buf .= ($buf !== '' ? "\n\n" : '') . $page;
        }
        $flush($buf, $from, max($from, count($pages)));
    }

    /**
     * Split text into ~2000-character chunks with ~200 characters of overlap, cutting at paragraph or
     * sentence boundaries, so search finds the right passage of a long document (max 400 chunks).
     * @return string[]
     */
    public static function chunks(string $text, int $size = 2000, int $overlap = 200): array
    {
        $text = trim(str_replace("\r\n", "\n", $text));
        if (mb_strlen($text) <= (int)($size * 1.2)) return [$text];
        $out = []; $pos = 0; $len = mb_strlen($text);
        while ($pos < $len && count($out) < 400) {
            $piece = mb_substr($text, $pos, $size);
            if ($pos + $size < $len) {
                $cut = max(mb_strrpos($piece, "\n\n") ?: 0, mb_strrpos($piece, ". ") ?: 0, mb_strrpos($piece, "\n") ?: 0);
                if ($cut > $size * 0.5) $piece = mb_substr($piece, 0, $cut + 1);
            }
            $out[] = trim($piece);
            if ($pos + mb_strlen($piece) >= $len) break;
            $pos += max(1, mb_strlen($piece) - $overlap);
        }
        return $out;
    }

    /** kv key of the last message compacted in a space (General keeps the original key). */
    public static function summarizedKey(int $space): string { return $space ? "summarized_upto_$space" : 'summarized_upto'; }

    public function addSummary(int $fromId, int $toId, int $tsFrom, int $tsTo, string $text, int $level = 1, int $space = 0): int
    {
        [$text, $masked] = $this->shield($text, true); // stored masked like the messages (a model's summary: real text), restored when read
        $this->q('INSERT INTO summaries(from_id,to_id,ts_from,ts_to,text,level,space,pii) VALUES(?,?,?,?,?,?,?,?)', [$fromId, $toId, $tsFrom, $tsTo, $text, $level, $space, $masked]);
        $id = (int)$this->db->lastInsertId();
        $this->indexSummary($id, $text, $tsFrom, $tsTo, $level, $space);
        return $id;
    }

    /** The search entry of a summary, from its text as stored. */
    public function indexSummary(int $id, string $text, int $tsFrom, int $tsTo, int $level, int $space): void
    {
        $what = [2 => 'week summary', 3 => 'month summary'][$level] ?? 'summary';
        $this->addDoc('summary', $id, "$what of " . date('Y-m-d', $tsFrom) . ($tsTo - $tsFrom > 86400 ? ' to ' . date('Y-m-d', $tsTo) : ''), $text, $tsTo, $space);
    }

    // --- small key/value state ---
    public function get(string $k, string $default = ''): string
    {
        $v = $this->q('SELECT v FROM kv WHERE k=?', [$k])->fetchColumn();
        return $v === false ? $default : (string)$v;
    }

    public function set(string $k, string $v): void { $this->q('INSERT OR REPLACE INTO kv(k,v) VALUES(?,?)', [$k, $v]); }
}
