package com.talixio.talia

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent

/** What Talia puts in the shade. Every one can be read on a locked phone: none says anything of the person's affairs. */
object Notices {
    private const val CHANNEL = "talia"
    private const val NEWS = "talia_news"
    private const val ALWAYS = 1
    const val WAITS = 6
    const val MEETING = 7
    const val SUMMARY = 8

    private fun manager(c: Context) = c.getSystemService(NotificationManager::class.java)
    fun allowed(c: Context) = manager(c).areNotificationsEnabled()

    /** « Talia · Touch to speak » (J6-2, 1.124.0), always there. Making its channel is also what has Android ask for the permission. */
    fun always(c: Context) {
        val open = open(c, MainActivity.SPEAK)
        show(c, ALWAYS, quiet(c, c.getString(R.string.touch_to_speak), MainActivity.SPEAK).addAction(Notification.Action.Builder(null, c.getString(R.string.speak), open).build()).build())
    }

    /** One that stays while something goes on, without a sound; a touch opens the app on [action]. */
    fun quiet(c: Context, text: String, action: String): Notification.Builder {
        manager(c).createNotificationChannel(NotificationChannel(CHANNEL, c.getString(R.string.channel), NotificationManager.IMPORTANCE_LOW))
        return builder(c, CHANNEL, c.getString(R.string.app_name), text, action).setOngoing(true).setShowWhen(false)
    }

    fun waits(c: Context, n: Int) = news(c, WAITS, c.getString(R.string.needs_you), c.resources.getQuantityString(R.plurals.waiting, n, n), MainActivity.TODO)

    fun summary(c: Context, ready: Boolean) = news(c, SUMMARY, c.getString(if (ready) R.string.summary_ready else R.string.summary_failed),
        c.getString(if (ready) R.string.summary_touch else R.string.summary_failed_more), MainActivity.MEETING)

    private fun news(c: Context, id: Int, title: String, text: String, action: String) {
        manager(c).createNotificationChannel(NotificationChannel(NEWS, c.getString(R.string.news_channel), NotificationManager.IMPORTANCE_DEFAULT))
        show(c, id, builder(c, NEWS, title, text, action).setAutoCancel(true).build())
    }

    private fun builder(c: Context, channel: String, title: String, text: String, action: String) = Notification.Builder(c, channel)
        .setSmallIcon(R.drawable.ic_mic).setContentTitle(title).setContentText(text).setContentIntent(open(c, action)).setVisibility(Notification.VISIBILITY_PUBLIC)

    fun open(c: Context, action: String): PendingIntent =
        PendingIntent.getActivity(c, action.hashCode(), Intent(c, MainActivity::class.java).setAction(action), PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)

    fun show(c: Context, id: Int, n: Notification) = manager(c).notify(id, n)
    fun none(c: Context, id: Int) = manager(c).cancel(id)
}
