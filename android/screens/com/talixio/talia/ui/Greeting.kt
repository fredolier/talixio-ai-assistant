package com.talixio.talia.ui

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.unit.dp
import com.talixio.talia.R
import com.talixio.talia.Screen
import com.talixio.talia.Talk
import java.util.Calendar

private const val EVENING = 18

@Composable
fun Greeting(m: Talk, modifier: Modifier = Modifier) = Column(modifier, Arrangement.spacedBy(8.dp)) {
    val hour = remember { Calendar.getInstance().get(Calendar.HOUR_OF_DAY) }
    val n = m.kept.size
    Heading(stringResource(when { n > 0 -> R.string.kept; !m.online -> R.string.no_network; hour >= EVENING -> R.string.evening; else -> R.string.morning }), style = Type.display)
    if (n > 0) Say(pluralStringResource(R.plurals.kept_more, n, n), color = Ink.quiet)
    else if (!m.online) Say(stringResource(R.string.no_network_more), color = Ink.quiet)
    else if (m.waiting > 0) Say(pluralStringResource(R.plurals.waiting, m.waiting, m.waiting), Modifier.clickable(role = Role.Button) { m.openList(Screen.TODO) }.padding(vertical = 4.dp), color = Ink.waiting)
    else Say(stringResource(R.string.nothing_waits), color = Ink.quiet)
}
