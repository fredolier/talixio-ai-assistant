package com.talixio.talia

import java.io.File
import java.io.RandomAccessFile
import java.nio.channels.FileLock
import java.nio.file.StandardWatchEventKinds.ENTRY_CREATE
import java.nio.file.StandardWatchEventKinds.ENTRY_MODIFY

/** One Talia at a time. A second start asks the first, by a file in Talia's own folder, to show itself or to quit. */
class Single(private val folder: File) {
    private val door = RandomAccessFile(File(folder, "talia.lock"), "rw").channel
    private var lock: FileLock? = null
    private val ask = File(folder, "talia.ask")

    /** True when no other Talia runs. */
    fun first(): Boolean { if (lock == null) lock = door.tryLock(); return lock != null }

    fun ask(what: String) = Folder.write(ask, what)

    /** The other one is asked to quit; true once it has. */
    fun end(): Boolean {
        if (first()) return true
        ask(QUIT)
        repeat(QUIT_LOOKS) { Thread.sleep(LOOK_MS); if (first()) return true }
        return false
    }

    /** [asked] is told what a later start asks for. */
    fun watch(asked: (String) -> Unit) {
        ask.delete()
        val watch = folder.toPath().fileSystem.newWatchService()
        folder.toPath().register(watch, ENTRY_CREATE, ENTRY_MODIFY)
        Thread({
            while (true) {
                val key = watch.take()
                key.pollEvents()
                Thread.sleep(LOOK_MS / 2) // written, then renamed: whole
                if (ask.isFile) { val what = ask.readText(); ask.delete(); asked(what) }
                if (!key.reset()) return@Thread
            }
        }, "single").apply { isDaemon = true }.start()
    }

    companion object {
        const val SHOW = "show"
        const val QUIT = "quit"
        private const val LOOK_MS = 100L
        private const val QUIT_LOOKS = 100
    }
}
