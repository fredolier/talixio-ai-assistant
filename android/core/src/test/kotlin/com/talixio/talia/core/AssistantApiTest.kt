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

    @Test fun `a file goes whole, and its name cannot add a line to the form`() {
        a.on("/api/files", """{"file":{"id":12}}""")
        val bytes = ByteArray(300_000) { it.toByte() }
        assertEquals(12, api.upload("été \"1\"\r\nX: y.png", "image/png\r\nX: y", bytes))
        val q = a.asked.single()
        val head = q.text.substringBefore("\r\n\r\n").lines()
        assertEquals(listOf("Content-Disposition: form-data; name=\"file\"; filename=\"été _1___X: y.png\"", "Content-Type: application/octet-stream"), head.drop(1))
        val from = head.joinToString("\r\n").toByteArray().size + 4
        assertTrue(bytes.contentEquals(q.body.copyOfRange(from, from + bytes.size)))
        a.on("/api/files", """{"error":"File too large."}""", 400)
        assertEquals("File too large.", assertFailsWith<Refused> { api.upload("a", "", bytes) }.message)
    }

    @Test fun `the files go with the message, and only then`() {
        a.on("/api/chat", """{"messages":[]}""")
        api.chat("q", false, false, files = listOf(3, 4)) {}; api.chat("q", false, false) {}
        assertEquals(listOf("[3,4]", ""), a.asked.map { org.json.JSONObject(it.text).optString("files") })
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

    @Test fun `what is open on the screen goes with the sentence, and only then`() {
        a.on("/api/chat", """{"messages":[]}""")
        api.chat("q", false, false, about = "question:s:1") {}; api.chat("q", false, false) {}
        assertEquals(listOf("question:s:1", ""), a.asked.map { org.json.JSONObject(it.text).optString("about") })
    }

    @Test fun `an answer's card says what it is about, as the list does`() {
        val question = """{"id":"s:1","kind":"question","options":{"A":"oui"}}"""
        a.on("/api/chat", """{"messages":[{"role":"assistant","content":"x","meta":{"question":$question}}]}""")
        assertEquals("question:s:1", Todo.key(api.chat("q", false, false) {}))
        assertEquals("question:s:1", Todo.of(org.json.JSONObject("""{"kind":"question","question":$question}""")).key)
        assertEquals("approval:3", Todo.key(Reply("", decision = Decision(3, "x", "", Decision.How.TOUCH))))
        assertEquals("approval:4", Todo.key(Reply("", confirm = 4)))
        assertEquals("gesture:5", Todo.key(Reply("", gesture = Gesture(5, "Pousser", "pc", "git push", ""))))
        assertEquals(null, Todo.key(Reply("")))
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

    @Test fun `a form of several questions, answered in one message`() {
        stream("done" to """{"messages":[{"role":"assistant","content":"x","meta":{"question":{"id":"s 1","seq":5,"kind":"question","options":[],"recommended":null,
            "form":[{"ask":"Nom ?","many":false,"options":[],"recommended":[]},{"ask":"Garder ?","many":true,"options":{"A":"images","B":"sons"},"recommended":["B"]}]}}}]}""".replace("\n", ""))
        val q = api.chat("q", false, false) {}.question!!
        assertEquals(listOf(Ask("Nom ?", false, emptyList()), Ask("Garder ?", true, listOf(Question.Option("A", "images", false), Question.Option("B", "sons", true)))), q.form)
        assertEquals(listOf(false, true, true), listOf(Filled(emptyList()).answers(q.form[0]), Filled(emptyList(), "x").answers(q.form[0]), Filled(emptyList()).answers(q.form[1])))
        a.on("/api/agents/s/s 1/form", "{}"); a.on("/api/agents/s/s%201/form", "{}")
        api.fill(q, listOf(Filled(emptyList(), " Cartable "), Filled(listOf("A", "B"))))
        val sent = org.json.JSONObject(a.asked.last().text)
        assertEquals(5, sent.getInt("seq"))
        assertEquals("Cartable", sent.getJSONArray("answers").getJSONObject(0).getString("text"))
        assertEquals("[\"A\",\"B\"]", sent.getJSONArray("answers").getJSONObject(1).getJSONArray("keys").toString())
    }

    @Test fun `things to look at, each with its own answer`() {
        a.on("/api/talia/todo", """{"items":[{"kind":"question","at":1,"question":{"id":"s","seq":2,"kind":"question","options":[],"form":[{"ask":"Ça va ?","many":false,"options":[],"recommended":[],
            "shows":[{"file":9,"name":"accueil","look":"image","text":"","v":"a1"},{"file":8,"name":"mail","look":"text","text":"Bonjour"},{"file":7,"name":"x","look":"newer","text":""}]}]}}]}""")
        val q = api.todo().single().card.question!!
        val ask = q.form.single()
        assertEquals(listOf(Show.Look.PICTURE, Show.Look.TEXT, Show.Look.ELSEWHERE), ask.shows.map { it.look })
        assertEquals("Bonjour", ask.shows[1].text); assertEquals("a1", ask.shows[0].content)
        val fine = Mark(true)
        assertEquals(listOf(false, false, false, true), listOf(listOf(fine), List(3) { Mark() }, listOf(fine, fine, Mark(false, " ")), listOf(fine, fine, Mark(false, "plus grand"))).map { Filled(emptyList(), marks = it).answers(ask) })
        a.on("/api/agents/s/s/form", "{}")
        api.fill(q, listOf(Filled(emptyList(), marks = listOf(Mark(true, "oublié"), Mark(false, " plus grand ")))))
        val marks = org.json.JSONObject(a.asked.last().text).getJSONArray("answers").getJSONObject(0).getJSONArray("marks")
        assertEquals(listOf(true, "", false, "plus grand"), listOf(marks.getJSONObject(0).getBoolean("ok"), marks.getJSONObject(0).getString("text"), marks.getJSONObject(1).getBoolean("ok"), marks.getJSONObject(1).getString("text")))
        a.onFile("/api/files/9", "image/png", byteArrayOf(1, 2, 3))
        assertEquals(listOf<Byte>(1, 2, 3), api.file(9).toList())
    }

    @Test fun `what a question is about, its points, and all of it read apart`() {
        a.on("/api/talia/todo", """{"items":[{"kind":"question","at":1,"question":{"id":"s","seq":2,"kind":"question","ask":"Approuves-tu la liste ?","options":[],"form":null,"points":["Moins de pages","Un seul menu"],"see":true,"context":"Le plan est prêt."}}]}""")
        a.on("/api/agents/s/s/material", """{"text":"**17 points**","before":"","files":[{"file":4,"name":"liste","look":"text","text":"1. x","v":"a"}]}""")
        val q = api.todo().single().card.question!!
        assertEquals(listOf("Moins de pages", "Un seul menu") to true, q.points to q.see)
        assertEquals("Le plan est prêt.", q.context)
        assertEquals(Material(listOf(Show(4, "liste", Show.Look.TEXT, "1. x", "a")), "**17 points**", ""), api.material(q.session))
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
        assertEquals(true, api.pending(now).asked, "not said: a yes might decide")
        a.on("/api/approvals", """{"approvals":[],"held":[],"asked":false}""")
        assertEquals(false, api.pending(now).asked)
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
        assertEquals(302, assertFailsWith<Refused> { api.todo() }.code)
        assertEquals(1, a.asked.size)
    }

    @Test fun `the small things around`() {
        a.on("/api/talia/app", """{"available":true,"version":"1.300.0"}""")
        a.on("/api/logout", "{}")
        assertEquals(AssistantApi.Offer(true, "1.300.0"), api.offer())
        api.signOut()
        assertTrue(!Refused(500, "x").signedOut)
    }

    @Test fun `what waits, of every kind, one that is unknown included`() {
        a.on("/api/talia/todo", """{"items":[
            {"kind":"approval","at":5,"approval":{"id":7,"what":"Send the reminder","detail":"To Morel","how":"b"}},
            {"kind":"question","at":6,"question":{"id":"claude-code:q","kind":"question","project":"site","ask":"Keep the field?","say":"site: Keep the field?","options":{"A":"Keep","B":"Remove"},"recommended":"A"}},
            {"kind":"question","at":7,"question":{"id":"claude-code:f","kind":"question","project":"site","ask":"Which town?","say":"x","options":[],"recommended":null}},
            {"kind":"question","at":8,"question":{"id":"claude-code:p","kind":"permission","project":"site","ask":"make deploy","say":"x","options":[]}},
            {"kind":"gesture","at":9,"gesture":{"id":3,"title":"Merge","project":"site","command":"gh pr merge 3"}},
            {"kind":"vote","at":10}]}""")
        val l = api.todo()
        assertEquals(listOf(Todo.Kind.APPROVAL, Todo.Kind.QUESTION, Todo.Kind.QUESTION, Todo.Kind.ELSEWHERE, Todo.Kind.GESTURE, Todo.Kind.ELSEWHERE), l.map { it.kind })
        assertEquals("Send the reminder", l[0].card.decision!!.what)
        assertEquals("Keep the field?" to "site", l[1].title to l[1].place)
        assertEquals("A", l[1].card.question!!.options.single { it.recommended }.key)
        assertEquals("claude-code:f" to null, l[2].session to l[2].card.question)
        assertEquals(null, l[3].card.question)
        assertEquals("gh pr merge 3", l[4].card.gesture!!.command)
        assertEquals(6, l.map { it.key }.toSet().size)
    }

    @Test fun `the objectives, with a progress only when it is known`() {
        a.on("/api/talia/goals", """{"goals":[
            {"id":"session-3","title":"Site","place":"site","state":"working","look":"works","ago":"2 h ago","step":"run 3 of 20","progress":"1 of 2 checks pass","done":1,"of":2,"note":"","facts":[{"what":"make test","look":"done","ago":""}],"can_stop":true},
            {"id":"visibility-v-1","title":"Be known","look":"new look","done":0,"of":0}]}""")
        a.on("/api/talia/goals/session-3/stop", """{"say":"Stopped."}""")
        val (site, known) = api.goals()
        assertEquals(.5f, site.part)
        assertEquals(Goal.Fact("make test", Goal.Look.DONE, ""), site.facts.single())
        assertTrue(site.canStop)
        assertEquals(null, known.part)
        assertEquals(Goal.Look.WORKS, known.look)
        assertTrue(!known.canStop)
        assertEquals("Stopped.", api.stopGoal(site.id))
    }
}
