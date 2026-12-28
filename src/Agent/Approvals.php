<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Actions with outside effects (sending an email, adding to your calendar, submitting a web form)
 * wait for your approval: buttons in the web app, or "yes 12" / "no 12" in any chat channel.
 * A bare "yes" answers only when one request is pending from that same channel (or from an unattended run).
 */
final class Approvals
{
    /** The approved action running now (decide()), so the tool does not ask for it a second time (1.68.0). */
    public static ?array $current = null;

    public function __construct(private App $app) {}

    /** Called instead of running a sensitive tool. Returns what the model is told. */
    public function request(string $tool, array $args, string $summary, int $routine = 0): string
    {
        $id = $this->create($tool, $args, $summary, 'deferred', $routine);
        return "Waiting for the user's approval (request #$id): $summary. Nothing has been done yet; it will run only if they approve. Tell the user briefly what you're asking to do.";
    }

    /**
     * For actions that must happen now in a live session (a browser form): ask, then wait for the answer.
     * Returns true if approved within the time limit.
     */
    public function ask(string $tool, array $args, string $summary): bool
    {
        $id = $this->create($tool, $args, $summary, 'inline');
        $deadline = time() + $this->app->cfg->approvalWaitSeconds;
        while (time() < $deadline) {
            $a = $this->get($id);
            if ($a['status'] === 'held') { $this->release(); sleep(1); continue; } // a « yes » said aloud: « stop » can still cancel it
            if ($a['status'] !== 'pending') return $a['status'] === 'approved';
            sleep(2);
        }
        $this->expire($id);
        return false;
    }

    private function create(string $tool, array $args, string $summary, string $mode, int $routine = 0): int
    {
        $st = $this->app->store;
        $json = json_encode($args, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // 1.68.0: the same action asked again while the first request waits is that request (one approval, one notice)
        $same = $st->q("SELECT id FROM approvals WHERE status='pending' AND tool=? AND args=? AND space=? ORDER BY id DESC LIMIT 1", [$tool, $json, $this->app->space])->fetchColumn();
        if ($same !== false) {
            $st->q('UPDATE approvals SET taint = MAX(taint, ?) WHERE id = ?', [Privacy::$taint, $same]); // asked again after reading something more protected
            return (int)$same;
        }
        $st->q('INSERT INTO approvals(tool, args, summary, status, created, mode, space, channel, routine, taint) VALUES(?,?,?,?,?,?,?,?,?,?)',
            [$tool, $json, $summary, 'pending', time(), $mode, $this->app->space, $this->app->channel, $routine, Privacy::$taint]);
        $id = (int)$st->db->lastInsertId();
        // one notice per batch: no new email or message while an earlier request (last 30 minutes) still waits
        $waiting = (int)$st->q("SELECT COUNT(*) FROM approvals WHERE status='pending' AND id < ? AND created > ?", [$id, time() - 1800])->fetchColumn();
        if ($waiting) return $id;
        try {
            // away from the app, the notice is all there is to judge by: the arguments go with it (the summary shortens long text)
            $json = json_encode($args, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            $details = $args && mb_strlen($json) > 200 ? "\n\nDetails:\n" . mb_substr($json, 0, 1500) . (mb_strlen($json) > 1500 ? ' […]' : '') : '';
            $this->app->notifier()->notify(I18n::t($this->app, 'Approval needed'), "$summary$details\n\n" . I18n::t($this->app, 'Approve or refuse it in the app (request #{n}).', ['n' => $id]), $this->app->space, $this->app->privacy()->effective(), type: 'approval');
        } catch (\Throwable $e) {
            Log::warn("approval notify: {$e->getMessage()}");
        }
        return $id;
    }

    /** Characters of the detail on Talia's card; what is cut is marked, the app has it whole. */
    private const CARD_DETAIL = 600;

    /** How long a request read back aloud can be approved by a spoken « yes » (1.110.0). */
    public const SPOKEN_WINDOW = 30;

    /**
     * Talia reads this request aloud on this channel: from now on, for SPOKEN_WINDOW seconds, a spoken « yes » or « no »
     * answers it and nothing else (Agent::chat). Reading one forgets the others read before. Returns what to say.
     */
    public function readBack(int $id, string $channel): ?array
    {
        $a = $this->get($id);
        if (!$a || $a['status'] !== 'pending') return null;
        $st = $this->app->store;
        $st->q("UPDATE approvals SET read_at = NULL, read_channel = '' WHERE read_channel = ?", [$channel]);
        $st->q('UPDATE approvals SET read_at = ?, read_channel = ? WHERE id = ?', [time(), $channel, $id]);
        $st->set("talia.question.$channel", ''); // the last thing read is the one answered (a session's question, 1.119.0)
        $what = explode("\n", (string)$a['summary'])[0];
        // 1.118.0 (J1-3): the class is said with the request, so the answer it takes is known before answering
        $say = match ($this->app->voiceRules()->classOf((string)$a['tool'], json_decode((string)$a['args'], true) ?: [])) {
            'B' => I18n::t($this->app, 'Request #{id}: {what}. Say yes, then confirm on the screen; or no.', ['id' => $id, 'what' => $what]),
            'C' => I18n::t($this->app, 'Request #{id}: {what}. This one is approved in the app only; you can say no.', ['id' => $id, 'what' => $what]),
            default => I18n::t($this->app, 'Request #{id}: {what}. Yes or no?', ['id' => $id, 'what' => $what]),
        };
        return ['id' => $id, 'say' => $say, 'until' => time() + self::SPOKEN_WINDOW];
    }

    /** « plus tard » (1.223.0): nothing read back on this channel any more; the request stays pending. */
    public function forgetRead(string $channel): void
    {
        $this->app->store->q("UPDATE approvals SET read_at = NULL, read_channel = '' WHERE read_channel = ?", [$channel]);
    }

    /**
     * A request as Talia's decision card shows it (1.223.0, lot 3): what (the summary's first line), the rest of the summary
     * (what will leave), and how it is answered: a = « yes » said aloud (10 s to stop), b = « yes » then a touch, c = in the
     * app only. The letter is never shown or said: the card writes the gesture.
     */
    public function card(int $id): ?array
    {
        $a = $this->get($id);
        if (!$a) return null;
        $lines = explode("\n", (string)$a['summary']);
        $class = $this->app->voiceRules()->classOf((string)$a['tool'], json_decode((string)$a['args'], true) ?: []);
        $detail = trim(implode("\n", array_slice($lines, 1)));
        return ['id' => $id, 'what' => mb_substr(trim($lines[0]), 0, 200), 'detail' => mb_strlen($detail) > self::CARD_DETAIL ? mb_substr($detail, 0, self::CARD_DETAIL) . ' …' : $detail,
            'how' => strtolower($class), 'hold' => self::HOLD];
    }

    /** The request read back on this channel, still pending and within the window; null if none. */
    public function spokenTarget(string $channel): ?int
    {
        $id = $this->app->store->q("SELECT id FROM approvals WHERE status = 'pending' AND read_channel = ? AND read_at >= ? ORDER BY read_at DESC, id DESC LIMIT 1",
            [$channel, time() - self::SPOKEN_WINDOW])->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    public function pending(): array
    {
        $this->app->store->q("UPDATE approvals SET status='expired', decided=? WHERE status='pending' AND created < ?", [time(), time() - 7 * 86400]);
        return $this->app->store->q("SELECT * FROM approvals WHERE status='pending' ORDER BY id")->fetchAll();
    }

    /** What it asks no longer holds: nobody is asked any more, and nothing runs (1.323.0). */
    public function expire(int $id): void
    {
        $this->app->store->q("UPDATE approvals SET status = 'expired', decided = ? WHERE id = ? AND status = 'pending'", [time(), $id]);
    }

    /** « oui, mais … » (1.118.0): the request read back is set aside, nothing runs; the model prepares it again. */
    public function revise(int $id): ?array
    {
        $a = $this->get($id);
        if (!$a || $this->app->store->q("UPDATE approvals SET status = 'revised', decided = ? WHERE id = ? AND status = 'pending'", [time(), $id])->rowCount() !== 1) return null;
        return $a;
    }

    /** What this channel approved aloud and is still held (« stop » cancels it): id, summary, hold_until. */
    public function held(string $channel): array
    {
        return $this->app->store->q("SELECT id, summary, hold_until FROM approvals WHERE status = 'held' AND decided_channel = ? ORDER BY id", [$channel])->fetchAll();
    }

    public function get(int $id): ?array { return $this->app->store->q('SELECT * FROM approvals WHERE id=?', [$id])->fetch() ?: null; }

    /** Approve (run the action) or reject. Records the outcome in the conversation. Returns a short message. */
    public function decide(int $id, bool $approve, string $channel = 'web', int $hold = 0): string
    {
        $st = $this->app->store;
        $a = $this->get($id);
        if (!$a) return I18n::t($this->app, "There's no approval request #{id}.", ['id' => $id]);
        if ($a['status'] !== 'pending') return I18n::t($this->app, 'Request #{id} was already {status}.', ['id' => $id, 'status' => $a['status']]);
        // 1.116.0 (Talia, J1-6): a « yes » said aloud is held a few seconds before anything goes out; « stop » in that time cancels it
        $held = $approve && $hold > 0;
        // claim it atomically so two clicks can't run it twice
        if ($st->q("UPDATE approvals SET status=?, decided=?, decided_channel=?, hold_until=? WHERE id=? AND status='pending'",
            [$held ? 'held' : ($approve ? 'approved' : 'rejected'), time(), $channel, $held ? time() + $hold : null, $id])->rowCount() !== 1) {
            return I18n::t($this->app, 'Request #{id} was already handled.', ['id' => $id]);
        }
        $quiet = $channel !== 'web' && $this->app->privacy()->spaceLevel((int)$a['space']) !== 'internal'; // 1.67.4: a chat app outside gets no summary
        if (!$approve) {
            $msg = I18n::t($this->app, 'Cancelled: {what}', ['what' => $a['summary']]);
            $st->addMessage('assistant', 'approval', $msg, null, [], (int)$a['space']);
            return $quiet ? I18n::t($this->app, 'Cancelled #{id}.', ['id' => $id]) : $msg;
        }
        if ($held) return $quiet ? I18n::t($this->app, 'Approved #{id}. It goes ahead in {n} seconds: say « stop » to cancel.', ['id' => $id, 'n' => $hold])
            : I18n::t($this->app, 'Approved: {what}. It goes ahead in {n} seconds: say « stop » to cancel.', ['what' => $a['summary'], 'n' => $hold]);
        return $this->run($a, $channel);
    }

    /** How long a « yes » said aloud waits before the action goes ahead (1.116.0): the time to say « stop ». */
    public const HOLD = 10;

    /**
     * Held approvals whose time is up go ahead (the worker, and the app's polls when no worker runs). Each one is claimed
     * held → approved first, so two callers never run it twice. Returns how many went ahead.
     */
    public function release(?int $now = null): int
    {
        $now ??= time(); $st = $this->app->store; $n = 0;
        foreach ($st->q("SELECT * FROM approvals WHERE status = 'held' AND hold_until <= ? ORDER BY id", [$now])->fetchAll() as $a) {
            if ($st->q("UPDATE approvals SET status = 'approved' WHERE id = ? AND status = 'held'", [(int)$a['id']])->rowCount() !== 1) continue;
            $n++;
            if ($a['mode'] === 'inline') continue; // the waiting session carries on (ask())
            try { $this->run($a, (string)$a['decided_channel']); }
            catch (\Throwable $e) { Log::warn("held approval {$a['id']}: {$e->getMessage()}"); }
        }
        return $n;
    }

    /**
     * « Stop » (1.116.0, J1-6; PRD R249/R250): cancels what this channel has just approved and is still held. What already
     * went out is said honestly: it cannot be called back. Also stops the answer being written (chat_stop).
     * Returns ['stopped' => ids, 'gone' => ids, 'say' => text].
     */
    public function stop(string $channel): array
    {
        $st = $this->app->store; $now = time();
        $st->set('chat_stop', (string)microtime(true));
        $stopped = [];
        foreach ($st->q("SELECT * FROM approvals WHERE status = 'held' AND decided_channel = ? ORDER BY id", [$channel])->fetchAll() as $a) {
            if ($st->q("UPDATE approvals SET status = 'stopped', hold_until = NULL WHERE id = ? AND status = 'held'", [(int)$a['id']])->rowCount() !== 1) continue;
            $stopped[] = $a;
            $st->addMessage('assistant', 'approval', I18n::t($this->app, 'Stopped before it went ahead: {what}', ['what' => $a['summary']]), null, [], (int)$a['space']);
        }
        $gone = $stopped ? [] : $st->q("SELECT * FROM approvals WHERE status IN ('approved','done','failed') AND decided_channel = ? AND decided >= ? ORDER BY decided DESC, id DESC LIMIT 1",
            [$channel, $now - 120])->fetchAll();
        $name = fn(array $a) => $channel !== 'web' && $this->app->privacy()->spaceLevel((int)$a['space']) !== 'internal' ? '#' . $a['id'] : explode("\n", (string)$a['summary'])[0];
        $say = match (true) {
            count($stopped) === 1 => I18n::t($this->app, 'Stopped: {what}. Nothing went out.', ['what' => $name($stopped[0])]),
            count($stopped) > 1 => I18n::t($this->app, 'Stopped {n} approved actions. Nothing went out.', ['n' => count($stopped)]),
            (bool)$gone => I18n::t($this->app, 'Too late to stop: {what} already went ahead.', ['what' => $name($gone[0])]),
            default => I18n::t($this->app, 'Stopped.'),
        };
        return ['stopped' => array_map(fn($a) => (int)$a['id'], $stopped), 'gone' => array_map(fn($a) => (int)$a['id'], $gone), 'say' => $say];
    }

    /** Runs an approved action and records its result. */
    private function run(array $a, string $channel): string
    {
        $st = $this->app->store; $id = (int)$a['id'];
        $quiet = $channel !== 'web' && $this->app->privacy()->spaceLevel((int)$a['space']) !== 'internal';
        if ($a['mode'] === 'inline') return $quiet ? I18n::t($this->app, 'Approved #{id}. Continuing.', ['id' => $id]) : I18n::t($this->app, 'Approved: {what}. Continuing.', ['what' => $a['summary']]); // the waiting session carries on
        $before = $this->app->space; $this->app->setSpace((int)$a['space']);
        $was = Privacy::snapshot(); Privacy::trustAgain(); // what this one action reads is recorded with its result
        Privacy::adopt(['taint' => (int)$a['taint']]); // approved in another request: what the work had read still counts (Privacy::writeDown, sharedWrite)
        $current = self::$current; self::$current = ['tool' => $a['tool'], 'args' => json_decode($a['args'], true) ?: []];
        try { $result = Privacy::approved(fn() => $this->app->tools->execute($a['tool'], json_decode($a['args'], true) ?: [])); } // you approved this one action
        finally { self::$current = $current; $read = Privacy::snapshot(); Privacy::trustAgain(); Privacy::adopt($was); $this->app->setSpace($before); }
        $ok = !str_starts_with($result, 'error');
        $st->q('UPDATE approvals SET result=?, status=? WHERE id=?', [mb_substr($result, 0, 20000), $ok ? 'done' : 'failed', $id]);
        $head = I18n::t($this->app, $ok ? 'Done: {what}' : 'Failed: {what}', ['what' => $a['summary']]);
        $this->record($a, $read['untrusted'] ? ['untrusted' => true, 'private' => $read['private'], 'links' => $read['links']] : null);
        // 1.67.4: a chat app outside the app gets nothing of the action or its result above the Internal level (the app shows it all)
        if ($quiet || $channel !== 'web' && (int)$read['taint'] > 0) return I18n::t($this->app, $ok ? 'Done #{id}.' : 'Failed #{id}.', ['id' => $id]);
        return $head . "\n\n" . mb_substr($result, 0, 600) . (mb_strlen($result) > 600 ? ' […]' : ''); // a chat app gets the start
    }

    /**
     * The result in the conversation, kept whole (the assistant reads it when asked about it). Approvals decided one
     * after the other go into one message: the latest message, if it holds results of approvals from the last 30
     * minutes of the same routine (or none), is replaced by one holding them all; nine approved notes made nine
     * messages before (1.35.51). A page, an email or a connector's result replayed in the next turns is still
     * content written by others (Agent::chat): the trust goes with the message.
     */
    private function record(array $a, ?array $trust): void
    {
        $st = $this->app->store; $space = (int)$a['space']; $routine = (int)($a['routine'] ?? 0);
        $last = $st->q('SELECT * FROM messages WHERE space = ? ORDER BY id DESC LIMIT 1', [$space])->fetch() ?: null;
        $lm = $last ? (json_decode($st->realArgs((string)$last['meta']), true) ?: []) : []; // stored masked: its real values, masked again with the new message
        $ids = $last && $last['channel'] === 'approval' && is_array($lm['approvals'] ?? null) && (int)$last['ts'] > time() - 1800
            && (int)($lm['routine_approvals'] ?? 0) === $routine ? array_map('intval', $lm['approvals']) : [];
        $ids[] = (int)$a['id'];
        $rows = array_values(array_filter(array_map(fn($i) => $this->get($i), $ids)));
        $line = fn(array $r) => I18n::t($this->app, $r['status'] === 'done' ? 'Done: {what}' : 'Failed: {what}', ['what' => $r['summary']]);
        if (count($rows) === 1) $content = $line($rows[0]) . "\n\n" . self::block((string)$rows[0]['result'], 20000);
        else {
            $failed = count(array_filter($rows, fn($r) => $r['status'] !== 'done'));
            $title = $routine ? ($st->task($routine)['title'] ?? '') : '';
            $head = I18n::t($this->app, $failed ? '{n} approved actions, {failed} failed' : 'Done: {n} approved actions', ['n' => count($rows), 'failed' => $failed])
                . ($title !== '' ? ' ' . I18n::t($this->app, '(routine "{title}")', ['title' => $title]) : '');
            $content = $head . "\n\n" . implode("\n\n---\n\n", array_map(fn($r) => '**' . str_replace("\n", ' ', $line($r)) . "**\n\n" . self::block((string)$r['result'], 4000), $rows));
        }
        $trust = Privacy::merge([$lm['trust'] ?? null, $trust]);
        $meta = ['approvals' => $ids] + ($routine ? ['routine_approvals' => $routine] : []) + ($trust ? ['trust' => $trust] : []);
        if (count($ids) > 1) $meta['replaces'] = [(int)$last['id']];
        $st->addMessage('assistant', 'approval', $content, $meta, [], $space);
        // added first: deleting the latest message first would give the new one its id again, and the app would skip it
        if (count($ids) > 1) $st->deleteMessages([(int)$last['id']]);
    }

    /**
     * "Always allow": trust the site of a page request (or web search from Confidential spaces) for good, or let the
     * routine that asked do this again without asking after reading the web (Routines::allows), then approve.
     */
    public function always(int $id, string $channel = 'web'): string
    {
        $a = $this->get($id);
        $args = json_decode((string)($a['args'] ?? ''), true) ?: [];
        if ($a && $a['status'] === 'pending' && !HouseRules::on('approvals')) { // 1.257.0: with that rule, this once only
            $c = $this->app->cfg;
            if (in_array($a['tool'], ['fetch_url', 'browser_open'], true) && ($site = Config::siteOf((string)($args['url'] ?? ''))) !== '') {
                $c->webTrusted = array_values(array_unique([...$c->webTrusted, $site]));
                Settings::save($c->dataDir, ['TALIXIO_WEB_TRUSTED' => implode(',', $c->webTrusted)]);
            } elseif ($a['tool'] === 'web_search') {
                $c->webSearchTrusted = true;
                Settings::save($c->dataDir, ['TALIXIO_WEB_SEARCH_TRUSTED' => '1']);
            } elseif ((int)($a['routine'] ?? 0) && Routines::grantable($a['tool'])) {
                $this->app->routines()->grant((int)$a['routine'], $a['tool'], $args);
            }
        }
        return $this->decide($id, true, $channel);
    }

    /** A tool's result for the conversation: JSON indented in a code block, other text as is; very long ones cut. */
    public static function block(string $result, int $max): string
    {
        $data = json_decode($result, true);
        if (is_array($data)) $result = (string)json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $cut = mb_strlen($result) > $max;
        $result = $cut ? mb_substr($result, 0, $max) : $result;
        return (is_array($data) ? "```json\n" . str_replace('```', "``\u{200B}`", $result) . "\n```" : $result) . ($cut ? "\n[… cut at $max characters]" : '');
    }

    /** "yes", "oui 12", "no #3"... Returns [approve, id|null] or null if the text isn't an answer. */
    public static function parseReply(string $text): ?array
    {
        if (!preg_match('/^\s*(yes|y|oui|ok|okay|approve|go|vas-y|no|n|non|reject|cancel|annule)\b[\s#.!]*(\d+)?\s*[.!]?\s*$/iu', $text, $m)) return null;
        $word = mb_strtolower($m[1]);
        $id = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : null;
        if ($id === null && !in_array($word, ['yes', 'oui', 'approve', 'no', 'non', 'reject'], true)) return null; // "ok" alone is too vague
        return [in_array($word, ['yes', 'y', 'oui', 'ok', 'okay', 'approve', 'go', 'vas-y'], true), $id];
    }
}
