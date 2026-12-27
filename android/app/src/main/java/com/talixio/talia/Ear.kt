package com.talixio.talia

import android.annotation.SuppressLint
import android.media.AudioDeviceInfo
import android.media.AudioFormat
import android.media.AudioRecord
import android.media.MediaRecorder
import com.talixio.talia.core.EndOfSpeech
import com.talixio.talia.core.Wav
import kotlin.coroutines.coroutineContext
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.isActive
import kotlinx.coroutines.withContext

/** The microphone, for one sentence at a time. The sound stays in memory. */
class Ear {
    @Volatile private var enough = false

    /** The person touched the light: the sentence is over. */
    fun finish() { enough = true }

    /** Listens until the sentence ends; null when nothing was said, or when the microphone cannot be had. */
    @SuppressLint("MissingPermission") // asked for by the screen, before
    suspend fun listen(from: AudioDeviceInfo? = null, onLevel: (Float) -> Unit): ByteArray? = withContext(Dispatchers.IO) {
        enough = false
        val rate = EndOfSpeech.SAMPLE_RATE
        val least = AudioRecord.getMinBufferSize(rate, AudioFormat.CHANNEL_IN_MONO, AudioFormat.ENCODING_PCM_16BIT)
        val mic = open(rate, maxOf(least, CHUNK * BUFFERED)) ?: return@withContext null
        try {
            if (from != null) mic.preferredDevice = from
            mic.startRecording()
            val all = ShortArray(rate * EndOfSpeech.LONGEST_MS / 1000 + CHUNK)
            var n = 0
            val end = EndOfSpeech()
            val chunk = ShortArray(CHUNK)
            var state = EndOfSpeech.State.GOING_ON
            while (coroutineContext.isActive && !enough && state == EndOfSpeech.State.GOING_ON && n + CHUNK <= all.size) {
                val got = mic.read(chunk, 0, CHUNK)
                if (got <= 0) break
                chunk.copyInto(all, n, 0, got)
                n += got
                state = end.feed(chunk, got)
                onLevel(end.level)
            }
            // touched to end it: sent as it is, unless it was touched by mistake
            if (state == EndOfSpeech.State.NOTHING_SAID || !end.spoke && !(enough && n > rate / 2)) null else Wav.of(all, n)
        } finally { mic.release() }
    }

    @SuppressLint("MissingPermission")
    private suspend fun open(rate: Int, size: Int): AudioRecord? {
        repeat(TRIES) {
            val mic = AudioRecord(MediaRecorder.AudioSource.VOICE_RECOGNITION, rate, AudioFormat.CHANNEL_IN_MONO, AudioFormat.ENCODING_PCM_16BIT, size * 2)
            if (mic.state == AudioRecord.STATE_INITIALIZED) return mic
            mic.release()
            kotlinx.coroutines.delay(WAIT_MS) // the wake word is letting it go
        }
        return null
    }

    private companion object {
        const val CHUNK = 800 // 50 ms
        const val BUFFERED = 8
        const val TRIES = 5
        const val WAIT_MS = 200L
    }
}
