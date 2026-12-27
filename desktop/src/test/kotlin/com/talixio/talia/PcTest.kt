package com.talixio.talia

import com.talixio.talia.core.AssistantAddress
import com.talixio.talia.core.FakeAssistant
import java.io.File
import java.net.HttpURLConnection
import java.net.URI
import java.nio.file.Files
import java.util.concurrent.LinkedBlockingQueue
import java.util.concurrent.TimeUnit
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertFalse
import kotlin.test.assertNotEquals
import kotlin.test.assertNull
import kotlin.test.assertTrue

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
            assertEquals(404, code("$at/connect?state=wrong&code=stolen"))
            assertEquals(404, code("$at/connect?code=stolen"))
            assertEquals(404, code("$at/other?state=$state&code=stolen"))
            assertEquals(404, code("$at/connect?state=$state"))
            assertEquals(404, code("$at/connect?state=$state&code=stolen", "POST"))
            assertNull(got.poll())
            assertEquals(200, code("$at/connect?state=$state&code=a-one-use_code"))
            assertEquals("a-one-use_code", got.poll(5, TimeUnit.SECONDS))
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
