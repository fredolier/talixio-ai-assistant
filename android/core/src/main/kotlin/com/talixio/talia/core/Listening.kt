package com.talixio.talia.core

import java.nio.ByteBuffer
import java.nio.ByteOrder
import kotlin.math.max
import kotlin.math.min
import kotlin.math.sqrt

/**
 * Finds the end of a sentence: a silence once the person spoke. The level that counts as a voice follows the noise of the
 * place, measured while nobody speaks.
 */
class EndOfSpeech {
    enum class State { GOING_ON, SPOKEN, NOTHING_SAID }

    var spoke = false
        private set
    /** How loud the voice is now, from 0 to 1, for the light. */
    var level = 0f
        private set
    private var noise = QUIET_PLACE
    private var elapsed = 0
    private var quiet = 0
    private var loud = 0

    /** The next [n] samples at [SAMPLE_RATE]. */
    fun feed(samples: ShortArray, n: Int): State {
        val ms = n * 1000 / SAMPLE_RATE
        var sum = 0.0
        for (i in 0 until n) { val v = samples[i] / FULL_SCALE; sum += v * v }
        val rms = if (n == 0) 0.0 else sqrt(sum / n)
        level = min(1.0, rms / LOUD_VOICE).toFloat()
        elapsed += ms
        if (rms > max(FAINTEST_VOICE, noise * ABOVE_NOISE)) {
            loud += ms
            quiet = 0
            if (loud >= VOICE_MS) spoke = true // a knock is not a word
        } else {
            quiet += ms
            loud = 0
            noise = min(noise * NOISE_KEPT + rms * (1 - NOISE_KEPT), NOISIEST)
        }
        return when {
            spoke && quiet >= SILENCE_MS -> State.SPOKEN
            elapsed >= LONGEST_MS -> if (spoke) State.SPOKEN else State.NOTHING_SAID
            !spoke && elapsed >= PATIENCE_MS -> State.NOTHING_SAID
            else -> State.GOING_ON
        }
    }

    companion object {
        const val SAMPLE_RATE = 16_000
        const val SILENCE_MS = 1_100
        const val PATIENCE_MS = 8_000
        const val LONGEST_MS = 30_000
        private const val VOICE_MS = 80
        private const val FULL_SCALE = 32768.0
        private const val LOUD_VOICE = 0.18
        private const val FAINTEST_VOICE = 0.010
        private const val QUIET_PLACE = 0.003
        private const val NOISIEST = 0.05
        private const val ABOVE_NOISE = 3.0
        private const val NOISE_KEPT = 0.9
    }
}

/** One sentence as it is heard, piece by piece. The sound stays in memory. */
class Sentence {
    private val all = ShortArray(EndOfSpeech.SAMPLE_RATE * EndOfSpeech.LONGEST_MS / 1000 + PIECE)
    private var n = 0
    private val end = EndOfSpeech()
    private var state = EndOfSpeech.State.GOING_ON
    val level get() = end.level

    /** The next [got] samples of [piece], [PIECE] at most; false once the sentence is over. */
    fun add(piece: ShortArray, got: Int): Boolean {
        piece.copyInto(all, n, 0, got)
        n += got
        state = end.feed(piece, got)
        return state == EndOfSpeech.State.GOING_ON && n + PIECE <= all.size
    }

    /** The sound, null when nothing was said. [ended]: by a touch, sent as it is unless it was touched by mistake. */
    fun wav(ended: Boolean): ByteArray? =
        if (state == EndOfSpeech.State.NOTHING_SAID || !end.spoke && !(ended && n > EndOfSpeech.SAMPLE_RATE / 2)) null else Wav.of(all, n)

    companion object { const val PIECE = 800 } // 50 ms
}

object Wav {
    private const val HEADER = 44
    private const val PCM_CHUNK = 16

    /** 16-bit mono samples as a .wav file. */
    fun of(samples: ShortArray, n: Int, rate: Int = EndOfSpeech.SAMPLE_RATE): ByteArray {
        val data = n * 2
        val b = ByteBuffer.allocate(HEADER + data).order(ByteOrder.LITTLE_ENDIAN)
        b.put("RIFF".toByteArray()).putInt(HEADER - 8 + data).put("WAVE".toByteArray())
        b.put("fmt ".toByteArray()).putInt(PCM_CHUNK).putShort(1).putShort(1).putInt(rate).putInt(rate * 2).putShort(2).putShort(16)
        b.put("data".toByteArray()).putInt(data)
        for (i in 0 until n) b.putShort(samples[i])
        return b.array()
    }
}
