package com.talixio.talia.ui

import android.text.format.DateUtils
import androidx.compose.runtime.Composable
import androidx.compose.ui.text.ExperimentalTextApi
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontVariation
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.talixio.talia.R

// What the shared screens (android/screens) ask of the device they are on; the PC's: desktop/, Pc.kt.

@Composable fun stringResource(id: Int, vararg with: Any): String = androidx.compose.ui.res.stringResource(id, *with)
@Composable fun pluralStringResource(id: Int, n: Int, vararg with: Any): String = androidx.compose.ui.res.pluralStringResource(id, n, *with)
@Composable fun stringArrayResource(id: Int): Array<String> = androidx.compose.ui.res.stringArrayResource(id)
@Composable fun colorResource(id: Int) = androidx.compose.ui.res.colorResource(id)

@OptIn(ExperimentalTextApi::class)
fun geist(w: FontWeight) = FontFamily(Font(R.font.geist, w, variationSettings = FontVariation.Settings(FontVariation.weight(w.weight))))

/** « 5 minutes ago »; empty when not known. [at]: in seconds. */
fun age(at: Long): String = if (at <= 0) "" else DateUtils.getRelativeTimeSpanString(at * 1000, System.currentTimeMillis(), DateUtils.MINUTE_IN_MILLIS).toString()

@Composable
fun WholeWindow(onClose: () -> Unit, content: @Composable () -> Unit) = Dialog(onClose, DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false), content)
