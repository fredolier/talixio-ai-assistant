package com.talixio.talia

import com.talixio.talia.core.AssistantApi
import java.io.File
import java.io.IOException

/**
 * Listens for « Talia » on the PC's microphone, while [on]. Nothing is recorded or sent: 80 ms at a time in memory, through the
 * assistant's own models. A microphone taken away, or an assistant with no model yet, is tried again later.
 */
class Wake(private val folder: File, private val api: () -> AssistantApi?, private val heard: () -> Unit) : AutoCloseable {
    enum class State { OFF, LISTENING, NO_MODEL, NO_MICROPHONE }

    @Volatile var on = false; set(v) { field = v; wakeUp() }
    /** The microphone is Talia's own for a turn. */
    @Volatile var paused = false; set(v) { field = v; wakeUp() }
    @Volatile var state = State.OFF; private set
    @Volatile var why = Microphone.Why.UNKNOWN; private set
    @Volatile private var closed = false
    private val sleep = Object()
    private val thread = Thread(::run, "wake").apply { isDaemon = true; start() }

    private fun wakeUp() = synchronized(sleep) { sleep.notifyAll() }
    private fun rest(ms: Long) = synchronized(sleep) { if (!closed) sleep.wait(ms) }

    private fun run() {
        while (!closed) {
            if (!on || paused) { state = State.OFF; rest(0); continue }
            try {
                val word = api()?.let { WakeModels.load(it, folder) }
                if (word == null) state = State.NO_MODEL else word.detector.use { listen(word) }
            } catch (e: Microphone.Missing) { why = e.why; state = State.NO_MICROPHONE } catch (e: IOException) { state = State.NO_MODEL } catch (e: Exception) { state = State.NO_MODEL; Log.say("wake word: $e") }
            if (!closed && on && !paused && state != State.LISTENING) rest(RETRY_MS)
        }
    }

    private fun listen(word: WakeModels) {
        while (on && !closed) {
            if (paused) { state = State.OFF; synchronized(sleep) { if (paused && on && !closed) sleep.wait() }; continue }
            word.detector.reset()
            Microphone(WakeDetector.CHUNK).use { mic ->
                state = State.LISTENING
                while (on && !paused && !closed) {
                    if (!mic.read()) throw Microphone.Missing(Microphone.Why.UNKNOWN, "it stopped")
                    if (word.heard(mic.piece)) { paused = true; heard() }
                }
            }
        }
        state = State.OFF
    }

    override fun close() { closed = true; wakeUp(); thread.join(CLOSE_MS) }

    private companion object { const val RETRY_MS = 60_000L; const val CLOSE_MS = 1_000L }
}
