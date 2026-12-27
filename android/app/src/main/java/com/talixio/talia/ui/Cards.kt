package com.talixio.talia.ui

import android.content.ClipData
import android.content.ClipboardManager
import android.graphics.Bitmap
import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.selection.selectable
import androidx.compose.foundation.selection.toggleable
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.text.BasicText
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.text.selection.SelectionContainer
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.LinkAnnotation
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.TextLinkStyles
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.withLink
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import com.talixio.talia.R
import com.talixio.talia.TaliaModel
import com.talixio.talia.core.Decision
import com.talixio.talia.core.Figures
import com.talixio.talia.core.Filled
import com.talixio.talia.core.Gesture
import com.talixio.talia.core.Held
import com.talixio.talia.core.Mark
import com.talixio.talia.core.Markdown
import com.talixio.talia.core.Piece
import com.talixio.talia.core.Question

private const val ROWS_SHOWN = 5

/** The answer: what was heard, what is said, then what can only be shown. Driving, nothing but what is said. */
@Composable
fun Answered(m: TaliaModel) {
    val s = m.shown
    if (s != null) {
        if (s.heard.isNotEmpty()) Say("« ${s.heard} »", style = Type.small, color = Ink.quiet)
        SelectionContainer { Say(s.said, Modifier.semantics { liveRegion = LiveRegionMode.Polite }, Type.title) }
    }
    m.held?.let { HeldCard(it, m::cancelHeld) }
    if (s == null || m.driving) return
    Pieces(s.pieces, m.session.address)
    val r = s.card ?: return
    r.decision?.let { DecisionCard(it, m.session.address) { yes -> m.decide(it.id, yes) } }
    r.confirm?.let { id -> if (r.decision == null) Card { YesNo(stringResource(R.string.confirm), { m.decide(id, true) }) { m.decide(id, false) } } }
    r.question?.let { if (it.form.isNotEmpty()) FormCard(it, true, m::picture, m.session.address) { all -> m.fill(it, all) } else QuestionCard(it) { key -> m.choose(it, key) } }
    r.gesture?.let { GestureCard(it) { done -> m.close(it.id, done) } }
}

/** What can only be shown. [address]: where the assistant's own links lead. */
@Composable
fun Pieces(all: List<Piece>, address: String) {
    for (p in all) when (p) {
        is Piece.Text -> Details(p.text, address)
        is Piece.Code -> Code(p.text)
        is Piece.Figure -> Figure(p)
        is Piece.Curve -> Curve(p)
        is Piece.Table -> Table(p)
    }
}

@Composable
private fun Title(text: String) { if (text.isNotEmpty()) Say(text, style = Type.small, color = Ink.quiet) }

@Composable
private fun YesNo(yes: String, onYes: () -> Unit, onNo: () -> Unit) = Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
    Press(stringResource(R.string.no), Modifier.weight(1f), Look.SECOND, onClick = onNo)
    Press(yes, Modifier.weight(1f), onClick = onYes)
}

@Composable
fun DecisionCard(d: Decision, address: String, aloud: Boolean = true, onDecide: (Boolean) -> Unit) = Card {
    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) { Say(d.what, style = Type.title); if (d.detail.isNotEmpty()) Say(d.detail, color = Ink.quiet) }
    if (d.how == Decision.How.ASSISTANT_ONLY) {
        val web = LocalUriHandler.current
        Say(stringResource(R.string.assistant_only), style = Type.small, color = Ink.quiet)
        Press(stringResource(R.string.open_assistant), Modifier.fillMaxWidth(), Look.SECOND) { web.openUri("$address/#chat") }
    } else {
        YesNo(stringResource(R.string.yes), { onDecide(true) }) { onDecide(false) }
        if (aloud || d.how != Decision.How.VOICE) Say(stringResource(if (d.how == Decision.How.VOICE) R.string.or_aloud else R.string.touch_only), style = Type.tiny, color = Ink.quiet)
    }
}

@Composable
fun QuestionCard(q: Question, onChoose: (String) -> Unit) = Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
    for (o in q.options) Column(Modifier.fillMaxWidth().clip(Shape.card).background(Ink.card).border(1.dp, if (o.recommended) Ink.brand else Ink.line, Shape.card)
        .clickable(role = Role.Button) { onChoose(o.key) }.padding(20.dp)) {
        Say(o.text, style = Type.strong)
        if (o.recommended) Say(stringResource(R.string.recommended), style = Type.tiny, color = Ink.brand)
    }
}

/** Every question left on one card, what is advised ticked, sent together once each has its answer. */
@Composable
fun FormCard(q: Question, free: Boolean, picture: suspend (Int) -> Bitmap?, address: String, onSend: (List<Filled>) -> Unit) = Column(verticalArrangement = Arrangement.spacedBy(16.dp)) {
    val on = "${q.session} ${q.seq} ${q.form.size} ${q.form.flatMap { it.shows }.joinToString { it.content }}"
    // one text per question: the keys ticked, one letter each; and the words
    var ticked by rememberSaveable(on) { mutableStateOf(ArrayList(q.form.map { a -> a.options.filter { it.recommended }.joinToString("") { it.key } })) }
    var words by rememberSaveable(on) { mutableStateOf(ArrayList(q.form.map { "" })) }
    // what is said of the things to look at, all the questions' one after the other: "ok", "change" or nothing; and the words
    var marks by rememberSaveable(on) { mutableStateOf(ArrayList(q.form.flatMap { it.shows }.map { "" })) }
    var changes by rememberSaveable(on) { mutableStateOf(ArrayList(q.form.flatMap { it.shows }.map { "" })) }
    val first = q.form.runningFold(0) { n, a -> n + a.shows.size }
    fun put(all: ArrayList<String>, i: Int, s: String) = ArrayList(all).also { it[i] = s }
    val filled = q.form.indices.map { Filled(ticked[it].map(Char::toString), words[it], (first[it] until first[it + 1]).map { n -> Mark(when (marks[n]) { "ok" -> true; "change" -> false; else -> null }, changes[n]) }) }
    q.form.forEachIndexed { i, a ->
        Card {
            Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                if (q.form.size > 1) { // alone, it is the title above, or what was just said
                    Say("${i + 1} / ${q.form.size}", style = Type.tiny, color = Ink.quiet)
                    Heading(a.ask, style = Type.title)
                }
                if (a.many) Say(stringResource(R.string.tick_all), style = Type.small, color = Ink.quiet)
            }
            if (a.shows.isNotEmpty()) {
                Shows(a.shows, filled[i].marks, picture, address) { n, m -> marks = put(marks, first[i] + n, if (m.ok == true) "ok" else "change"); changes = put(changes, first[i] + n, m.text) }
                return@Card
            }
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                for (o in a.options) {
                    val yes = o.key in ticked[i]
                    Tick(o.text, yes, a.many, o.recommended) { ticked = put(ticked, i, if (!a.many) o.key else if (yes) ticked[i].replace(o.key, "") else ticked[i] + o.key) }
                }
                if (a.options.isNotEmpty() && !a.many) Tick(stringResource(R.string.something_else), ticked[i].isEmpty(), false, false) { ticked = put(ticked, i, "") }
            }
            val hint = stringResource(if (a.options.isEmpty()) R.string.your_answer else R.string.a_detail)
            Field(words[i], "$hint ${i + 1}", hint, KeyboardOptions(KeyboardCapitalization.Sentences, imeAction = ImeAction.Next), {}) { words = put(words, i, it) }
        }
    }
    val left = q.form.indices.count { !filled[it].answers(q.form[it]) }
    if (left > 0) Say(if (left == 1) stringResource(R.string.one_left) else stringResource(R.string.some_left, left), style = Type.small, color = Ink.quiet)
    Press(stringResource(R.string.send_all), Modifier.fillMaxWidth(), enabled = free && left == 0) { onSend(filled) }
}

/** One choice of a form: a round to choose one, a square to tick several. */
@Composable
internal fun Tick(text: String, on: Boolean, many: Boolean, advised: Boolean, onTouch: () -> Unit) {
    val brand = Ink.brand; val edge = Ink.edge; val mark = Ink.onBrand
    val base = Modifier.fillMaxWidth().heightIn(min = 56.dp).clip(Shape.card).border(1.dp, if (on) brand else Ink.line, Shape.card)
    Row((if (many) base.toggleable(on, role = Role.Checkbox) { onTouch() } else base.selectable(on, role = Role.RadioButton, onClick = onTouch)).padding(16.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) {
        Canvas(Modifier.size(20.dp)) {
            val w = 2.dp.toPx(); val r = size.minDimension / 2
            if (many) {
                val c = CornerRadius(4.dp.toPx())
                if (on) { drawRoundRect(brand, cornerRadius = c); drawPath(Path().apply { moveTo(r * .5f, r * 1.05f); lineTo(r * .85f, r * 1.4f); lineTo(r * 1.5f, r * .65f) }, mark, style = Stroke(w, cap = StrokeCap.Round, join = StrokeJoin.Round)) }
                else drawRoundRect(edge, Offset(w / 2, w / 2), Size(size.width - w, size.height - w), c, Stroke(w))
            } else {
                drawCircle(if (on) brand else edge, r - w / 2, style = Stroke(w))
                if (on) drawCircle(brand, r * .5f)
            }
        }
        Column(Modifier.weight(1f)) {
            Say(text, style = Type.strong)
            if (advised) Say(stringResource(R.string.recommended), style = Type.tiny, color = Ink.brand)
        }
    }
}

@Composable
fun GestureCard(g: Gesture, onClose: (Boolean) -> Unit) = Card {
    val c = LocalContext.current
    val web = LocalUriHandler.current
    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) { Title(stringResource(R.string.only_you)); Say(g.title, style = Type.title); if (g.where.isNotEmpty()) Say(g.where, style = Type.small, color = Ink.quiet) }
    if (g.command.isNotEmpty()) {
        Code(g.command)
        Press(stringResource(R.string.copy), Modifier.fillMaxWidth(), Look.SECOND) { c.getSystemService(ClipboardManager::class.java).setPrimaryClip(ClipData.newPlainText(g.title, g.command)) }
    }
    if (g.link.isNotEmpty()) Press(stringResource(R.string.open), Modifier.fillMaxWidth(), Look.SECOND) { web.openUri(g.link) }
    Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
        Press(stringResource(R.string.not_to_do), Modifier.weight(1f), Look.QUIET) { onClose(false) }
        Press(stringResource(R.string.is_done), Modifier.weight(1f)) { onClose(true) }
    }
}

/** A « yes » said aloud: the seconds left to change one's mind. */
@Composable
private fun HeldCard(h: Held, onCancel: () -> Unit) = Card {
    val full = remember(h.id) { ((h.until * 1000 - System.currentTimeMillis()).coerceIn(0, HOLD_MS)).toInt() }
    val left = remember(h.id) { Animatable(full / HOLD_MS.toFloat()) }
    LaunchedEffect(h.id) { left.animateTo(0f, tween(full, easing = LinearEasing)) }
    Say(h.summary, style = Type.title)
    val name = stringResource(R.string.time_left)
    Box(Modifier.fillMaxWidth().height(4.dp).clip(CircleShape).background(Ink.strong).semantics { contentDescription = name }) { Box(Modifier.fillMaxWidth(left.value).height(4.dp).background(Ink.brand)) }
    Press(stringResource(R.string.cancel), Modifier.fillMaxWidth(), Look.SECOND, onClick = onCancel)
}
private const val HOLD_MS = 10_000L // Approvals::HOLD

@Composable
private fun Figure(f: Piece.Figure) = Card {
    Column {
        Title(f.title)
        Say(if (f.unit.isEmpty()) f.value else "${f.value} ${f.unit}", style = Type.figure)
        if (f.delta.isNotEmpty()) Say(f.delta, style = Type.strong, color = Ink.brand)
        if (f.note.isNotEmpty()) Say(f.note, style = Type.small, color = Ink.quiet)
    }
}

@Composable
private fun Curve(p: Piece.Curve) = Card {
    Title(p.title)
    val color = Ink.brand
    val low = p.points.minOf { it.second }
    val high = p.points.maxOf { it.second }
    val unit = if (p.unit.isEmpty()) "" else " " + p.unit
    val label = "${p.title}: ${p.points.first().first} ${Figures.write(p.points.first().second)}$unit → ${p.points.last().first} ${Figures.write(p.points.last().second)}$unit"
    Canvas(Modifier.fillMaxWidth().height(120.dp).semantics { contentDescription = label }) {
        val edge = 3.dp.toPx()
        val span = (high - low).takeIf { it > 0 } ?: 1.0
        val line = Path()
        p.points.forEachIndexed { i, (_, v) ->
            val at = Offset(edge + i * (size.width - 2 * edge) / (p.points.size - 1), (size.height - edge - (v - low) / span * (size.height - 2 * edge)).toFloat())
            if (i == 0) line.moveTo(at.x, at.y) else line.lineTo(at.x, at.y)
        }
        drawPath(line, color, style = Stroke(2.dp.toPx(), cap = StrokeCap.Round, join = StrokeJoin.Round))
    }
    Row {
        Say(p.points.first().first, Modifier.weight(1f), Type.tiny, Ink.quiet)
        Say("${Figures.write(low)} – ${Figures.write(high)}$unit", style = Type.tiny, color = Ink.quiet)
        Say(p.points.last().first, Modifier.weight(1f), Type.tiny, Ink.quiet, TextAlign.End)
    }
}

/** A table on a narrow screen: each row is a line, its first cell the name, its last the figure, the others under the name. */
@Composable
private fun Table(t: Piece.Table) = Card {
    var all by remember(t) { mutableStateOf(t.rows.size <= ROWS_SHOWN + 1) }
    Column {
        Title(t.title)
        for (row in if (all) t.rows else t.rows.take(ROWS_SHOWN)) Row(Modifier.fillMaxWidth().heightIn(min = 56.dp).padding(vertical = 10.dp), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Say(row.firstOrNull() ?: "", style = Type.strong)
                // each figure with its column's name, or it would mean nothing under the name
                val more = row.drop(1).dropLast(1).mapIndexedNotNull { i, v -> v.takeIf { it.isNotBlank() }?.let { listOfNotNull(t.columns.getOrNull(i + 1)?.takeIf { n -> n.isNotBlank() }, it).joinToString(" : ") } }
                if (more.isNotEmpty()) Say(more.joinToString(" · "), style = Type.tiny, color = Ink.quiet)
            }
            if (row.size > 1) Say(row.last(), Modifier.weight(.6f), Type.strong, align = TextAlign.End)
        }
    }
    if (!all) Press(stringResource(R.string.more_rows, t.rows.size - ROWS_SHOWN), Modifier.fillMaxWidth(), Look.QUIET) { all = true }
}

@Composable
private fun Code(text: String) = Box(Modifier.fillMaxWidth().clip(Shape.card).background(Ink.calm).horizontalScroll(rememberScrollState()).padding(16.dp)) {
    SelectionContainer { Say(text, style = Type.small.copy(fontFamily = FontFamily.Monospace)) }
}

@Composable
internal fun Details(text: String, address: String) = SelectionContainer {
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        val look = TextLinkStyles(SpanStyle(color = Ink.brand))
        for (l in Markdown.lines(text)) {
            val words = buildAnnotatedString {
                if (l.kind == Markdown.Kind.BULLET) append("•  ")
                for (s in l.spans) when {
                    s.link.isNotEmpty() -> withLink(LinkAnnotation.Url(if (s.link.contains("://")) s.link else address + "/" + s.link.trimStart('/'), look)) { append(s.text) }
                    s.bold -> withStyle(SpanStyle(fontWeight = FontWeight.SemiBold)) { append(s.text) }
                    else -> append(s.text)
                }
            }
            BasicText(words, style = (if (l.kind == Markdown.Kind.HEADING) Type.strong else Type.body).copy(color = Ink.text))
        }
    }
}
