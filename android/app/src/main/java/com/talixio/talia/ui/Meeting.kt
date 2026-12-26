package com.talixio.talia.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.produceState
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp
import android.os.SystemClock
import android.text.format.DateUtils
import com.talixio.talia.Light
import com.talixio.talia.MeetingService
import com.talixio.talia.MeetingService.Stage
import com.talixio.talia.R
import com.talixio.talia.Screen
import com.talixio.talia.TaliaModel
import com.talixio.talia.core.Answer
import com.talixio.talia.core.Summary
import java.io.IOException
import kotlinx.coroutines.delay

private const val SECOND = 1_000L
private const val LOOK = 10_000L

/** A meeting: the room is told first, then it is recorded and written as it goes; at the end, its summary. */
@Composable
fun Meeting(m: TaliaModel) {
    val now = MeetingService.now
    val left = remember(now) { now == null && MeetingService.left(m.getApplication()) }
    // while the summary is made and the person looks
    LaunchedEffect(now?.stage) { while (m.session.summary > 0 && (m.summary == null || m.summary?.state == Summary.State.WORKING)) { try { m.readSummary() } catch (e: IOException) { /* the next look */ }; delay(LOOK) } }
    Column(Modifier.fillMaxSize().systemBarsPadding().padding(start = 20.dp, end = 20.dp, top = 12.dp, bottom = 20.dp), Arrangement.spacedBy(16.dp)) {
        Box(Modifier.offset(x = (-12).dp)) { IconPress(Draw.BACK, stringResource(R.string.back), m::back) }
        when {
            now?.stage == Stage.RECORDING -> Recording(m, now)
            now?.stage == Stage.SENDING -> Middle(stringResource(R.string.meeting_sending), listOf(now.trouble, stringResource(if (now.late) R.string.meeting_late else R.string.meeting_sending_more)))
            now?.stage == Stage.LEFT || left -> Left(m, now?.trouble ?: "")
            now?.stage == Stage.NONE -> {
                Middle(stringResource(R.string.meeting_none), listOf(now.trouble))
                Press(stringResource(R.string.summary_read), Modifier.fillMaxWidth(), Look.SECOND) { MeetingService.told(); m.back() }
            }
            now?.stage == Stage.SUMMARISING || m.summarised -> Summarised(m)
            else -> Before(m)
        }
    }
}

@Composable
private fun ColumnScope.Middle(title: String, more: List<String>) = Column(Modifier.weight(1f).fillMaxWidth(), Arrangement.spacedBy(12.dp, Alignment.CenterVertically)) {
    Heading(title, style = Type.display)
    for (it in more) if (it.isNotEmpty()) Say(it, color = Ink.quiet)
}

@Composable
private fun ColumnScope.Before(m: TaliaModel) {
    Middle(stringResource(R.string.meeting_warn), listOf(stringResource(R.string.meeting_warn_more)))
    Press(stringResource(R.string.meeting_go), Modifier.fillMaxWidth(), onClick = m::recordMeeting)
    Press(stringResource(R.string.not_now), Modifier.fillMaxWidth(), Look.QUIET, onClick = m::back)
}

@Composable
private fun elapsed(since: Long): String {
    val s by produceState((SystemClock.elapsedRealtime() - since) / SECOND, since) { while (true) { value = (SystemClock.elapsedRealtime() - since) / SECOND; delay(SECOND) } }
    return DateUtils.formatElapsedTime(s)
}

@Composable
private fun ColumnScope.Recording(m: TaliaModel, now: MeetingService.Now) {
    Row(Modifier.padding(vertical = 8.dp), Arrangement.spacedBy(16.dp), Alignment.CenterVertically) {
        Box(Modifier.size(14.dp).background(Ink.wrong, CircleShape))
        Column { Say(elapsed(now.since), style = Type.display); Say(stringResource(R.string.meeting_on), style = Type.small, color = Ink.quiet) }
    }
    val scroll = rememberScrollState()
    LaunchedEffect(now.lines, m.shown) { scroll.animateScrollTo(scroll.maxValue) }
    Column(Modifier.weight(1f).verticalScroll(scroll), Arrangement.spacedBy(16.dp, Alignment.Bottom)) {
        if (now.lines.isEmpty()) Say(stringResource(if (now.late) R.string.meeting_late else R.string.meeting_first), color = Ink.quiet)
        for (l in now.lines) Line(l)
        if (now.lines.isNotEmpty() && now.late) Say(stringResource(R.string.meeting_late), style = Type.small, color = Ink.quiet)
        val asked = m.shown
        val said = if (m.light == Light.THINKING) stringResource(R.string.thinking) else asked?.said ?: m.hint
        if (said.isNotEmpty()) Card(Modifier.semantics { liveRegion = LiveRegionMode.Polite }) {
            Say(said)
            Pieces(asked?.pieces.orEmpty(), m.session.address)
        }
    }
    Press(stringResource(R.string.meeting_decided), Modifier.fillMaxWidth(), Look.SECOND, now.lines.isNotEmpty() && m.light != Light.THINKING, m::askDecided)
    Press(stringResource(R.string.meeting_end), Modifier.fillMaxWidth(), onClick = m::endMeeting)
}

/** « Paul: d'accord »: who, then what, when the assistant could tell the voices apart. */
@Composable
private fun Line(said: String) {
    val who = said.substringBefore(':', "").trim()
    val named = who.isNotEmpty() && who.length <= LONGEST_NAME
    Column { if (named) Say(who, style = Type.tiny, color = Ink.brand); Say(if (named) said.substringAfter(':').trim() else said) }
}
private const val LONGEST_NAME = 30

@Composable
private fun ColumnScope.Left(m: TaliaModel, trouble: String) {
    var sure by remember { mutableStateOf(false) }
    val other = remember { MeetingService.elsewhere(m.getApplication()) }
    Middle(stringResource(R.string.meeting_left), listOf(trouble, stringResource(if (other) R.string.meeting_other else R.string.meeting_left_more)))
    if (!other) Press(stringResource(R.string.send_kept), Modifier.fillMaxWidth(), enabled = m.online, onClick = m::sendMeeting)
    Press(stringResource(if (sure) R.string.meeting_drop_sure else R.string.meeting_drop), Modifier.fillMaxWidth(), Look.QUIET) { if (sure) m.discardMeeting() else sure = true }
}

@Composable
private fun ColumnScope.Summarised(m: TaliaModel) {
    val s = m.summary
    when (s?.state) {
        null, Summary.State.WORKING, Summary.State.NONE -> { Middle(stringResource(R.string.meeting_summarising), listOf(stringResource(R.string.meeting_summarising_more))); return }
        Summary.State.FAILED -> Middle(stringResource(R.string.summary_failed), listOf(stringResource(R.string.summary_failed_more)))
        Summary.State.DONE -> Column(Modifier.weight(1f).verticalScroll(rememberScrollState()), Arrangement.spacedBy(16.dp)) {
            Heading(stringResource(R.string.summary_title), style = Type.display)
            Pieces(Answer.pieces(s.text), m.session.address)
        }
    }
    Press(stringResource(R.string.summary_read), Modifier.fillMaxWidth(), Look.SECOND) { m.forgetSummary() }
}

/** On Talia's own screen: the meeting goes on, or its summary is there. */
@Composable
fun MeetingLine(m: TaliaModel) {
    val now = MeetingService.now
    val text = when (now?.stage) {
        Stage.RECORDING -> stringResource(R.string.meeting_on) + " · " + elapsed(now.since)
        Stage.SENDING -> stringResource(R.string.meeting_sending)
        Stage.LEFT -> stringResource(R.string.meeting_left)
        Stage.NONE -> stringResource(R.string.meeting_none)
        Stage.SUMMARISING -> stringResource(R.string.meeting_summarising)
        null -> stringResource(if (m.summary?.state == Summary.State.DONE) R.string.summary_ready else R.string.meeting_summarising)
    }
    Row(Modifier.clickable(role = Role.Button) { m.openList(Screen.MEETING) }.padding(vertical = 12.dp), Arrangement.spacedBy(8.dp), Alignment.CenterVertically) {
        Box(Modifier.size(8.dp).background(if (now?.stage == Stage.RECORDING) Ink.wrong else Ink.brand, CircleShape))
        Say(text, style = Type.tiny, color = Ink.quiet, lines = 1)
    }
}
