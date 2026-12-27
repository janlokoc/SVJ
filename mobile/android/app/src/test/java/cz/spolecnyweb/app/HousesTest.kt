package cz.spolecnyweb.app

import org.junit.Assert.assertEquals
import org.junit.Test

class HousesTest {
    private val a = House("Zahradní 12", "https://zahradni.spolecnyweb.cz/")
    private val b = House("Lipová 3", "https://www.lipova.example/")

    @Test
    fun `tentyz web je v seznamu jednou a s novym nazvem`() {
        val list = Houses.with(Houses.with(emptyList(), a), b)
        assertEquals(listOf(a, b), list)
        val renamed = a.copy(name = "SVJ Zahradní 12")
        assertEquals("pořadí se nemění", listOf(renamed, b), Houses.with(list, renamed))
        assertEquals(listOf(b), Houses.without(list, renamed))
    }

    @Test
    fun `seznam ma strop`() {
        val list = (1..Houses.MAX + 5).fold(emptyList<House>()) { l, i -> Houses.with(l, House("$i", "https://dum$i.spolecnyweb.cz/")) }
        assertEquals(Houses.MAX, list.size)
        assertEquals("6", list.first().name)
    }

    @Test
    fun `ulozeni prezije cteni a poskozena data nic nerozbiji`() {
        assertEquals(listOf(a, b), Houses.fromJson(Houses.toJson(listOf(a, b))))
        assertEquals(emptyList<House>(), Houses.fromJson(null))
        assertEquals(emptyList<House>(), Houses.fromJson("nesmysl"))
        assertEquals("nebezpečná adresa se zahodí", listOf(b), Houses.fromJson("""[{"name":"x","url":"http://x.example/"},{"name":"Lipová 3","url":"https://www.lipova.example/"},5]"""))
    }

    @Test
    fun `adresa pro cloveka je bez https`() {
        assertEquals("www.lipova.example", b.address)
        assertEquals("staging.spolecnyweb.cz/demo", House("x", "https://staging.spolecnyweb.cz/demo/").address)
    }
}
