package com.talixio.talia.core

/**
 * The few sentences Talia answers on the device itself, without asking the assistant. The same as on the web page
 * (web/app/420-talia.js) and, for « stop », on the server (Agent::isStop).
 */
object SpokenWords {
    enum class Word { STOP, SILENCE, REPEAT, DRIVE_ON, DRIVE_OFF, MEETING, MEETING_OVER, NONE }

    private val opts = setOf(RegexOption.IGNORE_CASE)
    private fun alone(words: String, end: String = "[.!]*") = Regex("""^\s*(?:talia[\s,]*)?(?:$words)(?:[\s,]*talia)?\s*$end\s*$""", opts)

    private val STOP = alone("""stop+|stoppe|arr[êe]te(?:[\s-]+tout)?|annule(?:[\s-]+(?:tout|ça|ca))?|cancel|halt""")
    private val SILENCE = alone("""silence|chut+|tais[\s-]toi|ta g[uu]eule|quiet|hush|shush""")
    private val REPEAT = alone("""r[ée]p[èeé]te(?:[\s-]+(?:s'il te pla[iî]t|stp))?|redis(?:[\s-]+le)?|tu peux r[ée]p[ée]ter\s*\??|repeat(?: that)?|say (?:it )?again""", "[.!?]*")
    private val DRIVE_ON = Regex("je conduis|je prends la route|mode trajet|i'?m driving|driving mode")
    private val DRIVE_OFF = Regex("je suis arrivée?|fin du trajet|i'?ve arrived|i'?m here|end of the drive")
    private val MEETING = Regex("mode réunion|enregistre la r[ée]union|on commence la réunion|meeting mode|record the meeting")

    private val MEETING_OVER = Regex("fin de (?:la )?r[ée]union|la réunion est (?:finie|terminée)|arrête la réunion|end of the meeting|(?:end|stop) the meeting")

    fun of(said: String): Word {
        val s = said.replace('’', '\'')
        val x = s.lowercase().replace(Regex("[.!,]"), " ").replace(Regex("\\s+"), " ").trim().removePrefix("talia ")
        return when {
            STOP.matches(s) -> Word.STOP
            SILENCE.matches(s) -> Word.SILENCE
            REPEAT.matches(s) -> Word.REPEAT
            DRIVE_ON.matches(x) -> Word.DRIVE_ON
            DRIVE_OFF.matches(x) -> Word.DRIVE_OFF
            MEETING.matches(x) -> Word.MEETING
            MEETING_OVER.matches(x) -> Word.MEETING_OVER
            else -> Word.NONE
        }
    }
}
