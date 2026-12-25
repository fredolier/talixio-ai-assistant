package com.talixio.talia.core

import java.io.IOException
import kotlin.test.AfterTest
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertFailsWith
import kotlin.test.assertNull
import kotlin.test.assertTrue

class AssistantApiTest {
    private val a = FakeAssistant()
    private val api = AssistantApi(a.address, "talixio=s", "Talia/1 Android")
    @AfterTest fun close() = a.close()

    private fun stream(vararg events: Pair<String, String>) =
        a.on("/api/chat", ": stream\n\n" + events.joinToString("") { "event: ${it.first}\ndata: ${it.second}\n\n" }, type = "text/event-stream")

    @Test fun `the recording is sent as a file, with the session`() {
        a.on("/api/talia/hear", """{"text":" Bonjour ","ms":3}""")
        assertEquals("Bonjour", api.hear(byteArrayOf(1, 2, 3)))
        val q = a.asked.single()
        assertEquals("talixio=s", q.headers["cookie"])
        assertTrue(q.headers["content-type"]!!.startsWith("multipart/form-data; boundary="))
        assertTrue(q.text.contains("filename=\"talia.wav\""))
    }

    @Test fun `an answer comes as it is written, then whole`() {
        stream("text" to """{"text":"Un. "}""", "tool" to """{"name":"x"}""", "text" to """{"text":"Deux."}""",
            "done" to """{"messages":[{"role":"user","content":"q"},{"role":"assistant","content":"Un. Deux.","meta":{"confirm":7}},{"role":"tool"}]}""")
        val heard = StringBuilder()
        assertEquals(Reply("Un. Deux.", confirm = 7), api.chat("q", driving = true, quick = true) { heard.append(it) })
        assertEquals("Un. \n\nDeux.", heard.toString())
        val q = a.asked.single().text
        for (part in listOf("\"voice\":true", "\"drive\":true", "\"tier\":\"fast\"", "\"stream\":true")) assertTrue(q.contains(part), part)
    }

    @Test fun `an answer cut on the way, or refused, is an error`() {
        stream("text" to """{"text":"Un"}""")
        assertFailsWith<IOException> { api.chat("q", false, false) {} }
        stream("fail" to """{"error":"Plus de budget."}""")
        assertEquals("Plus de budget.", assertFailsWith<Refused> { api.chat("q", false, false) {} }.message)
        a.on("/api/chat", """{"error":"Please sign in."}""", 401)
        assertTrue(assertFailsWith<Refused> { api.chat("q", false, false) {} }.signedOut)
    }

    @Test fun `an answer in one piece, and none`() {
        a.on("/api/chat", """{"messages":[{"role":"assistant","content":"Oui.","meta":null}]}""")
        assertEquals("Oui.", api.chat("q", false, false) {}.text)
        a.on("/api/chat", """{"messages":[]}""")
        assertEquals("", api.chat("q", false, false) {}.text)
    }

    @Test fun `the cards of an answer`() {
        stream("done" to """{"messages":[{"role":"assistant","content":"x","meta":{"approval":{"id":3,"what":"Relancer","detail":"d","how":"b"},
            "question":{"id":"s 1","kind":"question","options":{"B":"non","A":"oui"},"recommended":"A"},
            "gesture":{"id":4,"title":"Pousser","machine":"pc","project":null,"command":"git push","link":"javascript:x"}}}]}""".replace("\n", ""))
        val r = api.chat("q", false, false) {}
        assertEquals(Decision(3, "Relancer", "d", Decision.How.TOUCH), r.decision)
        assertEquals(Question("s 1", listOf(Question.Option("A", "oui", true), Question.Option("B", "non", false))), r.question)
        assertEquals(Gesture(4, "Pousser", "pc", "git push", ""), r.gesture)
    }

    @Test fun `an unknown way to approve is the strictest, a permission is not a question`() {
        stream("done" to """{"messages":[{"role":"assistant","content":"x","meta":{"approval":{"id":3,"how":"z"},"question":{"id":"s","kind":"permission","options":{"A":"oui"}}}}]}""")
        val r = api.chat("q", false, false) {}
        assertEquals(Decision.How.ASSISTANT_ONLY, r.decision?.how)
        assertNull(r.question)
    }

    @Test fun `what it waits for`() {
        val now = 1000L
        a.on("/api/approvals", """{"approvals":[{"read_channel":"web","read_at":990}],"held":[]}""")
        assertEquals(Waits.ANSWER, api.pending(now).waits)
        a.on("/api/approvals", """{"approvals":[{"read_channel":"web","read_at":900},{"read_channel":null,"read_at":null}],"held":[{"id":2,"summary":"Noter\nà 10 h","hold_until":1008},{"id":1,"summary":"x","hold_until":999}]}""")
        assertEquals(AssistantApi.Pending(Waits.STOP, listOf(Held(2, "Noter", 1008))), api.pending(now))
        a.on("/api/approvals", """{"approvals":[],"held":[]}""")
        assertEquals(Waits.NOTHING, api.pending(now).waits)
    }

    @Test fun `answers given with a touch`() {
        a.on("/api/approvals/3/approve", """{"message":"Fait.\nDétail"}""")
        a.on("/api/approvals/3/reject", """{"message":"Refusé."}""")
        a.on("/api/agents/s/s%201/reply", "{}"); a.on("/api/agents/s/s 1/reply", "{}")
        a.on("/api/gestures/4/done", "{}")
        a.on("/api/talia/stop", """{"stopped":[1],"gone":[],"say":"Annulé."}""")
        assertEquals("Fait.", api.decide(3, true))
        assertEquals("Refusé.", api.decide(3, false))
        api.answer("s 1", "A"); api.close(4, true)
        assertEquals("Annulé.", api.stop())
        a.on("/api/talia/stop", """{"stopped":[],"gone":[],"say":"Rien."}""")
        assertEquals("", api.stop())
        assertTrue(a.asked.all { it.method == "POST" && it.headers["x-talixio"] == "1" })
    }

    @Test fun `the session never follows a redirect`() {
        a.on("/api/talia/todo", "", 302, headers = listOf("Location" to a.address + "/elsewhere"))
        assertEquals(302, assertFailsWith<Refused> { api.waiting() }.code)
        assertEquals(1, a.asked.size)
    }

    @Test fun `the small things around`() {
        a.on("/api/talia/todo", """{"items":[{},{}]}""")
        a.on("/api/talia/app", """{"available":true,"version":"1.300.0"}""")
        a.on("/api/logout", "{}")
        assertEquals(2, api.waiting())
        assertEquals(AssistantApi.Offer(true, "1.300.0"), api.offer())
        api.signOut()
        assertTrue(!Refused(500, "x").signedOut)
    }
}
