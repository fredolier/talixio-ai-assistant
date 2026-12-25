package com.talixio.talia

import android.Manifest
import android.annotation.SuppressLint
import android.app.Activity
import android.app.AlertDialog
import android.app.DownloadManager
import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.os.Build
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Bundle
import android.os.Environment
import android.provider.Settings
import android.speech.tts.TextToSpeech
import android.speech.tts.UtteranceProgressListener
import android.text.InputType
import android.view.KeyEvent
import android.webkit.CookieManager
import android.webkit.JavascriptInterface
import android.webkit.PermissionRequest
import android.webkit.URLUtil
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebResourceResponse
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import java.util.Locale

/**
 * Talia for Android (J6a, 1.123.0; PRD R280, R301): the assistant's Talia screen (#talia) in a WebView, signed in like the
 * browser. What the web page cannot do in a WebView, the app does: the phone's voice (Android's TextToSpeech, exposed as
 * window.TaliaNative: the WebView has no speechSynthesis), the microphone permission, a « Speak » shortcut on the home
 * screen, and the headset's button. Only the assistant's own address is shown inside; any other link opens in the browser.
 */
class MainActivity : Activity() {
    private lateinit var web: WebView
    private var tts: TextToSpeech? = null
    private var ttsReady = false
    private var origin = ""
    private var speakOnLoad = false
    private var opening = false // the assistant's address was just loaded: what it shows is looked at once
    private var dialog: AlertDialog? = null

    @SuppressLint("SetJavaScriptEnabled")
    override fun onCreate(state: Bundle?) {
        super.onCreate(state)
        web = WebView(this)
        setContentView(web)
        web.settings.javaScriptEnabled = true
        web.settings.domStorageEnabled = true
        web.settings.mediaPlaybackRequiresUserGesture = false
        web.addJavascriptInterface(Bridge(), "TaliaNative")
        web.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView, req: WebResourceRequest): Boolean {
                if (sameOrigin(req.url)) return false
                startActivity(Intent(Intent.ACTION_VIEW, req.url)) // never another site inside, with the bridge
                return true
            }
            override fun onPageFinished(view: WebView, url: String) {
                if (opening) { opening = false; view.clearHistory(); lookAtPage() }
                if (speakOnLoad && sameOrigin(Uri.parse(url))) { speakOnLoad = false; listen() }
            }
            override fun onReceivedError(view: WebView, req: WebResourceRequest, error: WebResourceError) {
                if (req.isForMainFrame) unreachable()
            }
            override fun onReceivedHttpError(view: WebView, req: WebResourceRequest, response: WebResourceResponse) {
                if (req.isForMainFrame && response.statusCode >= 500) unreachable()
            }
        }
        web.webChromeClient = object : WebChromeClient() {
            override fun onPermissionRequest(request: PermissionRequest) {
                // the microphone, for the assistant's own page only
                if (!sameOrigin(request.origin) || !request.resources.contains(PermissionRequest.RESOURCE_AUDIO_CAPTURE)) { request.deny(); return }
                if (checkSelfPermission(Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED) {
                    request.grant(arrayOf(PermissionRequest.RESOURCE_AUDIO_CAPTURE))
                } else {
                    pending = request
                    requestPermissions(arrayOf(Manifest.permission.RECORD_AUDIO), MIC)
                }
            }
        }
        web.setDownloadListener { url, agent, disposition, type, _ -> download(url, agent, disposition, type) }
        // 1.167.0: Google's speech engine when the phone has it (Samsung's own read French with a Spanish accent)
        val google = try { packageManager.getPackageInfo("com.google.android.tts", 0); "com.google.android.tts" } catch (e: Exception) { null }
        tts = TextToSpeech(this, { status ->
            ttsReady = status == TextToSpeech.SUCCESS
            tts?.language = if (Locale.getDefault().language == "fr") Locale.FRANCE else Locale.getDefault()
            tts?.setOnUtteranceProgressListener(object : UtteranceProgressListener() {
                override fun onStart(id: String) {}
                override fun onDone(id: String) { spoken(id) }
                @Deprecated("Deprecated in Java") override fun onError(id: String) { spoken(id) }
                override fun onError(id: String, code: Int) { spoken(id) }
            })
        }, google)
        speakOnLoad = intent?.action == SPEAK
        if (speakOnLoad) wakeOver()
        notifyAlways()
        origin = getPreferences(MODE_PRIVATE).getString("origin", "") ?: ""
        // 1.265.0: the app its assistant served already knows it; an address chosen by hand is never replaced
        if (origin.isEmpty()) AssistantAddress.written(this).let { if (it.isNotEmpty()) keep(it) }
        if (origin.isEmpty()) askServer() else open()
        if (intent?.action == ADDRESS && origin.isNotEmpty()) askServer()
        // 1.164.0 (J6-1): the wake word stays on across launches once the user turned it on
        if (origin.isNotEmpty() && !WakeService.running && getSharedPreferences(WakeService.PREFS, MODE_PRIVATE).getBoolean("wake", false)
            && checkSelfPermission(Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED) WakeService.start(this, origin)
    }

    private var pending: PermissionRequest? = null

    override fun onRequestPermissionsResult(code: Int, perms: Array<out String>, results: IntArray) {
        if (code == NOTIFY) { if (results.isNotEmpty() && results[0] == PackageManager.PERMISSION_GRANTED) notifyAlways(); return }
        if (code != MIC) return
        val ok = results.isNotEmpty() && results[0] == PackageManager.PERMISSION_GRANTED
        if (wakeAfterMic) { wakeAfterMic = false; if (ok) wakeOn() }
        pending?.let { if (ok) it.grant(arrayOf(PermissionRequest.RESOURCE_AUDIO_CAPTURE)) else it.deny() }
        pending = null
        if (!ok) Toast.makeText(this, R.string.mic_refused, Toast.LENGTH_LONG).show()
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        if (intent.action == SPEAK) { wakeOver(); listen() }
        if (intent.action == ADDRESS) askServer()
    }

    /** The headset's button (a wired or Bluetooth headset, while the app is in front): Talia listens, or stops. */
    override fun onKeyDown(code: Int, event: KeyEvent): Boolean {
        if (code == KeyEvent.KEYCODE_HEADSETHOOK || code == KeyEvent.KEYCODE_MEDIA_PLAY_PAUSE) { listen(); return true }
        if (code == KeyEvent.KEYCODE_BACK && web.canGoBack()) { web.goBack(); return true }
        return super.onKeyDown(code, event)
    }

    override fun onResume() { super.onResume(); visible = true }
    override fun onPause() { visible = false; super.onPause() }

    /**
     * The wake word on (J6-1): the microphone permission first; then, once, the offer of « display over other apps », so
     * that « Talia » opens the screen straight even from another app (without it, a full-screen notice does).
     */
    private fun wakeOn() {
        if (checkSelfPermission(Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) {
            wakeAfterMic = true
            requestPermissions(arrayOf(Manifest.permission.RECORD_AUDIO), MIC); return
        }
        WakeService.start(this, origin)
        val prefs = getSharedPreferences(WakeService.PREFS, MODE_PRIVATE)
        if (!Settings.canDrawOverlays(this) && !prefs.getBoolean("overlay_asked", false)) {
            prefs.edit().putBoolean("overlay_asked", true).apply()
            AlertDialog.Builder(this).setTitle(R.string.wake_overlay_title).setMessage(R.string.wake_overlay_text)
                .setPositiveButton(R.string.ok) { _, _ -> startActivity(Intent(Settings.ACTION_MANAGE_OVERLAY_PERMISSION, Uri.parse("package:$packageName"))) }
                .setNegativeButton(R.string.later, null).show()
        }
    }
    private var wakeAfterMic = false

    override fun onDestroy() {
        dialog?.dismiss()
        tts?.shutdown()
        web.destroy()
        super.onDestroy()
    }

    /** From the notification or the shortcut: over the lock screen, screen on (J6-2). */
    private fun wakeOver() {
        if (Build.VERSION.SDK_INT >= 27) { setShowWhenLocked(true); setTurnScreenOn(true) }
    }

    /**
     * The permanent notification (J6-2, 1.124.0): « Talia · Touch to speak », always in the shade and on the lock screen;
     * a touch opens Talia listening. It is posted by the app (no service, nothing runs in the background).
     */
    private fun notifyAlways() {
        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(arrayOf(Manifest.permission.POST_NOTIFICATIONS), NOTIFY); return
        }
        val nm = getSystemService(NotificationManager::class.java) ?: return
        nm.createNotificationChannel(NotificationChannel(CHANNEL, getString(R.string.channel), NotificationManager.IMPORTANCE_LOW))
        val open = PendingIntent.getActivity(this, 0, Intent(this, MainActivity::class.java).setAction(SPEAK),
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
        val n = Notification.Builder(this, CHANNEL)
            .setSmallIcon(R.drawable.ic_mic).setContentTitle(getString(R.string.app_name)).setContentText(getString(R.string.touch_to_speak))
            .setContentIntent(open).setOngoing(true).setShowWhen(false).setVisibility(Notification.VISIBILITY_PUBLIC)
            .addAction(Notification.Action.Builder(null, getString(R.string.speak), open).build())
            .build()
        nm.notify(1, n)
    }

    /**
     * 1.258.0: a file of the assistant's (Talia's own update, a document). A WebView downloads nothing by itself: Android's
     * download manager does, with the page's session, and its notification opens the file. The session goes to the
     * assistant's own address only.
     */
    private fun download(url: String, agent: String?, disposition: String?, type: String?) {
        val u = Uri.parse(url)
        if (!sameOrigin(u)) return
        val name = URLUtil.guessFileName(url, disposition, type)
        val req = DownloadManager.Request(u).setTitle(name).setMimeType(type)
            .setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
        CookieManager.getInstance().getCookie(url)?.let { req.addRequestHeader("Cookie", it) }
        agent?.let { req.addRequestHeader("User-Agent", it) }
        // before Android 10 the shared folder asks for one more permission: the app's own folder there
        if (Build.VERSION.SDK_INT >= 29) req.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name)
        else req.setDestinationInExternalFilesDir(this, Environment.DIRECTORY_DOWNLOADS, name)
        getSystemService(DownloadManager::class.java).enqueue(req)
        Toast.makeText(this, R.string.downloading, Toast.LENGTH_LONG).show()
    }

    private fun sameOrigin(u: Uri): Boolean {
        val o = Uri.parse(origin)
        return u.scheme == "https" && u.host == o.host && u.port == o.port
    }

    private fun open() {
        opening = true
        web.loadUrl("$origin/#talia")
    }

    private fun keep(address: String) {
        origin = address
        getPreferences(MODE_PRIVATE).edit().putString("origin", origin).apply()
        WakeService.moved(this, origin)
    }

    private fun listen() {
        web.evaluateJavascript("location.hash='#talia'; window.taliaToggle && taliaToggle().catch(()=>{});", null)
    }

    private fun show(b: AlertDialog.Builder): AlertDialog? {
        if (isFinishing || isDestroyed) return null
        dialog?.dismiss()
        return b.show().also { dialog = it }
    }

    /** The page is the assistant's when it holds Talia's screen (web/public/app.html): the server's root page, say, does not. */
    private fun lookAtPage() {
        if (dialog?.isShowing == true) return // it could not be reached: said already
        web.evaluateJavascript("!!document.getElementById('talia-orb')") { if (it == "false") askServer(R.string.server_other) }
    }

    /** Offline, or the server does not answer: try again, or change the address; the back button leaves the app. */
    private fun unreachable() {
        opening = false
        show(AlertDialog.Builder(this).setTitle(R.string.server_unreachable).setMessage(origin)
            .setPositiveButton(R.string.retry) { _, _ -> opening = true; web.reload() }
            .setNeutralButton(R.string.server_change) { _, _ -> askServer() }
            .setOnCancelListener { finish() })
    }

    /**
     * The assistant's address: typed the first time, or changed at any time (Talia's settings, the sign-in page, a long
     * press on the icon, a page that is no assistant's). It is kept only once a Talixio assistant answered there.
     */
    private fun askServer(why: Int = 0) {
        val input = EditText(this)
        input.hint = getString(R.string.server_hint)
        input.inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_URI
        input.setText(if (why == 0) origin else AssistantAddress.written(this).ifEmpty { origin })
        input.setSelection(input.text.length)
        val note = TextView(this)
        if (why != 0) note.setText(why)
        val pad = (20 * resources.displayMetrics.density).toInt()
        val box = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(pad, pad / 2, pad, 0); addView(note); addView(input) }
        val b = AlertDialog.Builder(this).setTitle(R.string.server_title).setView(box).setPositiveButton(R.string.ok, null)
        if (origin.isEmpty()) b.setOnCancelListener { finish() } else b.setNegativeButton(R.string.cancel, null)
        val d = show(b) ?: return
        val ok = d.getButton(AlertDialog.BUTTON_POSITIVE) // set here: the dialog stays open while the address is checked
        ok.setOnClickListener {
            val address = AssistantAddress.tidy(input.text.toString())
            if (address.isEmpty()) { note.setText(R.string.server_bad); return@setOnClickListener }
            ok.isEnabled = false
            note.setText(R.string.server_checking)
            Thread {
                val found = AssistantAddress.check(address)
                runOnUiThread { if (d.isShowing) { ok.isEnabled = true; answered(found, d, note) } }
            }.start()
        }
    }

    private fun answered(found: AssistantAddress.Found, d: AlertDialog, note: TextView) = when (found.state) {
        AssistantAddress.State.ASSISTANT -> { d.dismiss(); keep(found.address); open() }
        AssistantAddress.State.SOMETHING_ELSE -> note.setText(R.string.server_other)
        AssistantAddress.State.UNREACHABLE -> note.setText(R.string.server_unreachable)
    }

    private fun spoken(id: String) {
        runOnUiThread { web.evaluateJavascript("window.taliaSpokenNative && taliaSpokenNative(${org.json.JSONObject.quote(id)});", null) }
    }

    /** What the Talia page calls (app.js: taliaSay, taliaHalt). */
    inner class Bridge {
        @JavascriptInterface fun ready(): Boolean = ttsReady
        @JavascriptInterface fun speak(text: String, lang: String, id: String) {
            val t = tts ?: return spoken(id)
            if (!ttsReady) return spoken(id)
            val loc = if (lang.startsWith("fr")) Locale.FRANCE else Locale.US
            t.language = loc
            // 1.167.0: the best voice of the language on the phone itself (no network), not the engine's first
            try {
                t.voices?.filter { it.locale.language == loc.language && !it.isNetworkConnectionRequired && !it.features.contains("notInstalled") }
                    ?.sortedWith(compareBy({ if (it.locale.country == loc.country) 0 else 1 }, { -it.quality }))
                    ?.firstOrNull()?.let { t.voice = it }
            } catch (e: Exception) { /* the language's default voice, then */ }
            t.setSpeechRate(1.05f)
            t.speak(text.take(4000), TextToSpeech.QUEUE_FLUSH, null, id)
        }
        @JavascriptInterface fun stop() { tts?.stop() }
        // 1.164.0 (J6-1): the wake word « Talia », turned on and off from Talia's screen
        @JavascriptInterface fun wakeSupported(): Boolean = true
        @JavascriptInterface fun wakeIsOn(): Boolean = WakeService.running
        @JavascriptInterface fun wake(on: Boolean) { runOnUiThread { if (on) wakeOn() else WakeService.stop(this@MainActivity) } }
        @JavascriptInterface fun wakeIdle() { WakeService.resume(this@MainActivity) }
        // 1.265.0: from Talia's settings and the sign-in page
        @JavascriptInterface fun changeAddress() { runOnUiThread { askServer() } }
        @JavascriptInterface fun version(): String = packageManager.getPackageInfo(packageName, 0).versionName ?: ""
        // 1.224.0 (lot 4): the states felt in the hand: « 25 », « 25,90,25 » (on/off/on, ms), the sounds' grammar
        @JavascriptInterface fun vibrate(pattern: String) {
            val ms = pattern.split(',').mapNotNull { it.trim().toLongOrNull()?.coerceIn(0L, 1000L) }.take(8)
            if (ms.isEmpty()) return
            val v = getSystemService(android.os.Vibrator::class.java) ?: return
            if (!v.hasVibrator()) return
            val wave = LongArray(ms.size + 1) { if (it == 0) 0L else ms[it - 1] } // starts at once: 0, then on/off/on
            v.vibrate(android.os.VibrationEffect.createWaveform(wave, -1))
        }
    }

    companion object {
        const val SPEAK = "com.talixio.talia.SPEAK"
        const val ADDRESS = "com.talixio.talia.ADDRESS"
        const val MIC = 7
        const val NOTIFY = 8
        const val CHANNEL = "talia"
        @Volatile var visible = false
    }
}
