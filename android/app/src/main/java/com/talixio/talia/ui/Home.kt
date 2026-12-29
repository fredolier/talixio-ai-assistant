package com.talixio.talia.ui

import android.content.ContentResolver
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.animateDpAsState
import androidx.compose.animation.core.tween
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.content.ReceiveContentListener
import androidx.compose.foundation.content.consume
import androidx.compose.foundation.content.contentReceiver
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.talixio.talia.Light
import com.talixio.talia.MeetingService
import com.talixio.talia.R
import com.talixio.talia.Screen
import com.talixio.talia.TaliaModel

private const val LONG = 120 // letters

/** Talia's own screen: the light at rest in the middle; in the dock once there is an answer to read. */
@Composable
fun Home(m: TaliaModel) = BoxWithConstraints(Modifier.fillMaxSize().systemBarsPadding()) {
    var writing by rememberSaveable { mutableStateOf(false) }
    LaunchedEffect(m.correcting) { if (m.correcting) { writing = true; m.correcting = false } }
    val answered = m.shown != null || m.held != null
    val busy = m.light == Light.LISTENING || m.light == Light.THINKING
    val size by animateDpAsState(if (answered) 64.dp else 148.dp, tween(420), label = "size")
    val middle by animateDpAsState(if (answered) maxHeight - DOCK / 2 else maxHeight * .54f, tween(420), label = "place")

    when {
        answered -> Column(Modifier.fillMaxSize().padding(top = 64.dp, bottom = DOCK).verticalScroll(rememberScrollState()).padding(start = 20.dp, end = 20.dp, top = 8.dp, bottom = 24.dp), Arrangement.spacedBy(16.dp)) { Answered(m) }
        m.dictating -> {}
        // what was said stays whole in sight while she works on it
        busy || m.heard.isNotEmpty() && m.light != Light.REST -> if (m.heard.isNotEmpty()) Say("« ${m.heard} »", Modifier.padding(start = 24.dp, end = 24.dp, top = 104.dp), if (m.heard.length > LONG) Type.body else Type.head, lines = if (m.heard.length > LONG) 11 else 5)
        else -> Greeting(m, Modifier.padding(start = 24.dp, end = 24.dp, top = 88.dp))
    }

    Row(Modifier.fillMaxWidth().padding(start = 20.dp, end = 8.dp, top = 8.dp), verticalAlignment = Alignment.CenterVertically) {
        Status(m, Modifier.weight(1f))
        IconPress(Draw.MEETING, stringResource(R.string.meeting)) { m.openList(Screen.MEETING) }
        IconPress(Draw.KEYBOARD, stringResource(R.string.write)) { writing = true }
        IconPress(Draw.SETTINGS, stringResource(R.string.settings)) { m.go(Screen.SETTINGS) }
    }

    Dock(m, Modifier.align(Alignment.BottomCenter))
    LightPress(m, size, Modifier.align(Alignment.TopCenter).offset(y = middle - size / 2))
    val under = m.hint.ifEmpty { stringResource(when {
        m.light == Light.LISTENING -> R.string.listening
        m.light == Light.THINKING -> R.string.thinking
        answered || m.light != Light.REST -> R.string.empty
        !m.online -> R.string.touch_to_dictate
        m.session.wake -> R.string.touch_or_say
        else -> R.string.touch
    }) }
    if (!answered) Say(under, Modifier.align(Alignment.TopCenter).offset(y = middle + 118.dp).padding(horizontal = 32.dp).semantics { liveRegion = LiveRegionMode.Polite }, color = Ink.quiet, align = TextAlign.Center)
    else if (under.isNotEmpty()) Say(under, Modifier.align(Alignment.BottomCenter).padding(bottom = 104.dp).background(Ink.sheet, CircleShape).padding(horizontal = 16.dp, vertical = 8.dp).semantics { liveRegion = LiveRegionMode.Polite }, Type.small, Ink.quiet)

    if (!answered && !busy && m.online && m.light == Light.REST) Row(Modifier.align(Alignment.BottomStart).padding(bottom = DOCK).horizontalScroll(rememberScrollState()).padding(horizontal = 20.dp), Arrangement.spacedBy(8.dp)) {
        for (e in stringArrayResource(R.array.examples)) Say(e, Modifier.clip(CircleShape).background(Ink.calm).clickable(role = Role.Button) { m.say(e) }.padding(horizontal = 16.dp, vertical = 12.dp), Type.small)
    }
    if (!m.online && m.kept.isNotEmpty() || m.online && m.kept.isNotEmpty() && m.light != Light.THINKING)
        Press(stringResource(R.string.send_kept), Modifier.align(Alignment.BottomCenter).padding(start = 20.dp, end = 20.dp, bottom = DOCK).fillMaxWidth(), Look.SECOND, m.online, m::sendKept)
    Writing(m, writing) { writing = false }
}

@Composable
private fun Status(m: TaliaModel, modifier: Modifier) = Row(modifier, Arrangement.spacedBy(8.dp), Alignment.CenterVertically) {
    if (MeetingService.now != null || m.summarised) { MeetingLine(m); return@Row }
    val quiet = m.online && !m.driving
    if (!quiet) Box(Modifier.size(8.dp).background(if (m.online) Ink.brand else Ink.edge, CircleShape))
    if (!quiet) Say(stringResource(if (!m.online) R.string.offline else R.string.driving), style = Type.tiny, color = Ink.quiet)
}

/** For the moments when nothing can be said aloud, or for what is better pasted. The keyboard's Enter starts a line; the button sends. */
@OptIn(ExperimentalFoundationApi::class)
@Composable
private fun BoxScope.Writing(m: TaliaModel, open: Boolean, onClose: () -> Unit) {
    val choose = rememberLauncherForActivityResult(ActivityResultContracts.GetMultipleContents()) { m.attachContent(it) }
    val receive = remember(m) { ReceiveContentListener { given ->
        val files = mutableListOf<Uri>()
        given.consume { item -> item.uri?.takeIf { it.scheme == ContentResolver.SCHEME_CONTENT }?.let(files::add) ?: false }.also { m.attachContent(files) } // the words left go in the field
    } }
    if (open) Box(Modifier.fillMaxSize().background(Ink.background.copy(alpha = .6f)).clickable(remember { MutableInteractionSource() }, null, onClick = onClose))
    AnimatedVisibility(open, Modifier.align(Alignment.BottomCenter)) {
        val focus = remember { FocusRequester() }
        LaunchedEffect(Unit) { focus.requestFocus() }
        Column(Modifier.fillMaxWidth().imePadding().clip(Shape.sheet).background(Ink.sheet).padding(20.dp).navigationBarsPadding(), Arrangement.spacedBy(16.dp)) {
            DraftFiles(m.draft)
            DraftField(m.draft, 56.dp, Shape.card, Modifier.fillMaxWidth().focusRequester(focus).contentReceiver(receive))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                IconPress(Draw.CLIP, stringResource(R.string.attach)) { choose.launch("*/*") }
                Press(stringResource(R.string.send), Modifier.weight(1f), enabled = m.draft.ready) { onClose(); m.send() }
            }
        }
    }
}
