package com.talixio.talia.core

import java.nio.ByteBuffer
import java.nio.ByteOrder
import kotlin.math.max
import kotlin.math.min
import kotlin.math.sqrt

/**
 * Finds the end of what is said: a silence of [silence] once the person spoke. The level that counts as a voice follows the noise
 * of the place, measured while nobody speaks. All in milliseconds.
 */
class EndOfSpeech(private val silence: Int = SILENCE_MS, private val patience: Int = PATIENCE_MS, private val longest: Int = LONGEST_MS) {
    enum class State { GOING_ON, SPOKEN, NOTHING_SAID }

    var spoke = false
        private set
    /** How loud the voice is now, from 0 to 1, for the light. */
    var level = 0f
        private set
    /** A voice, now: for long enough not to be a knock. */
    var speaking = false
        private set
    /** Perhaps a voice, too low to be sure: the last words of a sentence often are. */
    var faint = false
        private set
    /** For how long nobody has spoken. */
    var quiet = 0
        private set
    private var noise = QUIET_PLACE
    private var elapsed = 0
    private var loud = 0

    /** The next [n] samples at [SAMPLE_RATE]. */
    fun feed(samples: ShortArray, n: Int): State {
        val ms = n * 1000 / SAMPLE_RATE
        var sum = 0.0
        for (i in 0 until n) { val v = samples[i] / FULL_SCALE; sum += v * v }
        val rms = if (n == 0) 0.0 else sqrt(sum / n)
        level = min(1.0, rms / LOUD_VOICE).toFloat()
        elapsed += ms
        faint = rms > max(FAINTEST_VOICE, noise * ABOVE_NOISE) * FAINT
        if (rms > max(FAINTEST_VOICE, noise * ABOVE_NOISE)) {
            loud += ms
            quiet = 0
            speaking = loud >= VOICE_MS // a knock is not a word
            if (speaking) spoke = true
        } else {
            quiet += ms
            loud = 0
            speaking = false
            noise = min(noise * NOISE_KEPT + rms * (1 - NOISE_KEPT), NOISIEST)
        }
        return when {
            spoke && quiet >= silence -> State.SPOKEN
            elapsed >= longest -> if (spoke) State.SPOKEN else State.NOTHING_SAID
            !spoke && elapsed >= patience -> State.NOTHING_SAID
            else -> State.GOING_ON
        }
    }

    companion object {
        const val SAMPLE_RATE = 16_000
        const val SILENCE_MS = 2_000 // 1.1 s cut the people who look for their words
        const val PATIENCE_MS = 8_000
        const val LONGEST_MS = 120_000
        private const val VOICE_MS = 80
        private const val FULL_SCALE = 32768.0
        private const val LOUD_VOICE = 0.18
        private const val FAINTEST_VOICE = 0.010
        private const val QUIET_PLACE = 0.003
        private const val NOISIEST = 0.05
        private const val ABOVE_NOISE = 3.0
        private const val FAINT = 0.6
        private const val NOISE_KEPT = 0.9
    }
}

object Wav {
    private const val HEADER = 44
    private const val PCM_CHUNK = 16

    /** 16-bit mono samples, from [from] to [to], as a .wav file. */
    fun of(samples: ShortArray, to: Int, from: Int = 0, rate: Int = EndOfSpeech.SAMPLE_RATE): ByteArray {
        val data = (to - from) * 2
        val b = ByteBuffer.allocate(HEADER + data).order(ByteOrder.LITTLE_ENDIAN)
        b.put("RIFF".toByteArray()).putInt(HEADER - 8 + data).put("WAVE".toByteArray())
        b.put("fmt ".toByteArray()).putInt(PCM_CHUNK).putShort(1).putShort(1).putInt(rate).putInt(rate * 2).putShort(2).putShort(16)
        b.put("data".toByteArray()).putInt(data)
        for (i in from until to) b.putShort(samples[i])
        return b.array()
    }
}
