package com.talixio.talia.core

import org.json.JSONArray
import org.json.JSONObject

/** A request to approve, as its card shows it (Approvals::card). */
data class Decision(val id: Int, val what: String, val detail: String, val how: How) {
    /** How the « yes » is given: aloud, aloud then touched, or in the whole assistant only. */
    enum class How { VOICE, TOUCH, ASSISTANT_ONLY }
}

/**
 * The question of a working session, answered by one of its options. [seq]: the turn it is for, so that a card left open never
 * answers another one. [form]: every question left, answered together (1.310.0); empty when there is a single one. [points]: the list
 * it is about; [see]: what there is to decide can be read whole ([Material]); [context]: where the work stands and why it asks (1.316.0).
 */
data class Question(val session: String, val options: List<Option>, val seq: Int? = null, val form: List<Ask> = emptyList(), val points: List<String> = emptyList(), val see: Boolean = false, val context: String = "") {
    data class Option(val key: String, val text: String, val recommended: Boolean)
}

/** One question of a form: one choice, or several ([many]), or words when it has no option; or things to look at ([shows]). */
data class Ask(val ask: String, val many: Boolean, val options: List<Question.Option>, val shows: List<Show> = emptyList(), val points: List<String> = emptyList())

/** What there is to decide, as the session sent and wrote it: its files, its message, and the one before when it still counts. */
data class Material(val files: List<Show>, val text: String, val before: String)

/** A mockup or a text to look at: a file of the library, or a short text, read in place. [content] changes when the same file is sent again. */
data class Show(val file: Int, val name: String, val look: Look, val text: String, val content: String) {
    /** [ELSEWHERE]: in the whole assistant's reader. */
    enum class Look { PICTURE, TEXT, ELSEWHERE }
}

/** What is said of one [Show]: it suits the person, or what to change; [ok] is null until they say. */
data class Mark(val ok: Boolean? = null, val text: String = "") { val said get() = ok == true || (ok == false && text.isNotBlank()) }

/** The answer to one [Ask]: what is ticked, and words; or what is said of each thing looked at. */
data class Filled(val keys: List<String>, val text: String = "", val marks: List<Mark> = emptyList()) {
    /** Several boxes may all stay empty: none of them is an answer. */
    fun answers(a: Ask) = if (a.shows.isNotEmpty()) marks.size == a.shows.size && marks.all { it.said } else keys.isNotEmpty() || text.isNotBlank() || a.many
}

/** Something only the person can do; it is shown, never run. */
data class Gesture(val id: Int, val title: String, val where: String, val command: String, val link: String)

/** A « yes » said aloud, held a few seconds: « stop » or the button still cancels it. */
data class Held(val id: Int, val summary: String, val until: Long)

/** The assistant's answer to one sentence (the « done » event of POST /api/chat). */
data class Reply(
    val text: String,
    val confirm: Int? = null,
    val decision: Decision? = null,
    val question: Question? = null,
    val gesture: Gesture? = null,
) {
    companion object {
        fun of(done: JSONObject): Reply {
            val m = objects(done.optJSONArray("messages")).lastOrNull { it.optString("role") == "assistant" } ?: return Reply("")
            val meta = m.optJSONObject("meta") ?: JSONObject()
            return Reply(m.optString("content"), meta.optInt("confirm").takeIf { it > 0 }, meta.optJSONObject("approval")?.let(::decision),
                meta.optJSONObject("question")?.let(::question), meta.optJSONObject("gesture")?.let(::gesture))
        }
    }
}

/** What the assistant is waiting for once its answer is said. */
enum class Waits { NOTHING, ANSWER, STOP }

internal fun objects(a: JSONArray?): List<JSONObject> = (0 until (a?.length() ?: 0)).mapNotNull { a!!.optJSONObject(it) }

internal fun decision(o: JSONObject) = Decision(o.getInt("id"), o.optString("what"), o.optString("detail"), when (o.optString("how")) {
    "a" -> Decision.How.VOICE
    "b" -> Decision.How.TOUCH
    else -> Decision.How.ASSISTANT_ONLY // unknown: the strictest
})

internal fun question(o: JSONObject): Question? {
    if (o.optString("kind") != "question") return null // a permission is given on the board
    val form = objects(o.optJSONArray("form")).map { a ->
        val best = a.optJSONArray("recommended")
        Ask(a.optString("ask"), a.optBoolean("many"), options(a) { k -> (0 until (best?.length() ?: 0)).any { best!!.optString(it) == k } }, objects(a.optJSONArray("shows")).map(::show), strings(a, "points"))
    }
    val options = options(o) { it == o.optString("recommended") }
    val see = o.optBoolean("see")
    if (options.isEmpty() && form.isEmpty() && !see) return null
    return Question(o.optString("id"), options, o.optInt("seq").takeIf { o.has("seq") }, form, strings(o, "points"), see, o.text("context"))
}

internal fun material(o: JSONObject) = Material(objects(o.optJSONArray("files")).map(::show), o.text("text"), o.text("before"))

private fun strings(o: JSONObject, key: String): List<String> = o.optJSONArray(key).let { a -> (0 until (a?.length() ?: 0)).map { a!!.optString(it) } }

private fun show(o: JSONObject) = Show(o.optInt("file"), o.optString("name"), when (o.optString("look")) {
    "image" -> Show.Look.PICTURE
    "text" -> Show.Look.TEXT
    else -> Show.Look.ELSEWHERE
}, o.optString("text"), o.optString("v"))

private fun options(o: JSONObject, best: (String) -> Boolean): List<Question.Option> {
    val all = o.optJSONObject("options") ?: return emptyList()
    return all.keys().asSequence().toList().sorted().map { Question.Option(it, all.optString(it), best(it)) }
}

internal fun gesture(o: JSONObject) = Gesture(o.getInt("id"), o.optString("title"), listOf(o.text("machine"), o.text("project")).filter { it.isNotEmpty() }.joinToString(" · "),
    o.text("command"), o.text("link").takeIf { Regex("(?i)https?://.*").matches(it) } ?: "")

/** optString gives « null » for a JSON null. */
internal fun JSONObject.text(key: String): String = if (isNull(key)) "" else optString(key)
