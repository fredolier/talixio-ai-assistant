package com.talixio.talia

import android.content.Context
import android.media.AudioAttributes
import android.media.AudioFormat
import android.media.AudioTrack
import android.os.VibrationEffect
import android.os.Vibrator
import android.util.Log
import kotlin.math.PI
import kotlin.math.exp
import kotlin.math.min
import kotlin.math.sin

/** Talia's small sounds and vibrations: the same grammar as on the web page (web/app/420-talia.js, taliaTone). */
enum class Tone(val notes: List<Int>, val buzz: LongArray) {
    LISTENING(listOf(660, 880), longArrayOf(0, 25)),
    THINKING(listOf(520), longArrayOf()),
    YOUR_TURN(listOf(880, 660, 880), longArrayOf(0, 25, 90, 25)),
    FAILED(listOf(330, 220), longArrayOf(0, 320)),
    DONE(listOf(784), longArrayOf(0, 45)),
}

class Tones(c: Context) {
    private val vibrator = c.getSystemService(Vibrator::class.java)

    /** [headset]: its microphone is open, and it only plays what belongs to a call. */
    fun play(tone: Tone, headset: Boolean = false) {
        if (tone.buzz.isNotEmpty() && vibrator?.hasVibrator() == true) vibrator.vibrate(VibrationEffect.createWaveform(tone.buzz, -1))
        // a phone may refuse one more sound (all its tracks taken): the tone is lost, never the turn
        try { sound(samples(tone.notes), headset) } catch (e: IllegalStateException) { Log.w("Talia", "no sound", e) } catch (e: UnsupportedOperationException) { Log.w("Talia", "no sound", e) }
    }

    private fun sound(sound: ShortArray, headset: Boolean) {
        val track = AudioTrack.Builder()
            .setAudioAttributes(AudioAttributes.Builder().setUsage(if (headset) AudioAttributes.USAGE_VOICE_COMMUNICATION else AudioAttributes.USAGE_ASSISTANT).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build())
            .setAudioFormat(AudioFormat.Builder().setSampleRate(RATE).setEncoding(AudioFormat.ENCODING_PCM_16BIT).setChannelMask(AudioFormat.CHANNEL_OUT_MONO).build())
            .setTransferMode(AudioTrack.MODE_STATIC).setBufferSizeInBytes(sound.size * 2).build()
        track.write(sound, 0, sound.size)
        track.notificationMarkerPosition = sound.size
        track.setPlaybackPositionUpdateListener(object : AudioTrack.OnPlaybackPositionUpdateListener {
            override fun onMarkerReached(t: AudioTrack) = t.release()
            override fun onPeriodicNotification(t: AudioTrack) {}
        })
        track.play()
    }

    private fun samples(notes: List<Int>): ShortArray {
        val step = RATE * NOTE_MS / 1000
        val out = ShortArray(step * notes.size + RATE * TAIL_MS / 1000)
        for ((k, hz) in notes.withIndex()) for (i in 0 until out.size - k * step) {
            val t = i.toDouble() / RATE
            val v = sin(2 * PI * hz * t) * min(1.0, t / ATTACK_S) * exp(-t / FADE_S) * LOUDNESS
            out[k * step + i] = (out[k * step + i] + v * Short.MAX_VALUE).toInt().coerceIn(-32768, 32767).toShort()
        }
        return out
    }

    private companion object {
        const val RATE = 22_050
        const val NOTE_MS = 110
        const val TAIL_MS = 260
        const val ATTACK_S = 0.02
        const val FADE_S = 0.06
        const val LOUDNESS = 0.22
    }
}
