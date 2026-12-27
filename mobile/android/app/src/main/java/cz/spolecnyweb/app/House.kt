package cz.spolecnyweb.app

import java.net.IDN
import java.net.URI
import java.util.Locale

/** Vybraný dům: název a adresa jeho webu (vždy https a s lomítkem na konci). */
data class House(val name: String, val url: String) {

    /** Patří adresa k webu tohoto domu? (Na stagingu jsou domy v cestě, proto se porovnává i začátek cesty.) */
    fun contains(uri: URI): Boolean {
        val own = URI(url)
        return uri.host.equals(own.host, ignoreCase = true) && (Address.path(uri) + "/").startsWith(own.path)
    }

    /**
     * Zadaný odkaz převedený na adresu tohoto domu: QR pro přiřazení k jednotce (/pripojit/…) může mít ještě adresu
     * {zkratka}.spolecnyweb.cz, i když dům mezitím přešel na vlastní doménu. Volat až po potvrzení domu službou.
     */
    fun inside(input: String, serviceUrl: String): String {
        val uri = Address.safe(input.trim().replaceFirst(Regex("^http://", RegexOption.IGNORE_CASE), "https://")) ?: return url
        if (contains(uri)) return uri.toString()
        var path = uri.rawPath.orEmpty().trimStart('/')
        if (uri.host.equals(URI(serviceUrl).host, ignoreCase = true)) path = path.substringAfter('/', "")   // dům v cestě /{zkratka}/…
        return url + path + (uri.rawQuery?.let { "?$it" } ?: "")
    }

    /** Adresa bez https:// a lomítka na konci, jak ji čte člověk. */
    val address: String get() = url.removePrefix("https://").trimEnd('/')

    companion object {
        /** Dům z odpovědi služby; null, když adresa není bezpečná (cizí schéma, přihlašovací údaje v adrese…). */
        fun of(name: String, url: String): House? {
            val uri = Address.safe(url) ?: return null
            val path = Address.path(uri).trimEnd('/') + "/"
            val title = name.trim().ifEmpty { uri.host }.take(120)
            return House(title, "https://${uri.host.lowercase(Locale.ROOT)}$path")
        }
    }
}

/** Práce s adresami bez Androidu, aby šla celá pokrýt unit testy. */
object Address {
    private val HOST = Regex("^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$")

    /** Adresa, kterou aplikace smí otevřít: jen https, skutečná doména, bez jména a hesla a bez cizího portu. */
    fun safe(raw: String?): URI? {
        if (raw == null || raw.length > 2000) return null
        val uri = runCatching { URI(raw.trim()) }.getOrNull() ?: return null
        val ok = uri.scheme.equals("https", ignoreCase = true) &&
            uri.rawUserInfo == null &&
            (uri.port == -1 || uri.port == 443) &&
            uri.host != null && HOST.matches(uri.host.lowercase(Locale.ROOT)) &&
            !Regex("(^|/)\\.\\.?(/|$)").containsMatchIn(uri.path.orEmpty())
        return if (ok) uri else null
    }

    fun path(uri: URI): String = uri.path.orEmpty().ifEmpty { "/" }

    /**
     * Co poslat službě k ověření (`q`): zkratka domu, nebo jen úvodní adresa webu. Z naskenovaného nebo otevřeného odkazu
     * se zahodí cesta i parametry – mohou v nich být jednorázové přihlašovací kódy.
     */
    fun query(raw: String?, serviceUrl: String): String? {
        val text = raw?.trim().orEmpty()
        if (text.isEmpty() || text.length > 2000) return null
        val service = URI(serviceUrl)
        if (text.none { it in ".:/" }) return text.take(100)   // jen zkratka

        val scheme = text.substringBefore("://", "https").lowercase(Locale.ROOT)
        if (scheme != "https" && scheme != "http") return null
        val rest = text.substringAfter("://")
        val authority = rest.takeWhile { it !in "/?#" }.lowercase(Locale.ROOT)
        if (authority.isEmpty() || authority.any { it == '@' || it == '\\' || it.isWhitespace() }) return null
        if (authority == service.rawAuthority) {
            // Web služby: domem je jen první část cesty (staging má domy na /{zkratka}).
            val first = rest.drop(authority.length).takeWhile { it !in "?#" }.trim('/').substringBefore('/')
            return if (first.isEmpty()) null else "$serviceUrl/$first"
        }
        val host = runCatching { IDN.toASCII(authority) }.getOrNull() ?: return null
        return if (HOST.matches(host)) "https://$host/" else null
    }
}
