package com.talixio.talia

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asComposeImageBitmap
import androidx.compose.ui.graphics.asSkiaBitmap
import androidx.compose.ui.graphics.toComposeImageBitmap
import androidx.lifecycle.viewModelScope
import com.talixio.talia.core.AssistantAddress
import com.talixio.talia.core.AssistantApi
import com.talixio.talia.core.Dictation
import com.talixio.talia.core.Refused
import com.talixio.talia.core.Todo
import com.talixio.talia.ui.Words
import java.awt.datatransfer.Transferable
import java.io.File
import java.io.IOException
import java.time.LocalTime
import java.time.format.DateTimeFormatter
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.jetbrains.skia.Bitmap
import org.jetbrains.skia.Image
import org.jetbrains.skia.SamplingMode
import org.json.JSONArray
import org.json.JSONObject

/** Talia on the PC: her turn (Talk), with Windows' microphone and voice, the wake word, and the connection by the browser. */
class PcModel(override val session: PcAccount, folder: File, voice: Speaker, private val browse: (String) -> Unit, private val ears: Boolean = true, private val closed: () -> Boolean = Lock::on, private val clipboard: () -> Transferable? = Given::clipboard, hands: Hands = WindowsHands) : Talk(session, voice) {
    private val ear = Ear()
    private val word = Wake(File(folder, "wake"), { session.takeIf { it.paired }?.api }) { viewModelScope.launch { called() } }

    /** « Talia » was said while her window was not in front: the answer comes in a bubble. */
    var bubble by mutableStateOf(false); private set
    /** The window is wide: what waits and the objectives stay beside the conversation. */
    var wide = false; set(v) { if (v && !field) { field = true; refresh() } else field = v }
    /** Is Talia's window in front of the person? */
    var inFront: () -> Boolean = { false }
    /** Something new waits: said by a notification of Windows. */
    var news: () -> Unit = {}
    /** The assistant did something on this PC: said by a notification of Windows. */
    var acted: (String) -> Unit = {}
    /** The assistant may act on this PC. */
    var acts by mutableStateOf(session.acts); private set
    /** Its last gestures here, the latest first: the time and what it was. */
    var traces by mutableStateOf(emptyList<String>()); private set
    private val gestures = Gestures({ session.address }, browse, hands)
    /** The wake word is wanted; what becomes of it: [wakeState]. */
    var wake by mutableStateOf(session.wake); private set
    var waitsBrowser by mutableStateOf(false); private set
    var soundNote by mutableStateOf(""); private set
    /** Why the last try found no microphone; none once it was heard. */
    var noMicrophone by mutableStateOf<Microphone.Why?>(null); private set
    private var connection: Connection? = null
    private var told: Set<String>? = null

    /** The session is locked: no wake word, no turn, no bubble, until it is unlocked ([watchLock]). */
    private var asleep = closed()

    init {
        listenForWord()
        viewModelScope.launch { around() }
        viewModelScope.launch { obey() }
        viewModelScope.launch { while (true) { watchLock(); delay(LOCK_LOOK_MS) } }
    }

    fun close() { connection?.close(); word.close(); voice.close() }

    override fun text(id: Int, vararg with: Any) = Words.text(id, *with)
    override fun play(tone: Tone) { if (session.sounds) Sounds.play(tone) }
    override fun atWork() { word.paused = true }
    override fun atRest() { word.paused = false }
    override fun offer() = session.api.offer(AssistantApi.PC)
    override fun decode(picture: ByteArray): ImageBitmap? = try { Image.makeFromEncoded(picture).toComposeImageBitmap() } catch (e: IllegalArgumentException) { null }
    override fun thumbnail(picture: ByteArray) = decode(picture)?.let { whole ->
        val less = maxOf(1, minOf(whole.width, whole.height) / THUMBNAIL)
        Bitmap().apply { allocN32Pixels(maxOf(1, whole.width / less), maxOf(1, whole.height / less)) }.also { Image.makeFromBitmap(whole.asSkiaBitmap()).scalePixels(it.peekPixels()!!, SamplingMode.MITCHELL, false) }.asComposeImageBitmap()
    }

    /** Pasted in the field, or dropped on the window: are there files or a picture in it? */
    fun give(what: Transferable?): Boolean = Given.of(what, text(R.string.pasted_picture)).also(::attach).isNotEmpty()
    fun paste() = give(clipboard())
    fun chooseFiles() = attach(Given.chosen(text(R.string.attach)))

    override val besideGoals get() = wide
    override suspend fun meeting(over: Boolean) = tell(text(R.string.meeting_phone))

    override suspend fun listenOnce(tone: Tone?, into: Dictation) {
        light = Light.LISTENING
        try { heard(into) { if (tone != null) play(tone) } }
        catch (e: Microphone.Missing) { throw Refused(0, text(e.why.words)) } finally { level = 0f }
    }

    private suspend fun heard(into: Dictation, ready: () -> Unit) = try {
        ear.listen(into, ready) { level = it }
        if (!into.said && Consent.refused()) throw Microphone.Missing(Microphone.Why.REFUSED, "silence") // some PCs give silence and no error
        noMicrophone = null
    } catch (e: Microphone.Missing) { noMicrophone = e.why; throw e }

    /** Windows' page where the microphone is allowed, or chosen. */
    fun openMicrophoneSettings() = browse(if (noMicrophone == Microphone.Why.REFUSED) Consent.PAGE else SOUND_PAGE)

    // ---- the wake word ----

    val wakeState get() = word.state
    val wakeWhy get() = word.why
    fun listenFor(on: Boolean) { wake = on; session.wake = on; listenForWord() }
    private fun listenForWord() { word.on = ears && session.paired && session.wake && !asleep }

    internal fun called() {
        if (!session.paired || closed()) { atRest(); return }
        bubble = !inFront()
        listen(called = true)
    }

    fun closeBubble(quiet: Boolean = true) { bubble = false; if (quiet) { halt(); clear() } }

    // ---- the locked PC: anyone could be in front of it ----

    private fun watchLock() {
        val now = closed()
        if (now == asleep) return
        asleep = now
        listenForWord()
        if (!now) { refresh(); return }
        trying?.cancel()
        hush()
    }
    private fun hush() { halt(); bubble = false }
    override fun cover() = closed()
    override fun hidden() = closed()
    override fun shut() = closed()
    /** Nothing waits for the unlocking on a PC: the turn ends there. */
    override suspend fun unlocked(closed: () -> Boolean) { if (closed()) { hush(); throw CancellationException("locked") } }

    // ---- the connection ----

    /** The assistant's page opens and asks; its answer comes back by itself. */
    fun connect() {
        connection?.close()
        val address = pairAddress
        val mine = Connection(address, text(R.string.connect_page)) { code -> viewModelScope.launch { giveUp(); pair(address, code) } }
        connection = mine
        waitsBrowser = true
        browse(mine.link)
        viewModelScope.launch { delay(ANSWER_MS); if (connection === mine) giveUp() }
    }
    fun giveUp() { connection?.close(); connection = null; waitsBrowser = false }

    override fun joined() { told = null; acts = session.acts; listenForWord(); refresh() }
    override fun leave() = giveUp()
    override fun forgotten() { acts = session.acts; traces = emptyList(); listenForWord(); told = null; bubble = false }

    // ---- around ----

    /** What the person has not been told of yet, once: not what waited when Talia started. */
    override fun seen(waits: List<Todo>) {
        val now = waits.map { it.key }.toSet()
        val before = told
        told = now
        if (before != null && (now - before).isNotEmpty() && session.tell && !inFront()) news()
    }

    /** What waits is looked at from time to time; an assistant that did not answer is tried again, and gets what was kept. */
    private suspend fun around() {
        var n = 0
        while (true) {
            if (session.paired && (!online || kept.isNotEmpty())) {
                online = away { AssistantAddress.check(session.address).state != AssistantAddress.State.UNREACHABLE }
                if (online) sendKept()
            }
            if (n++ % LOOKS_A_READ == 0) refresh()
            delay(LOOK_MS)
        }
    }

    // ---- what the assistant asks of this PC ----

    fun letAct(on: Boolean) { session.acts = on; acts = on }
    private fun mayAct() = session.paired && session.acts && !closed()

    /** Comes to the assistant for its orders while the person lets it; once turned off or locked, it is told so and nothing more is taken. */
    private suspend fun obey() {
        var results = JSONArray()
        var expected = false
        while (true) {
            val takes = mayAct()
            var wait = ORDERS_MS
            if (session.paired && (takes || expected || results.length() > 0)) try {
                val told = results
                val orders = away { session.api.orders(told, takes) }
                results = JSONArray()
                expected = takes
                for (o in orders.take(MOST_ORDERS)) results.put(act(o).told(o.optInt("id")))
                if (results.length() > 0) wait = 0
            } catch (e: IOException) { results = JSONArray(); expected = false; wait = LOOK_MS } // an assistant from before 1.330.0, or none
            delay(wait)
        }
    }

    /** Looked at again just before: the PC may have been locked, or the switch turned off, since the order was taken. */
    private suspend fun act(order: JSONObject): Gestures.Answer {
        if (!mayAct()) return Gestures.Answer(Gestures.REFUSED)
        val answer = away { gestures.carry(order) }
        val done = answer.done ?: return answer
        val words = text(done.words, done.about)
        traces = (listOf(LocalTime.now().format(DateTimeFormatter.ofPattern("HH:mm")) + "  " + words) + traces).take(TRACES)
        if (done.words != R.string.did_sound) acted(words)
        return answer
    }

    // ---- « Try » the microphone and the loudspeaker ----

    private var trying: Job? = null
    private var tried: Dictation? = null
    fun trySound() {
        if (trying?.isActive == true) { tried?.finish(); return }
        halt(); atWork()
        soundNote = text(R.string.sound_speak)
        trying = viewModelScope.launch {
            try {
                val d = Dictation(alone = true).also { tried = it }
                heard(d) { Sounds.play(Tone.LISTENING) }
                soundNote = text(if (d.said) R.string.sound_ok else R.string.sound_nothing)
                if (d.said) { Sounds.play(Tone.DONE); if (voice.say(soundNote)) voice.said() else soundNote = text(R.string.no_voice) }
            } catch (e: Microphone.Missing) { soundNote = text(e.why.words) } finally { level = 0f; atRest() }
        }
    }
    override fun back() { soundNote = ""; super.back() }

    private companion object {
        const val THUMBNAIL = 200
        const val SOUND_PAGE = "ms-settings:sound"
        const val ANSWER_MS = 600_000L
        const val LOOK_MS = 20_000L
        const val ORDERS_MS = 2_000L
        const val MOST_ORDERS = 5
        const val TRACES = 5
        const val LOCK_LOOK_MS = 500L
        const val LOOKS_A_READ = 9 // three minutes
    }
}
