package com.talixio.talia.ui

import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.layout.size
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.lerp
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import com.talixio.talia.Light

/** Talia's light: its colour says who has the floor, its movement what happens. It follows the real voice. */
@Composable
fun Orb(light: Light, level: Float, online: Boolean, size: Dp, modifier: Modifier = Modifier) {
    val time = rememberInfiniteTransition(label = "light")
    val breath by time.animateFloat(1f, .94f, infiniteRepeatable(tween(2500), RepeatMode.Reverse), label = "breath")
    val turn by time.animateFloat(0f, 360f, infiniteRepeatable(tween(1400, easing = LinearEasing)), label = "turn")
    val wave by time.animateFloat(0f, 1f, infiniteRepeatable(tween(1800)), label = "wave")
    val voice by animateFloatAsState(level, tween(80), label = "voice")
    val off = !online && light == Light.REST
    val color by animateColorAsState(when {
        off -> Ink.quiet
        light == Light.LISTENING -> Ink.text
        light == Light.WAITING -> Ink.waiting
        light == Light.FAILED -> Ink.wrong
        else -> Ink.brand
    }, tween(240), label = "colour")
    val heart by animateFloatAsState(if (light == Light.THINKING) .8f else 1f, tween(240), label = "heart")

    Canvas(modifier.size(size)) {
        val r = this.size.minDimension / 2
        if (off) { drawCircle(color, r - 1.dp.toPx(), style = Stroke(2.dp.toPx())); return@Canvas }
        drawCircle(Brush.radialGradient(0f to color.copy(alpha = .36f), .68f to Color.Transparent, radius = r * 1.92f), r * 1.92f)
        when (light) {
            Light.LISTENING -> drawCircle(color.copy(alpha = .6f), r * (1.1f + .35f * voice), style = Stroke(1.5.dp.toPx()))
            Light.SPEAKING -> drawCircle(color.copy(alpha = .7f * (1 - wave)), r * (1 + .55f * wave), style = Stroke(1.5.dp.toPx()))
            Light.WAITING -> drawCircle(color.copy(alpha = .6f), r * 1.24f, style = Stroke(1.5.dp.toPx()))
            Light.THINKING -> {
                val out = r + 8.dp.toPx()
                drawArc(color, turn, 100f, false, Offset(center.x - out, center.y - out), Size(out * 2, out * 2), style = Stroke(3.dp.toPx(), cap = StrokeCap.Round))
            }
            else -> {}
        }
        val body = r * heart * (if (light == Light.REST) breath else 1f)
        drawCircle(Brush.radialGradient(0f to lerp(color, Color.White, .24f), .58f to color, 1f to lerp(color, Color.Black, .18f),
            center = Offset(center.x, center.y - body * .24f), radius = body * 1.25f), body)
    }
}
