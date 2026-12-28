package com.talixio.talia

import android.Manifest
import android.app.Application
import android.app.KeyguardManager
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.ImageDecoder
import android.net.ConnectivityManager
import android.net.Network
import android.net.Uri
import android.os.Build
import android.os.SystemClock
import android.provider.OpenableColumns
import android.webkit.MimeTypeMap
import androidx.annotation.StringRes
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.graphics.asImageBitmap
import androidx.lifecycle.viewModelScope
import com.talixio.talia.core.Summary
import com.talixio.talia.core.Todo
import com.talixio.talia.core.Waits
import java.io.IOException
import java.nio.ByteBuffer
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.ensureActive
import kotlinx.coroutines.job
import kotlinx.coroutines.launch

/** Talia on the phone: her turn (Talk), with the phone's microphone and voice, the lock screen, the headset's button and the meetings. */
class TaliaModel private constructor(val app: Application, override val session: Session) : Talk(session, Voice(app)) {
    constructor(app: Application) : this(app, Session(app).also { it.adoptEarlier() })
    private val ear = Ear()
    private val headset = Headset(app)
    private val tones = Tones(app)
    private val keyguard = app.getSystemService(KeyguardManager::class.java)
    private val network = app.getSystemService(ConnectivityManager::class.java)

    /** The last meeting's summary; null until the assistant has said where it stands, or when there is none. */
    var summary by mutableStateOf<Summary?>(null); private set

    /** The microphone is asked for by the activity, then [listen] again. */
    var askMicrophone by mutableStateOf(false)
    /** What the microphone was asked for. */
    private var onceHeard: () -> Unit = ::listen

    private val connection = object : ConnectivityManager.NetworkCallback() {
        override fun onAvailable(n: Network) { viewModelScope.launch { online = true; sendKept() } }
        override fun onLost(n: Network) { viewModelScope.launch { online = network.activeNetwork != null } }
    }

    init {
        online = network.activeNetwork != null
        network.registerDefaultNetworkCallback(connection)
        headset.watch { if (byHeadset) { byHeadset = false; voice.stop() } } // what was for the headset is not finished by the loudspeaker
    }

    override fun onCleared() {
        network.unregisterNetworkCallback(connection)
        headset.unwatch()
        voice.close()
    }

    override fun text(@StringRes id: Int, vararg with: Any) = app.getString(id, *with)
    override fun play(tone: Tone) = play(tone, headset = false)
    private fun play(tone: Tone, headset: Boolean) { if (session.sounds && !MeetingService.recording) tones.play(tone, headset) } // nothing is heard in a meeting
    override fun enough() = ear.finish()
    override fun atWork() = WakeService.pause(app)
    override fun atRest() = WakeService.resume(app)
    override fun offer() = session.api.offer()
    override fun joined() = Watch.start(app)
    override fun leave() { WakeService.stop(app); MeetingService.end(app) }
    override fun forgotten() { Watch.stop(app); Notices.none(app, Notices.WAITS); Widget.draw(app); summary = null }
    override fun seen(waits: List<Todo>) = Watch.seen(app, waits, here = MainActivity.visible)
    /** Never larger in memory than a phone can draw. */
    override fun decode(picture: ByteArray) = small(picture, PICTURE_W, PICTURE_H)?.asImageBitmap()
    /** Turned the way it was taken, where Android does it by itself. */
    override fun thumbnail(picture: ByteArray) = (if (Build.VERSION.SDK_INT < 28) small(picture, THUMBNAIL, THUMBNAIL) else try {
        ImageDecoder.decodeBitmap(ImageDecoder.createSource(ByteBuffer.wrap(picture))) { d, i, _ -> d.setTargetSampleSize(maxOf(1, minOf(i.size.width, i.size.height) / THUMBNAIL)) }
    } catch (e: IOException) { null })?.asImageBitmap()
    private fun small(b: ByteArray, w: Int, h: Int): Bitmap? {
        val size = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        BitmapFactory.decodeByteArray(b, 0, b.size, size)
        var less = 1
        while (size.outWidth / less > w || size.outHeight / less > h) less *= 2
        return BitmapFactory.decodeByteArray(b, 0, b.size, BitmapFactory.Options().apply { inSampleSize = less })
    }

    /** Pasted, come from the keyboard, dropped or chosen: another app holds each, and says its name and its type. */
    fun attachContent(files: List<Uri>) = attach(files.map { u ->
        val type = app.contentResolver.getType(u) ?: ""
        Picked(type, { nameOf(u) ?: listOfNotNull(text(R.string.pasted_picture), MimeTypeMap.getSingleton().getExtensionFromMimeType(type) ?: type.substringAfter('/').ifEmpty { null }).joinToString(".") }) { app.contentResolver.openInputStream(u) }
    })
    private fun nameOf(u: Uri): String? = try {
        app.contentResolver.query(u, arrayOf(OpenableColumns.DISPLAY_NAME), null, null, null)?.use { if (it.moveToFirst()) it.getString(0) else null }?.ifEmpty { null }
    } catch (e: RuntimeException) { null } // that app does not say it, each in its own way: the file is still read

    // ---- the lock screen, the headset ----

    /** Is the phone locked? Asked before each way in shows anything; uncovers by itself once unlocked. */
    override fun cover(): Boolean {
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
    override fun shut() = keyguard.isKeyguardLocked
    override fun hidden() = keyguard.isKeyguardLocked && !(inHeadset() && !keyguard.isDeviceLocked)

    /** Any app can say that the headset's button was pressed: it counts while a headset is there. */
    private fun inHeadset() = byHeadset && headset.worn()
    override fun aloud() = (session.aloud || inHeadset()) && !MeetingService.recording

    /** What was said to a locked phone, still heard or already waiting for the unlocking, is dropped: whoever asked it has gone, or could not unlock. The next to unlock asked nothing. */
    fun giveUp() {
        if (!locked && !(covered && turn?.isActive == true)) return
        turn?.cancel()
        voice.stop()
        locked = false; heard = ""
        leaving?.let { kept.add(0, it) }; leaving = null // said to an unlocked phone: it stays the owner's
        rest()
    }

    /** Waits for the unlocking; [closed]: what counts as locked, the lock screen itself for what is shown. */
    override suspend fun unlocked(closed: () -> Boolean) {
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

    // ---- the microphone ----

    override fun withMicrophone(work: () -> Unit) {
        if (app.checkSelfPermission(Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED) work()
        else { onceHeard = work; askMicrophone = true }
    }
    fun microphoneGranted() = onceHeard()

    /** One sentence, by the headset's microphone when its button called. [tone]: said once the microphone is ready. */
    override suspend fun listenOnce(tone: Tone?): ByteArray? {
        light = Light.LISTENING
        val there = byHeadset && !MeetingService.recording && headset.open()
        try {
            if (tone != null || there) play(tone ?: Tone.LISTENING, there) // opening the headset took a while: when to speak is said again
            return ear.listen(if (there) headset.microphone else null) { level = it }
        } finally { level = 0f; if (there) headset.close() }
    }

    // ---- a meeting ----

    override suspend fun meeting(over: Boolean) {
        if (over && !MeetingService.recording) { tell(text(R.string.no_meeting)); return }
        if (over) endMeeting()
        rest(); unlocked()
        light = Light.REST; screen = Screen.MEETING
    }

    override fun meetingId() = MeetingService.now?.takeIf { it.stage == MeetingService.Stage.RECORDING }?.id ?: ""

    /** Once the person has said that the room knows. */
    fun recordMeeting() = withMicrophone {
        halt(); clear()
        forgetSummary()
        WakeService.pause(app)
        MeetingService.record(app)
    }
    fun endMeeting() = MeetingService.end(app)
    fun sendMeeting() = MeetingService.send(app)
    fun discardMeeting() { viewModelScope.launch { away { MeetingService.discard(app) } } }

    /** Asked with a touch, answered in writing: the room is not disturbed. */
    fun askDecided() = begin { answer(text(R.string.meeting_decided), spoken = false) }

    fun forgetSummary() { session.summary = 0; summary = null; MeetingService.told(); Notices.none(app, Notices.SUMMARY) }

    /** A summary is awaited, or there to be read. */
    val summarised: Boolean get() { summary; return session.summary > 0 } // read again each time the summary changes

    override suspend fun readMore() { if (session.summary > 0) readSummary() }
    override suspend fun readOther() = readSummary()
    suspend fun readSummary() {
        val file = session.summary
        summary = if (file > 0) away { session.api.meeting(file) } else null
        if (summary != null && summary?.state != Summary.State.WORKING) session.summaryTold = true // it is in front of them
    }

    private companion object {
        const val PICTURE_W = 2_000 // a mockup of a wide screen stays readable once made larger
        const val PICTURE_H = 8_000
        const val THUMBNAIL = 200
        const val UNLOCK_LOOK_MS = 300L
        const val UNLOCK_MS = 30_000L
    }
}

