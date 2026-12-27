package com.talixio.talia.core

import org.json.JSONArray
import org.json.JSONObject

/** A request to approve, as its card shows it (Approvals::card). */
data class Decision(val id: Int, val what: String, val detail: String, val how: How) {
    /** How the « yes » is given: aloud, aloud then touched, or in the whole assistant only. */
    enum class How { VOICE, TOUCH, ASSISTANT_ONLY }
}

/** The question of a working session, answered by one of its options. [seq]: the turn it is for, so that a card left open never answers another one. */
data class Question(val session: String, val options: List<Option>, val seq: Int? = null) {
    data class Option(val key: String, val text: String, val recommended: Boolean)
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
    val options = o.optJSONObject("options") ?: return null
    if (o.optString("kind") != "question" || options.length() == 0) return null // a permission is given on the board
    return Question(o.optString("id"), options.keys().asSequence().toList().sorted().map { Question.Option(it, options.optString(it), it == o.optString("recommended")) }, o.optInt("seq").takeIf { o.has("seq") })
}

internal fun gesture(o: JSONObject) = Gesture(o.getInt("id"), o.optString("title"), listOf(o.text("machine"), o.text("project")).filter { it.isNotEmpty() }.joinToString(" · "),
    o.text("command"), o.text("link").takeIf { Regex("(?i)https?://.*").matches(it) } ?: "")

/** optString gives « null » for a JSON null. */
internal fun JSONObject.text(key: String): String = if (isNull(key)) "" else optString(key)
