package com.talixio.talia

import com.talixio.talia.core.AssistantApi
import java.io.File
import java.io.IOException
import java.security.MessageDigest

/** The wake word's three models, from the assistant, kept in a folder and downloaded only when their sha256 changed. */
class WakeModels private constructor(val detector: WakeDetector, private val threshold: Float, private val patience: Int) {
    private var inRow = 0

    /** The next [WakeDetector.CHUNK] samples; true when the word was said: [patience] pieces in a row at the threshold. */
    fun heard(chunk: ShortArray): Boolean {
        inRow = if (detector.feed(chunk) >= threshold) inRow + 1 else 0
        if (inRow < patience) return false
        inRow = 0
        return true
    }

    companion object {
        private const val MOST_PATIENT = 5
        private const val USUAL_THRESHOLD = 0.5
        private val FILES = listOf("melspectrogram.onnx", "embedding_model.onnx", "talia.onnx")

        /** Null when the assistant has no model yet. */
        fun load(api: AssistantApi, folder: File): WakeModels? {
            val info = api.wakeModels()
            if (!info.optBoolean("available")) return null
            val files = info.getJSONObject("files")
            folder.mkdirs()
            val (mel, embedding, word) = FILES.map { name ->
                val sha = files.getJSONObject(name).getString("sha256")
                val kept = File(folder, name)
                kept.takeIf { it.exists() }?.readBytes()?.takeIf { sha256(it) == sha } ?: api.wakeModel(name).also {
                    if (sha256(it) != sha) throw IOException("$name does not match")
                    kept.writeBytes(it)
                }
            }
            return WakeModels(WakeDetector(mel, embedding, word), info.optDouble("threshold", USUAL_THRESHOLD).toFloat(), info.optInt("patience", 1).coerceIn(1, MOST_PATIENT))
        }

        private fun sha256(b: ByteArray): String = MessageDigest.getInstance("SHA-256").digest(b).joinToString("") { "%02x".format(it) }
    }
}
