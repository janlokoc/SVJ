package cz.spolecnyweb.app

import android.app.Application
import android.content.Context
import android.content.Intent
import android.os.Handler
import android.os.Looper
import androidx.core.content.edit
import androidx.core.content.pm.ShortcutInfoCompat
import androidx.core.content.pm.ShortcutManagerCompat
import androidx.core.graphics.drawable.IconCompat
import java.util.concurrent.Executors

/** Uložené domy a spojení se službou; jediný stav, který aplikace drží. */
class App : Application() {
    private val background = Executors.newSingleThreadExecutor()
    private val main = Handler(Looper.getMainLooper())
    private val prefs by lazy { getSharedPreferences("dum", Context.MODE_PRIVATE) }

    /** Adresa služby (BuildConfig); test ji nahrazuje místním serverem. */
    var serviceUrl: String = BuildConfig.SERVICE_URL

    /** Všechny domy, které člověk v aplikaci otevřel; mezi nimi přepíná bez zadávání adresy. */
    val houses: List<House>
        get() = Houses.fromJson(prefs.getString("houses", null)).let { list -> house?.let { Houses.with(list, it) } ?: list }

    /** Dům, který se otevře po spuštění. Vybraný dům se vždy přidá i do [houses]; null smaže vše. */
    var house: House?
        get() = prefs.getString("url", null)?.let { House.of(prefs.getString("name", "").orEmpty(), it) }
        set(value) {
            prefs.edit(commit = true) {
                if (value == null) clear() else {
                    putString("houses", Houses.toJson(Houses.with(houses, value))).putString("name", value.name).putString("url", value.url)
                }
            }
            updateShortcut()
        }

    /** Odebere dům ze seznamu; vybraný dům odebrat nejde. */
    fun forget(value: House) {
        if (value.url != house?.url) prefs.edit(commit = true) { putString("houses", Houses.toJson(Houses.without(houses, value))) }
    }

    fun find(input: String, done: (Found) -> Unit) {
        val finder = HouseFinder(serviceUrl, "SpolecnyWebApp/${BuildConfig.VERSION_NAME} (android)")
        background.execute {
            val found = finder.find(input)
            main.post { done(found) }
        }
    }

    /** Dům z odkazu v e-mailu si aplikace zapamatuje, jen když ho služba potvrdí a žádný jiný vybraný není. */
    fun remember(link: String) = find(link) { if (it is Found.Ok && house == null) house = it.house }

    /** Zástupce „Změnit dům“ (dlouhý stisk ikony) – až když je co měnit. */
    fun updateShortcut() {
        if (house == null) {
            ShortcutManagerCompat.removeAllDynamicShortcuts(this)
            return
        }
        val shortcut = ShortcutInfoCompat.Builder(this, SHORTCUT_CHANGE)
            .setShortLabel(getString(R.string.shortcut_change))
            .setIcon(IconCompat.createWithResource(this, R.drawable.ic_change_house))
            .setIntent(
                Intent(this, PickHouseActivity::class.java).setAction(Intent.ACTION_VIEW)
                    .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK),
            )
            .build()
        ShortcutManagerCompat.setDynamicShortcuts(this, listOf(shortcut))
    }

    companion object {
        const val SHORTCUT_CHANGE = "zmenit-dum"
    }
}

val Context.app: App get() = applicationContext as App
