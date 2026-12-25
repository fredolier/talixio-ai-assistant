package com.talixio.talia

import android.content.Context
import android.content.pm.PackageManager
import android.speech.tts.TextToSpeech
import android.speech.tts.UtteranceProgressListener
import java.util.Locale
import java.util.concurrent.atomic.AtomicInteger
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.flow.update

/** Talia's voice: the phone's own. What is said waits its turn; [stop] forgets the rest. */
class Voice(c: Context) {
    private val left = MutableStateFlow<Set<String>>(emptySet())
    private val number = AtomicInteger()
    @Volatile private var ready = false
    private val tts: TextToSpeech

    init {
        // Google's speech engine when the phone has it: Samsung's own read French with a Spanish accent (1.167.0)
        val google = try { c.packageManager.getPackageInfo(GOOGLE, 0); GOOGLE } catch (e: PackageManager.NameNotFoundException) { null }
        tts = TextToSpeech(c, { status -> if (status == TextToSpeech.SUCCESS) prepare() }, google)
    }

    private fun prepare() {
        val here = Locale.getDefault()
        tts.language = here
        // the best voice of the language on the phone itself (no network), the person's country first
        tts.voices?.filter { it.locale.language == here.language && !it.isNetworkConnectionRequired && !it.features.contains(MISSING) }
            ?.sortedWith(compareBy({ if (it.locale.country == here.country) 0 else 1 }, { -it.quality }))?.firstOrNull()?.let { tts.voice = it }
        tts.setSpeechRate(RATE)
        tts.setOnUtteranceProgressListener(object : UtteranceProgressListener() {
            override fun onStart(id: String) {}
            override fun onDone(id: String) = over(id)
            override fun onStop(id: String, interrupted: Boolean) = over(id)
            @Deprecated("Deprecated in Java") override fun onError(id: String) = over(id)
            override fun onError(id: String, code: Int) = over(id)
        })
        ready = true
    }

    private fun over(id: String) = left.update { it - id }

    /** Said after what is already being said. False when this phone cannot speak: the answer is on the screen. */
    fun say(words: String): Boolean {
        if (words.isBlank() || !ready) return false
        val id = "t" + number.incrementAndGet()
        left.update { it + id }
        if (tts.speak(words, TextToSpeech.QUEUE_ADD, null, id) != TextToSpeech.SUCCESS) { over(id); return false }
        return true
    }

    /** Returns once all is said. */
    suspend fun said() { left.first { it.isEmpty() } }

    fun stop() { tts.stop(); left.value = emptySet() }
    fun close() = tts.shutdown()

    private companion object {
        const val GOOGLE = "com.google.android.tts"
        const val MISSING = "notInstalled"
        const val RATE = 1.05f
    }
}
