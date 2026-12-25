package com.talixio.talia.ui

import androidx.camera.core.ImageAnalysis
import androidx.camera.core.ImageProxy
import com.google.zxing.BinaryBitmap
import com.google.zxing.DecodeHintType
import com.google.zxing.PlanarYUVLuminanceSource
import com.google.zxing.ReaderException
import com.google.zxing.common.HybridBinarizer
import com.google.zxing.qrcode.QRCodeReader

/** The QR codes the camera sees. The pictures stay in memory; the same code is told once in a row. */
class CodeReader(private val onRead: (String) -> Unit) : ImageAnalysis.Analyzer {
    private val reader = QRCodeReader()
    private var last = ""

    override fun analyze(image: ImageProxy) = image.use {
        val y = it.planes[0]
        val bytes = ByteArray(y.buffer.remaining()).also(y.buffer::get)
        // the last row may be shorter than the stride: only whole rows are read
        val rows = minOf(it.height, bytes.size / y.rowStride)
        val seen = PlanarYUVLuminanceSource(bytes, y.rowStride, rows, 0, 0, minOf(it.width, y.rowStride), rows, false)
        val text = try { reader.decode(BinaryBitmap(HybridBinarizer(seen)), HINTS).text } catch (e: ReaderException) { null } finally { reader.reset() }
        if (text != null && text != last) { last = text; onRead(text) }
    }

    private companion object { val HINTS = mapOf(DecodeHintType.TRY_HARDER to true) }
}
