package cz.spolecnyweb.app

import java.net.InetAddress
import java.net.ServerSocket
import java.net.Socket
import java.net.URLDecoder
import kotlin.concurrent.thread

/** Místní náhrada webu služby: /aplikace/najit zná jen ukázkový dům, ostatní adresy vrátí zkušební stránku. */
class FakeService : AutoCloseable {
    private val socket = ServerSocket(0, 20, InetAddress.getByName("localhost"))
    val url = "http://localhost:${socket.localPort}"

    /** Hodnoty pole `q`, které aplikace poslala. */
    val queries = java.util.concurrent.CopyOnWriteArrayList<String>()

    /** Stránky, které si prohlížeč vyžádal. */
    val pages = java.util.concurrent.CopyOnWriteArrayList<String>()

    init {
        thread(isDaemon = true) {
            while (!socket.isClosed) runCatching { socket.accept() }.onSuccess { thread(isDaemon = true) { runCatching { serve(it) } } }
        }
    }

    private fun serve(client: Socket) = client.use {
        val input = it.getInputStream().bufferedReader()
        val request = input.readLine() ?: return@use
        var length = 0
        while (true) {
            val header = input.readLine()
            if (header.isNullOrEmpty()) break
            if (header.startsWith("content-length:", ignoreCase = true)) length = header.substringAfter(':').trim().toInt()
        }
        val body = CharArray(length).also { buffer -> var n = 0; while (n < length) n += input.read(buffer, n, length - n) }.concatToString()
        val (status, type, answer) = if (request.startsWith("POST /aplikace/najit ")) {
            val q = URLDecoder.decode(body.removePrefix("q="), "UTF-8").also(queries::add)
            if (q == "$url/demo" || q == "demo") Triple("200 OK", "application/json", """{"name":"Ukázkový dům","url":"https://demo.spolecnyweb.cz/"}""")
            else Triple("404 Not Found", "application/json", "{}")
        } else {
            pages.add(request.split(' ').getOrElse(1) { "" })
            Triple("200 OK", "text/html; charset=utf-8", "<!doctype html><html lang=\"cs\"><meta name=\"viewport\" content=\"width=device-width\"><title>Zkušební služba</title><h1>Zkušební přihlášení</h1><p><a href=\"/demo/prihlaseni/predani/tajne\">Přihlásit do ukázky</a></p></html>")
        }
        val bytes = answer.toByteArray()
        it.getOutputStream().apply {
            write("HTTP/1.1 $status\r\nContent-Type: $type\r\nContent-Length: ${bytes.size}\r\nConnection: close\r\n\r\n".toByteArray())
            write(bytes)
            flush()
        }
    }

    override fun close() = socket.close()
}
