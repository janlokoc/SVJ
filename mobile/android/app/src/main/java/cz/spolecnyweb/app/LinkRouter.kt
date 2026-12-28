package cz.spolecnyweb.app

import java.net.URI

/** Kam s adresou, se kterou se aplikace spustila. */
sealed interface Route {
    /** Dům ještě není vybraný. */
    data object Pick : Route

    /** Otevřít web na celou obrazovku; [remember] = nový dům, který stojí za to si zapamatovat, [select] = uložený dům, na který se přepíná. */
    data class Open(val url: String, val remember: Boolean = false, val select: House? = null) : Route

    /** Adresa pro prohlížeč, ne pro aplikaci (návrat z přihlášení Googlem, soubory vzhledu). */
    data class Browser(val url: String) : Route
}

/**
 * Rozhodnutí o příchozím odkazu. Odkaz může poslat kterákoli aplikace v telefonu, proto se otevřou jen adresy služby
 * a uložených domů; na cokoli jiného se nedívá a otevře se vybraný dům.
 */
class LinkRouter(serviceUrl: String) {
    private val serviceHost: String = URI(serviceUrl).host

    fun route(link: String?, house: House?, houses: List<House> = listOfNotNull(house)): Route {
        val uri = Address.safe(link)
        val owner = uri?.let { u -> house?.takeIf { it.contains(u) } ?: houses.firstOrNull { it.contains(u) } }
        if (uri != null && (isService(uri) || owner != null)) {
            val url = uri.toString()
            return if (forBrowser(uri)) Route.Browser(url)
            else Route.Open(url, remember = house == null && owner == null, select = owner?.takeIf { it.url != house?.url })
        }
        return if (house != null) Route.Open(house.url) else Route.Pick
    }

    private fun isService(uri: URI): Boolean {
        val host = uri.host.lowercase()
        return host == serviceHost || host.endsWith(".$serviceHost")
    }

    private fun forBrowser(uri: URI): Boolean {
        val path = Address.path(uri)
        // Na stagingu je před cestou ještě zkratka domu: /{zkratka}/prihlaseni/sso/…
        val inside = if (uri.host.equals(serviceHost, ignoreCase = true)) "/" + path.drop(1).substringAfter('/', "") else path
        return listOf(path, inside).any { p -> p.endsWith(".ics") || BROWSER_PATHS.any { p.startsWith(it) } }
    }

    companion object {
        /**
         * Adresa, kterou otevírá aplikace, s označením ?aplikace=android: web v ní pak nenabízí předplatné, kredit ani ceník
         * (pravidla Google Play o platbách; app_android_note() na webu). Prohlížeč jinak aplikaci od běžného Chromu nerozezná.
         */
        fun inApp(url: String): String {
            val page = url.substringBefore('#')
            if (Regex("[?&]aplikace=").containsMatchIn(page)) return url
            return page + (if ('?' in page) "&" else "?") + "aplikace=android" + url.removePrefix(page)
        }

        /**
         * Co se dokončuje v prohlížeči, kde to začalo (přihlášení, Bank iD, banka), a co není web domu. Stejné cesty vynechává
         * AndroidManifest.xml (Android 15 a novější; shodu hlídá LinkRouterTest) a web pro iPhone (AASA_EXCLUDE v app/ext/pricing_lib.php).
         */
        val BROWSER_PATHS = listOf(
            "/sso/", "/prihlaseni/sso/", "/prihlaseni/predani/", "/podpora-vstup/", "/priprava-vstup/", "/spravce-vstup/", "/bankid/",
            "/admin/banka/api-navrat", "/oauth/", "/api", "/mcp", "/assets/", "/.well-known/", "/sprava", "/partner", "/kompas", "/registrace",
        )
    }
}
