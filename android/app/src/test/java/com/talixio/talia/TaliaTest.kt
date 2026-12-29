package com.talixio.talia

import android.app.Application
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.Canvas
import android.webkit.CookieManager
import androidx.compose.ui.semantics.SemanticsActions
import androidx.compose.ui.test.assertIsDisplayed
import androidx.compose.ui.test.junit4.createEmptyComposeRule
import androidx.compose.ui.test.onNodeWithContentDescription
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.onAllNodesWithContentDescription
import androidx.compose.ui.test.onAllNodesWithText
import androidx.compose.ui.test.onLast
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performSemanticsAction
import androidx.compose.ui.text.AnnotatedString
import androidx.test.core.app.ActivityScenario
import androidx.test.core.app.ApplicationProvider
import com.talixio.talia.core.FakeAssistant
import java.io.File
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.Shadows.shadowOf
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode

/**
 * The app's screens against an assistant of the test's. With -Dtalia.shots=<folder>, each screen is also written there as
 * a picture, to look at.
 */
@RunWith(RobolectricTestRunner::class)
@GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [34], qualifiers = "fr-w411dp-h891dp-xhdpi")
class TaliaTest {
    @get:Rule val ui = createEmptyComposeRule()
    private val app: Application = ApplicationProvider.getApplicationContext()
    private val assistant = FakeAssistant()
    private lateinit var scenario: ActivityScenario<MainActivity>
    private lateinit var talia: TaliaModel

    @Before fun quiet() {
        ui.mainClock.autoAdvance = false // the light never rests: the tests move the time themselves
        assistant.on("/api/talia/todo", """{"items":[{},{}]}""")
        assistant.on("/api/talia/app", """{"available":true,"version":"0.0.1"}""")
        assistant.on("/api/approvals", """{"approvals":[],"held":[],"asked":false}""")
    }
    @After fun close() { if (::scenario.isInitialized) scenario.close(); assistant.close(); MeetingService.now = null; org.robolectric.shadows.ShadowAudioRecord.clearSource(); org.robolectric.shadows.ShadowTextToSpeech.reset()
        shadowOf(app.mainLooper).idle() // Compose hears of the change now: lost with this test's looper, the next tests would hear of none
    }

    private fun open(paired: Boolean, intent: Intent = Intent(app, MainActivity::class.java)) {
        if (paired) Session(app).pair(assistant.address, "talixio=s")
        scenario = ActivityScenario.launch(intent)
        scenario.onActivity { talia = it.talia }
        time()
    }
    private fun time(ms: Long = 600) { repeat(6) { Thread.sleep(20); shadowOf(app.mainLooper).idleFor(java.time.Duration.ofMillis(ms / 6)); ui.mainClock.advanceTimeBy(ms / 6) } }
    /** Far down a long page that holds no light: the scrolling moves only with the time. */
    private fun down(text: String) = ui.onNodeWithText(text).also { ui.mainClock.autoAdvance = true; it.performScrollTo(); ui.mainClock.autoAdvance = false }
    private fun until(what: String, ok: () -> Boolean) {
        repeat(200) { if (ok()) { time(); return }; time(60) }
        throw AssertionError("never: $what (light ${talia.light}, hint ${talia.hint}, screen ${talia.screen}, at ${talia.session.address}, asked ${assistant.asked.map { it.path }})")
    }
    private fun answers(content: String, meta: String = "{}") =
        assistant.on("/api/chat", "event: done\ndata: {\"messages\":[{\"role\":\"assistant\",\"content\":${org.json.JSONObject.quote(content)},\"meta\":$meta}]}\n\n", type = "text/event-stream")
    private fun asked(path: String) = synchronized(assistant.asked) { assistant.asked.toList() }.filter { it.path == path }

    private fun shot(name: String) {
        val to = System.getProperty("talia.shots") ?: ""
        if (to.isEmpty()) return
        scenario.onActivity {
            val v = (org.robolectric.shadows.ShadowDialog.getLatestDialog()?.takeIf { d -> d.isShowing }?.window ?: it.window).decorView
            val b = Bitmap.createBitmap(v.width, v.height, Bitmap.Config.ARGB_8888)
            v.draw(Canvas(b))
            File(to).mkdirs()
            File(to, "$name.png").outputStream().use { o -> b.compress(Bitmap.CompressFormat.PNG, 100, o) }
        }
    }

    @Test fun `the first launch offers to scan, or to type`() {
        open(paired = false)
        ui.onNodeWithText("Scanner le code").assertIsDisplayed()
        shot("1-bienvenue")
        ui.onNodeWithText("Saisir l'adresse à la main").performScrollTo().performClick(); time()
        assertEquals(Screen.ADDRESS, talia.screen)
        talia.typeAddress("pas une adresse"); talia.checkAddress(); time()
        ui.onNodeWithText("Ce n'est pas une adresse. Elle ressemble à assistant.exemple.fr").assertIsDisplayed()
        shot("2-adresse")
        talia.go(Screen.SCAN); time(); shot("3-scanner")
        talia.scanned("https://other.example/"); time()
        ui.onNodeWithText("Ce code n'est pas celui d'un assistant. Affiche celui de « Connecter un téléphone ».").performScrollTo().assertIsDisplayed()
        talia.go(Screen.LINKED); time(); shot("4-relie")
        talia.go(Screen.ACCESS); time(); shot("5-autorisations")
    }

    @Test fun `a link shows the address and asks, before anything is sent`() {
        val code = "x".repeat(43)
        open(false, Intent(Intent.ACTION_VIEW).setClass(app, MainActivity::class.java).putExtra("address", "https://someone.example").putExtra("code", code))
        assertEquals(Screen.CONFIRM, talia.screen)
        ui.onNodeWithText("https://someone.example").assertIsDisplayed()
        assertFalse(talia.session.paired)
        shot("6-confirmer")
        ui.onNodeWithText("Non").performScrollTo().performClick(); time()
        assertEquals(Screen.WELCOME, talia.screen)
    }

    @Test fun `the app before this one hands its session over`() {
        app.getSharedPreferences("MainActivity", Context.MODE_PRIVATE).edit().putString("origin", "https://a.example/me").apply()
        CookieManager.getInstance().setCookie("https://a.example/me/", "talixio=old")
        val s = Session(app).also { it.adoptEarlier() }
        assertEquals("https://a.example/me", s.address)
        assertTrue(s.paired)
        s.forget(); s.adoptEarlier()
        assertFalse("taken over once only", s.paired)
    }

    @Test fun `at rest, what waits is said and examples are offered`() {
        open(paired = true)
        until("count") { talia.waiting == 2 }
        ui.onNodeWithText("2 choses t'attendent.").assertIsDisplayed()
        shot("7-accueil")
        talia.go(Screen.SETTINGS); time(); shot("8-reglages")
        ui.onNodeWithText("Répondre quand je dis « Talia »").assertIsDisplayed()
        down("Déconnecter ce téléphone").performClick(); time()
        assertTrue("asked twice", talia.session.paired)
        shot("9-reglages-bas")
    }

    @Test fun `an answer is shown with its cards`() {
        answers("Trois factures sont en retard, pour 4 300 euros.\n---\n```card\n{\"type\":\"number\",\"title\":\"Factures en retard\",\"value\":4300,\"unit\":\"€\"}\n```\n| Client | Retard | Montant |\n|---|---|---|\n| Atelier Morel | 15 jours | 1 460 € |\n| Garage Lenoir | 9 jours | 1 640 € |\n\nVoir **la liste** dans [le fichier](api/files/3).")
        open(paired = true)
        talia.say("Qui me doit de l'argent ?")
        until("answer") { talia.shown != null }
        ui.onNodeWithText("Trois factures sont en retard, pour 4 300 euros.").assertIsDisplayed()
        ui.onNodeWithText("Atelier Morel").performScrollTo().assertIsDisplayed()
        shot("10-reponse")
        assertTrue(asked("/api/chat").single().text.contains("\"voice\":true"))
    }

    @Test fun `a decision is taken with a touch`() {
        answers("Je relance l'Atelier Morel ?", """{"approval":{"id":7,"what":"Relancer Atelier Morel","detail":"Un mail de rappel pour la facture 1042.","how":"b"}}""")
        assistant.on("/api/approvals/7/approve", """{"message":"Envoyé à Atelier Morel."}""")
        open(paired = true)
        talia.say("Relance Morel")
        until("answer") { talia.shown?.card?.decision != null && talia.light != Light.THINKING }
        shot("11-accord")
        ui.onNodeWithText("Oui").performScrollTo().performClick()
        until("said") { talia.shown?.said == "Envoyé à Atelier Morel." }
        assertEquals(1, asked("/api/approvals/7/approve").size)
        assertEquals(null, talia.shown?.card)
    }

    @Test fun `what is held shows its seconds, and can be cancelled`() {
        answers("D'accord, je le note.")
        assistant.on("/api/approvals", """{"approvals":[],"held":[{"id":3,"summary":"Point Conférence, jeudi à 10 h","hold_until":${System.currentTimeMillis() / 1000 + 10}}]}""")
        assistant.on("/api/talia/stop", """{"stopped":[3],"gone":[],"say":"Annulé, rien n'est noté."}""")
        open(paired = true); talia.session.again = false
        talia.say("oui")
        until("held") { talia.held != null }
        shot("12-dix-secondes")
        ui.onNodeWithText("Annuler").performScrollTo().performClick()
        until("cancelled") { talia.shown?.said == "Annulé, rien n'est noté." }
        assertEquals(1, asked("/api/talia/stop").size)
    }

    @Test fun `driving, nothing to read`() {
        answers("Une facture.\n---\nDétail à lire")
        open(paired = true)
        talia.say("Je conduis"); until("driving") { talia.driving && talia.light == Light.REST }
        assertEquals(0, asked("/api/chat").size)
        talia.say("Combien ?"); until("answer") { talia.shown?.said == "Une facture." }
        ui.onNodeWithText("Détail à lire").assertDoesNotExist()
        assertTrue(asked("/api/chat").single().text.contains("\"drive\":true"))
    }

    @Test fun `signed out from the assistant, a new code is asked for`() {
        assistant.on("/api/chat", """{"error":"Please sign in."}""", 401)
        open(paired = true)
        talia.say("Bonjour"); until("signed out") { talia.screen == Screen.WELCOME }
        assertFalse(talia.session.paired)
        ui.onNodeWithText("Ce téléphone n'est plus relié à ton assistant. Scanne un nouveau code.").performScrollTo().assertIsDisplayed()
    }

    @Test fun `the assistant's own words tell a failure, and an empty answer is said`() {
        assistant.on("/api/chat", "event: fail\ndata: {\"error\":\"Plus de budget.\"}\n\n", type = "text/event-stream")
        open(paired = true)
        talia.say("Bonjour"); until("failure") { talia.light == Light.FAILED }
        assertEquals("Plus de budget.", talia.hint)
        shot("13-echec")
        answers(""); talia.say("Encore"); until("empty") { talia.hint.startsWith("Aucune réponse") }
    }

    @Test fun `without the microphone, the light asks for it`() {
        open(paired = true)
        ui.onNodeWithContentDescription("Parler à Talia").performClick(); time()
        assertEquals(Light.REST, talia.light)
        scenario.onActivity { assertEquals("android.permission.RECORD_AUDIO", shadowOf(it).lastRequestedPermission.requestedPermissions.single()) }
    }

    private val waiting = """{"items":[
        {"kind":"question","at":${System.currentTimeMillis() / 1000 - 3600},"question":{"id":"claude-code:q","kind":"question","project":"conference","ask":"Garder le champ « région » dans l'inscription ?","options":{"A":"Le garder, sans le rendre obligatoire","B":"Le retirer"},"recommended":"A","seq":4}},
        {"kind":"approval","at":${System.currentTimeMillis() / 1000 - 600},"approval":{"id":7,"what":"Envoyer la relance à Atelier Morel","detail":"Bonjour, la facture de novembre reste à régler.","how":"b"}},
        {"kind":"question","at":5,"question":{"id":"claude-code:p","kind":"permission","project":"site","ask":"make deploy","options":[]}}]}"""

    @Test fun `what waits is opened, decided, and leaves the list`() {
        assistant.on("/api/talia/todo", waiting)
        assistant.on("/api/approvals/7/approve", """{"message":"Envoyé à Atelier Morel."}""")
        open(paired = true)
        until("count") { talia.waiting == 3 }
        shot("14-accueil-attente")
        ui.onNodeWithText("À toi").performClick(); time()
        assertEquals(Screen.TODO, talia.screen)
        shot("15-a-toi")
        ui.onNodeWithText("Envoyer la relance à Atelier Morel").performScrollTo().performClick(); time()
        shot("16-a-toi-demande")
        assistant.on("/api/talia/todo", """{"items":[]}""")
        ui.onNodeWithText("Oui").performScrollTo().performClick()
        until("decided") { talia.listNote == "Envoyé à Atelier Morel." }
        assertEquals(Screen.TODO, talia.screen)
        assertEquals(1, asked("/api/approvals/7/approve").size)
        ui.onNodeWithText("Rien ne t'attend.").assertIsDisplayed()
    }

    @Test fun `a question is answered by an option or in one's own words, a permission only in the assistant`() {
        assistant.on("/api/talia/todo", waiting)
        assistant.on("/api/agents/s/claude-code%3Aq/reply", "{}")
        assistant.on("/api/agents/s/claude-code:q/reply", "{}")
        open(paired = true)
        until("count") { talia.waiting == 3 }
        talia.openList(Screen.TODO); time()
        talia.open(talia.todo!![0]); time(); shot("17-a-toi-question")
        ui.onNodeWithText("Le garder, sans le rendre obligatoire").performScrollTo().performClick()
        until("answered") { talia.listNote.isNotEmpty() }
        assertEquals("""{"text":"A","seq":4}""", asked("/api/agents/s/claude-code:q/reply").single().text)
        talia.open(talia.todo!![2]); time()
        ui.onNodeWithText("Ouvrir mon assistant").performScrollTo().assertIsDisplayed()
        ui.onNodeWithText("Oui").assertDoesNotExist()
        ui.onNodeWithContentDescription("Répondre avec tes mots").assertDoesNotExist()
    }

    /** Touches what is far down a page without scrolling to it: under the light, which always moves, the scrolling never ends. */
    private fun touch(text: String) { ui.onNodeWithText(text).performSemanticsAction(SemanticsActions.OnClick); time() }

    @Test fun `several questions are answered on one card, sent together`() {
        assistant.on("/api/talia/todo", """{"items":[{"kind":"question","at":5,"question":{"id":"fleet:q","seq":5,"kind":"question","project":"cartes","ask":"Question 1 sur 3. Quels paquets ?","options":{"1A":"x","1B":"y"},"recommended":"1A",
            "form":[{"ask":"Quels paquets de cartes en premier ?","many":false,"options":{"A":"Les plus utilisés","B":"Tous d'un coup"},"recommended":["A"]},
            {"ask":"Que faut-il garder ?","many":true,"options":{"A":"Les images","B":"Les sons"},"recommended":["A","B"]},
            {"ask":"Quel nom pour l'application ?","many":false,"options":[],"recommended":[]}]}}]}""")
        assistant.on("/api/agents/s/fleet:q/form", "{}"); assistant.on("/api/agents/s/fleet%3Aq/form", "{}")
        open(paired = true)
        until("count") { talia.waiting == 1 }
        talia.openList(Screen.TODO); time()
        talia.open(talia.todo!![0]); time(); shot("17b-formulaire")
        ui.onNodeWithText("3 questions").assertIsDisplayed()
        ui.onNodeWithText("Une question est encore sans réponse.").assertExists()
        touch("Tous d'un coup")
        touch("Les sons")
        ui.onNodeWithContentDescription("Ta réponse 3").performSemanticsAction(SemanticsActions.SetText) { it(AnnotatedString("Cartable")) }; time()
        ui.onNodeWithText("Une question est encore sans réponse.").assertDoesNotExist()
        touch("Envoyer mes réponses")
        until("sent") { talia.listNote == "Tes réponses sont envoyées." }
        val sent = org.json.JSONObject(asked("/api/agents/s/fleet:q/form").single().text)
        assertEquals("""[["B"],["A"],[]]""", sent.getJSONArray("answers").let { all -> (0 until all.length()).map { all.getJSONObject(it).getJSONArray("keys").toString() }.toString().replace(" ", "") })
        assertEquals("Cartable", sent.getJSONArray("answers").getJSONObject(2).getString("text"))
    }

    @Test fun `a mockup is looked at full screen, approved or sent back with what to change`() {
        assistant.on("/api/talia/todo", """{"items":[{"kind":"question","at":${System.currentTimeMillis() / 1000 - 600},"question":{"id":"fleet:q","seq":5,"kind":"question","project":"cartes","ask":"Ces écrans te conviennent ?","options":[],"recommended":null,
            "form":[{"ask":"Ces écrans te conviennent ?","many":false,"options":[],"recommended":[],"shows":[{"file":91,"name":"accueil","look":"image","text":""},{"file":92,"name":"fiche","look":"image","text":""},
            {"file":93,"name":"mail de bienvenue","look":"text","text":"## Bonjour\\n\\nMerci d'être là."},{"file":94,"name":"dossier","look":"open","text":""}]}]}}]}""")
        val mockup = java.io.ByteArrayOutputStream().also { o ->
            Bitmap.createBitmap(600, 1800, Bitmap.Config.ARGB_8888).apply { eraseColor(0xFFEEF4F2.toInt()); Canvas(this).drawRect(0f, 0f, 600f, 120f, android.graphics.Paint().apply { color = 0xFF0F766E.toInt() }) }.compress(Bitmap.CompressFormat.PNG, 100, o)
        }.toByteArray()
        assistant.onFile("/api/files/91", "image/png", mockup); assistant.on("/api/files/92", "", 404)
        assistant.on("/api/agents/s/fleet:q/form", "{}"); assistant.on("/api/agents/s/fleet%3Aq/form", "{}")
        open(paired = true)
        until("count") { talia.waiting == 1 }
        talia.openList(Screen.TODO); time()
        talia.open(talia.todo!![0]); time()
        until("pictures") { asked("/api/files/91").isNotEmpty() && asked("/api/files/92").isNotEmpty() }; time(); shot("17d-maquettes")
        ui.onNodeWithText("Cette image ne peut pas être lue.").assertExists()
        ui.onNodeWithContentDescription("Regarder accueil en plein écran").performSemanticsAction(SemanticsActions.OnClick); time()
        until("full") { asked("/api/files/91").size == 2 }; time()
        ui.onNodeWithText("1 / 2").assertExists(); shot("17e-maquette-plein-ecran")
        ui.onAllNodesWithText("Ça me va").onLast().performSemanticsAction(SemanticsActions.OnClick); time()
        ui.onNodeWithText("2 / 2").assertExists()
        ui.onAllNodesWithText("À changer").onLast().performSemanticsAction(SemanticsActions.OnClick); time()
        ui.onAllNodesWithContentDescription("Ce qu'il faut changer, fiche").onLast().performSemanticsAction(SemanticsActions.SetText) { it(AnnotatedString("Le titre plus grand")) }; time()
        touch("Continuer")
        ui.onNodeWithText("2 / 2").assertDoesNotExist()
        for (n in 2..3) { ui.onAllNodesWithText("Ça me va")[n].performSemanticsAction(SemanticsActions.OnClick); time() }
        touch("Envoyer mes réponses")
        until("sent") { talia.listNote == "Tes réponses sont envoyées." }
        val marks = org.json.JSONObject(asked("/api/agents/s/fleet:q/form").single().text).getJSONArray("answers").getJSONObject(0).getJSONArray("marks")
        assertEquals(listOf("true:", "false:Le titre plus grand", "true:", "true:"), (0 until marks.length()).map { marks.getJSONObject(it).let { m -> "${m.getBoolean("ok")}:${m.getString("text")}" } })
    }

    @Test fun `what there is to decide is shown under the question, and read whole behind a button`() {
        assistant.on("/api/talia/todo", """{"items":[{"kind":"question","at":${System.currentTimeMillis() / 1000 - 600},"question":{"id":"fleet:q","seq":5,"kind":"question","project":"outils","ask":"Approuves-tu toute la liste ?","options":{"A":"Toute la liste","B":"Seulement les suppressions"},"recommended":"A",
            "form":null,"context":"Le ménage des consignes est prêt. Il attend ton accord avant de changer quoi que ce soit.","points":["Retirer l'histoire des consignes","Des commandes justes du premier coup"],"see":true}}]}""")
        val whole = """{"text":"## Dix-sept points\n\nLa **liste** entière.","before":"","files":[{"file":93,"name":"liste des simplifications","look":"text","text":"1. Retirer l'histoire","v":"a"}]}"""
        assistant.on("/api/agents/s/fleet:q/material", whole); assistant.on("/api/agents/s/fleet%3Aq/material", whole)
        open(paired = true)
        until("count") { talia.waiting == 1 }
        talia.openList(Screen.TODO); time()
        talia.open(talia.todo!![0]); time(); shot("17f-a-decider")
        ui.onNodeWithText("•  Retirer l'histoire des consignes").assertExists()
        ui.onNodeWithText("Le ménage des consignes est prêt.", substring = true).assertExists()
        touch("Voir ce qui est à décider")
        until("read") { asked("/api/agents/s/fleet:q/material").isNotEmpty() }; time(); shot("17g-ce-qui-est-a-decider")
        ui.onNodeWithText("liste des simplifications").assertExists(); ui.onNodeWithText("La liste entière.").assertExists()
        touch("Retour"); ui.onNodeWithText("Dix-sept points").assertDoesNotExist()
    }

    @Test fun `a refusal keeps the thing open, in the assistant's words`() {
        assistant.on("/api/talia/todo", waiting)
        assistant.on("/api/approvals/7/reject", """{"error":"Cette demande a déjà été traitée."}""", 409)
        open(paired = true)
        until("count") { talia.waiting == 3 }
        talia.openList(Screen.TODO); time()
        talia.open(talia.todo!![1]); talia.settle(talia.todo!![1], yes = false)
        until("refused") { talia.listNote == "Cette demande a déjà été traitée." }
        assertEquals(Screen.TODO_ONE, talia.screen)
        assertFalse(talia.listBusy)
    }

    @Test fun `the objectives show what is known, and stop after two touches`() {
        assistant.on("/api/talia/goals", """{"goals":[
            {"id":"session-3","title":"Conférence de printemps","place":"conference","state":"travaille","look":"works","ago":"il y a 2 h","step":"tour 3 sur 20","progress":"2 vérifications sur 5 passent","done":2,"of":5,"note":"Trois salles comparées à Lyon. La date reste à choisir.","facts":[{"what":"Trois salles comparées","look":"done","ago":""},{"what":"Programme en première version","look":"works","ago":""}],"can_stop":true},
            {"id":"visibility-v","title":"Faire connaître Talixio","place":"Mon équipe d'agents","state":"travaille","look":"works","ago":"il y a 1 h","step":"4 publications","progress":"","done":0,"of":0,"note":"","facts":[],"can_stop":true},
            {"id":"roles-2","title":"Des serveurs à jour","place":"Une équipe de rôles","state":"terminé","look":"done","ago":"il y a 3 h","step":"","progress":"3 sur 3 finis","done":3,"of":3,"note":"","facts":[],"can_stop":false}]}""")
        assistant.on("/api/talia/goals/session-3/stop", """{"say":"Objectif arrêté."}""")
        open(paired = true)
        ui.onNodeWithText("Objectifs").performClick()
        until("goals") { talia.goals?.size == 3 }
        shot("18-objectifs")
        ui.onNodeWithText("Conférence de printemps").performClick(); time()
        shot("19-objectif")
        ui.onNodeWithText("Arrêter cet objectif").performScrollTo().performClick(); time()
        assertEquals(0, asked("/api/talia/goals/session-3/stop").size)
        ui.onNodeWithText("Touche encore pour arrêter").performScrollTo().performClick()
        until("stopped") { talia.listNote == "Objectif arrêté." }
        assertEquals(Screen.GOALS, talia.screen)
    }

    @Test fun `over the lock screen, the lists wait for the unlocking`() {
        val lock = shadowOf(app.getSystemService(android.app.KeyguardManager::class.java))
        open(paired = true)
        lock.setKeyguardLocked(true)
        talia.openList(Screen.TODO); time()
        assertEquals(Screen.HOME, talia.screen)
        assertTrue(talia.locked)
        lock.setKeyguardLocked(false)
        until("unlocked") { talia.screen == Screen.TODO }
    }

    private val lock by lazy { shadowOf(app.getSystemService(android.app.KeyguardManager::class.java)) }
    /** The phone is locked, then someone presses its side button. */
    private fun calledLocked() {
        lock.setKeyguardLocked(true)
        scenario.onActivity { androidx.test.platform.app.InstrumentationRegistry.getInstrumentation().callActivityOnNewIntent(it, Intent(Intent.ACTION_ASSIST)) }
        time()
    }

    @Test fun `on a locked phone, the last answer is not shown and its card cannot be touched`() {
        answers("Je relance l'Atelier Morel ?", """{"approval":{"id":7,"what":"Relancer Atelier Morel","detail":"La facture 1042.","how":"b"}}""")
        assistant.on("/api/approvals/7/approve", """{"message":"Envoyé à Atelier Morel."}""")
        open(paired = true); talia.session.again = false
        talia.say("Relance Morel"); until("answer") { talia.shown?.card?.decision != null && talia.light != Light.THINKING }
        calledLocked()
        ui.onNodeWithText("Morel", substring = true).assertDoesNotExist()
        ui.onNodeWithText("Oui").assertDoesNotExist()
        shot("27-verrouille")
        talia.decide(7, true); talia.choose(com.talixio.talia.core.Question("s", emptyList()), "A"); talia.close(1, true); talia.settle(talia.todo.orEmpty().firstOrNull() ?: com.talixio.talia.core.Todo.of(org.json.JSONObject(waiting).getJSONArray("items").getJSONObject(1))); time()
        assertEquals(0, asked("/api/approvals/7/approve").size)
        lock.setKeyguardLocked(false)
        until("uncovered") { !talia.covered }
        ui.onNodeWithText("Oui").performScrollTo().assertIsDisplayed()
    }

    @Test fun `on a locked phone, nothing is repeated, asked or decided aloud`() {
        answers("L'Atelier Morel doit 1 200 euros.")
        open(paired = true); talia.session.again = false
        talia.say("Qui me doit de l'argent ?"); until("answer") { talia.shown != null && talia.light == Light.REST }
        calledLocked()
        talia.say("Répète"); time()
        assertEquals(Light.WAITING, talia.light)
        talia.say("Oui"); time(2000)
        assertEquals("only the first one was asked", 1, asked("/api/chat").size)
        ui.onNodeWithText("Déverrouille le téléphone pour continuer").assertIsDisplayed()
        lock.setKeyguardLocked(false)
        until("asked") { asked("/api/chat").size == 2 }
    }

    /** « Oui » said to a locked phone; then [gone] happens, and the owner unlocks. */
    private fun nothingLeavesAfter(gone: () -> Unit) {
        answers("C'est fait.")
        open(paired = true); talia.session.again = false
        calledLocked()
        talia.say("Oui"); time()
        assertTrue(talia.locked)
        gone(); time()
        assertFalse("given up", talia.locked)
        lock.setKeyguardLocked(false); time(3000)
        assertEquals("", talia.heard)
        assertEquals(0, asked("/api/chat").size)
    }

    @Test fun `what was said to a locked phone is dropped when it is put down`() = nothingLeavesAfter {
        scenario.moveToState(androidx.lifecycle.Lifecycle.State.CREATED); scenario.moveToState(androidx.lifecycle.Lifecycle.State.RESUMED)
    }

    @Test fun `what was said to a locked phone is dropped after half a minute, even asleep`() = nothingLeavesAfter {
        lock.setKeyguardLocked(false) // unlocked at the very moment the phone wakes up
        org.robolectric.shadows.ShadowSystemClock.advanceBy(java.time.Duration.ofHours(1))
    }

    @Test fun `what was said to a locked phone is dropped when the code is refused`() = nothingLeavesAfter { talia.giveUp() }

    /** « Oui » is being heard, the phone locked, when it is put down; then the owner unlocks. */
    private fun putDownWhileHearing(speak: () -> Unit) {
        val heard = java.util.concurrent.CountDownLatch(1)
        assistant.on("/api/talia/hear") { heard.await(5, java.util.concurrent.TimeUnit.SECONDS); 200 to """{"text":"Oui"}""" }
        answers("C'est fait.")
        open(paired = true); talia.session.again = false
        speak(); until("heard") { asked("/api/talia/hear").isNotEmpty() }
        calledLockedWhileHearing()
        scenario.moveToState(androidx.lifecycle.Lifecycle.State.CREATED)
        heard.countDown(); time()
        scenario.moveToState(androidx.lifecycle.Lifecycle.State.RESUMED)
        assertEquals(0, asked("/api/chat").size)
        lock.setKeyguardLocked(false); time(3000)
    }

    @Test fun `what a locked phone is still hearing is dropped when it is put down`() {
        putDownWhileHearing {
            val hear = Talk::class.java.getDeclaredMethod("hear", ByteArray::class.java, kotlin.coroutines.Continuation::class.java).apply { isAccessible = true }
            val said: suspend () -> Unit = { kotlin.coroutines.intrinsics.suspendCoroutineUninterceptedOrReturn { hear.invoke(talia, ByteArray(100), it) } }
            Talk::class.java.getDeclaredMethod("begin", Boolean::class.javaPrimitiveType, Function1::class.java).apply { isAccessible = true }.invoke(talia, false, said)
        }
        assertEquals(0, asked("/api/chat").size)
    }

    @Test fun `a kept sentence interrupted by the lock is kept again, and leaves once`() {
        putDownWhileHearing { talia.kept += ByteArray(100); talia.sendKept() }
        until("left") { asked("/api/chat").size == 1 }
        time(3000)
        assertEquals(1, asked("/api/chat").size); assertEquals(0, talia.kept.size)
    }
    private fun calledLockedWhileHearing() { lock.setKeyguardLocked(true); talia.cover() }

    // ---- the headset's button ----

    private val audio by lazy { app.getSystemService(android.media.AudioManager::class.java) }
    /** What each microphone was opened by: the headset's, or the phone's. */
    private val heardBy = java.util.Collections.synchronizedList(mutableListOf<Int?>())

    /** A Bluetooth headset is there; the microphone hears a second of voice, then silence. */
    private fun headsetOn(paired: Boolean = true, slow: Boolean = false) {
        shadowOf(app).grantPermissions(android.Manifest.permission.RECORD_AUDIO)
        if (paired) {
            val there = listOf(org.robolectric.shadows.AudioDeviceInfoBuilder.newBuilder().setType(android.media.AudioDeviceInfo.TYPE_BLUETOOTH_SCO).build())
            shadowOf(audio).setAvailableCommunicationDevices(there); shadowOf(audio).setOutputDevices(there)
        }
        val sounds = java.util.concurrent.ConcurrentHashMap<android.media.AudioRecord, org.robolectric.shadows.ShadowAudioRecord.AudioRecordSource>() // one for each opening: asked for at every read
        org.robolectric.shadows.ShadowAudioRecord.setSourceProvider { mic -> sounds.getOrPut(mic) {
            heardBy += audio.communicationDevice?.type
            object : org.robolectric.shadows.ShadowAudioRecord.AudioRecordSource {
                private var n = 0
                override fun readInShortArray(to: ShortArray, at: Int, size: Int, blocking: Boolean): Int {
                    if (slow) Thread.sleep(5) // ten times as fast as the real one
                    for (i in 0 until size) { to[at + i] = if (n in 8000..24000) (12000 * Math.sin(n * 0.12)).toInt().toShort() else 0; n++ }
                    return size
                }
            }
        } }
        assistant.on("/api/talia/hear", """{"text":"Qui me doit de l'argent ?"}""")
        answers("L'Atelier Morel doit 1 200 euros.")
    }

    /** The long press on a headset, the way Android passes it on when the screen is dark. */
    private fun pressed(action: String = android.speech.RecognizerIntent.ACTION_VOICE_SEARCH_HANDS_FREE) = scenario.onActivity {
        speech.onInitListener.onInit(android.speech.tts.TextToSpeech.SUCCESS) // the phone can speak: Robolectric never says so by itself
        androidx.test.platform.app.InstrumentationRegistry.getInstrumentation().callActivityOnNewIntent(it, Intent(action))
    }

    @Test fun `the headset's button, screen dark, has her listen by the headset and give its microphone back`() {
        headsetOn(); open(paired = true); talia.session.again = false; talia.session.aloud = false
        val opens = Intent(android.speech.RecognizerIntent.ACTION_VOICE_SEARCH_HANDS_FREE).addCategory(Intent.CATEGORY_DEFAULT).setPackage(app.packageName)
        assertEquals("Android finds her", 1, app.packageManager.queryIntentActivities(opens, 0).size)
        pressed(); until("answer") { talia.shown != null && talia.light == Light.REST }
        assertEquals(listOf<Int?>(android.media.AudioDeviceInfo.TYPE_BLUETOOTH_SCO), heardBy.toList())
        assertEquals("given back", null, audio.communicationDevice)
        assertTrue("said in the headset, her voice being off", spoken().any { "Morel" in it })
        assertFalse("unlocked", org.json.JSONObject(asked("/api/chat").single().text).has("locked"))
    }

    @Test fun `the screen stays on for the headset's turn only`() {
        headsetOn(); open(paired = true); talia.session.again = false
        fun stays(): Boolean { var on = false; scenario.onActivity { on = it.window.attributes.flags and android.view.WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON != 0 }; return on }
        lock.setKeyguardLocked(true); lock.setIsDeviceLocked(true)
        pressed(Intent.ACTION_VOICE_COMMAND); until("waits") { talia.locked }
        assertTrue(stays())
        scenario.onActivity { talia.giveUp() }; time()
        assertFalse(stays())
    }

    // ---- a message open on the screen ----

    private fun openQuestion() {
        assistant.on("/api/talia/todo", waiting)
        headsetOn(paired = false); open(paired = true); talia.session.again = false
        until("count") { talia.waiting == 3 }
        talia.openList(Screen.TODO); time()
        talia.open(talia.todo!![0]); time()
    }
    private fun about() = org.json.JSONObject(asked("/api/chat").last().text).optString("about")

    @Test fun `the microphone touched on a message keeps it on the screen, and says which one`() {
        openQuestion()
        answers("Elle demande si le champ doit rester.")
        ui.onNodeWithContentDescription("Parler à Talia").performSemanticsAction(SemanticsActions.OnClick)
        until("words") { talia.heard.isNotEmpty() }; shot("17g-message-dicte"); touch("Envoyer")
        until("answer") { talia.shown != null && talia.light == Light.REST }; shot("17h-message-et-reponse")
        assertEquals(Screen.TODO_ONE, talia.screen)
        ui.onNodeWithText("Elle demande si le champ doit rester.").assertIsDisplayed()
        ui.onNodeWithText("Le garder, sans le rendre obligatoire").assertExists()
        assertEquals("question:claude-code:q", about())
        // answered aloud, it no longer waits: what was said stays in front of the person
        assistant.on("/api/talia/todo", """{"items":[]}"""); answers("Envoyé.")
        talia.touch(); until("said") { talia.heard.isNotEmpty() && talia.dictating }; talia.touch(); until("settled") { talia.screen == Screen.HOME }; time()
        ui.onNodeWithText("Envoyé.").assertIsDisplayed()
        talia.clear(); talia.say("Bonjour"); until("asked") { asked("/api/chat").size == 3 }
        assertEquals("nothing is open any more", "", about())
    }

    // ---- dictated, then sent ----

    private fun dictates(text: String = "Rappelle l'Atelier Morel demain matin.") {
        headsetOn(paired = false, slow = true); assistant.on("/api/talia/hear", """{"text":"$text"}""")
        open(paired = true); talia.session.again = false
        talia.touch(); until("words") { talia.heard.isNotEmpty() }
    }

    @Test fun `the words show while one speaks, and nothing leaves before Send`() {
        dictates()
        assertEquals(Light.LISTENING, talia.light); ui.onNodeWithText("Rappelle l'Atelier Morel demain matin.").assertIsDisplayed(); shot("19-dicter")
        assertTrue("shown as it is said", asked("/api/talia/hear").any { it.query == "live=1" })
        until("the microphone stops by itself, long after") { talia.light == Light.WAITING }; shot("19b-dicte")
        assertEquals("Je n'écoute plus. Envoie, corrige ou annule.", talia.hint)
        time(10_000); assertEquals(0, asked("/api/chat").size)
        val slow = java.util.concurrent.CountDownLatch(1)
        assistant.on("/api/chat") { slow.await(5, java.util.concurrent.TimeUnit.SECONDS); 200 to """{"messages":[{"role":"assistant","content":"C'est noté."}]}""" }
        touch("Envoyer"); until("asked") { asked("/api/chat").size == 1 }; shot("19c-envoye")
        assertFalse(talia.dictating)
        assertEquals("Rappelle l'Atelier Morel demain matin.", org.json.JSONObject(asked("/api/chat").single().text).getString("text"))
        slow.countDown(); until("answer") { talia.shown != null }
    }

    @Test fun `it is said when the assistant has the message`() {
        dictates()
        val hints = java.util.Collections.synchronizedList(mutableListOf<String>())
        val watch = androidx.compose.runtime.snapshots.Snapshot.registerApplyObserver { _, _ -> hints += talia.hint }
        touch("Envoyer"); until("answer") { talia.shown != null }; watch.dispose()
        assertTrue("$hints", "C'est reçu, je m'en occupe." in hints)
    }

    @Test fun `what was dictated is corrected in the field, or forgotten`() {
        dictates(); touch("Corriger"); until("field") { talia.draft.text.text.isNotEmpty() }; shot("19d-corriger")
        assertEquals("Rappelle l'Atelier Morel demain matin.", talia.draft.text.text.toString())
        ui.onNode(androidx.compose.ui.test.hasSetTextAction()).assertIsDisplayed()
        talia.draft.clear(); talia.touch(); until("words") { talia.heard.isNotEmpty() }
        touch("Annuler"); time(3000)
        assertFalse(talia.dictating); assertEquals("", talia.heard); assertEquals(Light.REST, talia.light); assertEquals(0, asked("/api/chat").size)
    }

    @Test fun `called by her name, she sends by herself`() {
        headsetOn(paired = false); open(paired = true); talia.session.again = false
        scenario.onActivity { androidx.test.platform.app.InstrumentationRegistry.getInstrumentation().callActivityOnNewIntent(it, Intent(MainActivity.SPEAK).putExtra(MainActivity.CALLED, true)) }
        until("answer") { talia.shown != null }
        assertFalse(talia.byHand)
    }

    /** Only what is over is written down, and that fails with [code] while nobody can write. */
    private fun dictatesInVain(code: Int, end: () -> Unit = {}) {
        headsetOn(paired = false, slow = true)
        assistant.on("/api/talia/hear") { if (it.query.isNotEmpty()) 200 to """{"text":"","later":true}""" else code to """{"error":"La transcription est très demandée."}""" }
        open(paired = true); talia.session.again = false
        talia.touch(); until("over") { talia.light == Light.WAITING }
        end(); touch("Envoyer"); until("kept") { talia.kept.size == 1 }
        assertTrue(talia.kept[0].size > 32_000); assertFalse(talia.dictating); assertEquals(0, asked("/api/chat").size)
    }

    @Test fun `the assistant cannot be reached, what was dictated is kept whole`() {
        dictatesInVain(503) { assistant.close() }
        assertEquals("Je n'arrive pas à joindre ton assistant. Je garde ta phrase.", talia.hint)
    }

    @Test fun `nobody can write it down now, kept too, and said why`() {
        dictatesInVain(503)
        assertEquals("La transcription est très demandée.", talia.hint)
    }

    /** Another app that holds what was copied. */
    class Gallery : android.content.ContentProvider() {
        override fun onCreate() = true
        override fun getType(uri: android.net.Uri) = if (uri.lastPathSegment == "photo") "image/png" else "application/pdf"
        override fun query(uri: android.net.Uri, p: Array<out String>?, s: String?, a: Array<out String>?, o: String?) =
            android.database.MatrixCursor(arrayOf(android.provider.OpenableColumns.DISPLAY_NAME)).apply { if (uri.lastPathSegment != "photo") addRow(arrayOf("devis.pdf")) }
        override fun openFile(uri: android.net.Uri, mode: String): android.os.ParcelFileDescriptor {
            val f = File(context!!.cacheDir, "given")
            if (uri.lastPathSegment == "photo") f.outputStream().use { Bitmap.createBitmap(900, 600, Bitmap.Config.ARGB_8888).apply { eraseColor(0xff3b82f6.toInt()) }.compress(Bitmap.CompressFormat.PNG, 100, it) } else f.writeText("%PDF")
            return android.os.ParcelFileDescriptor.open(f, android.os.ParcelFileDescriptor.MODE_READ_ONLY)
        }
        override fun insert(uri: android.net.Uri, v: android.content.ContentValues?) = null
        override fun update(uri: android.net.Uri, v: android.content.ContentValues?, s: String?, a: Array<out String>?) = 0
        override fun delete(uri: android.net.Uri, s: String?, a: Array<out String>?) = 0
    }
    private fun paste(what: android.content.ClipData) {
        scenario.onActivity { app.getSystemService(android.content.ClipboardManager::class.java).setPrimaryClip(what) }
        ui.onNode(androidx.compose.ui.test.hasSetTextAction()).performSemanticsAction(SemanticsActions.PasteText); time()
    }
    private fun writing() { ui.onNodeWithContentDescription("Écrire au lieu de parler").performSemanticsAction(SemanticsActions.OnClick); time() }

    @Test fun `several lines, a picture and a file are pasted, and go together`() {
        org.robolectric.Robolectric.buildContentProvider(Gallery::class.java).create("gallery")
        var n = 6
        assistant.on("/api/files") { 200 to """{"file":{"id":${++n}}}""" }
        answers("C'est un carré bleu.")
        open(paired = true); writing()
        paste(android.content.ClipData.newPlainText("", "Regarde :\n- la couleur\n- la forme"))
        assertEquals("Regarde :\n- la couleur\n- la forme", talia.draft.text.text.toString())
        for (what in listOf("photo", "file")) paste(android.content.ClipData.newUri(app.contentResolver, "", android.net.Uri.parse("content://gallery/$what")))
        until("both") { talia.draft.files.size == 2 && talia.draft.reading == 0 }; shot("18-coller")
        assertEquals(listOf("Image.png", "devis.pdf"), talia.draft.files.map { it.name })
        assertTrue(talia.draft.files[0].picture != null); assertTrue(asked("/api/files").isEmpty())
        touch("Envoyer")
        until("answer") { talia.shown != null }; shot("18b-reponse")
        val q = org.json.JSONObject(asked("/api/chat").single().text)
        assertEquals("[7,8]", q.getJSONArray("files").toString()); assertEquals("Regarde :\n- la couleur\n- la forme", q.getString("text"))
        assertTrue(talia.draft.files.isEmpty() && talia.draft.text.text.isEmpty())
    }

    @Test fun `without a network, the message and its file are kept in the field, and a file of the app's own is not taken`() {
        org.robolectric.Robolectric.buildContentProvider(Gallery::class.java).create("gallery")
        open(paired = true); writing()
        paste(android.content.ClipData.newRawUri("", android.net.Uri.fromFile(File(app.filesDir, "talia.json")))); assertTrue(talia.draft.files.isEmpty())
        talia.draft.clear()
        paste(android.content.ClipData.newUri(app.contentResolver, "", android.net.Uri.parse("content://gallery/file")))
        until("file") { talia.draft.files.size == 1 }
        assistant.close()
        touch("Envoyer")
        until("kept") { talia.light == Light.FAILED }
        assertEquals("Je n'ai pas pu envoyer tes fichiers. Ton message est gardé là où tu l'as écrit : envoie-le à nouveau.", talia.hint)
        assertEquals("devis.pdf", talia.draft.files.single().name)
    }

    @Test fun `another thing to touch takes the whole screen, and leaving the message forgets what was said of it`() {
        openQuestion()
        answers("Je relance l'Atelier Morel ?", """{"approval":{"id":7,"what":"Relancer Atelier Morel","detail":"La facture 1042.","how":"b"}}""")
        talia.write("Relance Morel"); until("answer") { talia.screen == Screen.HOME }; time()
        ui.onNodeWithText("Oui").performScrollTo().assertIsDisplayed()
        answers("Elle attend ta réponse.")
        talia.open(talia.todo!![0]); time(); assertEquals(null, talia.shown)
        talia.write("Que veut-elle ?"); until("beside") { talia.shown != null }; time()
        assertEquals(Screen.TODO_ONE, talia.screen)
        talia.back(); time()
        assertEquals(Screen.TODO, talia.screen); assertEquals(null, talia.shown)
    }

    @Test fun `a touch on the message answers it, whatever is being said`() {
        openQuestion()
        val slow = java.util.concurrent.CountDownLatch(1)
        assistant.on("/api/chat") { slow.await(5, java.util.concurrent.TimeUnit.SECONDS); 200 to """{"messages":[]}""" }
        for (id in listOf("claude-code:q", "claude-code%3Aq")) assistant.on("/api/agents/s/$id/reply", "{}")
        talia.write("Que veut-elle ?"); until("asked") { asked("/api/chat").size == 1 }
        ui.onNodeWithText("Que veut-elle ?", substring = true).assertExists()
        touch("Le garder, sans le rendre obligatoire")
        until("answered") { talia.listNote.isNotEmpty() }; slow.countDown(); time()
        assertEquals(Screen.TODO, talia.screen); assertEquals(Light.REST, talia.light); assertEquals(null, talia.shown)
    }

    @Test fun `without a headset's microphone, the phone's listens`() {
        headsetOn(paired = false); open(paired = true); talia.session.again = false
        pressed(); until("answer") { talia.shown != null }
        assertEquals(listOf<Int?>(null), heardBy.toList())
    }

    @Test fun `on a locked phone, the headset's question waits for the unlocking`() {
        headsetOn(); open(paired = true); talia.session.again = false
        lock.setKeyguardLocked(true); lock.setIsDeviceLocked(true)
        pressed(); until("waits") { talia.locked }; time(2000)
        assertEquals(0, asked("/api/chat").size)
        lock.setKeyguardLocked(false); lock.setIsDeviceLocked(false); until("asked") { asked("/api/chat").size == 1 }
    }

    @Test fun `with a trusted headset she answers behind the lock screen, which shows nothing and decides nothing`() {
        headsetOn(); open(paired = true); talia.session.again = false
        lock.setKeyguardLocked(true); lock.setIsDeviceLocked(false)
        pressed(); until("answer") { talia.shown != null && talia.light == Light.REST }
        assertTrue("the assistant is told", org.json.JSONObject(asked("/api/chat").single().text).optBoolean("locked"))
        assertTrue(talia.covered)
        ui.onNodeWithText("Morel", substring = true).assertDoesNotExist()
        talia.decide(7, true); time()
        assertEquals(0, asked("/api/approvals/7/approve").size)
        // not called by the headset: the lock screen counts again
        scenario.onActivity { talia.say("Oui") }; time(2000)
        assertTrue(talia.locked)
        assertEquals(1, asked("/api/chat").size)
    }

    private val speech get() = shadowOf(org.robolectric.shadows.ShadowTextToSpeech.getLastTextToSpeechInstance())
    private fun spoken() = speech.spokenTextList.toList()
    private fun taken() { shadowOf(audio).setOutputDevices(emptyList()); app.sendBroadcast(Intent(android.media.AudioManager.ACTION_AUDIO_BECOMING_NOISY)) }

    @Test fun `behind the lock screen, a yes said in the headset waits for the phone when it would decide something`() {
        headsetOn(); open(paired = true); talia.session.again = false
        assistant.on("/api/talia/hear", """{"text":"Oui"}""")
        assistant.on("/api/approvals", """{"approvals":[],"held":[],"asked":true}""")
        lock.setKeyguardLocked(true); lock.setIsDeviceLocked(false)
        pressed(); until("waits") { talia.locked }; time(2000)
        assertEquals(0, asked("/api/chat").size)
        assertTrue("said in the headset", spoken().contains(app.getString(R.string.unlock)))
        lock.setKeyguardLocked(false); until("asked") { asked("/api/chat").size == 1 }
    }

    @Test fun `another app calls for the headset when there is none, the earlier rule and voice hold`() {
        headsetOn(paired = false); open(paired = true); talia.session.again = false; talia.session.aloud = false
        lock.setKeyguardLocked(true); lock.setIsDeviceLocked(false)
        pressed(); until("waits") { talia.locked }; time(2000)
        assertEquals(0, asked("/api/chat").size)
        lock.setKeyguardLocked(false); until("answer") { talia.shown != null && talia.light == Light.REST }
        assertEquals(emptyList<String>(), spoken())
    }

    @Test fun `the headset taken away during the answer, nothing private is said by the loudspeaker`() {
        headsetOn(); open(paired = true); talia.session.again = false; talia.session.aloud = true
        lock.setKeyguardLocked(true); lock.setIsDeviceLocked(false)
        assistant.on("/api/chat") { taken(); 200 to """{"messages":[{"role":"assistant","content":"L'Atelier Morel doit 1 200 euros."}]}""" }
        pressed(); until("waits") { talia.locked }; time(2000)
        assertEquals(1, asked("/api/chat").size)
        assertEquals(null, talia.shown)
        assertTrue(spoken().none { "Morel" in it })
    }

    @Test fun `an answer that waits for a touch does not keep the screen on in a pocket`() {
        headsetOn(); open(paired = true); talia.session.again = false
        assistant.on("/api/approvals", """{"approvals":[{"read_channel":"web","read_at":${System.currentTimeMillis() / 1000}}],"held":[],"asked":true}""")
        pressed(); until("your turn") { talia.light == Light.WAITING && !talia.byHeadset }
        var on = true; scenario.onActivity { on = it.window.attributes.flags and android.view.WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON != 0 }
        assertFalse(on)
    }

    @Test fun `without a network, only what an unlocked phone was told is kept, and it leaves once unlocked`() {
        answers("C'est noté.")
        assistant.on("/api/talia/hear", """{"text":"Note le rendez-vous"}""")
        open(paired = true); talia.session.again = false
        val keep = Talk::class.java.getDeclaredMethod("keep", ByteArray::class.java, String::class.java).apply { isAccessible = true }
        calledLocked()
        keep.invoke(talia, ByteArray(100), ""); time()
        assertEquals(0, talia.kept.size)
        lock.setKeyguardLocked(false); until("uncovered") { !talia.covered }
        keep.invoke(talia, ByteArray(100), ""); lock.setKeyguardLocked(true); talia.cover()
        talia.sendKept(); time(2000)
        assertEquals("the network is back, the phone locked", 0, asked("/api/talia/hear").size)
        lock.setKeyguardLocked(false)
        until("left") { asked("/api/chat").size == 1 }
    }

    @Test fun `on a locked phone, ending the meeting shows nothing of it`() {
        open(paired = true)
        meeting(MeetingService.Now(MeetingService.Stage.RECORDING, 0, "0123456789abcdef", listOf("Paul: on garde Lyon.")))
        calledLocked()
        talia.say("Fin de la réunion"); time()
        ui.onNodeWithText("Lyon", substring = true).assertDoesNotExist()
        assertEquals("it ends all the same", MeetingService::class.java.name, generateSequence { shadowOf(app).nextStartedService }.last().component?.className)
        assertEquals(Screen.HOME, talia.screen)
        lock.setKeyguardLocked(false)
        until("the meeting") { talia.screen == Screen.MEETING }
    }

    @Test fun `on a locked phone without the microphone, the list left open is not shown`() {
        assistant.on("/api/talia/todo", waiting)
        open(paired = true)
        talia.openList(Screen.TODO); until("list") { talia.screen == Screen.TODO && talia.todo?.size == 3 }
        ui.onNodeWithText("Atelier Morel", substring = true).assertIsDisplayed()
        calledLocked()
        ui.onNodeWithText("Atelier Morel", substring = true).assertDoesNotExist()
        assertEquals(Screen.HOME, talia.screen)
    }

    // ---- a meeting ----

    private fun meeting(now: MeetingService.Now?) { MeetingService.now = now; time() }

    @Test fun `a meeting is recorded only once the room is told`() {
        open(paired = true)
        ui.onNodeWithContentDescription("Réunion").performClick(); time()
        assertEquals(Screen.MEETING, talia.screen)
        ui.onNodeWithText("Préviens la salle : je vais enregistrer.").assertIsDisplayed()
        shot("20-reunion-avant")
        assertEquals(null, shadowOf(app).nextStartedService)
        ui.onNodeWithText("Tout le monde est prévenu").performClick(); time()
        scenario.onActivity { assertEquals("android.permission.RECORD_AUDIO", shadowOf(it).lastRequestedPermission.requestedPermissions.single()) }
        shadowOf(app).grantPermissions("android.permission.RECORD_AUDIO")
        talia.microphoneGranted(); time()
        assertEquals(MeetingService::class.java.name, generateSequence { shadowOf(app).nextStartedService }.last().component!!.className)
    }

    @Test fun `during a meeting, its words come and Talia answers in writing`() {
        answers("Lyon, le 12 mars. Paul réserve la salle.")
        open(paired = true)
        meeting(MeetingService.Now(MeetingService.Stage.RECORDING, android.os.SystemClock.elapsedRealtime() - 754_000, "0123456789abcdef", listOf("Speaker 1: On garde la salle de Lyon.", "Paul: D'accord, je la réserve.")))
        shot("21-accueil-reunion")
        talia.openList(Screen.MEETING); time()
        ui.onNodeWithText("D'accord, je la réserve.").assertIsDisplayed()
        ui.onNodeWithText("Qu'est-ce qu'on a décidé ?").performClick()
        until("answer") { talia.shown != null && talia.light != Light.THINKING }
        assertTrue(asked("/api/chat").single().text.let { it.contains("\"live\":\"0123456789abcdef\"") && it.contains("\"voice\":false") })
        assertEquals(Screen.MEETING, talia.screen)
        shot("22-reunion")
        meeting(MeetingService.Now(MeetingService.Stage.SENDING, 0, late = true)); shot("23-reunion-envoi")
        meeting(MeetingService.Now(MeetingService.Stage.LEFT, 0, trouble = "Ce téléphone n'est plus relié.")); shot("24-reunion-restee")
        ui.onNodeWithText("Supprimer l'enregistrement").performClick(); time()
        ui.onNodeWithText("Touche encore pour supprimer définitivement").performClick()
        until("deleted") { MeetingService.now == null }
        ui.onNodeWithText("Tout le monde est prévenu").assertIsDisplayed()
    }

    @Test fun `the summary comes, is read, and leaves`() {
        assistant.on("/api/talia/meeting/42", """{"state":"working","text":""}""")
        open(paired = true)
        talia.session.summary = 42
        talia.openList(Screen.MEETING); time()
        ui.onNodeWithText("Je prépare le compte rendu").assertIsDisplayed()
        assistant.on("/api/talia/meeting/42", """{"state":"done","text":"**Résumé**\n\nLa conférence aura lieu à Lyon.\n\n**Décisions**\n- Salle de Lyon, le 12 mars\n\n| Qui | Quoi | Quand |\n|---|---|---|\n| Paul | Réserver la salle | vendredi |"}""")
        until("summary") { talia.summary?.state == com.talixio.talia.core.Summary.State.DONE }
        ui.onNodeWithText("Paul").performScrollTo().assertIsDisplayed()
        shot("25-compte-rendu")
        ui.onNodeWithText("C'est lu").performClick(); time()
        assertEquals(0, talia.session.summary)
        ui.onNodeWithText("Tout le monde est prévenu").assertIsDisplayed()
    }

    private fun service(start: () -> Unit) {
        start()
        val asked = generateSequence { shadowOf(app).nextStartedService }.last { it.component?.className == MeetingService::class.java.name }
        if (!::meetings.isInitialized) meetings = org.robolectric.Robolectric.buildService(MeetingService::class.java).create()
        meetings.get().onStartCommand(asked, 0, 1)
    }
    private lateinit var meetings: org.robolectric.android.controller.ServiceController<MeetingService>
    private fun wait(what: String, ok: () -> Boolean) {
        repeat(400) { if (ok()) return; Thread.sleep(20); shadowOf(app.mainLooper).idleFor(java.time.Duration.ofMillis(200)) }
        throw AssertionError("never: $what (${MeetingService.now}, asked ${assistant.asked.map { it.path }})")
    }

    @Test fun `from the microphone to the summary, through the service`() {
        Session(app).pair(assistant.address, "talixio=s")
        shadowOf(app).grantPermissions("android.permission.RECORD_AUDIO")
        val id = "0123456789abcdef"
        assistant.on("/api/recordings", """{"recording":{"id":"$id"}}""")
        assistant.on("/api/recordings/$id/chunk") { 200 to """{"next":${it.query.removePrefix("seq=").toInt() + 1}}""" }
        assistant.on("/api/recordings/$id/live", """{"error":"off"}""", 400)
        assistant.on("/api/recordings/$id/finish", """{"file":{"id":42}}""")
        assistant.on("/api/talia/meeting/42", """{"state":"none","text":""}""")
        assistant.on("/api/chat", """{"messages":[]}""")
        service { MeetingService.record(app) }
        assertTrue(MeetingService.recording)
        assertTrue("its notification can end it", notices.getNotification(Notices.MEETING) != null || shadowOf(meetings.get()).lastForegroundNotification.actions.single().title == "Terminer la réunion")
        wait("sound") { MeetingService.left(app) }
        service { MeetingService.end(app) }
        wait("sent") { Session(app).summary == 42 }
        assistant.on("/api/talia/meeting/42", """{"state":"done","text":"Lyon."}""")
        assertEquals("the summary is asked", 1, asked("/api/chat").size)
        wait("nothing left on the phone") { !MeetingService.left(app) }
        wait("told") { title(Notices.SUMMARY) != null }
        wait("over") { MeetingService.now == null }
        assertTrue(shadowOf(meetings.get()).isStoppedBySelf)
    }

    /** A meeting for the assistant this phone is connected to, that has not left. */
    private fun leftBehind() = File(app.filesDir, "meeting").also { folder ->
        com.talixio.talia.core.Meeting(folder, "a.aac", Session(app).address).sound.write().use { w -> repeat(100) { w.add(ByteArray(200)) } }
    }

    @Test fun `a meeting left behind never goes to another assistant`() {
        val before = com.talixio.talia.core.FakeAssistant()
        Session(app).apply { pair(before.address, "talixio=a"); summary = 42 }
        val folder = leftBehind()
        shadowOf(app).grantPermissions("android.permission.RECORD_AUDIO")
        open(paired = true)
        assertEquals("nor its summary's number", 0, Session(app).summary)
        service { MeetingService.send(app) }; time()
        service { MeetingService.record(app) }; time()
        meetings.get().onStartCommand(null, 0, 1); time()
        assertFalse(MeetingService.recording)
        assertTrue("it is still here", MeetingService.left(app))
        assertEquals(emptyList<String>(), assistant.asked.map { it.path }.filter { it.startsWith("/api/recordings") })
        talia.openList(Screen.MEETING); time()
        ui.onNodeWithText("Elle a été enregistrée pour un autre assistant", substring = true).assertIsDisplayed()
        ui.onNodeWithText("Envoyer maintenant").assertDoesNotExist()
        ui.onNodeWithText("Supprimer l'enregistrement").performClick(); time()
        ui.onNodeWithText("Touche encore pour supprimer définitivement").performClick()
        until("deleted") { !MeetingService.left(app) }
        assertEquals(emptyList<String>(), (assistant.asked + before.asked).map { it.path }.filter { it.startsWith("/api/recordings") })
        before.close(); folder.deleteRecursively()
    }

    @Test fun `signed out, the meeting stays on the phone`() {
        Session(app).pair(assistant.address, "talixio=s")
        val folder = leftBehind()
        assistant.on("/api/recordings", """{"error":"Please sign in."}""", 401)
        service { MeetingService.send(app) }
        wait("left") { MeetingService.now?.stage == MeetingService.Stage.LEFT }
        assertTrue(MeetingService.left(app))
        folder.deleteRecursively()
    }

    @Test fun `« meeting mode » leads there, « end of the meeting » without one says so`() {
        open(paired = true)
        talia.say("Mode réunion"); until("meeting") { talia.screen == Screen.MEETING }
        talia.go(Screen.HOME)
        talia.say("Fin de la réunion"); until("said") { talia.shown?.said == "Aucune réunion n'est enregistrée." }
        assertEquals(0, asked("/api/chat").size)
    }

    // ---- told of what waits, and reached from anywhere ----

    private val notices get() = shadowOf(app.getSystemService(android.app.NotificationManager::class.java))
    private fun look(): Boolean { var ok = false; Thread { ok = Watch.look(app) }.also { it.start() }.join(); return ok }
    private fun title(id: Int) = notices.getNotification(id)?.extras?.getString("android.title")

    @Test fun `something new is told once, without saying what`() {
        Session(app).pair(assistant.address, "talixio=s")
        assistant.on("/api/talia/todo", waiting)
        assertTrue(look())
        assertEquals("Talia a besoin de toi", title(Notices.WAITS))
        assertEquals("3 choses t'attendent.", notices.getNotification(Notices.WAITS).extras.getString("android.text"))
        app.getSystemService(android.app.NotificationManager::class.java).cancel(Notices.WAITS)
        look(); assertEquals("not twice", null, title(Notices.WAITS))
        assistant.on("/api/talia/todo", """{"items":[{"kind":"approval","at":9,"approval":{"id":8,"what":"Autre chose","how":"b"}}]}""")
        look(); assertEquals("a new one is", "Talia a besoin de toi", title(Notices.WAITS))
        assistant.on("/api/talia/todo", """{"items":[]}""")
        look(); assertEquals("answered elsewhere, it leaves", null, title(Notices.WAITS))
    }

    @Test fun `not when the person said no, nor for what they just saw`() {
        Session(app).apply { pair(assistant.address, "talixio=s"); tell = false }
        assistant.on("/api/talia/todo", waiting)
        look(); assertEquals(null, title(Notices.WAITS))
        Session(app).apply { tell = true; told = emptySet() }
        open(paired = true); until("count") { talia.waiting == 3 }
        look(); assertEquals(null, title(Notices.WAITS))
    }

    @Test fun `the look goes on without a network, and stops once signed out`() {
        val jobs = app.getSystemService(android.app.job.JobScheduler::class.java)
        Session(app).pair("http://127.0.0.1:1", "talixio=s"); Watch.start(app)
        assertFalse(look()); assertEquals(1, jobs.allPendingJobs.size)
        Session(app).pair(assistant.address, "talixio=s")
        assistant.on("/api/talia/todo", """{"error":"Please sign in."}""", 401)
        assertTrue(look()); assertEquals(0, jobs.allPendingJobs.size)
    }

    @Test fun `a summary that is ready is told once`() {
        Session(app).apply { pair(assistant.address, "talixio=s"); summary = 42 }
        assistant.on("/api/talia/meeting/42", """{"state":"working","text":""}""")
        look(); assertEquals(null, title(Notices.SUMMARY))
        assistant.on("/api/talia/meeting/42", """{"state":"done","text":"x"}""")
        look(); assertEquals("Le compte rendu de la réunion est prêt", title(Notices.SUMMARY))
        Notices.none(app, Notices.SUMMARY); look(); assertEquals(null, title(Notices.SUMMARY))
    }

    @Test fun `the notification opens what waits`() {
        assistant.on("/api/talia/todo", waiting)
        open(paired = true, Intent(app, MainActivity::class.java).setAction(MainActivity.TODO))
        until("list") { talia.screen == Screen.TODO && talia.todo?.size == 3 }
    }

    @Test fun `called by the phone's side button, she listens`() {
        open(paired = true, Intent(Intent.ACTION_ASSIST).setClass(app, MainActivity::class.java))
        scenario.onActivity { assertEquals("android.permission.RECORD_AUDIO", shadowOf(it).lastRequestedPermission.requestedPermissions.single()) }
        val able = app.packageManager.queryIntentActivities(Intent(Intent.ACTION_ASSIST).addCategory(Intent.CATEGORY_DEFAULT), 0).map { it.activityInfo.name }
        assertTrue("Android may offer her as the phone's assistant", MainActivity::class.java.name in able)
    }

    @Test fun `the widget says how many things wait`() {
        Session(app).pair(assistant.address, "talixio=s")
        val widgets = shadowOf(android.appwidget.AppWidgetManager.getInstance(app))
        val id = widgets.createWidget(Widget::class.java, R.layout.widget)
        fun words() = widgets.getViewFor(id).findViewById<android.widget.TextView>(R.id.waits).text.toString()
        Widget.draw(app); assertEquals("Rien ne t'attend.", words())
        assistant.on("/api/talia/todo", waiting); look()
        assertEquals("3 choses t'attendent.", words())
        Session(app).forget(); Widget.draw(app); assertEquals("Touche pour la relier", words())
    }

    @Test fun `the settings lead to each way in`() {
        open(paired = true)
        talia.go(Screen.SETTINGS); time()
        down("Le bouton latéral").performClick(); time()
        assertTrue(generateSequence { shadowOf(app).nextStartedActivity }.any { it.action?.startsWith("android.settings.") == true })
        down("Dans les réglages rapides").assertIsDisplayed()
        shot("26-reglages-sous-la-main")
    }
}
