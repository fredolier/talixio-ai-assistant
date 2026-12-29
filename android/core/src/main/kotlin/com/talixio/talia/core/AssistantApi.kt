package com.talixio.talia.core

import java.io.IOException
import java.io.OutputStream
import java.net.HttpURLConnection
import java.net.URL
import java.net.URLEncoder
import java.util.UUID
import org.json.JSONArray
import org.json.JSONException
import org.json.JSONObject

/** The assistant refused, in its own words ([message]); [signedOut]: this device is no longer connected to it. */
class Refused(val code: Int, message: String) : IOException(message) { val signedOut get() = code == HttpURLConnection.HTTP_UNAUTHORIZED }

/**
 * The assistant's web API, as this device uses it. Every call blocks: not on the main thread. The [cookie] is the
 * session the pairing gave; it goes to [address] only: no redirect is followed.
 */
class AssistantApi(val address: String, private val cookie: String, private val agent: String) {

    /** What this app needs to know of the server's Android build. */
    data class Offer(val available: Boolean, val version: String)
    /** [asked]: a « yes » said now would decide something. */
    data class Pending(val waits: Waits, val held: List<Held>, val asked: Boolean = true)

    // ---- a spoken turn ----

    /** The words of a recording; the assistant does not keep it. */
    fun hear(wav: ByteArray): String = words("api/talia/hear", "talia.wav", "audio/wav", wav)
    /** The words of what is still being said; null when the assistant only writes down what is over. */
    fun hearing(wav: ByteArray): String? = json(part("api/talia/hear?live=1", "talia.wav", "audio/wav", wav)).let { if (it.optBoolean("later")) null else it.optString("text").trim() }

    /** A file for the next message, kept in the library's inbox like one attached in the chat; its id. */
    fun upload(name: String, type: String, bytes: ByteArray): Int = json(part("api/files", name, type, bytes, UPLOAD_MS)).getJSONObject("file").getInt("id")

    private fun words(path: String, name: String, type: String, sound: ByteArray) = json(part(path, name, type, sound)).optString("text").trim()

    /** One file, as a form of the web sends it. The name and the type come from other apps: neither may end its line. */
    private fun part(path: String, name: String, type: String, bytes: ByteArray, wait: Int = WAIT_MS): HttpURLConnection {
        val mark = "talia-" + UUID.randomUUID()
        val head = "--$mark\r\nContent-Disposition: form-data; name=\"file\"; filename=\"${name.replace(UNSAFE, "_")}\"\r\nContent-Type: ${type.takeIf(MIME::matches) ?: "application/octet-stream"}\r\n\r\n".toByteArray()
        val tail = "\r\n--$mark--\r\n".toByteArray()
        return call(path, "multipart/form-data; boundary=$mark", wait, head.size + bytes.size + tail.size) { it.write(head); it.write(bytes); it.write(tail) }
    }

    /** One sentence said to the assistant; [onText] gets the answer as it is written. [meeting]: asked about the one being recorded.
     *  [locked]: said behind the lock screen, the assistant decides and changes nothing. [about]: the [Todo.key] of what is open on the screen.
     *  [onTaken]: the assistant has it. */
    fun chat(text: String, driving: Boolean, quick: Boolean, spoken: Boolean = true, meeting: String = "", locked: Boolean = false, about: String = "", files: List<Int> = emptyList(), onTaken: () -> Unit = {}, onText: (String) -> Unit): Reply {
        val body = JSONObject().put("text", text).put("voice", spoken).put("drive", driving).put("stream", true)
        if (quick) body.put("tier", "fast")
        if (meeting.isNotEmpty()) body.put("live", meeting)
        if (locked) body.put("locked", true)
        if (about.isNotEmpty()) body.put("about", about)
        if (files.isNotEmpty()) body.put("files", JSONArray(files))
        val http = post("api/chat", body, ANSWER_MS)
        onTaken()
        try {
            if ((http.contentType ?: "").startsWith("application/json")) return Reply.of(json(http))
            val events = EventStream(http.inputStream.bufferedReader())
            while (true) {
                val e = events.next() ?: throw IOException("The answer was cut")
                val d = JSONObject(e.data)
                when (e.name) {
                    "text" -> onText(d.optString("text"))
                    "tool" -> onText("\n\n")
                    "done" -> return Reply.of(d)
                    "fail" -> throw Refused(HttpURLConnection.HTTP_INTERNAL_ERROR, d.optString("error"))
                }
            }
        } catch (e: JSONException) { throw IOException(e) } finally { http.disconnect() }
    }

    /** What the assistant waits for now: a « yes » or « no » to what it has just read, or a « stop » to what is held. */
    fun pending(now: Long): Pending {
        val r = json(get("api/approvals"))
        val held = objects(r.optJSONArray("held")).map { Held(it.getInt("id"), it.optString("summary").lineSequence().first(), it.optLong("hold_until")) }.filter { it.until > now }
        val asked = objects(r.optJSONArray("approvals")).any { it.text("read_channel") == CHANNEL && it.optLong("read_at") > now - READ_WINDOW }
        return Pending(if (asked) Waits.ANSWER else if (held.isNotEmpty()) Waits.STOP else Waits.NOTHING, held, r.optBoolean("asked", true))
    }

    /** Cancels what was just approved aloud; what to tell the person, empty when there was nothing to cancel. */
    fun stop(): String {
        val r = json(post("api/talia/stop", JSONObject()))
        return if ((r.optJSONArray("stopped")?.length() ?: 0) + (r.optJSONArray("gone")?.length() ?: 0) > 0) r.optString("say") else ""
    }

    // ---- the cards ----

    fun decide(id: Int, yes: Boolean): String = json(post("api/approvals/$id/" + if (yes) "approve" else "reject", JSONObject())).optString("message").lineSequence().first()
    fun answer(session: String, option: String, seq: Int? = null) { json(post("api/agents/s/${encoded(session)}/reply", JSONObject().put("text", option).putOpt("seq", seq))) }
    /** A whole form, in the order of its questions: all go to the session in one message. */
    fun fill(q: Question, answers: List<Filled>) {
        val all = JSONArray(answers.map { a ->
            if (a.marks.isNotEmpty()) JSONObject().put("marks", JSONArray(a.marks.map { JSONObject().putOpt("ok", it.ok).put("text", if (it.ok == false) it.text.trim() else "") }))
            else JSONObject().put("keys", JSONArray(a.keys)).put("text", a.text.trim())
        })
        json(post("api/agents/s/${encoded(q.session)}/form", JSONObject().put("seq", q.seq).put("answers", all)))
    }
    /** What a session's question is about, read whole. */
    fun material(session: String): Material = material(json(get("api/agents/s/${encoded(session)}/material")))
    /** A file of the library, as it is. */
    fun file(id: Int): ByteArray = body(get("api/files/$id"))
    fun close(gesture: Int, done: Boolean) { json(post("api/gestures/$gesture/" + if (done) "done" else "drop", JSONObject())) }

    // ---- a meeting (Recordings on the server) ----

    /** The id of a new recording. */
    fun startRecording(name: String, type: String): String =
        json(post("api/recordings", JSONObject().put("name", name).put("mime", type).put("meeting", true))).getJSONObject("recording").getString("id")

    /** The recording's piece [n]; the number of the one the assistant wants next. */
    fun recorded(id: String, n: Int, sound: ByteArray): Int {
        val http = send("api/recordings/$id/chunk?seq=$n", "application/octet-stream", WAIT_MS) { it.write(sound) }
        // out of order: refused with the number it waits for
        if (http.responseCode == HttpURLConnection.HTTP_CONFLICT) return try { JSONObject(http.errorStream.use { String(it.readBytes()) }).getInt("next") } catch (e: JSONException) { throw IOException(e) } finally { http.disconnect() }
        checked(http)
        return json(http).optInt("next", n + 1)
    }
    /** Transcribes piece [n], a sound of its own; its words. */
    fun recordedWords(id: String, n: Int, sound: ByteArray): String = words("api/recordings/$id/live?seq=$n", "live-$n.${Sound.EXTENSION}", Sound.TYPE, sound)
    /** The recording becomes a file; its id. [heard]: how many pieces were transcribed, all of them, or 0. */
    fun finishRecording(id: String, name: String, heard: Int): Int =
        json(post("api/recordings/$id/finish", JSONObject().put("name", name).put("live", heard))).getJSONObject("file").getInt("id")
    fun discardRecording(id: String) { json(post("api/recordings/$id/discard", JSONObject())) }
    /** The summary is made in the background, and comes in the conversation too. */
    fun summarise(file: Int) { json(post("api/chat", JSONObject().put("text", "").put("files", JSONArray().put(file)).put("meeting", true))) }
    fun meeting(file: Int): Summary = Summary.of(json(get("api/talia/meeting/$file")))

    // ---- around ----

    fun todo(): List<Todo> = objects(json(get("api/talia/todo")).optJSONArray("items")).map(Todo::of)
    fun goals(): List<Goal> = objects(json(get("api/talia/goals")).optJSONArray("goals")).map(Goal::of)
    /** Stops an objective; what to say of it. */
    fun stopGoal(id: String): String = json(post("api/talia/goals/$id/stop", JSONObject())).optString("say")
    /** What the assistant has to download: [APP] or [PC]. */
    fun offer(what: String = APP): Offer = json(get(what)).let { Offer(it.optBoolean("available"), it.text("version")) }
    fun wakeModels(): JSONObject = json(get("api/talia/wake"))
    fun wakeModel(name: String): ByteArray = body(get("api/talia/wake/$name"))
    /** Talia for Windows says what became of the orders she took, and takes the new ones; [takes] is false when she takes none any more. */
    fun orders(results: JSONArray, takes: Boolean): List<JSONObject> = objects(json(post("api/talia/pc/orders", JSONObject().put("results", results).put("takes", takes))).optJSONArray("orders"))
    /** This device leaves the assistant's list. */
    fun signOut() { json(post("api/logout", JSONObject())) }

    // ---- the calls ----

    private fun get(path: String) = open(path, WAIT_MS).also(::checked)

    private fun post(path: String, body: JSONObject, wait: Int = WAIT_MS): HttpURLConnection {
        val b = body.toString().toByteArray()
        return call(path, "application/json", wait) { it.write(b) }
    }

    private fun call(path: String, type: String, wait: Int = WAIT_MS, size: Int = 0, write: (OutputStream) -> Unit) = send(path, type, wait, size, write).also(::checked)

    /** [size]: known, the body leaves as it is written instead of being copied in memory first. */
    private fun send(path: String, type: String, wait: Int, size: Int = 0, write: (OutputStream) -> Unit): HttpURLConnection {
        val http = open(path, wait)
        http.requestMethod = "POST"
        http.setRequestProperty("Content-Type", type)
        http.doOutput = true
        if (size > 0) http.setFixedLengthStreamingMode(size)
        http.outputStream.use(write)
        return http
    }

    private fun open(path: String, wait: Int) = (URL("$address/$path").openConnection() as HttpURLConnection).apply {
        connectTimeout = CONNECT_MS
        readTimeout = wait
        instanceFollowRedirects = false
        setRequestProperty(OWN_HEADER, "1")
        setRequestProperty("User-Agent", agent)
        if (cookie.isNotEmpty()) setRequestProperty("Cookie", cookie)
    }

    companion object {
        const val APP = "api/talia/app"
        const val PC = "api/talia/pc"
        const val CHANNEL = "web"          // the device is one of the web's: the « yes » is given where the request was read
        const val READ_WINDOW = 30L        // Approvals::SPOKEN_WINDOW
        private const val OWN_HEADER = "X-Talixio"
        private const val CONNECT_MS = 15_000
        private const val WAIT_MS = 60_000
        private const val UPLOAD_MS = 180_000 // the assistant reads the file before it answers
        private const val ANSWER_MS = 300_000 // a long piece of work says nothing for a while

        private val UNSAFE = Regex("[\\p{Cntrl}\"\\\\]")
        private val MIME = Regex("[\\w.+-]+/[\\w.+-]+")

        /** Gives the one-use code to the assistant; the session's cookie. */
        fun pair(address: String, code: String, agent: String): String {
            val http = AssistantApi(address, "", agent).post("api/pair", JSONObject().put("token", code))
            json(http)
            // by position: headerFields gives a repeated header's values in another order on some Java versions
            val cookies = generateSequence(0) { it + 1 }.takeWhile { http.getHeaderField(it) != null }
                .filter { http.getHeaderFieldKey(it).equals("Set-Cookie", true) }.map { http.getHeaderField(it) }
                .map { it.substringBefore(';').trim() }.filter { it.contains('=') }.toList()
            // the last one of a name is the one that counts (the session's id changes when it signs in)
            val jar = LinkedHashMap<String, String>()
            for (c in cookies) jar[c.substringBefore('=')] = c.substringAfter('=')
            if (jar.isEmpty()) throw IOException("No session came with the answer")
            return jar.entries.joinToString("; ") { "${it.key}=${it.value}" }
        }

        private fun encoded(s: String) = URLEncoder.encode(s, "UTF-8").replace("+", "%20")
        private fun body(http: HttpURLConnection): ByteArray = try { http.inputStream.use { it.readBytes() } } finally { http.disconnect() }
        private fun json(http: HttpURLConnection): JSONObject = try { JSONObject(String(body(http))) } catch (e: JSONException) { throw IOException(e) }

        private fun checked(http: HttpURLConnection) {
            val code = http.responseCode
            if (code == HttpURLConnection.HTTP_OK) return
            val said = try { JSONObject(http.errorStream?.use { String(it.readBytes()) } ?: "").optString("error") } catch (e: JSONException) { "" }
            http.disconnect()
            throw Refused(code, said.ifEmpty { "HTTP $code" })
        }
    }
}
