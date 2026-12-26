package com.talixio.talia.core

import java.io.File
import java.io.IOException
import java.net.HttpURLConnection
import org.json.JSONObject

/**
 * A meeting on its way from this device to the assistant. The sound is written here first ([sound]) and leaves in small
 * pieces, so a network that comes and goes loses nothing; every half minute is also transcribed at once, so that the
 * summary starts as soon as the meeting ends. It leaves for the assistant it was recorded for ([to], an address) and no other,
 * whatever the device is connected to later. Where it stands is kept beside the sound: stopped at any moment, [step]
 * takes it up again.
 */
class Meeting(private val folder: File, private val name: String = "", to: String = "") {
    val sound = Sound(File(folder.apply { mkdirs() }, "sound.${Sound.EXTENSION}"))
    private val kept = File(folder, "meeting.json")
    private var at = if (kept.exists()) At.of(JSONObject(kept.readText())) else At(name, to)

    init { if (to.isNotEmpty() && !kept.exists()) keep(at) } // known before the first sound

    /** The assistant it is for. */
    val to get() = at.to
    /** The recording's id at the assistant, empty until it has one. */
    val id get() = at.id
    val over get() = at.over
    /** The recording as a file of the assistant, once it is all there. */
    val file get() = at.file
    /** The last words heard. */
    @Volatile var lines: List<String> = emptyList()
        private set

    enum class Step {
        /** Something left: there may be more. */ SENT,
        /** Nothing to send for now. */ UP_TO_DATE,
        /** The assistant has the whole meeting and prepares its summary. */ DONE,
        /** Nothing was recorded. */ EMPTY,
        /** This is not the assistant it was recorded for: nothing leaves. */ ELSEWHERE,
    }

    @Synchronized fun end() = keep(at.copy(over = true))

    /** The next thing to send, one at a time. Throws when it could not leave: the same step is to be tried again. */
    fun step(api: AssistantApi): Step {
        val a = synchronized(this) { at }
        if (api.address != a.to) return Step.ELSEWHERE
        if (a.file > 0) {
            // asked once only: the answer may have been lost on the way
            if (api.meeting(a.file).state == Summary.State.NONE) api.summarise(a.file)
            return Step.DONE
        }
        if (a.id.isEmpty()) {
            if (sound.bytes == 0L) return if (a.over) Step.EMPTY else Step.UP_TO_DATE
            keep(At(a.name, a.to, api.startRecording(a.name, Sound.TYPE), over = a.over, lost = a.lost))
            return Step.SENT
        }
        try {
            val piece = sound.part(a.sent, PIECE)
            if (piece.frames == PIECE || a.over && piece.frames > 0) {
                val next = api.recorded(a.id, a.pieces, piece.bytes)
                // the assistant counts otherwise when an answer was lost: its count is the right one
                val sent = if (next == a.pieces + 1) a.sent + piece.bytes.size else sound.part(0, next * PIECE).bytes.size.toLong()
                keep { it.copy(pieces = next, sent = sent) }
                return Step.SENT
            }
            if (!a.unheard) {
                val asked = Sound.frames((a.heard + 1L) * LIVE_SECONDS) - Sound.frames(a.heard.toLong() * LIVE_SECONDS)
                val words = sound.part(a.told, asked)
                if (words.frames == asked || a.over && words.frames >= SHORTEST) {
                    hear(api, a, words)
                    return Step.SENT
                }
            }
            if (!a.over) return Step.UP_TO_DATE
            // cut short after this call, the recording is sent again: twice in the files rather than lost
            val file = api.finishRecording(a.id, a.name, if (a.unheard) 0 else a.heard)
            keep { it.copy(file = file) }
            return Step.SENT
        } catch (e: Refused) {
            if (e.code != HttpURLConnection.HTTP_NOT_FOUND || a.lost >= MOST_LOST) throw e
            keep(At(a.name, a.to, over = at.over, lost = a.lost + 1)) // it is not there any more: from the start, all of it is still here
            return Step.SENT
        }
    }

    private fun hear(api: AssistantApi, a: At, words: Sound.Part) {
        val said = try { api.recordedWords(a.id, a.heard, words.bytes) } catch (e: Refused) {
            if (e.signedOut || e.code == HttpURLConnection.HTTP_NOT_FOUND) throw e
            if (a.tries + 1 < MOST_TRIES && e.code != HttpURLConnection.HTTP_BAD_REQUEST) { keep { it.copy(tries = a.tries + 1) }; throw e }
            keep { it.copy(unheard = true) } // no transcription now: the whole recording is transcribed at the end
            return
        }
        lines = (lines + said.lines().map { it.replace(TIME, "").trim() }.filter { it.isNotEmpty() }).takeLast(SHOWN)
        keep { it.copy(heard = a.heard + 1, told = a.told + words.bytes.size, tries = 0) }
    }

    /** Forgets it, here; [api]: and there. */
    fun discard(api: AssistantApi?) {
        if (api != null && api.address == at.to && at.id.isNotEmpty() && at.file == 0) try { api.discardRecording(at.id) } catch (e: IOException) { /* the assistant drops what nobody comes back for after a week */ }
        sound.delete(); kept.delete(); folder.delete()
    }

    @Synchronized private fun keep(change: (At) -> At) = keep(change(at))
    @Synchronized private fun keep(now: At) {
        at = now
        val next = File(folder, "meeting.json.next")
        next.writeText(now.json().toString())
        if (!next.renameTo(kept)) throw IOException("The meeting's place could not be kept")
    }

    /**
     * [sent] and [told]: how far in the sound the recording, and what was transcribed, have gone; [pieces] and [heard]: how
     * many of each. [unheard]: transcribed at the end. [lost]: how many times it had to start again.
     */
    private data class At(val name: String, val to: String, val id: String = "", val pieces: Int = 0, val sent: Long = 0, val heard: Int = 0, val told: Long = 0,
                          val tries: Int = 0, val unheard: Boolean = false, val over: Boolean = false, val file: Int = 0, val lost: Int = 0) {
        fun json(): JSONObject = JSONObject().put("name", name).put("to", to).put("id", id).put("pieces", pieces).put("sent", sent).put("heard", heard).put("told", told)
            .put("unheard", unheard).put("over", over).put("file", file).put("lost", lost)
        companion object {
            fun of(o: JSONObject) = At(o.optString("name"), o.optString("to"), o.optString("id"), o.optInt("pieces"), o.optLong("sent"), o.optInt("heard"), o.optLong("told"),
                0, o.optBoolean("unheard"), o.optBoolean("over"), o.optInt("file"), o.optInt("lost"))
        }
    }

    companion object {
        const val LIVE_SECONDS = 30 // Recordings::LIVE_SECONDS: the assistant moves each piece's times by it
        private val PIECE = Sound.frames(5)
        private const val SHORTEST = 16 // a second: less is the last breath of the meeting
        private const val MOST_TRIES = 3
        private const val MOST_LOST = 3
        private const val SHOWN = 12
        private val TIME = Regex("""^\s*\[[\d:]+]\s*""")
    }
}

/** What became of a meeting's summary (GET /api/talia/meeting/<file>). */
data class Summary(val state: State, val text: String) {
    enum class State { NONE, WORKING, DONE, FAILED }
    companion object {
        fun of(o: JSONObject) = Summary(when (o.optString("state")) { "none" -> State.NONE; "done" -> State.DONE; "failed" -> State.FAILED; else -> State.WORKING }, o.optString("text"))
    }
}
