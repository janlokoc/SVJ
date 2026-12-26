package cz.spolecnyweb.app

import com.sun.net.httpserver.HttpServer
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import java.net.InetAddress
import java.net.InetSocketAddress

/** Rozhraní POST {služba}/aplikace/najit proti místní náhradě; nic nevolá síť. */
class HouseFinderTest {
    private lateinit var server: HttpServer
    private lateinit var finder: HouseFinder
    private var status = 200
    private var answer = """{"name":"Ukázkový dům","url":"https://demo.spolecnyweb.cz"}"""
    private val seen = mutableListOf<String>()

    @Before
    fun start() {
        server = HttpServer.create(InetSocketAddress(InetAddress.getByName("127.0.0.1"), 0), 0)
        server.createContext("/") { x ->
            seen += "${x.requestMethod} ${x.requestURI} ${x.requestHeaders.getFirst("User-Agent")} ${x.requestBody.readBytes().decodeToString()}"
            val body = answer.toByteArray()
            x.sendResponseHeaders(status, body.size.toLong())
            x.responseBody.use { it.write(body) }
        }
        server.start()
        finder = HouseFinder("http://127.0.0.1:${server.address.port}", "SpolecnyWebApp/1.0 (android)")
    }

    @After
    fun stop() = server.stop(0)

    @Test
    fun `najde dum a posle jen to, co je potreba`() {
        assertEquals(Found.Ok(House("Ukázkový dům", "https://demo.spolecnyweb.cz/")), finder.find("https://demo.spolecnyweb.cz/prihlaseni/predani/tajne"))
        assertEquals(listOf("POST /aplikace/najit SpolecnyWebApp/1.0 (android) q=https%3A%2F%2Fdemo.spolecnyweb.cz%2F"), seen)
    }

    @Test
    fun `odpovedi sluzby`() {
        mapOf(404 to Found.NotFound, 400 to Found.Unavailable, 503 to Found.Unavailable, 302 to Found.Unavailable).forEach { (code, want) ->
            status = code
            assertEquals("$code", want, finder.find("demo"))
        }
    }

    @Test
    fun `u moc pokusu se ukaze text ze sluzby`() {
        status = 429
        answer = """{"error":"Zkuste to za 10 minut."}"""
        assertEquals(Found.TooMany("Zkuste to za 10 minut."), finder.find("demo"))
        answer = "<html></html>"
        assertEquals(Found.TooMany(""), finder.find("demo"))
    }

    @Test
    fun `nebezpecna nebo rozbita odpoved se neprijme`() {
        answer = """{"name":"X","url":"http://demo.spolecnyweb.cz"}"""
        assertEquals(Found.NotFound, finder.find("demo"))
        answer = "<html>údržba</html>"
        assertEquals(Found.Unavailable, finder.find("demo"))
    }

    @Test
    fun `prazdny vstup a nedostupna sluzba`() {
        assertEquals(Found.NotFound, finder.find("  "))
        assertTrue(seen.isEmpty())
        server.stop(0)
        assertEquals(Found.Unavailable, finder.find("demo"))
    }
}
