import Foundation

/// Web jednoho domu: buď {zkratka}.spolecnyweb.cz, vlastní doména, nebo (staging) cesta /{zkratka} na webu služby.
struct Dum: Codable, Equatable {
    let nazev: String
    /// Adresa bez lomítka na konci.
    let url: URL

    init?(nazev: String, adresa: String) {
        guard var c = URLComponents(string: adresa.trimmingCharacters(in: .whitespacesAndNewlines)),
              c.scheme?.lowercased() == "https", let host = c.host, !host.isEmpty, c.user == nil, c.password == nil else { return nil }
        c.scheme = "https"
        c.host = host.lowercased()
        c.query = nil
        c.fragment = nil
        while c.path.hasSuffix("/") { c.path.removeLast() }
        guard let url = c.url else { return nil }
        self.url = url
        let n = nazev.trimmingCharacters(in: .whitespacesAndNewlines)
        self.nazev = n.isEmpty ? host.lowercased() : n
    }

    func adresa(_ cesta: String) -> URL {
        URL(string: url.absoluteString + cesta) ?? url
    }

    /// Patří adresa k tomuto webu? (stejný protokol, hostitel, port a začátek cesty)
    func obsahuje(_ u: URL) -> Bool { cesta(u) != nil }

    /// Cesta uvnitř webu domu („/“, „/prihlaseni“), nebo nil, když adresa patří jinam.
    func cesta(_ u: URL) -> String? {
        guard u.scheme?.lowercased() == "https", u.host?.lowercased() == url.host, (u.port ?? 443) == (url.port ?? 443),
              u.user == nil, u.password == nil else { return nil }
        let zaklad = url.path, p = u.path.isEmpty ? "/" : u.path
        if zaklad.isEmpty { return p }
        if p == zaklad { return "/" }
        return p.hasPrefix(zaklad + "/") ? String(p.dropFirst(zaklad.count)) : nil
    }
}

/// Uložený dům a stav upozornění v telefonu. Hesla ani obsah webu tu nejsou.
final class Ulozeno {
    static let shared = Ulozeno()
    private let d: UserDefaults
    init(_ d: UserDefaults = .standard) { self.d = d }

    var dum: Dum? {
        get { d.data(forKey: "dum").flatMap { try? JSONDecoder().decode(Dum.self, from: $0) } }
        set { d.set(newValue.flatMap { try? JSONEncoder().encode($0) }, forKey: "dum") }
    }

    func bylDotaz(_ dum: Dum) -> Bool { d.bool(forKey: "upozorneni.dotaz." + dum.url.absoluteString) }
    func setBylDotaz(_ dum: Dum) { d.set(true, forKey: "upozorneni.dotaz." + dum.url.absoluteString) }

    func vypnuto(_ dum: Dum) -> Bool { d.bool(forKey: "upozorneni.vypnuto." + dum.url.absoluteString) }
    /// Vypnuto dřív, než přišel token od Applu: na serveru zbývá telefon odebrat.
    func zbyvaOdebrat(_ dum: Dum) -> Bool { d.bool(forKey: "upozorneni.odebrat." + dum.url.absoluteString) }
    func setZbyvaOdebrat(_ dum: Dum, _ ano: Bool) { d.set(ano, forKey: "upozorneni.odebrat." + dum.url.absoluteString) }

    func setVypnuto(_ dum: Dum, _ ano: Bool) { d.set(ano, forKey: "upozorneni.vypnuto." + dum.url.absoluteString) }
}
