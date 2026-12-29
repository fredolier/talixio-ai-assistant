package com.talixio.talia

import android.Manifest
import android.app.KeyguardManager
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.provider.Settings
import android.speech.RecognizerIntent
import android.view.KeyEvent
import android.view.WindowManager
import androidx.activity.ComponentActivity
import androidx.activity.SystemBarStyle
import androidx.activity.compose.BackHandler
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.activity.viewModels
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.talixio.talia.ui.Access
import com.talixio.talia.ui.Address
import com.talixio.talia.ui.Allowed
import com.talixio.talia.ui.Confirm
import com.talixio.talia.ui.Covered
import com.talixio.talia.ui.Goals
import com.talixio.talia.ui.Home
import com.talixio.talia.ui.Ink
import com.talixio.talia.ui.Dictated
import com.talixio.talia.ui.Linked
import com.talixio.talia.ui.Meeting
import com.talixio.talia.ui.Scan
import com.talixio.talia.ui.Shape
import com.talixio.talia.ui.Todos
import com.talixio.talia.ui.Welcome

/**
 * Talia for Android: her own screens, on the phone. What she knows and does stays on the person's assistant, reached
 * through its API (TaliaModel, :core). Here: the screens' frame, what Android is asked for, and the ways in (the icon,
 * « Speak », the notifications, the widget, the quick settings, the phone's side button, the wake word, the headset's
 * button, the page's link).
 */
class MainActivity : ComponentActivity() {
    internal val talia by viewModels<TaliaModel> { viewModelFactory { initializer { TaliaModel(application) } } }
    private var allowed by mutableStateOf<Allowed?>(null)
    private var wakeAfterMicrophone = false
    private var askedByTalia = false

    private val microphone = registerForActivityResult(ActivityResultContracts.RequestPermission()) { ok ->
        look()
        if (ok && wakeAfterMicrophone) wake(true)
        if (ok && askedByTalia) talia.microphoneGranted()
        // refused for good: Android no longer asks, its settings do
        if (!ok && !shouldShowRequestPermissionRationale(Manifest.permission.RECORD_AUDIO)) startActivity(Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:$packageName")))
        wakeAfterMicrophone = false; askedByTalia = false
    }

    override fun onCreate(state: Bundle?) {
        super.onCreate(state)
        val dark = SystemBarStyle.dark(getColor(R.color.background))
        enableEdgeToEdge(dark, dark)
        look()
        talia.cover()
        setContent { Screens() }
        if (state == null) enter(intent)
        if (Notices.allowed(this) && talia.session.paired) Notices.always(this)
        if (talia.session.paired) Watch.start(this)
        // the wake word stays on across launches once the person turned it on
        if (talia.session.paired && talia.session.wake && !WakeService.running && hears()) WakeService.start(this)
    }

    @androidx.compose.runtime.Composable
    private fun Screens() {
        val a = allowed ?: return
        LaunchedEffect(talia.askMicrophone) { if (talia.askMicrophone) { talia.askMicrophone = false; askedByTalia = true; askMicrophone() } }
        LaunchedEffect(talia.locked) { if (talia.locked) getSystemService(KeyguardManager::class.java).requestDismissKeyguard(this@MainActivity, notUnlocked) }
        // in a pocket, or while one speaks for long, nobody touches the screen: were it to go dark, Android would take the microphone back in the middle of the turn
        LaunchedEffect(talia.byHeadset, talia.dictating) { if (talia.byHeadset || talia.dictating) window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON) else window.clearFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON) }
        BackHandler(talia.screen != Screen.HOME && talia.screen != Screen.WELCOME || talia.shown != null) { talia.back() }
        Box(Modifier.fillMaxSize().background(Ink.background)) {
            if (talia.covered) Covered(talia) else when (talia.screen) {
                Screen.WELCOME -> Welcome(talia)
                Screen.SCAN -> Scan(talia)
                Screen.ADDRESS -> Address(talia)
                Screen.CONFIRM -> Confirm(talia)
                Screen.LINKED -> Linked(talia)
                Screen.ACCESS -> Access(talia, a)
                Screen.HOME -> Home(talia)
                Screen.TODO, Screen.TODO_ONE -> Todos(talia)
                Screen.GOALS, Screen.GOAL_ONE -> Goals(talia)
                Screen.MEETING -> Meeting(talia)
                Screen.SETTINGS -> com.talixio.talia.ui.Settings(talia, a, remember { Quick(this@MainActivity) })
            }
            if (!talia.covered) Dictated(talia, Modifier.align(Alignment.BottomCenter).background(Ink.sheet, Shape.sheet).navigationBarsPadding())
        }
    }

    override fun onNewIntent(intent: Intent) { super.onNewIntent(intent); talia.cover(); enter(intent) }

    private fun enter(i: Intent?) {
        when (i?.action) {
            SPEAK, Intent.ACTION_ASSIST -> { over(true); talia.listen(called = i.getBooleanExtra(CALLED, false)) }
            Intent.ACTION_VOICE_COMMAND, RecognizerIntent.ACTION_VOICE_SEARCH_HANDS_FREE -> { over(true); talia.listen(headset = true) }
            TODO -> openWhenPaired(Screen.TODO)
            MEETING -> openWhenPaired(Screen.MEETING)
            ADDRESS -> talia.go(Screen.ADDRESS)
            Intent.ACTION_VIEW -> talia.invited(i.getStringExtra("address"), i.getStringExtra("code"))
        }
    }

    private fun openWhenPaired(list: Screen) { if (talia.session.paired) talia.openList(list) }

    private val notUnlocked = object : KeyguardManager.KeyguardDismissCallback() {
        override fun onDismissCancelled() = talia.giveUp()
        override fun onDismissError() = talia.giveUp()
    }

    /** Over the lock screen, only when Talia was called to listen: what is private waits for the unlocking. */
    private fun over(on: Boolean) { if (Build.VERSION.SDK_INT >= 27) { setShowWhenLocked(on); setTurnScreenOn(on) } }

    override fun onResume() { super.onResume(); visible = true; talia.cover(); look(); talia.refresh() }
    override fun onPause() { visible = false; super.onPause() }
    override fun onStop() { over(false); talia.giveUp(); super.onStop() }

    /** A short press on the headset's button, while the app is in front: Talia listens, or stops. The long press comes by [enter]. */
    override fun onKeyDown(code: Int, event: KeyEvent): Boolean {
        if (code == KeyEvent.KEYCODE_HEADSETHOOK || code == KeyEvent.KEYCODE_MEDIA_PLAY_PAUSE) { talia.touch(headset = true); return true }
        return super.onKeyDown(code, event)
    }

    private fun hears() = checkSelfPermission(Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED

    private fun look() {
        allowed = Allowed(hears(), Notices.allowed(this), talia.session.wake, ::askMicrophone, ::askNotices, ::wake, Session.version(this))
    }

    private fun askMicrophone() = microphone.launch(Manifest.permission.RECORD_AUDIO)

    private fun askNotices() {
        if (Notices.allowed(this) || asked) { startActivity(Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, packageName)); return }
        asked = true
        Notices.always(this)
    }
    private var asked = false

    /** The wake word; then, once, « display over other apps », so that « Talia » opens this screen from another app too. */
    private fun wake(on: Boolean) {
        if (!on) { talia.session.wake = false; WakeService.stop(this); look(); return }
        if (!hears()) { wakeAfterMicrophone = true; askMicrophone(); return }
        WakeService.start(this)
        look()
        if (Settings.canDrawOverlays(this) || talia.session.overlayAsked) return
        talia.session.overlayAsked = true
        android.app.AlertDialog.Builder(this).setTitle(R.string.wake_overlay_title).setMessage(R.string.wake_overlay_text)
            .setPositiveButton(R.string.go_on) { _, _ -> startActivity(Intent(Settings.ACTION_MANAGE_OVERLAY_PERMISSION, Uri.parse("package:$packageName"))) }
            .setNegativeButton(R.string.later, null).show()
    }

    companion object {
        const val SPEAK = "com.talixio.talia.SPEAK"
        /** With [SPEAK]: she heard her name, nobody touched the phone. */
        const val CALLED = "called"
        const val ADDRESS = "com.talixio.talia.ADDRESS"
        const val TODO = "com.talixio.talia.TODO"
        const val MEETING = "com.talixio.talia.MEETING"
        @Volatile var visible = false
    }
}
