package com.talixio.talia

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.graphics.ImageBitmap
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.talixio.talia.core.Answer
import com.talixio.talia.core.AssistantAddress
import com.talixio.talia.core.AssistantApi
import com.talixio.talia.core.Dictation
import com.talixio.talia.core.Filled
import com.talixio.talia.core.Goal
import com.talixio.talia.core.Held
import com.talixio.talia.core.Material
import com.talixio.talia.core.Pairing
import com.talixio.talia.core.Piece
import com.talixio.talia.core.Question
import com.talixio.talia.core.Refused
import com.talixio.talia.core.Reply
import com.talixio.talia.core.SentenceFeeder
import com.talixio.talia.core.Speech
import com.talixio.talia.core.SpokenWords
import com.talixio.talia.core.Todo
import com.talixio.talia.core.Versions
import com.talixio.talia.core.Waits
import java.io.IOException
import java.net.ConnectException
import java.net.UnknownHostException
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.CompletableDeferred
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.coroutineScope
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

/** The assistant this device is connected to, and the person's choices. */
interface Account {
    val address: String
    val paired: Boolean
    val api: AssistantApi
    /** How the assistant names this device in its list (Devices::describe). */
    val agent: String
    val version: String
    var aloud: Boolean
    var sounds: Boolean
    /** Talia listens again by itself when it waits for an answer. */
    var again: Boolean
    var quick: Boolean
    var wake: Boolean
    fun pair(address: String, cookie: String)
    /** Signed out: the address stays, only a new code is asked for. */
    fun forget()
}

/** This device's voice. What is said waits its turn; [stop] forgets the rest. */
interface Speaker {
    /** False when this device cannot speak: the answer is on the screen. */
    fun say(words: String): Boolean
    /** Returns once all is said. */
    suspend fun said()
    fun stop()
    fun close()
}

/**
 * One turn after another: listen, understand, answer aloud, show; and the pairing before that. The same on the phone
 * (TaliaModel) and on the PC (desktop/, PcModel), which bring their microphone, their voice and what is their own.
 */
abstract class Talk(account: Account, protected val voice: Speaker) : ViewModel() {
    abstract val session: Account

    var screen by mutableStateOf(if (account.paired) Screen.HOME else Screen.WELCOME); protected set
    var light by mutableStateOf(Light.REST); protected set
    var level by mutableFloatStateOf(0f); protected set
    var heard by mutableStateOf(""); protected set
    var shown by mutableStateOf<Shown?>(null); protected set
    var held by mutableStateOf<Held?>(null); protected set
    /** What to do or to know, under the light; empty at rest. */
    var hint by mutableStateOf(""); protected set
    var online by mutableStateOf(true); protected set
    var driving by mutableStateOf(false); protected set
    /** What waits for the person, and what is worked on; null until the assistant has said it. */
    var todo by mutableStateOf<List<Todo>?>(null); protected set
    var goals by mutableStateOf<List<Goal>?>(null); protected set
    val waiting get() = todo?.size ?: 0
    var oneTodo by mutableStateOf<Todo?>(null); protected set
    var oneGoal by mutableStateOf<Goal?>(null); protected set
    /** What became of the last touch on a list, or why the list could not be read. */
    var listNote by mutableStateOf(""); protected set
    var listBusy by mutableStateOf(false); protected set
    /** Something waits for the unlocking. */
    var locked by mutableStateOf(false); protected set
    /** The device is locked: whatever the screen, only the light is shown (ui/Covered), and no card can be touched. */
    var covered by mutableStateOf(false); protected set
    /** The version the assistant offers, when it is newer than this app. */
    var update by mutableStateOf(""); protected set
    /** What is said is being written down: [heard] so far, until it leaves. */
    var dictating by mutableStateOf(false); protected set
    /** It leaves only when the person says so ([submit]); otherwise by itself, once they are silent. */
    var byHand by mutableStateOf(false); protected set
    /** What was dictated is in [draft], to be corrected: the field has to be shown. */
    var correcting by mutableStateOf(false)
    /** What is being written, and the files that go with it. */
    val draft = Draft()
    /** Sentences said without a network: they leave when it is back, while the app is open. */
    val kept = mutableStateListOf<ByteArray>()

    // the pairing
    var invitation by mutableStateOf<Pairing.Invitation?>(null); protected set
    var pairAddress by mutableStateOf(account.address); protected set
    var pairFound by mutableStateOf(false); protected set
    var pairBusy by mutableStateOf(false); protected set
    var pairError by mutableStateOf(""); protected set

    protected var turn: Job? = null
    /** What becomes of what is being dictated, once the person has said it. */
    private enum class Then { SEND, CORRECT }
    private var then: CompletableDeferred<Then>? = null
    private var dictation: Dictation? = null
    /** This turn was called by the headset's button: heard and answered there, the phone in a pocket. */
    var byHeadset by mutableStateOf(false); protected set
    private var turns = 0
    private var last = ""
    /** What is spoken of (Todo.key): the thing open on the screen when Talia was called, and still in the turns that follow. */
    private var about = ""
    /** The kept sentence being sent, until the assistant is asked: given up before that, it is kept again. */
    protected var leaving: ByteArray? = null

    // ---- what each device brings ----

    protected abstract fun text(id: Int, vararg with: Any): String
    protected abstract fun play(tone: Tone)
    /** The microphone, until what is said is over. [tone]: said once it is ready. */
    protected abstract suspend fun listenOnce(tone: Tone?, into: Dictation)
    protected open fun withMicrophone(work: () -> Unit) = work()
    /** The wake word lets the microphone go, then listens again. */
    protected abstract fun atWork()
    protected abstract fun atRest()
    protected abstract fun decode(picture: ByteArray): ImageBitmap?
    /** The same, small: beside the message being written. */
    protected abstract fun thumbnail(picture: ByteArray): ImageBitmap?
    protected abstract fun offer(): AssistantApi.Offer
    /** A meeting is asked for aloud, or its end. */
    protected abstract suspend fun meeting(over: Boolean)
    /** The meeting being recorded, empty when none. */
    protected open fun meetingId() = ""
    protected open fun aloud() = session.aloud
    protected open fun joined() {}
    /** Before the assistant is told that this device leaves; then once it is forgotten. */
    protected open fun leave() {}
    protected open fun forgotten() {}
    protected open fun seen(waits: List<Todo>) {}
    /** The objectives are in front of the person on every screen. */
    protected open val besideGoals get() = false
    /** What else is read from the assistant with what waits, and for a screen that is no list. */
    protected open suspend fun readMore() {}
    protected open suspend fun readOther() {}

    /** Is the device locked? Asked before each way in shows anything. */
    open fun cover(): Boolean = false
    /** Must what is private wait? */
    protected open fun hidden() = false
    protected open fun shut() = false
    /** Waits for the unlocking; [closed]: what counts as locked. */
    protected open suspend fun unlocked(closed: () -> Boolean = ::cover) {}

    protected fun now() = System.currentTimeMillis() / 1000
    protected suspend fun <T> away(call: () -> T): T = withContext(Dispatchers.IO) { call() }

    /** Would a « yes » decide something? Not known: it might. */
    private suspend fun asked() = try { away { session.api.pending(now()).asked } } catch (e: Refused) { throw e } catch (e: IOException) { true }

    // ---- the pairing ----

    fun go(to: Screen) { pairError = ""; if (to != Screen.HOME) halt(); screen = to }

    open fun back() {
        pairError = ""
        when (screen) {
            Screen.SCAN, Screen.CONFIRM -> screen = home()
            Screen.ADDRESS -> { pairFound = false; screen = home() }
            Screen.TODO_ONE -> { quit(); screen = Screen.TODO }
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

    protected fun pair(address: String, code: String) = busy {
        try {
            val cookie = away { AssistantApi.pair(address, code, session.agent) }
            session.pair(address, cookie)
            pairAddress = address; pairFound = false; invitation = null; shown = null
            play(Tone.DONE)
            joined()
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
        leave()
        val api = session.api
        viewModelScope.launch { try { away { api.signOut() } } catch (e: IOException) { /* the device forgets it all the same */ } }
        forget()
        screen = Screen.WELCOME
    }

    private fun forget() {
        session.forget()
        todo = null; goals = null
        draft.clear()
        forgotten()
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
            Light.LISTENING -> submit()
            Light.THINKING, Light.SPEAKING -> halt()
            else -> if (dictating) submit() else listen(headset)
        }
    }

    /** [called]: by her name, from a distance: nobody is there to touch « Send ». */
    fun listen(headset: Boolean = false, called: Boolean = false) {
        if (!session.paired) return
        facing()
        withMicrophone { begin(headset) { oneSentence(byHand = !headset && !called && !driving && !cover()) } }
    }

    /** What was dictated leaves. */
    fun submit() = end(Then.SEND)
    fun cancelDictation() { halt(); heard = "" }
    /** What was dictated goes to the field, to be corrected there. */
    fun correct() = end(Then.CORRECT)
    private fun end(how: Then) { then?.complete(how); dictation?.finish(touched = true) }

    /** What is open on the screen goes with the sentence. One thing to decide stays there, answered beside it; anything else gives way to Talia's own screen. */
    private fun facing() {
        when (screen) {
            Screen.TODO_ONE -> { about = oneTodo?.key ?: ""; return }
            Screen.TODO -> about = todo?.singleOrNull()?.key ?: ""
            Screen.HOME -> {}
            else -> about = ""
        }
        screen = Screen.HOME
    }

    /** Typed instead of said, with the files that go with it. */
    fun write(typed: String, files: List<Attached> = emptyList()) {
        val words = typed.trim()
        if (words.isEmpty() && files.isEmpty()) return
        facing()
        begin { ask(words, spoken = false, files = upload(words, files)) }
    }

    /** What is in the field leaves. */
    fun send() { if (draft.ready) draft.take().let { (words, files) -> write(words, files) } }

    /** Pasted, chosen or dropped: goes with the next message, and stays on this device until then. */
    fun attach(given: List<Picked>) {
        if (given.isEmpty() || !session.paired) return
        draft.note = ""; draft.reading++
        viewModelScope.launch {
            try {
                for (p in given) try {
                    draft.files += away { draft.read(p).let { Attached(p.name(), p.type, it, if (p.type.startsWith("image/")) thumbnail(it) else null) } }
                } catch (e: Draft.TooLarge) { draft.note = text(R.string.file_too_large) }
                catch (e: IOException) { draft.note = text(R.string.file_unreadable) }
                catch (e: SecurityException) { draft.note = text(R.string.file_unreadable) } // the app it comes from no longer allows it
            } finally { draft.reading-- }
        }
    }

    /** The assistant takes the files, then the message is asked; stopped or refused before that, all of it is back in the field. */
    private suspend fun upload(words: String, files: List<Attached>): List<Attached> {
        if (files.isEmpty()) return files
        var there = false
        try {
            unlocked(::hidden)
            heard = named(words, files); shown = null; held = null
            light = Light.THINKING; hint = text(R.string.sending_files)
            for (f in files) if (f.id == 0) away { f.id = session.api.upload(f.name, f.type, f.bytes) }
            there = true
            return files
        } catch (e: Refused) { throw e } catch (e: IOException) { throw Refused(0, text(R.string.files_kept)) }
        finally { if (!there && session.paired) draft.giveBack(words, files) }
    }
    private fun named(words: String, files: List<Attached>) = words.ifEmpty { files.joinToString { it.name } }

    /** One of the examples under the light: said by a touch, answered aloud. */
    fun say(words: String) = begin { ask(words) }

    protected fun begin(headset: Boolean = false, work: suspend () -> Unit) {
        turn?.cancel(); leaving = null; byHeadset = headset
        val mine = ++turns
        voice.stop()
        atWork()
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

    protected fun rest(why: String = "") {
        light = Light.REST; level = 0f; hint = why
        atRest()
        refresh()
    }

    private fun fail(why: String) { play(Tone.FAILED); rest(why); light = Light.FAILED }

    private suspend fun oneSentence(byHand: Boolean) { if (!dictated(Tone.LISTENING, byHand)) rest() }

    /** Listens, and writes down what is said while it is said; then what the person wants done with it. False when nothing was said. */
    private suspend fun dictated(tone: Tone?, byHand: Boolean): Boolean {
        val d = Dictation(alone = !byHand)
        val choice = CompletableDeferred<Then>().also { then = it }
        dictation = d; hint = ""; heard = ""; this.byHand = byHand; dictating = true
        try {
            val whole = try {
                coroutineScope {
                    val writer = launch { writeDown(d) { !byHand || choice.isCompleted } }
                    listenOnce(tone, d)
                    d.finish()
                    if (!d.said) { writer.cancel(); return@coroutineScope false }
                    if (byHand && !choice.isCompleted) { light = Light.WAITING; hint = text(R.string.dictated); choice.await() }
                    dictating = false; light = Light.THINKING; hint = if (d.done) "" else text(R.string.writing_down)
                    writer.join()
                    true
                }
            } catch (e: Refused) {
                if (e.signedOut || !d.said) throw e
                keep(d.wav(), e.message ?: ""); return true
            } catch (e: IOException) { keep(d.wav(), if (online) text(R.string.kept_unreachable) else ""); return true }
            if (!whole) return false
        } finally { if (then === choice) { then = null; dictation = null; dictating = false } }
        val said = d.text
        hint = ""
        if (said.isEmpty()) rest(text(R.string.not_understood))
        else if (choice.isCompleted && choice.await() == Then.CORRECT) { heard = ""; draft.giveBack(said, emptyList()); rest(); screen = Screen.HOME; correcting = true }
        else ask(said)
        return true
    }

    /** Asks for the words of what is said, until all of it has them. Those that cannot be had are asked again, and only once it [leaves] is it an error. */
    private suspend fun writeDown(d: Dictation, leaves: () -> Boolean) = coroutineScope {
        while (!d.done) {
            if (!online && d.isOver && d.said && leaves()) throw IOException("No network")
            val w = if (online) d.work() else null
            if (w == null) { delay(LOOK_MS); continue }
            launch {
                try {
                    val words = away { if (w.live) session.api.hearing(w.sound) else session.api.hear(w.sound) }
                    d.wrote(w, words)
                    heard = d.text
                } catch (e: IOException) {
                    if (d.isOver && !w.live && leaves()) throw e
                    if (!w.live) delay(AGAIN_MS)
                    d.wrote(w, null)
                }
            }
        }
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

    private suspend fun ask(words: String, spoken: Boolean = true, files: List<Attached> = emptyList()) {
        heard = named(words, files)
        val word = if (spoken) SpokenWords.of(words) else SpokenWords.Word.NONE
        if (word != SpokenWords.Word.NONE) leaving = null
        when (word) {
            SpokenWords.Word.STOP -> { val said = away { session.api.stop() }; held = null; tell(if (hidden()) text(R.string.stopped) else said.ifEmpty { text(R.string.stopped) }) }
            SpokenWords.Word.SILENCE -> rest(text(R.string.quiet))
            SpokenWords.Word.REPEAT -> { unlocked(::hidden); tell(last.ifEmpty { text(R.string.nothing_to_repeat) }) }
            SpokenWords.Word.MEETING -> meeting(over = false)
            SpokenWords.Word.MEETING_OVER -> meeting(over = true)
            SpokenWords.Word.DRIVE_ON -> { driving = true; tell(text(R.string.driving_on)) }
            SpokenWords.Word.DRIVE_OFF -> { driving = false; answer(text(R.string.ask_waiting), true) }
            SpokenWords.Word.NONE -> answer(words, spoken, files)
        }
    }

    /** A sentence of the app's own. */
    protected suspend fun tell(words: String) {
        cover() // over the lock screen, it is said and not shown
        shown = Shown(heard, words)
        light = Light.SPEAKING
        if (aloud() && voice.say(words)) voice.said()
        rest()
    }

    protected suspend fun answer(words: String, spoken: Boolean, files: List<Attached> = emptyList()) {
        unlocked(::hidden) // a sentence can decide or do something: from a locked phone, anyone could say it
        // whoever wears the headset may be far from the phone: she answers them, but a decision waits for the phone itself
        if (shut() && asked()) unlocked()
        leaving = null
        light = Light.THINKING; shown = null; held = null; hint = ""
        val feeder = SentenceFeeder()
        var private = false // locked at some point of the answer: all of it waits
        val job = kotlin.coroutines.coroutineContext.job
        fun speak(part: String) { if (part.isNotEmpty() && voice.say(part)) { light = Light.SPEAKING; hint = "" } }
        val slow = viewModelScope.launch { delay(SLOW_MS); if (light == Light.THINKING) hint = text(R.string.still_thinking) }
        val reply = try {
            away {
                session.api.chat(words, driving, session.quick, spoken, meetingId(), shut(), about, files.map { it.id }, onTaken = { if (light == Light.THINKING) hint = text(R.string.received) }) { piece ->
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
        shown = Shown(named(words, files), last, Answer.shown(reply.text), reply)
        if (screen == Screen.TODO_ONE && reply.waits() && Todo.key(reply) != about) screen = Screen.HOME // another thing to touch: it needs the room
        Todo.key(reply)?.let { about = it }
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
        if (spoken && session.again) { delay(TONE_MS); followUp() } else atRest() // the card waits for a touch, the wake word listens again
    }

    /** Listens for the answer; nothing said: the card stays, waiting for a touch. */
    private suspend fun followUp() {
        if (dictated(null, byHand = false)) return
        rest()
        if (shown?.card.waits()) light = Light.WAITING
    }

    // ---- the cards ----

    private fun hold(h: Held) {
        held = h
        if (screen == Screen.TODO_ONE) screen = Screen.HOME // where it can be cancelled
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
                about = ""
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
        about = ""
        turn = viewModelScope.launch {
            unlocked()
            light = Light.REST
            listNote = ""; screen = list
            read(list)
        }
    }
    fun open(t: Todo) { quit(); oneTodo = t; listNote = ""; screen = Screen.TODO_ONE }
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
    /** A picture to look at; null when it cannot be read. */
    suspend fun picture(file: Int): ImageBitmap? = try { away { decode(session.api.file(file)) } } catch (e: Refused) { null } catch (e: IOException) { null }
    /** What there is to decide; null when it cannot be read, or is no longer waited for. */
    suspend fun material(q: Question): Material? = try { away { session.api.material(q.session) } } catch (e: Refused) { null } catch (e: IOException) { null }
    fun stopGoal(g: Goal) = fromList(Screen.GOALS) { session.api.stopGoal(g.id) }

    private fun fromList(list: Screen, call: () -> String) {
        if (listBusy || cover()) return
        if (screen == Screen.TODO_ONE) quit() // a touch answers: what was being said no longer does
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
        seen(waits)
        val open = oneTodo ?: return
        if (screen != Screen.TODO_ONE || shown == null || listBusy) return
        // spoken of on its own page: it shows what is asked now, or gives way to the answer that settled it
        val now = waits.firstOrNull { it.key == open.key }
        if (now != null) oneTodo = now else screen = Screen.HOME
    }
    private suspend fun readGoals() { goals = away { session.api.goals() } }
    private suspend fun read(list: Screen) {
        try { when (list) { Screen.TODO -> readTodo(); Screen.GOALS -> readGoals(); else -> readOther() } } catch (e: Refused) { if (e.signedOut) signedOut() else listNote = e.message ?: "" } catch (e: IOException) { listNote = text(R.string.cut) }
    }

    // ---- around ----

    /** Back to the empty screen. */
    fun clear() { quit(); about = "" }
    private fun quit() { if (turn?.isActive == true) halt(); shown = null; heard = ""; hint = ""; if (light != Light.REST) light = Light.REST }

    /** What waits for the person, and a newer version of this app. */
    fun refresh() {
        if (!session.paired) return
        viewModelScope.launch {
            try {
                readTodo()
                if (screen == Screen.GOALS || besideGoals) readGoals()
                readMore()
                val offer = away { offer() }
                update = if (offer.available && Versions.newer(offer.version, session.version)) offer.version else ""
            } catch (e: Refused) { if (e.signedOut && session.paired) signedOut() } catch (e: IOException) { /* the last count stays */ }
        }
    }

    private companion object {
        const val SLOW_MS = 5_000L
        const val TONE_MS = 400L
        const val LOOK_MS = 100L
        const val AGAIN_MS = 2_000L
        const val NEXT_MS = 1_500L
    }
}

fun Reply?.waits() = this != null && (confirm != null || decision != null || question != null || gesture != null)
