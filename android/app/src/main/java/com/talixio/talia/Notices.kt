package com.talixio.talia

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent

/**
 * The permanent notification (J6-2, 1.124.0): « Talia · Touch to speak », in the shade and on the lock screen; a touch opens
 * Talia listening. It is posted by the app: nothing runs in the background.
 */
object Notices {
    private const val CHANNEL = "talia"
    private const val ALWAYS = 1

    fun allowed(c: Context) = c.getSystemService(NotificationManager::class.java).areNotificationsEnabled()

    /** Making the channel is also what has Android ask for the permission, for an app of this target. */
    fun always(c: Context) {
        val nm = c.getSystemService(NotificationManager::class.java)
        nm.createNotificationChannel(NotificationChannel(CHANNEL, c.getString(R.string.channel), NotificationManager.IMPORTANCE_LOW))
        val open = PendingIntent.getActivity(c, 0, Intent(c, MainActivity::class.java).setAction(MainActivity.SPEAK),
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
        nm.notify(ALWAYS, Notification.Builder(c, CHANNEL)
            .setSmallIcon(R.drawable.ic_mic).setContentTitle(c.getString(R.string.app_name)).setContentText(c.getString(R.string.touch_to_speak))
            .setContentIntent(open).setOngoing(true).setShowWhen(false).setVisibility(Notification.VISIBILITY_PUBLIC)
            .addAction(Notification.Action.Builder(null, c.getString(R.string.speak), open).build())
            .build())
    }

    fun none(c: Context) = c.getSystemService(NotificationManager::class.java).cancel(ALWAYS)
}
