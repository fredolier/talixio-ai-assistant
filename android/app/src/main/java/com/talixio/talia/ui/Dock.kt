package com.talixio.talia.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import com.talixio.talia.Light
import com.talixio.talia.R
import com.talixio.talia.Screen
import com.talixio.talia.TaliaModel

/** Under every screen of use: what waits for the person, the light, what is worked on. */
val DOCK = 112.dp
val DOCKED = 64.dp
private const val MOST = 99

@Composable
fun Dock(m: TaliaModel, modifier: Modifier = Modifier) = Row(modifier.fillMaxWidth().height(DOCK), verticalAlignment = Alignment.CenterVertically) {
    val waits = if (m.waiting > 0) pluralStringResource(R.plurals.waiting, m.waiting, m.waiting) else ""
    Tab(Draw.INBOX, stringResource(R.string.todo), m.screen == Screen.TODO || m.screen == Screen.TODO_ONE, m.waiting, waits, Modifier.weight(1f)) { m.openList(Screen.TODO) }
    Spacer(Modifier.width(DOCKED + 24.dp))
    Tab(Draw.GOALS, stringResource(R.string.goals), m.screen == Screen.GOALS || m.screen == Screen.GOAL_ONE, 0, "", Modifier.weight(1f)) { m.openList(Screen.GOALS) }
}

@Composable
private fun Tab(icon: String, name: String, here: Boolean, count: Int, more: String, modifier: Modifier, onTouch: () -> Unit) {
    val color = if (here) Ink.text else Ink.quiet
    Column(modifier.clip(CircleShape).clickable(role = Role.Tab, onClick = onTouch).semantics { selected = here; if (more.isNotEmpty()) contentDescription = more }.heightIn(min = 64.dp).padding(vertical = 8.dp),
        Arrangement.spacedBy(4.dp, Alignment.CenterVertically), Alignment.CenterHorizontally) {
        Box {
            Icon(icon, color = color)
            if (count > 0) Box(Modifier.align(Alignment.TopEnd).padding(start = 18.dp).heightIn(min = 18.dp).widthIn(min = 18.dp).background(Ink.waiting, CircleShape).padding(horizontal = 4.dp), Alignment.Center) {
                Say(if (count > MOST) "$MOST+" else count.toString(), style = Type.badge, color = Ink.background, align = TextAlign.Center)
            }
        }
        Say(name, style = Type.tiny, color = color)
    }
}

/** The light, to speak or to stop. */
@Composable
fun LightPress(m: TaliaModel, size: Dp, modifier: Modifier = Modifier) {
    val busy = m.light == Light.LISTENING || m.light == Light.THINKING || m.light == Light.SPEAKING
    val label = stringResource(if (busy) R.string.stop_talia else R.string.speak_talia)
    Box(modifier.size(size).clickable(remember { MutableInteractionSource() }, null, role = Role.Button) { m.touch() }.semantics { contentDescription = label }) {
        Orb(m.light, m.level, m.online, size)
    }
}
