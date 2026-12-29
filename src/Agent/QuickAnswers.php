<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What the server answers itself, without a model call: « yes » to a request, « stop », « read me the request », the status of
 * the objectives, the unpaid invoices… (cut out of Agent in 1.234.3). One object per message. Each method below looks for one
 * kind of ask: null means « not this one », and the next is tried; when none answers, the message goes to the model.
 *
 * To add an answer: a method that returns null or `$this->heard(); return $this->say(…)`, and its place in answer(). The order
 * matters: the voice comes first (a spoken « yes » must never fall through to the typed one).
 */
final class QuickAnswers
{
    /** What comes from no one's hand: a scheduled task, a job's report, the heartbeat. */
    private const UNATTENDED = ['schedule', 'job', 'heartbeat'];

    /** Set by « oui, mais … » (1.118.0): what the model is told about the request set aside. */
    public string $revise = '';

    private readonly bool $spoken;
    /** The message without the mark of the voice. */
    private readonly string $plain;
    /** The request just read back on the web, as the decision card shows it (1.223.0). */
    private ?array $readCard = null;

    public function __construct(private readonly App $app, private readonly string $channel, private readonly string $text, private readonly int $space)
    {
        $this->spoken = Agent::isSpoken($text);
        $this->plain = Agent::unspoken($text);
    }

    /** The reply, already kept in the conversation; null when the message is for the model. */
    public function answer(): ?string
    {
        return $this->later() ?? $this->tellAgent() ?? $this->sessionAnswer() ?? $this->spokenYes() ?? $this->yesBut()
            ?? $this->whatItWants() ?? $this->nightAndMorning() ?? $this->looseEnds() ?? $this->indicators() ?? $this->unpaid() ?? $this->money() ?? $this->business() ?? $this->visibility()
            ?? $this->prepareAction() ?? $this->machines() ?? $this->cveAndUpdates() ?? $this->addToBackups() ?? $this->whyNoBackup()
            ?? $this->goalStatus() ?? $this->stopGoal() ?? $this->codeSession() ?? $this->projectPoint() ?? $this->teamUpdate() ?? $this->stop() ?? $this->waiting()
            ?? $this->gotMyMessage() ?? $this->taliaVersion() ?? $this->cannotYet() ?? $this->agents() ?? $this->typedYes() ?? $this->capture();
    }

    /**
     * 1.111.0 (Talia, J1-5): « status? » (said or typed) from the agent board, project by project with how old each state is; a
     * name that is no project on the board goes to the model as usual. Asked apart: only once the channel may use the space.
     */
    public function boardStatus(): ?string
    {
        if (!$this->attended() || ($only = AgentHub::parseStatus($this->plain)) === null) return null;
        $hub = $this->app->agentHub();
        if ($only !== '' && !array_filter($hub->projects(), fn($p) => str_contains(mb_strtolower($p['project']), mb_strtolower($only)))) return null;
        $this->heard();
        return $this->say($hub->statusText($only), ['status' => true]);
    }

    // ---------- shared ----------

    /** Written or said by the user on a channel that proves it (an e-mail's From line is easy to forge). */
    private function attended(): bool { return $this->channel !== 'email' && !in_array($this->channel, self::UNATTENDED, true); }

    /** May this channel hear names (customers, machines, titles)? A chat app hears them only at the Internal level. */
    private function mayName(): bool { return $this->channel === 'web' || $this->internal(); }

    /** Is this conversation at the Internal level? Asked of its own space: App::space is only set once the turn starts. */
    private function internal(): bool { return $this->app->privacy()->effectiveIn($this->space) === 'internal'; }

    /** Keep the user's message, before the answer is worked out. */
    private function heard(): void { $this->app->store->addMessage('user', $this->channel, $this->text, null, [], $this->space); }

    /** Keep the reply and give it back. */
    private function say(string $reply, array $meta = []): string
    {
        $this->app->store->addMessage('assistant', $this->channel, $reply, $meta + ($this->spoken ? ['spoken' => true] : []), [], $this->space);
        return $reply;
    }

    /** What a phone behind its lock screen may not do: said, and nothing is done. */
    private function mustUnlock(): string
    {
        $this->heard();
        return $this->say(I18n::t($this->app, 'Unlock the phone for that, then ask again: nothing was done.'), ['locked' => true]);
    }

    // ---------- said aloud ----------

    /** 1.223.0 (lot 3): « plus tard » to what was just read back: it stays waiting, the spoken « yes » window closes. */
    private function later(): ?string
    {
        if (!$this->spoken || !self::isLater($this->plain)) return null;
        $approvals = $this->app->approvals(); $questions = $this->app->taliaQuestions();
        if (!$questions->asked($this->channel)) return null;
        $this->heard();
        $approvals->forgetRead($this->channel); $questions->forget($this->channel);
        return $this->say(I18n::t($this->app, 'Kept for later.'), ['later' => true]);
    }

    /**
     * 1.119.0 (J3-5, R190/R191): after a session's question was read aloud on this channel, the answer said aloud goes to that
     * session as yours: a letter, « A, mais … », « vas-y », « non », « réponds : … ». Anything else is an ordinary message.
     */
    private function sessionAnswer(): ?string
    {
        if (!$this->spoken) return null;
        if (($q = $this->app->taliaQuestions()->target($this->channel)) === null) return $this->answerOnScreen();
        $a = TaliaQuestions::parseAnswer($this->plain) ?? TaliaQuestions::byWord($this->plain, $this->app->taliaQuestions()->card($q)['options']);
        if ($a === null) return null;
        if ($this->app->locked) return $this->mustUnlock();
        if ($this->elsewhere("question:{$q['id']}")) return $this->notThatOne();
        $this->heard();
        $ask = $this->app->plainAsk(); // a permission keeps its « no »; one of several questions was read by itself
        if (TaliaQuestions::assent($this->plain) !== null && $q['state'] !== 'permission' && ($ask->card($q)['of'] > 1 ? $ask->narrow($q) : !$ask->whole($q))) return $this->notWhole();
        try { $reply = $this->app->taliaQuestions()->answer($q, $a, $this->channel); }
        catch (\InvalidArgumentException $e) { $reply = $e->getMessage(); }
        return $this->say($reply);
    }

    /** How long, in seconds, a question of the assistant's still waits for its « yes », and any other word of its own. */
    private const ASKED = 3600;
    private const JUST = 120;

    /**
     * 1.326.0: « oui, ça me convient » said with an agent's question open on the screen is its answer: the person's own words, sent once,
     * with nothing more to approve. Only a plain yes or no (TaliaQuestions::assent), only to the very turn the app shows (`about_turn`), never a
     * permission; the guards are those of « réponds à <agent> : … ». A form of several questions is begun aloud: one « yes » does not answer them all.
     */
    private function answerOnScreen(): ?string
    {
        $about = $this->app->about; $said = TaliaQuestions::assent($this->plain);
        if ($said === null || $this->app->aboutTurn === null || !str_starts_with($about, 'question:') || $this->app->approvals()->spokenTarget($this->channel) !== null) return null;
        if (!$this->attended() || !$this->internal() || Privacy::$untrusted || $this->app->driving || $this->app->voiceRules()->classOf('agent_answer') !== 'A') return null;
        $s = (new InFront($this->app, $this->space))->question();
        if ($s === null || $s['state'] !== 'waiting' || !$this->app->plainAsk()->asks($s)) return null;
        if ($this->otherTalk((string)$s['id'], (int)$s['updated'])) return null;
        if ($this->app->locked) return $this->mustUnlock();
        $this->heard(); $questions = $this->app->taliaQuestions();
        if ((int)$s['seq'] !== $this->app->aboutTurn) return $this->say(I18n::t($this->app, 'Nothing was sent: this agent has moved on since. Look at what it asks now.'));
        $c = $this->app->plainAsk()->card($s);
        if ($c['of'] > 1) { $r = $questions->read($s, $this->channel); return $this->say(I18n::t($this->app, 'There are several questions, one after the other.') . ' ' . $r['say'], ['question' => array_diff_key($r, ['say' => 1, 'ask' => 1, 'project' => 1]), 'trust' => ['untrusted' => true]]); }
        if (!$this->app->plainAsk()->whole($s)) return $this->notWhole();
        try { return $this->say($questions->answer($s, ['reply', $said], $this->channel), ['answered' => (string)$s['id']]); }
        catch (\InvalidArgumentException $e) { return $this->say($e->getMessage()); }
    }

    /** A « yes » would decide more than the question shown says. */
    private function notWhole(): string { return $this->say(I18n::t($this->app, 'Nothing was sent: the question on the screen does not say all that a « yes » would decide. Look at what there is to decide, answer in your own words, or have it asked again in full.')); }

    /**
     * Is the « yes » more likely said to the assistant? Its last message here is not that question's card nor the answer sent to an agent, and either was said
     * just now (within JUST), or came after the agent's question and asks something itself (within ASKED).
     */
    private function otherTalk(string $session, int $since): bool
    {
        $m = $this->app->store->q("SELECT content, ts, meta FROM messages WHERE space = ? AND role = 'assistant' ORDER BY id DESC LIMIT 1", [$this->space])->fetch();
        if (!$m) return false;
        $meta = json_decode($this->app->store->realArgs((string)$m['meta']), true) ?: [];
        if (($meta['question']['id'] ?? '') === $session) return false;
        $asks = (int)$m['ts'] >= $since && (str_contains((string)$m['content'], '?') || isset($meta['approval']) || isset($meta['confirm']) || isset($meta['question']) || isset($meta['gesture']));
        return isset($meta['answered']) ? false : (int)$m['ts'] > time() - ($asks ? self::ASKED : self::JUST);
    }

    /**
     * 1.110.0 (J0-1): a spoken « yes » approves only the request read back to you on this channel in the last moments
     * (Approvals::readBack), whatever number it names: a « oui » said to something else, or misheard, approves nothing, not even
     * the only request waiting (a routine's included). It never reaches the model either. Only the client reads a request back
     * (POST /api/approvals/N/read): no tool does, or a page read by the model could have one read back unheard.
     */
    private function spokenYes(): ?string
    {
        if (!$this->spoken || $this->channel === 'email' || ($ans = Approvals::parseReply($this->plain)) === null) return null;
        if ($this->app->locked) return $this->mustUnlock();
        [$yes, $said] = $ans;
        $read = $this->app->approvals()->spokenTarget($this->channel);
        if ($read !== null && $this->elsewhere("approval:$read")) return $this->notThatOne();
        $this->heard();
        $a = $read !== null ? $this->app->approvals()->get($read) : null;
        if ($read === null) return $this->say(I18n::t($this->app, 'Nothing was read back to you just now, so nothing is approved. Ask me to read the pending request, then answer.'));
        if ($said !== null && $said !== $read) return $this->say(I18n::t($this->app, 'The request read back to you is #{read}, not #{said}: nothing is approved. Answer again.', ['read' => $read, 'said' => $said]));
        // 1.118.0 (J1-3, R158): a spoken « yes » approves class A only; B waits for a touch on the screen; C, the app only
        $class = $a && $yes ? $this->app->voiceRules()->classOf((string)$a['tool'], json_decode((string)$a['args'], true) ?: []) : 'A';
        return match ($class) {
            'B' => $this->say($this->app->driving
                ? I18n::t($this->app, 'Request #{id} needs a touch on the screen: it will wait until you stop.', ['id' => $read])
                : I18n::t($this->app, 'Request #{id} goes out of the server: confirm it with a touch on the screen.', ['id' => $read]), ['confirm' => $read]),
            'C' => $this->say(I18n::t($this->app, 'Request #{id} is never approved by voice: open it in the app.', ['id' => $read])),
            default => $this->app->approvals()->decide($read, $yes, $this->channel, $yes ? Approvals::HOLD : 0), // it keeps its own reply
        };
    }

    /**
     * 1.118.0 (J1-3, R267): « oui, mais … » to a request read back sets it aside (nothing runs) and asks the model ($revise) to
     * prepare it again with the change, say the change back and ask again: a new request, read back in turn. Never answers.
     */
    private function yesBut(): ?string
    {
        if (!$this->spoken || ($but = self::parseYesBut($this->plain)) === null || ($read = $this->app->approvals()->spokenTarget($this->channel)) === null) return null;
        if ($this->app->locked) return $this->mustUnlock();
        if ($this->elsewhere("approval:$read")) return $this->notThatOne();
        if (($a = $this->app->approvals()->revise($read)) !== null)
            $this->revise = "## Answer to request #$read\nThe user answered the request read back to them, « " . explode("\n", (string)$a['summary'])[0]
                . " », with « yes, but »: $but\nThat request was set aside and nothing was done. Prepare the same action again with these changes (call the tool again: it asks for approval again), and say the change back in one sentence.";
        return null;
    }

    /** Something else than what was read aloud is open on the screen (1.321.0): the person answers what they see. */
    private function elsewhere(string $read): bool { return $this->app->about !== '' && $this->app->about !== $read; }

    private function notThatOne(): string
    {
        $this->heard();
        return $this->say(I18n::t($this->app, 'Nothing was sent: what I last read to you is not what is on your screen. Ask me what it wants, then answer.'));
    }

    /**
     * 1.116.0 (Talia, J1-6): « stop » said aloud cancels what was just approved on this channel and is still held, at once; what
     * already went ahead is said honestly (Approvals::stop).
     */
    private function stop(): ?string
    {
        if (!$this->spoken || !self::isStop($this->plain)) return null;
        $this->heard();
        return $this->say($this->app->approvals()->stop($this->channel)['say'], ['stop' => true]);
    }

    // ---------- the agents ----------

    /** 1.321.0: « qu'est-ce qu'elle veut de ce message ? », « que veut <agent> ? »: the message open on the screen, or the one named, read back. */
    private function whatItWants(): ?string
    {
        if (!$this->attended() || !$this->mayName() || ($r = (new InFront($this->app, $this->space))->read($this->plain, $this->channel)) === null) return null;
        $this->heard();
        return $this->say($r['say'], $r['meta']);
    }

    /**
     * 1.301.0: « réponds à <agent> : … », typed or said: sent at once, the person's own words to the agent they name. Same guards
     * as a session asked for below. Before the answer to a question read aloud: the agent named here may be another one. An answer to an agent made stricter by the person (VoiceRules) is not taken aloud.
     */
    private function tellAgent(): ?string
    {
        if (!$this->attended() || !$this->internal() || Privacy::$untrusted || ($this->spoken && $this->app->voiceRules()->classOf('agent_answer') !== 'A')) return null;
        try { $r = (new MissionTalk($this->app, $this->space))->tell($this->plain, $this->spoken, $this->channel); }
        catch (\InvalidArgumentException $e) { $r = ['say' => I18n::t($this->app, $e->getMessage()), 'meta' => []]; }
        return $r === null ? null : (isset($r['meta']['locked']) ? $this->mustUnlock() : $this->told($r));
    }

    /** 1.301.0: « où en est-on ? », « que font mes agents ? », « où en est <projet> ? »: every engine, what is asked first. */
    private function agents(): ?string
    {
        $r = $this->attended() && $this->mayName() ? (new MissionTalk($this->app, $this->space))->where($this->plain, $this->spoken, $this->channel) : null;
        return $r === null ? null : $this->told($r);
    }

    /** 1.305.0: « est-ce que <projet> a bien reçu mon message ? » */
    private function gotMyMessage(): ?string
    {
        $r = $this->attended() && $this->mayName() ? (new MissionTalk($this->app, $this->space))->got($this->plain) : null;
        return $r === null ? null : $this->told($r);
    }

    /** 1.305.0: « ai-je la bonne version de Talia ? » */
    private function taliaVersion(): ?string
    {
        if (!$this->attended() || !TaliaApp::asksVersion($this->plain)) return null;
        $this->heard();
        return $this->say($this->app->taliaApp()->versionText());
    }

    /** 1.305.0: « qu'est-ce que tu ne sais pas encore faire ? », « apprends à le faire », « prépare les améliorations dans … »: that word opens the session, where one may be opened by it. */
    private function cannotYet(): ?string
    {
        if (!$this->attended() || !$this->internal() || Privacy::$untrusted) return null;
        $ask = Gaps::parse($this->plain); $where = Gaps::parseWhere($this->plain); $gaps = $this->app->gaps();
        if ($ask === null && ($where === null || !$gaps->names($where))) return null; // « prépare les améliorations dans le contrat » is for the model
        if ($ask === 'list') { $this->heard(); $r = $gaps->text(); return $this->say($r['say'], $r['meta']); }
        $asked = $gaps->lastAsked($this->space); // before this one is kept
        $may = !$this->app->locked && (!$this->spoken || $this->app->voiceRules()->classOf('team_session_open', ['done' => '1']) === 'A');
        $this->heard();
        try {
            if ($where === null) return $this->say($gaps->learn($asked, $this->space, $may));
            return $this->say($may ? $gaps->choose($where) : I18n::t($this->app, 'Choose it in Projects, « What I cannot do yet », or write it to me: I do not change it by voice.'));
        } catch (\InvalidArgumentException $e) { return $this->say(($where === null ? I18n::t($this->app, 'Noted. ') : '') . $e->getMessage()); }
    }

    private function told(array $r): string
    {
        $this->heard();
        return $this->say($r['say'], ['agents' => true] + $r['meta']);
    }

    // ---------- the day, the business ----------

    /** 1.127.0 (J3-7): « mandat de nuit : … » before bed; « le point du matin » when up. */
    private function nightAndMorning(): ?string
    {
        if (!$this->attended()) return null;
        $night = self::parseNight($this->plain);
        if ($night === null && !self::isMorning($this->plain)) return null;
        if ($night !== null && $this->app->locked) return $this->mustUnlock();
        $this->heard();
        if ($night === null) return $this->say($this->morningText(), ['night' => false]);
        $set = $this->app->pilot()->setNight($night);
        return $this->say($set['text'] === '' ? I18n::t($this->app, 'Night mandate cleared.')
            : I18n::t($this->app, 'Noted until {time}: « {text} ». Your agents are answered by it tonight; what you keep for yourself waits for the morning. Say « le point du matin » when you are up.', ['time' => date('H:i', $set['until']), 'text' => $set['text']]), ['night' => true]);
    }

    /** 1.136.0 (J3-9): « qu'est-ce qui traîne ? »: the loose ends; titles only where they may be read. */
    private function looseEnds(): ?string
    {
        if (!$this->attended() || !LooseEnds::isAsk($this->plain)) return null;
        $this->heard();
        $ends = $this->app->looseEnds();
        return $this->say($this->mayName() ? $ends->text() : ($ends->brief() ?: I18n::t($this->app, 'Nothing is left hanging.')), ['loose_ends' => true]);
    }

    /** 1.139.0 (J3-10): « les indicateurs »: the week's rates from truths outside the agents. */
    private function indicators(): ?string
    {
        if (!$this->attended() || !Indicators::isAsk($this->plain)) return null;
        $this->heard();
        return $this->say($this->app->indicators()->text(), ['indicators' => true]);
    }

    /** 1.141.0 (J2-3): « qui me doit de l'argent ? »: unpaid invoices from Dolibarr; customers named only where they may be read. */
    private function unpaid(): ?string
    {
        if (!$this->attended() || !Dolibarr::isAsk($this->plain)) return null;
        $this->heard();
        return $this->say($this->app->dolibarr()->owedText($this->mayName()), ['dolibarr' => true]);
    }

    /** 1.212.0 (J5-5): « combien reste-t-il dans le budget ? » */
    private function money(): ?string
    {
        if (!$this->attended() || !Money::isAsk($this->plain)) return null;
        $this->heard();
        return $this->say($this->app->money()->text(), ['money' => true]);
    }

    /** 1.210.0: « les échéances » and « qui relancer ? »; prospects named only where they may be read. */
    private function business(): ?string
    {
        if (!$this->attended()) return null;
        $deadlines = Business::isDeadlinesAsk($this->plain);
        if (!$deadlines && !Business::isFollowUpAsk($this->plain)) return null;
        $this->heard();
        $b = $this->app->business();
        return $this->say($deadlines ? $b->deadlinesText() : $b->followUpText($this->mayName()), ['business' => true]);
    }

    /** 1.202.0 (J5-4c): « impressions LinkedIn : 4 200 » is recorded, « les chiffres de visibilité » read aloud. */
    private function visibility(): ?string
    {
        if (!$this->attended()) return null;
        $said = Visibility::parseSaid($this->plain);
        if ($said === null && !Visibility::isAsk($this->plain)) return null;
        if ($said !== null && $this->app->locked) return $this->mustUnlock();
        $this->heard();
        $v = $this->app->visibility();
        return $this->say($said !== null ? $v->said($said[0], $said[1]) : $v->text(), ['visibility' => true]);
    }

    // ---------- the machines ----------

    /** 1.209.0 (J5-1): « prépare l'action 2 »: one of the infrastructure pilot's proposals simulated with talixio-cli, nothing changed. */
    private function prepareAction(): ?string
    {
        if (!$this->attended() || !$this->mayName() || ($n = InfraTeam::parsePrepare($this->plain)) === null) return null;
        $this->heard();
        return $this->say($this->app->infraTeam()->prepare($n), ['infra' => true]);
    }

    /** 1.142.0 (J2-2): « état du parc »: the machines from the collector, as cards where they may be named. */
    private function machines(): ?string
    {
        if (!$this->attended() || !InfraTools::isAsk($this->plain)) return null;
        $this->heard();
        return $this->say((new InfraTools($this->app->tools, $this->app))->spoken($this->mayName()), ['infra' => true]);
    }

    /** D-12: « quelles CVE critiques ? » and « mets à jour le groupe web » (simulated, then one approval that « oui » carries out). */
    private function cveAndUpdates(): ?string
    {
        if (!$this->attended()) return null;
        $update = InfraTools::parseUpdate($this->plain);
        if ($update === null && !InfraTools::cveAsk($this->plain)) return null;
        $this->heard();
        $infra = new InfraTools($this->app->tools, $this->app);
        return $this->say($update !== null ? $infra->spokenUpdate($update, $this->mayName()) : $infra->spokenCve($this->mayName()), ['infra' => true]);
    }

    /** 1.306.0: « ajoute web1 à la sauvegarde » (simulated, then one approval that « oui » carries out). Without machines to act on, the model answers. */
    private function addToBackups(): ?string
    {
        if (!$this->attended() || ($ask = BackupProtect::parse($this->plain)) === null || !$this->app->infra()->fleets()) return null;
        $this->heard();
        return $this->say($this->app->backupProtect()->spoken($ask, $this->mayName()), ['infra' => true]);
    }

    /** 1.307.0: « pourquoi la sauvegarde de web1 a échoué ? », « mes sauvegardes vont bien ? ». Without a collector to read, the model answers. */
    private function whyNoBackup(): ?string
    {
        if (!$this->attended() || ($machine = BackupWatch::parse($this->plain)) === null || !$this->app->infra()->collecting()) return null;
        $this->heard();
        return $this->say($this->app->backupWatch()->spoken($machine, $this->mayName()), ['infra' => true]);
    }

    // ---------- the objectives ----------

    /** 1.121.0 (B-1): « où en est l'objectif X ? », « compte rendu de l'objectif X »: from the board. */
    private function goalStatus(): ?string
    {
        if ($this->channel === 'email' || ($name = self::parseGoalStatus($this->plain)) === null) return null;
        $this->heard();
        return $this->say($this->app->agentHub()->goals()->statusText($name, $this->mayName()), ['goal_status' => true]);
    }

    /** 1.120.0 (B-2, R105): « arrête l'objectif X » stops that objective and its agent (it can be resumed). */
    private function stopGoal(): ?string
    {
        if ($this->channel === 'email' || ($name = self::parseStopGoal($this->plain)) === null) return null;
        $this->heard();
        return $this->say($this->app->agentHub()->goals()->stopNamed($name), ['goal_stop' => true]);
    }

    /**
     * 1.271.0: « lance-moi une session Claude sur tel projet », « quelles sessions sont ouvertes ? », « arrête la session export »:
     * done at once, the person's own words being the go-ahead. What the team does not know (an older team, a project that is
     * not its own, or not to be kept open) goes to the model, which has other ways to start a session; so does everything said
     * above the Internal level, or while other people's words are at hand (a meeting). A name only near a project's is asked first.
     */
    private function codeSession(): ?string
    {
        if (!$this->attended() || !$this->internal() || Privacy::$untrusted) return null;
        $open = CodeSessionAsk::open($this->plain); $stop = $open ? null : CodeSessionAsk::stop($this->plain);
        if (!$open && $stop === null && !CodeSessionAsk::list($this->plain)) return null;
        $sessions = $this->app->codeSessions();
        if (!$sessions->available()) return null;
        if ($open && $this->app->locked) return $this->mustUnlock();
        try {
            if ($open) {
                $known = array_column(array_filter($sessions->projects(), fn($p) => $p['open']), 'name');
                if (!CodeSessions::closest($open['project'], $known)) return null;
            } elseif ($stop !== null && !$sessions->running()) return null; // a session of one of the person's machines, then
        } catch (\RuntimeException $e) {
            if ($e->getCode() === 404) return null;
            $this->heard();
            return $this->say($e->getMessage(), ['code_session' => true]);
        }
        $this->heard();
        try {
            $r = match (true) {
                $open !== null && !$sessions->sure($open['project']) => $this->askSession($open, $sessions->project($open['project'])),
                $open !== null => $sessions->open($open['project'], $open['name'], $open['branch'], $open['task'], $open['another']),
                $stop !== null => ['say' => $sessions->stop($stop), 'links' => []],
                default => $sessions->listed(),
            };
        } catch (\InvalidArgumentException | \RuntimeException $e) { $r = ['say' => $e->getMessage(), 'links' => []]; }
        return $this->say($r['say'] . ($r['links'] ? "\n---\n" . implode("\n", $r['links']) : ''), ['code_session' => true]); // after ---: shown, not read
    }

    /** 1.319.0: « fais le point de ce qui reste à coder dans X »: the team reads the code; same guards as the sessions above. */
    private function projectPoint(): ?string
    {
        if (!$this->attended() || !$this->internal() || Privacy::$untrusted || ($said = ProjectPoint::parse($this->plain)) === null) return null;
        $point = $this->app->projectPoint();
        if (!$point->knows($said)) return null;
        if ($this->app->locked) return $this->mustUnlock();
        $this->heard();
        try { return $this->say($point->start($said, $this->text), ['team_mission' => true]); }
        catch (\InvalidArgumentException | \RuntimeException $e) { return $this->say($e->getMessage(), ['team_mission' => true]); }
    }

    /** 1.281.0: « mets à jour la flotte », « la flotte est-elle à jour ? »: same guards as the sessions above. */
    private function teamUpdate(): ?string
    {
        if (!$this->attended() || !$this->internal() || Privacy::$untrusted || ($ask = TeamUpdateAsk::parse($this->plain)) === null) return null;
        if (!$this->app->codeSessions()->available()) return null;
        if ($ask['do'] !== 'look' && $this->app->locked) return $this->mustUnlock();
        $this->heard();
        return $this->say((new TeamUpdateAsk($this->app))->answer($ask['do'], $ask['version'], $ask['anyway']), ['team_update' => true]);
    }

    /** A project whose name was only near what was said: a request for that one, read back, that « oui » carries out. */
    private function askSession(array $open, string $project): array
    {
        $asked = $this->app->tools->run('team_session_open', ['project' => $project] + array_filter($open));
        $read = preg_match('/request #(\d+)/', $asked, $m) ? $this->app->approvals()->readBack((int)$m[1], $this->channel) : null;
        return ['say' => $read['say'] ?? $asked, 'links' => []];
    }

    // ---------- what waits, « yes », notes ----------

    /**
     * 1.113.0 (Talia, J1-4): « lis-moi la demande » reads the oldest request waiting back, from the server (the words are the
     * request's own, not the model's), and opens the spoken « yes » window; « qu'est-ce qui m'attend ? » counts.
     */
    private function waiting(): ?string
    {
        if (!$this->attended() || ($ask = self::parseWaiting($this->plain)) === null) return null;
        if ($ask === 'gesture_done' && $this->app->locked) return $this->mustUnlock();
        $this->heard();
        $shown = [];
        if ($ask === 'question') { // 1.119.0 (J3-5): a session's question as a card; its words go out where the level allows
            ['say' => $reply, 'card' => $card] = $this->app->taliaQuestions()->readNext($this->channel);
            if ($card && !$this->mayName()) $reply = I18n::t($this->app, 'An agent session needs you: open the app to read it.');
            if ($card) $shown['trust'] = ['untrusted' => true]; // the session's words, not the assistant's
            if ($card) $shown['question'] = ['id' => $card['id'], 'seq' => $card['seq'], 'kind' => $card['kind'], 'options' => $card['options'], 'recommended' => $card['recommended']];
        } elseif ($ask === 'gesture') { // 1.129.0 (J3-6): a gesture only you make; its command is shown, never said
            ['say' => $reply, 'card' => $gesture] = $this->app->gestures()->readNext($this->channel);
            if ($gesture && !$this->mayName()) $reply = I18n::t($this->app, 'A gesture waits for you: open the app to read it.');
            elseif ($gesture && $this->channel === 'web') $shown['gesture'] = $gesture;
        } else {
            $reply = match ($ask) { 'read' => $this->readNext(), 'gesture_done' => $this->app->gestures()->doneSaid($this->channel), default => $this->waitingText() };
            if ($this->readCard) $shown['approval'] = $this->readCard;
        }
        return $this->say($reply, ['waiting' => $ask] + $shown);
    }

    /** « yes 12 » / « non » typed answers a pending request directly (not by email: a From line is easy to forge). */
    private function typedYes(): ?string
    {
        if ($this->channel === 'email' || ($ans = Approvals::parseReply($this->text)) === null) return null;
        $pending = $this->app->approvals()->pending();
        // a bare "yes" never approves what another conversation asked; what ran unattended (schedules, jobs) is answered from wherever its notice went
        $here = $this->answerable();
        $id = $ans[1] ?? (count($here) === 1 ? (int)$here[0]['id'] : null);
        if (!$pending || $id === null) return null;
        if ($this->app->locked) return $this->mustUnlock();
        $this->heard();
        return $this->app->approvals()->decide($id, $ans[0], $this->channel);
    }

    /** « t: call the bank » adds a task, « n: … » saves a note: at once (by email too). */
    private function capture(): ?string
    {
        if (in_array($this->channel, self::UNATTENDED, true) || ($cap = Routines::parseCapture($this->text)) === null) return null;
        $this->heard();
        try { $reply = $this->app->routines()->capture($cap[0], $cap[1], $this->space)['reply']; }
        catch (\Throwable $e) { $reply = $this->app->agent()->failure($e); }
        return $this->say($reply, ['capture' => $cap[0]]);
    }

    /** The requests that wait and that this channel may answer: its own, and those of what ran unattended. */
    private function answerable(): array
    {
        return array_values(array_filter($this->app->approvals()->pending(), fn($a) => in_array($a['channel'], [$this->channel, '', ...self::UNATTENDED], true)));
    }

    /**
     * The oldest request this channel may answer, read back (Approvals::readBack). Its words go out only where the space's
     * level allows them: a chat app outside the app hears only the number for a space above Internal.
     */
    private function readNext(): string
    {
        $here = $this->answerable();
        if (!$here) return I18n::t($this->app, 'Nothing waits for your approval.');
        $a = $here[0];
        if ($this->channel !== 'web' && $this->app->privacy()->spaceLevel((int)$a['space']) !== 'internal')
            return I18n::t($this->app, 'Request #{id} waits, in a space above Internal: open the app to read it.', ['id' => (int)$a['id']]);
        $read = $this->app->approvals()->readBack((int)$a['id'], $this->channel);
        $this->readCard = $this->channel === 'web' ? $this->app->approvals()->card((int)$a['id']) : null; // 1.223.0: the screen's decision card
        $more = count($here) - 1;
        return $read['say'] . ($more > 0 ? ' ' . I18n::t($this->app, '({n} more after this one.)', ['n' => $more]) : '');
    }

    /** What waits for you, counted: approvals, agents that need you, unread notifications. */
    private function waitingText(): string
    {
        $n = [count($this->app->approvals()->pending()), count($this->app->taliaQuestions()->pending()), $this->app->notifier()->unread(), count($this->app->gestures()->waiting()), $this->app->watchers()->unseenQuiet()];
        if (!array_sum($n)) return I18n::t($this->app, 'Nothing waits for you.');
        $parts = array_filter([
            $n[0] ? I18n::t($this->app, '{n} request(s) to approve', ['n' => $n[0]]) : '',
            $n[1] ? I18n::t($this->app, '{n} agent session(s) that need you', ['n' => $n[1]]) : '',
            $n[2] ? I18n::t($this->app, '{n} unread notification(s)', ['n' => $n[2]]) : '',
            $n[3] ? I18n::t($this->app, '{n} gesture(s) only you can do', ['n' => $n[3]]) : '',
            $n[4] ? I18n::t($this->app, '{n} new watcher event(s)', ['n' => $n[4]]) : '',
        ]);
        return I18n::t($this->app, 'Waiting for you: {list}.', ['list' => implode(', ', $parts)]) . ($n[0] ? ' ' . I18n::t($this->app, 'Say « read me the request » to hear the first one.') : '')
            . (!$n[0] && $n[3] ? ' ' . I18n::t($this->app, 'Say « read me the gesture » to hear it.') : '');
    }

    /** The morning's pack (1.127.0): the objectives, what waits for you, and how to hear the questions one by one. */
    private function morningText(): string
    {
        $parts = [$this->app->morningPoint()->nightText(), $this->app->agentHub()->goals()->statusText(''), $this->waitingText(), $this->app->looseEnds()->brief()]; // 1.136.0 (J3-9): what is left hanging, counted
        if ($this->app->taliaQuestions()->pending()) $parts[] = I18n::t($this->app, 'Say « lis-moi la question » to hear the agents\' questions one by one.');
        if ($this->app->pilot()->nightSince()) $this->app->pilot()->setNight(''); // the night is over
        return implode(' ', array_filter($parts));
    }

    // ---------- reading what was said ----------

    /** « lis-moi la demande » → read, « qu'est-ce qui m'attend ? » → count, « lis-moi le geste » → gesture, « geste fait » → gesture_done; null otherwise. */
    public static function parseWaiting(string $text): ?string
    {
        $t = mb_strtolower(trim($text));
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace(['’', "'"], "'", $t)));
        if (preg_match("/^(?:(?:lis|relis|lire)(?:-moi| moi)? (?:la |les )?(?:demande|validation)s?(?: en attente)?|quelle demande|read (?:me )?the (?:pending )?request|which request)$/u", $t)) return 'read';
        if (preg_match("/^(?:(?:lis|relis|lire)(?:-moi| moi)? (?:la |les )?questions?(?: en attente)?|quelle question|read (?:me )?the (?:next )?question|which question)$/u", $t)) return 'question';
        if (preg_match("/^(?:(?:lis|relis|lire)(?:-moi| moi)? (?:le |les )?gestes?(?: (?:en attente|à faire|a faire))?|quel geste|read (?:me )?the (?:next )?gesture|which gesture)$/u", $t)) return 'gesture';
        if (preg_match("/^(?:(?:le )?geste (?:fait|effectué|effectue|terminé|termine)|c'est fait pour le geste|(?:the )?gesture (?:is )?done)$/u", $t)) return 'gesture_done';
        if (preg_match("/^(?:qu'est-ce qui m'attend|qu'est ce qui m'attend|quoi de neuf pour moi|what(?:'s| is) waiting(?: for me)?|what waits for me)$/u", $t)) return 'count';
        return null;
    }

    /** « plus tard », « later »: the request or question read back waits, nothing more is said (1.223.0, lot 3). */
    public static function isLater(string $text): bool
    {
        return (bool)preg_match('/^\s*(?:talia[\s,]*)?(?:plus tard|pas maintenant|on verra|later|not now)(?:[\s,]*talia)?\s*[.!]*\s*$/iu', $text);
    }

    /** « oui, mais en français » → « en français »; « yes but shorter » → « shorter »; null otherwise (1.118.0). */
    public static function parseYesBut(string $text): ?string
    {
        return preg_match('/^\s*(?:oui|yes|ok|d\'accord|a)\s*,?\s*(?:mais|but)\b[\s,:]*(\S.*)$/isu', $text, $m) ? trim($m[1]) : null;
    }

    /** « mandat de nuit : avance sur la migration » → its text; « mandat de nuit : rien » → '' (cleared); null otherwise. */
    public static function parseNight(string $text): ?string
    {
        if (!preg_match("/^\\s*(?:talia[\\s,]*)?(?:mandat de nuit|consigne de nuit|night mandate)\\s*[:,]\\s*(.+?)\\s*[.!]*\\s*$/isu", $text, $m)) return null;
        return preg_match('/^(?:rien|aucun|annule|none|nothing|cancel)$/iu', trim($m[1])) ? '' : trim($m[1]);
    }

    /** « le point du matin », « bonjour Talia », « qu'est-ce qui s'est passé cette nuit ? » */
    public static function isMorning(string $text): bool
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", mb_strtolower(trim($text)))));
        return (bool)preg_match("/^(?:talia[\s,]*)?(?:le point du matin|point du matin|bonjour talia|qu'est-ce qui s'est passé cette nuit|quoi de neuf ce matin|morning briefing|good morning talia|what happened (?:last night|overnight))$/u", $t);
    }

    /** « où en est l'objectif migration ? » → « migration »; « où en sont mes objectifs ? » → '' (all); null otherwise (1.121.0). */
    public static function parseGoalStatus(string $text): ?string
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", trim($text))));
        if (preg_match("/^(?:talia[\\s,]*)?(?:où en sont|ou en sont|statut de|status of)\\s+(?:mes |les |my |the )?(?:objectifs|objectives|goals)$/iu", $t)) return '';
        return preg_match("/^(?:talia[\\s,]*)?(?:où en est|ou en est|statut de|status of|compte[ -]rendu de|rapport de|report (?:of|on)|how is|where is)\\s+(?:l'\\s*|le |la |the )?(?:objectif|objective|goal)\\s+(?:de |du |des |sur |on |about )?[«\"]?\\s*(.+?)\\s*[»\"]?(?:\\s+(?:doing|going))?$/iu", $t, $m) ? trim($m[1]) : null;
    }

    /** « arrête l'objectif migration », « stop objective backup » → « migration », « backup »; null otherwise (1.120.0). */
    public static function parseStopGoal(string $text): ?string
    {
        return preg_match("/^\\s*(?:talia[\\s,]*)?(?:arr[êe]te|stoppe|stop|coupe|halt|stop the)\\s+(?:l['’]\\s*|le |la )?(?:objectif|objective|goal)\\s+(?:de |du |des |sur |on |about )?[«\"]?\\s*(.+?)\\s*[»\"]?\\s*[.!]*\\s*$/iu", $text, $m) ? trim($m[1]) : null;
    }

    /** « stop », « Talia stop », « arrête », « annule » alone (1.116.0): the word that cuts. */
    public static function isStop(string $text): bool
    {
        return (bool)preg_match('/^\s*(?:talia[\s,]*)?(?:stop+|stoppe|arr[êe]te(?:[\s-]+tout)?|annule(?:[\s-]+(?:tout|ça|ca))?|cancel|halt)(?:[\s,]*talia)?\s*[.!]*\s*$/iu', $text);
    }
}
