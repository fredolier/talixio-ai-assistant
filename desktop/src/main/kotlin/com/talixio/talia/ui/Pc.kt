package com.talixio.talia.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.platform.Typeface
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.talixio.talia.R
import java.util.Locale
import org.jetbrains.skia.Data
import org.jetbrains.skia.FontMgr
import org.jetbrains.skia.FontVariation
import org.json.JSONArray
import org.json.JSONObject

// What the shared screens (android/screens) ask of the device they are on; the phone's: android/app, Phone.kt.

/** The words and the colours by the numbers of R (buildSrc, Words), in the PC's language. */
object Words {
    private val french get() = Locale.getDefault().language == "fr"
    private val all by lazy { JSONObject(Words::class.java.getResource("/words-${if (french) "fr" else "en"}.json")!!.readText()) }
    private val colors by lazy { list("color").map { s -> (s as String).removePrefix("#").let { Color((if (it.length == 6) "ff$it" else it).toLong(16)) } } }
    private fun list(kind: String): JSONArray = all.getJSONArray(kind)

    fun text(id: Int, vararg with: Any): String = list("string").getString(id).let { if (with.isEmpty()) it else it.format(*with) }
    fun counted(id: Int, n: Int, vararg with: Any): String {
        val forms = list("plurals").getJSONObject(id)
        return forms.optString(if (if (french) n < 2 else n == 1) "one" else "other").ifEmpty { forms.getString("other") }.format(*with)
    }
    fun several(id: Int): Array<String> = list("array").getJSONArray(id).map { it as String }.toTypedArray()
    fun color(id: Int): Color = colors[id]
}

@Composable fun stringResource(id: Int, vararg with: Any): String = Words.text(id, *with)
@Composable fun pluralStringResource(id: Int, n: Int, vararg with: Any): String = Words.counted(id, n, *with)
@Composable fun stringArrayResource(id: Int): Array<String> = Words.several(id)
@Composable fun colorResource(id: Int): Color = Words.color(id)

/** The same letters at each weight: one file holds them all. */
fun geist(w: FontWeight): FontFamily = weights.getOrPut(w) { FontFamily(Typeface(letters.makeClone(FontVariation("wght", w.weight.toFloat())), "geist-${w.weight}")) }
private val weights = HashMap<FontWeight, FontFamily>()
private val letters by lazy { FontMgr.default.makeFromData(Data.makeFromBytes(Words::class.java.getResource("/geist.ttf")!!.readBytes()))!! }

private const val MINUTE = 60L
private const val HOUR = 60 * MINUTE
private const val DAY = 24 * HOUR

/** « 5 minutes ago »; empty when not known. [at]: in seconds. */
fun age(at: Long): String {
    if (at <= 0) return ""
    val s = System.currentTimeMillis() / 1000 - at
    fun ago(id: Int, unit: Long) = (s / unit).toInt().let { Words.counted(id, it, it) }
    return when { s < MINUTE -> Words.text(R.string.ago_now); s < HOUR -> ago(R.plurals.ago_minutes, MINUTE); s < DAY -> ago(R.plurals.ago_hours, HOUR); else -> ago(R.plurals.ago_days, DAY) }
}

@Composable
fun WholeWindow(onClose: () -> Unit, content: @Composable () -> Unit) =
    Dialog(onClose, DialogProperties(usePlatformDefaultWidth = false)) { Box(Modifier.fillMaxSize().background(Ink.background)) { content() } }
