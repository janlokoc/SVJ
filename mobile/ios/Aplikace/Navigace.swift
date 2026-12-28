import Foundation

/// Kam patří adresa, na kterou se klepne nebo na kterou web přesměruje. Čistá logika bez obrazovky, aby šla testovat.
enum Navigace {
    enum Rozhodnuti: Equatable {
        case web                 // zůstat v aplikaci
        case opravit(URL)        // http na důvěryhodném webu → https
        case prohlizec(URL)      // cizí web → okno Safari uvnitř aplikace
        case system(URL)         // telefon, e-mail, SMS, odběr kalendáře
        case prihlaseni(Poskytovatel)   // Google a Apple mimo WebView
        case neniVAplikaci       // jiní poskytovatelé, propojení účtu, ověření u banky
        case zmenitDum           // odkaz „Změnit dům“ na webu (spolecnyweb://zmenit-dum)
        case zakaz
    }

    /// Důvěryhodné jsou jen služba, *.spolecnyweb.cz a uložený dům, vždy přes https.
    static func duveryhodna(_ url: URL, dum: Dum?) -> Bool {
        guard url.scheme?.lowercased() == "https", url.user == nil, url.password == nil, let host = url.host?.lowercased() else { return false }
        if let d = dum?.url, host == d.host, (url.port ?? 443) == (d.port ?? 443) { return true }
        guard (url.port ?? 443) == 443 else { return false }
        return host == Nastaveni.domena || host.hasSuffix("." + Nastaveni.domena) || host == Nastaveni.sluzba.host
    }

    static func rozhodni(_ url: URL, hlavniRam: Bool, dum: Dum?) -> Rozhodnuti {
        let schema = url.scheme?.lowercased() ?? ""
        if ["tel", "mailto", "sms", "webcal"].contains(schema) { return .system(url) }
        if schema == Nastaveni.schema { return hlavniRam && url.host == "zmenit-dum" ? .zmenitDum : .zakaz }
        guard ["http", "https"].contains(schema) else {
            // blob: a data: jen v rámech stránky; stažení souboru z blob: řeší obrazovka dřív, než se zeptá sem.
            return schema == "about" || (!hlavniRam && ["blob", "data"].contains(schema)) ? .web : .zakaz
        }
        if !hlavniRam { return .web }
        if schema == "http" {
            var c = URLComponents(url: url, resolvingAgainstBaseURL: false)
            c?.scheme = "https"
            if c?.port == 80 { c?.port = nil }
            if let https = c?.url, duveryhodna(https, dum: dum) { return .opravit(https) }
            return .prohlizec(url)
        }
        guard duveryhodna(url, dum: dum) else { return .prohlizec(url) }
        if let cesta = dum?.cesta(url) {
            if let p = Poskytovatel.allCases.first(where: { cesta == "/prihlaseni/sso/" + $0.rawValue }) { return .prihlaseni(p) }
            // Návrat od banky nebo poskytovatele by přišel do okna Safari, kde člověk na webu domu přihlášený není.
            if cesta.range(of: "^/(prihlaseni/sso/(microsoft|facebook)|muj-ucet/sso/[a-z]+/propojit|hlasovani/bankid/[0-9]+)$", options: .regularExpression) != nil {
                return .neniVAplikaci
            }
        }
        return .web
    }

    /// Po přihlášení na webu služby přijde jednorázový odkaz {dům}/prihlaseni/predani/{token}. Vrací adresu webu domu.
    static func domZPredani(_ url: URL) -> URL? {
        guard url.scheme?.lowercased() == "https", url.host != nil,
              let r = url.path.range(of: "/prihlaseni/predani/[a-f0-9]{64}$", options: .regularExpression),
              var c = URLComponents(url: url, resolvingAgainstBaseURL: false) else { return nil }
        c.path = String(url.path[..<r.lowerBound])
        c.query = nil
        c.fragment = nil
        return c.url
    }

    /// Jednorázový vstup po přihlášení si aplikace sestavuje sama. Zvenčí (odkaz, QR kód, upozornění) ho neotevře nikdy:
    /// podstrčený odkaz by člověka přihlásil pod cizím účtem.
    static func smiZvenci(_ url: URL) -> Bool {
        url.path.range(of: "/prihlaseni/(sso/vstup|predani)(/|$)", options: .regularExpression) == nil
    }

    /// Tatáž stránka na adrese, kterou web domu má teď: plakát nebo zpráva mohly vzniknout, než dům dostal vlastní doménu.
    static func prenes(_ url: URL, na dum: Dum) -> URL {
        if dum.obsahuje(url) { return url }
        var casti = url.path.split(separator: "/").map(String.init)
        if url.host?.lowercased() == Nastaveni.sluzba.host, !casti.isEmpty { casti.removeFirst() }   // web jako složka na webu služby
        var c = URLComponents(url: dum.url, resolvingAgainstBaseURL: false)
        c?.path = dum.url.path + "/" + casti.joined(separator: "/")
        c?.percentEncodedQuery = URLComponents(url: url, resolvingAgainstBaseURL: false)?.percentEncodedQuery
        return c?.url ?? dum.adresa("/")
    }

    /// Obsah QR kódu z plakátu nebo vývěsky: jen webová adresa.
    static func zQR(_ text: String) -> URL? {
        guard var c = URLComponents(string: text.trimmingCharacters(in: .whitespacesAndNewlines)),
              let s = c.scheme?.lowercased(), ["http", "https"].contains(s), let h = c.host, h.contains("."), c.user == nil, c.password == nil else { return nil }
        c.scheme = "https"
        return c.url
    }

    /// Dotaz pro /aplikace/najit: hostitel a první část cesty. Zbytek adresy (třeba kód pozvánky) se neposílá.
    static func dotaz(_ url: URL) -> String {
        let prvni = url.path.split(separator: "/").first.map(String.init) ?? ""
        return "https://" + (url.host ?? "").lowercased() + (prvni.isEmpty ? "" : "/" + prvni)
    }
}
