package com.talixio.talia

import com.talixio.talia.core.EndOfSpeech
import com.talixio.talia.core.Sentence
import java.io.IOException
import java.util.concurrent.Semaphore
import java.util.concurrent.TimeUnit
import javax.sound.sampled.AudioFormat
import javax.sound.sampled.AudioSystem
import javax.sound.sampled.LineUnavailableException
import javax.sound.sampled.TargetDataLine
import kotlin.coroutines.coroutineContext
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.isActive
import kotlinx.coroutines.withContext

/** The PC's microphone of the moment, 16 kHz, in pieces of [size] samples. The sound stays in memory. */
class Microphone internal constructor(size: Int, open: (Int) -> Line) : AutoCloseable {
    constructor(size: Int) : this(size, { if (onWindows) WaveIn(it) else JavaLine(it) })

    private val bytes = ByteArray(size * 2)
    private val line: Line
    val piece = ShortArray(size)

    init {
        if (!ONE.tryAcquire(HANDOVER_MS, TimeUnit.MILLISECONDS)) throw Missing(Why.TAKEN, "by Talia herself")
        line = try { open(bytes.size) } catch (e: Missing) { ONE.release(); Log.say("microphone: ${e.why} ${e.message}"); throw e }
    }

    /** Fills [piece]; false when the microphone gives no more. */
    fun read(): Boolean {
        if (!line.read(bytes)) return false
        for (i in piece.indices) piece[i] = ((bytes[2 * i + 1].toInt() shl 8) or (bytes[2 * i].toInt() and 0xff)).toShort()
        return true
    }

    override fun close() = try { line.close() } finally { ONE.release() }

    private companion object {
        /** One at a time: the wake word gives the microphone back before a sentence takes it, some PCs refuse it twice. */
        val ONE = Semaphore(1)
        const val HANDOVER_MS = 2_000L
    }

    internal interface Line : AutoCloseable { fun read(into: ByteArray): Boolean }

    /** Why there is none, and what is said of it. */
    enum class Why(val words: Int) { NONE(R.string.no_microphone), REFUSED(R.string.microphone_refused), TAKEN(R.string.microphone_taken), UNKNOWN(R.string.microphone_unknown) }
    class Missing(val why: Why, detail: String) : IOException(detail)
}

/** Java's own way, off Windows: to try Talia where she is written. */
private class JavaLine(size: Int) : Microphone.Line {
    private val line: TargetDataLine = try {
        val format = AudioFormat(EndOfSpeech.SAMPLE_RATE.toFloat(), 16, 1, true, false)
        AudioSystem.getTargetDataLine(format).also { it.open(format, size * BUFFERED); it.start() }
    } catch (e: LineUnavailableException) { throw none(e) } catch (e: IllegalArgumentException) { throw none(e) }

    override fun read(into: ByteArray): Boolean {
        var got = 0
        while (got < into.size) { val n = line.read(into, got, into.size - got); if (n <= 0) return false; got += n }
        return true
    }
    override fun close() { line.stop(); line.close() }
    private fun none(e: Exception) = Microphone.Missing(Microphone.Why.NONE, "$e")

    private companion object { const val BUFFERED = 20 }
}

/** The microphone for one sentence at a time. */
class Ear {
    @Volatile private var enough = false

    /** The light was clicked: the sentence is over. */
    fun finish() { enough = true }

    /** Listens until the sentence ends; null when nothing was said. [ready]: called once the microphone listens. */
    suspend fun listen(ready: () -> Unit, onLevel: (Float) -> Unit): ByteArray? = withContext(Dispatchers.IO) {
        enough = false
        Microphone(Sentence.PIECE).use { mic ->
            ready()
            val heard = Sentence()
            while (coroutineContext.isActive && !enough && mic.read()) {
                val more = heard.add(mic.piece, mic.piece.size)
                onLevel(heard.level)
                if (!more) break
            }
            heard.wav(ended = enough)
        }
    }
}
