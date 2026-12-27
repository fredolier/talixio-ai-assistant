package com.talixio.talia.core

import com.sun.net.httpserver.HttpExchange
import com.sun.net.httpserver.HttpServer
import java.net.InetSocketAddress

/** An assistant that answers what the test says, and keeps what it was asked. */
class FakeAssistant : AutoCloseable {
    class Asked(val method: String, val path: String, val query: String, val headers: Map<String, String>, val body: ByteArray) { val text get() = String(body) }

    val asked = mutableListOf<Asked>()
    private val answers = HashMap<String, (HttpExchange) -> Unit>()
    private val server = HttpServer.create(InetSocketAddress("127.0.0.1", 0), 0)
    val address = "http://127.0.0.1:${server.address.port}"

    init {
        server.createContext("/") { x ->
            val q = Asked(x.requestMethod, x.requestURI.path, x.requestURI.query ?: "", x.requestHeaders.entries.associate { it.key.lowercase() to it.value.first() }, x.requestBody.readBytes())
            synchronized(asked) { asked += q }
            answers[x.requestURI.path]?.invoke(x) ?: x.sendResponseHeaders(404, -1)
            x.close()
        }
        server.start()
    }

    fun on(path: String, body: String, code: Int = 200, type: String = "application/json", headers: List<Pair<String, String>> = emptyList()) {
        answers[path] = { x ->
            x.responseHeaders.add("Content-Type", type)
            headers.forEach { (k, v) -> x.responseHeaders.add(k, v) }
            val b = body.toByteArray()
            x.sendResponseHeaders(code, b.size.toLong())
            x.responseBody.write(b)
        }
    }

    fun onFile(path: String, type: String, bytes: ByteArray) {
        answers[path] = { x -> x.responseHeaders.add("Content-Type", type); x.sendResponseHeaders(200, bytes.size.toLong()); x.responseBody.write(bytes) }
    }

    /** Answers with what [reply] makes of the request: a status and a body. */
    fun on(path: String, reply: (Asked) -> Pair<Int, String>) {
        answers[path] = { x ->
            val (code, body) = reply(synchronized(asked) { asked.last { it.path == path } })
            val b = body.toByteArray()
            x.responseHeaders.add("Content-Type", "application/json")
            x.sendResponseHeaders(code, b.size.toLong())
            x.responseBody.write(b)
        }
    }

    override fun close() = server.stop(0)
}
