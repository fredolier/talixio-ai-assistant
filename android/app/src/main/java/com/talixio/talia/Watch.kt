package com.talixio.talia

import android.app.job.JobInfo
import android.app.job.JobParameters
import android.app.job.JobScheduler
import android.app.job.JobService
import android.content.ComponentName
import android.content.Context
import com.talixio.talia.core.Refused
import com.talixio.talia.core.Summary
import com.talixio.talia.core.Todo
import java.io.IOException
import java.util.concurrent.TimeUnit

/**
 * Every quarter of an hour, when Android lets it (it waits longer while the phone sleeps): does something new wait for the
 * person? The phone asks its own assistant, no one else is told. The notification says only that something waits:
 * it can be read on a locked phone.
 */
class Watch : JobService() {
    override fun onStartJob(job: JobParameters): Boolean {
        Thread({ jobFinished(job, !look(this)) }, "talia-watch").start()
        return true
    }
    override fun onStopJob(job: JobParameters) = true

    companion object {
        private const val JOB = 1
        private val EVERY = TimeUnit.MINUTES.toMillis(15) // Android's own least

        fun start(c: Context) {
            val jobs = c.getSystemService(JobScheduler::class.java)
            if (jobs.getPendingJob(JOB) == null) jobs.schedule(JobInfo.Builder(JOB, ComponentName(c, Watch::class.java))
                .setPeriodic(EVERY).setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY).setPersisted(true).build())
        }
        fun stop(c: Context) = c.getSystemService(JobScheduler::class.java).cancel(JOB)

        /** One look; false when the assistant could not be reached. */
        fun look(c: Context): Boolean {
            val s = Session(c)
            if (!s.paired) { stop(c); return true }
            return try {
                seen(c, s.api.todo(), here = false)
                if (s.summary > 0) summary(c, s.api.meeting(s.summary).state)
                true
            } catch (e: Refused) {
                if (e.signedOut) stop(c) // the app says it, the next time it is opened
                true
            } catch (e: IOException) { false }
        }

        /** What waits now. [here]: the person has the app in front of them, and is told nothing they can see. */
        fun seen(c: Context, waits: List<Todo>, here: Boolean) {
            val s = Session(c)
            val keys = waits.map { it.key }.toSet()
            val new = keys - s.told
            s.told = keys
            s.waiting = waits.size
            Widget.draw(c)
            if (waits.isEmpty() || here) Notices.none(c, Notices.WAITS)
            else if (new.isNotEmpty() && s.tell) Notices.waits(c, waits.size)
        }

        fun summary(c: Context, state: Summary.State) {
            val s = Session(c)
            if (state == Summary.State.WORKING || s.summaryTold) return
            s.summaryTold = true
            if (!MainActivity.visible) Notices.summary(c, state == Summary.State.DONE)
        }
    }
}
