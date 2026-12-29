package com.talixio.talia

import com.sun.jna.Function
import com.sun.jna.Memory
import com.sun.jna.Pointer
import com.sun.jna.ptr.PointerByReference
import java.awt.Desktop
import java.io.File
import java.io.IOException
import java.net.URI
import java.net.URISyntaxException
import java.nio.file.FileVisitResult
import java.nio.file.Files
import java.nio.file.LinkOption
import java.nio.file.Path
import java.nio.file.SimpleFileVisitor
import java.nio.file.attribute.BasicFileAttributes
import java.text.Normalizer
import org.json.JSONArray
import org.json.JSONObject

/** What the gestures touch on the PC; replaced in the tests. */
interface Hands {
    /** Where files are looked for: Documents and the Desktop, wherever Windows keeps them. */
    fun folders(): List<File>
    fun open(file: File)
    fun press(key: Int)
    fun lock(): Boolean
}

/**
 * What the assistant may ask of this PC, and nothing else (1.330.0): show one of its pages, a public web address or a document of
 * the person, the sound, the lock. The list is here, on the PC: an assistant that asks for something else is refused, whoever
 * speaks through it. No command, no program, no script, nothing typed, nothing deleted.
 */
class Gestures(private val address: () -> String, private val browse: (String) -> Unit, private val hands: Hands) {
    /** What was asked, for the person's eyes: [words] and what it was about. */
    class Done(val words: Int, val about: String = "")
    class Answer(val state: String, val names: List<String> = emptyList(), val done: Done? = null) {
        fun told(id: Int): JSONObject = JSONObject().put("id", id).put("state", state).put("names", JSONArray(names))
    }

    fun carry(order: JSONObject): Answer = try {
        when (order.optString("do")) {
            "show" -> show(order.optString("page"))
            "web" -> web(order.optString("address"))
            "file" -> file(order.optString("name"))
            "sound" -> sound(order.optString("way"))
            "lock" -> if (hands.lock()) Answer(DONE, done = Done(R.string.did_lock)) else Answer(FAILED)
            else -> Answer(REFUSED)
        }
    } catch (e: IOException) { failed(e) } catch (e: RuntimeException) { failed(e) } catch (e: UnsatisfiedLinkError) { failed(e) }

    /** The kind of error only: its message could hold a file's name. */
    private fun failed(e: Throwable): Answer { Log.say("gesture: ${e.javaClass.simpleName}"); return Answer(FAILED) }

    private fun show(page: String): Answer {
        if (!PAGE.matches(page)) return Answer(REFUSED)
        browse("${address()}/#$page")
        return Answer(DONE, done = Done(R.string.did_show))
    }

    private fun web(link: String): Answer {
        val host = WEB.matchEntire(link)?.groupValues?.get(1)
        if (host == null || link.length > LONGEST_LINK || INSIDE.containsMatchIn(host) || !written(link)) return Answer(REFUSED)
        browse(link)
        return Answer(DONE, done = Done(R.string.did_open, host))
    }

    /** Written as an address must be: the browser is asked with a URI, which refuses the rest. */
    private fun written(link: String) = try { URI(link); true } catch (e: URISyntaxException) { false }

    private fun sound(way: String): Answer {
        val (key, times) = when (way) { "louder" -> LOUDER to STEPS; "quieter" -> QUIETER to STEPS; "mute" -> MUTE to 1; else -> return Answer(REFUSED) }
        repeat(times) { hands.press(key) }
        return Answer(DONE, done = Done(R.string.did_sound))
    }

    /** One file fits: it opens. Several: their names go back, and the person chooses. */
    private fun file(name: String): Answer {
        val words = words(name)
        if (words.isEmpty() || name.length > LONGEST_NAME) return Answer(REFUSED)
        val fits = hands.folders().flatMap { look(it, words) }.sortedByDescending { it.lastModified() }.distinctBy { it.name.lowercase() }
        val exact = fits.filter { it.name.equals(name.trim(), ignoreCase = true) }.ifEmpty { fits.filter { words(it.nameWithoutExtension) == words } }
        val one = exact.singleOrNull() ?: fits.singleOrNull()
        if (one != null) { hands.open(one); return Answer(DONE, done = Done(R.string.did_open, one.name)) }
        return if (fits.isEmpty()) Answer("missing") else Answer("several", exact.ifEmpty { fits }.take(MOST_NAMES).map { it.name })
    }

    private fun look(root: File, words: List<String>): List<File> {
        val found = mutableListOf<File>()
        if (!root.isDirectory) return found
        val inside = root.toPath().toRealPath()
        val end = System.nanoTime() + LOOK_NS
        Files.walkFileTree(inside, emptySet(), DEPTH, object : SimpleFileVisitor<Path>() {
            // a folder that leads elsewhere (a link, a junction) is not entered
            override fun preVisitDirectory(dir: Path, a: BasicFileAttributes) =
                if (a.isOther || dir.toRealPath() != dir.toRealPath(LinkOption.NOFOLLOW_LINKS) || dir != inside && dir.fileName.toString().startsWith(".")) FileVisitResult.SKIP_SUBTREE else FileVisitResult.CONTINUE
            override fun visitFile(f: Path, a: BasicFileAttributes): FileVisitResult {
                val name = f.fileName.toString()
                if (a.isRegularFile && !name.startsWith("~$") && name.substringAfterLast('.', "").lowercase() in OPENS && words(name).let { of -> words.all { w -> of.any { it.startsWith(w) } } }) found += f.toFile()
                return if (System.nanoTime() > end) FileVisitResult.TERMINATE else FileVisitResult.CONTINUE
            }
            override fun visitFileFailed(f: Path, e: IOException) = FileVisitResult.CONTINUE
            override fun postVisitDirectory(dir: Path, e: IOException?) = FileVisitResult.CONTINUE
        })
        return found
    }

    companion object {
        const val DONE = "done"
        const val REFUSED = "refused"
        const val FAILED = "failed"
        /** The assistant's own pages, a document of its library, one of its apps: nothing that acts by being opened. */
        private val PAGE = Regex("chat|home|board|library|tasks|mail|people|projects|apps|agents|notifications|activity|settings|(?:file|apps)/[1-9]\\d{0,9}")
        /** https and a site's name: no other scheme, no number for a machine, no « name@ » in front that would hide where it goes. */
        private val WEB = Regex("https://((?:[A-Za-z0-9-]+\\.)+[A-Za-z][A-Za-z0-9-]+)(?::\\d{1,5})?(?:[/?#][\\x21-\\x7e]*)?")
        private val INSIDE = Regex("\\.(?:local|lan|home|internal|arpa)$", RegexOption.IGNORE_CASE)
        /** Documents only: no program, script, shortcut or web page, and no Office file that carries macros (.xlsm, .doc, .xls…). */
        val OPENS = setOf("pdf", "docx", "xlsx", "pptx", "odt", "ods", "odp", "txt", "png", "jpg", "jpeg", "gif", "webp")
        const val MOST_NAMES = 5
        private const val LONGEST_LINK = 2000
        private const val LONGEST_NAME = 120
        private const val DEPTH = 8
        private const val LOOK_NS = 2_500_000_000L // for each folder: the assistant waits eight seconds
        private const val STEPS = 5 // two points of a hundred each
        // winuser.h
        const val MUTE = 0xAD
        const val QUIETER = 0xAE
        const val LOUDER = 0xAF

        private fun words(s: String) = Normalizer.normalize(s, Normalizer.Form.NFD).replace(Regex("\\p{M}+"), "").lowercase().split(Regex("[^\\p{L}\\p{N}]+")).filter { it.isNotEmpty() }
    }
}

/** Windows itself. */
object WindowsHands : Hands {
    override fun folders() = listOf(DOCUMENTS, DESKTOP).mapNotNull(::known).distinct()
    override fun open(file: File) = Desktop.getDesktop().open(file)
    override fun press(key: Int) {
        val press = Function.getFunction("user32", "keybd_event")
        press.invokeVoid(arrayOf(key.toByte(), 0.toByte(), EXTENDED, Pointer.NULL))
        press.invokeVoid(arrayOf(key.toByte(), 0.toByte(), EXTENDED or UP, Pointer.NULL))
    }
    override fun lock() = Function.getFunction("user32", "LockWorkStation").invokeInt(emptyArray()) != 0

    /** Where Windows keeps a folder of the person: OneDrive may have moved it. */
    private fun known(id: ByteArray): File? {
        if (!onWindows) return null
        val at = PointerByReference()
        val said = Function.getFunction("shell32", "SHGetKnownFolderPath").invokeInt(arrayOf(Memory(id.size.toLong()).apply { write(0, id, 0, id.size) }, 0, Pointer.NULL, at))
        try { return if (said == 0) File(at.value.getWideString(0)) else null }
        finally { Function.getFunction("ole32", "CoTaskMemFree").invokeVoid(arrayOf(at.value)) }
    }

    /** A GUID as Windows holds it: its first three parts from the lowest byte. */
    internal fun guid(text: String): ByteArray {
        val (a, b, c, d, e) = text.split('-').map { p -> p.chunked(2).map { it.toInt(16).toByte() } }
        return (a.reversed() + b.reversed() + c.reversed() + d + e).toByteArray()
    }
    private val DOCUMENTS = guid("FDD39AD0-238F-46AF-ADB4-6C85480369C7") // FOLDERID_Documents
    private val DESKTOP = guid("B4BFCC3A-DB2C-424C-B029-7FE99A87C641") // FOLDERID_Desktop
    private const val EXTENDED = 1 // KEYEVENTF_EXTENDEDKEY
    private const val UP = 2 // KEYEVENTF_KEYUP
}
