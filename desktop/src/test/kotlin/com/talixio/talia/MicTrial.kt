package com.talixio.talia
import java.io.File
import javax.sound.sampled.*
import kotlin.test.Test
class MicTrial {
    private val out = File("build/mic.txt")
    private fun say(s: String) = out.appendText(s + "\n")
    private fun java() = try { val f = AudioFormat(16000f, 16, 1, true, false); AudioSystem.getTargetDataLine(f).use { it.open(f, 51200); it.start(); val b = ByteArray(2560); "opened, read ${it.read(b, 0, b.size)}" } } catch (e: Exception) { "$e" }
    private fun mine(tone: Boolean) = try { Microphone(1280).use { m -> if (tone) Sounds.play(Tone.LISTENING); var most = 0; var n = 0; repeat(25) { if (m.read()) { n++; most = maxOf(most, m.piece.maxOf { v -> kotlin.math.abs(v.toInt()) }) } }; "opened, $n pieces, loudest $most" } } catch (e: Microphone.Missing) { "missing ${e.why} ${e.message}" }
    private fun both(at: String) { say("$at: java ${java()}"); say("$at: winmm ${mine(true)}"); say("$at: refused=${Consent.refused()} locked=${Lock.on()}") }
    private fun reg(key: String, v: String) = ProcessBuilder("reg", "add", key, "/v", "Value", "/t", "REG_SZ", "/d", v, "/f").start().waitFor()
    @Test fun trial() {
        if (System.getenv("MIC_TRIAL") == null) return
        out.parentFile.mkdirs()
        both("start")
        // two at once, as the wake word and a sentence
        val f = AudioFormat(16000f, 16, 1, true, false)
        try { AudioSystem.getTargetDataLine(f).use { it.open(f, 51200); it.start(); it.read(ByteArray(2560), 0, 2560); say("java two at once: " + java()); say("winmm beside java: " + mine(false)) } } catch (e: Exception) { say("java first: $e") }
        try { WaveIn(2560).use { a -> a.read(ByteArray(2560)); say("winmm two at once: " + try { WaveIn(2560).use { "opened ${it.read(ByteArray(2560))}" } } catch (e: Exception) { "$e" }); say("java beside winmm: " + java()) } } catch (e: Exception) { say("winmm first: $e") }
        val k = "HKCU\\Software\\Microsoft\\Windows\\CurrentVersion\\CapabilityAccessManager\\ConsentStore\\microphone"
        for (key in listOf("$k\\NonPackaged", k)) { reg(key, "Deny"); Thread.sleep(3000); both("refused $key"); reg(key, "Allow"); Thread.sleep(3000) }
        both("allowed again")
        com.sun.jna.Function.getFunction("ole32", "CoInitializeEx").invokeInt(arrayOf(com.sun.jna.Pointer.NULL, 2))
        both("with COM")
        ProcessBuilder("rundll32", "user32.dll,LockWorkStation").start().waitFor(); Thread.sleep(6000)
        both("locked")
    }
}
