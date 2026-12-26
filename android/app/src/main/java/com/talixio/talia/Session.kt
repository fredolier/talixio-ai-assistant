package com.talixio.talia

import android.content.Context
import android.os.Build
import android.webkit.CookieManager
import android.webkit.WebStorage
import com.talixio.talia.core.AssistantAddress
import com.talixio.talia.core.AssistantApi
import java.io.IOException

/** The assistant this phone is connected to, and the person's choices. Kept in the app's own files, never backed up. */
class Session(private val c: Context) {
    private val prefs = c.getSharedPreferences("talia", Context.MODE_PRIVATE)

    val address get() = prefs.getString(ADDRESS, "") ?: ""
    private val cookie get() = prefs.getString(COOKIE, "") ?: ""
    val paired get() = address.isNotEmpty() && cookie.isNotEmpty()
    /** The address and its session read together: one connection's session never goes to another's address. */
    val api get() = prefs.all.let { AssistantApi(it[ADDRESS] as? String ?: "", it[COOKIE] as? String ?: "", agent(c)) }

    /** To another assistant, what was known of the one before goes. */
    fun pair(address: String, cookie: String) = prefs.edit().apply { if (address != this@Session.address) KNOWN.forEach(::remove) }.putString(ADDRESS, address).putString(COOKIE, cookie).apply()
    /** Signed out: the address stays, only a new code is asked for. */
    fun forget() = prefs.edit().remove(COOKIE).apply { KNOWN.forEach(::remove) }.apply()

    var aloud by Choice("aloud", true)
    var sounds by Choice("sounds", true)
    /** Talia listens again by itself when it waits for an answer. */
    var again by Choice("again", true)
    var quick by Choice("quick", false)
    var wake by Choice("wake", false)
    var overlayAsked by Choice("overlay_asked", false)
    /** A notification when something new waits. */
    var tell by Choice("tell", true)

    /** What was waiting at the last look: how many, and which the person was told of or saw. */
    var waiting get() = prefs.getInt("waiting", 0); set(n) = prefs.edit().putInt("waiting", n).apply()
    var told: Set<String> get() = prefs.getStringSet("told", emptySet())!!; set(keys) = prefs.edit().putStringSet("told", keys).apply()
    /** The recording whose summary is awaited or not read yet, 0 when none. */
    var summary get() = prefs.getInt("summary", 0); set(file) = prefs.edit().putInt("summary", file).remove("summary_told").apply()
    var summaryTold by Choice("summary_told", false)

    private inner class Choice(private val key: String, private val usual: Boolean) {
        operator fun getValue(s: Session, p: kotlin.reflect.KProperty<*>) = prefs.getBoolean(key, usual)
        operator fun setValue(s: Session, p: kotlin.reflect.KProperty<*>, on: Boolean) = prefs.edit().putBoolean(key, on).apply()
    }

    /**
     * The app before this one showed the assistant's page and was signed in like a browser: its session is taken over
     * once, so that nobody has to connect again after the update.
     */
    fun adoptEarlier() {
        if (prefs.contains(ADDRESS)) return
        val before = c.getSharedPreferences(EARLIER, Context.MODE_PRIVATE).getString("origin", "") ?: ""
        val at = AssistantAddress.tidy(before.ifEmpty { written() })
        if (at.isEmpty()) return
        val signedIn = if (before.isEmpty()) null else CookieManager.getInstance().getCookie("$at/")
        prefs.edit().putString(ADDRESS, at).putString(COOKIE, signedIn ?: "")
            .putBoolean("wake", c.getSharedPreferences(WakeService.PREFS, Context.MODE_PRIVATE).getBoolean("wake", false)).apply()
        if (before.isEmpty()) return
        CookieManager.getInstance().removeAllCookies(null)
        CookieManager.getInstance().flush()
        WebStorage.getInstance().deleteAllData()
        c.getSharedPreferences(EARLIER, Context.MODE_PRIVATE).edit().clear().apply()
    }

    /** The address of the assistant this app was downloaded from (ApkSigner::ADDRESS); empty for a build that carries none. */
    private fun written(): String = try { c.assets.open(WRITTEN).bufferedReader().use { it.readText() } } catch (e: IOException) { "" }

    companion object {
        private const val ADDRESS = "address"
        private const val COOKIE = "cookie"
        private const val EARLIER = "MainActivity"
        /** What this device keeps of the assistant itself. */
        private val KNOWN = listOf("waiting", "told", "summary", "summary_told")
        private const val WRITTEN = "assistant.txt"

        fun version(c: Context): String = c.packageManager.getPackageInfo(c.packageName, 0).versionName ?: ""
        /** How the assistant names this device in its list (Devices::describe). */
        fun agent(c: Context) = "Talia/${version(c)} (Android ${Build.VERSION.RELEASE}; ${Build.MODEL.filter { it.code in ' '.code..'~'.code }})"
    }
}
