package com.talixio.talia

import android.annotation.SuppressLint
import android.media.AudioDeviceInfo
import android.media.AudioFormat
import android.media.AudioRecord
import android.media.MediaRecorder
import com.talixio.talia.core.EndOfSpeech
import com.talixio.talia.core.Sentence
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
        val mic = open(rate, maxOf(least, Sentence.PIECE * BUFFERED)) ?: return@withContext null
        try {
            if (from != null) mic.preferredDevice = from
            mic.startRecording()
            val heard = Sentence()
            val piece = ShortArray(Sentence.PIECE)
            while (coroutineContext.isActive && !enough) {
                val got = mic.read(piece, 0, piece.size)
                if (got <= 0) break
                val more = heard.add(piece, got)
                onLevel(heard.level)
                if (!more) break
            }
            heard.wav(ended = enough)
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
