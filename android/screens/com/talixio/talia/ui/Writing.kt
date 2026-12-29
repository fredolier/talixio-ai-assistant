package com.talixio.talia.ui

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.text.input.TextFieldLineLimits
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Shape as Outline
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import com.talixio.talia.Draft
import com.talixio.talia.R
import com.talixio.talia.Screen
import com.talixio.talia.Talk

private const val LINES = 6
private val DICTATED = 200.dp

/** What is being said, written as it comes, and what to do with it. */
@Composable
fun Dictated(m: Talk, modifier: Modifier = Modifier) {
    if (!m.dictating) return
    val scroll = rememberScrollState()
    LaunchedEffect(m.heard, scroll.maxValue) { scroll.animateScrollTo(scroll.maxValue) } // the last words stay in sight
    Column(modifier.fillMaxWidth().clip(Shape.sheet).background(Ink.sheet).padding(20.dp), Arrangement.spacedBy(16.dp)) {
        Box(Modifier.fillMaxWidth().heightIn(max = DICTATED).verticalScroll(scroll).semantics { liveRegion = LiveRegionMode.Polite }) {
            if (m.heard.isEmpty()) Say(m.hint.ifEmpty { stringResource(if (m.byHand) R.string.speak_send else R.string.speak_alone) }, color = Ink.quiet) else Say(m.heard, style = Type.title)
        }
        if (m.screen != Screen.HOME && m.heard.isNotEmpty()) Say(m.hint.ifEmpty { stringResource(R.string.listening) }, style = Type.small, color = Ink.quiet) // at home, it is under the light
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
            Press(stringResource(R.string.cancel), look = Look.QUIET, onClick = m::cancelDictation)
            if (m.byHand) Press(stringResource(R.string.correct), look = Look.SECOND, enabled = m.heard.isNotEmpty(), onClick = m::correct)
            Press(stringResource(R.string.send), Modifier.weight(1f), onClick = m::submit)
        }
    }
}

/** The message's words, on as many lines as they have; beyond [LINES] they scroll. [modifier]: what each device does of a paste. */
@Composable
fun DraftField(draft: Draft, height: Dp, shape: Outline, modifier: Modifier) {
    val label = stringResource(R.string.write)
    BasicTextField(draft.text, modifier.semantics { contentDescription = label }, textStyle = Type.body.copy(color = Ink.text), cursorBrush = SolidColor(Ink.brand),
        keyboardOptions = KeyboardOptions(KeyboardCapitalization.Sentences), lineLimits = TextFieldLineLimits.MultiLine(1, LINES), decorator = { inner ->
            Box(Modifier.fillMaxWidth().heightIn(min = height).border(1.dp, Ink.edge, shape).padding(horizontal = 20.dp, vertical = 11.dp), Alignment.CenterStart) {
                if (draft.text.text.isEmpty()) Say(stringResource(R.string.write_hint), color = Ink.quiet)
                inner()
            }
        })
}

/** What goes with the message, each with its cross; and why a file is not there. */
@Composable
fun DraftFiles(draft: Draft, modifier: Modifier = Modifier) {
    if (draft.files.isEmpty() && draft.note.isEmpty() && draft.reading == 0) return
    Column(modifier.fillMaxWidth(), Arrangement.spacedBy(8.dp)) {
        if (draft.files.isNotEmpty()) Row(Modifier.horizontalScroll(rememberScrollState()), Arrangement.spacedBy(8.dp)) {
            for (f in draft.files) Row(Modifier.clip(Shape.card).background(Ink.calm).heightIn(min = 56.dp), verticalAlignment = Alignment.CenterVertically) {
                if (f.picture != null) Image(f.picture, f.name, Modifier.size(56.dp), contentScale = ContentScale.Crop)
                else Say(f.name, Modifier.padding(start = 16.dp).widthIn(max = 180.dp), Type.small, lines = 1)
                IconPress(Draw.CROSS, stringResource(R.string.remove_file, f.name)) { draft.files.remove(f); draft.note = "" }
            }
        }
        val note = draft.note.ifEmpty { if (draft.reading > 0) stringResource(R.string.reading_file) else "" }
        if (note.isNotEmpty()) Say(note, Modifier.semantics { liveRegion = LiveRegionMode.Polite }, Type.small, Ink.quiet)
    }
}
