package com.talixio.talia.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicText
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.drawscope.scale
import androidx.compose.ui.graphics.vector.PathParser
import androidx.compose.ui.res.colorResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.ExperimentalTextApi
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontVariation
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.em
import androidx.compose.ui.unit.sp
import com.talixio.talia.R

// The Talixio design system (web/public/app.css) for the phone: its dark colours, its type scale, its shapes.

object Ink {
    val background @Composable get() = colorResource(R.color.background)
    val text @Composable get() = colorResource(R.color.foreground)
    val card @Composable get() = colorResource(R.color.card)
    val sheet @Composable get() = colorResource(R.color.popover)
    val calm @Composable get() = colorResource(R.color.muted)
    val quiet @Composable get() = colorResource(R.color.muted_foreground)
    val brand @Composable get() = colorResource(R.color.brand)
    val onBrand @Composable get() = colorResource(R.color.brand_foreground)
    val wrong @Composable get() = colorResource(R.color.destructive)
    val line @Composable get() = colorResource(R.color.border)
    val strong @Composable get() = colorResource(R.color.border_strong)
    val edge @Composable get() = colorResource(R.color.input)
    val waiting @Composable get() = colorResource(R.color.status_waiting)
    val done @Composable get() = colorResource(R.color.status_done)
}

@OptIn(ExperimentalTextApi::class)
private fun geist(w: FontWeight) = Font(R.font.geist, w, variationSettings = FontVariation.Settings(FontVariation.weight(w.weight)))
private val Geist = FontFamily(geist(FontWeight.Normal), geist(FontWeight.Medium), geist(FontWeight.SemiBold))

private fun type(size: Int, line: Int, w: FontWeight = FontWeight.Normal) =
    TextStyle(fontFamily = Geist, fontSize = size.sp, lineHeight = line.sp, fontWeight = w, letterSpacing = if (size >= 20) (-0.02).em else 0.em)

object Type {
    val badge = type(11, 14, FontWeight.SemiBold)
    val tiny = type(13, 18)
    val small = type(14, 20)
    val body = type(16, 24)
    val strong = type(16, 24, FontWeight.Medium)
    val title = type(20, 28, FontWeight.SemiBold)
    val head = type(24, 32, FontWeight.SemiBold)
    val display = type(32, 38, FontWeight.SemiBold)
    val figure = type(52, 56, FontWeight.SemiBold)
}

object Shape {
    val card = RoundedCornerShape(12.dp)
    val sheet = RoundedCornerShape(topStart = 24.dp, topEnd = 24.dp)
}

@Composable
fun Say(text: String, modifier: Modifier = Modifier, style: TextStyle = Type.body, color: Color = Ink.text, align: TextAlign = TextAlign.Start, lines: Int = Int.MAX_VALUE) =
    BasicText(text, modifier, style.copy(color = color, textAlign = align), maxLines = lines, overflow = androidx.compose.ui.text.style.TextOverflow.Ellipsis)

@Composable
fun Heading(text: String, modifier: Modifier = Modifier, style: TextStyle = Type.head, align: TextAlign = TextAlign.Start) = Say(text, modifier.semantics { heading() }, style, align = align)

enum class Look { MAIN, SECOND, QUIET }

@Composable
fun Press(text: String, modifier: Modifier = Modifier, look: Look = Look.MAIN, enabled: Boolean = true, onClick: () -> Unit) {
    val base = modifier.heightIn(min = 52.dp).alpha(if (enabled) 1f else .45f).clip(CircleShape)
    val dressed = when (look) { Look.MAIN -> base.background(Ink.brand); Look.SECOND -> base.border(1.dp, Ink.edge, CircleShape); Look.QUIET -> base }
    Box(dressed.clickable(enabled, role = Role.Button, onClick = onClick).padding(horizontal = 20.dp, vertical = 14.dp), Alignment.Center) {
        Say(text, style = Type.strong.copy(lineHeight = 20.sp), align = TextAlign.Center, color = when (look) { Look.MAIN -> Ink.onBrand; Look.SECOND -> Ink.text; Look.QUIET -> Ink.quiet })
    }
}

/** Icons drawn in a 24 × 24 square, as in web/public/icons.js. */
object Draw {
    const val BACK = "M19 12H5M12 19l-7-7 7-7"
    const val KEYBOARD = "M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2zM6 9h.01M10 9h.01M14 9h.01M18 9h.01M6 12h.01M18 12h.01M10 12h.01M14 12h.01M7 15.5h10"
    const val SETTINGS = "M4 7h9M19 7h1M4 17h1M11 17h9M13 7a3 3 0 1 0 6 0a3 3 0 1 0-6 0M5 17a3 3 0 1 0 6 0a3 3 0 1 0-6 0"
    const val INBOX = "M4 13l2.5-7h11L20 13v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1zM4 13h4.5l1 2h5l1-2H20"
    const val GOALS = "M3 12a9 9 0 1 0 18 0a9 9 0 1 0-18 0M7.5 12a4.5 4.5 0 1 0 9 0a4.5 4.5 0 1 0-9 0"
    const val MEETING = "M9 11a4 4 0 1 0 0-8a4 4 0 0 0 0 8zM2 21v-1.5a5.5 5.5 0 0 1 5.5-5.5h3a5.5 5.5 0 0 1 5.5 5.5V21M16 3.5a4 4 0 0 1 0 7M18.5 14.4a5.5 5.5 0 0 1 3.5 5.1V21"
    const val CHECK = "M2 12a10 10 0 1 0 20 0a10 10 0 1 0-20 0M8 12l3 3 5-6"
}

@Composable
fun Icon(path: String, modifier: Modifier = Modifier, color: Color = Ink.quiet, width: Float = 1.8f) {
    val drawn = androidx.compose.runtime.remember(path) { PathParser().parsePathString(path).toPath() }
    androidx.compose.foundation.Canvas(modifier.size(24.dp)) {
        scale(size.width / 24f, androidx.compose.ui.geometry.Offset.Zero) { drawPath(drawn, color, style = Stroke(width, cap = StrokeCap.Round, join = StrokeJoin.Round)) }
    }
}

@Composable
fun IconPress(path: String, label: String, onClick: () -> Unit) =
    Box(Modifier.size(48.dp).clip(CircleShape).clickable(role = Role.Button, onClick = onClick).semantics { contentDescription = label }, Alignment.Center) { Icon(path) }

@Composable
fun Card(modifier: Modifier = Modifier, content: @Composable ColumnScope.() -> Unit) =
    Column(modifier.fillMaxWidth().clip(Shape.card).background(Ink.card).border(1.dp, Ink.line, Shape.card).padding(20.dp), Arrangement.spacedBy(16.dp), content = content)

@Composable
fun Field(value: String, label: String, hint: String, options: KeyboardOptions, onGo: () -> Unit, modifier: Modifier = Modifier, onChange: (String) -> Unit) =
    BasicTextField(value, onChange, modifier.fillMaxWidth().semantics { contentDescription = label }, textStyle = Type.body.copy(color = Ink.text), singleLine = true,
        keyboardOptions = options, keyboardActions = KeyboardActions(onAny = { onGo() }), cursorBrush = SolidColor(Ink.brand)) { inner ->
        Row(Modifier.heightIn(min = 56.dp).clip(Shape.card).background(Ink.calm).border(1.dp, Ink.edge, Shape.card).padding(horizontal = 16.dp), verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.weight(1f)) { if (value.isEmpty()) Say(hint, color = Ink.quiet); inner() }
        }
    }
