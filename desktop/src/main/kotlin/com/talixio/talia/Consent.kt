package com.talixio.talia

import com.sun.jna.Function
import com.sun.jna.Memory
import com.sun.jna.Pointer
import com.sun.jna.ptr.IntByReference

/** Windows' own switches for the microphone (Settings, Privacy, Microphone): read, never changed. */
object Consent {
    /** The page of Windows' settings with these switches. */
    const val PAGE = "ms-settings:privacy-microphone"
    private const val KEY = "Software\\Microsoft\\Windows\\CurrentVersion\\CapabilityAccessManager\\ConsentStore\\microphone"
    private const val DESKTOP = "$KEY\\NonPackaged"
    private const val STRING = 2 // RRF_RT_REG_SZ
    private const val ROOM = 64L
    private val PC = Pointer.createConstant(0xFFFFFFFF80000002uL.toLong()) // HKEY_LOCAL_MACHINE
    private val PERSON = Pointer.createConstant(0xFFFFFFFF80000001uL.toLong()) // HKEY_CURRENT_USER

    /** One of them is off: for the whole PC, for the person, for the desktop applications, or for Talia alone (Windows 11, end of 2026). */
    fun refused(): Boolean = onWindows && refused(listOf(PC to KEY, PERSON to KEY, PERSON to DESKTOP, PERSON to "$DESKTOP\\${mine()}").map { (root, key) -> value(root, key) })
    internal fun refused(said: List<String?>) = "Deny" in said

    /** A program's own key: its path, with # for \. */
    private fun mine() = (System.getProperty("jpackage.app-path") ?: "").replace('\\', '#')

    private fun value(root: Pointer, key: String): String? {
        val to = Memory(ROOM); val size = IntByReference(ROOM.toInt())
        val code = Function.getFunction("advapi32", "RegGetValueW").invokeInt(arrayOf(root, com.sun.jna.WString(key), com.sun.jna.WString("Value"), STRING, Pointer.NULL, to, size))
        return if (code == 0) to.getWideString(0) else null
    }
}
