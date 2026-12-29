package com.talixio.talia

import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.graphics.painter.BitmapPainter
import androidx.compose.ui.input.key.Key
import androidx.compose.ui.input.key.KeyEventType
import androidx.compose.ui.input.key.key
import androidx.compose.ui.input.key.type
import androidx.compose.ui.res.loadImageBitmap
import androidx.compose.ui.unit.DpSize
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Notification
import androidx.compose.ui.window.Tray
import androidx.compose.ui.window.Window
import androidx.compose.ui.window.WindowPlacement
import androidx.compose.ui.window.WindowPosition
import androidx.compose.ui.window.application
import androidx.compose.ui.window.rememberTrayState
import androidx.compose.ui.window.rememberWindowState
import com.sun.jna.Function
import com.sun.jna.Native
import com.sun.jna.ptr.IntByReference
import com.talixio.talia.ui.Bubble
import com.talixio.talia.ui.TaliaWindow
import com.talixio.talia.ui.Words
import com.talixio.talia.ui.pastes
import java.awt.Desktop
import java.awt.Dimension
import java.io.IOException
import java.net.URI
import javax.swing.SwingUtilities
import kotlin.system.exitProcess

/** Started with Windows: near the clock, without a window. */
const val HIDDEN = "--hidden"
private const val QUIT = "--quit"
private const val CHECK = "--check"

fun main(args: Array<String>) {
    Thread.setDefaultUncaughtExceptionHandler { t, e -> Log.say("${t.name}: ${e.stackTraceToString()}") }
    if (CHECK in args) exitProcess(Check.run(args.last()))
    val single = Single(Folder.home)
    if (QUIT in args) exitProcess(if (single.end()) 0 else 1)
    if (!single.first()) { single.ask(Single.SHOW); return }
    lateinit var model: PcModel
    SwingUtilities.invokeAndWait { model = PcModel(PcAccount(Folder.home), Folder.home, WindowsVoice { Log.say("no voice") }, ::browse) }
    run(model, single, hidden = HIDDEN in args)
}

/** The person's own browser. TALIA_BROWSER: a file the address is written to instead, for the build's own try. */
private fun browse(link: String) {
    val to = System.getenv("TALIA_BROWSER")
    if (to != null) { java.io.File(to).writeText(link); return }
    try { Desktop.getDesktop().browse(URI(link)) } catch (e: IOException) { Log.say("browser: ${e.message}") }
}

private fun run(m: PcModel, single: Single, hidden: Boolean) = application(exitProcessOnExit = true) {
    var open by remember { mutableStateOf(!hidden || !m.session.paired) }
    val state = rememberWindowState(position = WindowPosition(Alignment.Center), size = DpSize(440.dp, 740.dp))
    val tray = rememberTrayState()
    val icon = remember { BitmapPainter(Main::class.java.getResourceAsStream("/talia.png")!!.use(::loadImageBitmap)) }
    var front by remember { mutableStateOf<() -> Unit>({}) }
    fun show() { open = true; state.isMinimized = false; front() }
    fun quit() { m.halt(); m.close(); exitApplication() }

    LaunchedEffect(Unit) {
        m.news = { tray.sendNotification(Notification(Words.text(R.string.app_name), Words.text(R.string.needs_you))) }
        m.acted = { tray.sendNotification(Notification(Words.text(R.string.acted), it)) }
        single.watch { SwingUtilities.invokeLater { if (it == Single.QUIT) quit() else show() } }
    }
    Tray(icon, tray, Words.text(R.string.app_name), onAction = ::show) {
        Item(Words.text(R.string.speak_talia)) { show(); m.listen() }
        Item(Words.text(R.string.tray_open), onClick = ::show)
        Separator()
        CheckboxItem(Words.text(R.string.tray_listen), m.wake) { m.listenFor(it) }
        CheckboxItem(Words.text(R.string.acts), m.acts) { m.letAct(it) }
        Separator()
        Item(Words.text(R.string.tray_quit), onClick = ::quit)
    }
    Window({
        open = false
        if (!m.session.toldStays) { m.session.toldStays = true; tray.sendNotification(Notification(Words.text(R.string.app_name), Words.text(R.string.tray_stays))) }
    }, state, open, Words.text(R.string.app_name), icon, onKeyEvent = { e ->
        if (e.pastes) m.paste() // a picture, wherever the cursor is
        else (e.key == Key.Escape && e.type == KeyEventType.KeyDown).also { if (it) m.back() }
    }) {
        LaunchedEffect(Unit) {
            window.minimumSize = Dimension(380, 560)
            window.background = java.awt.Color(0x0a, 0x0a, 0x0a)
            dark(window)
            front = { window.isAlwaysOnTop = true; window.toFront(); window.isAlwaysOnTop = false } // Windows keeps a program behind the browser from coming forward by itself
            m.inFront = { window.isVisible && window.isFocused && state.placement != WindowPlacement.Fullscreen }
        }
        LaunchedEffect(m.screen) { if (m.screen == Screen.LINKED) show() } // back from the browser
        TaliaWindow(m)
    }
    if (m.bubble) Window({ m.closeBubble() }, rememberWindowState(position = WindowPosition(Alignment.BottomEnd), size = DpSize(400.dp, 236.dp)), true, Words.text(R.string.app_name), icon,
        undecorated = true, transparent = true, resizable = false, focusable = false, alwaysOnTop = true) { Bubble(m, ::show) }
}
private object Main

/** Windows' own title bar, dark like the rest. */
private fun dark(window: java.awt.Window) {
    if (!onWindows) return
    val on = IntByReference(1)
    try { Function.getFunction("dwmapi", "DwmSetWindowAttribute").invokeInt(arrayOf(Native.getComponentPointer(window), DARK_TITLE, on, Int.SIZE_BYTES)) } catch (e: UnsatisfiedLinkError) { Log.say("title bar: ${e.message}") }
}
private const val DARK_TITLE = 20 // DWMWA_USE_IMMERSIVE_DARK_MODE
