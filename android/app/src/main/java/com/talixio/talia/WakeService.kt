package com.talixio.talia

import android.Manifest
import android.annotation.SuppressLint
import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.media.AudioFormat
import android.media.AudioRecord
import android.media.MediaRecorder
import android.os.Handler
import android.os.IBinder
import android.os.Looper
import android.os.SystemClock
import android.provider.Settings
import android.webkit.CookieManager
import android.widget.Toast
import org.json.JSONObject
import java.io.File
import java.net.HttpURLConnection
import java.net.URL
import java.security.MessageDigest

/**
 * Listening for « Talia » (J6-1, 1.164.0): a foreground service, on only when the user turns it on from Talia's screen,
 * with its notification (and Android's microphone marker) the whole time. Its three models come from the assistant
 * (GET /api/talia/wake, signed in like the page), kept by their sha256. The sound stays in memory, 80 ms at a time:
 * nothing is recorded or sent. On the word, the microphone is released and Talia opens listening, as with the button;
 * it listens again when Talia's screen is back to rest (TaliaNative.wakeIdle), or after a minute at most.
 */
class WakeService : Service() {
    @Volatile private var stop = false
    @Volatile private var paused = false
    @Volatile private var resumeAt = 0L
    private var worker: Thread? = null
    private val main = Handler(Looper.getMainLooper())

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        when (intent?.action) {
            STOP -> { shutdown(); return START_NOT_STICKY }
            RESUME -> { paused = false; return START_STICKY }
        }
        startForeground(2, notice())
        if (worker == null) {
            val origin = intent?.getStringExtra("origin") ?: getSharedPreferences(PREFS, MODE_PRIVATE).getString("origin", "") ?: ""
            stop = false
            worker = Thread({ run(origin) }, "talia-wake").also { it.start() }
        }
        running = true
        return START_STICKY
    }

    override fun onDestroy() {
        stop = true
        running = false
        super.onDestroy()
    }

    private fun shutdown() {
        stop = true
        running = false
        getSharedPreferences(PREFS, MODE_PRIVATE).edit().putBoolean("wake", false).apply()
        stopForeground(STOP_FOREGROUND_REMOVE)
        stopSelf()
    }

    private fun say(id: Int) = main.post { Toast.makeText(this, id, Toast.LENGTH_LONG).show() }

    @SuppressLint("MissingPermission")
    private fun run(origin: String) {
        val det = try { models(origin) } catch (e: Exception) { null }
        if (det == null) { say(R.string.wake_no_model); main.post { shutdown() }; return }
        val threshold = getSharedPreferences(PREFS, MODE_PRIVATE).getFloat("threshold", 0.5f)
        val patience = getSharedPreferences(PREFS, MODE_PRIVATE).getInt("patience", 1) // chunks in a row at the threshold
        var inRow = 0
        val chunk = ShortArray(WakeDetector.CHUNK)
        var rec: AudioRecord? = null
        var last = 0L
        det.use {
            while (!stop) {
                if (paused && SystemClock.elapsedRealtime() > resumeAt) paused = false // a minute at most without word
                if (paused || checkSelfPermission(Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) {
                    rec?.let { it.stop(); it.release() }; rec = null
                    Thread.sleep(200); continue
                }
                if (rec == null) {
                    val min = AudioRecord.getMinBufferSize(16000, AudioFormat.CHANNEL_IN_MONO, AudioFormat.ENCODING_PCM_16BIT)
                    rec = AudioRecord(MediaRecorder.AudioSource.VOICE_RECOGNITION, 16000, AudioFormat.CHANNEL_IN_MONO, AudioFormat.ENCODING_PCM_16BIT, maxOf(min, WakeDetector.CHUNK * 4))
                    if (rec!!.state != AudioRecord.STATE_INITIALIZED) { rec!!.release(); rec = null; Thread.sleep(1000); continue }
                    rec!!.startRecording()
                }
                var got = 0
                while (got < chunk.size && !stop && !paused) {
                    val n = rec!!.read(chunk, got, chunk.size - got)
                    if (n <= 0) break
                    got += n
                }
                if (got < chunk.size) continue
                val score = try { det.feed(chunk) } catch (e: Exception) { say(R.string.wake_no_model); main.post { shutdown() }; break }
                val now = SystemClock.elapsedRealtime()
                inRow = if (score >= threshold) inRow + 1 else 0
                if (inRow >= patience && now - last > 2000) {
                    inRow = 0
                    last = now
                    paused = true
                    resumeAt = now + 60_000
                    rec?.let { r -> r.stop(); r.release() }; rec = null // the microphone, for Talia's page
                    main.post { wake() }
                }
            }
            rec?.let { it.stop(); it.release() }
        }
    }

    /** The three models from the assistant, downloaded only when their sha256 changed. */
    private fun models(origin: String): WakeDetector? {
        if (!origin.startsWith("https://")) return null
        val cookie = CookieManager.getInstance().getCookie(origin) ?: ""
        val get = { path: String ->
            val c = URL("$origin/$path").openConnection() as HttpURLConnection
            c.setRequestProperty("Cookie", cookie)
            c.setRequestProperty("X-Talixio", "1")
            c.connectTimeout = 15000; c.readTimeout = 60000
            try {
                if (c.responseCode != 200) throw IllegalStateException("HTTP ${c.responseCode}")
                c.inputStream.use { it.readBytes() }
            } finally { c.disconnect() }
        }
        val info = JSONObject(String(get("api/talia/wake")))
        if (!info.optBoolean("available")) return null
        getSharedPreferences(PREFS, MODE_PRIVATE).edit().putFloat("threshold", info.optDouble("threshold", 0.5).toFloat())
            .putInt("patience", info.optInt("patience", 1).coerceIn(1, 5)).apply()
        val files = info.getJSONObject("files")
        val dir = File(filesDir, "wake").apply { mkdirs() }
        val bytes = HashMap<String, ByteArray>()
        for (name in listOf("melspectrogram.onnx", "embedding_model.onnx", "talia.onnx")) {
            val sha = files.getJSONObject(name).getString("sha256")
            val f = File(dir, name)
            var b = if (f.exists()) f.readBytes() else null
            if (b == null || sha256(b) != sha) {
                b = get("api/talia/wake/$name")
                if (sha256(b) != sha) throw IllegalStateException("$name does not match")
                f.writeBytes(b)
            }
            bytes[name] = b
        }
        return WakeDetector(bytes["melspectrogram.onnx"]!!, bytes["embedding_model.onnx"]!!, bytes["talia.onnx"]!!)
    }

    /** « Talia » heard: Talia's screen, listening. Straight when Android lets it (« display over other apps »), else by a full-screen notice. */
    private fun wake() {
        val open = Intent(this, MainActivity::class.java).setAction(MainActivity.SPEAK).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        if (MainActivity.visible || Settings.canDrawOverlays(this)) {
            try { startActivity(open); return } catch (_: Exception) {}
        }
        val nm = getSystemService(NotificationManager::class.java) ?: return
        nm.createNotificationChannel(NotificationChannel(HEARD, getString(R.string.wake_heard_channel), NotificationManager.IMPORTANCE_HIGH))
        val pi = PendingIntent.getActivity(this, 3, open, PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
        nm.notify(3, Notification.Builder(this, HEARD).setSmallIcon(R.drawable.ic_mic).setContentTitle(getString(R.string.app_name))
            .setContentText(getString(R.string.wake_heard)).setContentIntent(pi).setFullScreenIntent(pi, true).setAutoCancel(true)
            .setCategory(Notification.CATEGORY_CALL).setTimeoutAfter(30_000).build())
    }

    private fun notice(): Notification {
        val nm = getSystemService(NotificationManager::class.java)
        nm?.createNotificationChannel(NotificationChannel(CHANNEL, getString(R.string.wake_channel), NotificationManager.IMPORTANCE_LOW))
        val off = PendingIntent.getService(this, 4, Intent(this, WakeService::class.java).setAction(STOP), PendingIntent.FLAG_IMMUTABLE)
        val open = PendingIntent.getActivity(this, 5, Intent(this, MainActivity::class.java).setAction(MainActivity.SPEAK), PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
        return Notification.Builder(this, CHANNEL).setSmallIcon(R.drawable.ic_mic).setContentTitle(getString(R.string.app_name))
            .setContentText(getString(R.string.wake_listening)).setContentIntent(open).setOngoing(true).setShowWhen(false)
            .addAction(Notification.Action.Builder(null, getString(R.string.wake_stop), off).build()).build()
    }

    companion object {
        const val STOP = "com.talixio.talia.WAKE_STOP"
        const val RESUME = "com.talixio.talia.WAKE_RESUME"
        const val CHANNEL = "talia_wake"
        const val HEARD = "talia_heard"
        const val PREFS = "talia_wake"
        @Volatile var running = false

        fun sha256(b: ByteArray): String = MessageDigest.getInstance("SHA-256").digest(b).joinToString("") { "%02x".format(it) }

        fun start(c: Context, origin: String) {
            c.getSharedPreferences(PREFS, MODE_PRIVATE).edit().putBoolean("wake", true).putString("origin", origin).apply()
            c.startForegroundService(Intent(c, WakeService::class.java).putExtra("origin", origin))
        }
        /** The assistant's address changed: its models are read there from the next start (those loaded keep listening). */
        fun moved(c: Context, origin: String) { c.getSharedPreferences(PREFS, MODE_PRIVATE).edit().putString("origin", origin).apply() }
        fun stop(c: Context) { c.startService(Intent(c, WakeService::class.java).setAction(STOP)) }
        fun resume(c: Context) { if (running) c.startService(Intent(c, WakeService::class.java).setAction(RESUME)) }
    }
}
