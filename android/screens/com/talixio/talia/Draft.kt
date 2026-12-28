package com.talixio.talia

import androidx.compose.foundation.text.input.TextFieldState
import androidx.compose.foundation.text.input.clearText
import androidx.compose.foundation.text.input.insert
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.graphics.ImageBitmap
import java.io.ByteArrayOutputStream
import java.io.IOException
import java.io.InputStream

/** What the person pasted, chose or dropped, before it is read. [name] may have to be asked for: not on the main thread. */
class Picked(val type: String, val name: () -> String, val open: () -> InputStream?)

/** A file that goes with the next message, held whole: the app it comes from may take it back. [id]: once the assistant has it. */
class Attached(val name: String, val type: String, val bytes: ByteArray, val picture: ImageBitmap?) { @Volatile var id = 0 }

/** The message being written, until it leaves: closing the field, or a cut network, loses nothing of it. */
class Draft {
    val text = TextFieldState()
    val files = mutableStateListOf<Attached>()
    /** Why the last file is not there. */
    var note by mutableStateOf("")
    /** Files still being read. */
    var reading by mutableIntStateOf(0)
    val ready get() = reading == 0 && (text.text.isNotBlank() || files.isNotEmpty())

    fun take() = (text.text.toString() to files.toList()).also { clear() }
    /** Shift + Enter, which the field does not take by itself on a PC. */
    fun newLine() = text.edit { val at = selection.min; replace(at, selection.max, "\n"); placeCursorBeforeCharAt(at + 1) }
    /** It could not leave: before what was written since. */
    fun giveBack(words: String, with: List<Attached>) {
        files.addAll(0, with)
        if (words.isNotEmpty()) text.edit { insert(0, if (length > 0) words + "\n" else words) }
    }
    fun clear() { text.clearText(); files.clear(); note = "" }

    class TooLarge : IOException()
    /** The whole of it, or [TooLarge] once it no longer fits in the message. */
    fun read(p: Picked): ByteArray {
        val room = MOST - files.sumOf { it.bytes.size }
        val all = ByteArrayOutputStream()
        val part = ByteArray(PART)
        (p.open() ?: throw IOException("Nothing to read")).use { from ->
            while (true) {
                val n = from.read(part)
                if (n < 0) return all.toByteArray()
                if (all.size() + n > room) throw TooLarge()
                all.write(part, 0, n)
            }
        }
    }

    companion object {
        /** Of all the files of one message: they are held in the device's memory. In the words: file_too_large. */
        const val MOST = 50_000_000
        private const val PART = 64 * 1024
    }
}
