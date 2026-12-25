package com.talixio.talia.core

/** How a phone is given its assistant: the QR code another device shows, or the short code written under it. */
object Pairing {
    /** [address] of the assistant, and the one-use [code] (src/Web/Devices.php). */
    data class Invitation(val address: String, val code: String)

    private const val MARK = "#pair="
    private val LONG_CODE = Regex("[A-Za-z0-9_-]{20,200}")
    private val NOT_IN_SHORT = Regex("[^A-Z0-9]")
    const val SHORT_LENGTH = 6 // Devices::SHORT_LENGTH

    /** What the camera read; null when it is not an assistant's pairing code. */
    fun scanned(text: String): Invitation? {
        val at = text.indexOf(MARK)
        return if (at < 0) null else invitation(text.substring(0, at), text.substring(at + MARK.length))
    }

    /** An address and a code that came together (the QR code, or the link of the page opened on this phone). */
    fun invitation(address: String?, code: String?): Invitation? {
        val a = AssistantAddress.tidy(address ?: "")
        return if (a.isEmpty() || code == null || !LONG_CODE.matches(code)) null else Invitation(a, code)
    }

    /** « 7k4 m2p » → « 7K4M2P »; empty when characters are missing or too many. */
    fun short(typed: String): String = typed.uppercase().replace(NOT_IN_SHORT, "").let { if (it.length == SHORT_LENGTH) it else "" }
}
