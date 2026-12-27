package com.talixio.talia

import java.nio.ByteBuffer
import java.nio.ByteOrder
import javax.sound.sampled.AudioFormat
import javax.sound.sampled.AudioSystem
import javax.sound.sampled.LineEvent
import javax.sound.sampled.LineUnavailableException

/** Talia's small sounds, on the PC's loudspeaker. */
object Sounds {
    fun play(tone: Tone) {
        val all = tone.samples()
        val bytes = ByteBuffer.allocate(all.size * 2).order(ByteOrder.LITTLE_ENDIAN).also { b -> all.forEach(b::putShort) }.array()
        try {
            val clip = AudioSystem.getClip()
            clip.addLineListener { if (it.type == LineEvent.Type.STOP) clip.close() }
            clip.open(AudioFormat(Tone.RATE.toFloat(), 16, 1, true, false), bytes, 0, bytes.size)
            clip.start()
        } catch (e: LineUnavailableException) { /* no loudspeaker: the screen says it */ } catch (e: IllegalArgumentException) { /* none at all */ }
    }
}
