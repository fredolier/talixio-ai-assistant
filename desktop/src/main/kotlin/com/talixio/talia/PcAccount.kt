package com.talixio.talia

import com.talixio.talia.core.AssistantAddress
import com.talixio.talia.core.AssistantApi
import java.io.File
import java.net.InetAddress
import java.net.URI
import java.net.UnknownHostException
import kotlin.reflect.KProperty
import org.json.JSONException
import org.json.JSONObject

/** The assistant this PC is connected to, and the person's choices: one file in Talia's folder. */
class PcAccount(private val folder: File) : Account {
    private val file = File(folder, "talia.json")
    private var kept = read(file) ?: earlier()

    override val address: String get() = text(ADDRESS).ifEmpty { written() }
    override val paired get() = text(ADDRESS).isNotEmpty() && text(COOKIE).isNotEmpty()
    /** The address and its session read together: one connection's session never goes to another's address. */
    override val api get() = synchronized(this) { AssistantApi(address, text(COOKIE), agent) }
    override val agent = "Talia/${version()} (Windows ${System.getProperty("os.version")}; ${name()})"
    override val version get() = version()

    override var aloud by Choice("aloud", true)
    override var sounds by Choice("sounds", true)
    override var again by Choice("again", true)
    override var quick by Choice("quick", false)
    /** On from the start, as said on the screen that ends the connection: a PC has no hand on it. */
    override var wake by Choice("wake", true)
    /** A notification when something new waits. */
    var tell by Choice("tell", true)
    /** The assistant may ask gestures of this PC (Gestures): the person turns it on here, for this assistant. */
    var acts by Choice(ACTS, false)
    /** The person knows that the closed window leaves Talia near the clock. */
    var toldStays by Choice("told_stays", false)

    override fun pair(address: String, cookie: String) = change { if (address != optString(ADDRESS)) remove(ACTS); put(ADDRESS, address).put(COOKIE, cookie) }
    override fun forget() = change { remove(COOKIE); remove(ACTS) }

    private fun text(key: String) = synchronized(this) { kept.optString(key) }
    private fun change(what: JSONObject.() -> Unit) = synchronized(this) { kept.what(); Folder.write(file, kept.toString(2)) }

    private inner class Choice(private val key: String, private val usual: Boolean) {
        operator fun getValue(a: PcAccount, p: KProperty<*>) = synchronized(a) { kept.optBoolean(key, usual) }
        operator fun setValue(a: PcAccount, p: KProperty<*>, on: Boolean) = change { put(key, on) }
    }

    /** The address of the assistant Talia was downloaded from, left by the installer (installer.iss). */
    private fun written() = File(folder, WRITTEN).takeIf { it.isFile }?.let { AssistantAddress.tidy(it.readText()) } ?: ""

    /** talia-pc, the program before this one, was connected: its session is taken over once, nothing to do again. */
    private fun earlier(): JSONObject {
        val before = JSONObject()
        val cookies = File(folder, "cookies.txt")
        val server = AssistantAddress.tidy(read(File(folder, "config.json"))?.optString("server") ?: "")
        if (server.isEmpty() || !cookies.isFile) return before
        val now = System.currentTimeMillis() / 1000
        val to = URI(server)
        val cookie = cookies.readLines().map { it.removePrefix(HTTP_ONLY).split('\t') }
            .filter { it.size == COLUMNS && goesTo(to, it[HOST], it[PATH]) && (it[EXPIRES].toLongOrNull() ?: 0L).let { at -> at == 0L || at > now } }
            .joinToString("; ") { "${it[NAME]}=${it[NAME + 1]}" }
        if (cookie.isEmpty()) return before
        before.put(ADDRESS, server).put(COOKIE, cookie)
        Folder.write(file, before.toString(2))
        cookies.delete()
        return before
    }

    /** A session goes to the assistant that gave it, not to another this PC was connected to before (RFC 6265, 5.1.3 and 5.1.4). */
    private fun goesTo(server: URI, host: String, path: String): Boolean {
        val under = server.path.trimEnd('/') + "/"
        return host.removePrefix(".").equals(server.host, ignoreCase = true) && (path == under.trimEnd('/') || under.startsWith(path.trimEnd('/') + "/"))
    }

    companion object {
        private const val ADDRESS = "address"
        private const val COOKIE = "cookie"
        private const val ACTS = "acts"
        private const val WRITTEN = "address.txt"
        // a line of Mozilla's cookies.txt
        private const val HTTP_ONLY = "#HttpOnly_"
        private const val COLUMNS = 7
        private const val HOST = 0
        private const val PATH = 2
        private const val EXPIRES = 4
        private const val NAME = 5

        fun version(): String = PcAccount::class.java.getResource("/version.txt")!!.readText().trim()
        private fun read(f: File) = if (!f.isFile) null else try { JSONObject(f.readText()) } catch (e: JSONException) { null }
        private fun name() = (try { InetAddress.getLocalHost().hostName } catch (e: UnknownHostException) { "PC" }).filter { it.code in ' '.code..'~'.code }
    }
}
