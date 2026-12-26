package cz.spolecnyweb.app

import org.json.JSONObject
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URL
import java.net.URLEncoder

sealed interface Found {
    data class Ok(val house: House) : Found
    data object NotFound : Found
    /** Moc pokusů; [message] = vysvětlení od služby, může být prázdné. */
    data class TooMany(val message: String) : Found
    data object Unavailable : Found
}

/** Ověření domu u služby: `POST {služba}/aplikace/najit`, pole `q`, odpověď `{"name","url"}` nebo 404. Volat mimo hlavní vlákno. */
class HouseFinder(private val serviceUrl: String, private val userAgent: String) {

    fun find(input: String): Found {
        val q = Address.query(input, serviceUrl) ?: return Found.NotFound
        return try {
            val c = URL("$serviceUrl/aplikace/najit").openConnection() as HttpURLConnection
            try {
                c.requestMethod = "POST"
                c.connectTimeout = TIMEOUT
                c.readTimeout = TIMEOUT
                c.instanceFollowRedirects = false
                c.doOutput = true
                c.setRequestProperty("Accept", "application/json")
                c.setRequestProperty("Content-Type", "application/x-www-form-urlencoded")
                c.setRequestProperty("User-Agent", userAgent)
                c.outputStream.use { it.write("q=${URLEncoder.encode(q, "UTF-8")}".toByteArray()) }
                when (c.responseCode) {
                    200 -> parse(c.inputStream.bufferedReader().use { it.readText() })
                    404 -> Found.NotFound
                    429 -> Found.TooMany(error(c))
                    else -> Found.Unavailable
                }
            } finally {
                c.disconnect()
            }
        } catch (_: IOException) {
            Found.Unavailable
        }
    }

    /** Text z odpovědi {"error": "…"}. */
    private fun error(c: HttpURLConnection): String = runCatching {
        JSONObject(c.errorStream.bufferedReader().use { it.readText() }).optString("error").trim().take(300)
    }.getOrDefault("")

    private fun parse(body: String): Found {
        val json = runCatching { JSONObject(body) }.getOrNull() ?: return Found.Unavailable
        val house = House.of(json.optString("name"), json.optString("url")) ?: return Found.NotFound
        return Found.Ok(house)
    }

    private companion object {
        const val TIMEOUT = 15_000
    }
}
