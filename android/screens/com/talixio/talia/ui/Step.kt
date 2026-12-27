package com.talixio.talia.ui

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
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp
import com.talixio.talia.R

/** [bottom]: the buttons, under the thumb; the page scrolls when the text is large or the keyboard is open. */
@Composable
fun Step(onBack: (() -> Unit)? = null, bottom: @Composable ColumnScope.() -> Unit = {}, content: @Composable ColumnScope.() -> Unit) =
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
fun Wrong(text: String) { if (text.isNotEmpty()) Say(text, Modifier.semantics { liveRegion = LiveRegionMode.Polite }, Type.small, Ink.wrong) }
