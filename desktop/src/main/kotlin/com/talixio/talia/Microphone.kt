package com.talixio.talia

import com.talixio.talia.core.EndOfSpeech
import com.talixio.talia.core.Sentence
import java.io.IOException
import javax.sound.sampled.AudioFormat
import javax.sound.sampled.AudioSystem
import javax.sound.sampled.LineUnavailableException
import javax.sound.sampled.TargetDataLine
import kotlin.coroutines.coroutineContext
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.isActive
import kotlinx.coroutines.withContext

/** Windows' microphone of the moment, 16 kHz, in pieces of [size] samples. The sound stays in memory. */
class Microphone(private val size: Int) : AutoCloseable {
    private val line: TargetDataLine
    private val bytes = ByteArray(size * 2)
    val piece = ShortArray(size)

    init {
        val format = AudioFormat(EndOfSpeech.SAMPLE_RATE.toFloat(), 16, 1, true, false)
        line = try {
            AudioSystem.getTargetDataLine(format).also { it.open(format, bytes.size * BUFFERED); it.start() }
        } catch (e: LineUnavailableException) { throw Missing(e) } catch (e: IllegalArgumentException) { throw Missing(e) } catch (e: SecurityException) { throw Missing(e) }
    }

    /** Fills [piece]; false when the microphone gives no more. */
    fun read(): Boolean {
        var got = 0
        while (got < bytes.size) { val n = line.read(bytes, got, bytes.size - got); if (n <= 0) return false; got += n }
        for (i in 0 until size) piece[i] = ((bytes[2 * i + 1].toInt() shl 8) or (bytes[2 * i].toInt() and 0xff)).toShort()
        return true
    }

    override fun close() { line.stop(); line.close() }

    /** None, or not allowed. */
    class Missing(why: Exception) : IOException(why)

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
