package com.talixio.talia.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.unit.dp
import com.talixio.talia.Light
import com.talixio.talia.PcModel
import com.talixio.talia.R
import com.talixio.talia.waits
import kotlinx.coroutines.delay

private const val READ_MS = 12_000L
private const val NOTHING_MS = 2_500L

/** « Talia » said from afar, her window closed: what she hears and answers, in the corner of the screen. */
@Composable
fun Bubble(m: PcModel, open: () -> Unit) {
    val said = m.shown?.said ?: ""
    val rest = m.light == Light.REST || m.light == Light.FAILED
    val waits = m.shown?.card.waits() || m.held != null
    LaunchedEffect(rest, said, waits) { if (rest && !waits) { delay(if (said.isEmpty() && m.hint.isEmpty()) NOTHING_MS else READ_MS); m.closeBubble() } }
    val round = RoundedCornerShape(16.dp)
    Column(Modifier.fillMaxSize().clip(round).background(Ink.sheet).border(1.dp, Ink.line, round).padding(20.dp), Arrangement.SpaceBetween) {
        Row(horizontalArrangement = Arrangement.spacedBy(20.dp), verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.padding(8.dp).size(36.dp)) { LightPress(m, 36.dp) }
            Say(when {
                m.hint.isNotEmpty() -> m.hint
                m.heard.isNotEmpty() -> "« ${m.heard} »"
                m.light == Light.LISTENING -> stringResource(R.string.listening)
                m.light == Light.THINKING -> stringResource(R.string.thinking)
                else -> stringResource(R.string.not_understood)
            }, Modifier.weight(1f), lines = 2)
        }
        if (said.isNotEmpty()) Say(said, Modifier.padding(vertical = 8.dp), Type.strong, lines = 3)
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            Press(stringResource(R.string.thanks), Modifier.weight(1f), Look.SECOND) { m.closeBubble() }
            Press(stringResource(R.string.see_more), Modifier.weight(1f)) { m.closeBubble(quiet = false); open() }
        }
    }
}
