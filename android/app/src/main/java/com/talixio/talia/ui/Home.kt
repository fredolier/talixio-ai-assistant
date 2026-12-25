package com.talixio.talia.ui

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.animateDpAsState
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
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
import androidx.compose.foundation.text.KeyboardOptions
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
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringArrayResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.talixio.talia.Light
import com.talixio.talia.R
import com.talixio.talia.Screen
import com.talixio.talia.TaliaModel
import java.util.Calendar

private val DOCK = 112.dp
private const val EVENING = 18

/** Talia's own screen: the light at rest in the middle; in the dock once there is an answer to read. */
@Composable
fun Home(m: TaliaModel) = BoxWithConstraints(Modifier.fillMaxSize().systemBarsPadding()) {
    var writing by rememberSaveable { mutableStateOf(false) }
    val answered = m.shown != null || m.held != null
    val busy = m.light == Light.LISTENING || m.light == Light.THINKING
    val size by animateDpAsState(if (answered) 64.dp else 148.dp, tween(420), label = "size")
    val middle by animateDpAsState(if (answered) maxHeight - DOCK / 2 else maxHeight * .54f, tween(420), label = "place")

    when {
        answered -> Column(Modifier.fillMaxSize().padding(top = 64.dp, bottom = DOCK).verticalScroll(rememberScrollState()).padding(start = 20.dp, end = 20.dp, top = 8.dp, bottom = 24.dp), Arrangement.spacedBy(16.dp)) { Answered(m) }
        busy || m.heard.isNotEmpty() && m.light != Light.REST -> if (m.heard.isNotEmpty()) Say("« ${m.heard} »", Modifier.padding(start = 24.dp, end = 24.dp, top = 104.dp), Type.head, lines = 5)
        else -> Greeting(m)
    }

    Row(Modifier.fillMaxWidth().padding(start = 20.dp, end = 8.dp, top = 8.dp), verticalAlignment = Alignment.CenterVertically) {
        Status(m, Modifier.weight(1f))
        IconPress(Draw.KEYBOARD, stringResource(R.string.write)) { writing = true }
        IconPress(Draw.SETTINGS, stringResource(R.string.settings)) { m.go(Screen.SETTINGS) }
    }

    val label = stringResource(if (busy || m.light == Light.SPEAKING) R.string.stop_talia else R.string.speak_talia)
    Box(Modifier.align(Alignment.TopCenter).offset(y = middle - size / 2).size(size).clickable(remember { MutableInteractionSource() }, null, role = Role.Button) { m.touch() }.semantics { contentDescription = label }) {
        Orb(m.light, m.level, m.online, size)
    }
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

    if (!answered && !busy && m.online && m.light == Light.REST) Row(Modifier.align(Alignment.BottomStart).padding(bottom = 24.dp).horizontalScroll(rememberScrollState()).padding(horizontal = 20.dp), Arrangement.spacedBy(8.dp)) {
        for (e in stringArrayResource(R.array.examples)) Say(e, Modifier.clip(CircleShape).background(Ink.calm).clickable(role = Role.Button) { m.say(e) }.padding(horizontal = 16.dp, vertical = 12.dp), Type.small)
    }
    if (!m.online && m.kept.isNotEmpty() || m.online && m.kept.isNotEmpty() && m.light != Light.THINKING)
        Press(stringResource(R.string.send_kept), Modifier.align(Alignment.BottomCenter).padding(20.dp).fillMaxWidth(), Look.SECOND, m.online, m::sendKept)
    Writing(writing, { writing = false }) { writing = false; m.write(it) }
}

@Composable
private fun Status(m: TaliaModel, modifier: Modifier) = Row(modifier, Arrangement.spacedBy(8.dp), Alignment.CenterVertically) {
    val quiet = m.online && !m.driving
    if (!quiet) Box(Modifier.size(8.dp).background(if (m.online) Ink.brand else Ink.edge, CircleShape))
    if (!quiet) Say(stringResource(if (!m.online) R.string.offline else R.string.driving), style = Type.tiny, color = Ink.quiet)
}

@Composable
private fun Greeting(m: TaliaModel) = Column(Modifier.padding(start = 24.dp, end = 24.dp, top = 88.dp), Arrangement.spacedBy(8.dp)) {
    val hour = remember { Calendar.getInstance().get(Calendar.HOUR_OF_DAY) }
    val n = m.kept.size
    Heading(stringResource(when { n > 0 -> R.string.kept; !m.online -> R.string.no_network; hour >= EVENING -> R.string.evening; else -> R.string.morning }), style = Type.display)
    if (n > 0) Say(pluralStringResource(R.plurals.kept_more, n, n), color = Ink.quiet)
    else if (!m.online) Say(stringResource(R.string.no_network_more), color = Ink.quiet)
    else if (m.waiting > 0) {
        val ask = stringResource(R.string.ask_waiting)
        Say(pluralStringResource(R.plurals.waiting, m.waiting, m.waiting), Modifier.clickable(role = Role.Button) { m.say(ask) }.padding(vertical = 4.dp), color = Ink.waiting)
    } else Say(stringResource(R.string.nothing_waits), color = Ink.quiet)
}

/** For the moments when nothing can be said aloud. */
@Composable
private fun BoxScope.Writing(open: Boolean, onClose: () -> Unit, onSend: (String) -> Unit) {
    if (open) Box(Modifier.fillMaxSize().background(Ink.background.copy(alpha = .6f)).clickable(remember { MutableInteractionSource() }, null, onClick = onClose))
    AnimatedVisibility(open, Modifier.align(Alignment.BottomCenter)) {
        var text by rememberSaveable { mutableStateOf("") }
        val focus = remember { FocusRequester() }
        LaunchedEffect(Unit) { focus.requestFocus() }
        Column(Modifier.fillMaxWidth().imePadding().clip(Shape.sheet).background(Ink.sheet).padding(20.dp).navigationBarsPadding(), Arrangement.spacedBy(16.dp)) {
            Field(text, stringResource(R.string.write), stringResource(R.string.write_hint), KeyboardOptions(KeyboardCapitalization.Sentences, autoCorrectEnabled = true, keyboardType = KeyboardType.Text, ImeAction.Send), { onSend(text) }, Modifier.focusRequester(focus)) { text = it }
            Press(stringResource(R.string.send), Modifier.fillMaxWidth(), enabled = text.isNotBlank()) { onSend(text) }
        }
    }
}
