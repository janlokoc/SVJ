import XCTest

/// Projde obrazovky a uloží snímky (artefakt „ios-snimky“). Ověření adresy nahrazují údaje z příkazové řádky, otevírá se jen veřejná ukázka.
final class ObrazovkyUITests: XCTestCase {
    private let ukazka = "https://demo.spolecnyweb.cz"

    override func setUp() {
        continueAfterFailure = false
        XCUIDevice.shared.orientation = .portrait
    }

    private func spust(_ a: [String]) -> XCUIApplication {
        let app = XCUIApplication()
        app.launchArguments = a
        app.launch()
        return app
    }

    private func snimek(_ jmeno: String) {
        Thread.sleep(forTimeInterval: 1.2)
        let s = XCTAttachment(screenshot: XCUIScreen.main.screenshot())
        s.name = jmeno + (UIDevice.current.userInterfaceIdiom == .pad ? "-ipad" : "-iphone")
        s.lifetime = .keepAlways
        add(s)
    }

    /// Kontrast jen ve světlém režimu: tmavý se tu zapíná jen oknu aplikace a kontrola systému pak hlásí i bílý nadpis na skoro černé.
    /// Kontrast obou režimů počítá VzhledTests.
    private func pristupnost(_ app: XCUIApplication, kontrast: Bool = true) throws {
        try app.performAccessibilityAudit(for: [kontrast ? .contrast : [], .elementDetection, .hitRegion, .sufficientElementDescription, .trait, .textClipped]) { n in
            // Dlouhá adresa se do pole nevejde celá, posouvá se v něm; u vstupního pole to není závada.
            if n.auditType == .textClipped, n.element?.elementType == .textField { return true }
            print("přístupnost:", n.compactDescription, n.element?.debugDescription ?? "-")
            return false
        }
    }

    func testVyberDomu() throws {
        let app = spust(["-testSmazat", "1", "-nahradaNajit", "404"])
        XCTAssertTrue(app.staticTexts["Vítejte doma"].waitForExistence(timeout: 20))
        XCTAssertTrue(app.buttons["Naskenovat QR kód"].exists)
        XCTAssertTrue(app.buttons["Neznám adresu"].exists)
        XCTAssertTrue(app.buttons["Můj dům web nemá"].exists)
        snimek("01-vyber-domu")
        try pristupnost(app)
        app.buttons["Pokračovat"].tap()
        XCTAssertTrue(app.staticTexts["chyba"].waitForExistence(timeout: 5))
        let pole = app.textFields["adresa"]
        pole.tap()
        pole.typeText("neexistuje\n")
        XCTAssertTrue(app.staticTexts["Web s touto adresou jsme nenašli. Zkontrolujte ji na plakátu ve vchodu nebo v pozvánce od výboru."].waitForExistence(timeout: 5))
        snimek("02-adresa-nenalezena")
        let tmavy = spust(["-testSmazat", "1", "-testTmavy", "1"])
        XCTAssertTrue(tmavy.staticTexts["Vítejte doma"].waitForExistence(timeout: 20))
        snimek("03-vyber-domu-tmavy")
        try pristupnost(tmavy, kontrast: false)
    }

    /// Založení webu se otevře v Safari. Místo registrace jen ukázka, aby testy nezkreslovaly návštěvnost.
    func testDumBezWebuOtevreProhlizec() throws {
        let app = spust(["-testSmazat", "1", "-nahradaRegistrace", ukazka])
        let tlacitko = app.buttons["Můj dům web nemá"]
        XCTAssertTrue(tlacitko.waitForExistence(timeout: 20))
        tlacitko.tap()
        let safari = XCUIApplication(bundleIdentifier: "com.apple.mobilesafari")
        XCTAssertTrue(safari.wait(for: .runningForeground, timeout: 30), "prohlížeč se neotevřel")
        safari.terminate()
    }

    func testAdresaOtevreWebAZmenaDomu() throws {
        let app = spust(["-testSmazat", "1", "-nahradaNajit", "Ukázkový dům|" + ukazka])
        let pole = app.textFields["adresa"]
        XCTAssertTrue(pole.waitForExistence(timeout: 20))
        pole.tap()
        pole.typeText("demo\n")
        XCTAssertTrue(app.webViews.links.firstMatch.waitForExistence(timeout: 60), "ukázkový web se neotevřel")
        Thread.sleep(forTimeInterval: 3)
        snimek("04-web-domu")
        // Zástupce na ikoně aplikace: Změnit dům.
        XCUIDevice.shared.press(.home)
        let plocha = XCUIApplication(bundleIdentifier: "com.apple.springboard")
        let ikona = plocha.icons["Společný WEB"].firstMatch
        XCTAssertTrue(ikona.waitForExistence(timeout: 10))
        if !ikona.isHittable { plocha.swipeLeft() }
        ikona.press(forDuration: 1.5)
        let zastupce = plocha.buttons["Změnit dům"].firstMatch
        XCTAssertTrue(zastupce.waitForExistence(timeout: 10))
        snimek("05-zastupce-na-ikone")
        zastupce.tap()
        XCTAssertTrue(app.staticTexts["Vaše domy"].waitForExistence(timeout: 20))
        XCTAssertTrue(app.buttons.matching(NSPredicate(format: "label CONTAINS 'Ukázkový dům' AND label CONTAINS 'Vybraný dům'")).firstMatch.exists)
        snimek("06-zmena-domu")
        app.buttons["Zavřít"].tap()
        XCTAssertTrue(app.webViews.links.firstMatch.waitForExistence(timeout: 10))
    }

    /// Dva uložené domy: seznam, odebrání a přepnutí jedním klepnutím. Vybraný je dům bez signálu, z něj vede tlačítko Změnit dům.
    func testPrepnutiMeziDomy() throws {
        let domy = "SVJ Zahradní 12|" + ukazka + ";SVJ Dlouhá 7|https://dlouha.spolecnyweb.cz;SVJ Lipová 3|https://127.0.0.1:59999"
        func radek(_ app: XCUIApplication, _ t: String) -> XCUIElement { app.buttons.matching(NSPredicate(format: "label BEGINSWITH %@", t)).firstMatch }
        let app = spust(["-testDomy", domy])
        XCTAssertTrue(app.buttons["Změnit dům"].waitForExistence(timeout: 60))
        app.buttons["Změnit dům"].tap()
        XCTAssertTrue(app.staticTexts["Vaše domy"].waitForExistence(timeout: 20))
        XCTAssertTrue(app.buttons["Odebrat SVJ Zahradní 12"].exists)
        XCTAssertFalse(app.buttons["Odebrat SVJ Lipová 3"].exists, "vybraný dům odebrat nejde")
        snimek("10-vic-domu")
        try pristupnost(app)
        app.buttons["Odebrat SVJ Dlouhá 7"].tap()
        XCTAssertTrue(app.alerts.buttons["Odebrat"].waitForExistence(timeout: 5))
        snimek("11-odebrat-dum")
        app.alerts.buttons["Odebrat"].tap()
        XCTAssertTrue(app.buttons["Odebrat SVJ Dlouhá 7"].waitForNonExistence(timeout: 20))
        radek(app, "SVJ Zahradní 12").tap()
        XCTAssertTrue(app.webViews.links.firstMatch.waitForExistence(timeout: 60), "druhý dům se neotevřel")
        let tmavy = spust(["-testDomy", domy, "-testTmavy", "1"])
        XCTAssertTrue(tmavy.buttons["Změnit dům"].waitForExistence(timeout: 60))
        tmavy.buttons["Změnit dům"].tap()
        XCTAssertTrue(tmavy.staticTexts["Vaše domy"].waitForExistence(timeout: 20))
        snimek("12-vic-domu-tmavy")
    }

    func testBezSignalu() throws {
        let app = spust(["-testDum", "https://127.0.0.1:59999"])   // port, na kterém nic neběží
        XCTAssertTrue(app.buttons["Zkusit znovu"].waitForExistence(timeout: 60))
        XCTAssertTrue(app.buttons["Změnit dům"].exists)
        snimek("07-bez-signalu")
        try pristupnost(app)
        app.buttons["Zkusit znovu"].tap()
        XCTAssertTrue(app.buttons["Zkusit znovu"].waitForExistence(timeout: 60))
        let tmavy = spust(["-testDum", "https://127.0.0.1:59999", "-testTmavy", "1"])
        XCTAssertTrue(tmavy.buttons["Zkusit znovu"].waitForExistence(timeout: 60))
        snimek("08-bez-signalu-tmavy")
    }

    func testCteckaBezFotoaparatu() throws {
        let app = spust(["-testSmazat", "1"])
        app.buttons["Naskenovat QR kód"].tap()
        let povolit = XCUIApplication(bundleIdentifier: "com.apple.springboard").alerts.buttons.element(boundBy: 1)
        if povolit.waitForExistence(timeout: 10) { povolit.tap() }
        XCTAssertTrue(app.buttons["Napsat adresu"].waitForExistence(timeout: 10), "simulátor nemá fotoaparát")
        snimek("09-ctecka-bez-fotoaparatu")
        app.buttons["Napsat adresu"].tap()
        XCTAssertTrue(app.textFields["adresa"].waitForExistence(timeout: 5))
    }
}
