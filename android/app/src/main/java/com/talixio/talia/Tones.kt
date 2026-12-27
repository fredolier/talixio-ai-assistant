package com.talixio.talia

import android.content.Context
import android.media.AudioAttributes
import android.media.AudioFormat
import android.media.AudioTrack
import android.os.VibrationEffect
import android.os.Vibrator
import android.util.Log

class Tones(c: Context) {
    private val vibrator = c.getSystemService(Vibrator::class.java)

    /** [headset]: its microphone is open, and it only plays what belongs to a call. */
    fun play(tone: Tone, headset: Boolean = false) {
        if (tone.buzz.isNotEmpty() && vibrator?.hasVibrator() == true) vibrator.vibrate(VibrationEffect.createWaveform(tone.buzz, -1))
        // a phone may refuse one more sound (all its tracks taken): the tone is lost, never the turn
        try { sound(tone.samples(), headset) } catch (e: IllegalStateException) { Log.w("Talia", "no sound", e) } catch (e: UnsupportedOperationException) { Log.w("Talia", "no sound", e) }
    }

    private fun sound(sound: ShortArray, headset: Boolean) {
        val track = AudioTrack.Builder()
            .setAudioAttributes(AudioAttributes.Builder().setUsage(if (headset) AudioAttributes.USAGE_VOICE_COMMUNICATION else AudioAttributes.USAGE_ASSISTANT).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build())
            .setAudioFormat(AudioFormat.Builder().setSampleRate(Tone.RATE).setEncoding(AudioFormat.ENCODING_PCM_16BIT).setChannelMask(AudioFormat.CHANNEL_OUT_MONO).build())
            .setTransferMode(AudioTrack.MODE_STATIC).setBufferSizeInBytes(sound.size * 2).build()
        track.write(sound, 0, sound.size)
        track.notificationMarkerPosition = sound.size
        track.setPlaybackPositionUpdateListener(object : AudioTrack.OnPlaybackPositionUpdateListener {
            override fun onMarkerReached(t: AudioTrack) = t.release()
            override fun onPeriodicNotification(t: AudioTrack) {}
        })
        track.play()
    }
}
