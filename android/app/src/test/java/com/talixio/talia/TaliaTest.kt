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
}
