package com.talixio.talia.core

/** The little Markdown an answer's details use, one line at a time: headings, lists, bold, links. */
object Markdown {
    enum class Kind { PLAIN, HEADING, BULLET }
    data class Span(val text: String, val bold: Boolean = false, val link: String = "")
    data class Line(val kind: Kind, val spans: List<Span>)

    private val HEADING = Regex("""^#{1,6}\s+(.*)$""")
    private val BULLET = Regex("""^\s*[-*+]\s+(?:\[[ xX]]\s+)?(.*)$""")
    private val INLINE = Regex("""!?\[([^\]]+)]\(([^)\s]+)[^)]*\)|\*\*(.+?)\*\*|__(.+?)__|`([^`]+)`""")
    private val SCHEME = Regex("^[a-zA-Z][a-zA-Z0-9+.-]*:.*")

    fun lines(text: String): List<Line> = text.lines().filter { it.isNotBlank() }.map(::line)

    fun line(text: String): Line {
        HEADING.matchEntire(text)?.let { return Line(Kind.HEADING, spans(it.groupValues[1])) }
        BULLET.matchEntire(text)?.let { return Line(Kind.BULLET, spans(it.groupValues[1])) }
        return Line(Kind.PLAIN, spans(text.trim()))
    }

    private fun spans(text: String): List<Span> {
        val out = mutableListOf<Span>()
        var at = 0
        for (m in INLINE.findAll(text)) {
            if (m.range.first > at) out += Span(text.substring(at, m.range.first))
            val (label, target, stars, bars, code) = m.destructured
            out += when {
                label.isNotEmpty() -> Span(label, link = safe(target))
                stars.isNotEmpty() || bars.isNotEmpty() -> Span(stars + bars, bold = true)
                else -> Span(code)
            }
            at = m.range.last + 1
        }
        if (at < text.length) out += Span(text.substring(at))
        return out
    }

    /** A web address, or one of the assistant's own pages; any other kind of link stays plain text. */
    private fun safe(link: String): String = if (Regex("(?i)https?://.*").matches(link) || !SCHEME.matches(link) && !link.startsWith("//")) link else ""
}
