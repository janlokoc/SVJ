package cz.spolecnyweb.app

import android.content.Intent
import android.content.pm.PackageManager
import androidx.core.content.pm.ShortcutManagerCompat
import androidx.core.net.toUri
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import androidx.test.uiautomator.By
import androidx.test.uiautomator.BySelector
import androidx.test.uiautomator.UiDevice
import androidx.test.uiautomator.UiObject2
import androidx.test.uiautomator.Until
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Assume.assumeTrue
import org.junit.Before
import org.junit.Test
import org.junit.runner.RunWith
import java.io.File

/**
 * Celá cesta v emulátoru: výběr domu → neznámá adresa → „Neznám adresu“ → „Uložit dům“ → web ukázky na celou obrazovku → změna domu.
 * Službu nahrazuje [FakeService]; ze skutečného webu se jednou otevře jen veřejná ukázka.
 */
@RunWith(AndroidJUnit4::class)
class AppTest {
    private val instrumentation = InstrumentationRegistry.getInstrumentation()
    private val context get() = instrumentation.targetContext
    private val device = UiDevice.getInstance(instrumentation)
    private val service = FakeService()

    @Before
    fun prepare() {
        // Jen pro laděnou aplikaci čte Chrome přepínače z emulator-test.sh; spouštěč testů si tam předtím nastaví tuto aplikaci.
        device.executeShellCommand("am set-debug-app --persistent $CHROME")
        device.executeShellCommand("am force-stop $CHROME")
        context.app.serviceUrl = service.url
        context.app.house = null
    }

    @After
    fun cleanUp() {
        context.app.house = null
        context.app.serviceUrl = BuildConfig.SERVICE_URL
        device.executeShellCommand("cmd uimode night no")
        service.close()
    }

    @Test
    fun vyberDomuAOtevreniWebu() {
        launch()
        waitFor(By.text("Vyberte web svého domu"))
        shot("1-vyber-domu")

        device.executeShellCommand("cmd uimode night yes")
        device.waitForIdle()
        Thread.sleep(1500)
        waitFor(By.text("Vyberte web svého domu"))
        shot("2-vyber-domu-tmavy")
        device.executeShellCommand("cmd uimode night no")
        Thread.sleep(1500)

        waitFor(By.res(context.packageName, "address")).text = "neznamy-dum"
        waitFor(By.text("Pokračovat")).click()
        waitFor(By.textStartsWith("Takový web domu neznáme"))
        assertEquals(listOf("neznamy-dum"), service.queries)
        assertNull(context.app.house)
        shot("3-neznama-adresa")

        waitFor(By.text("Neznám adresu")).click()
        val login = waitFor(By.textContains("Přihlásit do ukázky"), 60_000)
        assertTrue("${service.pages}", "/prihlaseni?aplikace=android" in service.pages)
        shot("4-prihlaseni-s-listou")
        login.click()
        Thread.sleep(3000)
        waitFor(By.text("Uložit dům")).click()

        // Prohlížeč doplnil adresu stránky; aplikace z ní poslala jen dům, ne jednorázový kód z cesty.
        val until = System.currentTimeMillis() + 15_000
        while (context.app.house == null && System.currentTimeMillis() < until) Thread.sleep(200)
        assertEquals(House("Ukázkový dům", "https://demo.spolecnyweb.cz/"), context.app.house)
        assertEquals("${service.url}/demo", service.queries.last())

        assertNotNull("web domu se otevřel v prohlížeči", device.wait(Until.hasObject(By.pkg(CHROME).depth(0)), 30_000))
        val web = device.wait(Until.findObject(By.clazz("android.webkit.WebView")), 60_000)
        assertNotNull("stránka webu se vykreslila", web)
        Thread.sleep(8000)
        shot("5-web-domu")
        // CI ověření podpisu pro ukázku v prohlížeči vypne (assetlinks.json má až ostrý podpis), pak nesmí být vidět lišta s adresou.
        if (InstrumentationRegistry.getArguments().getString("celaObrazovka") == "ano") {
            assertNull("web je na celou obrazovku bez lišty prohlížeče", device.findObject(By.res(CHROME, "toolbar")))
        }

        val shortcut = ShortcutManagerCompat.getDynamicShortcuts(context).first { it.id == App.SHORTCUT_CHANGE }
        context.startActivity(shortcut.intent)
        waitFor(By.text("Vaše domy"))
        waitFor(By.text("Vybraný dům"))
        shot("6-zmena-domu")
    }

    /** „Můj dům web nemá“ otevře založení webu v prohlížeči; žádný dům se tím neuloží. */
    @Test
    fun domBezWebuOtevreRegistraci() {
        launch()
        waitFor(By.text("Můj dům web nemá")).click()
        assertNotNull("otevřel se prohlížeč", device.wait(Until.hasObject(By.pkg(CHROME).depth(0)), 30_000))
        waitFor(By.textContains("Zkušební přihlášení"), 60_000)
        assertTrue("${service.pages}", "/registrace?aplikace=1" in service.pages)
        assertNull(context.app.house)
    }

    /** Dva uložené domy: přepnutí klepnutím a odebrání toho, který není vybraný. */
    @Test
    fun prepnutiMeziDomy() {
        val prvni = House("SVJ Zahradní 12", "https://demo.spolecnyweb.cz/")
        val druhy = House("SVJ Lipová 3", "https://lipova.spolecnyweb.cz/")
        context.app.house = prvni
        context.app.house = druhy
        openPicker()
        waitFor(By.text("SVJ Zahradní 12"))
        assertNotNull(device.findObject(By.desc("Odebrat SVJ Zahradní 12")))
        assertNull("vybraný dům odebrat nejde", device.findObject(By.desc("Odebrat SVJ Lipová 3")))
        shot("7-vic-domu")
        waitFor(By.text("SVJ Zahradní 12")).click()
        val until = System.currentTimeMillis() + 10_000
        while (context.app.house != prvni && System.currentTimeMillis() < until) Thread.sleep(200)
        assertEquals(prvni, context.app.house)
        assertEquals(listOf(prvni, druhy), context.app.houses)
        assertNotNull("web domu se otevřel", device.wait(Until.hasObject(By.pkg(CHROME).depth(0)), 30_000))

        openPicker()
        waitFor(By.desc("Odebrat SVJ Lipová 3")).click()
        waitFor(By.text("Odebrat SVJ Lipová 3 ze seznamu?"))
        shot("8-odebrat-dum")
        waitFor(By.text("Odebrat")).click()
        assertTrue(device.wait(Until.gone(By.text("SVJ Lipová 3")), 10_000))
        assertEquals(listOf(prvni), context.app.houses)
    }

    private fun openPicker() = context.startActivity(ShortcutManagerCompat.getDynamicShortcuts(context).first { it.id == App.SHORTCUT_CHANGE }.intent)

    @Test
    fun odkazyZEmailuPatriAplikaci() {
        assertTrue(handles("https://spolecnyweb.cz/prihlaseni"))
        assertTrue(handles("https://demo.spolecnyweb.cz"))
        assertTrue(handles("https://demo.spolecnyweb.cz/hlasovani/5?x=1"))
        assertTrue(!handles("https://cizi.example/"))
        assumeTrue("vynechání cest umí Android 15 a novější", android.os.Build.VERSION.SDK_INT >= 35)
        assertTrue(!handles("https://spolecnyweb.cz/sso/callback/google?code=1"))
        assertTrue(!handles("https://demo.spolecnyweb.cz/assets/style.css"))
    }

    private fun handles(url: String) = context.packageManager.queryIntentActivities(
        Intent(Intent.ACTION_VIEW, url.toUri()).addCategory(Intent.CATEGORY_BROWSABLE).setPackage(context.packageName),
        PackageManager.MATCH_DEFAULT_ONLY,
    ).isNotEmpty()

    private fun launch() = context.startActivity(
        context.packageManager.getLaunchIntentForPackage(context.packageName)!!.addFlags(Intent.FLAG_ACTIVITY_CLEAR_TASK),
    )

    private fun waitFor(what: BySelector, timeout: Long = 20_000): UiObject2 {
        val found = device.wait(Until.findObject(what), timeout)
        if (found == null) shot("chyba")
        assertNotNull("na obrazovce chybí $what", found)
        return found!!
    }

    /** Snímek do složky, kterou si Gradle po testu stáhne (build/outputs/connected_android_test_additional_output). */
    private fun shot(name: String) {
        val dir = InstrumentationRegistry.getArguments().getString("additionalTestOutputDir")?.let(::File) ?: context.getExternalFilesDir(null)!!
        dir.mkdirs()
        Thread.sleep(4000)   // emulátor bez grafické karty dokresluje pomalu
        device.takeScreenshot(File(dir, "$name.png"))
    }

    private companion object {
        const val CHROME = "com.android.chrome"
    }
}
