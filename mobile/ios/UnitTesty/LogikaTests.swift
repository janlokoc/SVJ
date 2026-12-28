import WebKit
import XCTest
@testable import SpolecnyWeb

final class LogikaTests: XCTestCase {
    private let zkratka = Dum(nazev: "Ukázkový dům", adresa: "https://demo.spolecnyweb.cz/")!
    private let vlastni = Dum(nazev: "Dům", adresa: "https://www.dum.example")!
    private let vCeste = Dum(nazev: "Dům", adresa: "https://staging.spolecnyweb.cz/demo/")!
    private let token = String(repeating: "ab12", count: 16)

    private func u(_ s: String) -> URL { URL(string: s)! }

    // MARK: Dům

    func testDumPrijmeJenHttps() {
        XCTAssertNil(Dum(nazev: "x", adresa: "http://demo.spolecnyweb.cz"))
        XCTAssertNil(Dum(nazev: "x", adresa: "https://nekdo:heslo@demo.spolecnyweb.cz"))
        XCTAssertNil(Dum(nazev: "x", adresa: "javascript:alert(1)"))
        XCTAssertNil(Dum(nazev: "x", adresa: ""))
        XCTAssertEqual(zkratka.url.absoluteString, "https://demo.spolecnyweb.cz")
        XCTAssertEqual(Dum(nazev: " ", adresa: "https://Demo.spolecnyweb.cz/?a=1#b")?.nazev, "demo.spolecnyweb.cz")
    }

    func testCestaUvnitrDomu() {
        XCTAssertEqual(zkratka.cesta(u("https://demo.spolecnyweb.cz")), "/")
        XCTAssertEqual(zkratka.cesta(u("https://demo.spolecnyweb.cz/hlasovani?id=1")), "/hlasovani")
        XCTAssertNil(zkratka.cesta(u("https://jiny.spolecnyweb.cz/")))
        XCTAssertNil(zkratka.cesta(u("https://demo.spolecnyweb.cz:8443/")))
        XCTAssertEqual(vCeste.cesta(u("https://staging.spolecnyweb.cz/demo")), "/")
        XCTAssertEqual(vCeste.cesta(u("https://staging.spolecnyweb.cz/demo/prihlaseni")), "/prihlaseni")
        XCTAssertNil(vCeste.cesta(u("https://staging.spolecnyweb.cz/demolice/")))
        XCTAssertNil(vCeste.cesta(u("https://staging.spolecnyweb.cz/")))
    }

    func testUlozeni() {
        let d = UserDefaults(suiteName: "testy")!
        d.removePersistentDomain(forName: "testy")
        let z = Ulozeno(d)
        XCTAssertNil(z.dum)
        z.dum = vlastni
        XCTAssertEqual(z.dum, vlastni)
        XCTAssertFalse(z.vypnuto(vlastni))
        z.setVypnuto(vlastni, true)
        z.setBylDotaz(vlastni)
        XCTAssertTrue(z.vypnuto(vlastni) && z.bylDotaz(vlastni))
        XCTAssertFalse(z.vypnuto(zkratka) || z.bylDotaz(zkratka), "každý dům zvlášť")
        z.dum = nil
        XCTAssertNil(z.dum)
    }

    func testVicDomu() throws {
        let d = UserDefaults(suiteName: "testy-domy")!
        d.removePersistentDomain(forName: "testy-domy")
        let z = Ulozeno(d)
        XCTAssertEqual(z.domy, [])
        z.dum = zkratka
        z.dum = vlastni
        XCTAssertEqual(z.domy, [zkratka, vlastni])
        let prejmenovany = try XCTUnwrap(Dum(nazev: "Nový název", adresa: "https://demo.spolecnyweb.cz"))
        z.dum = prejmenovany
        XCTAssertEqual(z.domy, [prejmenovany, vlastni], "tentýž web jen jednou, s novým názvem")
        z.odeber(prejmenovany)
        XCTAssertEqual(z.domy.count, 2, "vybraný dům odebrat nejde")
        z.odeber(vlastni)
        XCTAssertEqual(z.domy, [prejmenovany])
        z.setVypnuto(prejmenovany, true)
        z.presun(prejmenovany, na: vlastni)
        XCTAssertEqual(z.domy, [vlastni])
        XCTAssertEqual(z.dum, vlastni)
        XCTAssertTrue(z.vypnuto(vlastni), "vypnutá upozornění zůstanou vypnutá i na nové adrese")
        z.dum = nil
        XCTAssertEqual(z.domy, [])
    }

    func testOdebraniTelefonuBezPrihlaseni() {
        let r = Upozorneni.odebrani(vCeste, token: token)
        XCTAssertEqual(r.url?.absoluteString, "https://staging.spolecnyweb.cz/demo/push/aplikace/odebrat")
        XCTAssertEqual(r.httpMethod, "POST")
        XCTAssertEqual(r.httpBody, Data("token=\(token)".utf8))
    }

    // MARK: Důvěryhodné adresy

    func testDuveryhodne() {
        for a in ["https://spolecnyweb.cz/", "https://demo.spolecnyweb.cz/x", "https://WWW.DUM.example/"] {
            XCTAssertTrue(Navigace.duveryhodna(u(a), dum: vlastni), a)
        }
        for a in ["http://demo.spolecnyweb.cz/", "https://spolecnyweb.cz.example/", "https://zlyspolecnyweb.cz/", "https://dum.example/", "https://demo.spolecnyweb.cz:444/",
                  "https://demo.spolecnyweb.cz@example.com/", "https://x@demo.spolecnyweb.cz/", "spolecnyweb://prihlaseni"] {
            XCTAssertFalse(Navigace.duveryhodna(u(a), dum: vlastni), a)
        }
        XCTAssertFalse(Navigace.duveryhodna(u("https://www.dum.example/"), dum: nil))
    }

    func testRozhodnuti() {
        func r(_ a: String, _ ram: Bool = true, _ d: Dum? = nil) -> Navigace.Rozhodnuti { Navigace.rozhodni(u(a), hlavniRam: ram, dum: d ?? vlastni) }
        XCTAssertEqual(r("https://www.dum.example/dokumenty"), .web)
        XCTAssertEqual(r("https://spolecnyweb.cz/prihlaseni"), .web)
        XCTAssertEqual(r("http://www.dum.example/a?b=1"), .opravit(u("https://www.dum.example/a?b=1")))
        XCTAssertEqual(r("https://example.com/"), .prohlizec(u("https://example.com/")))
        XCTAssertEqual(r("http://example.com/"), .prohlizec(u("http://example.com/")))
        XCTAssertEqual(r("https://example.com/", false), .web)
        XCTAssertEqual(r("tel:+420123456789"), .system(u("tel:+420123456789")))
        XCTAssertEqual(r("mailto:vybor@example.com"), .system(u("mailto:vybor@example.com")))
        for z in ["javascript:alert(1)", "file:///etc/passwd", "spolecnyweb://prihlaseni?token=x", "data:text/html,x", "itms-apps://x"] { XCTAssertEqual(r(z), .zakaz, z) }
        XCTAssertEqual(r("about:blank"), .web)
        XCTAssertEqual(r("webcal://www.dum.example/kalendar.ics"), .system(u("webcal://www.dum.example/kalendar.ics")))
        XCTAssertEqual(r("https://www.dum.example/hlasovani/bankid/12"), .neniVAplikaci)
        XCTAssertEqual(r("spolecnyweb://zmenit-dum"), .zmenitDum)
        XCTAssertEqual(r("spolecnyweb://zmenit-dum", false), .zakaz)
        XCTAssertEqual(r("https://www.dum.example/prihlaseni/sso/google"), .prihlaseni(.google))
        XCTAssertEqual(r("https://staging.spolecnyweb.cz/demo/prihlaseni/sso/google", true, vCeste), .prihlaseni(.google))
        XCTAssertEqual(r("https://www.dum.example/prihlaseni/sso/vstup/" + token), .web)
        XCTAssertEqual(r("https://www.dum.example/prihlaseni/sso/apple"), .prihlaseni(.apple))
        XCTAssertEqual(r("https://www.dum.example/prihlaseni/sso/applex"), .web)
        XCTAssertEqual(r("https://www.dum.example/prihlaseni/sso/microsoft"), .neniVAplikaci)
        XCTAssertEqual(r("https://www.dum.example/muj-ucet/sso/google/propojit"), .neniVAplikaci)
        XCTAssertEqual(r("https://www.dum.example/muj-ucet/sso/google/odpojit"), .web)
    }

    func testPredaniPrihlaseni() {
        XCTAssertEqual(Navigace.domZPredani(u("https://www.dum.example/prihlaseni/predani/" + token))?.absoluteString, "https://www.dum.example")
        XCTAssertEqual(Navigace.domZPredani(u("https://staging.spolecnyweb.cz/demo/prihlaseni/predani/" + token))?.absoluteString, "https://staging.spolecnyweb.cz/demo")
        XCTAssertNil(Navigace.domZPredani(u("https://www.dum.example/prihlaseni/predani/kratky")))
        XCTAssertNil(Navigace.domZPredani(u("http://www.dum.example/prihlaseni/predani/" + token)))
    }

    // MARK: QR a hledání

    func testQR() {
        XCTAssertEqual(Navigace.zQR(" https://demo.spolecnyweb.cz/pripojit/abc \n"), u("https://demo.spolecnyweb.cz/pripojit/abc"))
        XCTAssertEqual(Navigace.zQR("http://demo.spolecnyweb.cz/")?.scheme, "https")
        for t in ["SPD*1.0*ACC:CZ00", "WIFI:S:doma;;", "ahoj", "mailto:a@example.com", "https://x:y@example.com/", ""] { XCTAssertNil(Navigace.zQR(t), t) }
    }

    /// Kód ze stránky Aplikace do telefonu obsahuje jen úvodní adresu webu domu. Celá cesta: kód → dotaz → odpověď služby → otevřená adresa.
    func testUvodniAdresaZQRVybereDum() async throws {
        let c = URLSessionConfiguration.ephemeral
        c.protocolClasses = [NahradniServer.self]
        let hledani = HledaniDomu(sluzba: u("https://spolecnyweb.cz"), session: URLSession(configuration: c))
        for (kod, dum) in [("https://demo.spolecnyweb.cz/", zkratka), ("https://demo.spolecnyweb.cz", zkratka), ("https://www.dum.example/", vlastni)] {
            let odkaz = try XCTUnwrap(Navigace.zQR(kod))
            let q = Navigace.dotaz(odkaz)
            XCTAssertEqual(q, dum.url.absoluteString, "posílá se adresa domu bez lomítka")
            let telo = try JSONEncoder().encode(["name": dum.nazev, "url": dum.url.absoluteString + "/"])
            NahradniServer.odpoved = { _ in (200, telo) }
            let nalezeny = try await hledani.najdi(q).get()
            XCTAssertEqual(nalezeny, dum)
            XCTAssertEqual(nalezeny.cesta(Navigace.prenes(odkaz, na: nalezeny)), "/")
        }
        // Dům mezitím dostal vlastní doménu: kód se starou adresou otevře úvod na nové.
        XCTAssertEqual(Navigace.prenes(u("https://demo.spolecnyweb.cz/"), na: vlastni), u("https://www.dum.example/"))
    }

    func testStaryPlakatVedeNaNovouDomenu() {
        XCTAssertEqual(Navigace.prenes(u("https://demo.spolecnyweb.cz/pripojit/kod?a=1"), na: vlastni), u("https://www.dum.example/pripojit/kod?a=1"))
        XCTAssertEqual(Navigace.prenes(u("https://www.dum.example/pripojit/kod"), na: vlastni), u("https://www.dum.example/pripojit/kod"))
        XCTAssertEqual(Navigace.prenes(u("https://spolecnyweb.cz/demo/pripojit/kod"), na: vlastni), u("https://www.dum.example/pripojit/kod"), "web jako složka na webu služby")
        XCTAssertEqual(Navigace.prenes(u("https://demo.spolecnyweb.cz"), na: vlastni), u("https://www.dum.example/"))
    }

    func testDialogBezKlepnutiDostaneOdpoved() {
        let e = expectation(description: "odpověď")
        var o: OdpovedDialogu<Bool>? = OdpovedDialogu(jinak: false) { v in XCTAssertFalse(v); e.fulfill() }
        XCTAssertNotNil(o)
        o = nil
        wait(for: [e], timeout: 5)
    }

    func testDotazNeposilaKodPozvanky() {
        XCTAssertEqual(Navigace.dotaz(u("https://Demo.spolecnyweb.cz/pripojit/tajny-kod?x=1")), "https://demo.spolecnyweb.cz/pripojit")
        XCTAssertEqual(Navigace.dotaz(u("https://staging.spolecnyweb.cz/demo/vyveska")), "https://staging.spolecnyweb.cz/demo")
        XCTAssertEqual(Navigace.dotaz(u("https://www.dum.example")), "https://www.dum.example")
    }

    func testPozadavekNajit() {
        let r = HledaniDomu(sluzba: u("https://spolecnyweb.cz")).pozadavek("demo & dům=1")
        XCTAssertEqual(r.url?.absoluteString, "https://spolecnyweb.cz/aplikace/najit")
        XCTAssertEqual(r.httpMethod, "POST")
        XCTAssertEqual(r.httpBody.flatMap { String(data: $0, encoding: .utf8) }, "q=demo%20%26%20d%C5%AFm%3D1")
        XCTAssertTrue(r.value(forHTTPHeaderField: "User-Agent")?.hasSuffix("SpolecnyWebApp/1.0 (ios)") ?? false)
    }

    func testOdpovedNajit() {
        func v(_ stav: Int, _ t: String) -> Result<Dum, HledaniDomu.Chyba> { HledaniDomu.vyhodnot(stav, Data(t.utf8)) }
        XCTAssertEqual(v(200, #"{"name":"Ukázkový dům","url":"https://demo.spolecnyweb.cz"}"#), .success(zkratka))
        XCTAssertEqual(v(200, #"{"name":"Dům","url":"http://www.dum.example"}"#), .failure(.odpoved), "jen https")
        XCTAssertEqual(v(200, "<html>"), .failure(.odpoved))
        XCTAssertEqual(v(404, #"{"error":"Nenašli jsme."}"#), .failure(.nenalezen("Nenašli jsme.")))
        XCTAssertEqual(v(429, #"{"error":"Moc pokusů."}"#), .failure(.mnohoPokusu("Moc pokusů.")))
        XCTAssertEqual(HledaniDomu.Chyba.mnohoPokusu("Moc pokusů.").text, "Moc pokusů.")
        XCTAssertEqual(v(404, ""), .failure(.nenalezen(nil)))
        XCTAssertFalse(HledaniDomu.Chyba.nenalezen(nil).text.isEmpty)
        XCTAssertEqual(v(302, ""), .failure(.odpoved))
    }

    func testNajitPresNahradniServer() async {
        NahradniServer.odpoved = { r in
            XCTAssertEqual(r.url?.path, "/aplikace/najit")
            return (200, Data(#"{"name":"Dům","url":"https://www.dum.example/"}"#.utf8))
        }
        let c = URLSessionConfiguration.ephemeral
        c.protocolClasses = [NahradniServer.self]
        let r = await HledaniDomu(sluzba: u("https://spolecnyweb.cz"), session: URLSession(configuration: c)).najdi("dum")
        XCTAssertEqual(r, .success(vlastni))
    }

    // MARK: Google a Apple

    func testPKCE() throws {
        // Vzor z RFC 7636, příloha B.
        XCTAssertEqual(PredaniPrihlaseni.challenge("dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk"), "E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM")
        let v = try XCTUnwrap(PredaniPrihlaseni.novyVerifier())
        XCTAssertNotNil(v.range(of: "^[A-Za-z0-9_-]{43}$", options: .regularExpression))
        XCTAssertNotEqual(v, PredaniPrihlaseni.novyVerifier())
    }

    func testAdresyPrihlaseni() {
        let v = "dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk"
        XCTAssertEqual(PredaniPrihlaseni.zacatek(vCeste, .google, verifier: v).absoluteString,
                       "https://staging.spolecnyweb.cz/demo/prihlaseni/sso/google?aplikace=ios&challenge=E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM")
        XCTAssertEqual(PredaniPrihlaseni.zacatek(vlastni, .apple, verifier: v).absoluteString,
                       "https://www.dum.example/prihlaseni/sso/apple?aplikace=ios&challenge=E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM")
        XCTAssertEqual(PredaniPrihlaseni.vstup(vlastni, token: token, verifier: v).absoluteString, "https://www.dum.example/prihlaseni/sso/vstup/\(token)?verifier=\(v)")
        let ok = "spolecnyweb://prihlaseni?dum=https%3A%2F%2Fstaging.spolecnyweb.cz%2Fdemo&token="
        XCTAssertEqual(PredaniPrihlaseni.token(u(ok + token), dum: vCeste), token)
        XCTAssertNil(PredaniPrihlaseni.token(u(ok + token), dum: zkratka), "token pro jiný dům")
        for s in [ok + "../../x", "spolecnyweb://prihlaseni?token=" + token, "spolecnyweb://prihlaseni?dum=https%3A%2F%2Fstaging.spolecnyweb.cz%2Fdemo&chyba=1",
                  "spolecnyweb://jinam?dum=https%3A%2F%2Fstaging.spolecnyweb.cz%2Fdemo&token=" + token, "https://prihlaseni?dum=https%3A%2F%2Fstaging.spolecnyweb.cz%2Fdemo&token=" + token] {
            XCTAssertNil(PredaniPrihlaseni.token(u(s), dum: vCeste), s)
        }
    }

    func testPodstrceneVstupyZvenci() {
        XCTAssertFalse(Navigace.smiZvenci(u("https://www.dum.example/prihlaseni/sso/vstup/\(token)?verifier=x")))
        XCTAssertFalse(Navigace.smiZvenci(u("https://staging.spolecnyweb.cz/demo/prihlaseni/predani/" + token)))
        XCTAssertTrue(Navigace.smiZvenci(u("https://www.dum.example/prihlaseni/odkaz/" + token)))
        XCTAssertTrue(Navigace.smiZvenci(u("https://www.dum.example/pripojit/kod")))
    }

    // MARK: Upozornění, soubory, přihlášení

    func testUpozorneni() {
        XCTAssertEqual(Upozorneni.hex(Data([0, 10, 255])), "000aff")
        XCTAssertEqual(Upozorneni.adresa(["aps": [:], "url": "https://demo.spolecnyweb.cz/aktuality"]), u("https://demo.spolecnyweb.cz/aktuality"))
        XCTAssertNil(Upozorneni.adresa(["aps": [:]]))
    }

    @MainActor func testNazevSouboru() {
        XCTAssertEqual(WebViewController.nazevSouboru("../../Zápis ze schůze.pdf"), "-..-Zápis ze schůze.pdf")
        XCTAssertEqual(WebViewController.nazevSouboru("..."), "soubor")
        XCTAssertFalse(WebViewController.nazevSouboru("a/b\\c.pdf").contains("/"))
    }

    @MainActor func testPrihlaseniPrezijeUkonceniAplikace() throws {
        func c(_ jmeno: String, _ domena: String, konec: Date? = nil) -> HTTPCookie {
            var p: [HTTPCookiePropertyKey: Any] = [.name: jmeno, .value: "abc", .domain: domena, .path: "/", .secure: "TRUE", HTTPCookiePropertyKey("HttpOnly"): "TRUE"]
            if let konec { p[.expires] = konec }
            return HTTPCookie(properties: p)!
        }
        let ted = Date(timeIntervalSince1970: 1_800_000_000)
        let n = try XCTUnwrap(Prihlaseni.trvala(c("svj_session", "demo.spolecnyweb.cz"), domy: [], ted: ted))
        XCTAssertEqual(n.expiresDate, ted.addingTimeInterval(43_200))
        XCTAssertTrue(n.isHTTPOnly)
        XCTAssertTrue(n.isSecure)
        XCTAssertEqual(n.value, "abc")
        XCTAssertNil(Prihlaseni.trvala(c("jina", "demo.spolecnyweb.cz"), domy: []))
        XCTAssertNil(Prihlaseni.trvala(c("svj_session", "example.com"), domy: []))
        XCTAssertNil(Prihlaseni.trvala(c("svj_session", "demo.spolecnyweb.cz", konec: .distantFuture), domy: []))
        XCTAssertNil(Prihlaseni.trvala(c("svj_session", "www.dum.example"), domy: [zkratka]))
        XCTAssertNotNil(Prihlaseni.trvala(c("svj_session", "www.dum.example"), domy: [zkratka, vlastni]), "přihlášení drží ve všech uložených domech")
    }

    func testBalicek() throws {
        let b = Bundle.main
        XCTAssertEqual(b.bundleIdentifier, "cz.spolecnyweb.app")
        XCTAssertEqual(b.object(forInfoDictionaryKey: "CFBundleDisplayName") as? String, "Společný WEB")
        XCTAssertEqual(Nastaveni.sluzba.absoluteString, "https://spolecnyweb.cz")
        XCTAssertEqual(Nastaveni.registrace.absoluteString, "https://spolecnyweb.cz/registrace?aplikace=1")
        XCTAssertNotNil(b.url(forResource: "PrivacyInfo", withExtension: "xcprivacy"))
        for k in ["NSCameraUsageDescription", "NSMicrophoneUsageDescription", "NSPhotoLibraryAddUsageDescription"] { XCTAssertNotNil(b.object(forInfoDictionaryKey: k), k) }
        XCTAssertNotNil(UIColor(named: "Hlavni"))
    }
}

final class NahradniServer: URLProtocol {
    nonisolated(unsafe) static var odpoved: ((URLRequest) -> (Int, Data))?
    override class func canInit(with request: URLRequest) -> Bool { true }
    override class func canonicalRequest(for request: URLRequest) -> URLRequest { request }
    override func startLoading() {
        let (stav, data) = Self.odpoved?(request) ?? (500, Data())
        client?.urlProtocol(self, didReceive: HTTPURLResponse(url: request.url!, statusCode: stav, httpVersion: nil, headerFields: nil)!, cacheStoragePolicy: .notAllowed)
        client?.urlProtocol(self, didLoad: data)
        client?.urlProtocolDidFinishLoading(self)
    }
    override func stopLoading() {}
}
