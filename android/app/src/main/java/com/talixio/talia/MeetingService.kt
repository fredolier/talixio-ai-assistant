package com.talixio.talia

import android.Manifest
import android.annotation.SuppressLint
import android.app.Notification
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.content.pm.ServiceInfo
import android.media.AudioFormat
import android.media.AudioRecord
import android.media.MediaRecorder
import android.os.Build
import android.os.Handler
import android.os.IBinder
import android.os.Looper
import android.os.PowerManager
import android.os.SystemClock
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import com.talixio.talia.core.Meeting
import com.talixio.talia.core.Refused
import com.talixio.talia.core.Sound
import com.talixio.talia.core.Summary
import java.io.File
import java.io.IOException
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

/**
 * A meeting recorded by the phone, its screen off (1.295.0): one thread writes the sound on the phone, another sends it
 * (core/Meeting). Started by a touch only, with its notification and Android's microphone marker the whole time. Ended, it
 * stays until everything has left and, for a while, until the summary is there.
 */
class MeetingService : Service() {
    @Volatile private var recording = false
    /** Something is recorded or sent: one meeting at a time. */
    @Volatile private var active = false
    /** Which meeting: a new one may start while the summary of the last is awaited. */
    @Volatile private var turn = 0
    private var awake: PowerManager.WakeLock? = null
    private val main = Handler(Looper.getMainLooper())

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        when (intent?.action) {
            RECORD -> if (!active || now?.stage != Stage.RECORDING && now?.stage != Stage.SENDING) { if (elsewhere(this)) refuse() else begin(record = !left(this)) } // one still on the phone leaves first
            SEND -> if (!active) { if (elsewhere(this)) refuse() else begin(record = false) }
            END -> recording = false
            // Android took the app down and starts it again without a word: what is recorded leaves, nothing more is
            // recorded without the person
            null -> if (!active) { if (left(this) && !elsewhere(this)) begin(record = false) else stopSelf() }
        }
        return START_STICKY
    }

    override fun onDestroy() { recording = false; active = false; awake?.takeIf { it.isHeld }?.release(); super.onDestroy() }

    /** The one on the phone is another assistant's: nothing leaves, nothing is recorded over it. */
    private fun refuse() {
        startForeground(Notices.MEETING, notice()) // Android wants it of a service it started
        turn++
        finish(turn, "")
    }

    private fun begin(record: Boolean) {
        val hears = checkSelfPermission(Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED
        if (record && !hears) { refuse(); return }
        val kind = if (record) ServiceInfo.FOREGROUND_SERVICE_TYPE_MICROPHONE else ServiceInfo.FOREGROUND_SERVICE_TYPE_DATA_SYNC
        now = Now(if (record) Stage.RECORDING else Stage.SENDING, SystemClock.elapsedRealtime())
        if (Build.VERSION.SDK_INT >= 30) startForeground(Notices.MEETING, notice(), kind) else startForeground(Notices.MEETING, notice())
        awake?.takeIf { it.isHeld }?.release()
        awake = getSystemService(PowerManager::class.java).newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "talia:meeting").apply { acquire(LONGEST_MS) }
        if (record) Meeting(folder(this)).discard(null) // what a start that recorded nothing may have left
        val m = Meeting(folder(this), "meeting-${SimpleDateFormat("yyyy-MM-dd-HH-mm", Locale.ROOT).format(Date())}.${Sound.EXTENSION}", Session(this).address)
        active = true
        val mine = ++turn
        recording = record
        if (record) Thread({ record(m) }, "talia-meeting").start() else m.end()
        Thread({ send(m, mine) }, "talia-courier").start()
    }

    @SuppressLint("MissingPermission")
    private fun record(m: Meeting) {
        val until = SystemClock.elapsedRealtime() + LONGEST_MS
        try {
            Encoder().use { encoder ->
                m.sound.write().use { file ->
                    while (recording && SystemClock.elapsedRealtime() < until) {
                        val mic = microphone()
                        if (mic == null) { Thread.sleep(AGAIN_MS); continue } // someone else has it: a call
                        try {
                            mic.startRecording()
                            val chunk = ShortArray(Sound.SAMPLES)
                            while (recording && SystemClock.elapsedRealtime() < until) {
                                val n = mic.read(chunk, 0, chunk.size)
                                if (n <= 0) break
                                encoder.add(chunk, n, file::add)
                            }
                        } finally { mic.release() }
                    }
                    encoder.end(file::add)
                }
            }
        } catch (e: Exception) { // no encoder, no room on the phone: what is written is kept, and said
            tell { copy(trouble = getString(if (m.sound.bytes > 0) R.string.meeting_stopped else R.string.meeting_none_more)) }
        }
        recording = false
        m.end()
        tell { copy(stage = Stage.SENDING) }
        again()
        WakeService.resume(this)
    }

    @SuppressLint("MissingPermission")
    private fun microphone(): AudioRecord? {
        val least = AudioRecord.getMinBufferSize(Sound.RATE, AudioFormat.CHANNEL_IN_MONO, AudioFormat.ENCODING_PCM_16BIT)
        val mic = AudioRecord(MediaRecorder.AudioSource.MIC, Sound.RATE, AudioFormat.CHANNEL_IN_MONO, AudioFormat.ENCODING_PCM_16BIT, maxOf(least, Sound.SAMPLES * BUFFERED) * 2)
        if (mic.state == AudioRecord.STATE_INITIALIZED) return mic
        mic.release()
        return null
    }

    /** Until everything is at the assistant. Without a network: again, less and less often. */
    private fun send(m: Meeting, mine: Int) {
        var wait = AGAIN_MS
        var tries = 0
        while (active) {
            try {
                val step = m.step(Session(this).api)
                wait = AGAIN_MS; tries = 0
                tell { copy(id = m.id, lines = m.lines, late = false) }
                when (step) {
                    Meeting.Step.SENT -> continue
                    Meeting.Step.UP_TO_DATE -> Thread.sleep(AGAIN_MS)
                    Meeting.Step.EMPTY -> { m.discard(null); finish(mine, now?.trouble?.ifEmpty { null }); return }
                    Meeting.Step.ELSEWHERE -> { recording = false; if (m.over) { finish(mine, ""); return } else Thread.sleep(AGAIN_MS) }
                    Meeting.Step.DONE -> { Session(this).summary = m.file; m.discard(null); summary(m.file, m.to, mine); return }
                }
            } catch (e: IOException) {
                tell { copy(late = true) }
                // ended, and nothing goes through: it stays on the phone, to be sent again by a touch
                if (!recording && (e is Refused && e.signedOut || ++tries >= MOST_TRIES)) { finish(mine, if (e is Refused) e.message ?: "" else getString(R.string.server_unreachable)); return }
                Thread.sleep(wait)
                wait = (wait * 2).coerceAtMost(LONGEST_WAIT_MS)
            }
        }
    }

    /** Waits for the summary a while; later, the look every quarter of an hour tells it (Watch). */
    private fun summary(file: Int, of: String, mine: Int) {
        tell { copy(stage = Stage.SUMMARISING) }
        again()
        val until = SystemClock.elapsedRealtime() + SUMMARY_MS
        while (active && turn == mine && SystemClock.elapsedRealtime() < until) {
            val api = Session(this).api
            if (api.address != of) break
            val state = try { api.meeting(file).state } catch (e: IOException) { Summary.State.WORKING }
            if (state != Summary.State.WORKING) { Watch.summary(this, state); break }
            Thread.sleep(SUMMARY_LOOK_MS)
        }
        finish(mine, null)
    }

    private fun finish(mine: Int, trouble: String?) = main.post {
        if (turn != mine) return@post
        now = trouble?.let { Now(if (left(this)) Stage.LEFT else Stage.NONE, 0, trouble = it) }
        active = false
        stopForeground(STOP_FOREGROUND_REMOVE)
        stopSelf()
    }

    private fun again() = main.post { if (now != null) Notices.show(this, Notices.MEETING, notice()) }

    private fun notice(): Notification {
        val at = now?.stage
        val b = Notices.quiet(this, getString(when (at) { Stage.RECORDING -> R.string.meeting_on; Stage.SUMMARISING -> R.string.meeting_summarising; else -> R.string.meeting_sending }), MainActivity.MEETING)
        if (at == Stage.RECORDING) b.setUsesChronometer(true).setShowWhen(true).setWhen(System.currentTimeMillis()).addAction(Notification.Action.Builder(null, getString(R.string.meeting_end),
            PendingIntent.getService(this, Notices.MEETING, Intent(this, MeetingService::class.java).setAction(END), PendingIntent.FLAG_IMMUTABLE)).build())
        return b.build()
    }

    enum class Stage { RECORDING, SENDING, SUMMARISING, /** Kept on the phone: it has to be sent again. */ LEFT, /** The phone could not record. */ NONE }
    /** What the screen shows. [since]: by elapsedRealtime. [late]: the last piece could not leave yet. */
    data class Now(val stage: Stage, val since: Long, val id: String = "", val lines: List<String> = emptyList(), val late: Boolean = false, val trouble: String = "")

    companion object {
        private const val RECORD = "com.talixio.talia.MEETING_RECORD"
        private const val SEND = "com.talixio.talia.MEETING_SEND"
        private const val END = "com.talixio.talia.MEETING_END"
        private const val AGAIN_MS = 1_000L
        private const val LONGEST_WAIT_MS = 60_000L
        private const val LONGEST_MS = 12 * 3_600_000L // forgotten: it ends by itself
        private const val SUMMARY_MS = 15 * 60_000L
        private const val SUMMARY_LOOK_MS = 10_000L
        private const val BUFFERED = 16
        private const val MOST_TRIES = 30 // about 25 minutes

        /** The meeting under way, or null. */
        var now by mutableStateOf<Now?>(null)
            internal set
        /** Two threads write what the screen shows. */
        @Synchronized private fun tell(change: Now.() -> Now) { now = now?.change() }
        val recording get() = now?.stage == Stage.RECORDING

        private fun folder(c: Context) = File(c.filesDir, "meeting")
        /** A meeting that is still on the phone, whole or in part. */
        fun left(c: Context) = File(folder(c), "sound.${Sound.EXTENSION}").length() > 0

        /** That meeting is for another assistant than the one this phone is connected to now. */
        fun elsewhere(c: Context) = left(c) && Meeting(folder(c)).to != Session(c).address

        fun record(c: Context) { c.startForegroundService(Intent(c, MeetingService::class.java).setAction(RECORD)) }
        fun send(c: Context) { c.startForegroundService(Intent(c, MeetingService::class.java).setAction(SEND)) }
        fun end(c: Context) { if (recording) c.startService(Intent(c, MeetingService::class.java).setAction(END)) }
        /** The summary was read: nothing more to show, though the service may still be ending. */
        fun told() { if (now?.stage == Stage.SUMMARISING || now?.stage == Stage.NONE) now = null }
        /** Forgets the one left on the phone. Not on the main thread. */
        fun discard(c: Context) { Meeting(folder(c)).discard(Session(c).takeIf { it.paired }?.api); now = null }
    }
}
