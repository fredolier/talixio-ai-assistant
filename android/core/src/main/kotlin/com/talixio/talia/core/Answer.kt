package com.talixio.talia.core

import org.json.JSONArray
import org.json.JSONException
import org.json.JSONObject

/** What an answer shows under what is said: text, and the cards of its « ```card » blocks (web/app/020-markdown.js, mdCard). */
sealed interface Piece {
    data class Text(val text: String) : Piece
    data class Code(val text: String) : Piece
    data class Figure(val title: String, val value: String, val unit: String, val delta: String, val note: String) : Piece
    data class Curve(val title: String, val points: List<Pair<String, Double>>, val unit: String) : Piece
    data class Table(val title: String, val columns: List<String>, val rows: List<List<String>>) : Piece
}

object Answer {
    private val BLOCK = Regex("""^ {0,3}```([\w+-]*)[ ]*\n([\s\S]*?)\n? {0,3}```[ ]*$""", RegexOption.MULTILINE)
    private val ROW = Regex("""\s*\|.*\|\s*""")
    private val RULE = Regex("""\s*\|[\s:|-]*-[\s:|-]*\|\s*""")
    private const val MAX_POINTS = 200
    private const val MAX_ROWS = 100

    /** The details: what comes after « --- » and, before it, the blocks that cannot be said. */
    fun shown(answer: String): List<Piece> {
        val head = pieces(Speech.head(answer)).filter { it !is Piece.Text }
        return head + pieces(Speech.rest(answer))
    }

    fun pieces(text: String): List<Piece> {
        val out = mutableListOf<Piece>()
        var at = 0
        for (m in BLOCK.findAll(text)) {
            addText(out, text.substring(at, m.range.first))
            val code = m.groupValues[2]
            out += (if (m.groupValues[1] == "card") card(code) else null) ?: Piece.Code(code)
            at = m.range.last + 1
        }
        addText(out, text.substring(at))
        return out
    }

    /** Text, and its « | a | b | » tables as tables. */
    private fun addText(out: MutableList<Piece>, text: String) {
        val lines = text.lines()
        val plain = mutableListOf<String>()
        fun flush() { if (plain.any { it.isNotBlank() }) out += Piece.Text(plain.joinToString("\n").trim()); plain.clear() }
        var i = 0
        while (i < lines.size) {
            if (ROW.matches(lines[i]) && i + 1 < lines.size && RULE.matches(lines[i + 1])) {
                flush()
                var end = i + 2
                while (end < lines.size && ROW.matches(lines[end])) end++
                out += Piece.Table("", row(lines[i]), lines.subList(i + 2, end).take(MAX_ROWS).map(::row))
                i = end
            } else plain += lines[i++]
        }
        flush()
    }

    private fun row(line: String): List<String> = line.trim().trim('|').split('|').map { c -> Markdown.line(c.trim()).spans.joinToString("") { it.text } }

    /** Null when the block is not a card this app knows: it is then shown as it is written. */
    fun card(json: String): Piece? {
        val c = try { JSONObject(json) } catch (e: JSONException) { return null }
        val title = c.optString("title")
        return when (c.optString("type")) {
            "number" -> if (c.isNull("value")) null else Piece.Figure(title, value(c.get("value")), c.optString("unit"), c.optString("delta"), c.optString("note"))
            "line" -> {
                val points = lists(c.optJSONArray("points")).filter { it.length() > 1 && it.opt(1) is Number }.take(MAX_POINTS)
                    .map { value(it.get(0)) to it.getDouble(1) }.filter { it.second.isFinite() }
                if (points.size < 2) null else Piece.Curve(title, points, c.optString("unit"))
            }
            "table" -> c.optJSONArray("rows")?.let { rows ->
                Piece.Table(title, cells(c.optJSONArray("columns")), lists(rows).take(MAX_ROWS).map { cells(it) })
            }
            else -> null
        }
    }

    private fun lists(a: JSONArray?): List<JSONArray> = (0 until (a?.length() ?: 0)).mapNotNull { a!!.optJSONArray(it) }
    private fun cells(a: JSONArray?): List<String> = (0 until (a?.length() ?: 0)).map { value(a!!.get(it)) }
    private fun value(v: Any?): String = when (v) {
        null, JSONObject.NULL -> ""
        is Number -> Figures.write(v.toDouble())
        else -> v.toString()
    }
}

/** Numbers as the person's language writes them. */
object Figures {
    private const val DECIMALS = 2
    fun write(v: Double): String = java.text.NumberFormat.getNumberInstance().apply { maximumFractionDigits = DECIMALS }.format(v)
}
