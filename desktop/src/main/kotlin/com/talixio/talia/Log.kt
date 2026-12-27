package com.talixio.talia

import java.io.File
import java.time.LocalDateTime

/** What went wrong, for a diagnosis: never what was said, nor a code. One file, started again when it grows. */
object Log {
    private const val MOST = 200_000L

    @Synchronized
    fun say(what: String) {
        val f = File(Folder.home, "talia.log")
        if (f.length() > MOST) f.delete()
        f.appendText("${LocalDateTime.now().withNano(0)} ${PcAccount.version()} $what\n")
    }
}
