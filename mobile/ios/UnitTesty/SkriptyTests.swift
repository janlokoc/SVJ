import WebKit
import XCTest
@testable import SpolecnyWeb

/// Skripty vložené do stránky zkoušené ve skutečném WKWebView nad stejnými prvky, jaké má web (app/views/_app_nav.php). Síť se nevolá.
@MainActor
final class SkriptyTests: XCTestCase, WKScriptMessageHandler, WKNavigationDelegate {
    private var zpravy: [[String: Any]] = []
    private var web: WKWebView!
    private var nacteno: XCTestExpectation?

    private let stranka = """
    <!doctype html><html lang="cs"><head><title>Dům</title></head><body data-ceka="3" data-uid="7">
    <button id="sw" type="button" data-push-obal>Upozornění</button>
    <form id="ven" method="post" action="/odhlaseni"><input type="hidden" name="_csrf" value="tok-2"><button type="submit">Odhlásit se</button></form>
    <footer></footer></body></html>
    """

    func userContentController(_ c: WKUserContentController, didReceive message: WKScriptMessage) {
        if let o = message.body as? [String: Any] { zpravy.append(o) }
        if let t = message.body as? String { zpravy.append(["typ": message.name, "text": t]) }
    }
    func webView(_ webView: WKWebView, didFinish navigation: WKNavigation!) { nacteno?.fulfill() }

    override func setUp() async throws {
        zpravy = []
        let k = Skripty.konfigurace(self)
        k.websiteDataStore = .nonPersistent()
        web = WKWebView(frame: CGRect(x: 0, y: 0, width: 390, height: 800), configuration: k)
        web.navigationDelegate = self
        let e = expectation(description: "načteno")
        nacteno = e
        web.loadHTMLString(stranka, baseURL: URL(string: "https://www.dum.example/"))
        await fulfillment(of: [e], timeout: 30)
        // Náhrada serveru: zapisuje si volání a odpovídá {"ok":true}.
        _ = try await oddelene("""
          window.volani = [];
          window.fetch = async (u, o) => { window.volani.push([u, o.method, Object.fromEntries(o.body.entries())]); return { ok: !window.chyba, status: window.chyba || 200, json: async () => ({ ok: true }) }; };
          HTMLFormElement.prototype.submit = function () { window.volani.push(['odeslano', this.id]); };
          return true;
        """)
    }

    private func oddelene(_ js: String, _ a: [String: Any] = [:]) async throws -> Any? {
        try await web.callAsyncJavaScript(js, arguments: a, in: nil, contentWorld: Skripty.svet)
    }
    private func vStrance(_ js: String) async throws -> Any? {
        try await web.callAsyncJavaScript(js, arguments: [:], in: nil, contentWorld: .page)
    }
    private func pockej(_ typ: String) async -> [String: Any]? {
        for _ in 0..<100 {
            if let z = zpravy.last(where: { $0["typ"] as? String == typ }) { return z }
            try? await Task.sleep(nanoseconds: 50_000_000)
        }
        return nil
    }

    func testWebPoznaAplikaci() async throws {
        let standalone = try await vStrance("return navigator.standalone === true;") as? Bool
        XCTAssertEqual(standalone, true)
        let ua = try await vStrance("return navigator.userAgent;") as? String
        XCTAssertTrue(ua?.hasSuffix(" SpolecnyWebApp/1.0 (ios)") ?? false, ua ?? "")
        // Totéž, podle čeho assets/passkey.js pozná, že otisk prstu nabídnout nejde – a nesmí přitom skončit chybou.
        let passkey = try await vStrance("return !!(window.PublicKeyCredential && navigator.credentials) || !!(window.PublicKeyCredential && window.PublicKeyCredential.isConditionalMediationAvailable);") as? Bool
        XCTAssertEqual(passkey, false)
        let most = try await vStrance("return !!(window.webkit && window.webkit.messageHandlers && window.webkit.messageHandlers.svj) || !!window.svjPosli;") as? Bool
        XCTAssertEqual(most, false, "stránka nesmí volat aplikaci přímo")
    }

    func testZpravaOStrance() async throws {
        let z = await pockej("stranka")
        XCTAssertEqual((z?["ceka"] as? NSNumber)?.intValue, 3)
        XCTAssertEqual((z?["ucet"] as? NSNumber)?.intValue, 7)
        XCTAssertEqual((z?["upozorneni"] as? NSNumber)?.boolValue, true)
    }

    func testZapisTokenuPosleFormularSCsrf() async throws {
        let stav = try await oddelene("return await window.svjPosli(adresa, pole);", ["adresa": "https://www.dum.example/push/aplikace", "pole": ["platform": "ios", "token": "aabb", "device": "zarizeni-1"]])
        XCTAssertEqual((stav as? NSNumber)?.intValue, 200)
        let v = try await oddelene("return window.volani[0];") as? [Any]
        XCTAssertEqual(v?[0] as? String, "https://www.dum.example/push/aplikace")
        XCTAssertEqual(v?[1] as? String, "POST")
        XCTAssertEqual(v?[2] as? [String: String], ["_csrf": "tok-2", "ajax": "1", "platform": "ios", "token": "aabb", "device": "zarizeni-1"])
        // Bez přihlášení nebo s neplatným formulářem vrátí server po přesměrování HTML se stavem 200 – to není úspěch.
        let html = try await oddelene("window.fetch = async () => ({ ok: true, status: 200, json: async () => { throw new SyntaxError('html'); } }); return await window.svjPosli('x', {});")
        XCTAssertEqual((html as? NSNumber)?.intValue, 0)
        let chyba = try await oddelene("window.fetch = async () => ({ ok: false, status: 402 }); return await window.svjPosli('x', {});")
        XCTAssertEqual((chyba as? NSNumber)?.intValue, 402)
    }

    /// Totéž, co dělá přepínač v assets/app.js: pošle „zapnout“ a výsledek dostane událostí window „upozorneni“.
    func testPrepinacOvladaAplikaci() async throws {
        _ = try await vStrance("window.addEventListener('upozorneni', (e) => { window.stav = e.detail; }); window.webkit.messageHandlers.upozorneni.postMessage('zapnout'); return true;")
        let z = await pockej("upozorneni")
        XCTAssertEqual(z?["text"] as? String, "zapnout")
        let v = WebViewController(dum: Dum(nazev: "", adresa: "https://www.dum.example")!, zacatek: URL(string: "https://www.dum.example/")!)
        let e = expectation(description: "načteno")
        nacteno = e
        v.web.navigationDelegate = self
        v.web.loadHTMLString(stranka, baseURL: URL(string: "https://www.dum.example/"))
        await fulfillment(of: [e], timeout: 30)
        // Aplikace po otevření stránky hlásí skutečný stav sama a může přijít kdykoli mezi tím, proto se sbírají všechny události.
        let posluchac = "window.stavy = []; window.addEventListener('upozorneni', (e) => { window.stavy.push(e.detail); }); return true;"
        _ = try await v.web.callAsyncJavaScript(posluchac, arguments: [:], in: nil, contentWorld: .page)
        await v.stavUpozorneni(.zakazano)
        let stavy = try await v.web.callAsyncJavaScript("return window.stavy;", arguments: [:], in: nil, contentWorld: .page) as? [String]
        XCTAssertTrue(stavy?.contains("zakazano") ?? false, "\(stavy ?? [])")
    }

    func testOdhlaseniNejdrivOdebereTelefon() async throws {
        _ = try await oddelene("window.svjZapsano = { adresa: 'https://www.dum.example/push/aplikace/odhlasit', pole: { platform: 'ios', token: 'aabb', device: 'z' } }; return true;")
        _ = try await vStrance("document.querySelector('#ven button').click(); return true;")
        let z = await pockej("odhlaseno")
        XCTAssertNotNil(z)
        let v = try await oddelene("return window.volani.map((x) => x[0]);") as? [String]
        XCTAssertEqual(v, ["https://www.dum.example/push/aplikace/odhlasit", "odeslano"])
    }

    func testTisk() async throws {
        _ = try await vStrance("window.print(); return true;")
        let t = await pockej("tisk")
        XCTAssertNotNil(t)
    }
}
