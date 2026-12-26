package cz.spolecnyweb.app

import android.app.Activity
import android.app.PendingIntent
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import android.widget.RemoteViews
import android.widget.Toast
import androidx.browser.customtabs.CustomTabColorSchemeParams
import androidx.browser.customtabs.CustomTabsClient
import androidx.browser.customtabs.CustomTabsIntent
import androidx.core.net.toUri
import com.google.androidbrowserhelper.trusted.TwaLauncher
import com.google.androidbrowserhelper.trusted.TwaProviderPicker

/** Otevření stránky v prohlížeči tam, kde se nehodí celá obrazovka, a náhrada za chybějící Trusted Web Activity. */
object Browser {

    /** Prohlížeč, který otevírá i web domu – přihlášení (cookies) je pak společné. */
    private fun tabsPackage(context: Context): String? =
        TwaProviderPicker.pickProvider(context.packageManager).provider ?: CustomTabsClient.getPackageName(context, null)

    /** Jakýkoli prohlížeč kromě této aplikace; bez balíčku by se vlastní odkaz vracel sem. */
    private fun anyBrowser(context: Context): String? {
        val probe = Intent(Intent.ACTION_VIEW, "https://example.com/".toUri()).addCategory(Intent.CATEGORY_BROWSABLE)
        val pm = context.packageManager
        val all = pm.queryIntentActivities(probe, PackageManager.MATCH_ALL).map { it.activityInfo.packageName }
            .filter { it != context.packageName }
        val preferred = pm.resolveActivity(probe, PackageManager.MATCH_DEFAULT_ONLY)?.activityInfo?.packageName
        return preferred.takeIf { it in all } ?: all.firstOrNull()
    }

    /** Přihlášení na webu služby s lištou „Uložit dům“; klepnutí vrátí adresu otevřené stránky do [PickHouseActivity]. */
    fun openLogin(activity: Activity, url: String): Boolean {
        val back = Intent(activity, PickHouseActivity::class.java).setAction(PickHouseActivity.ACTION_SAVE)
            .addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP)
        // Měnitelný být musí: prohlížeč do něj doplní adresu stránky. Cíl je pevně daný, jinam ho přesměrovat nejde.
        val flags = PendingIntent.FLAG_UPDATE_CURRENT or
            (if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) PendingIntent.FLAG_MUTABLE else 0)
        val pending = PendingIntent.getActivity(activity, 0, back, flags)
        val bar = RemoteViews(activity.packageName, R.layout.save_house_bar)
        val tabs = builder(activity)
            .setSecondaryToolbarViews(bar, intArrayOf(R.id.saveHouse), pending)
            .addMenuItem(activity.getString(R.string.bar_save), pending)
            .build()
        return open(activity, url, tabs)
    }

    fun open(context: Context, url: String): Boolean = open(context, url, builder(context).build())

    private fun open(context: Context, url: String, tabs: CustomTabsIntent): Boolean {
        val intent = tabs.intent.setData(url.toUri())
        // Prohlížeč bez Custom Tabs dostane stejný záměr a otevře obyčejnou stránku.
        intent.setPackage(tabsPackage(context) ?: anyBrowser(context) ?: return missing(context))
        if (context !is Activity) intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        return try {
            context.startActivity(intent, tabs.startAnimationBundle)
            true
        } catch (_: ActivityNotFoundException) {
            missing(context)
        }
    }

    private fun missing(context: Context): Boolean {
        Toast.makeText(context, R.string.error_browser, Toast.LENGTH_LONG).show()
        return false
    }

    private fun builder(context: Context): CustomTabsIntent.Builder {
        fun colors(bar: Int, nav: Int) = CustomTabColorSchemeParams.Builder()
            .setToolbarColor(context.getColor(bar)).setNavigationBarColor(context.getColor(nav)).build()
        return CustomTabsIntent.Builder()
            .setShowTitle(true)
            .setColorScheme(CustomTabsIntent.COLOR_SCHEME_SYSTEM)
            .setDefaultColorSchemeParams(colors(R.color.bar, R.color.nav))
            .setColorSchemeParams(CustomTabsIntent.COLOR_SCHEME_DARK, colors(R.color.bar_dark, R.color.nav_dark))
    }

    /** Když telefon Trusted Web Activity neumí: Custom Tabs, jinak obyčejný prohlížeč, jinak srozumitelná zpráva. */
    val fallback = TwaLauncher.FallbackStrategy { context, twa, _, done ->
        open(context, twa.uri.toString(), twa.buildCustomTabsIntent())
        done?.run()
    }
}
