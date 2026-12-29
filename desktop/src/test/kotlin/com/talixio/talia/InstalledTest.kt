package com.talixio.talia

import com.talixio.talia.core.FakeAssistant
import java.awt.Rectangle
import java.awt.Robot
import java.awt.Toolkit
import java.awt.event.KeyEvent
import java.io.File
import java.net.URI
import java.nio.file.Files
import java.util.concurrent.TimeUnit
import javax.imageio.ImageIO
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertFalse
import kotlin.test.assertTrue
import org.json.JSONObject
import org.junit.Assume.assumeTrue

/**
 * The real installer, on a real Windows (workflow talia-pc.yml): installed as the assistant serves it, connected, a turn up to
 * the voice, installed over, then removed. It uses the account's own %APPDATA%\Talia: only on a machine made for it.
 */
class InstalledTest {
    private val installer = File(System.getProperty("talia.installer").orEmpty())
    private val shots = System.getProperty("talia.shots").orEmpty()
    private val folder = Files.createTempDirectory("installed").toFile()
    private val robot by lazy { Robot().apply { autoDelay = 80 } }
    private val home = "https://assistant.example.com/fred"

    private fun until(what: String, seconds: Int = 90, ok: () -> Boolean) {
        val end = System.currentTimeMillis() + seconds * 1000
        while (!ok()) { if (System.currentTimeMillis() > end) { shot("0-stopped"); error("Not seen: $what\n" + File(Folder.home, "talia.log").takeIf { it.isFile }?.readText().orEmpty()) }; Thread.sleep(200) }
    }
    private fun shot(name: String) {
        if (shots.isEmpty()) return
        File(shots).mkdirs()
        ImageIO.write(robot.createScreenCapture(Rectangle(Toolkit.getDefaultToolkit().screenSize)), "png", File(shots, "windows-$name.png"))
    }
    private fun press(vararg keys: Int) = keys.forEach { robot.keyPress(it); robot.keyRelease(it) }
    private fun run(vararg what: String): Int = ProcessBuilder(*what).also { it.environment()["TALIA_WAV"] = File(folder, "check.wav").path }.inheritIO().start().run { assertTrue(waitFor(3, TimeUnit.MINUTES), "too long: ${what.toList()}"); exitValue() }
    private fun install(exe: File) = assertEquals(0, run(exe.path, "/VERYSILENT", "/SUPPRESSMSGBOXES", "/NORESTART", "/LOG=${File(folder, "install.log")}"))

    @Test fun `installed, connected, heard, installed over and removed`() {
        assumeTrue("no installer given", installer.isFile)
        // as TaliaPc::download serves it
        val served = File(folder, "talia-pc.exe").also { it.writeBytes(installer.readBytes() + "\nTALIXIO-ADDRESS $home\n".toByteArray()) }
        val app = File(System.getenv("LOCALAPPDATA"), "Programs\\Talia")
        val exe = File(app, "Talia.exe")
        install(served)
        assertTrue(exe.isFile)
        assertEquals(home, File(Folder.home, "address.txt").readText().trim(), "the address the assistant wrote")
        assertTrue(File(System.getProperty("user.home"), "Desktop\\Talia.lnk").isFile, "an icon on the desktop")
        assertEquals(home, PcAccount(Folder.home).address)

        val report = File(folder, "check.txt")
        assertEquals(0, run(exe.path, "--check", report.path))
        for (line in listOf("Session: open", "Voice: OK", "Assistant: not connected", "onnxruntime 1.", "Documents and Desktop: 2 found")) assertTrue(line in report.readText(), "$line is not in\n${report.readText()}")

        FakeAssistant().use { a ->
            a.on("/manifest.json", """{"talixio":"assistant"}""")
            a.on("/api/pair", """{"ok":true}""", headers = listOf("Set-Cookie" to "sid=new; Path=/; HttpOnly"))
            a.on("/api/talia/pc", """{"available":false}""")
            a.on("/api/talia/wake", """{"available":false}""")
            a.on("/api/approvals", """{"approvals":[],"held":[]}""")
            a.on("/api/talia/todo", """{"items":[]}""")
            a.on("/api/talia/goals", """{"goals":[]}""")
            a.on("/api/chat", "event: done\ndata: {\"messages\":[{\"role\":\"assistant\",\"content\":\"C'est prêt → l'été à Orléans 🎤\"}]}\n\n", type = "text/event-stream")
            fun asked(path: String) = synchronized(a.asked) { a.asked.count { it.path == path } }
            Folder.write(File(Folder.home, "talia.json"), JSONObject().put("address", a.address).toString())

            val wav = File(folder, "voice.wav")
            val link = File(folder, "link.txt")
            fun start() = ProcessBuilder(exe.path).also { it.environment()["TALIA_WAV"] = wav.path; it.environment()["TALIA_BROWSER"] = link.path }.inheritIO().start()
            val talia = start()
            Thread.sleep(12_000)
            shot("1-first-start")
            press(KeyEvent.VK_TAB, KeyEvent.VK_ENTER) // « Connect this PC »
            until("the assistant's page asked for") { link.isFile && link.length() > 0 }
            val (port, state) = Regex("#talia/pc/(\\d+)/([\\w-]+)$").find(link.readText())!!.destructured
            URI("http://127.0.0.1:$port/connect?state=$state&code=a-one-use-code").toURL().readText()
            until("connected") { PcAccount(Folder.home).paired }
            Thread.sleep(2_000); shot("2-connected")
            press(KeyEvent.VK_TAB, KeyEvent.VK_ENTER) // « Start speaking »
            Thread.sleep(2_000); shot("3-home")
            press(KeyEvent.VK_TAB, KeyEvent.VK_TAB, KeyEvent.VK_TAB, KeyEvent.VK_ENTER) // the first example: said, so answered aloud
            until("the question") { asked("/api/chat") == 1 }
            Thread.sleep(4_000); shot("4-answer")

            assertEquals(0, start().run { waitFor(1, TimeUnit.MINUTES); exitValue() }, "a second start only shows the first")
            assertTrue(talia.isAlive)
            install(served) // over the one that runs
            until("the one before has quit") { !talia.isAlive }
            until("the answer in the voice of Windows") { wav.length() > 10_000 }
            assertTrue(PcAccount(Folder.home).paired, "still connected after an update")
        }
        // Windows locked for real: Talia sees it
        run(system32("rundll32.exe"), "user32.dll,LockWorkStation")
        until("the lock", 60) { run(exe.path, "--check", report.path); "Session: locked" in report.readText() }
        assertEquals(0, run(File(app, "unins000.exe").path, "/VERYSILENT", "/SUPPRESSMSGBOXES"))
        until("removed") { !exe.exists() && !File(Folder.home, "talia.json").exists() }
        assertFalse(File(System.getProperty("user.home"), "Desktop\\Talia.lnk").exists())
    }
}
