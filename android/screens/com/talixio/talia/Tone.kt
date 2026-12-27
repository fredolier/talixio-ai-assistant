package com.talixio.talia

import kotlin.math.PI
import kotlin.math.exp
import kotlin.math.min
import kotlin.math.sin

/** Talia's small sounds and vibrations: the same grammar as on the web page (web/app/420-talia.js, taliaTone). */
enum class Tone(private val notes: List<Int>, val buzz: LongArray) {
    LISTENING(listOf(660, 880), longArrayOf(0, 25)),
    THINKING(listOf(520), longArrayOf()),
    YOUR_TURN(listOf(880, 660, 880), longArrayOf(0, 25, 90, 25)),
    FAILED(listOf(330, 220), longArrayOf(0, 320)),
    DONE(listOf(784), longArrayOf(0, 45));

    /** The sound, 16-bit mono at [RATE]. */
    fun samples(): ShortArray {
        val step = RATE * NOTE_MS / 1000
        val out = ShortArray(step * notes.size + RATE * TAIL_MS / 1000)
        for ((k, hz) in notes.withIndex()) for (i in 0 until out.size - k * step) {
            val t = i.toDouble() / RATE
            val v = sin(2 * PI * hz * t) * min(1.0, t / ATTACK_S) * exp(-t / FADE_S) * LOUDNESS
            out[k * step + i] = (out[k * step + i] + v * Short.MAX_VALUE).toInt().coerceIn(-32768, 32767).toShort()
        }
        return out
    }

    companion object {
        const val RATE = 22_050
        private const val NOTE_MS = 110
        private const val TAIL_MS = 260
        private const val ATTACK_S = 0.02
        private const val FADE_S = 0.06
        private const val LOUDNESS = 0.22
    }
}
