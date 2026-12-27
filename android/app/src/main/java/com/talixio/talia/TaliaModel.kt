package com.talixio.talia

import android.Manifest
import android.app.Application
import android.app.KeyguardManager
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.net.ConnectivityManager
import android.net.Network
import android.os.SystemClock
import androidx.annotation.StringRes
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.talixio.talia.core.Answer
import com.talixio.talia.core.AssistantAddress
import com.talixio.talia.core.AssistantApi
import com.talixio.talia.core.Filled
import com.talixio.talia.core.Goal
import com.talixio.talia.core.Held
import com.talixio.talia.core.Pairing
import com.talixio.talia.core.Piece
import com.talixio.talia.core.Question
import com.talixio.talia.core.Refused
import com.talixio.talia.core.Reply
import com.talixio.talia.core.SentenceFeeder
import com.talixio.talia.core.Speech
import com.talixio.talia.core.SpokenWords
import com.talixio.talia.core.Summary
import com.talixio.talia.core.Todo
import com.talixio.talia.core.Versions
import com.talixio.talia.core.Waits
import java.io.IOException
import java.net.ConnectException
import java.net.UnknownHostException
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.ensureActive
import kotlinx.coroutines.job
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

enum class Screen { WELCOME, SCAN, ADDRESS, CONFIRM, LINKED, ACCESS, HOME, SETTINGS, TODO, TODO_ONE, GOALS, GOAL_ONE, MEETING }
/** What the light shows: who speaks, and whether Talia waits for the person. */
enum class Light { REST, LISTENING, THINKING, SPEAKING, WAITING, FAILED }

/** What an answer put on the screen. [card]: what the person can answer with a touch. */
data class Shown(val heard: String, val said: String, val pieces: List<Piece> = emptyList(), val card: Reply? = null)

/** One turn after another: listen, understand, answer aloud, show; and the pairing before that. */
class TaliaModel(app: Application) : AndroidViewModel(app) {
    val session = Session(app).also { it.adoptEarlier() }
    private val voice = Voice(app)
    private val ear = Ear()
    private val headset = Headset(app)
    private val tones = Tones(app)
    private val keyguard = app.getSystemService(KeyguardManager::class.java)
    private val network = app.getSystemService(ConnectivityManager::class.java)

    var screen by mutableStateOf(if (session.paired) Screen.HOME else Screen.WELCOME); private set
    var light by mutableStateOf(Light.REST); private set
    var level by mutableFloatStateOf(0f); private set
    var heard by mutableStateOf(""); private set
    var shown by mutableStateOf<Shown?>(null); private set
    var held by mutableStateOf<Held?>(null); private set
    /** What to do or to know, under the light; empty at rest. */
    var hint by mutableStateOf(""); private set
    var online by mutableStateOf(network.activeNetwork != null); private set
    var driving by mutableStateOf(false); private set
    /** What waits for the person, and what is worked on; null until the assistant has said it. */
    var todo by mutableStateOf<List<Todo>?>(null); private set
    var goals by mutableStateOf<List<Goal>?>(null); private set
    val waiting get() = todo?.size ?: 0
    var oneTodo by mutableStateOf<Todo?>(null); private set
    var oneGoal by mutableStateOf<Goal?>(null); private set
    /** What became of the last touch on a list, or why the list could not be read. */
    var listNote by mutableStateOf(""); private set
    var listBusy by mutableStateOf(false); private set
    /** Something waits for the unlocking. */
    var locked by mutableStateOf(false); private set
    /** The phone is locked: whatever the screen, only the light is shown (ui/Covered), and no card can be touched. */
    var covered by mutableStateOf(false); private set
    /** The version the assistant offers, when it is newer than this app. */
    var update by mutableStateOf(""); private set
    /** The microphone is asked for by the activity, then [listen] again. */
    var askMicrophone by mutableStateOf(false)
    /** Sentences said without a network: they leave when it is back, while the app is open. */
    val kept = mutableStateListOf<ByteArray>()

    // the pairing
    var invitation by mutableStateOf<Pairing.Invitation?>(null); private set
    var pairAddress by mutableStateOf(session.address); private set
    var pairFound by mutableStateOf(false); private set
    var pairBusy by mutableStateOf(false); private set
    var pairError by mutableStateOf(""); private set

    /** The last meeting's summary; null until the assistant has said where it stands, or when there is none. */
    var summary by mutableStateOf<Summary?>(null); private set

    /** What the microphone was asked for. */
    private var onceHeard: () -> Unit = ::listen
    private var turn: Job? = null
    /** This turn was called by the headset's button: heard and answered there, the phone in a pocket. */
    var byHeadset by mutableStateOf(false); private set
    private var turns = 0
    private var last = ""
    /** The kept sentence being sent, until the assistant is asked: given up before that, it is kept again. */
    private var leaving: ByteArray? = null

    private val connection = object : ConnectivityManager.NetworkCallback() {
        override fun onAvailable(n: Network) { viewModelScope.launch { online = true; sendKept() } }
        override fun onLost(n: Network) { viewModelScope.launch { online = network.activeNetwork != null } }
    }

    init {
        network.registerDefaultNetworkCallback(connection)
        headset.watch { if (byHeadset) { byHeadset = false; voice.stop() } } // what was for the headset is not finished by the loudspeaker
    }

    override fun onCleared() {
        network.unregisterNetworkCallback(connection)
        headset.unwatch()
        voice.close()
    }

    private fun text(@StringRes id: Int, vararg with: Any) = getApplication<Application>().getString(id, *with)
    private fun now() = System.currentTimeMillis() / 1000
    private fun play(tone: Tone, headset: Boolean = false) { if (session.sounds && !MeetingService.recording) tones.play(tone, headset) } // nothing is heard in a meeting
    private suspend fun <T> away(call: () -> T): T = withContext(Dispatchers.IO) { call() }

    /** Is the phone locked? Asked before each way in shows anything; uncovers by itself once unlocked. */
    fun cover(): Boolean {
        if (!keyguard.isKeyguardLocked) {
            if (covered) { covered = false; sendKept() }
            return false
        }
        covered = true
        if (uncovering?.isActive != true) uncovering = viewModelScope.launch { do delay(UNLOCK_LOOK_MS) while (MainActivity.visible && cover()) }
        return true
    }
    private var uncovering: Job? = null

    /**
     * Must what is private wait? On a locked phone, yes; but behind the lock screen Android can hold the phone for unlocked (a trusted
     * headset, or a screen just gone dark): whoever holds it only has to slide. Then the headset is answered; the screen stays covered.
     */
    private fun hidden() = keyguard.isKeyguardLocked && !(inHeadset() && !keyguard.isDeviceLocked)

    /** Any app can say that the headset's button was pressed: it counts while a headset is there. */
    private fun inHeadset() = byHeadset && headset.worn()
    private fun aloud() = (session.aloud || inHeadset()) && !MeetingService.recording

    /** Would a « yes » decide something? Not known: it might. */
    private suspend fun asked() = try { away { session.api.pending(now()).asked } } catch (e: Refused) { throw e } catch (e: IOException) { true }

    /** What was said to a locked phone, still heard or already waiting for the unlocking, is dropped: whoever asked it has gone, or could not unlock. The next to unlock asked nothing. */
    fun giveUp() {
        if (!locked && !(covered && turn?.isActive == true)) return
        turn?.cancel()
        voice.stop()
        locked = false; heard = ""
        leaving?.let { kept.add(0, it) }; leaving = null // said to an unlocked phone: it stays the owner's
        rest()
    }

    // ---- the pairing ----

    fun go(to: Screen) { pairError = ""; if (to != Screen.HOME) halt(); screen = to }

    fun back() {
        pairError = ""
        when (screen) {
            Screen.SCAN, Screen.CONFIRM -> screen = home()
            Screen.ADDRESS -> { pairFound = false; screen = home() }
            Screen.TODO_ONE -> screen = Screen.TODO
            Screen.GOAL_ONE -> screen = Screen.GOALS
            Screen.SETTINGS, Screen.TODO, Screen.GOALS, Screen.MEETING -> screen = Screen.HOME
            else -> clear()
        }
    }
    private fun home() = if (session.paired) Screen.SETTINGS else Screen.WELCOME

    /** Read by the camera, pointed at the assistant's own screen: connected at once. */
    fun scanned(text: String) {
        if (pairBusy) return
        val i = Pairing.scanned(text)
        if (i == null) pairError = text(R.string.scan_other) else pair(i.address, i.code)
    }

    /** Come by a link: any page could make one, so the address is shown and the person decides. */
    fun invited(address: String?, code: String?) {
        invitation = Pairing.invitation(address, code) ?: return
        go(Screen.CONFIRM)
    }
    fun accept() { invitation?.let { pair(it.address, it.code) } }

    fun typeAddress(typed: String) { pairAddress = typed; pairFound = false; pairError = "" }

    fun checkAddress() {
        val address = AssistantAddress.tidy(pairAddress)
        if (address.isEmpty()) { pairError = text(R.string.server_bad); return }
        busy {
            val found = away { AssistantAddress.check(address) }
            when (found.state) {
                AssistantAddress.State.ASSISTANT -> { pairAddress = found.address; pairFound = true }
                AssistantAddress.State.SOMETHING_ELSE -> pairError = text(R.string.server_other)
                AssistantAddress.State.UNREACHABLE -> pairError = text(R.string.server_unreachable)
            }
        }
    }

    fun typeCode(typed: String) {
        val code = Pairing.short(typed)
        if (code.isEmpty()) pairError = text(R.string.code_length) else pair(pairAddress, code)
    }

    private fun pair(address: String, code: String) = busy {
        try {
            val cookie = away { AssistantApi.pair(address, code, Session.agent(getApplication())) }
            session.pair(address, cookie)
            pairAddress = address; pairFound = false; invitation = null; shown = null
            play(Tone.DONE)
            Watch.start(getApplication())
            screen = Screen.LINKED
        } catch (e: Refused) {
            pairError = if (e.signedOut) text(R.string.code_over) else e.message ?: ""
        } catch (e: IOException) { pairError = text(R.string.server_unreachable) }
    }

    private fun busy(work: suspend () -> Unit) {
        if (pairBusy) return
        pairBusy = true; pairError = ""
        viewModelScope.launch { try { work() } finally { pairBusy = false } }
    }

    fun disconnect() {
        halt()
        WakeService.stop(getApplication())
        MeetingService.end(getApplication())
        val api = session.api
        viewModelScope.launch { try { away { api.signOut() } } catch (e: IOException) { /* the phone forgets it all the same */ } }
        forget()
        screen = Screen.WELCOME
    }

    private fun forget() {
        session.forget()
        Watch.stop(getApplication()); Notices.none(getApplication(), Notices.WAITS); Widget.draw(getApplication())
        todo = null; goals = null; summary = null
        clear()
    }

    private fun signedOut() {
        forget()
        pairError = text(R.string.signed_out)
        screen = Screen.WELCOME
    }

    // ---- a turn ----

    /** The light, or the headset's button. */
    fun touch(headset: Boolean = false) {
        if (!session.paired) return
        when (light) {
            Light.LISTENING -> ear.finish()
            Light.THINKING, Light.SPEAKING -> halt()
            else -> listen(headset)
        }
    }

    fun listen(headset: Boolean = false) {
        if (!session.paired) return
        screen = Screen.HOME
        withMicrophone { begin(headset) { oneSentence() } }
    }

    private fun withMicrophone(work: () -> Unit) {
        if (getApplication<Application>().checkSelfPermission(Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED) work()
        else { onceHeard = work; askMicrophone = true }
    }
    fun microphoneGranted() = onceHeard()

    /** Typed instead of said. */
    fun write(typed: String) { if (typed.isNotBlank()) begin { ask(typed.trim(), spoken = false) } }

    /** One of the examples under the light: said by a touch, answered aloud. */
    fun say(words: String) = begin { ask(words) }

    private fun begin(headset: Boolean = false, work: suspend () -> Unit) {
        turn?.cancel(); leaving = null; byHeadset = headset
        val mine = ++turns
        voice.stop()
        WakeService.pause(getApplication())
        turn = viewModelScope.launch {
            try { work() } catch (e: CancellationException) { throw e } catch (e: Refused) {
                if (e.signedOut) signedOut() else fail(e.message ?: "")
            } catch (e: IOException) { fail(text(R.string.cut)) } finally { if (mine == turns) byHeadset = false }
        }
    }

    /** Quiet, at once. What was approved aloud and is held is cancelled too, as with the word « stop ». */
    fun halt() {
        if (turn?.isActive != true) return
        turn?.cancel()
        voice.stop()
        rest()
        if (held != null) cancelHeld()
    }

    private fun rest(why: String = "") {
        light = Light.REST; level = 0f; hint = why
        WakeService.resume(getApplication())
        refresh()
    }

    private fun fail(why: String) { play(Tone.FAILED); rest(why); light = Light.FAILED }

    private suspend fun oneSentence() {
        hint = ""; heard = ""
        val sound = listenOnce(Tone.LISTENING)
        if (sound == null) { rest(); return }
        if (!online) { keep(sound); return }
        hear(sound)
    }

    /** One sentence, by the headset's microphone when its button called. [tone]: said once the microphone is ready. */
    private suspend fun listenOnce(tone: Tone?): ByteArray? {
        light = Light.LISTENING
        val there = byHeadset && !MeetingService.recording && headset.open()
        try {
            if (tone != null || there) play(tone ?: Tone.LISTENING, there) // opening the headset took a while: when to speak is said again
            return ear.listen(if (there) headset.microphone else null) { level = it }
        } finally { level = 0f; if (there) headset.close() }
    }

    /** Not from a locked phone: it would leave later in the owner's name, whoever said it. */
    private fun keep(sound: ByteArray, why: String = "") {
        if (cover()) { fail(text(R.string.server_unreachable)); return }
        kept += sound; shown = null; play(Tone.DONE); rest(why)
    }

    private suspend fun hear(sound: ByteArray) {
        light = Light.THINKING
        val said = try { away { session.api.hear(sound) } } catch (e: Refused) { throw e } catch (e: IOException) {
            // nothing was asked yet: the sentence can leave again without doing anything twice
            keep(sound, text(R.string.kept_unreachable)); return
        }
        if (said.isEmpty()) rest(text(R.string.not_understood)) else ask(said)
    }

    /** Asked again by the person, or when the network is back. */
    fun sendKept() {
        if (kept.isEmpty() || turn?.isActive == true || !session.paired || cover()) return
        val sound = kept.removeAt(0)
        begin { leaving = sound; hear(sound); leaving = null; if (kept.isNotEmpty() && light == Light.REST) viewModelScope.launch { delay(NEXT_MS); sendKept() } }
    }

    private suspend fun ask(words: String, spoken: Boolean = true) {
        heard = words
        val word = if (spoken) SpokenWords.of(words) else SpokenWords.Word.NONE
        if (word != SpokenWords.Word.NONE) leaving = null
        when (word) {
            SpokenWords.Word.STOP -> { val said = away { session.api.stop() }; held = null; tell(if (hidden()) text(R.string.stopped) else said.ifEmpty { text(R.string.stopped) }) }
            SpokenWords.Word.SILENCE -> rest(text(R.string.quiet))
            SpokenWords.Word.REPEAT -> { unlocked(::hidden); tell(last.ifEmpty { text(R.string.nothing_to_repeat) }) }
            SpokenWords.Word.MEETING -> { rest(); unlocked(); light = Light.REST; screen = Screen.MEETING }
            SpokenWords.Word.MEETING_OVER -> if (MeetingService.recording) { endMeeting(); rest(); unlocked(); light = Light.REST; screen = Screen.MEETING } else tell(text(R.string.no_meeting))
            SpokenWords.Word.DRIVE_ON -> { driving = true; tell(text(R.string.driving_on)) }
            SpokenWords.Word.DRIVE_OFF -> { driving = false; answer(text(R.string.ask_waiting), true) }
            SpokenWords.Word.NONE -> answer(words, spoken)
        }
    }

    /** A sentence of the app's own. */
    private suspend fun tell(words: String) {
        cover() // over the lock screen, it is said and not shown
        shown = Shown(heard, words)
        light = Light.SPEAKING
        if (aloud() && voice.say(words)) voice.said()
        rest()
    }

    private suspend fun answer(words: String, spoken: Boolean) {
        unlocked(::hidden) // a sentence can decide or do something: from a locked phone, anyone could say it
        // whoever wears the headset may be far from the phone: she answers them, but a decision waits for the phone itself
        if (keyguard.isKeyguardLocked && asked()) unlocked()
        leaving = null
        light = Light.THINKING; shown = null; held = null; hint = ""
        val feeder = SentenceFeeder()
        var private = false // locked at some point of the answer: all of it waits
        val job = kotlin.coroutines.coroutineContext.job
        fun speak(part: String) { if (part.isNotEmpty() && voice.say(part)) light = Light.SPEAKING }
        val slow = viewModelScope.launch { delay(SLOW_MS); if (light == Light.THINKING) hint = text(R.string.still_thinking) }
        val reply = try {
            away {
                session.api.chat(words, driving, session.quick, spoken, meetingId(), keyguard.isKeyguardLocked) { piece ->
                    job.ensureActive()
                    val part = feeder.feed(piece)
                    // before the phone is unlocked, what is private is neither said nor shown
                    if (hidden()) private = true
                    if (spoken && !private && aloud()) speak(part) else feeder.forget(part)
                }
            }
        } catch (e: Exception) {
            if (e !is UnknownHostException && e !is ConnectException) throw e
            rest(text(R.string.server_unreachable)); return // the sentence never left
        } finally { slow.cancel() }
        hint = ""
        if (reply.text.isBlank()) { fail(text(R.string.no_answer)); return }
        unlocked(::hidden)
        last = Speech.spoken(reply.text)
        shown = Shown(words, last, Answer.shown(reply.text), reply)
        if (spoken && aloud()) speak(feeder.finish(reply.text))
        light = Light.SPEAKING
        val next = if (reply.question != null) AssistantApi.Pending(Waits.ANSWER, emptyList())
            else try { away { session.api.pending(now()) } } catch (e: Refused) { throw e } catch (e: IOException) { AssistantApi.Pending(Waits.NOTHING, emptyList()) }
        voice.said()
        next.held.firstOrNull()?.let(::hold)
        if (next.waits == Waits.NOTHING) { rest(); return }
        play(Tone.YOUR_TURN)
        light = Light.WAITING
        hint = text(if (next.waits == Waits.STOP) R.string.say_stop else R.string.your_turn)
        if (spoken && session.again) { delay(TONE_MS); followUp() }
    }

    /** Listens for the answer; nothing said: the card stays, waiting for a touch. */
    private suspend fun followUp() {
        val sound = listenOnce(null)
        if (sound != null) { hear(sound); return }
        rest()
        if (shown?.card.waits()) light = Light.WAITING
    }

    /** Waits for the unlocking; [closed]: what counts as locked, the lock screen itself for what is shown. */
    private suspend fun unlocked(closed: () -> Boolean = ::cover) {
        cover() // the lock screen may have come during the turn
        if (!closed()) return
        locked = true; light = Light.WAITING; hint = text(R.string.unlock)
        val asked = SystemClock.elapsedRealtime()
        play(Tone.YOUR_TURN)
        if (inHeadset() && aloud()) voice.say(hint)
        do {
            delay(UNLOCK_LOOK_MS)
            // before looking at the lock: the phone may have slept for an hour in between
            if (SystemClock.elapsedRealtime() - asked > UNLOCK_MS) giveUp()
            kotlin.coroutines.coroutineContext.job.ensureActive()
        } while (closed())
        locked = false; hint = ""
    }

    // ---- the cards ----

    private fun hold(h: Held) {
        held = h
        viewModelScope.launch {
            delay((h.until - now()).coerceAtLeast(0) * 1000 + 500)
            if (held?.id != h.id) return@launch
            held = null
            // asking what waits is also what lets it go ahead at once (Approvals::release)
            try { away { session.api.pending(now()) }; play(Tone.DONE); shown = Shown(heard, text(R.string.gone_ahead)) } catch (e: IOException) { hint = text(R.string.cut) }
        }
    }

    fun cancelHeld() {
        held = null
        act(stops = true) { session.api.stop().ifEmpty { text(R.string.too_late) } }
    }

    fun decide(id: Int, yes: Boolean) = act(done = yes) { session.api.decide(id, yes) }
    fun choose(q: Question, key: String) = act(done = true) { session.api.answer(q.session, key, q.seq); text(R.string.sent) }
    fun fill(q: Question, answers: List<Filled>) = act(done = true) { session.api.fill(q, answers); text(R.string.sent_all) }
    fun close(gesture: Int, done: Boolean) = act(done) { session.api.close(gesture, done); text(if (done) R.string.gesture_done else R.string.gesture_dropped) }

    /** A touch on a card: what the assistant says of it replaces the card. */
    private fun act(done: Boolean = false, stops: Boolean = false, call: () -> String) {
        if (cover() && !stops) return
        turn?.cancel(); voice.stop()
        light = Light.THINKING
        turn = viewModelScope.launch {
            try {
                val said = away(call)
                shown = Shown(heard, said)
                if (done) play(Tone.DONE)
                rest()
            } catch (e: Refused) { if (e.signedOut) signedOut() else fail(e.message ?: "") } catch (e: IOException) { fail(text(R.string.cut)) }
        }
    }

    // ---- the lists ----

    /** The two lists, and the meeting, are private: over the lock screen, they wait for the unlocking. */
    fun openList(list: Screen) {
        turn?.cancel(); voice.stop(); rest()
        turn = viewModelScope.launch {
            unlocked()
            light = Light.REST
            listNote = ""; screen = list
            read(list)
        }
    }
    fun open(t: Todo) { oneTodo = t; listNote = ""; screen = Screen.TODO_ONE }
    fun open(g: Goal) { oneGoal = g; listNote = ""; screen = Screen.GOAL_ONE }

    /** From the list: decided, answered or closed, then back to what is left. */
    fun settle(t: Todo, yes: Boolean = true, answer: String = "") = fromList(Screen.TODO) {
        val d = t.card.decision
        val g = t.card.gesture
        when {
            d != null -> session.api.decide(d.id, yes)
            g != null -> { session.api.close(g.id, yes); text(if (yes) R.string.gesture_done else R.string.gesture_dropped) }
            else -> { session.api.answer(t.session, answer, t.card.question?.seq); text(R.string.sent) }
        }
    }
    fun settle(q: Question, answers: List<Filled>) = fromList(Screen.TODO) { session.api.fill(q, answers); text(R.string.sent_all) }
    /** A picture to look at, never larger in memory than a phone can draw; null when it cannot be read. */
    suspend fun picture(file: Int): Bitmap? = try { away { small(session.api.file(file)) } } catch (e: Refused) { null } catch (e: IOException) { null }
    private fun small(b: ByteArray): Bitmap? {
        val size = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        BitmapFactory.decodeByteArray(b, 0, b.size, size)
        var less = 1
        while (size.outWidth / less > PICTURE_W || size.outHeight / less > PICTURE_H) less *= 2
        return BitmapFactory.decodeByteArray(b, 0, b.size, BitmapFactory.Options().apply { inSampleSize = less })
    }
    fun stopGoal(g: Goal) = fromList(Screen.GOALS) { session.api.stopGoal(g.id) }

    private fun fromList(list: Screen, call: () -> String) {
        if (listBusy || cover()) return
        listBusy = true; listNote = ""
        viewModelScope.launch {
            try {
                val said = away(call)
                play(Tone.DONE)
                if (screen == Screen.TODO_ONE || screen == Screen.GOAL_ONE) screen = list
                read(list)
                if (listNote.isEmpty()) listNote = said
            } catch (e: Refused) { if (e.signedOut) signedOut() else { play(Tone.FAILED); listNote = e.message ?: "" } } catch (e: IOException) { play(Tone.FAILED); listNote = text(R.string.cut) }
            finally { listBusy = false }
        }
    }

    private suspend fun readTodo() {
        val waits = away { session.api.todo() }
        todo = waits
        Watch.seen(getApplication(), waits, here = MainActivity.visible)
    }
    private suspend fun readGoals() { goals = away { session.api.goals() } }
    private suspend fun read(list: Screen) {
        try { when (list) { Screen.TODO -> readTodo(); Screen.GOALS -> readGoals(); else -> readSummary() } } catch (e: Refused) { if (e.signedOut) signedOut() else listNote = e.message ?: "" } catch (e: IOException) { listNote = text(R.string.cut) }
    }

    // ---- a meeting ----

    private fun meetingId() = MeetingService.now?.takeIf { it.stage == MeetingService.Stage.RECORDING }?.id ?: ""

    /** Once the person has said that the room knows. */
    fun recordMeeting() = withMicrophone {
        halt(); clear()
        forgetSummary()
        WakeService.pause(getApplication())
        MeetingService.record(getApplication())
    }
    fun endMeeting() = MeetingService.end(getApplication())
    fun sendMeeting() = MeetingService.send(getApplication())
    fun discardMeeting() { viewModelScope.launch { away { MeetingService.discard(getApplication()) } } }

    /** Asked with a touch, answered in writing: the room is not disturbed. */
    fun askDecided() = begin { answer(text(R.string.meeting_decided), spoken = false) }

    fun forgetSummary() { session.summary = 0; summary = null; MeetingService.told(); Notices.none(getApplication(), Notices.SUMMARY) }

    /** A summary is awaited, or there to be read. */
    val summarised: Boolean get() { summary; return session.summary > 0 } // read again each time the summary changes

    suspend fun readSummary() {
        val file = session.summary
        summary = if (file > 0) away { session.api.meeting(file) } else null
        if (summary != null && summary?.state != Summary.State.WORKING) session.summaryTold = true // it is in front of them
    }

    // ---- around ----

    /** Back to the empty screen. */
    fun clear() { if (turn?.isActive == true) halt(); shown = null; heard = ""; hint = ""; if (light != Light.REST) light = Light.REST }

    /** What waits for the person, and a newer version of this app. */
    fun refresh() {
        if (!session.paired) return
        val api = session.api
        viewModelScope.launch {
            try {
                readTodo()
                if (screen == Screen.GOALS) readGoals()
                if (session.summary > 0) readSummary()
                val offer = away { api.offer() }
                update = if (offer.available && Versions.newer(offer.version, Session.version(getApplication()))) offer.version else ""
            } catch (e: Refused) { if (e.signedOut && session.paired) signedOut() } catch (e: IOException) { /* the last count stays */ }
        }
    }

    private companion object {
        const val PICTURE_W = 2_000 // a mockup of a wide screen stays readable once made larger
        const val PICTURE_H = 8_000
        const val SLOW_MS = 5_000L
        const val TONE_MS = 400L
        const val NEXT_MS = 1_500L
        const val UNLOCK_LOOK_MS = 300L
        const val UNLOCK_MS = 30_000L
    }
}

fun Reply?.waits() = this != null && (confirm != null || decision != null || question != null || gesture != null)
