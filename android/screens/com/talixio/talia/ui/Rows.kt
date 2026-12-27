package com.talixio.talia.ui

import androidx.compose.animation.core.animateDpAsState
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.selection.toggleable
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.unit.dp

// The lines of the settings.

@Composable
fun Switch(title: String, why: String, on: Boolean, onTouch: () -> Unit) =
    Row(Modifier.fillMaxWidth().toggleable(on, role = Role.Switch) { onTouch() }.heightIn(min = 64.dp).padding(vertical = 12.dp), verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1f).padding(end = 14.dp)) { Say(title, style = Type.strong); if (why.isNotEmpty()) Say(why, style = Type.small, color = Ink.quiet) }
        val x by animateDpAsState(if (on) 24.dp else 6.dp, label = "switch")
        Box(Modifier.size(52.dp, 32.dp).clip(CircleShape).background(if (on) Ink.brand else Color.Transparent).border(2.dp, if (on) Ink.brand else Ink.edge, CircleShape), Alignment.CenterStart) {
            Box(Modifier.offset(x = x).size(20.dp).background(if (on) Ink.onBrand else Ink.quiet, CircleShape))
        }
    }

@Composable
fun Row_(title: String, why: String, action: String, color: Color = Ink.text, onTouch: (() -> Unit)? = null) =
    Row(Modifier.fillMaxWidth().then(if (onTouch != null) Modifier.clickable(role = Role.Button, onClick = onTouch) else Modifier).heightIn(min = 64.dp).padding(vertical = 12.dp), verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1f).padding(end = 14.dp)) { Say(title, style = Type.strong, color = color); if (why.isNotEmpty()) Say(why, style = Type.small, color = Ink.quiet) }
        if (action.isNotEmpty()) Say(action, style = Type.small, color = Ink.brand)
    }

@Composable
fun Part(title: String) = Say(title, Modifier.padding(top = 20.dp), Type.small.copy(fontWeight = Type.strong.fontWeight), Ink.brand)
