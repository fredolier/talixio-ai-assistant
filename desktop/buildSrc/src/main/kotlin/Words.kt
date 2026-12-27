import groovy.json.JsonOutput
import java.io.File
import javax.xml.parsers.DocumentBuilderFactory
import org.gradle.api.DefaultTask
import org.gradle.api.GradleException
import org.gradle.api.file.DirectoryProperty
import org.gradle.api.tasks.InputDirectory
import org.gradle.api.tasks.OutputDirectory
import org.gradle.api.tasks.TaskAction
import org.w3c.dom.Element

/**
 * The phone's res/ made readable on a PC: `R`, with the same names as Android's, and one table a language (words-en.json,
 * words-fr.json), in the order of `R`'s numbers.
 */
abstract class Words : DefaultTask() {
    @get:InputDirectory abstract val phone: DirectoryProperty
    @get:InputDirectory abstract val own: DirectoryProperty
    @get:OutputDirectory abstract val into: DirectoryProperty

    private class Read { val texts = LinkedHashMap<String, String>(); val counted = LinkedHashMap<String, Map<String, String>>(); val lists = LinkedHashMap<String, List<String>>(); val colors = LinkedHashMap<String, String>() }

    @TaskAction
    fun write() {
        val res = phone.get().asFile
        val out = into.get().asFile
        out.deleteRecursively()
        val en = Read().also { read(File(res, "values"), it); read(File(own.get().asFile, "values"), it) }
        val fr = Read().also { read(File(res, "values-fr"), it); read(File(own.get().asFile, "values-fr"), it) }
        val unknown = (fr.texts.keys - en.texts.keys) + (fr.counted.keys - en.counted.keys) + (fr.lists.keys - en.lists.keys)
        if (unknown.isNotEmpty()) throw GradleException("In French only: $unknown")
        val kotlin = File(out, "kotlin/com/talixio/talia/R.kt").also { it.parentFile.mkdirs() }
        kotlin.writeText("package com.talixio.talia\n\n@Suppress(\"ConstPropertyName\", \"ClassName\")\nobject R {\n" +
            listOf("string" to en.texts.keys, "plurals" to en.counted.keys, "array" to en.lists.keys, "color" to en.colors.keys).joinToString("") { (kind, names) ->
                "    object $kind {\n" + names.withIndex().joinToString("") { (i, n) -> "        const val $n = $i\n" } + "    }\n"
            } + "}\n")
        val files = File(out, "resources").also { it.mkdirs() }
        for ((language, its) in listOf("en" to en, "fr" to fr)) File(files, "words-$language.json").writeText(JsonOutput.toJson(mapOf(
            "string" to en.texts.map { (n, t) -> its.texts[n] ?: t },
            "plurals" to en.counted.map { (n, t) -> its.counted[n] ?: t },
            "array" to en.lists.map { (n, t) -> its.lists[n] ?: t },
            "color" to en.colors.values)))
        File(res, "font/geist.ttf").copyTo(File(files, "geist.ttf"))
    }

    private fun read(folder: File, to: Read) {
        for (f in folder.listFiles { f -> f.extension == "xml" }.orEmpty().sorted()) {
            val all = DocumentBuilderFactory.newInstance().newDocumentBuilder().parse(f).documentElement.childNodes
            for (e in (0 until all.length).map(all::item).filterIsInstance<Element>()) {
                val name = e.getAttribute("name")
                val items = e.getElementsByTagName("item").let { l -> (0 until l.length).map { l.item(it) as Element } }
                when (e.tagName) {
                    "string" -> to.texts[name] = plain(e.textContent)
                    "plurals" -> to.counted[name] = items.associate { it.getAttribute("quantity") to plain(it.textContent) }
                    "string-array" -> to.lists[name] = items.map { plain(it.textContent) }
                    "color" -> to.colors[name] = e.textContent.trim()
                }
            }
        }
    }

    /** Android's own escapes undone. */
    private fun plain(s: String) = s.trim().replace(Regex("\\s*\n\\s*"), " ").replace("\\n", "\n").replace("\\'", "'").replace("\\\"", "\"")
}
