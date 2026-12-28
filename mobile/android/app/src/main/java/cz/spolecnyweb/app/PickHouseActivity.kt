package cz.spolecnyweb.app

import android.content.Intent
import android.os.Bundle
import android.view.View
import android.view.inputmethod.EditorInfo
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.core.net.toUri
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.updatePadding
import androidx.core.widget.doAfterTextChanged
import androidx.lifecycle.MutableLiveData
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import com.google.mlkit.vision.barcode.common.Barcode
import com.google.mlkit.vision.codescanner.GmsBarcodeScannerOptions
import com.google.mlkit.vision.codescanner.GmsBarcodeScanning
import cz.spolecnyweb.app.databinding.ActivityPickHouseBinding
import cz.spolecnyweb.app.databinding.ItemHouseBinding

/** Probíhající hledání; přežije otočení telefonu i přepnutí tmavého režimu, takže se odpověď služby neztratí. */
class PickHouseModel : ViewModel() {
    class Search(val input: String, val fromPage: Boolean, val found: Found?)

    /** null = nic se nehledá, [Search.found] null = čeká se na službu. */
    val search = MutableLiveData<Search?>()

    fun start(app: App, input: String, fromPage: Boolean) {
        search.value = Search(input, fromPage, null)
        app.find(input) { search.value = Search(input, fromPage, it) }
    }
}

/** Výběr domu: adresa, QR kód z plakátu, přihlášení e-mailem na webu služby, nebo založení webu v prohlížeči. S uloženými domy je nahoře jejich seznam. */
class PickHouseActivity : AppCompatActivity() {
    private lateinit var ui: ActivityPickHouseBinding
    private val model: PickHouseModel by lazy { ViewModelProvider(this)[PickHouseModel::class.java] }

    override fun onCreate(savedInstanceState: Bundle?) {
        enableEdgeToEdge()
        super.onCreate(savedInstanceState)
        ui = ActivityPickHouseBinding.inflate(layoutInflater)
        setContentView(ui.root)
        ViewCompat.setOnApplyWindowInsetsListener(ui.root) { view, insets ->
            val bars = insets.getInsets(
                WindowInsetsCompat.Type.systemBars() or WindowInsetsCompat.Type.displayCutout() or WindowInsetsCompat.Type.ime(),
            )
            view.updatePadding(bars.left, bars.top, bars.right, bars.bottom)
            insets
        }

        ui.go.setOnClickListener { search(ui.address.text.toString()) }
        ui.address.setOnEditorActionListener { _, action, _ ->
            (action == EditorInfo.IME_ACTION_GO).also { if (it) search(ui.address.text.toString()) }
        }
        ui.address.doAfterTextChanged { ui.addressBox.error = null }
        ui.scan.setOnClickListener { scan() }
        ui.unknown.setOnClickListener { Browser.openLogin(this, LinkRouter.inApp("${app.serviceUrl}/prihlaseni")) }
        // aplikace=1: registrace bez ceníku a edic, obchody nedovolují vést z aplikace ke koupi (signup_from_app() na webu).
        ui.none.setOnClickListener { Browser.open(this, "${app.serviceUrl}/registrace?aplikace=1") }
        ui.privacy.setOnClickListener { Browser.open(this, LinkRouter.inApp("${app.serviceUrl}/ochrana-udaju")) }

        model.search.observe(this) { search -> search?.let(::show) }
        if (savedInstanceState == null) save(intent)
    }

    override fun onStart() {
        super.onStart()
        showHouses()
    }

    /** Seznam uložených domů: klepnutím se přepne, křížkem odebere. Otevřený dům má popisek a odebrat nejde. */
    private fun showHouses() {
        val houses = app.houses
        val current = app.house?.url
        val any = houses.isNotEmpty()
        ui.housesBox.visibility = if (any) View.VISIBLE else View.GONE
        ui.title.setText(if (any) R.string.pick_title_change else R.string.pick_title)
        ui.intro.setText(if (any) R.string.pick_intro_change else R.string.pick_intro)
        ui.houses.removeAllViews()
        houses.forEach { house ->
            val row = ItemHouseBinding.inflate(layoutInflater, ui.houses, true)
            row.name.text = house.name
            row.address.text = house.address
            row.current.visibility = if (house.url == current) View.VISIBLE else View.GONE
            row.open.setOnClickListener {
                app.house = house
                openHouse(house.url)
            }
            row.remove.visibility = if (house.url == current) View.GONE else View.VISIBLE
            row.remove.contentDescription = getString(R.string.house_remove, house.name)
            row.remove.setOnClickListener { askRemove(house) }
        }
    }

    private fun askRemove(house: House) {
        MaterialAlertDialogBuilder(this)
            .setTitle(getString(R.string.house_remove_title, house.name))
            .setMessage(R.string.house_remove_text)
            .setNegativeButton(R.string.house_remove_no, null)
            .setPositiveButton(R.string.house_remove_yes) { _, _ ->
                app.forget(house)
                showHouses()
            }
            .show()
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        save(intent)
    }

    /** Klepnutí na „Uložit dům“ pod stránkou v prohlížeči; adresu stránky doplnil prohlížeč. */
    private fun save(intent: Intent) {
        if (intent.action != ACTION_SAVE) return
        val page = intent.dataString
        if (page == null) ui.addressBox.error = getString(R.string.error_not_house)
        else search(page, fromPage = true)
    }

    private fun scan() {
        val options = GmsBarcodeScannerOptions.Builder().setBarcodeFormats(Barcode.FORMAT_QR_CODE).enableAutoZoom().build()
        runCatching {
            GmsBarcodeScanning.getClient(this, options).startScan()
                .addOnSuccessListener { code ->
                    // Přes model: telefon se mohl během skenování otočit a tato obrazovka už nemusí být ta viditelná.
                    if (!code.rawValue.isNullOrBlank()) model.start(app, code.rawValue!!, fromPage = false)
                }
                .addOnFailureListener { ui.addressBox.error = getString(R.string.error_scan) }
        }.onFailure { ui.addressBox.error = getString(R.string.error_scan) }
    }

    /** Ověří dům u služby. [fromPage] = adresa stránky otevřené v prohlížeči, ne to, co člověk zadal nebo naskenoval. */
    private fun search(input: String, fromPage: Boolean = false) {
        if (input.isBlank()) ui.addressBox.error = getString(R.string.error_empty)
        else model.start(app, input, fromPage)
    }

    private fun show(search: PickHouseModel.Search) {
        val found = search.found
        busy(found == null)
        if (found == null) return
        model.search.value = null
        when (found) {
            is Found.Ok -> {
                app.house = found.house
                // Naskenovaný odkaz může vést dovnitř webu; adresa z prohlížeče může být jednorázová, proto jen úvod webu.
                openHouse(if (search.fromPage) found.house.url else found.house.inside(search.input, app.serviceUrl))
            }
            Found.NotFound -> ui.addressBox.error = getString(if (search.fromPage) R.string.error_not_house else R.string.error_not_found)
            is Found.TooMany -> ui.addressBox.error = found.message.ifEmpty { getString(R.string.error_too_many) }
            Found.Unavailable -> ui.addressBox.error = getString(R.string.error_offline)
        }
    }

    private fun busy(on: Boolean) {
        ui.addressBox.error = null
        ui.progress.visibility = if (on) View.VISIBLE else View.INVISIBLE
        listOf(ui.go, ui.scan, ui.unknown, ui.none, ui.address).forEach { it.isEnabled = !on }
    }

    private fun openHouse(url: String) {
        startActivity(
            Intent(this, HouseActivity::class.java).setAction(Intent.ACTION_VIEW).setData(url.toUri())
                .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK),
        )
        finish()
    }

    companion object {
        const val ACTION_SAVE = "cz.spolecnyweb.app.ULOZIT_DUM"
    }
}
