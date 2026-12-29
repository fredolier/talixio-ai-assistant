package com.talixio.talia.ui

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.unit.dp
import com.talixio.talia.R
import com.talixio.talia.Talk
import com.talixio.talia.core.Material
import com.talixio.talia.core.Question
import com.talixio.talia.core.Show

/** What a question is about, above its choices: where the work stands (unless it was just [said]), its list, and the button that opens the agent's own message and files. */
@Composable
fun ToDecide(q: Question, m: Talk, said: Boolean = false) {
    if (!said && q.context.isNotEmpty()) Say(q.context, color = Ink.quiet)
    if (q.form.isEmpty()) Points(q.points) // a form says each question's own
    if (!q.see) return
    var open by remember(q.session, q.seq) { mutableStateOf(false) }
    Press(stringResource(R.string.see_to_decide), Modifier.fillMaxWidth(), Look.SECOND) { open = true }
    if (open) WholeWindow({ open = false }) { Whole(q, m) { open = false } }
}

@Composable
internal fun Points(points: List<String>) {
    if (points.isNotEmpty()) Column(verticalArrangement = Arrangement.spacedBy(6.dp)) { for (p in points) Say("•  $p") }
}

/** The files first, they are what is decided; then the message. */
@Composable
private fun Whole(q: Question, m: Talk, onClose: () -> Unit) {
    val read by produceState<Result<Material?>?>(null, q) { value = Result.success(m.material(q)) }
    Column(Modifier.fillMaxSize().background(Ink.background).systemBarsPadding()) {
        Heading(stringResource(R.string.to_decide), Modifier.padding(horizontal = 20.dp, vertical = 12.dp), Type.title)
        Column(Modifier.weight(1f).fillMaxWidth().verticalScroll(rememberScrollState()).padding(horizontal = 20.dp, vertical = 8.dp), Arrangement.spacedBy(20.dp)) {
            val all = read?.getOrNull()
            if (all == null) { Say(stringResource(if (read == null) R.string.reading else R.string.to_decide_unread), color = Ink.quiet); return@Column }
            for (f in all.files) Part(f.name) { Sent(f, m) }
            Part(stringResource(R.string.its_message)) { Details(all.text, m.session.address) }
            if (all.before.isNotEmpty()) Part(stringResource(R.string.its_message_before)) { Details(all.before, m.session.address) }
        }
        Press(stringResource(R.string.back), Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 12.dp), Look.SECOND, onClick = onClose)
    }
}

@Composable
private fun Part(name: String, content: @Composable () -> Unit) = Column(verticalArrangement = Arrangement.spacedBy(8.dp)) { Say(name, style = Type.small, color = Ink.quiet); content() }

@Composable
private fun Sent(f: Show, m: Talk) {
    val web = LocalUriHandler.current
    when (f.look) {
        Show.Look.PICTURE -> {
            val r by read(f, m::picture)
            var full by remember(f.file, f.content) { mutableStateOf(false) }
            r?.getOrNull()?.let { Image(it, stringResource(R.string.full_screen, f.name), Modifier.fillMaxWidth().clickable(role = Role.Button) { full = true }, contentScale = ContentScale.FillWidth) } ?: Say(stringResource(if (r == null) R.string.reading else R.string.show_unread), style = Type.small, color = Ink.quiet)
            if (full) WholeWindow({ full = false }) { Larger(f, m::picture) { full = false } }
        }
        Show.Look.TEXT -> Details(f.text, m.session.address)
        Show.Look.ELSEWHERE -> Press(stringResource(R.string.open_assistant), Modifier.fillMaxWidth(), Look.SECOND) { web.openUri("${m.session.address}/#file/${f.file}") }
    }
}
