package com.talixio.talia

import android.annotation.SuppressLint
import android.media.AudioDeviceInfo
import android.media.AudioFormat
import android.media.AudioRecord
import android.media.MediaRecorder
import com.talixio.talia.core.Dictation
import com.talixio.talia.core.EndOfSpeech
import kotlin.coroutines.coroutineContext
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.isActive
import kotlinx.coroutines.withContext

/** The microphone, for one turn at a time. The sound stays in memory. */
class Ear {
    /** Gives what is heard to [into], until it is over; nothing when the microphone cannot be had. */
    @SuppressLint("MissingPermission") // asked for by the screen, before
    suspend fun listen(into: Dictation, from: AudioDeviceInfo? = null, onLevel: (Float) -> Unit) = withContext(Dispatchers.IO) {
        val rate = EndOfSpeech.SAMPLE_RATE
        val least = AudioRecord.getMinBufferSize(rate, AudioFormat.CHANNEL_IN_MONO, AudioFormat.ENCODING_PCM_16BIT)
        val mic = open(rate, maxOf(least, Dictation.PIECE * BUFFERED)) ?: return@withContext
        try {
            if (from != null) mic.preferredDevice = from
            mic.startRecording()
            val piece = ShortArray(Dictation.PIECE)
            while (coroutineContext.isActive) {
                val got = mic.read(piece, 0, piece.size)
                if (got <= 0) break
                val more = into.add(piece, got)
                onLevel(into.level)
                if (!more) break
            }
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
        const val BUFFERED = 8
        const val TRIES = 5
        const val WAIT_MS = 200L
    }
}
