import XCTest

/// Projde obrazovky a uloží snímky (artefakt „ios-snimky“). Ověření adresy nahrazují údaje z příkazové řádky, otevírá se jen veřejná ukázka.
final class ObrazovkyUITests: XCTestCase {
    private let ukazka = "https://demo.spolecnyweb.cz"

    override func setUp() {
        continueAfterFailure = false
        XCUIDevice.shared.appearance = .light
        XCUIDevice.shared.orientation = .portrait
    }
    override func tearDown() { XCUIDevice.shared.appearance = .light }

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

    private func pristupnost(_ app: XCUIApplication) throws {
        try app.performAccessibilityAudit(for: [.contrast, .elementDetection, .hitRegion, .sufficientElementDescription, .trait, .textClipped]) { n in
            print("přístupnost:", n.compactDescription, n.element?.debugDescription ?? "-")
            return false
        }
    }

    func testVyberDomu() throws {
        let app = spust(["-testSmazat", "1", "-nahradaNajit", "404"])
        XCTAssertTrue(app.staticTexts["Vítejte doma"].waitForExistence(timeout: 20))
        XCTAssertTrue(app.buttons["Naskenovat QR kód z plakátu"].exists)
        XCTAssertTrue(app.buttons["Neznám adresu"].exists)
        snimek("01-vyber-domu")
        try pristupnost(app)
        app.buttons["Pokračovat"].tap()
        XCTAssertTrue(app.staticTexts["chyba"].waitForExistence(timeout: 5))
        let pole = app.textFields["adresa"]
        pole.tap()
        pole.typeText("neexistuje\n")
        XCTAssertTrue(app.staticTexts["Web s touto adresou jsme nenašli. Zkontrolujte ji na plakátu ve vchodu nebo v pozvánce od výboru."].waitForExistence(timeout: 5))
        snimek("02-adresa-nenalezena")
        XCUIDevice.shared.appearance = .dark
        snimek("03-vyber-domu-tmavy")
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
        XCUIDevice.shared.appearance = .dark
        snimek("05-web-domu-tmavy")
        XCUIDevice.shared.appearance = .light

        app.webViews.firstMatch.press(forDuration: 0.1)
        let nastaveni = app.webViews.buttons["Nastavení"].firstMatch
        if nastaveni.exists, nastaveni.isHittable {
            nastaveni.tap()
            let zmenit = app.webViews.buttons.matching(NSPredicate(format: "label BEGINSWITH 'Změnit dům'")).firstMatch
            XCTAssertTrue(zmenit.waitForExistence(timeout: 10))
            snimek("06-nastaveni-zmenit-dum")
            zmenit.tap()
        } else {
            app.webViews.firstMatch.twoFingerPress()
        }
        let volba = app.buttons["Změnit dům"].firstMatch
        XCTAssertTrue(app.buttons["Úvodní stránka domu"].waitForExistence(timeout: 10))
        snimek("07-nabidka")
        app.sheets.buttons["Změnit dům"].firstMatch.exists ? app.sheets.buttons["Změnit dům"].firstMatch.tap() : volba.tap()
        XCTAssertTrue(app.staticTexts["Změnit dům"].waitForExistence(timeout: 10))
        XCTAssertTrue(app.staticTexts["Teď máte otevřený web Ukázkový dům."].exists)
        snimek("08-zmena-domu")
        app.buttons["Zavřít"].tap()
        XCTAssertTrue(app.webViews.links.firstMatch.waitForExistence(timeout: 10))
    }

    func testBezSignalu() throws {
        let app = spust(["-testDum", "https://127.0.0.1:9"])   // port, na kterém nic neběží
        XCTAssertTrue(app.buttons["Zkusit znovu"].waitForExistence(timeout: 60))
        XCTAssertTrue(app.buttons["Změnit dům"].exists)
        snimek("09-bez-signalu")
        try pristupnost(app)
        app.buttons["Zkusit znovu"].tap()
        XCTAssertTrue(app.buttons["Zkusit znovu"].waitForExistence(timeout: 60))
        XCUIDevice.shared.appearance = .dark
        snimek("10-bez-signalu-tmavy")
    }

    func testCteckaBezFotoaparatu() throws {
        let app = spust(["-testSmazat", "1"])
        app.buttons["Naskenovat QR kód z plakátu"].tap()
        let povolit = XCUIApplication(bundleIdentifier: "com.apple.springboard").alerts.buttons.element(boundBy: 1)
        if povolit.waitForExistence(timeout: 10) { povolit.tap() }
        XCTAssertTrue(app.buttons["Napsat adresu"].waitForExistence(timeout: 10), "simulátor nemá fotoaparát")
        snimek("11-ctecka-bez-fotoaparatu")
        app.buttons["Napsat adresu"].tap()
        XCTAssertTrue(app.textFields["adresa"].waitForExistence(timeout: 5))
    }
}

private extension XCUIElement {
    /// Podržení dvěma prsty; XCTest ho přímo neumí, nejbližší je klepnutí dvěma prsty, proto se na iPadu použije tlačítko v patičce.
    func twoFingerPress() {
        let b = buttons["Změnit dům v aplikaci"].firstMatch
        for _ in 0..<12 where !b.isHittable { swipeUp(velocity: .fast) }
        b.tap()
    }
}
