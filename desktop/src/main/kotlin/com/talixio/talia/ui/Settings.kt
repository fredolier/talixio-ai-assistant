package com.talixio.talia.ui

import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.unit.dp
import com.talixio.talia.PcModel
import com.talixio.talia.R
import com.talixio.talia.Screen
import com.talixio.talia.Startup
import com.talixio.talia.Wake

@Composable
fun Settings(m: PcModel) = Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 20.dp, end = 20.dp, top = 12.dp, bottom = 24.dp)) {
    val s = m.session
    val web = LocalUriHandler.current
    var aloud by remember { mutableStateOf(s.aloud) }
    var sounds by remember { mutableStateOf(s.sounds) }
    var again by remember { mutableStateOf(s.again) }
    var quick by remember { mutableStateOf(s.quick) }
    var tell by remember { mutableStateOf(s.tell) }
    var startup by remember { mutableStateOf(Startup.on()) }
    var leaving by remember { mutableStateOf(false) }
    Row(Modifier.offset(x = (-12).dp), verticalAlignment = Alignment.CenterVertically) { IconPress(Draw.BACK, stringResource(R.string.back), m::back); Heading(stringResource(R.string.settings), style = Type.title) }
    Part(stringResource(R.string.my_voice))
    Switch(stringResource(R.string.wake), stringResource(when (m.wakeState) { Wake.State.NO_MODEL -> R.string.wake_no_model; Wake.State.NO_MICROPHONE -> m.wakeWhy.words; else -> R.string.wake_why }), m.wake) { m.listenFor(!m.wake) }
    Switch(stringResource(R.string.aloud), "", aloud) { aloud = !aloud; s.aloud = aloud }
    Switch(stringResource(R.string.again), stringResource(R.string.again_why), again) { again = !again; s.again = again }
    Switch(stringResource(R.string.quick), stringResource(R.string.quick_why), quick) { quick = !quick; s.quick = quick }
    Switch(stringResource(R.string.sounds), "", sounds) { sounds = !sounds; s.sounds = sounds }
    Row_(stringResource(R.string.sound_check), m.soundNote.ifEmpty { stringResource(R.string.sound_check_why) }, stringResource(R.string.sound_try), onTouch = m::trySound)
    Part(stringResource(R.string.at_hand))
    if (Startup.possible) Switch(stringResource(R.string.with_windows), stringResource(R.string.with_windows_why), startup) { Startup.set(!startup); startup = Startup.on() }
    Switch(stringResource(R.string.tell), stringResource(R.string.tell_pc_why), tell) { tell = !tell; s.tell = tell }
    Part(stringResource(R.string.on_this_pc))
    Switch(stringResource(R.string.acts), stringResource(R.string.acts_why), m.acts) { m.letAct(!m.acts) }
    if (m.traces.isNotEmpty()) Row_(stringResource(R.string.acted_last), m.traces.joinToString("\n"), "")
    Part(stringResource(R.string.my_assistant))
    Row_(s.address.removePrefix("https://"), stringResource(R.string.linked_version, s.version), stringResource(R.string.open)) { web.openUri(s.address + "/") }
    if (m.update.isNotEmpty()) Row_(stringResource(R.string.update, m.update), stringResource(R.string.update_more), stringResource(R.string.get)) { web.openUri(s.address + "/#talia/get") }
    Row_(stringResource(R.string.server_change), "", stringResource(R.string.change)) { m.go(Screen.ADDRESS) }
    Row_(stringResource(if (leaving) R.string.disconnect_sure else R.string.disconnect), if (leaving) stringResource(R.string.disconnect_more) else "", "", Ink.wrong) { if (leaving) m.disconnect() else leaving = true }
}
