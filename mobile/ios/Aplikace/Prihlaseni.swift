import UIKit
import WebKit

/// Web drží přihlášení v cookie bez data konce; WebView ji zahodí, jakmile systém aplikaci na pozadí ukončí (běžně během minut).
/// Při odchodu z aplikace se jí proto dá konec za 12 hodin. Délku přihlášení dál určuje server (nečinnost a nejvýš 12 hodin).
@MainActor
enum Prihlaseni {
    static let cookie = "svj_session"
    static let platnost: TimeInterval = 43_200

    static func uchovej() {
        var uloha = UIBackgroundTaskIdentifier.invalid
        let konec = {
            guard uloha != .invalid else { return }
            UIApplication.shared.endBackgroundTask(uloha)
            uloha = .invalid
        }
        uloha = UIApplication.shared.beginBackgroundTask { konec() }
        let uloziste = WKWebsiteDataStore.default().httpCookieStore
        let domy = Ulozeno.shared.domy
        Task { @MainActor in
            for c in await uloziste.allCookies() {
                if let nova = trvala(c, domy: domy) { await uloziste.setCookie(nova) }
            }
            konec()
        }
    }

    static func trvala(_ c: HTTPCookie, domy: [Dum], ted: Date = Date()) -> HTTPCookie? {
        guard c.name == cookie, c.isSessionOnly, c.isSecure,
              let u = URL(string: "https://" + (c.domain.hasPrefix(".") ? String(c.domain.dropFirst()) : c.domain)), Navigace.duveryhodna(u, dum: nil) || domy.contains(where: { Navigace.duveryhodna(u, dum: $0) }) else { return nil }
        var p: [HTTPCookiePropertyKey: Any] = [.name: c.name, .value: c.value, .domain: c.domain, .path: c.path, .secure: "TRUE",
                                              .expires: ted.addingTimeInterval(platnost)]
        if c.isHTTPOnly { p[HTTPCookiePropertyKey("HttpOnly")] = "TRUE" }
        if let s = c.sameSitePolicy { p[.sameSitePolicy] = s }
        return HTTPCookie(properties: p)
    }
}
