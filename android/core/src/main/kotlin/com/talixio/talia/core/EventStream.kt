package com.talixio.talia.core

import java.io.BufferedReader

/** Server-sent events, one at a time: « event: name », « data: … », an empty line. */
class EventStream(private val lines: BufferedReader) {
    data class Event(val name: String, val data: String)

    /** The next event, or null at the end. A block without both a name and data (a comment) is skipped. */
    fun next(): Event? {
        var name = ""
        var data = ""
        while (true) {
            val line = lines.readLine() ?: return null
            when {
                line.startsWith("event: ") -> name = line.substring("event: ".length)
                line.startsWith("data: ") -> data = line.substring("data: ".length)
                line.isEmpty() -> { if (name.isNotEmpty() && data.isNotEmpty()) return Event(name, data); name = ""; data = "" }
            }
        }
    }
}
