package com.talixio.talia.ui

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.gestures.detectTransformGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.layout.wrapContentHeight
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.clipToBounds
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.TransformOrigin
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.unit.dp
import com.talixio.talia.R
import com.talixio.talia.core.Mark
import com.talixio.talia.core.Show

private const val LARGEST = 6f
private const val CLOSER = 2.5f

/** Mockups and texts to look at, each with its own answer: it suits the person, or what to change. */
@Composable
fun Shows(shows: List<Show>, marks: List<Mark>, picture: suspend (Int) -> ImageBitmap?, address: String, onMark: (Int, Mark) -> Unit) {
    val web = LocalUriHandler.current
    var full by remember { mutableIntStateOf(-1) }
    shows.forEachIndexed { i, s ->
        val mark = marks[i]
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Say(s.name, style = Type.strong)
            when (s.look) {
                Show.Look.PICTURE -> Picture(s, picture) { full = i }
                Show.Look.TEXT -> Column(Modifier.fillMaxWidth().clip(Shape.card).background(Ink.calm).padding(16.dp)) { Details(s.text, address) }
                Show.Look.ELSEWHERE -> Press(stringResource(R.string.open_assistant), Modifier.fillMaxWidth(), Look.SECOND) { web.openUri("$address/#file/${s.file}") }
            }
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                Box(Modifier.weight(1f)) { Tick(stringResource(R.string.suits_me), mark.ok == true, false, false) { onMark(i, mark.copy(ok = true)) } }
                Box(Modifier.weight(1f)) { Tick(stringResource(R.string.to_change), mark.ok == false, false, false) { onMark(i, mark.copy(ok = false)) } }
            }
            if (mark.ok == false) What(s, mark) { onMark(i, it) }
        }
    }
    val s = shows.getOrNull(full) ?: return
    val pictures = shows.indices.filter { shows[it].look == Show.Look.PICTURE }
    WholeWindow({ full = -1 }) {
        FullScreen(s, "${pictures.indexOf(full) + 1} / ${pictures.size}".takeIf { pictures.size > 1 } ?: "", marks[full], picture, { onMark(full, it) }) {
            full = pictures.firstOrNull { it > full && !marks[it].said } ?: -1
        }
    }
}

@Composable
private fun What(s: Show, mark: Mark, onMark: (Mark) -> Unit) {
    val hint = stringResource(R.string.what_to_change)
    Field(mark.text, "$hint, ${s.name}", hint, KeyboardOptions(KeyboardCapitalization.Sentences, imeAction = ImeAction.Done), {}) { onMark(mark.copy(text = it)) }
}

/** null while it is read; read again when the same file was sent anew. */
@Composable
internal fun read(s: Show, picture: suspend (Int) -> ImageBitmap?) = produceState<Result<ImageBitmap?>?>(null, s.file, s.content) { value = null; value = Result.success(picture(s.file)) }

@Composable
private fun Picture(s: Show, picture: suspend (Int) -> ImageBitmap?, onOpen: () -> Unit) {
    val r by read(s, picture)
    val b = r?.getOrNull()
    if (b == null) Say(stringResource(if (r == null) R.string.reading else R.string.show_unread), style = Type.small, color = Ink.quiet)
    else Image(b, stringResource(R.string.full_screen, s.name), Modifier.fillMaxWidth().heightIn(max = 320.dp).clip(Shape.card).border(1.dp, Ink.line, Shape.card).clickable(role = Role.Button, onClick = onOpen),
        alignment = Alignment.TopCenter, contentScale = ContentScale.Crop)
}

/** One picture on the whole screen, and what is said of it. */
@Composable
private fun FullScreen(s: Show, place: String, mark: Mark, picture: suspend (Int) -> ImageBitmap?, onMark: (Mark) -> Unit, onDone: () -> Unit) = Screen(s, place, picture) {
    Column(Modifier.padding(horizontal = 20.dp, vertical = 12.dp), Arrangement.spacedBy(12.dp)) {
        if (mark.ok == false) {
            What(s, mark, onMark)
            Press(stringResource(R.string.go_on), Modifier.fillMaxWidth(), enabled = mark.said, onClick = onDone)
        } else Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            Press(stringResource(R.string.to_change), Modifier.weight(1f), Look.SECOND) { onMark(mark.copy(ok = false)) }
            Press(stringResource(R.string.suits_me), Modifier.weight(1f)) { onMark(mark.copy(ok = true)); onDone() }
        }
    }
}

/** One picture on the whole screen, only looked at (1.326.0). */
@Composable
internal fun Larger(s: Show, picture: suspend (Int) -> ImageBitmap?, onClose: () -> Unit) = Screen(s, "", picture) {
    Press(stringResource(R.string.back), Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 12.dp), Look.SECOND, onClick = onClose)
}

/** The picture is moved with a finger, made larger with two, or with two quick touches; [under] it, the buttons. */
@Composable
private fun Screen(s: Show, place: String, picture: suspend (Int) -> ImageBitmap?, under: @Composable () -> Unit) = Column(Modifier.fillMaxSize().background(Ink.background).systemBarsPadding()) {
    Row(Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 8.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) {
        Heading(s.name, Modifier.weight(1f), Type.title)
        if (place.isNotEmpty()) Say(place, style = Type.small, color = Ink.quiet)
    }
    val r by read(s, picture)
    BoxWithConstraints(Modifier.weight(1f).fillMaxWidth().clipToBounds().background(Ink.calm)) {
        val b = r?.getOrNull()
        if (b == null) Say(stringResource(if (r == null) R.string.reading else R.string.show_unread), Modifier.padding(20.dp), color = Ink.quiet)
        else {
            val w = constraints.maxWidth.toFloat(); val h = constraints.maxHeight.toFloat(); val tall = w * b.height / b.width
            var scale by remember(s.file, s.content) { mutableStateOf(1f) }
            var at by remember(s.file, s.content) { mutableStateOf(Offset.Zero) }
            /** Larger or smaller around [around], then moved; never out of sight. */
            fun move(around: Offset, by: Float, pan: Offset) {
                val to = (scale * by).coerceIn(1f, LARGEST); val o = around - (around - at) * (to / scale) + pan
                scale = to
                at = Offset(o.x.coerceIn(w - w * to, 0f), o.y.coerceIn(minOf(0f, h - tall * to), 0f))
            }
            Image(b, s.name, Modifier.fillMaxSize()
                .pointerInput(s.file, s.content) { detectTransformGestures { around, pan, zoom, _ -> move(around, zoom, pan) } }
                .pointerInput(s.file, s.content) { detectTapGestures(onDoubleTap = { move(it, if (scale > 1f) 1f / scale else CLOSER, Offset.Zero) }) }
                .wrapContentHeight(Alignment.Top, unbounded = true)
                .graphicsLayer { transformOrigin = TransformOrigin(0f, 0f); scaleX = scale; scaleY = scale; translationX = at.x; translationY = at.y },
                contentScale = ContentScale.FillWidth)
        }
    }
    under()
}
