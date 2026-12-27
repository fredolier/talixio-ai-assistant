package com.talixio.talia.ui

import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.systemBarsPadding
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
import com.talixio.talia.Quick
import com.talixio.talia.R
import com.talixio.talia.Screen
import com.talixio.talia.TaliaModel

/** What Android lets Talia do, and how to ask for more (MainActivity). */
class Allowed(val microphone: Boolean, val notices: Boolean, val wake: Boolean, val askMicrophone: () -> Unit, val askNotices: () -> Unit, val setWake: (Boolean) -> Unit, val version: String)

@Composable
fun Settings(m: TaliaModel, a: Allowed, q: Quick) = Column(Modifier.fillMaxSize().systemBarsPadding().verticalScroll(rememberScrollState()).padding(start = 20.dp, end = 20.dp, top = 12.dp, bottom = 24.dp)) {
    val s = m.session
    val web = LocalUriHandler.current
    var aloud by remember { mutableStateOf(s.aloud) }
    var sounds by remember { mutableStateOf(s.sounds) }
    var again by remember { mutableStateOf(s.again) }
    var quick by remember { mutableStateOf(s.quick) }
    var tell by remember { mutableStateOf(s.tell) }
    var leaving by remember { mutableStateOf(false) }
    Row(Modifier.offset(x = (-12).dp), verticalAlignment = Alignment.CenterVertically) { IconPress(Draw.BACK, stringResource(R.string.back), m::back); Heading(stringResource(R.string.settings), style = Type.title) }
    Part(stringResource(R.string.my_voice))
    Switch(stringResource(R.string.wake), stringResource(R.string.wake_why), a.wake) { a.setWake(!a.wake) }
    Switch(stringResource(R.string.aloud), "", aloud) { aloud = !aloud; s.aloud = aloud }
    Switch(stringResource(R.string.again), stringResource(R.string.again_why), again) { again = !again; s.again = again }
    Switch(stringResource(R.string.quick), stringResource(R.string.quick_why), quick) { quick = !quick; s.quick = quick }
    Switch(stringResource(R.string.sounds), "", sounds) { sounds = !sounds; s.sounds = sounds }
    Part(stringResource(R.string.at_hand))
    Switch(stringResource(R.string.notices), stringResource(R.string.notices_why), a.notices, a.askNotices)
    if (a.notices) Switch(stringResource(R.string.tell), stringResource(R.string.tell_why), tell) { tell = !tell; s.tell = tell }
    Row_(stringResource(R.string.side_button), stringResource(if (q.assistant) R.string.side_button_on else R.string.side_button_why), stringResource(if (q.assistant) R.string.change else R.string.choose), onTouch = q::chooseAssistant)
    Row_(stringResource(R.string.headset), stringResource(R.string.headset_why), "")
    if (q.canAddTile) Row_(stringResource(R.string.tile), stringResource(R.string.tile_why), stringResource(R.string.add), onTouch = q::addTile)
    if (q.canAddWidget) Row_(stringResource(R.string.widget), stringResource(R.string.widget_why), stringResource(R.string.add), onTouch = q::addWidget)
    Part(stringResource(R.string.my_assistant))
    Row_(s.address.removePrefix("https://"), stringResource(R.string.linked_version, a.version), stringResource(R.string.change)) { m.go(Screen.SCAN) }
    if (m.update.isNotEmpty()) Row_(stringResource(R.string.update, m.update), stringResource(R.string.update_more), stringResource(R.string.get)) { web.openUri(s.address + "/#talia/get") }
    Row_(stringResource(R.string.whole), stringResource(R.string.whole_why), stringResource(R.string.open)) { web.openUri(s.address + "/") }
    Row_(stringResource(if (leaving) R.string.disconnect_sure else R.string.disconnect), if (leaving) stringResource(R.string.disconnect_more) else "", "", Ink.wrong) { if (leaving) m.disconnect() else leaving = true }
}
