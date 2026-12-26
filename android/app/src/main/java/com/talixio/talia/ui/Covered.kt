package com.talixio.talia.ui

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.talixio.talia.Light
import com.talixio.talia.R
import com.talixio.talia.TaliaModel

/** On a locked phone, in whoever's hand: the light and the app's own words. What was said, answered or awaited is not here. */
@Composable
fun Covered(m: TaliaModel) = Column(Modifier.fillMaxSize().systemBarsPadding().padding(32.dp), Arrangement.spacedBy(40.dp, Alignment.CenterVertically), Alignment.CenterHorizontally) {
    LightPress(m, 148.dp)
    Say(stringResource(when (m.light) {
        Light.LISTENING -> R.string.listening
        Light.THINKING -> R.string.thinking
        Light.WAITING, Light.FAILED -> R.string.unlock
        else -> R.string.touch
    }), Modifier.semantics { liveRegion = LiveRegionMode.Polite }, color = Ink.quiet, align = TextAlign.Center)
}
