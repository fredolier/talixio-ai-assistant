<?php
declare(strict_types=1);
namespace Talixio;

/** The always-on loop: Telegram, scheduled tasks, heartbeat, background jobs, memory indexing. */
final class Worker
{
    private int $lastSummary = 0;
    private int $lastTeamDev = 0;
    private int $lastSessions = 0;
    private int $lastNews = 0;
    private int $lastHeld = 0;
    private int $lastInfraTeam = 0;
    private int $lastFirstCopies = 0;
    private int $lastBackupWatch = 0;
    private int $lastBatch = 0;
    private int $lastFed = 0;
    private int $lastEmail = 0;
    private int $lastSignal = 0;
    private int $lastMcp = 0;
    private int $lastTriage = 0;
    private int $lastQuotas = 0;
    /** Everything is indexed by meaning: seconds before looking again (a new message waits that long at most). */
    private const EMBED_REST = 15;
    private int $nextEmbed = 0;
    private int $started;

    public function __construct(private App $app) { $this->started = time(); }

    public function run(): never
    {
        $cfg = $this->app->cfg;
        Log::info('worker started: version ' . Version::get()['label'] . " provider={$cfg->provider} tiers=" . implode(',', array_map(fn(Tier $t) => "{$t->name}:{$t->label()}", $cfg->tiers))
            . " search={$cfg->search} embeddings={$cfg->embeddings} telegram=" . ($cfg->telegramToken ? 'on' : 'off')
            . ' email=' . ($this->app->email()->canReceive() ? 'in+out' : ($this->app->email()->canSend() ? 'out' : 'off'))
            . ' signal=' . ($this->app->signal()->enabled() ? 'on' : 'off') . ' ntfy=' . ($cfg->ntfyUrl ? 'on' : 'off') . " heartbeat={$cfg->heartbeatMinutes}m budget=\${$cfg->budgetDaily}/day,\${$cfg->budgetMonthly}/month tz={$cfg->timezone}");
        App::$inWorker = true;
        @unlink(Jobs::drainFile($cfg->dataDir)); // the update that asked for it is over
        try { Secrets::migrate($this->app); } catch (\Throwable $e) { Log::warn("secrets: {$e->getMessage()}"); } // before the settings' date is taken below
        $this->app->jobs()->recoverInterrupted();
        $this->app->files()->recoverInterrupted();
        try { (new Auth($this->app))->tellReset(); } catch (\Throwable $e) { Log::warn("sign-in reset: {$e->getMessage()}"); }
        if (!Commons::serves()) try { (new Faq($this->app))->sync(); } catch (\Throwable $e) { Log::warn("faq: {$e->getMessage()}"); } // the notes about this version, in /FAQ
        if ($this->app->store->get('briefing_tasks') === '') { // once: the morning briefing also lists the tasks board
            $this->app->store->q("UPDATE tasks SET prompt = REPLACE(prompt, ?, ?) WHERE title = 'Morning briefing'", ["3. Reminders and deadlines today and in the next 3 days (list_tasks, memory).",
                "3. Tasks (board_list with all_spaces): overdue, due today and in the next 3 days, blocked ones; then the next routines and reminders (list_tasks)."]);
            $this->app->store->set('briefing_tasks', '1');
        }
        if ($this->app->store->get('fix.merge_duplicates') === '') { // once: a name used twice in a folder becomes one file with versions
            try { $this->app->library()->mergeDuplicates(); } catch (\Throwable $e) { Log::warn("merging duplicates: {$e->getMessage()}"); }
            $this->app->store->set('fix.merge_duplicates', '1');
        }
        if ($this->app->store->get('pages_indexed') === '') { // once: PDFs indexed by page, so answers can cite pages
            foreach ($this->app->fileRepository()->paged() as $fid) {
                try { $this->app->files()->index($fid); } catch (\Throwable $e) { Log::warn("reindex $fid: {$e->getMessage()}"); }
            }
            $this->app->store->set('pages_indexed', '1');
        }
        $this->buildIndexes();
        $paused = Transfer::paused($this->app->store); // a copy on its way to another server, or the old server after a move
        if ($paused) Log::info("paused by a transfer ({$paused['reason']}, {$paused['url']}): no channels, no routines");
        $tg = $cfg->telegramToken !== '' && !$paused ? new Telegram($cfg, $this->app) : null;
        $settingsFile = Settings::file($cfg->dataDir);
        $settingsAt = @filemtime($settingsFile) ?: 0;
        while (true) {
            clearstatcache(true, $settingsFile);
            if ((@filemtime($settingsFile) ?: 0) !== $settingsAt && Jobs::runningCount() === 0) {
                Log::info('settings changed in the web app: restarting the worker to apply them');
                exit(0); // systemd restarts it with the new settings
            }
            $this->app->store->set('worker_seen', (string)time());
            if (($paused !== null) !== (Transfer::paused($this->app->store) !== null)) { Log::info('transfer pause changed: restarting the worker'); exit(0); } // channels on or off
            try {
                if ($tg) $tg->poll(Jobs::runningCount() > 0 ? 3 : 10); else sleep(3);
            } catch (\Throwable $e) {
                Log::error("telegram: {$e->getMessage()}");
                sleep(5);
            }
            $this->tick(time());
        }
    }

    public function tick(int $now): void
    {
        Library::$by = 'routine'; // what the worker's routines and jobs change
        try { $this->work($now); } finally { Library::$by = ''; }
    }

    private function work(int $now): void
    {
        if (Commons::serves()) { $this->keepCommons($now); return; }
        $app = $this->app;
        $store = $app->store;
        $this->guard('jobs', fn() => $app->jobs()->dispatch());
        $this->guard('approvals', fn() => $app->approvals()->release());
        $this->guard('merge requests', fn() => $app->mergeAsks()->look()); // 1.323.0
        $this->guard('gestures', fn() => $app->gestures()->remind());
        if ($now - $this->lastQuotas >= 60) { $this->lastQuotas = $now; $this->guard('quotas', fn() => $app->quotas()->check()); $this->guard('AI allowance', fn() => $app->aiGauge()->check()); } // adds up the month: once a minute is enough
        if (!Transfer::paused($store)) $this->guard('watchers', fn() => $app->watchers()->tick($now)); // 1.135.0 (J3-8): pages, certificates, dates; no model
        $this->guard('talia downloads', fn() => $app->taliaGet()->follow()); // the Android app, talia-pc.exe, the wake word's models
        $this->guard('conductor', function () use ($app) { $c = $app->conductor(); if ($c->busy()) $c->poll(); }); // advance Tier-D code sessions only when any is live
        $this->guard('pilot', fn() => $app->pilot()->tick($now)); // the assistant looks at agents' questions
        if (!Transfer::paused($store) && $now - $this->lastFed >= 60) { $this->lastFed = $now; $this->guard('federation', fn() => $app->federation()->tick($now)); } // other people's assistants: poll, and the daily digest
        $paused = Transfer::paused($store) !== null; // only this server's housekeeping: nothing that answers, sends or acts
        foreach ($paused ? [] : $store->dueTasks($now) as $t) {
            // advance first so a crash never makes a task fire twice
            try { $next = $t['cron'] ? Cron::next($t['cron'], $now) : null; }
            catch (\Throwable $e) { // a schedule that cannot be read (imported, restored): this routine is paused and said once, the others go on (audit Q11)
                $store->updateTask((int)$t['id'], ['enabled' => 0, 'next_run' => null]);
                Log::error("task {$t['id']}: bad schedule \"{$t['cron']}\": {$e->getMessage()}");
                $this->guard("task {$t['id']}", fn() => $app->notifier()->notify($t['title'], I18n::t($app, 'This routine was paused: its schedule "{cron}" cannot be read ({e}). Fix it in Routines.', ['cron' => $t['cron'], 'e' => $e->getMessage()]), (int)($t['space'] ?? 0), type: 'reminder'));
                continue;
            }
            $store->updateTask((int)$t['id'], $t['cron'] ? ['next_run' => $next, 'last_run' => $now] : ['enabled' => 0, 'next_run' => null, 'last_run' => $now]);
            if (!empty($t['job'])) { // a scheduled job: start it, its report comes when it is done
                try { $app->automations()->run($t); }
                catch (\Throwable $e) { $this->guard("task {$t['id']}", fn() => $app->notifier()->notify($t['title'], I18n::t($app, 'The scheduled job could not start: {e}', ['e' => $e->getMessage()]), (int)($t['space'] ?? 0), type: 'reminder')); }
                continue;
            }
            $this->guard("task {$t['id']}", function () use ($app, $t) {
                $say = $app->automations()->run($t); // '' when it had nothing new to say
                if ($say !== '') $app->notifier()->notify($t['title'], $say, (int)($t['space'] ?? 0), Agent::$lastLevel, type: 'reminder');
            });
        }
        $every = $app->cfg->heartbeatMinutes * 60;
        if (!$paused && $every > 0 && !$app->automations()->checksPaused() && $now - (int)$store->get('heartbeat_last', '0') >= $every && $app->ws->hasContent('HEARTBEAT.md')) {
            $store->set('heartbeat_last', (string)$now);
            $this->guard('heartbeat', function () use ($app) {
                $msg = $app->agent()->heartbeat();
                if ($msg !== null) $app->notifier()->notify($app->cfg->name, $msg, type: 'reminder');
            });
        }
        if (!$paused && $now - $this->lastSummary >= 600) {
            $this->lastSummary = $now;
            $this->guard('summary', fn() => (new Summarizer($app))->maybeRun($now));
            $this->guard('mind', fn() => $app->mind()->tick($now));
            $this->guard('knowledge', fn() => $app->knowledge()->tick($now)); // 1.44.0: digests and dossiers of the coding agents' work
            $this->guard('graph', fn() => $app->graph()->tick($now));
            $this->guard('billing', fn() => $app->billing()->sync(false, $now)); // every 6 hours at most
            $this->guard('visibility', fn() => $app->visibility()->tick($now)); // 1.202.0 (J5-4c): the site's statistics and the stars once a day; LinkedIn asked on Mondays
            if ($app->team()->configured()) $this->guard('team quotas', fn() => $app->team()->checkQuotas($now)); // 1.171.0: a team model near or at its daily cap, said once a day
            if ($app->team()->configured()) $this->guard('team update', fn() => $app->team()->noticeUpdate()); // 1.269.0: the version it announces, and how it went
        }
        if (!$paused && $now - $this->lastFirstCopies >= BackupProtect::FOLLOW_EVERY) { // 1.306.0: a machine added to the backups: how its first copy ends
            $this->lastFirstCopies = $now;
            $this->guard('first copies', fn() => $app->backupProtect()->follow($now));
        }
        if (!$paused && $now - $this->lastBackupWatch >= BackupWatch::EVERY) { // 1.307.0: a machine's backup that failed, told without being asked
            $this->lastBackupWatch = $now;
            $this->guard('backup watch', fn() => $app->backupWatch()->tick($now));
        }
        if (!$paused && $now - $this->lastInfraTeam >= InfraTeam::FOLLOW_EVERY && $app->team()->configured()) { // 1.209.0 (J5-1): the infrastructure pilot's reports
            $this->lastInfraTeam = $now;
            $this->guard('infra team', fn() => $app->infraTeam()->follow($now));
        }
        if (!$paused && $now - $this->lastSessions >= CodeSessions::FOLLOW_EVERY) { // 1.271.0: the link of a session just opened
            $this->lastSessions = $now;
            $this->guard('team sessions', fn() => $app->codeSessions()->follow($now));
        }
        if (!$paused && $now - $this->lastNews >= MissionNews::EVERY) { // 1.285.0: a mission that asks, ends or gets stuck
            $this->lastNews = $now;
            $this->guard('mission news', fn() => $app->missionNews()->tick($now));
        }
        if (!$paused) $this->guard('gaps', fn() => $app->gaps()->tick($now)); // 1.305.0: an improvement prepared by itself, once turned on
        if (!$paused) $this->guard('morning point', fn() => $app->morningPoint()->tick($now)); // 1.302.0: before the notices the night held, which it stands for
        if ($now - $this->lastHeld >= HeldNotices::EVERY) { // 1.289.0: the notices kept to be grouped, or for the morning
            $this->lastHeld = $now;
            $this->guard('held notices', fn() => $app->heldNotices()->send($now));
        }
        if (!$paused && $now - $this->lastTeamDev >= TeamDev::FOLLOW_EVERY && $app->team()->configured()) { // 1.173.0: a development objective given to the team, its end said once
            $this->lastTeamDev = $now;
            $this->guard('team dev', fn() => $app->teamDev()->follow($now));
            $this->guard('team missions', fn() => $app->teamMissions()->follow($now)); // 1.226.0: a mission given from the chat, its end said once
            $this->guard('team files', fn() => $app->teamFiles()->collect($now)); // 1.261.0: what its agents delivered, into the library
            $this->guard('team prospects', fn() => $app->teamMissions()->fromOthers($now)); // 1.245.0: the prospects of the missions Claude gave
            $this->guard('team visibility', fn() => $app->teamVisibility()->tick($now)); // the visibility objective: today's publication, its follow-up, Monday's point
            $this->guard('objectives week', fn() => $app->objectives()->week($now)); // 1.243.0: Monday's point of all running objectives, taken up by the assistant
        }
        if ($now - $this->lastBatch >= 60) { // answers of the Mistral batches (summaries, the Mind)
            $this->lastBatch = $now;
            $this->guard('batch', fn() => (new Batch($app))->poll($now));
            $this->guard('pii', fn() => $app->pii()->tick()); // pseudonymisation: masks (or restores) the library's stored texts, 40 files a minute
        }
        if (!$paused && $now - $this->lastSignal >= 5 && $app->signal()->enabled()) {
            $this->lastSignal = $now;
            $this->guard('signal', fn() => $app->signal()->poll());
        }
        if (!$paused && $now - $this->lastEmail >= 60 && $app->email()->canReceive()) {
            $this->lastEmail = $now;
            $this->guard('email', fn() => $app->email()->poll());
        }
        if (App::$inWorker) $this->guard('library', fn() => $app->files()->startIndexer());
        if (!$paused && $now - $this->lastTriage >= 900 && $app->triage()->enabled()) { // sort new emails every 15 minutes
            $this->lastTriage = $now;
            $this->guard('mail triage', fn() => $app->triage()->run());
        }
        if ($now - $this->lastMcp >= 6 * 3600 && $app->mcp()->servers()) { // connectors' tool lists
            $this->lastMcp = $now;
            $this->guard('connectors', fn() => $app->mcp()->refresh());
        }
        if ($now - (int)$store->get('catalogue_last', '0') >= 7 * 86400) { // the providers' live model lists, folded into the catalogue weekly
            $store->set('catalogue_last', (string)$now);
            $this->guard('catalogue', fn() => $app->catalogue()->refresh($now));
        }
        if ($this->every('models', 86400, $now)) $this->guard('model inventory', fn() => $app->modelUpdates()->tick($now)); // which models stop
        if ($now >= $this->nextEmbed) $this->guard('small vectors', fn() => $app->recall()->shrinkPending());
        if ($now >= $this->nextEmbed) $this->guard('embeddings', function () use ($app, $now) { if ($app->recall()->embedPending() === 0) $this->nextEmbed = $now + self::EMBED_REST; });
        if (App::$inWorker && $now - $this->started >= 900) $this->guard('speed', fn() => (new SpeedCheck($app))->due() && Background::start([PHP_BINARY, dirname(__DIR__, 2) . '/bin/talixio', 'speed'], '/dev/null'));
        if ($this->every('update', 600, $now)) $this->guard('update', fn() => $app->updater()->notifyIfNew());
        if ($app->backup()->due($now)) $this->guard('backup', fn() => Log::info('backup: ' . $app->backup()->nightly($now)));
        // hourly and daily housekeeping from when it last ran (not "in the first 15 s of the hour", which a slow tick missed: audit Q14)
        if ($this->every('hourly', 3600, $now)) {
            if (App::$inWorker) $this->buildIndexes(); // cut short the first time (a restart, a full disk)
            $this->guard('merges', fn() => $app->merges()->enforce()); // 1.286.0: an organisation's « always ask », at the agent team too
            $this->guard('tasks trash', fn() => $app->board()->purge());
            $this->guard('jobs archive', fn() => $app->jobs()->autoArchive($now));
            $this->guard('library trash', fn() => $app->library()->purgeTrash());
        }
        $this->guard('library changes', fn() => $app->library()->digest($now));
        if ($this->every('daily', 86400, $now)) {
            $this->guard('old shares', fn() => $app->shares()->purge());
            $this->guard('invited people', fn() => $app->guests()->purge());
            $this->guard('privacy journal', fn() => $app->privacy()->purge());
            $this->guard('database clean-up', function () use ($store, $now, $app) { if ($n = $store->prune($now, $app->cfg->toolLogDays, $app->cfg->keepDays)) Log::info('clean-up: ' . json_encode($n)); });
        }
        if ($paused) return;
        $this->guard('tasks calendar', fn() => $app->board()->syncGoogle());
        $this->guard('tasks reminder', fn() => $app->board()->remind($now));
        $this->guard('loose ends', fn() => $app->looseEnds()->nudge($now)); // 1.172.0: what newly hangs, once a day, no model
    }

    /** 1.259.0: a firm's common library has nobody of its own: its documents are read, indexed and saved, nothing else runs. */
    private function keepCommons(int $now): void
    {
        $app = $this->app;
        if (App::$inWorker) $this->guard('library', fn() => $app->files()->startIndexer());
        if ($now >= $this->nextEmbed) $this->guard('embeddings', function () use ($app, $now) { if ($app->recall()->embedPending() === 0) $this->nextEmbed = $now + self::EMBED_REST; });
        if ($app->backup()->due($now)) $this->guard('backup', fn() => Log::info('backup: ' . $app->backup()->nightly($now)));
        if ($this->every('hourly', 3600, $now)) $this->guard('library trash', fn() => $app->library()->purgeTrash());
        if ($this->every('daily', 86400, $now)) $this->guard('journal', fn() => $app->commons()->purge());
    }

    /** 1.237.0: the indexes an update adds to a big database, built beside the worker: nothing waits for them. */
    private function buildIndexes(): void
    {
        $this->guard('database indexes', function () {
            if ($this->app->store->missingIndexes()) Background::start([PHP_BINARY, dirname(__DIR__, 2) . '/bin/talixio', 'database-indexes'], $this->app->cfg->dataDir . '/database-indexes.log');
        });
    }

    /** Whether $seconds have passed since the last time this ran (kept in the database: a restart does not reset it). Marks it as run. */
    private function every(string $what, int $seconds, int $now): bool
    {
        $k = "worker_last_$what";
        if ($now - (int)$this->app->store->get($k, '0') < $seconds) return false;
        $this->app->store->set($k, (string)$now);
        return true;
    }

    private function guard(string $what, callable $fn): void
    {
        try {
            $fn();
            if (in_array($what, ['email', 'signal'], true)) $this->app->store->set("channel_error_$what", '');
        } catch (Abort $e) {
            Log::warn("$what: {$e->getMessage()}");
        } catch (\Throwable $e) {
            Log::error("$what: {$e->getMessage()}");
            if (in_array($what, ['email', 'signal'], true)) $this->app->store->set("channel_error_$what", date('Y-m-d H:i') . ' ' . $e->getMessage());
        }
    }
}
