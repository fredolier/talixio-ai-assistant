package com.talixio.talia

import java.io.BufferedReader
import java.io.IOException
import java.util.Locale
import java.util.concurrent.LinkedBlockingQueue
import java.util.concurrent.atomic.AtomicInteger
import kotlinx.coroutines.delay

/**
 * Windows' own voice (System.Speech), in one helper process that stays: starting it takes a second, each sentence would wait
 * for it. The text goes to it in UTF-8, a line a sentence, never in a command; [stop] ends it at once and readies the next.
 */
class WindowsVoice(private val failed: (String) -> Unit) : Speaker {
    private class Helper(val process: Process) { val said: BufferedReader = process.inputStream.bufferedReader() }

    private val waits = LinkedBlockingQueue<Pair<Int, String>>()
    private val left = AtomicInteger()
    /** Each [stop] opens another round: what was asked before it is not said. */
    @Volatile private var round = 0
    @Volatile private var helper: Helper? = null
    @Volatile private var usable = onWindows
    @Volatile private var closed = false
    private val thread = Thread(::run, "voice").apply { isDaemon = true; if (onWindows) start() }

    override fun say(words: String): Boolean {
        if (!usable || words.isBlank()) return false
        left.incrementAndGet()
        waits.put(round to words)
        return true
    }

    override suspend fun said() { while (left.get() > 0) delay(LOOK_MS) }

    override fun stop() {
        if (left.get() == 0) return
        round++
        helper?.process?.destroyForcibly()
    }

    /** What is being said is finished first when it goes to a file (the build's own try). */
    override fun close() {
        closed = true
        val h = helper ?: return
        if (System.getenv(TO_FILE) == null) { h.process.destroyForcibly(); return }
        h.process.outputStream.close()
        h.process.waitFor()
    }

    private fun run() {
        ready()
        while (!closed) {
            val (its, words) = waits.take()
            try {
                if (its == round) {
                    val h = ready()
                    h.process.outputStream.apply { write((words.replace(LINES, " ") + "\n").toByteArray()); flush() }
                    if (h.said.readLine() == null && its == round && !closed) throw IOException(h.process.errorStream.bufferedReader().readText().lineSequence().firstOrNull() ?: "")
                }
            } catch (e: IOException) {
                if (its == round && !closed) { Log.say("voice: ${e.message}"); usable = false; failed(e.message.orEmpty()) }
            } finally { left.decrementAndGet() }
            if (usable && !closed) ready()
        }
    }

    private fun ready(): Helper {
        helper?.let { if (it.process.isAlive) return it }
        val b = ProcessBuilder(system32("WindowsPowerShell\\v1.0\\powershell.exe"), "-NoProfile", "-NonInteractive", "-Command", SCRIPT)
        b.environment()["TALIA_CULTURE"] = if (Locale.getDefault().language == "fr") "fr-FR" else "en-US"
        return Helper(b.start()).also { helper = it; if (closed) it.process.destroyForcibly() }
    }

    companion object {
        private const val LOOK_MS = 60L
        private const val TO_FILE = "TALIA_WAV" // for a machine without loudspeakers
        private val LINES = Regex("[\\r\\n]+")
        private val SCRIPT = """
            ${'$'}ErrorActionPreference = 'Stop'
            ${'$'}in = New-Object IO.StreamReader([Console]::OpenStandardInput(), (New-Object Text.UTF8Encoding ${'$'}false))
            Add-Type -AssemblyName System.Speech
            ${'$'}s = New-Object System.Speech.Synthesis.SpeechSynthesizer
            if (${'$'}env:$TO_FILE) { ${'$'}s.SetOutputToWaveFile(${'$'}env:$TO_FILE) }
            try { ${'$'}s.SelectVoiceByHints('NotSet', 'NotSet', 0, [Globalization.CultureInfo]${'$'}env:TALIA_CULTURE) } catch { }
            while (${'$'}null -ne (${'$'}t = ${'$'}in.ReadLine())) { ${'$'}s.Speak(${'$'}t); [Console]::Out.WriteLine(${'$'}t.Length); [Console]::Out.Flush() }
            ${'$'}s.Dispose()
        """.trimIndent()
    }
}
