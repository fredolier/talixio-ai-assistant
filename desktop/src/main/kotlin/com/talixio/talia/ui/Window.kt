package com.talixio.talia.ui

import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.draganddrop.dragAndDropTarget
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.ExperimentalComposeUiApi
import androidx.compose.ui.Modifier
import androidx.compose.ui.draganddrop.DragAndDropEvent
import androidx.compose.ui.draganddrop.DragAndDropTarget
import androidx.compose.ui.draganddrop.awtTransferable
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.input.key.Key
import androidx.compose.ui.input.key.KeyEvent
import androidx.compose.ui.input.key.KeyEventType
import androidx.compose.ui.input.key.isCtrlPressed
import androidx.compose.ui.input.key.isShiftPressed
import androidx.compose.ui.input.key.key
import androidx.compose.ui.input.key.onPreviewKeyEvent
import androidx.compose.ui.input.key.type
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.talixio.talia.Light
import com.talixio.talia.Microphone
import com.talixio.talia.PcModel
import com.talixio.talia.R
import com.talixio.talia.Screen
import com.talixio.talia.core.Goal

/** From this width, what waits and the objectives stay beside the conversation. */
private val WIDE = 1000.dp
private val SIDE = 320.dp
private val READ = 640.dp // no line longer than the eye follows
private val WRITING = 76.dp
private const val SEND = "M12 19V5M5 12l7-7 7 7"
/** Under a list, in the narrow window: the field, then the dock, as at home. */
private fun underneath(m: PcModel) = Under(DOCK + WRITING, m::back) { Column(Modifier.align(Alignment.BottomCenter).background(Ink.background)) { Writing(m); Foot(m) } }

/** Talia's window, whatever it shows. */
@Composable
fun TaliaWindow(m: PcModel) = BoxWithConstraints(Modifier.fillMaxSize().background(Ink.background)) {
    val wide = maxWidth >= WIDE
    LaunchedEffect(wide) { m.wide = wide }
    when (m.screen) {
        Screen.WELCOME, Screen.SCAN, Screen.CONFIRM -> Middle { Hello(m) }
        Screen.ADDRESS -> Middle { WhichAddress(m) }
        Screen.LINKED, Screen.ACCESS -> Middle { Linked(m) }
        Screen.SETTINGS -> Middle { Settings(m) }
        else -> Box(Modifier.fillMaxSize().drops(m)) { if (wide) Wide(m) else Narrow(m) }
    }
}

@Composable
private fun Middle(content: @Composable () -> Unit) = Box(Modifier.fillMaxSize(), Alignment.TopCenter) { Box(Modifier.widthIn(max = READ).fillMaxSize()) { content() } }

@Composable
private fun Narrow(m: PcModel) = when (m.screen) {
    Screen.TODO, Screen.TODO_ONE -> Todos(m, underneath(m))
    Screen.GOALS, Screen.GOAL_ONE -> Goals(m, underneath(m))
    else -> Column(Modifier.fillMaxSize()) { Conversation(m, Modifier.weight(1f)); Writing(m); Foot(m, light = m.answered) }
}

@Composable
private fun Wide(m: PcModel) = Row(Modifier.fillMaxSize()) {
    Side { TodoList(m) }
    Box(Modifier.width(1.dp).fillMaxHeight().background(Ink.line))
    Box(Modifier.weight(1f).fillMaxHeight(), Alignment.TopCenter) {
        Column(Modifier.widthIn(max = READ).fillMaxSize()) {
            val todo = m.oneTodo.takeIf { m.screen == Screen.TODO_ONE }
            val goal = m.oneGoal.takeIf { m.screen == Screen.GOAL_ONE }
            if (todo != null || goal != null) Column(Modifier.weight(1f).fillMaxWidth().verticalScroll(rememberScrollState()).padding(20.dp), Arrangement.spacedBy(16.dp)) {
                IconPress(Draw.BACK, stringResource(R.string.back)) { m.go(Screen.HOME) }
                if (todo != null) OneTodo(m, todo) else if (goal != null) OneGoal(m, goal)
            } else Conversation(m, Modifier.weight(1f))
            if (todo != null) Beside(m)
            Writing(m)
            if (m.answered || todo != null || goal != null) Box(Modifier.fillMaxWidth().height(DOCK), Alignment.Center) { LightPress(m, DOCKED) } else Spacer(Modifier.height(24.dp))
        }
    }
    Box(Modifier.width(1.dp).fillMaxHeight().background(Ink.line))
    Side { GoalList(m) }
}

@Composable
private fun Side(content: @Composable ColumnScope.() -> Unit) =
    Column(Modifier.width(SIDE).fillMaxHeight().verticalScroll(rememberScrollState()).padding(horizontal = 20.dp).padding(bottom = 24.dp), Arrangement.spacedBy(16.dp), content = content)

private val PcModel.answered get() = shown != null || held != null

@Composable
private fun Conversation(m: PcModel, modifier: Modifier) = Column(modifier.fillMaxWidth()) {
    Row(Modifier.fillMaxWidth().padding(start = 24.dp, end = 12.dp, top = 8.dp), verticalAlignment = Alignment.CenterVertically) {
        Status(m, Modifier.weight(1f))
        if (m.answered) IconPress(Draw.BACK, stringResource(R.string.back), m::clear)
        IconPress(Draw.SETTINGS, stringResource(R.string.settings)) { m.go(Screen.SETTINGS) }
    }
    if (m.answered) {
        Column(Modifier.weight(1f).fillMaxWidth().verticalScroll(rememberScrollState()).padding(horizontal = 20.dp, vertical = 12.dp), Arrangement.spacedBy(16.dp)) { Answered(m) }
        if (m.hint.isNotEmpty()) Hint(m.hint, Modifier.align(Alignment.CenterHorizontally).padding(vertical = 8.dp))
    } else Resting(m)
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun ColumnScope.Resting(m: PcModel) {
    val busy = m.light == Light.LISTENING || m.light == Light.THINKING
    if (busy || m.heard.isNotEmpty() && m.light != Light.REST) Box(Modifier.padding(horizontal = 24.dp, vertical = 12.dp)) { if (m.heard.isNotEmpty() && !m.dictating) Say("« ${m.heard} »", style = Type.head, lines = 4) }
    else Greeting(m, Modifier.padding(horizontal = 24.dp, vertical = 12.dp))
    BoxWithConstraints(Modifier.weight(1f).fillMaxWidth(), Alignment.Center) {
        val height = maxHeight
        // a low window keeps all of the light, and the words under it
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            LightPress(m, minOf(132.dp, height * .5f))
            Spacer(Modifier.height(minOf(44.dp, height * .16f)))
            Hint(m.hint.ifEmpty { stringResource(when {
                m.light == Light.LISTENING -> R.string.listening
                m.light == Light.THINKING -> R.string.thinking
                m.light != Light.REST -> R.string.empty
                !m.online -> R.string.touch_to_dictate
                m.wake -> R.string.touch_or_say
                else -> R.string.touch
            }) }, Modifier.padding(horizontal = 32.dp))
            if (m.light == Light.FAILED && (m.noMicrophone == Microphone.Why.REFUSED || m.noMicrophone == Microphone.Why.NONE)) Press(stringResource(R.string.open_windows_settings), Modifier.padding(top = 16.dp), Look.SECOND, onClick = m::openMicrophoneSettings)
        }
    }
    if (m.online && m.kept.isNotEmpty()) Press(stringResource(R.string.send_kept), Modifier.padding(horizontal = 20.dp).fillMaxWidth(), Look.SECOND, onClick = m::sendKept)
    else if (!busy && m.online && m.light == Light.REST) FlowRow(Modifier.fillMaxWidth().padding(horizontal = 20.dp), Arrangement.spacedBy(8.dp, Alignment.CenterHorizontally), Arrangement.spacedBy(8.dp)) {
        for (e in stringArrayResource(R.array.examples).take(EXAMPLES)) Say(e, Modifier.clip(CircleShape).background(Ink.calm).clickable(role = Role.Button) { m.say(e) }.padding(horizontal = 14.dp, vertical = 8.dp), Type.small)
    }
}
private const val EXAMPLES = 3

@Composable
private fun Hint(text: String, modifier: Modifier) = Say(text, modifier.semantics { liveRegion = LiveRegionMode.Polite }, color = Ink.quiet, align = TextAlign.Center)

@Composable
private fun Status(m: PcModel, modifier: Modifier) = Row(modifier, Arrangement.spacedBy(8.dp), Alignment.CenterVertically) {
    val works = m.goals.orEmpty().count { it.look == Goal.Look.WORKS }
    val text = when {
        !m.online -> stringResource(R.string.offline)
        m.driving -> stringResource(R.string.driving)
        works == 1 -> stringResource(R.string.working_one)
        works > 1 -> stringResource(R.string.working, works)
        else -> return@Row
    }
    Box(Modifier.size(8.dp).background(if (m.online) Ink.brand else Ink.edge, CircleShape))
    Say(text, style = Type.tiny, color = Ink.quiet, lines = 1)
}

val KeyEvent.pastes get() = type == KeyEventType.KeyDown && (key == Key.V && isCtrlPressed || key == Key.Insert && isShiftPressed)

/** Always there: at work, writing is often easier than speaking. Enter sends, Shift + Enter starts a line; a picture or a file is pasted, dropped or chosen. */
@Composable
private fun Writing(m: PcModel) = if (m.dictating) Dictated(m) else Column(Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 12.dp), Arrangement.spacedBy(8.dp)) {
    DraftFiles(m.draft)
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.Bottom) {
        IconPress(Draw.CLIP, stringResource(R.string.attach), m::chooseFiles)
        DraftField(m.draft, 48.dp, RoundedCornerShape(24.dp), Modifier.weight(1f).onPreviewKeyEvent { e ->
            when {
                e.type != KeyEventType.KeyDown -> false
                e.key == Key.Enter || e.key == Key.NumPadEnter -> { if (e.isShiftPressed) m.draft.newLine() else m.send(); true }
                else -> e.pastes && m.paste()
            }
        })
        val name = stringResource(R.string.send)
        Box(Modifier.size(48.dp).clip(CircleShape).background(Ink.calm).alpha(if (m.draft.ready) 1f else .5f).clickable(m.draft.ready, role = Role.Button, onClick = m::send).semantics { contentDescription = name }, Alignment.Center) { Icon(SEND, color = Ink.text) }
    }
}

/** Files dropped anywhere on the conversation. */
@OptIn(ExperimentalFoundationApi::class, ExperimentalComposeUiApi::class)
@Composable
private fun Modifier.drops(m: PcModel) = dragAndDropTarget({ true }, remember(m) { object : DragAndDropTarget { override fun onDrop(event: DragAndDropEvent) = m.give(event.awtTransferable) } })

@Composable
private fun Foot(m: PcModel, light: Boolean = true) = Box(Modifier.fillMaxWidth().height(DOCK), Alignment.Center) { Dock(m); if (light) LightPress(m, DOCKED) }
