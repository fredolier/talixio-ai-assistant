package com.talixio.talia

import java.io.File
import java.io.IOException
import java.nio.file.Files
import kotlin.test.AfterTest
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertTrue
import org.json.JSONObject

/** The gestures without Windows: what was opened, pressed and locked. */
class FakeHands(private val folder: File) : Hands {
    val opened = mutableListOf<String>()
    val pressed = mutableListOf<Int>()
    var locks = 0
    var fails = false
    override fun folders() = listOf(File(folder, "Documents"), File(folder, "Desktop"))
    override fun open(file: File) { if (fails) throw IOException("no program for it"); opened += file.name }
    override fun press(key: Int) { pressed += key }
    override fun lock() = !fails.also { locks++ }
}

/** The PC's own list: what is on it is done, everything else is refused here, whatever the assistant asks. */
class GesturesTest {
    private val folder = Files.createTempDirectory("pc").toFile()
    private val hands = FakeHands(folder)
    private val browsed = mutableListOf<String>()
    private val gestures = Gestures({ "https://assistant.example" }, { browsed += it }, hands)
    @AfterTest fun end() { folder.deleteRecursively() }

    private fun ask(what: String, vararg with: Pair<String, Any>) = gestures.carry(JSONObject(mapOf("do" to what, *with)))
    private fun file(path: String, at: Long = 1_000_000) = File(folder, path).apply { parentFile.mkdirs(); writeText("x"); setLastModified(at) }

    @Test fun `the assistant's own pages open at its address, and nothing beside them`() {
        for (p in listOf("board", "file/12", "apps/3", "settings")) assertEquals("done", ask("show", "page" to p).state)
        assertEquals(listOf("board", "file/12", "apps/3", "settings").map { "https://assistant.example/#$it" }, browsed)
        browsed.clear()
        for (p in listOf("", "talia/pc/80/x", "pair=abc", "file/", "file/0", "file/1/../../x", "../api/logout", "board\nx", "https://evil.example", "chat?x=1", "apps/12345678901")) assertEquals("refused", ask("show", "page" to p).state, p)
        assertTrue(browsed.isEmpty())
    }

    @Test fun `a public https address opens, no other scheme or place`() {
        val good = listOf("https://www.example.com", "https://example.org/a/b?c=d#e", "https://example.org:8443/")
        for (a in good) assertEquals("done", ask("web", "address" to a).state, a)
        assertEquals(good, browsed); browsed.clear()
        for (a in listOf("http://example.org", "file:///C:/Windows/System32/cmd.exe", "ms-settings:sound", "javascript:alert(1)", "https://bank.example@evil.example/", "https://bank.example:x@evil.example/", "https://192.168.0.1/", "https://localhost/",
            "https://box.local/", "https://router.lan/x", "https://[::1]/", "https://example.org/a b", "https://example.org/a|b", "https://example.org/%zz", "https://example.org/\"", "https://example.org/\u202e", "\\\\server\\share", " https://example.org", "https://example.org\n", "https://example.org/" + "a".repeat(2000)))
            assertEquals("refused", ask("web", "address" to a).state, a)
        assertTrue(browsed.isEmpty())
    }

    @Test fun `what is not on the list is refused`() {
        for (d in listOf("", "run", "shell", "delete", "shutdown", "type", "SHOW", "open")) assertEquals("refused", ask(d, "command" to "calc.exe", "page" to "board", "name" to "x").state, d)
        assertEquals("refused", ask("sound", "way" to "max").state)
        assertEquals("refused", ask("file", "name" to " .. ").state)
        assertEquals("refused", ask("file", "name" to "a".repeat(200)).state)
        assertTrue(browsed.isEmpty() && hands.opened.isEmpty() && hands.pressed.isEmpty() && hands.locks == 0)
    }

    @Test fun `a document is found by words of its name, accents or not`() {
        file("Documents/Clients/Devis Renovation 2026.pdf"); file("Desktop/liste.txt")
        val a = ask("file", "name" to "devis rénovation")
        assertEquals("done", a.state); assertEquals("Devis Renovation 2026.pdf", a.done!!.about); assertTrue(a.names.isEmpty())
        assertEquals("done", ask("file", "name" to "Liste.TXT").state)
        assertEquals(listOf("Devis Renovation 2026.pdf", "liste.txt"), hands.opened)
        assertEquals("missing", ask("file", "name" to "contrat").state)
    }

    @Test fun `several fit, nothing opens and the latest are named`() {
        for (n in 1..7) file("Documents/devis $n.pdf", n * 1_000_000L)
        val a = ask("file", "name" to "devis")
        assertEquals("several", a.state); assertEquals((7 downTo 3).map { "devis $it.pdf" }, a.names); assertTrue(hands.opened.isEmpty())
        assertEquals("done", ask("file", "name" to "devis 2").state)
        file("Desktop/devis 2.pdf", 9_000_000)
        assertEquals("done", ask("file", "name" to "devis 2.pdf").state) // the same name twice: the latest
        assertEquals(listOf("devis 2.pdf", "devis 2.pdf"), hands.opened)
    }

    @Test fun `programs, scripts, shortcuts and files with macros are never found`() {
        for (e in listOf("exe", "bat", "cmd", "ps1", "vbs", "js", "lnk", "url", "scr", "msi", "hta", "html", "svg", "xlsm", "docm", "doc", "xls", "jar", "pdf.exe", "reg")) file("Documents/facture.$e")
        file("Documents/~\$facture.docx"); file("Documents/.git/facture.txt"); file("Documents/facture")
        for (n in listOf("facture", "facture.exe", "facture.pdf.exe", "facture lnk")) assertEquals("missing", ask("file", "name" to n).state, n)
        assertTrue(hands.opened.isEmpty())
    }

    @Test fun `a link in Documents does not lead out of it`() {
        file("Private/secret.txt"); File(folder, "Documents").mkdirs()
        Files.createSymbolicLink(File(folder, "Documents/away").toPath(), File(folder, "Private").toPath())
        Files.createSymbolicLink(File(folder, "Documents/secret.txt").toPath(), File(folder, "Private/secret.txt").toPath())
        assertEquals("missing", ask("file", "name" to "secret").state)
    }

    @Test fun `the sound and the lock, and what Windows refuses is said`() {
        assertEquals("done", ask("sound", "way" to "quieter").state); assertEquals(List(5) { Gestures.QUIETER }, hands.pressed)
        assertEquals("done", ask("sound", "way" to "mute").state); assertEquals(Gestures.MUTE, hands.pressed.last())
        assertEquals("done", ask("lock").state); assertEquals(1, hands.locks)
        hands.fails = true; file("Documents/note.txt")
        assertEquals("failed", ask("lock").state); assertEquals("failed", ask("file", "name" to "note").state)
    }

    @Test fun `the folder's number is written as Windows reads it`() =
        assertEquals("d09ad3fd8f23af46adb46c85480369c7", WindowsHands.guid("FDD39AD0-238F-46AF-ADB4-6C85480369C7").joinToString("") { "%02x".format(it) })
}
