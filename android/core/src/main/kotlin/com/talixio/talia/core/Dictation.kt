package com.talixio.talia.core

/**
 * What the person is saying, written down while they still speak. The sound is cut into parts at the pauses; the part being said
 * is sent again as it grows, so that its words show, and a part whose last word was heard is never sent twice.
 * The microphone adds the sound on its thread, the words come back on others. The sound stays in memory.
 *
 * [alone]: ends by itself, after a silence. Otherwise only the person says when it is over; the microphone still stops when
 * nobody has spoken for long.
 */
class Dictation(private val alone: Boolean) {
    /** Up to sample [to] of a part, to be written down. [live]: only to show it, the person is still speaking. */
    class Work internal constructor(internal val part: Part, internal val to: Int, val live: Boolean, val sound: ByteArray)

    /** From sample [from]; [to] once closed. [voiced], [asked], [written]: up to where a voice was heard, was sent, came back in words. */
    internal class Part(var from: Int) {
        var to = OPEN
        var spoken = false
        var voiced = from
        var asked = from
        var written = from
        var words = ""
        var away = 0
    }

    private var all = ShortArray(EndOfSpeech.SAMPLE_RATE * FIRST_SECONDS)
    private var n = 0
    private val end = if (alone) EndOfSpeech() else EndOfSpeech(SILENT_MS, PATIENCE_MS, LONGEST_MS)
    private val parts = mutableListOf(Part(0))
    /** The assistant writes down what is still being said: not all can, or not that often. */
    private var follows = true
    private var over = false

    val level get() = end.level
    /** Something was said. */
    val said @Synchronized get() = parts.any { it.spoken }
    /** The words so far. */
    val text @Synchronized get() = parts.map { it.words }.filter { it.isNotEmpty() }.joinToString(" ")
    /** All that was said is in [text]. */
    val done @Synchronized get() = over && parts.none { it.spoken && it.written < it.voiced }
    val isOver @Synchronized get() = over

    /** The next [got] samples of [piece]; false once the microphone can stop. */
    @Synchronized fun add(piece: ShortArray, got: Int): Boolean {
        if (over) return false
        if (n + got > all.size) all = all.copyOf(maxOf(all.size * 2, n + got))
        piece.copyInto(all, n, 0, got)
        n += got
        val more = end.feed(piece, got) == EndOfSpeech.State.GOING_ON
        val p = parts.last()
        if (end.speaking) p.spoken = true
        if (end.quiet == 0 || p.spoken && end.faint) p.voiced = n
        if (!p.spoken) { // the silence before the first word is not sent
            p.from = maxOf(p.from, n - BEFORE)
            p.voiced = maxOf(p.voiced, p.from); p.asked = p.from; p.written = p.from
        } else if (pauses(p)) { p.to = n; parts += Part(n) }
        if (!more) over = true
        return more
    }

    /** A place to cut, the better the longer the part is. */
    private fun pauses(p: Part): Boolean {
        val long = n - p.from
        return when {
            long < (if (follows) PART else PART_ALONE) -> false
            long < LONG_PART -> end.quiet >= PAUSE_MS
            long < LONGEST_PART -> end.quiet >= BREATH_MS
            else -> true
        }
    }

    /** No more sound. [touched]: by the person, who may have spoken too low to be sure of it. */
    @Synchronized fun finish(touched: Boolean = false) {
        over = true
        val p = parts.last()
        if (touched && !parts.any { it.spoken } && n > TOUCHED_BY_MISTAKE) { p.from = 0; p.asked = 0; p.written = 0; p.voiced = n; p.spoken = true }
    }

    /** What to send now, null when nothing is worth it yet. */
    @Synchronized fun work(): Work? {
        for (p in parts) {
            if (!p.spoken || p.asked >= p.voiced) continue
            val closed = over || p.to != OPEN
            val paused = end.quiet >= SHORT_PAUSE_MS
            if (p.away >= (if (closed || paused) 2 else 1)) continue
            if (!closed && !(follows && (paused || n - p.asked >= EVERY))) continue
            val to = if (p.to == OPEN) n else p.to
            p.asked = to; p.away++
            return Work(p, to, !closed, Wav.of(all, to, p.from))
        }
        return null
    }

    /** The words of [w]; null when they could not be had: what is only being shown is no longer asked, the rest will be asked again. */
    @Synchronized fun wrote(w: Work, words: String?) {
        val p = w.part
        p.away--
        if (words != null) { if (w.to > p.written) { p.written = w.to; p.words = words }; return }
        if (w.live) follows = false
        if (p.asked == w.to) p.asked = p.written
    }

    /** The whole sound, to be sent later. */
    @Synchronized fun wav() = Wav.of(all, n)

    companion object {
        const val PIECE = 800 // samples read at once: 50 ms
        private const val OPEN = -1
        private const val FIRST_SECONDS = 20
        private const val SECOND = EndOfSpeech.SAMPLE_RATE
        private const val BEFORE = SECOND / 2
        private const val TOUCHED_BY_MISTAKE = SECOND / 2
        private const val EVERY = SECOND * 3 / 2
        private const val SHORT_PAUSE_MS = 400
        private const val PAUSE_MS = 600
        private const val BREATH_MS = 250
        // the shorter the part, the sooner its words; the longer, the better they are understood
        private const val PART = 8 * SECOND
        private const val PART_ALONE = 20 * SECOND
        private const val LONG_PART = 22 * SECOND
        private const val LONGEST_PART = 28 * SECOND
        private const val PATIENCE_MS = 15_000
        private const val SILENT_MS = 30_000
        private const val LONGEST_MS = 300_000
    }
}
