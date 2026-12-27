package com.talixio.talia.ui

import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.talixio.talia.Light
import com.talixio.talia.PcModel
import com.talixio.talia.R
import com.talixio.talia.Screen

// The first start: one button, and the assistant asks in the browser.

@Composable
fun Hello(m: PcModel) = Step(bottom = {
    Wrong(m.pairError)
    if (m.waitsBrowser) Say(stringResource(R.string.connect_wait), Modifier.fillMaxWidth(), Type.small, Ink.brand, TextAlign.Center)
    val name = if (m.pairBusy) R.string.connecting else if (m.waitsBrowser) R.string.connect_again else R.string.connect_pc
    Press(stringResource(name), Modifier.fillMaxWidth(), if (m.waitsBrowser) Look.SECOND else Look.MAIN, !m.pairBusy) { if (m.pairAddress.isEmpty()) m.go(Screen.ADDRESS) else m.connect() }
    Say(stringResource(R.string.connect_how), Modifier.fillMaxWidth(), Type.small, Ink.quiet, TextAlign.Center)
    if (m.pairAddress.isNotEmpty()) Press(m.pairAddress.removePrefix("https://") + " · " + stringResource(R.string.change), Modifier.fillMaxWidth(), Look.QUIET) { m.giveUp(); m.go(Screen.ADDRESS) }
}) {
    Spacer(Modifier.size(24.dp))
    Orb(Light.REST, 0f, true, 128.dp, Modifier.align(Alignment.CenterHorizontally))
    Spacer(Modifier.size(24.dp))
    Heading(stringResource(R.string.hello), Modifier.fillMaxWidth(), Type.display, TextAlign.Center)
    Say(stringResource(R.string.hello_more), Modifier.fillMaxWidth(), color = Ink.quiet, align = TextAlign.Center)
}

/** Only when Talia was not downloaded from the assistant itself, or to change to another. */
@Composable
fun WhichAddress(m: PcModel) = Step(m::back, bottom = {
    Press(stringResource(if (m.pairBusy) R.string.checking else if (m.pairFound) R.string.connect_pc else R.string.check_address), Modifier.fillMaxWidth(), enabled = !m.pairBusy) {
        if (m.pairFound) { m.go(Screen.WELCOME); m.connect() } else m.checkAddress()
    }
}) {
    Heading(stringResource(R.string.address_title))
    Say(stringResource(R.string.address_where), style = Type.small, color = Ink.quiet)
    Field(m.pairAddress, stringResource(R.string.address_title), stringResource(R.string.address_hint), KeyboardOptions(imeAction = ImeAction.Go), m::checkAddress, onChange = m::typeAddress)
    if (m.pairFound) Say(stringResource(R.string.address_found), style = Type.small, color = Ink.done)
    Wrong(m.pairError)
}

@Composable
fun Linked(m: PcModel) = Step(bottom = { Press(stringResource(R.string.start), Modifier.fillMaxWidth()) { m.go(Screen.HOME) } }) {
    Spacer(Modifier.size(96.dp))
    Icon(Draw.CHECK, Modifier.size(64.dp), Ink.done, 1.5f)
    Heading(stringResource(R.string.linked), style = Type.display)
    Say(stringResource(R.string.linked_pc, m.session.address.removePrefix("https://")), color = Ink.quiet)
    if (m.wake) Say(stringResource(R.string.wake_told), color = Ink.quiet)
}
