package com.talixio.talia

import android.annotation.SuppressLint
import android.app.role.RoleManager
import android.app.StatusBarManager
import android.appwidget.AppWidgetManager
import android.appwidget.AppWidgetProvider
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.graphics.drawable.Icon
import android.os.Build
import android.provider.Settings
import android.service.quicksettings.Tile
import android.service.quicksettings.TileService
import android.widget.RemoteViews

/** Talia in the quick settings: a touch and she listens. */
class SpeakTile : TileService() {
    override fun onStartListening() { qsTile?.apply { state = Tile.STATE_INACTIVE; updateTile() } }

    @SuppressLint("StartActivityAndCollapseDeprecated") // the way of this app's target (Android 10)
    @Suppress("DEPRECATION")
    override fun onClick() = startActivityAndCollapse(Intent(this, MainActivity::class.java).setAction(MainActivity.SPEAK).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
}

/** Talia on the home screen: the light to speak, and how many things wait. */
class Widget : AppWidgetProvider() {
    override fun onUpdate(c: Context, manager: AppWidgetManager, ids: IntArray) = draw(c)

    companion object {
        fun draw(c: Context) {
            val s = Session(c)
            val n = s.waiting
            val v = RemoteViews(c.packageName, R.layout.widget)
            v.setTextViewText(R.id.waits, if (!s.paired) c.getString(R.string.widget_connect) else if (n > 0) c.resources.getQuantityString(R.plurals.waiting, n, n) else c.getString(R.string.nothing_waits))
            v.setOnClickPendingIntent(R.id.light, Notices.open(c, MainActivity.SPEAK))
            v.setOnClickPendingIntent(R.id.words, Notices.open(c, if (n > 0) MainActivity.TODO else MainActivity.SPEAK))
            AppWidgetManager.getInstance(c)?.apply { updateAppWidget(getAppWidgetIds(ComponentName(c, Widget::class.java)), v) }
        }
    }
}

/** The ways to reach Talia from anywhere, and how to turn each on. */
class Quick(private val c: Context) {
    /** The app the phone's side button, or a long press on its home button, calls. */
    val assistant get() = Build.VERSION.SDK_INT >= 29 && c.getSystemService(RoleManager::class.java).isRoleHeld(RoleManager.ROLE_ASSISTANT)

    /** Android lets no app take this place by itself: its own settings page, where the person chooses. */
    fun chooseAssistant() {
        val pages = listOf(Settings.ACTION_VOICE_INPUT_SETTINGS, Settings.ACTION_MANAGE_DEFAULT_APPS_SETTINGS, Settings.ACTION_SETTINGS)
        val page = pages.map { Intent(it).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK) }.first { it.action == Settings.ACTION_SETTINGS || it.resolveActivity(c.packageManager) != null }
        c.startActivity(page)
    }

    val canAddTile get() = Build.VERSION.SDK_INT >= 33
    fun addTile() {
        if (Build.VERSION.SDK_INT >= 33) c.getSystemService(StatusBarManager::class.java)
            .requestAddTileService(ComponentName(c, SpeakTile::class.java), c.getString(R.string.app_name), Icon.createWithResource(c, R.drawable.ic_mic), {}, {})
    }

    val canAddWidget get() = AppWidgetManager.getInstance(c)?.isRequestPinAppWidgetSupported == true
    fun addWidget() { AppWidgetManager.getInstance(c)?.requestPinAppWidget(ComponentName(c, Widget::class.java), null, null) }
}
