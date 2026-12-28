package com.talixio.talia

import com.sun.jna.Function
import com.sun.jna.Memory
import com.sun.jna.Pointer
import com.sun.jna.ptr.IntByReference
import com.sun.jna.ptr.PointerByReference
import com.talixio.talia.core.EndOfSpeech

/**
 * Windows' microphone by its oldest door (winmm, waveIn), which converts to 16 kHz by itself. Java's own way opens it
 * once per program: tried on a real Windows, a second line is refused while the wake word still has the first; nor does it always find it again
 * after a locked session (JDK-8301846).
 */
internal class WaveIn(private val size: Int) : Microphone.Line {
    private val device: Pointer
    private val event: Pointer = Function.getFunction("kernel32", "CreateEventW").invokePointer(arrayOf(Pointer.NULL, 0, 0, Pointer.NULL))
    private val sound = Memory(size.toLong() * PIECES)
    private val heads = Memory(HEAD * PIECES).apply { clear() }
    private var next = 0

    init {
        // the one chosen in Windows; when that one does not open, any other that does
        val all = winmm("waveInGetNumDevs")
        val at = PointerByReference()
        var first = 0
        val found = (listOf(CHOSEN) + (0 until all)).any { n -> val code = open(at, n); if (n == CHOSEN) first = code; code == 0 }
        if (!found) { free(); throw Microphone.Missing(why(first, all), "waveInOpen $first, $all devices") }
        device = at.value
        for (n in 0 until PIECES) {
            head(n).apply { setPointer(DATA, sound.share(n.toLong() * size)); setInt(LENGTH, size) }
            winmm("waveInPrepareHeader", device, head(n), HEAD.toInt())
            winmm("waveInAddBuffer", device, head(n), HEAD.toInt())
        }
        val code = winmm("waveInStart", device)
        if (code != 0) { close(); throw Microphone.Missing(why(code, all), "waveInStart $code") }
    }

    private fun open(at: PointerByReference, n: Int) = winmm("waveInOpen", at, n, FORMAT, event, Pointer.NULL, BY_EVENT)
    private fun head(n: Int) = heads.share(n * HEAD, HEAD)

    override fun read(into: ByteArray): Boolean {
        val h = head(next)
        while (h.getInt(FLAGS) and DONE == 0) if (Function.getFunction("kernel32", "WaitForSingleObject").invokeInt(arrayOf(event, LOST_MS)) != 0) return false
        if (h.getInt(RECORDED) < size) return false // unplugged: given back before it was full
        sound.read(next.toLong() * size, into, 0, size)
        h.setInt(FLAGS, h.getInt(FLAGS) and DONE.inv())
        if (winmm("waveInAddBuffer", device, h, HEAD.toInt()) != 0) return false
        next = (next + 1) % PIECES
        return true
    }

    override fun close() {
        winmm("waveInReset", device)
        for (n in 0 until PIECES) winmm("waveInUnprepareHeader", device, head(n), HEAD.toInt())
        winmm("waveInClose", device)
        free()
    }
    private fun free() { Function.getFunction("kernel32", "CloseHandle").invokeInt(arrayOf(event)) }

    companion object {
        private const val PIECES = 20
        private const val LOST_MS = 5_000
        private const val CHOSEN = -1 // WAVE_MAPPER
        private const val BY_EVENT = 0x50000 // CALLBACK_EVENT
        // WAVEHDR, 64 bits
        private const val HEAD = 48L
        private const val DATA = 0L
        private const val LENGTH = 8L
        private const val RECORDED = 12L
        private const val FLAGS = 24L
        private const val DONE = 1 // WHDR_DONE
        // MMSYSERR_BADDEVICEID, MMSYSERR_ALLOCATED, MMSYSERR_NODRIVER
        private const val NO_DEVICE = 2
        private const val TAKEN = 4
        private const val NO_DRIVER = 6

        /** WAVEFORMATEX: PCM, one channel, 16 bits. */
        private val FORMAT = Memory(18).apply {
            val rate = EndOfSpeech.SAMPLE_RATE
            setShort(0, 1); setShort(2, 1); setInt(4, rate); setInt(8, rate * 2); setShort(12, 2); setShort(14, 16); setShort(16, 0)
        }

        private fun winmm(name: String, vararg with: Any?) = Function.getFunction("winmm", name).invokeInt(arrayOf(*with))

        internal fun why(code: Int, devices: Int) = when {
            Consent.refused() -> Microphone.Why.REFUSED
            devices == 0 || code == NO_DEVICE || code == NO_DRIVER -> Microphone.Why.NONE
            code == TAKEN -> Microphone.Why.TAKEN
            else -> Microphone.Why.UNKNOWN
        }
    }
}
