package com.talixio.talia

import java.util.concurrent.TimeUnit

/** « Open Talia with Windows »: one line of the person's own registry (HKCU\…\Run), read and written by Windows' reg.exe. */
object Startup {
    private const val KEY = "HKCU\\Software\\Microsoft\\Windows\\CurrentVersion\\Run"
    private const val NAME = "Talia"
    private const val WAIT_S = 10L
    /** Talia.exe itself, given by its launcher; none when run from the sources. */
    private val exe = System.getProperty("jpackage.app-path") ?: ""
    val possible get() = onWindows && exe.isNotEmpty()

    fun on() = possible && reg("query", KEY, "/v", NAME)
    fun set(on: Boolean) = if (on) reg("add", KEY, "/v", NAME, "/t", "REG_SZ", "/d", "\\\"$exe\\\" $HIDDEN", "/f") else reg("delete", KEY, "/v", NAME, "/f")

    private fun reg(vararg what: String): Boolean {
        val p = ProcessBuilder(system32("reg.exe"), *what).redirectErrorStream(true).redirectOutput(ProcessBuilder.Redirect.DISCARD).start()
        return p.waitFor(WAIT_S, TimeUnit.SECONDS) && p.exitValue() == 0
    }
}
