package cz.spolecnyweb.app

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Test

class AddressTest {
    private val prod = "https://spolecnyweb.cz"
    private val staging = "https://staging.spolecnyweb.cz"

    @Test
    fun `otevrit jde jen obycejna https adresa`() {
        listOf("https://demo.spolecnyweb.cz", "https://demo.spolecnyweb.cz/a?b=c#d", "HTTPS://Demo.SpolecnyWeb.cz/", "https://www.nas-dum.cz:443/")
            .forEach { assertNotNull(it, Address.safe(it)) }
        listOf(
            null, "", "demo", "http://demo.spolecnyweb.cz/", "javascript:alert(1)", "file:///etc/hosts", "content://x/y", "intent://x#Intent;end",
            "https://demo.spolecnyweb.cz@cizi.example/", "https://demo.spolecnyweb.cz:8443/", "https://demo.spolecnyweb.cz\\@cizi.example/",
            "https:demo.spolecnyweb.cz", "https://127.0.0.1/", "https://localhost/", "https://[::1]/", "https:///cesta", "https://demo..cz/",
            "https://demo.spolecnyweb.cz/dum/../jiny", "https://demo.spolecnyweb.cz/%2e%2e/jiny",
        ).forEach { assertNull(it, Address.safe(it)) }
    }

    @Test
    fun `sluzbe se posila jen zkratka nebo uvodni adresa bez cesty a kodu`() {
        assertEquals("demo", Address.query("  demo ", prod))
        assertEquals("https://demo.spolecnyweb.cz/", Address.query("Demo.spolecnyweb.cz", prod))
        assertEquals("https://demo.spolecnyweb.cz/", Address.query("http://demo.spolecnyweb.cz/x", prod))
        assertEquals("https://demo.spolecnyweb.cz/", Address.query("https://demo.spolecnyweb.cz/prihlaseni/predani/tajne?x=1", prod))
        assertEquals("https://xn--n-dm-5na28e8c.cz/", Address.query("náš-dům.cz", prod))
    }

    @Test
    fun `na stagingu je dum prvni cast cesty`() {
        assertEquals("$staging/demo", Address.query("https://staging.spolecnyweb.cz/demo/prihlaseni?x=1", staging))
        assertEquals("$staging/demo", Address.query("staging.spolecnyweb.cz/demo", staging))
        assertNull(Address.query("https://staging.spolecnyweb.cz/", staging))
        assertNull("web služby sám není dům", Address.query("https://spolecnyweb.cz", prod))
    }

    @Test
    fun `nesmysly se sluzbe neposilaji`() {
        listOf(null, "", "   ", "ftp://demo.cz", "WIFI:S:Dum;T:WPA;P:heslo;;", "https://a@b.cz/", "https:///x", "mailto:a@b.cz", "x".repeat(3000))
            .forEach { assertNull(it, Address.query(it, prod)) }
    }

    @Test
    fun `odkaz z QR vede dovnitr webu i po prechodu na vlastni domenu`() {
        val nova = House("Dům", "https://www.nasdum.cz/")
        val demo = House("Ukázka", "https://demo.spolecnyweb.cz/")
        assertEquals("https://www.nasdum.cz/pripojit/KOD?jednotka=5", nova.inside("https://demo.spolecnyweb.cz/pripojit/KOD?jednotka=5", prod))
        assertEquals("https://www.nasdum.cz/pripojit/KOD", nova.inside("$staging/demo/pripojit/KOD", staging))
        assertEquals("https://demo.spolecnyweb.cz/pripojit/KOD", demo.inside("http://demo.spolecnyweb.cz/pripojit/KOD", prod))
        assertEquals(demo.url, demo.inside("demo", prod))
        assertEquals(nova.url, nova.inside("https://demo.spolecnyweb.cz", prod))
    }

    @Test
    fun `dum z odpovedi ma vzdy https a lomitko`() {
        assertEquals(House("Ukázka", "https://demo.spolecnyweb.cz/"), House.of(" Ukázka ", "https://demo.spolecnyweb.cz"))
        assertEquals("$staging/demo/", House.of("Ukázka", "$staging/demo")?.url)
        assertEquals("www.nasdum.cz", House.of("", "https://www.nasdum.cz/")?.name)
        assertNull(House.of("Ukázka", "http://demo.spolecnyweb.cz/"))
        assertNull(House.of("Ukázka", ""))
    }
}
