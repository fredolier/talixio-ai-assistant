package com.talixio.talia.core

import kotlin.math.PI
import kotlin.math.sin
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertFalse
import kotlin.test.assertNotNull
import kotlin.test.assertNull
import kotlin.test.assertTrue

class DictationTest {
    private val voice = ShortArray(Dictation.PIECE) { (sin(2 * PI * 220 * it / 16000) * 6000).toInt().toShort() }
    private val low = ShortArray(Dictation.PIECE) { (sin(2 * PI * 220 * it / 16000) * 330).toInt().toShort() }
    private val silence = ShortArray(Dictation.PIECE)
    private fun Dictation.hear(ms: Int, what: ShortArray): Boolean { repeat(ms / 50) { if (!add(what, what.size)) return false }; return true }
    private fun Dictation.Work.ms() = (sound.size - 44) / 32

    @Test fun `words come while the person speaks, and a pause does not end it`() {
        val d = Dictation(alone = false)
        d.hear(3000, silence); assertNull(d.work(), "nothing was said yet")
        d.hear(1600, voice)
        val first = assertNotNull(d.work())
        assertTrue(first.live && first.ms() in 1600..2100, "the silence before is not sent: ${first.ms()}")
        assertNull(d.work(), "one at a time")
        d.wrote(first, "Rappelle"); assertEquals("Rappelle", d.text)
        assertTrue(d.hear(1000, voice)); assertNull(d.work(), "too soon")
        assertTrue(d.hear(4000, silence), "looking for the next words")
        val second = assertNotNull(d.work(), "a pause: at once")
        d.wrote(second, "Rappelle Morel"); assertNull(d.work(), "nothing new since")
        assertTrue(d.hear(1000, voice)); d.finish(touched = true)
        assertFalse(d.done)
        val last = assertNotNull(d.work()); assertFalse(last.live)
        d.wrote(last, "Rappelle Morel demain."); assertTrue(d.done); assertEquals("Rappelle Morel demain.", d.text)
    }

    @Test fun `what was sent in the last pause is not sent again at the end`() {
        val d = Dictation(alone = true)
        d.hear(1000, voice); d.hear(400, silence)
        val w = assertNotNull(d.work())
        assertFalse(d.hear(3000, silence), "it ends by itself")
        assertNull(d.work()); assertFalse(d.done)
        d.wrote(w, "Bonjour"); assertTrue(d.done)
    }

    @Test fun `a long speech is whole, each part sent once it is closed`() {
        val d = Dictation(alone = false)
        val all = StringBuilder(); var sent = 0; var closed = 0
        fun send() { while (true) { val w = d.work() ?: break; if (!w.live) { closed++; sent += w.ms() }; d.wrote(w, "p") } }
        repeat(12) { assertTrue(d.hear(9000, voice)); send(); assertTrue(d.hear(700, silence)); send() }
        assertTrue(d.hear(60_000, voice)); send()
        d.finish(); send()
        assertTrue(d.done); all.append(d.text)
        assertTrue(all.split(" ").size in 14..18, "$all")
        assertEquals(12 * 9700 + 60_000, (d.wav().size - 44) / 32)
    }

    @Test fun `an assistant that writes only what is over gets parts, not each second`() {
        val d = Dictation(alone = false)
        d.hear(2000, voice); d.wrote(d.work()!!, null)
        d.hear(6000, voice); d.hear(1000, silence); assertNull(d.work())
        d.hear(15_000, voice); d.hear(1000, silence)
        val w = assertNotNull(d.work()); assertFalse(w.live); assertTrue(w.ms() in 24_000..25_000, "from the first word: ${w.ms()}")
        d.wrote(w, null); assertNotNull(d.work(), "it failed: asked again")
    }

    @Test fun `an answer that comes late never takes words back`() {
        val d = Dictation(alone = false)
        d.hear(1600, voice); val old = d.work()!!
        d.hear(400, voice); d.hear(400, silence); val new = d.work()!!
        d.wrote(new, "Un deux"); d.wrote(old, "Un"); assertEquals("Un deux", d.text)
    }

    @Test fun `last words said low are written too`() {
        val d = Dictation(alone = false)
        d.hear(1600, voice); d.hear(450, silence); d.wrote(d.work()!!, "Un")
        d.hear(500, low); d.finish(touched = true)
        assertNotNull(d.work())
    }

    @Test fun `nothing said, or a touch by mistake`() {
        val d = Dictation(alone = false)
        assertFalse(d.hear(20_000, silence)); assertFalse(d.said); assertTrue(d.done)
        val e = Dictation(alone = false); e.hear(200, silence); e.finish(touched = true); assertFalse(e.said)
        val low = Dictation(alone = false); low.hear(1000, silence); low.finish(touched = true); assertTrue(low.said); assertNotNull(low.work())
    }
}
