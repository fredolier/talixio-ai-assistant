package com.talixio.talia.core

import java.io.IOException
import java.io.Reader
import java.net.HttpURLConnection
import java.net.URI
import java.net.URISyntaxException
import java.net.URL
import org.json.JSONException
import org.json.JSONObject

/** The address of the assistant: what a person typed made regular, and what is found there. */
object AssistantAddress {
    enum class State { ASSISTANT, SOMETHING_ELSE, UNREACHABLE }

    /** [address]: where the assistant answered, a redirect followed. */
    data class Found(val state: State, val address: String)

    private const val MANIFEST = "/manifest.json"
    private const val MARK = "talixio" // web/public/manifest.json
    private const val WAIT_MS = 10_000
    private const val MAX_CHARS = 200_000

    /** « assistant.example.com/me/#talia » → « https://assistant.example.com/me »; empty when it is no https address. */
    fun tidy(typed: String): String {
        val t = typed.trim()
        if (t.isEmpty() || t.any { it.isWhitespace() }) return ""
        val u = try { URI(if (t.contains("://")) t else "https://$t") } catch (e: URISyntaxException) { return "" }
        val host = u.host?.lowercase()
        if (u.scheme?.lowercase() != "https" || host.isNullOrEmpty() || u.rawUserInfo != null) return ""
        return "https://" + host + (if (u.port > 0) ":" + u.port else "") + (u.rawPath ?: "").trimEnd('/')
    }

    /** Asks the address whether it is a Talixio assistant; nothing of the person's is sent. */
    fun check(address: String): Found {
        val http = try { URL(address + MANIFEST).openConnection() as HttpURLConnection } catch (e: IOException) { return Found(State.UNREACHABLE, address) }
        try {
            http.connectTimeout = WAIT_MS
            http.readTimeout = WAIT_MS
            val code = http.responseCode
            if (code >= 500) return Found(State.UNREACHABLE, address)
            if (code != 200) return Found(State.SOMETHING_ELSE, address)
            val body = http.inputStream.bufferedReader().use { read(it) }
            if (!JSONObject(body).has(MARK)) return Found(State.SOMETHING_ELSE, address)
            return Found(State.ASSISTANT, tidy(http.url.toString().substringBefore('?').removeSuffix(MANIFEST)).ifEmpty { address })
        } catch (e: IOException) {
            return Found(State.UNREACHABLE, address)
        } catch (e: JSONException) {
            return Found(State.SOMETHING_ELSE, address)
        } finally { http.disconnect() }
    }

    private fun read(r: Reader): String {
        val into = CharArray(MAX_CHARS)
        var n = 0
        while (n < into.size) { val got = r.read(into, n, into.size - n); if (got < 0) break; n += got }
        return String(into, 0, n)
    }
}
