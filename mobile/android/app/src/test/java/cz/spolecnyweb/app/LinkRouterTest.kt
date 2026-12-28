package cz.spolecnyweb.app

import org.junit.Assert.assertEquals
import org.junit.Test

class LinkRouterTest {
    private val router = LinkRouter("https://spolecnyweb.cz")
    private val demo = House("Ukázka", "https://demo.spolecnyweb.cz/")
    private val vlastni = House("Vlastní doména", "https://www.nasdum.cz/")

    @Test
    fun `bez domu se ukaze vyber, s domem jeho web`() {
        assertEquals(Route.Pick, router.route(null, null))
        assertEquals(Route.Open(demo.url), router.route(null, demo))
    }

    @Test
    fun `web pozna ze ho otevrela aplikace`() {
        mapOf(
            "https://demo.spolecnyweb.cz/" to "https://demo.spolecnyweb.cz/?aplikace=android",
            "https://demo.spolecnyweb.cz/hlasovani/5?x=%20a#b?c" to "https://demo.spolecnyweb.cz/hlasovani/5?x=%20a&aplikace=android#b?c",
            "https://demo.spolecnyweb.cz/a#aplikace=1" to "https://demo.spolecnyweb.cz/a?aplikace=android#aplikace=1",
            "https://spolecnyweb.cz/registrace?aplikace=1" to "https://spolecnyweb.cz/registrace?aplikace=1",
        ).forEach { (url, want) -> assertEquals(want, LinkRouter.inApp(url)) }
    }

    @Test
    fun `odkaz z e-mailu se otevre a prvni dum se zapamatuje`() {
        val link = "https://demo.spolecnyweb.cz/hlasovani/5?x=1"
        assertEquals(Route.Open(link, remember = true), router.route(link, null))
        assertEquals(Route.Open(link), router.route(link, demo))
        assertEquals("jiný dům služby se otevře, ale vybraný nezmění", Route.Open(link), router.route(link, vlastni))
    }

    @Test
    fun `vlastni domena jen kdyz je to vybrany dum`() {
        val link = "https://www.nasdum.cz/dokumenty"
        assertEquals(Route.Open(link), router.route(link, vlastni))
        assertEquals(Route.Open(demo.url), router.route(link, demo))
        assertEquals(Route.Pick, router.route(link, null))
    }

    @Test
    fun `odkaz na jiny ulozeny dum na nej prepne`() {
        val domy = listOf(demo, vlastni)
        val link = "https://www.nasdum.cz/dokumenty"
        assertEquals(Route.Open(link, select = vlastni), router.route(link, demo, domy))
        assertEquals("vybraný dům zůstává", Route.Open(link), router.route(link, vlastni, domy))
        assertEquals(Route.Open(demo.url), router.route("https://cizi.example/", demo, domy))
    }

    @Test
    fun `cizi adresa se nikdy neotevre`() {
        listOf(
            "https://cizi.example/", "https://spolecnyweb.cz.cizi.example/", "https://xspolecnyweb.cz/", "https://demo.spolecnyweb.cz@cizi.example/",
            "http://demo.spolecnyweb.cz/", "javascript:alert(1)", "content://cz.spolecnyweb.app/x", "https://cizi.example/?u=https://demo.spolecnyweb.cz/",
        ).forEach {
            assertEquals(it, Route.Open(demo.url), router.route(it, demo))
            assertEquals(it, Route.Pick, router.route(it, null))
        }
    }

    @Test
    fun `navrat z prihlaseni a soubory vzhledu patri prohlizeci`() {
        listOf(
            "https://spolecnyweb.cz/sso/callback/google?code=1", "https://demo.spolecnyweb.cz/assets/help/x.jpg", "https://demo.spolecnyweb.cz/prihlaseni/sso/vstup/kod",
            "https://demo.spolecnyweb.cz/admin/banka/api-navrat?state=1", "https://demo.spolecnyweb.cz/kalendar/schuze.ics",
        ).forEach { assertEquals(it, Route.Browser(it), router.route(it, demo)) }
        val staging = "https://staging.spolecnyweb.cz"
        assertEquals(Route.Browser("$staging/demo/prihlaseni/sso/vstup/kod"), LinkRouter(staging).route("$staging/demo/prihlaseni/sso/vstup/kod", null))
        assertEquals(Route.Browser("https://www.nasdum.cz/sso/x"), router.route("https://www.nasdum.cz/sso/x", vlastni))
        assertEquals(Route.Open("https://demo.spolecnyweb.cz/prihlaseni"), router.route("https://demo.spolecnyweb.cz/prihlaseni", demo))
    }

    @Test
    fun `manifest vynechava stejne cesty jako aplikace`() {
        val manifest = java.io.File("src/main/AndroidManifest.xml").readText()
        val excluded = Regex("""allow="false">\s*<data android:pathPrefix="([^"]+)"""").findAll(manifest).map { it.groupValues[1] }.toList()
        assertEquals(LinkRouter.BROWSER_PATHS, excluded)
    }

    @Test
    fun `na stagingu se domy rozlisuji cestou`() {
        val dum = House("Ukázka", "https://staging.spolecnyweb.cz/demo/")
        val uvnitr = java.net.URI("https://staging.spolecnyweb.cz/demo/aktuality")
        assertEquals(true, dum.contains(uvnitr))
        assertEquals(true, dum.contains(java.net.URI("https://staging.spolecnyweb.cz/demo")))
        assertEquals(false, dum.contains(java.net.URI("https://staging.spolecnyweb.cz/demo2/")))
    }
}
