package com.talixio.talia

import java.awt.FileDialog
import java.awt.Frame
import java.awt.Image
import java.awt.Toolkit
import java.awt.datatransfer.DataFlavor
import java.awt.datatransfer.Transferable
import java.awt.datatransfer.UnsupportedFlavorException
import java.awt.image.BufferedImage
import java.io.ByteArrayInputStream
import java.io.ByteArrayOutputStream
import java.io.File
import java.io.IOException
import java.nio.file.Files
import java.time.LocalDateTime
import java.time.format.DateTimeFormatter
import javax.imageio.ImageIO

/** The files and pictures the person gives Talia on the PC: pasted, dropped on her window, or chosen. */
object Given {
    fun clipboard(): Transferable? = try { Toolkit.getDefaultToolkit().systemClipboard.getContents(null) } catch (e: IllegalStateException) { null } // held by another program

    /** What there is to attach; nothing when it holds words, the field takes them itself. [picture]: how to name one that comes without a file. */
    fun of(t: Transferable?, picture: String): List<Picked> = try {
        when {
            t == null -> emptyList()
            t.isDataFlavorSupported(DataFlavor.javaFileListFlavor) -> files((t.getTransferData(DataFlavor.javaFileListFlavor) as List<*>).filterIsInstance<File>())
            // a table or a paragraph copied from an office program comes with its picture too: the words are what is wanted
            t.isDataFlavorSupported(DataFlavor.stringFlavor) && (t.getTransferData(DataFlavor.stringFlavor) as String).isNotBlank() -> emptyList()
            t.isDataFlavorSupported(DataFlavor.imageFlavor) -> (t.getTransferData(DataFlavor.imageFlavor) as Image).let { i ->
                val name = "$picture ${LocalDateTime.now().format(STAMP)}.png"
                listOf(Picked("image/png", { name }) { png(i) })
            }
            else -> emptyList()
        }
    } catch (e: IOException) { emptyList() } catch (e: UnsupportedFlavorException) { emptyList() } // gone since

    /** Windows' own window to choose files. */
    fun chosen(title: String): List<Picked> = files(FileDialog(null as Frame?, title, FileDialog.LOAD).apply { isMultipleMode = true; isVisible = true }.files.toList())

    private fun files(all: List<File>) = all.filter { it.isFile }.map { f -> Picked(Files.probeContentType(f.toPath()) ?: "", { f.name }, f::inputStream) }

    private fun png(i: Image): ByteArrayInputStream {
        val drawn = i as? BufferedImage ?: BufferedImage(i.getWidth(null), i.getHeight(null), BufferedImage.TYPE_INT_ARGB).also { b -> b.createGraphics().apply { drawImage(i, 0, 0, null); dispose() } }
        return ByteArrayInputStream(ByteArrayOutputStream().also { ImageIO.write(drawn, "png", it) }.toByteArray())
    }
    private val STAMP = DateTimeFormatter.ofPattern("yyyy-MM-dd HH-mm-ss")
}
