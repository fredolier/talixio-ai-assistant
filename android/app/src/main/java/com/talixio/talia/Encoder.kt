package com.talixio.talia

import android.media.MediaCodec
import android.media.MediaCodecInfo
import android.media.MediaFormat
import com.talixio.talia.core.Sound
import java.nio.ByteOrder

/** The phone's own AAC encoder: samples in, frames out, about 14 MB an hour. */
class Encoder : AutoCloseable {
    private val codec = MediaCodec.createEncoderByType(MediaFormat.MIMETYPE_AUDIO_AAC)
    private val info = MediaCodec.BufferInfo()
    private var samples = 0L

    init {
        codec.configure(MediaFormat.createAudioFormat(MediaFormat.MIMETYPE_AUDIO_AAC, Sound.RATE, 1).apply {
            setInteger(MediaFormat.KEY_AAC_PROFILE, MediaCodecInfo.CodecProfileLevel.AACObjectLC)
            setInteger(MediaFormat.KEY_BIT_RATE, BITS)
        }, null, null, MediaCodec.CONFIGURE_FLAG_ENCODE)
        codec.start()
    }

    fun add(chunk: ShortArray, n: Int, frame: (ByteArray) -> Unit) {
        var at = 0
        while (at < n) { at += put(chunk, at, n, 0, frame); take(frame, wait = 0) }
    }

    /** What the encoder still holds. */
    fun end(frame: (ByteArray) -> Unit) { put(ShortArray(0), 0, 0, MediaCodec.BUFFER_FLAG_END_OF_STREAM, frame); take(frame, wait = WAIT_US) }

    /** From [at], as many samples as this phone's encoder takes at once: how many. */
    private fun put(chunk: ShortArray, at: Int, end: Int, flags: Int, frame: (ByteArray) -> Unit): Int {
        while (true) {
            val i = codec.dequeueInputBuffer(WAIT_US)
            if (i < 0) { take(frame, wait = 0); continue }
            val room = codec.getInputBuffer(i)!!.order(ByteOrder.nativeOrder()).asShortBuffer()
            val n = minOf(end - at, room.remaining())
            room.put(chunk, at, n)
            codec.queueInputBuffer(i, 0, n * 2, samples * 1_000_000 / Sound.RATE, flags)
            samples += n
            return n
        }
    }

    private fun take(frame: (ByteArray) -> Unit, wait: Long) {
        while (true) {
            val i = codec.dequeueOutputBuffer(info, wait)
            if (i == MediaCodec.INFO_TRY_AGAIN_LATER) return
            if (i < 0) continue // its format, already known
            // the first one describes the sound: each frame's header already does
            if (info.size > 0 && info.flags and MediaCodec.BUFFER_FLAG_CODEC_CONFIG == 0)
                frame(ByteArray(info.size).also { codec.getOutputBuffer(i)!!.apply { position(info.offset) }.get(it) })
            codec.releaseOutputBuffer(i, false)
            if (info.flags and MediaCodec.BUFFER_FLAG_END_OF_STREAM != 0) return
        }
    }

    override fun close() { try { codec.stop() } finally { codec.release() } }

    private companion object {
        const val BITS = 32_000
        const val WAIT_US = 10_000L
    }
}
