package com.talixio.talia.core

import com.talixio.talia.core.AssistantAddress.State
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertFailsWith
import kotlin.test.assertNull
import kotlin.test.assertTrue

class PairingTest {
    private val code = "abcDEF_-0123456789abcDEF_-0123456789abcDEFG"

    @Test fun `an address is made regular`() {
        assertEquals("https://assistant.example.com/me", AssistantAddress.tidy(" Assistant.example.com/me/#talia "))
        assertEquals("https://a.example:8443", AssistantAddress.tidy("https://a.example:8443/?x=1"))
    }

    @Test fun `what is no https address is refused`() {
        for (bad in listOf("", "http://a.example", "a b.example", "javascript:alert(1)", "https://", "https://me@evil.example", "https://[bad"))
            assertEquals("", AssistantAddress.tidy(bad), bad)
    }

    @Test fun `the assistant is recognised, the rest is not`() = FakeAssistant().use { a ->
        a.on("/manifest.json", """{"name":"x","talixio":1}""")
        a.on("/other/manifest.json", """{"name":"x"}""")
        a.on("/page/manifest.json", "<html>")
        a.on("/down/manifest.json", "", 502)
        assertEquals(State.ASSISTANT, AssistantAddress.check(a.address).state)
        assertEquals(State.SOMETHING_ELSE, AssistantAddress.check(a.address + "/other").state)
        assertEquals(State.SOMETHING_ELSE, AssistantAddress.check(a.address + "/page").state)
        assertEquals(State.SOMETHING_ELSE, AssistantAddress.check(a.address + "/missing").state)
        assertEquals(State.UNREACHABLE, AssistantAddress.check(a.address + "/down").state)
        assertEquals(State.UNREACHABLE, AssistantAddress.check("http://127.0.0.1:1").state)
    }

    @Test fun `the QR code of the devices page is read`() {
        assertEquals(Pairing.Invitation("https://a.example/me", code), Pairing.scanned("https://a.example/me/#pair=$code"))
    }

    @Test fun `another QR code is not an invitation`() {
        for (other in listOf("https://a.example/#talia/get", "http://a.example/#pair=$code", "https://a.example/#pair=short", "https://a.example/#pair=$code\"><x", "WIFI:S:home;;"))
            assertNull(Pairing.scanned(other), other)
        assertNull(Pairing.invitation(null, code))
        assertNull(Pairing.invitation("https://a.example", null))
    }

    @Test fun `a short code is read however it is typed`() {
        assertEquals("7K4M2P", Pairing.short(" 7k4-m2p "))
        assertEquals("", Pairing.short("7K4M2"))
        assertEquals("", Pairing.short("7K4M2PX"))
    }

    @Test fun `pairing gives the last session`() = FakeAssistant().use { a ->
        a.on("/api/pair", """{"ok":true}""", headers = listOf("Set-Cookie" to "talixio=before; Path=/; HttpOnly", "Set-Cookie" to "talixio=after; Path=/; HttpOnly"))
        assertEquals("talixio=after", AssistantApi.pair(a.address, code, "Talia"))
        val asked = a.asked.single()
        assertEquals("POST", asked.method)
        assertTrue(asked.text.contains(code))
        assertEquals("1", asked.headers["x-talixio"])
        assertNull(asked.headers["cookie"])
    }

    @Test fun `a used code says so in the assistant's words`() = FakeAssistant().use { a ->
        a.on("/api/pair", """{"error":"This code has expired."}""", 401)
        val e = assertFailsWith<Refused> { AssistantApi.pair(a.address, code, "Talia") }
        assertEquals("This code has expired.", e.message)
        assertTrue(e.signedOut)
    }

    @Test fun `versions compare by number`() {
        assertTrue(Versions.newer("1.10.0", "1.9.3"))
        assertTrue(!Versions.newer("1.9.3", "1.9.3"))
        assertTrue(!Versions.newer("1.9.3-test", "1.10.0"))
    }
}
