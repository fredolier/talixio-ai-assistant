package com.talixio.talia

import java.io.File
import java.io.IOException
import java.util.concurrent.atomic.AtomicReference
import kotlinx.coroutines.runBlocking
import kotlinx.coroutines.withTimeoutOrNull

/** « Talia.exe --check report.txt »: what works on this PC, to understand one that does not. Nothing private in it. */
object Check {
    private const val VOICE_MS = 60_000L

    fun run(report: String): Int {
        val account = PcAccount(Folder.home)
        val lines = listOf(
            "Talia ${account.version}, ${account.agent}",
            "Session: " + if (Lock.on()) "locked" else "open",
            "Assistant: " + if (!account.paired) "not connected" else said { account.api.todo(); "connected to ${account.address}" },
            "Wake word: " + said { if (account.paired && WakeModels.load(account.api, File(Folder.home, "wake")) != null) "model there" else "no model" } + ", " + said { "onnxruntime " + ai.onnxruntime.OrtEnvironment.getEnvironment().version },
            "Microphone: " + said { Microphone(WakeDetector.CHUNK).use { if (it.read()) "OK" else "silent" } },
            "Documents and Desktop: " + said { "${WindowsHands.folders().count { it.isDirectory }} found" },
            "Voice: " + voice())
        File(report).writeText(lines.joinToString("\n") + "\n")
        return 0
    }

    private fun said(what: () -> String) = try { what() } catch (e: IOException) { "failed (${e.message})" } catch (e: Exception) { "failed ($e)" }

    private fun voice(): String {
        val failed = AtomicReference<String>()
        val v = WindowsVoice(failed::set)
        val spoke = v.say(com.talixio.talia.ui.Words.text(R.string.hello)) && runBlocking { withTimeoutOrNull(VOICE_MS) { v.said() } } != null && failed.get() == null
        v.close()
        return if (spoke) "OK" else "failed (${failed.get() ?: "nothing said"})"
    }
}
