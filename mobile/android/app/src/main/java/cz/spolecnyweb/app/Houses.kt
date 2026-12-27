package cz.spolecnyweb.app

import org.json.JSONArray
import org.json.JSONObject

/** Uložené domy v pořadí, v jakém přibyly. Rozhoduje adresa: tentýž web je v seznamu jen jednou, s posledním známým názvem. */
object Houses {
    const val MAX = 30

    /** Přidá dům, nebo obnoví jeho název. Nad [MAX] vypadne nejstarší. */
    fun with(list: List<House>, house: House): List<House> =
        if (list.any { it.url == house.url }) list.map { if (it.url == house.url) house else it } else (list + house).takeLast(MAX)

    fun without(list: List<House>, house: House): List<House> = list.filter { it.url != house.url }

    fun toJson(list: List<House>): String =
        JSONArray(list.map { JSONObject().put("name", it.name).put("url", it.url) }).toString()

    fun fromJson(text: String?): List<House> = runCatching {
        val array = JSONArray(text.orEmpty())
        (0 until array.length()).mapNotNull { i -> array.optJSONObject(i)?.let { House.of(it.optString("name"), it.optString("url")) } }
    }.getOrDefault(emptyList())
}
