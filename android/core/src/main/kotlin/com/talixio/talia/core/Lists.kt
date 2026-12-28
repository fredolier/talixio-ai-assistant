package com.talixio.talia.core

import org.json.JSONObject

/** One thing that waits for the person (GET /api/talia/todo). [card]: what can be answered from here, empty when nothing can. */
data class Todo(val key: String, val kind: Kind, val title: String, val place: String, val at: Long, val card: Reply, val session: String = "") {
    /** [ELSEWHERE]: answered in the whole assistant only, a permission or a kind newer than this app. */
    enum class Kind { APPROVAL, QUESTION, GESTURE, ELSEWHERE }

    companion object {
        private fun approval(id: Int) = "approval:$id"
        private fun gesture(id: Int) = "gesture:$id"
        private fun key(session: String) = "question:$session"
        /** What an answer's card is about, as [key]; null when it has none. */
        fun key(r: Reply): String? = r.question?.let { key(it.session) } ?: (r.decision?.id ?: r.confirm)?.let(::approval) ?: r.gesture?.let { gesture(it.id) }

        fun of(o: JSONObject): Todo {
            val at = o.optLong("at")
            o.optJSONObject("approval")?.let { a ->
                val d = decision(a)
                return Todo(approval(d.id), Kind.APPROVAL, d.what, "", at, Reply("", decision = d))
            }
            o.optJSONObject("gesture")?.let { g ->
                val it = gesture(g)
                return Todo(gesture(it.id), Kind.GESTURE, it.title, it.where, at, Reply("", gesture = it))
            }
            val q = o.optJSONObject("question") ?: return Todo("${o.optString("kind")}:$at", Kind.ELSEWHERE, "", "", at, Reply(""))
            val id = q.optString("id")
            val kind = if (q.optString("kind") == "question") Kind.QUESTION else Kind.ELSEWHERE
            return Todo(key(id), kind, q.text("ask").ifEmpty { q.optString("say") }, q.optString("project"), at, Reply("", question = question(q)), id)
        }
    }
}

/** What someone works on for the person (GET /api/talia/goals), in the assistant's words. */
data class Goal(
    val id: String, val title: String, val place: String, val state: String, val look: Look, val ago: String,
    val step: String, val progress: String, val part: Float?, val note: String, val facts: List<Fact>, val canStop: Boolean,
) {
    enum class Look { WAITS, WORKS, DONE, ENDED }
    data class Fact(val what: String, val look: Look, val ago: String)

    companion object {
        fun of(o: JSONObject): Goal {
            val parts = o.optInt("of")
            return Goal(o.optString("id"), o.optString("title"), o.optString("place"), o.optString("state"), look(o), o.optString("ago"), o.optString("step"), o.optString("progress"),
                if (parts > 0) (o.optInt("done").toFloat() / parts).coerceIn(0f, 1f) else null, o.text("note"),
                objects(o.optJSONArray("facts")).map { Fact(it.optString("what"), look(it), it.optString("ago")) }, o.optBoolean("can_stop"))
        }
        private fun look(o: JSONObject) = when (o.optString("look")) { "waits" -> Look.WAITS; "done" -> Look.DONE; "ended" -> Look.ENDED; else -> Look.WORKS }
    }
}
