package cz.spolecnyweb.app

import android.content.Intent
import android.net.Uri
import android.os.Bundle
import androidx.browser.customtabs.CustomTabsCallback
import androidx.browser.trusted.TrustedWebActivityIntentBuilder
import androidx.core.net.toUri
import com.google.androidbrowserhelper.trusted.LauncherActivity
import com.google.androidbrowserhelper.trusted.TwaLauncher
import com.google.androidbrowserhelper.trusted.splashscreens.SplashScreenStrategy

/**
 * Vstup do aplikace (ikona i odkazy z e-mailů). Sama nic nekreslí: otevře web domu na celou obrazovku (Trusted Web Activity),
 * bez vybraného domu výběr. Zda web opravdu patří k aplikaci, ověřuje prohlížeč podle /.well-known/assetlinks.json;
 * bez ověření ukáže nahoře lištu s adresou.
 */
class HouseActivity : LauncherActivity() {
    private lateinit var route: Route

    override fun onCreate(savedInstanceState: Bundle?) {
        val link = intent?.takeIf { it.action != Intent.ACTION_MAIN }?.dataString
        route = LinkRouter(app.serviceUrl).route(link, app.house, app.houses)
        // Dál jde jen ověřená adresa; cizí data ani přílohy z příchozího záměru knihovna nedostane.
        val flags = intent?.flags ?: 0
        val target = route
        intent = Intent(this, HouseActivity::class.java).setFlags(flags and SAFE_FLAGS).apply {
            when {
                target is Route.Browser -> data = target.url.toUri()
                target is Route.Open && link != null -> data = target.url.toUri()
            }
        }
        super.onCreate(savedInstanceState)
        if (isFinishing) return   // knihovna spustila aplikaci znovu ve vlastním okně, nebo už web běží
        when (target) {
            is Route.Open -> return
            is Route.Browser -> Browser.open(this, target.url)
            Route.Pick -> startActivity(Intent(this, PickHouseActivity::class.java))
        }
        finish()
    }

    override fun shouldLaunchImmediately(): Boolean = route is Route.Open

    override fun getLaunchingUrl(): Uri = LinkRouter.inApp((route as Route.Open).url).toUri()

    override fun getUrlForIntent(intent: Intent?): Uri? = null

    // Výchozí QualityEnforcer by aplikaci při chybě stránky shodil; chybu ukáže web sám.
    override fun getCustomTabsCallback(): CustomTabsCallback = object : CustomTabsCallback() {}

    override fun getFallbackStrategy(): TwaLauncher.FallbackStrategy = Browser.fallback

    override fun createTwaLauncher(): TwaLauncher {
        // Volá se těsně před otevřením webu – i tam, kde telefon celou obrazovku neumí a knihovna aktivitu hned ukončí.
        (route as? Route.Open)?.takeIf { it.remember }?.let { app.remember(it.url) }
        (route as? Route.Open)?.select?.let { app.house = it }
        app.updateShortcut()
        // Na celou obrazovku smí zůstat každý uložený dům (i na vlastní doméně) a web služby, přes který jde přihlášení Googlem.
        val origins = (app.houses.map { it.url } + app.serviceUrl)
            .map { it.toUri() }.map { "${it.scheme}://${it.authority}" }.distinct()
        return object : TwaLauncher(this, null as String?, taskId, tokenStore()) {
            override fun launch(
                builder: TrustedWebActivityIntentBuilder,
                callback: CustomTabsCallback?,
                splash: SplashScreenStrategy?,
                done: Runnable?,
                fallback: FallbackStrategy?,
            ) = super.launch(builder.setAdditionalTrustedOrigins(origins), callback, splash, done, fallback)
        }
    }

    private fun tokenStore() = com.google.androidbrowserhelper.trusted.SharedPreferencesTokenStore(this)

    private companion object {
        const val SAFE_FLAGS = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_NEW_DOCUMENT or
            Intent.FLAG_ACTIVITY_CLEAR_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
    }
}
