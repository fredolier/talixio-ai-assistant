package com.talixio.talia.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.text.selection.SelectionContainer
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.key
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import com.talixio.talia.Light
import com.talixio.talia.R
import com.talixio.talia.Screen
import com.talixio.talia.Talk
import com.talixio.talia.core.Goal
import com.talixio.talia.core.Todo

/** What waits for the person: the list, or one thing to decide. */
@Composable
fun Todos(m: Talk, under: Under = Docked) {
    val t = m.oneTodo
    if (m.screen == Screen.TODO_ONE && t != null) Page(m, t.key, under, m::back, { Beside(m) }) { OneTodo(m, t) }
    else Page(m, "todo", under, under.back) { TodoList(m) }
}

@Composable
fun ColumnScope.TodoList(m: Talk) {
    val l = m.todo
    Head(stringResource(R.string.todo), stringResource(if (l == null) R.string.reading else if (l.isEmpty()) R.string.nothing_waits else R.string.todo_more))
    Note(m)
    for (it in l.orEmpty()) Card(Modifier.clickable(role = Role.Button) { m.open(it) }) {
        Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Say(kind(it), style = Type.tiny, color = Ink.waiting)
            Say(it.title.ifEmpty { stringResource(R.string.unknown_kind) }, style = Type.title, lines = 4)
            val more = listOf(it.place, age(it.at)).filter { x -> x.isNotEmpty() }.joinToString(" · ")
            if (more.isNotEmpty()) Say(more, style = Type.small, color = Ink.quiet)
        }
    }
}

@Composable
private fun kind(t: Todo) = stringResource(when (t.kind) {
    Todo.Kind.APPROVAL -> R.string.kind_approval
    Todo.Kind.QUESTION -> R.string.kind_question
    Todo.Kind.GESTURE -> R.string.only_you
    Todo.Kind.ELSEWHERE -> R.string.kind_elsewhere
})

@Composable
fun OneTodo(m: Talk, t: Todo) = key(t.card) { // what is asked changed: nothing ticked for the question before stays
    val web = LocalUriHandler.current
    val several = t.card.question?.form?.size?.takeIf { it > 1 }
    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
        if (several == null) Say(kind(t), style = Type.tiny, color = Ink.waiting)
        if (t.kind == Todo.Kind.QUESTION || t.kind == Todo.Kind.ELSEWHERE) Heading(several?.let { stringResource(R.string.questions, it) } ?: t.title.ifEmpty { stringResource(R.string.unknown_kind) })
        val more = listOf(t.place.takeIf { t.kind != Todo.Kind.GESTURE } ?: "", age(t.at)).filter { it.isNotEmpty() }.joinToString(" · ")
        if (more.isNotEmpty()) Say(more, style = Type.small, color = Ink.quiet)
    }
    Note(m)
    Column(Modifier.alpha(if (m.listBusy) .45f else 1f), Arrangement.spacedBy(16.dp)) {
        t.card.decision?.let { DecisionCard(it, m.session.address, aloud = false) { yes -> m.settle(t, yes) } }
        t.card.gesture?.let { GestureCard(it) { done -> m.settle(t, done) } }
        val q = t.card.question
        if (q != null) ToDecide(q, m)
        if (q != null && q.form.isNotEmpty()) FormCard(q, !m.listBusy, m::picture, m.session.address) { m.settle(q, it) }
        else {
            q?.let { QuestionCard(it) { key -> m.settle(t, answer = key) } }
            if (t.kind == Todo.Kind.QUESTION) OwnWords(m, t)
        }
        if (t.kind == Todo.Kind.ELSEWHERE) {
            Say(stringResource(R.string.assistant_only), style = Type.small, color = Ink.quiet)
            Press(stringResource(R.string.open_assistant), Modifier.fillMaxWidth(), Look.SECOND) { web.openUri(m.session.address + "/#agents") }
        }
    }
}

/** What is said of the thing open on the screen, under it: it stays in front of the person while they speak of it. */
@Composable
fun Beside(m: Talk) {
    val s = m.shown
    val state = m.hint.ifEmpty { when (m.light) { Light.LISTENING -> stringResource(R.string.listening); Light.THINKING -> stringResource(R.string.thinking); else -> "" } }
    val heard = s?.heard ?: m.heard
    if (m.dictating || s == null && state.isEmpty()) return // what is being said has its own sheet
    Column(Modifier.fillMaxWidth().heightIn(max = BESIDE).clip(Shape.sheet).background(Ink.sheet).verticalScroll(rememberScrollState()).padding(20.dp).semantics { liveRegion = LiveRegionMode.Polite }, Arrangement.spacedBy(12.dp)) {
        if (heard.isNotEmpty()) Say("« $heard »", style = Type.small, color = Ink.quiet)
        if (s != null) { SelectionContainer { Say(s.said, style = Type.strong) }; if (!m.driving) Pieces(s.pieces, m.session.address) }
        if (state.isNotEmpty()) Say(state, style = Type.small, color = Ink.quiet)
    }
}
private val BESIDE = 300.dp

private const val ANSWER_LINES = 6
/** An answer that is none of the options. */
@Composable
private fun OwnWords(m: Talk, t: Todo) {
    var words by rememberSaveable(t.key) { mutableStateOf("") }
    val send = { if (words.isNotBlank()) m.settle(t, answer = words.trim()) }
    Field(words, stringResource(R.string.own_words), stringResource(R.string.own_words), KeyboardOptions(KeyboardCapitalization.Sentences), send, lines = ANSWER_LINES) { words = it }
    if (words.isNotBlank()) Press(stringResource(R.string.send), Modifier.fillMaxWidth(), enabled = !m.listBusy, onClick = send)
}

/** What is worked on for the person: the list, or one objective. */
@Composable
fun Goals(m: Talk, under: Under = Docked) {
    val g = m.oneGoal
    if (m.screen == Screen.GOAL_ONE && g != null) Page(m, g.id, under, m::back) { OneGoal(m, g) }
    else Page(m, "goals", under, under.back) { GoalList(m) }
}

@Composable
fun ColumnScope.GoalList(m: Talk) {
    val l = m.goals
    Head(stringResource(R.string.goals), stringResource(if (l == null) R.string.reading else if (l.isEmpty()) R.string.no_goal else R.string.goals_more))
    Note(m)
    for (it in l.orEmpty()) Column(Modifier.fillMaxWidth().clip(Shape.card).clickable(role = Role.Button) { m.open(it) }.padding(vertical = 12.dp), Arrangement.spacedBy(4.dp)) {
        Say(it.title, style = Type.title, lines = 3)
        State(it)
    }
}

@Composable
private fun color(l: Goal.Look) = when (l) { Goal.Look.WAITS -> Ink.waiting; Goal.Look.WORKS -> Ink.brand; Goal.Look.DONE -> Ink.done; Goal.Look.ENDED -> Ink.edge }

/** Who, in what state, how far: the bar only when the assistant knows how far. */
@Composable
private fun State(g: Goal) {
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(8.dp).background(color(g.look), CircleShape))
        Say(listOf(g.state, g.place, g.ago).filter { it.isNotEmpty() }.joinToString(" · "), style = Type.small, color = Ink.quiet)
    }
    g.part?.let { part -> Box(Modifier.fillMaxWidth().padding(vertical = 6.dp).height(4.dp).clip(CircleShape).background(Ink.strong)) { Box(Modifier.fillMaxWidth(part).height(4.dp).background(color(g.look))) } }
    val far = listOf(g.progress, g.step).filter { it.isNotEmpty() }.joinToString(" · ")
    if (far.isNotEmpty()) Say(far, style = Type.tiny, color = Ink.quiet)
}

@Composable
fun OneGoal(m: Talk, g: Goal) {
    var sure by remember { mutableStateOf(false) }
    Heading(g.title)
    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) { State(g) }
    Note(m)
    if (g.note.isNotEmpty()) Say(g.note)
    if (g.facts.isNotEmpty()) Column {
        Say(stringResource(R.string.goal_facts), Modifier.padding(bottom = 4.dp), Type.small, Ink.quiet)
        for (f in g.facts) Row(Modifier.fillMaxWidth().padding(vertical = 10.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) {
            Box(Modifier.size(8.dp).background(color(f.look), CircleShape))
            Say(f.what, Modifier.weight(1f), lines = 3)
            if (f.ago.isNotEmpty()) Say(f.ago, style = Type.tiny, color = Ink.quiet)
        }
    }
    if (g.canStop) {
        Say(stringResource(R.string.goal_speak), style = Type.small, color = Ink.quiet)
        Press(stringResource(if (sure) R.string.goal_stop_sure else R.string.goal_stop), Modifier.fillMaxWidth(), Look.SECOND, !m.listBusy) { if (sure) m.stopGoal(g) else sure = true }
    }
}

/** A list's screen, above the dock. [id]: another page starts at its top. [beside]: what stays under it. */
@Composable
private fun Page(m: Talk, id: String, under: Under, onBack: (() -> Unit)? = null, beside: @Composable () -> Unit = {}, content: @Composable ColumnScope.() -> Unit) = Box(Modifier.fillMaxSize().systemBarsPadding().imePadding()) {
    Column(Modifier.fillMaxSize().padding(bottom = under.height)) {
        key(id) { Column(Modifier.fillMaxWidth().weight(1f).verticalScroll(rememberScrollState()).padding(start = 20.dp, end = 20.dp, top = 12.dp, bottom = 24.dp), Arrangement.spacedBy(16.dp)) {
            if (onBack != null) Box(Modifier.offset(x = (-12).dp)) { IconPress(Draw.BACK, stringResource(R.string.back), onBack) }
            content()
        } }
        beside()
    }
    under.draw(this, m)
}

/** What stays under a list, and its height. [back]: the way out of the list, for a device without a « back » of its own. */
class Under(val height: Dp, val back: (() -> Unit)? = null, val draw: @Composable BoxScope.(Talk) -> Unit)
val Docked = Under(DOCK) { m ->
    Dock(m, Modifier.align(Alignment.BottomCenter))
    LightPress(m, DOCKED, Modifier.align(Alignment.BottomCenter).offset(y = (DOCKED - DOCK) / 2))
}

@Composable
private fun Head(title: String, more: String) = Column(Modifier.padding(top = 28.dp, bottom = 4.dp), Arrangement.spacedBy(4.dp)) { Heading(title, style = Type.display); Say(more, color = Ink.quiet) }

@Composable
fun Note(m: Talk) { if (m.listNote.isNotEmpty()) Say(m.listNote, Modifier.fillMaxWidth().clip(Shape.card).background(Ink.calm).border(1.dp, Ink.line, Shape.card).padding(16.dp).semantics { liveRegion = LiveRegionMode.Polite }, Type.small) }
