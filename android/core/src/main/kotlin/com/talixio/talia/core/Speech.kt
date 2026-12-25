package com.talixio.talia.core

/** The part of an answer that is said: before a line holding only « --- », without Markdown, links nor code. */
object Speech {
    private const val MAX_CHARS = 1200
    private val CUT = Regex("""\n\s*-{3,}\s*(?:\n|$)""")

    fun head(text: String): String = CUT.split(text, 2)[0]
    fun rest(text: String): String = CUT.split(text, 2).getOrElse(1) { "" }
    fun isCut(text: String): Boolean = CUT.containsMatchIn(text)

    fun spoken(text: String): String = head(text)
        .replace(Regex("```[\\s\\S]*?```"), " ").replace(Regex("""!\[[^\]]*]\([^)]*\)"""), " ").replace(Regex("""\[([^\]]+)]\([^)]*\)"""), "$1")
        .replace(Regex("[*_`#>|]+"), " ").replace(Regex("\\s+"), " ").trim().take(MAX_CHARS)
}

/**
 * Talia speaks as the answer is written: each sentence of the spoken part is given once it is complete. At the end, what
 * was not said yet of the final answer; an answer rewritten on the way (another model took over) is not said twice.
 */
class SentenceFeeder {
    private val raw = StringBuilder()
    private var done = 0
    private var said = ""
    private var cut = false

    /** The new words to say after this piece of the answer; empty most of the time. */
    fun feed(piece: String): String {
        if (cut) return ""
        raw.append(piece)
        val text = raw.toString()
        // « --- » is known to be the line that cuts once something follows it
        cut = Regex("""\n\s*-{3,}\s*\n""").containsMatchIn(text)
        val head = Speech.head(text)
        if (Regex("```").findAll(head).count() % 2 == 1) return "" // inside a code block: wait for its end
        val rest = Speech.spoken(head).drop(done)
        val now = if (cut) rest else END.findAll(rest).lastOrNull()?.let { rest.substring(0, it.range.first + 1) } ?: ""
        done += now.length
        return keep(now.trim())
    }

    /** These words were not said after all (the phone is locked): [finish] gives them back. */
    fun forget(words: String) { said = said.removeSuffix(words).trim() }

    fun finish(answer: String): String {
        val whole = Speech.spoken(answer)
        return when {
            said.isEmpty() -> keep(whole)
            whole.startsWith(said) -> keep(whole.drop(said.length).trim())
            else -> ""
        }
    }

    private fun keep(words: String): String {
        if (words.isNotEmpty()) said = "$said $words".trim()
        return words
    }

    private companion object { val END = Regex("""[.!?…](?=\s)""") }
}
