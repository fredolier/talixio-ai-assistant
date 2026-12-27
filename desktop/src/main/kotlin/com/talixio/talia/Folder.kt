package com.talixio.talia

import java.io.File
import java.nio.file.Files
import java.nio.file.StandardCopyOption
import java.nio.file.attribute.PosixFilePermissions

/** Talia's own folder in the person's profile: %APPDATA%\Talia, which other accounts of the PC cannot read. */
object Folder {
    val home: File by lazy {
        val roaming = System.getenv("APPDATA")
        (if (roaming.isNullOrEmpty()) File(System.getProperty("user.home"), ".config/talia") else File(roaming, "Talia")).also { it.mkdirs() }
    }

    /** Whole or not at all: a PC switched off in the middle leaves the file as it was. */
    fun write(f: File, text: String) {
        val new = File(f.parentFile, f.name + ".new")
        new.writeText(text)
        if (!onWindows) Files.setPosixFilePermissions(new.toPath(), PosixFilePermissions.fromString("rw-------"))
        Files.move(new.toPath(), f.toPath(), StandardCopyOption.REPLACE_EXISTING, StandardCopyOption.ATOMIC_MOVE)
    }
}

val onWindows = System.getProperty("os.name").startsWith("Windows")

/** One of Windows' own programs, by its full path: beside Talia, in a downloads folder, a site could have dropped another. */
fun system32(program: String): String = File(System.getenv("SystemRoot") ?: "C:\\Windows", "System32\\$program").path
