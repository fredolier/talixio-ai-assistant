package com.talixio.talia

import android.app.Application
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.Canvas
import android.webkit.CookieManager
import androidx.compose.ui.test.assertIsDisplayed
import androidx.compose.ui.test.junit4.createEmptyComposeRule
import androidx.compose.ui.test.onNodeWithContentDescription
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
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
        assistant.on("/api/approvals", """{"approvals":[],"held":[]}""")
    }
    @After fun close() { if (::scenario.isInitialized) scenario.close(); assistant.close() }

    private fun open(paired: Boolean, intent: Intent = Intent(app, MainActivity::class.java)) {
        if (paired) Session(app).pair(assistant.address, "talixio=s")
        scenario = ActivityScenario.launch(intent)
        scenario.onActivity { talia = it.talia }
        time()
    }
    private fun time(ms: Long = 600) { repeat(6) { Thread.sleep(20); shadowOf(app.mainLooper).idle(); ui.mainClock.advanceTimeBy(ms / 6) } }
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
            val v = it.window.decorView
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
        ui.onNodeWithText("Déconnecter ce téléphone").performScrollTo().performClick(); time()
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
        {"kind":"question","at":${System.currentTimeMillis() / 1000 - 3600},"question":{"id":"claude-code:q","kind":"question","project":"conference","ask":"Garder le champ « région » dans l'inscription ?","options":{"A":"Le garder, sans le rendre obligatoire","B":"Le retirer"},"recommended":"A"}},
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
        assertEquals("""{"text":"A"}""", asked("/api/agents/s/claude-code:q/reply").single().text)
        talia.open(talia.todo!![2]); time()
        ui.onNodeWithText("Ouvrir mon assistant").performScrollTo().assertIsDisplayed()
        ui.onNodeWithText("Oui").assertDoesNotExist()
        ui.onNodeWithContentDescription("Répondre avec tes mots").assertDoesNotExist()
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
}
