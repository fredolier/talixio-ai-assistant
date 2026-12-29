package com.talixio.talia

import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.graphics.asSkiaBitmap
import androidx.compose.ui.input.key.Key
import androidx.compose.ui.platform.ClipboardManager
import androidx.compose.ui.platform.LocalClipboardManager
import androidx.compose.ui.test.ComposeUiTest
import androidx.compose.ui.test.ExperimentalTestApi
import androidx.compose.ui.test.SkikoComposeUiTest
import androidx.compose.ui.test.assertIsDisplayed
import androidx.compose.ui.test.captureToImage
import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.onNodeWithContentDescription
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.onRoot
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performKeyInput
import androidx.compose.ui.test.performTextInput
import androidx.compose.ui.test.pressKey
import androidx.compose.ui.test.withKeyDown
import androidx.compose.ui.text.AnnotatedString
import com.talixio.talia.core.FakeAssistant
import com.talixio.talia.ui.Bubble
import com.talixio.talia.ui.TaliaWindow
import java.awt.datatransfer.DataFlavor
import java.awt.datatransfer.Transferable
import java.awt.image.BufferedImage
import java.io.File
import java.net.URI
import java.nio.file.Files
import java.util.Locale
import javax.swing.SwingUtilities
import kotlin.test.AfterTest
import kotlin.test.BeforeTest
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertFalse
import kotlin.test.assertNotEquals
import kotlin.test.assertTrue
import org.jetbrains.skia.EncodedImageFormat
import org.jetbrains.skia.Image

/** The PC's window, clicked like a person does, against an assistant that answers. `-Dtalia.shots=<folder>`: writes the screens there. */
@OptIn(ExperimentalTestApi::class)
class ScreensTest {
    private class Said : Speaker {
        val words = mutableListOf<String>()
        override fun say(words: String) = this.words.add(words)
        override suspend fun said() {}
        override fun stop() {}
        override fun close() {}
    }

    private val assistant = FakeAssistant()
    private val folder = Files.createTempDirectory("talia").toFile()
    private val voice = Said()
    private var opened = ""
    private var clipboard: Transferable? = null
    private val hands = FakeHands(folder)
    private val before = Locale.getDefault()

    @BeforeTest fun answers() {
        Locale.setDefault(Locale.FRANCE)
        assistant.on("/manifest.json", """{"talixio":"assistant"}""")
        assistant.on("/api/pair", """{"ok":true}""", headers = listOf("Set-Cookie" to "sid=new; Path=/; HttpOnly"))
        assistant.on("/api/talia/pc", """{"available":true,"version":"999.0.0"}""")
        assistant.on("/api/approvals", """{"approvals":[],"held":[]}""")
        val now = System.currentTimeMillis() / 1000
        assistant.on("/api/talia/todo", """{"items":[
            {"kind":"approval","at":${now - 7200},"approval":{"id":7,"what":"Envoyer la relance à Atelier Morel","detail":"Bonjour, la facture de novembre reste à régler.","how":"b"}},
            {"kind":"question","at":${now - 3600},"question":{"id":"conf","seq":3,"kind":"question","project":"L'équipe Conférence","ask":"Garder le champ « région » dans l'inscription ?","options":{"1":"Le garder","2":"Le retirer"},"recommended":"1"}}]}""")
        assistant.on("/api/talia/goals", """{"goals":[
            {"id":"m1","title":"Faire connaître le site","place":"Visibilité","state":"Deux articles prêts à publier","look":"works","ago":"il y a 2 h","progress":"3 sur 10","done":3,"of":10,"can_stop":true},
            {"id":"m2","title":"Des serveurs toujours à jour","place":"Infra","state":"Sauvegardes vérifiées cette nuit","look":"works","ago":"il y a 5 h","progress":"9 sur 10","done":9,"of":10}]}""")
        assistant.on("/api/logout", "{}")
        assistant.on("/api/chat", "event: text\ndata: {\"text\":\"Trois factures en retard, 4 300 euros.\"}\n\nevent: done\ndata: " +
            """{"messages":[{"role":"assistant","content":"Trois factures en retard, 4 300 euros.\n\n---\n\n| Client | Retard | Montant |\n|---|---|---|\n| Atelier Morel | 15 jours | 1 460 € |\n| Garage Lenoir | 9 jours | 1 640 € |\n| Cabinet Ferrand | 4 jours | 1 200 € |"}]}""" + "\n\n", type = "text/event-stream")
    }
    @AfterTest fun end() { Locale.setDefault(before); assistant.close(); folder.deleteRecursively() }

    private fun model(paired: Boolean = true, closed: () -> Boolean = { false }): PcModel {
        val account = PcAccount(folder)
        account.sounds = false
        if (paired) account.pair(assistant.address, "sid=1")
        lateinit var m: PcModel
        SwingUtilities.invokeAndWait { m = PcModel(account, folder, voice, { opened = it }, ears = false, closed = closed, clipboard = { clipboard }, hands = hands) }
        return m
    }

    /** [height]: tall enough that nothing has to be scrolled, a scroll never ends while the time is pushed by hand. */
    private fun screen(m: PcModel, wide: Boolean = false, height: Int = 704, content: @Composable () -> Unit = { TaliaWindow(m) }, test: ComposeUiTest.() -> Unit) =
        SkikoComposeUiTest(if (wide) 1200 else 440, height).runTest { mainClock.autoAdvance = false; setContent(content); try { test() } finally { m.close() } }

    /** The light always moves: time is pushed by hand. */
    private fun ComposeUiTest.until(what: String, ok: () -> Boolean) {
        val end = System.currentTimeMillis() + 10_000
        while (!ok()) { check(System.currentTimeMillis() < end) { "Not seen: $what" }; Thread.sleep(20); mainClock.advanceTimeByFrame() }
        mainClock.advanceTimeBy(600)
    }
    private fun ComposeUiTest.sees(text: String) = until(text) { onAllNodes(hasText(text, substring = true)).fetchSemanticsNodes().isNotEmpty() }
    private fun ComposeUiTest.shot(name: String) {
        val to = System.getProperty("talia.shots").orEmpty().ifEmpty { return }
        File(to).mkdirs()
        File(to, "$name.png").writeBytes(Image.makeFromBitmap(onRoot().captureToImage().asSkiaBitmap()).encodeToData(EncodedImageFormat.PNG)!!.bytes)
    }

    @Test fun `first start, one button, and the browser's answer connects`() {
        File(folder, "talia.json").writeText("""{"address":"${assistant.address}"}""")
        val m = model(paired = false)
        screen(m) {
            sees("Bonjour, je suis Talia."); shot("1-connecter")
            onNodeWithText("Connecter ce PC").performClick()
            sees("J'attends ta réponse")
            shot("2-attente")
            val (port, state) = Regex("#talia/pc/(\\d+)/([\\w-]+)$").find(opened)!!.destructured
            assertTrue(opened.startsWith(assistant.address))
            URI("http://127.0.0.1:$port/connect?state=$state&code=a-one-use-code").toURL().readText()
            sees("on est reliés"); shot("3-relie")
            assertTrue(assistant.asked.any { it.path == "/api/pair" && "a-one-use-code" in it.text })
            assertTrue(m.session.paired)
            onNodeWithText("Commencer à parler").performClick()
            sees("Clique, ou dis « Talia »")
        }
    }

    @Test fun `in front of a locked PC, her name opens nothing and a turn stops`() {
        var locked = false
        val m = model { locked }
        screen(m) {
            sees("2 choses t'attendent")
            SwingUtilities.invokeAndWait { m.called() }
            until("the bubble") { m.bubble }
            locked = true
            until("the bubble closed") { !m.bubble }
            SwingUtilities.invokeAndWait { m.called() }
            assertFalse(m.bubble); assertNotEquals(Light.LISTENING, m.light)
            onNode(hasSetTextAction()).performTextInput("Oui")
            onNodeWithContentDescription("Envoyer").performClick()
            until("the turn's end") { m.light == Light.REST }
            assertTrue(assistant.asked.none { it.path == "/api/chat" })
        }
    }

    @Test fun `locked while the assistant answers, nothing of the answer is said or shown`() {
        fun asked() = synchronized(assistant.asked) { assistant.asked.any { it.path == "/api/chat" } }
        val m = model { asked() }
        screen(m) {
            sees("2 choses t'attendent")
            SwingUtilities.invokeAndWait { m.say("Qui me doit de l'argent ?") }
            until("the question") { asked() }
            until("the turn's end") { m.light == Light.REST }
            assertTrue(voice.words.isEmpty()); onNodeWithText("Atelier Morel").assertDoesNotExist()
        }
    }

    @Test fun `without a microphone, it is said and Windows' settings are one click away`() {
        val m = model()
        screen(m) {
            sees("2 choses t'attendent")
            SwingUtilities.invokeAndWait { m.listen() }
            sees("Je ne trouve pas de micro"); shot("16-sans-micro")
            onNodeWithText("Ouvrir les réglages de Windows").performClick()
            assertEquals("ms-settings:sound", opened)
        }
    }

    @Test fun `without an address, it is asked for once`() {
        val m = model(paired = false)
        screen(m) {
            onNodeWithText("Connecter ce PC").performClick()
            sees("Vérifier l'adresse"); shot("4-adresse")
            assertEquals("", opened)
        }
    }

    @Test fun `at home, then a written question and its answer`() {
        val m = model()
        screen(m) {
            sees("2 choses t'attendent"); shot("5-accueil")
            onNode(hasSetTextAction()).performTextInput("Qui me doit de l'argent ?")
            onNodeWithContentDescription("Envoyer").performClick()
            sees("Trois factures en retard"); sees("Atelier Morel"); shot("6-reponse")
            assertTrue(assistant.asked.any { it.path == "/api/chat" && "Qui me doit" in it.text })
            assertTrue(voice.words.isEmpty(), "written, answered in writing")
            onNodeWithContentDescription("Retour").performClick()
            sees("2 choses t'attendent")
        }
    }

    private fun holds(vararg what: Pair<DataFlavor, Any>) = object : Transferable {
        override fun getTransferDataFlavors() = what.map { it.first }.toTypedArray()
        override fun isDataFlavorSupported(f: DataFlavor) = what.any { it.first == f }
        override fun getTransferData(f: DataFlavor) = what.first { it.first == f }.second
    }
    private fun picture() = BufferedImage(600, 400, BufferedImage.TYPE_INT_RGB).apply { createGraphics().apply { color = java.awt.Color(0x3b, 0x82, 0xf6); fillRect(0, 0, 600, 400); color = java.awt.Color.WHITE; fillOval(200, 100, 200, 200); dispose() } }
    private fun chats() = synchronized(assistant.asked) { assistant.asked.filter { it.path == "/api/chat" }.map { org.json.JSONObject(it.text) } }
    private fun ComposeUiTest.ctrlV() = onNode(hasSetTextAction()).performKeyInput { withKeyDown(Key.CtrlLeft) { pressKey(Key.V) } }

    @Test fun `several lines are pasted as they are, Shift + Enter adds one, Enter sends`() {
        val m = model()
        val words = object : ClipboardManager { override fun getText() = AnnotatedString("Un\nDeux\n\nTrois"); override fun setText(annotatedString: AnnotatedString) {} }
        // an office program gives the words and a picture of them: the words are wanted
        clipboard = holds(DataFlavor.stringFlavor to "Un\nDeux\n\nTrois", DataFlavor.imageFlavor to picture())
        screen(m, content = { CompositionLocalProvider(LocalClipboardManager provides words) { TaliaWindow(m) } }) {
            sees("2 choses t'attendent")
            onNode(hasSetTextAction()).performClick(); ctrlV()
            until("the words") { m.draft.text.text.toString() == "Un\nDeux\n\nTrois" }; shot("17-plusieurs-lignes")
            assertTrue(m.draft.files.isEmpty())
            onNode(hasSetTextAction()).performKeyInput { withKeyDown(Key.ShiftLeft) { pressKey(Key.Enter) } }
            onNode(hasSetTextAction()).performTextInput("Quatre")
            onNode(hasSetTextAction()).performKeyInput { pressKey(Key.Enter) }
            sees("Trois factures")
            assertEquals("Un\nDeux\n\nTrois\nQuatre", chats().single().getString("text"))
            assertEquals("", m.draft.text.text.toString())
        }
    }

    @Test fun `a picture and files are pasted, taken away, and go with the message`() {
        var n = 40
        assistant.on("/api/files") { 200 to """{"file":{"id":${++n}}}""" }
        val note = File(folder, "note.txt").apply { writeText("bonjour") }
        val m = model()
        screen(m) {
            sees("2 choses t'attendent")
            onNode(hasSetTextAction()).performClick()
            clipboard = holds(DataFlavor.imageFlavor to picture()); ctrlV()
            until("the picture") { m.draft.files.size == 1 }
            clipboard = holds(DataFlavor.javaFileListFlavor to listOf(note, folder, File(folder, "gone.txt"))); ctrlV()
            until("the file") { m.draft.files.size == 2 && m.draft.reading == 0 }; shot("18-image-et-fichier")
            assertTrue(m.draft.files[0].picture != null); assertEquals("note.txt", m.draft.files[1].name)
            assertTrue(assistant.asked.none { it.path == "/api/files" }, "nothing leaves before the message")
            onNodeWithContentDescription("Retirer note.txt").performClick()
            onNode(hasSetTextAction()).performClick()
            clipboard = holds(DataFlavor.javaFileListFlavor to listOf(note)); ctrlV()
            until("the file again") { m.draft.files.size == 2 }
            onNodeWithContentDescription("Envoyer").performClick()
            sees("Trois factures"); shot("19-reponse-a-une-image")
            assertEquals("[41,42]", chats().single().getJSONArray("files").toString())
            assertTrue(m.draft.files.isEmpty())
        }
    }

    @Test fun `files that could not leave stay with their words, a too heavy one is said, and disconnecting forgets them`() {
        val m = model()
        screen(m) {
            sees("2 choses t'attendent")
            m.attach(listOf(Picked("", { "film.mp4" }) { object : java.io.InputStream() { override fun read() = 0; override fun read(b: ByteArray, off: Int, len: Int) = len } }))
            sees("Trop lourd"); assertTrue(m.draft.files.isEmpty())
            m.attach(listOf(Picked("text/plain", { "a.txt" }) { "a".byteInputStream() }))
            until("the file") { m.draft.files.size == 1 }
            onNode(hasSetTextAction()).performTextInput("Lis ça")
            assistant.on("/api/files", """{"error":"Plus de place."}""", 507)
            onNodeWithContentDescription("Envoyer").performClick()
            sees("Plus de place."); sees("Lis ça")
            assertEquals(1, m.draft.files.size); assertTrue(chats().isEmpty())
            m.disconnect()
            until("nothing kept") { m.draft.files.isEmpty() && m.draft.text.text.isEmpty() }
        }
    }

    @Test fun `what waits is opened, answered, and the objectives read`() {
        assistant.on("/api/agents/s/conf/reply", "{}")
        val m = model()
        screen(m) {
            sees("2 choses t'attendent")
            m.openList(Screen.TODO); sees("Le plus ancien"); sees("il y a 2 heures"); shot("7-a-toi")
            onNodeWithText("Garder le champ", substring = true).performClick()
            sees("Le garder"); shot("8-question")
            onNodeWithText("Le garder").performClick()
            until("the answer sent") { synchronized(assistant.asked) { assistant.asked.any { it.path == "/api/agents/s/conf/reply" } } }
            m.openList(Screen.GOALS); sees("Faire connaître le site"); shot("9-objectifs")
        }
    }

    @Test fun `a wide window keeps the three beside one another`() {
        val m = model()
        screen(m, wide = true) {
            sees("Garder le champ"); sees("Faire connaître le site"); sees("Bonjour".takeIf { java.util.Calendar.getInstance().get(java.util.Calendar.HOUR_OF_DAY) < 18 } ?: "Bonsoir"); sees("2 objectifs avancent"); shot("10-large")
            onNodeWithText("Envoyer la relance", substring = true).performClick()
            sees("Faire connaître le site"); onNodeWithText("Le plus ancien", substring = true).assertIsDisplayed(); shot("11-large-decision")
            m.write("C'est quoi, cette demande ?"); sees("Trois factures"); shot("11b-large-decision-et-reponse")
            onNodeWithText("Le plus ancien", substring = true).assertExists()
            assertTrue(assistant.asked.any { it.path == "/api/chat" && "\"about\":\"approval:" in it.text })
            onNodeWithContentDescription("Retour").performClick()
            m.write("Qui me doit de l'argent ?"); sees("Trois factures"); shot("12-large-reponse")
        }
    }

    @Test fun `the settings are kept, and disconnecting asks twice`() {
        val m = model()
        screen(m, height = 1000) {
            sees("2 choses t'attendent")
            onNodeWithContentDescription("Réglages").performClick()
            sees("Répondre quand je dis"); shot("13-reglages")
            onNodeWithText("Répondre quand je dis « Talia »").performClick()
            assertFalse(PcAccount(folder).wake)
            onNodeWithText("Déconnecter ce PC").performClick()
            assertTrue(m.session.paired)
            sees("Clique encore")
            onNodeWithText("Clique encore", substring = true).performClick()
            sees("Bonjour, je suis Talia.")
            assertFalse(PcAccount(folder).paired)
        }
    }

    @Test fun `the bubble says what was asked and answered`() {
        val m = model()
        SkikoComposeUiTest(400, 236).runTest {
            mainClock.autoAdvance = false
            setContent { Bubble(m) {} }
            m.say("Qui me doit de l'argent ?"); sees("Trois factures"); shot("15-bulle")
            assertEquals(listOf("Trois factures en retard, 4 300 euros."), voice.words.toList())
            m.close()
        }
    }

    /** What the PC said when it came for its orders. */
    private fun visits() = synchronized(assistant.asked) { assistant.asked.filter { it.path == "/api/talia/pc/orders" }.map { org.json.JSONObject(it.text) } }

    @Test fun `the PC takes no order until it is let to, and one switch stops it`() {
        var orders = ""
        assistant.on("/api/talia/pc/orders") { 200 to """{"orders":[${orders.also { orders = "" }}]}""" }
        val m = model()
        val said = mutableListOf<String>(); m.acted = { said += it }
        screen(m, height = 1300) {
            sees("2 choses t'attendent")
            assertTrue(visits().isEmpty(), "off from the start")
            onNodeWithContentDescription("Réglages").performClick()
            sees("Talia peut agir sur ce PC")
            orders = """{"id":4,"do":"show","page":"apps/3"},{"id":5,"do":"run","command":"calc.exe"}"""
            onNodeWithText("Talia peut agir sur ce PC").performClick()
            assertTrue(PcAccount(folder).acts)
            sees("Page de ton assistant ouverte"); shot("20-agir-sur-le-pc")
            assertEquals("${assistant.address}/#apps/3", opened); assertEquals(listOf("Page de ton assistant ouverte"), said)
            until("what became of them") { visits().any { it.getJSONArray("results").length() == 2 } }
            assertEquals(listOf("done", "refused"), visits().first { it.getJSONArray("results").length() == 2 }.getJSONArray("results").map { (it as org.json.JSONObject).getString("state") })
            opened = ""
            onNodeWithText("Talia peut agir sur ce PC").performClick()
            until("told that it stops") { !visits().last().getBoolean("takes") }
            val n = visits().size
            Thread.sleep(2500)
            assertEquals(n, visits().size); assertEquals("", opened)
        }
    }

    @Test fun `locked, the PC does nothing, even an order taken just before, and the lock itself is told`() {
        var locked = false
        var order = """{"id":1,"do":"lock"}"""
        PcAccount(folder).run { pair(assistant.address, "sid=1"); acts = true }
        assistant.on("/api/talia/pc/orders") { 200 to """{"orders":[${order.also { order = "" }}]}""" }
        val m = model { locked || hands.locks > 0 }
        screen(m) {
            until("told that it is locked") { visits().any { v -> !v.getBoolean("takes") && v.getJSONArray("results").length() == 1 } }
            assertEquals("done", visits().first { it.getJSONArray("results").length() == 1 }.getJSONArray("results").getJSONObject(0).getString("state"))
            hands.locks = 0
            assistant.on("/api/talia/pc/orders") { locked = true; 200 to """{"orders":[{"id":2,"do":"show","page":"board"}]}""" } // locked while the order is on its way
            until("the refusal") { visits().any { v -> v.getJSONArray("results").let { it.length() == 1 && it.getJSONObject(0).getInt("id") == 2 } } }
            assertEquals("refused", visits().last { it.getJSONArray("results").length() == 1 }.getJSONArray("results").getJSONObject(0).getString("state"))
            assertEquals("", opened)
        }
    }

    @Test fun `another assistant, or none, does not keep the leave to act`() {
        PcAccount(folder).run { pair(assistant.address, "sid=1"); acts = true; pair(assistant.address, "sid=2") }
        assertTrue(PcAccount(folder).acts)
        PcAccount(folder).pair("https://other.example", "sid=3")
        assertFalse(PcAccount(folder).acts)
        PcAccount(folder).run { acts = true; forget() }
        assertFalse(PcAccount(folder).acts)
    }

    @Test fun `every word exists in both languages`() {
        val (fr, en) = listOf("fr", "en").map { org.json.JSONObject(PcModel::class.java.getResource("/words-$it.json")!!.readText()).getJSONArray("string") }
        val phone = (0 until fr.length()).map { fr.getString(it) }.filter { "téléphone" in it.lowercase() }
        assertEquals(fr.length(), en.length())
        for (id in listOf(R.string.wake_why, R.string.disconnect, R.string.signed_out, R.string.touch, R.string.touch_only)) assertFalse(fr.getString(id) in phone)
    }
}
