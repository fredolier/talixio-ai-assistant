package com.talixio.talia

import com.talixio.talia.core.AssistantAddress
import com.talixio.talia.core.FakeAssistant
import java.io.File
import java.net.HttpURLConnection
import java.net.Socket
import java.net.URI
import java.nio.file.Files
import java.util.concurrent.LinkedBlockingQueue
import java.util.concurrent.TimeUnit
import kotlin.concurrent.thread
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertFailsWith
import kotlin.test.assertFalse
import kotlin.test.assertNotEquals
import kotlin.test.assertNull
import kotlin.test.assertTrue
import org.json.JSONObject

/** What is the PC's own, without its screens. */
class PcTest {
    private fun folder(): File = Files.createTempDirectory("talia").toFile().also { it.deleteOnExit() }
    private val home = "https://assistant.example.com"

    @Test fun `the address the installer left is known, and the choices are kept`() {
        val f = folder()
        File(f, "address.txt").writeText("$home\n")
        val a = PcAccount(f)
        assertEquals(home, a.address); assertFalse(a.paired); assertTrue(a.wake)
        a.pair(home, "sid=one"); a.wake = false
        val again = PcAccount(f)
        assertTrue(again.paired); assertFalse(again.wake)
        again.forget()
        assertFalse(PcAccount(f).paired); assertEquals(home, PcAccount(f).address)
    }

    @Test fun `talia-pc's own connection is taken over once, its session file gone`() {
        val f = folder()
        File(f, "config.json").writeText("""{"server":"$home"}""")
        File(f, "cookies.txt").writeText("# Netscape HTTP Cookie File\n\n#HttpOnly_assistant.example.com\tFALSE\t/\tTRUE\t4102444800\tsid\tabc\nassistant.example.com\tFALSE\t/\tTRUE\t1000\told\tgone\n")
        val a = PcAccount(f)
        assertTrue(a.paired); assertEquals(home, a.address)
        assertFalse(File(f, "cookies.txt").exists())
        assertTrue(File(f, "talia.json").readText().contains("sid=abc")); assertFalse(File(f, "talia.json").readText().contains("gone"))
        assertTrue(PcAccount(f).paired)
    }

    @Test fun `a session goes to the assistant that gave it only`() {
        val f = folder()
        fun line(host: String, path: String, value: String) = "$host\tFALSE\t$path\tTRUE\t4102444800\tsid\t$value\n"
        File(f, "config.json").writeText("""{"server":"https://new.example/fred"}""")
        File(f, "cookies.txt").writeText(line("new.example", "/fred", "NEW") + line("old.example", "/", "OLD") + line("evil-new.example", "/", "NEAR") + line("new.example", "/fr", "BESIDE") + line("example", "/", "ABOVE"))
        assertTrue(PcAccount(f).paired)
        assertEquals("sid=NEW", JSONObject(File(f, "talia.json").readText()).getString("cookie"))
    }

    @Test fun `what Windows does not say of its lock counts as locked`() {
        assertFalse(Lock.closed(0 to 1))
        for (said in listOf(null, 0 to 0, 0 to -1, 4 to 1)) assertTrue(Lock.closed(said), "$said") // no answer, locked, unknown, left for another session
    }

    @Test fun `a PC that refuses its microphone twice gives it to the sentence once the wake word has let it go`() {
        var open = 0
        fun once(size: Int): Microphone.Line {
            if (open > 0) throw Microphone.Missing(Microphone.Why.TAKEN, "twice")
            open++
            return object : Microphone.Line { override fun read(into: ByteArray) = into.size == size; override fun close() { open-- } }
        }
        val wake = Microphone(1280, ::once)
        val letsGo = thread { Thread.sleep(200); wake.close() }
        Microphone(1600, ::once).use { assertTrue(it.read()) }
        letsGo.join()
        assertFailsWith<Microphone.Missing> { Microphone(1600) { throw Microphone.Missing(Microphone.Why.NONE, "") } }
        Microphone(1600, ::once).close() // one that did not open keeps nothing
        assertEquals(0, open)
    }

    @Test fun `why there is no microphone`() {
        assertTrue(Consent.refused(listOf("Allow", null, "Deny", null))); assertFalse(Consent.refused(listOf("Allow", null, "Allow", "Prompt")))
        assertEquals(Microphone.Why.NONE, WaveIn.why(2, 1)); assertEquals(Microphone.Why.NONE, WaveIn.why(1, 0))
        assertEquals(Microphone.Why.TAKEN, WaveIn.why(4, 1)); assertEquals(Microphone.Why.UNKNOWN, WaveIn.why(1, 1))
    }

    @Test fun `a file that cannot be read is an unconnected PC, not a crash`() {
        val f = folder()
        File(f, "talia.json").writeText("{ half")
        assertFalse(PcAccount(f).paired)
    }

    private fun code(url: String, method: String = "GET") = (URI(url).toURL().openConnection() as HttpURLConnection).run { requestMethod = method; responseCode }

    @Test fun `the connection takes the code from the page that knows the state, and from no other`() {
        val got = LinkedBlockingQueue<String>()
        Connection(home, "done", got::put).use { c ->
            val m = Regex("^$home/#talia/pc/([1-9]\\d{3,4})/([A-Za-z0-9_-]{20,64})$").matchEntire(c.link)!! // the page's own pattern, taliaPcAsk
            val (port, state) = m.destructured
            val at = "http://127.0.0.1:$port"
            repeat(2) { Socket("127.0.0.1", port.toInt()).getOutputStream().write("GET /conn".toByteArray()) } // left half way: the others still pass
            assertEquals(404, code("$at/connect?state=wrong&code=stolen"))
            assertEquals(404, code("$at/connect?code=stolen"))
            assertEquals(404, code("$at/other?state=$state&code=stolen"))
            assertEquals(404, code("$at/connect?state=$state"))
            assertEquals(404, code("$at/connect?state=$state&code=stolen", "POST"))
            assertNull(got.poll())
            assertEquals(200, code("$at/connect?state=$state&code=a-one-use_code"))
            assertEquals("a-one-use_code", got.poll(5, TimeUnit.SECONDS))
            assertEquals(404, code("$at/connect?state=$state&code=another"))
            assertNull(got.poll())
            Connection(home, "done", got::put).use { other -> assertNotEquals(c.link, other.link) }
        }
    }

    @Test fun `a second Talia asks the first to show itself, then to quit`() {
        val f = folder()
        val first = Single(f)
        assertTrue(first.first())
        val asked = LinkedBlockingQueue<String>()
        first.watch(asked::put)
        Single(f).ask(Single.SHOW)
        assertEquals(Single.SHOW, asked.poll(10, TimeUnit.SECONDS))
        assertFalse(File(f, "talia.ask").exists())
    }

    @Test fun `the wake word's models are checked by their sha256`() {
        FakeAssistant().use { a ->
            a.on("/api/talia/wake", """{"available":true,"files":{"melspectrogram.onnx":{"sha256":"${"0".repeat(64)}"},"embedding_model.onnx":{"sha256":"0"},"talia.onnx":{"sha256":"0"}}}""")
            a.onFile("/api/talia/wake/melspectrogram.onnx", "application/octet-stream", "other".toByteArray())
            val f = folder()
            val e = runCatching { WakeModels.load(com.talixio.talia.core.AssistantApi(a.address, "s=1", "t"), f) }.exceptionOrNull()
            assertTrue(e is java.io.IOException && "does not match" in e.message!!, "$e")
            assertFalse(File(f, "melspectrogram.onnx").exists())
        }
    }

    @Test fun `an address is never one that this PC could be tricked to send its session to in clear`() = assertEquals("", AssistantAddress.tidy("http://assistant.example.com"))
}
