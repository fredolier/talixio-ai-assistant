package com.talixio.talia

import ai.onnxruntime.OnnxTensor
import ai.onnxruntime.OrtEnvironment
import ai.onnxruntime.OrtSession
import ai.onnxruntime.TensorInfo
import java.nio.FloatBuffer

/**
 * The wake word, on the phone (J6-1, 1.164.0) and the PC: openWakeWord's pipeline, step for step as its Python streaming code
 * (openwakeword/utils.py, AudioFeatures._streaming_features; checked against it to the last digit on a recording):
 * each 80 ms of 16 kHz audio (1280 samples, as int16 values in floats, with the 480 before) → melspectrogram.onnx →
 * frames of 32 values, x / 10 + 2 → the last 76 frames → embedding_model.onnx → 96 values → the last 16 of those →
 * the word's model → a score from 0 to 1. Nothing leaves the device.
 */
class WakeDetector(mel: ByteArray, embedding: ByteArray, word: ByteArray) : AutoCloseable {
    private val env = OrtEnvironment.getEnvironment()
    private val opts = OrtSession.SessionOptions().apply { setIntraOpNumThreads(1) } // one core: battery before speed
    private val melS = env.createSession(mel, opts)
    private val embS = env.createSession(embedding, opts)
    private val wordS = env.createSession(word, opts)
    private val melIn = melS.inputNames.first()
    private val embIn = embS.inputNames.first()
    private val wordIn = wordS.inputNames.first()
    /** How many embeddings the word's model reads (16 for openWakeWord's models). */
    private val frames: Int = ((wordS.inputInfo[wordIn]?.info as? TensorInfo)?.shape?.getOrNull(1) ?: 16L).toInt().let { if (it > 0) it else 16 }

    private val raw = FloatArray(CHUNK + CONTEXT)
    private var rawLen = 0
    private val mels = ArrayDeque<FloatArray>()
    private val feats = ArrayDeque<FloatArray>()
    private var fed = 0
    init { reset() }

    /** What was heard before is forgotten. */
    fun reset() {
        rawLen = 0; fed = 0
        feats.clear(); mels.clear()
        repeat(WINDOW) { mels.add(FloatArray(32) { 1f }) }
    }

    /** One chunk of exactly 1280 samples; the word's score for the last 1.3 s. */
    fun feed(chunk: ShortArray): Float {
        require(chunk.size == CHUNK)
        val keep = minOf(rawLen, CONTEXT)
        System.arraycopy(raw, rawLen - keep, raw, 0, keep)
        for (i in 0 until CHUNK) raw[keep + i] = chunk[i].toFloat()
        rawLen = keep + CHUNK

        OnnxTensor.createTensor(env, FloatBuffer.wrap(raw, 0, rawLen), longArrayOf(1, rawLen.toLong())).use { t ->
            melS.run(mapOf(melIn to t)).use { r ->
                val v = (r[0] as OnnxTensor).floatBuffer
                repeat(v.remaining() / 32) { mels.addLast(FloatArray(32) { v.get() / 10f + 2f }) }
            }
        }
        while (mels.size > MAX_MELS) mels.removeFirst()

        val win = FloatBuffer.allocate(WINDOW * 32)
        for (i in mels.size - WINDOW until mels.size) win.put(mels[i])
        win.flip()
        OnnxTensor.createTensor(env, win, longArrayOf(1, WINDOW.toLong(), 32, 1)).use { t ->
            embS.run(mapOf(embIn to t)).use { r ->
                val v = (r[0] as OnnxTensor).floatBuffer
                feats.addLast(FloatArray(96) { v.get() })
            }
        }
        while (feats.size > MAX_FEATS) feats.removeFirst()

        fed++
        if (feats.size < frames || fed <= 5) return 0f // openWakeWord gives 0 for its first five chunks
        val x = FloatBuffer.allocate(frames * 96)
        for (i in feats.size - frames until feats.size) x.put(feats[i])
        x.flip()
        return OnnxTensor.createTensor(env, x, longArrayOf(1, frames.toLong(), 96)).use { t ->
            wordS.run(mapOf(wordIn to t)).use { r -> (r[0] as OnnxTensor).floatBuffer.get() }
        }
    }

    override fun close() {
        wordS.close(); embS.close(); melS.close(); opts.close()
    }

    companion object {
        const val CHUNK = 1280   // 80 ms at 16 kHz
        const val CONTEXT = 480  // 3 × 160 samples before, as openWakeWord
        const val WINDOW = 76
        const val MAX_MELS = 970
        const val MAX_FEATS = 120
    }
}
