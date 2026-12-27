package com.talixio.talia

import com.sun.net.httpserver.HttpExchange
import com.sun.net.httpserver.HttpServer
import java.net.InetAddress
import java.net.InetSocketAddress
import java.net.URLDecoder
import java.security.MessageDigest
import java.security.SecureRandom
import java.util.Base64
import java.util.concurrent.Executors
import java.util.concurrent.atomic.AtomicBoolean

/**
 * « Connect this PC »: the assistant's page opens in the browser, and once the person has agreed there, brings a one-use code
 * back here (web/app/450-talia-page.js, taliaPcAsk). Reached from this PC only, for one answer, and only by who knows [state].
 */
class Connection(address: String, private val answer: String, private val got: (String) -> Unit) : AutoCloseable {
    private val state = Base64.getUrlEncoder().withoutPadding().encodeToString(ByteArray(32).also(SecureRandom()::nextBytes))
    private val server = HttpServer.create(InetSocketAddress(InetAddress.getByName("127.0.0.1"), 0), 0)
    val link = "$address/#talia/pc/${server.address.port}/$state"

    private val answered = AtomicBoolean()
    private val threads = Executors.newFixedThreadPool(THREADS) // a connection left half way does not hold the others

    init {
        server.executor = threads
        server.createContext("/") { x -> x.use(::reply) }
        server.start()
    }

    private fun reply(x: HttpExchange) {
        val given = (x.requestURI.rawQuery ?: "").split('&').map { it.split('=', limit = 2) }.filter { it.size == 2 }.associate { (k, v) -> k to URLDecoder.decode(v, Charsets.UTF_8) }
        val right = x.requestMethod == "GET" && x.requestURI.path == "/connect" && MessageDigest.isEqual(state.toByteArray(), (given["state"] ?: "").toByteArray())
        val code = given["code"] ?: ""
        if (!right || code.isEmpty() || !answered.compareAndSet(false, true)) { x.sendResponseHeaders(404, -1); return }
        val page = "<!doctype html><meta charset=\"utf-8\"><title>Talia</title><body style=\"font:18px system-ui;background:#0a0a0a;color:#fafafa;display:grid;place-items:center;min-height:90vh\"><p>$answer</p>".toByteArray()
        x.responseHeaders.apply { add("Content-Type", "text/html; charset=utf-8"); add("Cache-Control", "no-store"); add("Referrer-Policy", "no-referrer") }
        x.sendResponseHeaders(200, page.size.toLong())
        x.responseBody.write(page)
        x.responseBody.close()
        got(code)
    }

    private fun HttpExchange.use(work: (HttpExchange) -> Unit) = try { work(this) } finally { close() }

    /** Waits for nothing: an answer under way has been written. */
    override fun close() { server.stop(0); threads.shutdown() }

    private companion object { const val THREADS = 4 }
}
