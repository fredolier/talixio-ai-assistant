package com.talixio.talia.core

import java.io.ByteArrayOutputStream
import java.io.File
import java.io.IOException
import java.nio.file.Files
import kotlin.test.AfterTest
import kotlin.test.Test
import kotlin.test.assertContentEquals
import kotlin.test.assertEquals
import kotlin.test.assertFailsWith
import kotlin.test.assertFalse
import kotlin.test.assertTrue

class MeetingTest {
    private val a = FakeAssistant()
    private val api = AssistantApi(a.address, "talixio=s", "Talia/1 Android")
    private val folder: File = Files.createTempDirectory("meeting").toFile()
    @AfterTest fun close() { a.close(); folder.deleteRecursively() }

    /** What the assistant keeps of the recording, as Recordings does. */
    private val there = ByteArrayOutputStream()
    private var next = 0
    private fun assistant() {
        a.on("/api/recordings", """{"recording":{"id":"$ID"}}""")
        a.on("/api/recordings/$ID/chunk") { q ->
            val n = q.query.removePrefix("seq=").toInt()
            if (n == next) { there.write(q.body); next++ }
            if (n > next) 409 to """{"error":"a piece is missing","next":$next}""" else 200 to """{"next":$next}"""
        }
        a.on("/api/recordings/$ID/live") { 200 to """{"text":"[00:05] Speaker 1: On garde Lyon.\n[00:12] Paul: D'accord."}""" }
        a.on("/api/recordings/$ID/finish", """{"file":{"id":42},"meeting":true}""")
        a.on("/api/talia/meeting/42", """{"state":"none","text":""}""")
        a.on("/api/chat", """{"messages":[]}""")
    }
    private fun Meeting.speak(seconds: Int) = sound.write().use { w -> repeat(Sound.frames(seconds.toLong())) { w.add(ByteArray(150 + it % 100) { b -> b.toByte() }) } }
    private fun Meeting.send(): Meeting.Step { repeat(500) { val s = step(api); if (s != Meeting.Step.SENT) return s }; throw AssertionError("never ends") }
    private fun asked(path: String) = a.asked.filter { it.path == path }

    @Test fun `a frame says its own size`() {
        val s = Sound(File(folder.apply { mkdirs() }, "s.aac"))
        s.write().use { it.add(ByteArray(3)); it.add(ByteArray(1500)) }
        assertEquals(10L + 1507, s.bytes)
        assertEquals(1, s.part(0, 1).frames); assertEquals(10, s.part(0, 1).bytes.size)
        assertEquals(2, s.part(0, 9).frames)
        File(folder, "s.aac").appendBytes(Sound.header(500) + ByteArray(20))
        assertEquals(2, s.part(0, 9).frames, "a frame still being written waits")
        assertEquals(0, s.part(s.bytes, 9).frames)
    }

    @Test fun `it leaves as it goes, is transcribed every half minute, and its summary is asked`() {
        assistant()
        val m = Meeting(folder, "réunion.aac", api.address)
        assertEquals(Meeting.Step.UP_TO_DATE, m.step(api), "nothing said yet, nothing sent")
        m.speak(65)
        assertEquals(Meeting.Step.UP_TO_DATE, m.send())
        assertEquals(2, asked("/api/recordings/$ID/live").size)
        assertEquals(listOf("Speaker 1: On garde Lyon.", "Paul: D'accord."), m.lines.take(2))
        assertEquals(0, asked("/api/recordings/$ID/finish").size)
        m.end()
        assertEquals(Meeting.Step.DONE, m.send())
        assertContentEquals(File(folder, "sound.aac").readBytes(), there.toByteArray())
        assertTrue(asked("/api/recordings/$ID/finish").single().text.contains("\"live\":3"))
        val chat = asked("/api/chat").single().text
        assertTrue(chat.contains("\"files\":[42]") && chat.contains("\"meeting\":true"))
        assertEquals(42, m.file)
        a.on("/api/talia/meeting/42", """{"state":"working","text":""}""")
        assertEquals(Meeting.Step.DONE, m.step(api))
        assertEquals(1, asked("/api/chat").size, "the summary is asked once")
        m.discard(api); assertFalse(folder.exists())
        assertEquals(0, asked("/api/recordings/$ID/discard").size, "a finished one is a file: it stays")
    }

    @Test fun `without a network nothing is lost, even when the app is closed`() {
        assistant()
        Meeting(folder, "a.aac", api.address).apply { speak(12); send(); speak(20); end() }
        a.on("/api/recordings/$ID/chunk") { throw IOException("cut") }
        assertFailsWith<IOException> { Meeting(folder).send() }
        assistant()
        val again = Meeting(folder)
        assertTrue(again.over)
        assertEquals(Meeting.Step.DONE, again.send())
        assertContentEquals(File(folder, "sound.aac").readBytes(), there.toByteArray())
        assertEquals(1, asked("/api/recordings").size)
    }

    @Test fun `an answer that was lost on the way does not send a piece twice`() {
        assistant()
        val m = Meeting(folder, "a.aac", api.address); m.speak(6); m.step(api)
        // the assistant took the first two pieces, this device knows of none
        val whole = File(folder, "sound.aac")
        m.speak(6); there.write(m.sound.part(0, 2 * Sound.frames(5)).bytes); next = 2
        m.end()
        assertEquals(Meeting.Step.DONE, m.send())
        assertContentEquals(whole.readBytes(), there.toByteArray())
    }

    @Test fun `a recording the assistant no longer has starts again from this device`() {
        assistant()
        val m = Meeting(folder, "a.aac", api.address); m.speak(12); m.send()
        there.reset(); next = 0
        var gone = true
        a.on("/api/recordings/$ID/chunk") { q -> if (gone) { gone = false; 404 to """{"error":"gone"}""" } else { there.write(q.body); next++; 200 to """{"next":$next}""" } }
        m.speak(10); m.end()
        assertEquals(Meeting.Step.DONE, m.send())
        assertContentEquals(File(folder, "sound.aac").readBytes(), there.toByteArray())
        assertEquals(2, asked("/api/recordings").size)
    }

    @Test fun `one that is never there stops asking`() {
        assistant()
        a.on("/api/recordings/$ID/chunk", """{"error":"gone"}""", 404)
        val m = Meeting(folder, "a.aac", api.address); m.speak(12)
        assertEquals(404, assertFailsWith<Refused> { m.send() }.code)
    }

    @Test fun `transcription off or busy, the whole recording is transcribed at the end`() {
        for ((code, tries) in listOf(400 to 1, 503 to 3)) {
            folder.deleteRecursively(); a.asked.clear(); next = 0; there.reset(); assistant()
            a.on("/api/recordings/$ID/live", """{"error":"off"}""", code)
            val m = Meeting(folder, "a.aac", api.address); m.speak(35); m.end()
            repeat(tries - 1) { assertFailsWith<Refused> { m.send() } }
            assertEquals(Meeting.Step.DONE, m.send())
            assertEquals(tries, asked("/api/recordings/$ID/live").size)
            assertTrue(asked("/api/recordings/$ID/finish").single().text.contains("\"live\":0"))
        }
    }

    @Test fun `signed out, it waits`() {
        assistant()
        a.on("/api/recordings/$ID/live", """{"error":"Please sign in."}""", 401)
        val m = Meeting(folder, "a.aac", api.address); m.speak(35); m.end()
        repeat(5) { assertTrue(assertFailsWith<Refused> { m.send() }.signedOut) }
    }

    @Test fun `nothing recorded, nothing asked, and given up, nothing left`() {
        assistant()
        val m = Meeting(folder, "a.aac", api.address); m.end()
        assertEquals(Meeting.Step.EMPTY, m.step(api))
        assertEquals(0, a.asked.size)
        a.on("/api/recordings/$ID/discard", """{"ok":true}""")
        val n = Meeting(folder, "b.aac", api.address); n.speak(6)
        folder.resolve("meeting.json").delete()
        val o = Meeting(folder, "b.aac", api.address); o.send(); o.discard(api)
        assertEquals(1, asked("/api/recordings/$ID/discard").size)
        assertFalse(folder.exists())
    }

    @Test fun `the summary is read as it stands`() {
        for ((said, state) in listOf("working" to Summary.State.WORKING, "done" to Summary.State.DONE, "failed" to Summary.State.FAILED, "none" to Summary.State.NONE)) {
            a.on("/api/talia/meeting/7", """{"state":"$said","text":"x"}""")
            assertEquals(Summary(state, "x"), api.meeting(7))
        }
    }

    private companion object { const val ID = "0123456789abcdef" }

    @Test fun `it leaves for its own assistant only`() {
        assistant()
        FakeAssistant().use { other ->
            val b = AssistantApi(other.address, "talixio=b", "Talia/1")
            Meeting(folder, "a.aac", api.address).apply { speak(12); assertEquals(Meeting.Step.SENT, step(api)); end() }
            val left = Meeting(folder, "b.aac", other.address)
            assertEquals(api.address, left.to)
            assertEquals(Meeting.Step.ELSEWHERE, left.step(b))
            left.discard(b)
            assertEquals(0, other.asked.size)
        }
    }
}
