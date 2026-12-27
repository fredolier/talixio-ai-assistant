package com.talixio.talia

import com.sun.jna.Function
import com.sun.jna.Pointer
import com.sun.jna.ptr.IntByReference
import com.sun.jna.ptr.PointerByReference

/** Is the person's session of Windows locked, or left for another one? What Windows does not say counts as locked. */
object Lock {
    fun on(): Boolean = onWindows && try { closed(ask()) } catch (e: UnsatisfiedLinkError) { Log.say("lock: ${e.message}"); true }

    /** [said]: the state of the session (WTS_CONNECTSTATE_CLASS) and its lock (SessionFlags), nothing when Windows did not answer. */
    internal fun closed(said: Pair<Int, Int>?) = said != (ACTIVE to UNLOCKED)

    private fun ask(): Pair<Int, Int>? {
        val at = PointerByReference(); val size = IntByReference()
        val ok = Function.getFunction("wtsapi32", "WTSQuerySessionInformationW").invokeInt(arrayOf(Pointer.NULL, MINE, SESSION_INFO_EX, at, size))
        if (ok == 0) return null
        try { return if (size.value < FLAGS_AT + Int.SIZE_BYTES || at.value.getInt(0) != LEVEL) null else at.value.getInt(STATE_AT.toLong()) to at.value.getInt(FLAGS_AT.toLong()) }
        finally { Function.getFunction("wtsapi32", "WTSFreeMemory").invokeVoid(arrayOf(at.value)) }
    }

    private const val MINE = -1 // WTS_CURRENT_SESSION
    private const val SESSION_INFO_EX = 25 // WTSSessionInfoEx
    // WTSINFOEXW: its level, then WTSINFOEX_LEVEL1_W, aligned on 8 bytes: the session's number, its state, its flags
    private const val LEVEL = 1
    private const val STATE_AT = 12
    private const val FLAGS_AT = 16
    private const val ACTIVE = 0 // WTSActive
    private const val UNLOCKED = 1 // WTS_SESSIONSTATE_UNLOCK
}
