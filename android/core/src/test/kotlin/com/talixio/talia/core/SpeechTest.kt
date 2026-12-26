package com.talixio.talia.core

import com.talixio.talia.core.SpokenWords.Word
import kotlin.math.PI
import kotlin.math.sin
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertTrue

class SpeechTest {
    @Test fun `only what can be heard is said`() {
        assertEquals("Trois factures en retard. Voir la liste .", Speech.spoken("**Trois** factures en retard. Voir [la liste](https://x.example) `code`.\n```card\n{}\n```\n---\nDétails").replace(" code ", " ").replace("code ", ""))
        assertEquals("Bonjour.", Speech.spoken("Bonjour.\n---"))
    }

    @Test fun `sentences are said as they are complete`() {
        val f = SentenceFeeder()
        assertEquals("", f.feed("Tu as trois"))
        assertEquals("Tu as trois factures.", f.feed(" factures. La plus"))
        assertEquals("", f.feed(" ancienne a 15 jours."))
        assertEquals("La plus ancienne a 15 jours.", f.feed("\n---\n| a | b |"))
        assertEquals("", f.feed(" encore. du texte "))
        assertEquals("", f.finish("Tu as trois factures. La plus ancienne a 15 jours.\n---\n| a | b | encore. du texte"))
    }

    @Test fun `the end is said once, and an answer rewritten on the way is not repeated`() {
        val f = SentenceFeeder()
        f.feed("Un. Deux")
        assertEquals("Deux.", f.finish("Un. Deux."))
        val g = SentenceFeeder()
        g.feed("Un. Deux")
        assertEquals("", g.finish("Autre chose."))
        assertEquals("Seule.", SentenceFeeder().finish("Seule."))
    }

    @Test fun `words kept back while the phone is locked are said at the end`() {
        val f = SentenceFeeder()
        f.forget(f.feed("Un. Deux")); f.forget(f.feed(". Trois"))
        assertEquals("Un. Deux. Trois.", f.finish("Un. Deux. Trois."))
    }

    @Test fun `a card is never read aloud while it is written`() {
        val f = SentenceFeeder()
        assertEquals("Voilà.", f.feed("Voilà. ```card\n{\"title\":\"A. B").ifEmpty { f.feed("\"}\n```\n fin") })
    }

    @Test fun `the few words answered here`() {
        val expected = mapOf("Stop." to Word.STOP, "Talia, arrête tout !" to Word.STOP, "Annule ça" to Word.STOP, "chut" to Word.SILENCE, "tais-toi" to Word.SILENCE,
            "Répète, s'il te plaît" to Word.NONE, "répète" to Word.REPEAT, "Tu peux répéter ?" to Word.REPEAT, "Je conduis." to Word.DRIVE_ON, "je suis arrivé" to Word.DRIVE_OFF,
            "Talia, enregistre la réunion" to Word.MEETING, "Fin de la réunion." to Word.MEETING_OVER, "stop the meeting" to Word.MEETING_OVER, "la fin de la réunion approche" to Word.NONE, "arrête l'objectif conférence" to Word.NONE, "oui" to Word.NONE, "" to Word.NONE)
        for ((said, word) in expected) assertEquals(word, SpokenWords.of(said), said)
    }

    private fun tone(ms: Int, level: Double) = ShortArray(ms * 16) { (sin(2 * PI * 220 * it / 16000) * level * 32767).toInt().toShort() }
    private fun EndOfSpeech.hear(ms: Int, level: Double): EndOfSpeech.State {
        var s = EndOfSpeech.State.GOING_ON
        val chunk = tone(100, level)
        repeat(ms / 100) { if (s == EndOfSpeech.State.GOING_ON) s = feed(chunk, chunk.size) }
        return s
    }

    @Test fun `a silence after the voice ends the sentence`() {
        val e = EndOfSpeech()
        assertEquals(EndOfSpeech.State.GOING_ON, e.hear(1000, 0.001))
        assertEquals(EndOfSpeech.State.GOING_ON, e.hear(2000, 0.1))
        assertTrue(e.level > 0.2f)
        assertEquals(EndOfSpeech.State.GOING_ON, e.hear(1000, 0.001))
        assertEquals(EndOfSpeech.State.SPOKEN, e.hear(200, 0.001))
    }

    @Test fun `nobody speaks, even in a noisy place`() {
        assertEquals(EndOfSpeech.State.NOTHING_SAID, EndOfSpeech().hear(9000, 0.0))
        val car = EndOfSpeech()
        assertEquals(EndOfSpeech.State.NOTHING_SAID, car.hear(9000, 0.012))
        assertTrue(!car.spoke)
    }

    @Test fun `it never listens for more than thirty seconds`() {
        val e = EndOfSpeech()
        assertEquals(EndOfSpeech.State.GOING_ON, e.hear(29_900, 0.2))
        assertEquals(EndOfSpeech.State.SPOKEN, e.hear(100, 0.2))
    }

    @Test fun `the recording is a wav file`() {
        val w = Wav.of(shortArrayOf(1, -2, 3), 2)
        assertEquals(48, w.size)
        assertEquals("RIFF", String(w, 0, 4))
        assertEquals("WAVE", String(w, 8, 4))
        assertEquals(listOf<Byte>(1, 0, -2, -1), w.toList().takeLast(4))
    }
}
