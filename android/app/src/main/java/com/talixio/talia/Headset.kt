package com.talixio.talia

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.media.AudioDeviceInfo
import android.media.AudioManager
import android.os.Build
import kotlinx.coroutines.delay
import kotlinx.coroutines.withTimeoutOrNull

/**
 * The Bluetooth headset's own microphone, when its button called Talia: the phone is then in a pocket, and its microphone
 * hears the pocket. Taken for one sentence and given back, since the music's quality falls meanwhile. A wired headset
 * needs none of this: Android already listens to its microphone.
 */
class Headset(private val c: Context) {
    private val audio = c.getSystemService(AudioManager::class.java)
    private var gone: BroadcastReceiver? = null

    /** Is there one, with a wire or without: what is said is heard by the person alone. */
    fun worn() = audio.getDevices(AudioManager.GET_DEVICES_OUTPUTS).any { it.type in WORN }

    /** [lost]: the sound is about to come out of the loudspeaker. */
    fun watch(lost: () -> Unit) {
        gone = object : BroadcastReceiver() { override fun onReceive(c: Context, i: Intent) = lost() }
            .also { c.registerReceiver(it, IntentFilter(AudioManager.ACTION_AUDIO_BECOMING_NOISY)) }
    }
    fun unwatch() { gone?.let(c::unregisterReceiver); gone = null }

    /** True once it listens; false without one, or when it does not answer: the phone's microphone listens instead. */
    suspend fun open(): Boolean {
        var open = false
        try {
            open = ask() && withTimeoutOrNull(LONGEST_MS) { while (!connected()) delay(LOOK_MS); true } == true
        } finally { if (!open) close() } // also when the turn is stopped meanwhile
        return open
    }

    /** What to record from. */
    val microphone get() = audio.getDevices(AudioManager.GET_DEVICES_INPUTS).firstOrNull { it.type in KINDS }

    @Suppress("DEPRECATION") // the only way before Android 12
    fun close() { if (Build.VERSION.SDK_INT >= 31) audio.clearCommunicationDevice() else audio.stopBluetoothSco() }

    @Suppress("DEPRECATION")
    private fun ask(): Boolean {
        if (Build.VERSION.SDK_INT >= 31) return audio.availableCommunicationDevices.firstOrNull { it.type in KINDS }?.let(audio::setCommunicationDevice) == true
        if (!audio.isBluetoothScoAvailableOffCall || audio.getDevices(AudioManager.GET_DEVICES_OUTPUTS).none { it.type in KINDS }) return false
        audio.startBluetoothSco()
        return true
    }

    private fun connected(): Boolean {
        if (Build.VERSION.SDK_INT >= 31) return audio.communicationDevice?.type in KINDS
        val state: Intent? = c.registerReceiver(null, IntentFilter(AudioManager.ACTION_SCO_AUDIO_STATE_UPDATED)) // its last state, kept by Android
        return state?.getIntExtra(AudioManager.EXTRA_SCO_AUDIO_STATE, -1) == AudioManager.SCO_AUDIO_STATE_CONNECTED
    }

    private companion object {
        val KINDS = setOf(AudioDeviceInfo.TYPE_BLUETOOTH_SCO, AudioDeviceInfo.TYPE_BLE_HEADSET)
        val WORN = KINDS + setOf(AudioDeviceInfo.TYPE_BLUETOOTH_A2DP, AudioDeviceInfo.TYPE_WIRED_HEADSET, AudioDeviceInfo.TYPE_WIRED_HEADPHONES,
            AudioDeviceInfo.TYPE_USB_HEADSET, AudioDeviceInfo.TYPE_HEARING_AID)
        const val LONGEST_MS = 2500L
        const val LOOK_MS = 50L
    }
}
