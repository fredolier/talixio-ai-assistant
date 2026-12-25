package com.talixio.talia.ui

import android.Manifest
import android.content.pm.PackageManager
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.camera.core.CameraSelector
import androidx.camera.core.ImageAnalysis
import androidx.camera.core.Preview
import androidx.camera.lifecycle.ProcessCameraProvider
import androidx.camera.view.PreviewView
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import androidx.lifecycle.LifecycleOwner
import com.talixio.talia.Light
import com.talixio.talia.R
import com.talixio.talia.Screen
import com.talixio.talia.TaliaModel
import java.util.concurrent.Executors

// The first launch: connect to the assistant (by its code, or by hand), then what Talia may use.

/** [bottom]: the buttons, under the thumb; the page scrolls when the text is large or the keyboard is open. */
@Composable
private fun Page(onBack: (() -> Unit)? = null, bottom: @Composable ColumnScope.() -> Unit = {}, content: @Composable ColumnScope.() -> Unit) =
    BoxWithConstraints(Modifier.fillMaxSize().systemBarsPadding().imePadding()) {
        Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).heightIn(min = maxHeight).padding(start = 24.dp, end = 24.dp, top = 12.dp, bottom = 24.dp), Arrangement.SpaceBetween) {
            Column(Modifier.fillMaxWidth(), Arrangement.spacedBy(20.dp)) {
                if (onBack != null) Row(Modifier.offset(x = (-12).dp)) { IconPress(Draw.BACK, stringResource(R.string.back), onBack) } else Spacer(Modifier.size(24.dp))
                content()
            }
            Column(Modifier.fillMaxWidth().padding(top = 24.dp), Arrangement.spacedBy(8.dp), content = bottom)
        }
    }

@Composable
private fun Wrong(text: String) { if (text.isNotEmpty()) Say(text, Modifier.semantics { liveRegion = LiveRegionMode.Polite }, Type.small, Ink.wrong) }

@Composable
fun Welcome(m: TaliaModel) = Page(bottom = {
    Press(stringResource(R.string.scan), Modifier.fillMaxWidth()) { m.go(Screen.SCAN) }
    Press(stringResource(R.string.type_address), Modifier.fillMaxWidth(), Look.QUIET) { m.go(Screen.ADDRESS) }
}) {
    Spacer(Modifier.size(64.dp))
    Orb(Light.REST, 0f, true, 148.dp, Modifier.align(Alignment.CenterHorizontally))
    Spacer(Modifier.size(56.dp))
    Heading(stringResource(R.string.hello), Modifier.fillMaxWidth(), Type.display, TextAlign.Center)
    Say(stringResource(R.string.hello_more), Modifier.fillMaxWidth(), color = Ink.quiet, align = TextAlign.Center)
    Wrong(m.pairError)
}

@Composable
fun Scan(m: TaliaModel) = Page(m::back, bottom = {
    Press(stringResource(R.string.no_scan), Modifier.fillMaxWidth(), Look.QUIET) { m.go(Screen.ADDRESS) }
}) {
    val c = LocalContext.current
    var allowed by remember { mutableStateOf(c.checkSelfPermission(Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) }
    var asked by rememberSaveable { mutableStateOf(false) }
    val ask = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { allowed = it; asked = true }
    LaunchedEffect(Unit) { if (!allowed) ask.launch(Manifest.permission.CAMERA) }
    Heading(stringResource(R.string.scan_title))
    Say(stringResource(R.string.scan_where), color = Ink.quiet)
    if (allowed) Viewfinder(m::scanned) else if (asked) Say(stringResource(R.string.no_camera), color = Ink.quiet)
    Say(stringResource(if (m.pairBusy) R.string.connecting else if (allowed) R.string.looking else R.string.empty), Modifier.fillMaxWidth(), Type.small, Ink.quiet, TextAlign.Center)
    Wrong(m.pairError)
}

@Composable
private fun ColumnScope.Viewfinder(onRead: (String) -> Unit) {
    val c = LocalContext.current
    val worker = remember { Executors.newSingleThreadExecutor() }
    val view = remember { PreviewView(c).apply { implementationMode = PreviewView.ImplementationMode.COMPATIBLE } }
    DisposableEffect(Unit) {
        val coming = ProcessCameraProvider.getInstance(c)
        var camera: ProcessCameraProvider? = null
        var gone = false
        coming.addListener({
            if (gone) return@addListener
            val preview = Preview.Builder().build().also { it.surfaceProvider = view.surfaceProvider }
            val look = ImageAnalysis.Builder().setBackpressureStrategy(ImageAnalysis.STRATEGY_KEEP_ONLY_LATEST).build()
            look.setAnalyzer(worker, CodeReader { text -> view.post { if (!gone) onRead(text) } })
            camera = coming.get().also { it.unbindAll(); it.bindToLifecycle(c as LifecycleOwner, CameraSelector.DEFAULT_BACK_CAMERA, preview, look) }
        }, ContextCompat.getMainExecutor(c))
        onDispose { gone = true; camera?.unbindAll(); worker.shutdown() }
    }
    val round = RoundedCornerShape(24.dp)
    AndroidView({ view }, Modifier.size(280.dp).align(Alignment.CenterHorizontally).border(3.dp, Ink.brand, round).padding(6.dp).clip(RoundedCornerShape(19.dp)))
}

@Composable
fun Address(m: TaliaModel) {
    var code by rememberSaveable { mutableStateOf("") }
    Page(m::back, bottom = {
        Press(stringResource(if (m.pairBusy) R.string.checking else if (m.pairFound) R.string.connect_phone else R.string.check_address), Modifier.fillMaxWidth(), enabled = !m.pairBusy) {
            if (m.pairFound) m.typeCode(code) else m.checkAddress()
        }
    }) {
        Heading(stringResource(R.string.address_title))
        Say(stringResource(R.string.address_where), style = Type.small, color = Ink.quiet)
        Field(m.pairAddress, stringResource(R.string.address_title), stringResource(R.string.address_hint), KeyboardOptions(KeyboardCapitalization.None, autoCorrectEnabled = false, keyboardType = KeyboardType.Uri, ImeAction.Go), m::checkAddress, onChange = m::typeAddress)
        if (m.pairFound) {
            Say(stringResource(R.string.address_found), style = Type.small, color = Ink.done)
            Say(stringResource(R.string.code_where), style = Type.small, color = Ink.quiet)
            Field(code, stringResource(R.string.code_where), stringResource(R.string.code_hint), KeyboardOptions(KeyboardCapitalization.Characters, autoCorrectEnabled = false, keyboardType = KeyboardType.Ascii, ImeAction.Go), { m.typeCode(code) }) { code = it }
        }
        Wrong(m.pairError)
    }
}

@Composable
fun Confirm(m: TaliaModel) = Page(m::back, bottom = {
    Press(stringResource(if (m.pairBusy) R.string.connecting else R.string.connect_phone), Modifier.fillMaxWidth(), enabled = !m.pairBusy) { m.accept() }
    Press(stringResource(R.string.no), Modifier.fillMaxWidth(), Look.QUIET, onClick = m::back)
}) {
    Heading(stringResource(R.string.confirm_title))
    Say(m.invitation?.address ?: "", style = Type.title, color = Ink.brand)
    Say(stringResource(R.string.confirm_more), color = Ink.quiet)
    Wrong(m.pairError)
}

@Composable
fun Linked(m: TaliaModel) = Page(bottom = {
    Press(stringResource(R.string.go_on), Modifier.fillMaxWidth()) { m.go(Screen.ACCESS) }
}) {
    Spacer(Modifier.size(120.dp))
    Icon(Draw.CHECK, Modifier.size(64.dp), Ink.done, 1.5f)
    Heading(stringResource(R.string.linked), style = Type.display)
    Say(stringResource(R.string.linked_more, m.session.address.removePrefix("https://")), color = Ink.quiet)
}

@Composable
fun Access(m: TaliaModel, a: Allowed) = Page(bottom = {
    Press(stringResource(R.string.start), Modifier.fillMaxWidth(), enabled = a.microphone) { m.go(Screen.HOME) }
    Press(stringResource(R.string.write_only), Modifier.fillMaxWidth(), Look.QUIET) { m.go(Screen.HOME) }
}) {
    Heading(stringResource(R.string.access_title))
    Say(stringResource(R.string.access_more), color = Ink.quiet)
    Column {
        Switch(stringResource(R.string.microphone), stringResource(R.string.microphone_why), a.microphone, a.askMicrophone)
        Switch(stringResource(R.string.notices), stringResource(R.string.notices_why), a.notices, a.askNotices)
    }
}
