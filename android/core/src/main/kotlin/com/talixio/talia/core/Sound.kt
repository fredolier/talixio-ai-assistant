package com.talixio.talia.core

import java.io.File
import java.io.FileOutputStream
import java.io.RandomAccessFile

/**
 * A long recording on the device: AAC frames of 64 ms, each with its own header (ADTS). So the file can be cut between any
 * two frames, and each part is itself a sound that can be read; a recording that stopped short is whole up to its last frame.
 */
class Sound(private val file: File) {
    val bytes get() = file.length()

    fun write(): Writer = Writer(FileOutputStream(file, true))

    class Writer(private val out: FileOutputStream) : AutoCloseable {
        /** One frame, as the encoder gives it. */
        fun add(frame: ByteArray) { out.write(header(frame.size) + frame) }
        override fun close() = out.close()
    }

    /** At most [frames] whole frames from [at]; what is still being written waits. */
    fun part(at: Long, frames: Int): Part {
        if (at >= bytes) return Part(ByteArray(0), 0)
        RandomAccessFile(file, "r").use { f ->
            val head = ByteArray(HEADER)
            var end = at
            var n = 0
            while (n < frames && end + HEADER <= f.length()) {
                f.seek(end); f.readFully(head)
                val size = sizeOf(head)
                if (size < HEADER || end + size > f.length()) break
                end += size; n++
            }
            f.seek(at)
            return Part(ByteArray((end - at).toInt()).also(f::readFully), n)
        }
    }
    class Part(val bytes: ByteArray, val frames: Int)

    fun delete() { file.delete() }

    companion object {
        const val RATE = EndOfSpeech.SAMPLE_RATE
        const val SAMPLES = 1024 // in a frame
        const val TYPE = "audio/aac"
        const val EXTENSION = "aac"
        private const val HEADER = 7
        private const val LOW_COMPLEXITY = 1
        private const val RATE_16000 = 8
        private const val MONO = 1

        /** How many frames [seconds] hold, counted from the start so that nothing drifts. */
        fun frames(seconds: Long) = (seconds * RATE / SAMPLES).toInt()

        /** The seven bytes in front of a frame of [size]. */
        fun header(size: Int): ByteArray {
            val all = size + HEADER
            return byteArrayOf(0xFF.toByte(), 0xF1.toByte(), (LOW_COMPLEXITY shl 6 or (RATE_16000 shl 2)).toByte(), (MONO shl 6 or (all shr 11)).toByte(),
                (all shr 3 and 0xFF).toByte(), (all and 7 shl 5 or 0x1F).toByte(), 0xFC.toByte())
        }
        private fun sizeOf(h: ByteArray): Int {
            if (h[0] != 0xFF.toByte() || h[1] != 0xF1.toByte()) return 0
            return (h[3].toInt() and 3 shl 11) or (h[4].toInt() and 0xFF shl 3) or (h[5].toInt() and 0xFF shr 5)
        }
    }
}
