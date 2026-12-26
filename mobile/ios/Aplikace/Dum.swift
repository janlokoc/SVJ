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

    /// Náhodné označení zařízení: podle něj server nahradí starší token téhož telefonu. Není to identifikátor od Applu.
    var zarizeni: String {
        if let z = d.string(forKey: "zarizeni") { return z }
        let z = UUID().uuidString.lowercased()
        d.set(z, forKey: "zarizeni")
        return z
    }

    func bylDotaz(_ dum: Dum) -> Bool { d.bool(forKey: "upozorneni.dotaz." + dum.url.absoluteString) }
    func setBylDotaz(_ dum: Dum) { d.set(true, forKey: "upozorneni.dotaz." + dum.url.absoluteString) }

    func vypnuto(_ dum: Dum) -> Bool { d.bool(forKey: "upozorneni.vypnuto." + dum.url.absoluteString) }
    func setVypnuto(_ dum: Dum, _ ano: Bool) { d.set(ano, forKey: "upozorneni.vypnuto." + dum.url.absoluteString) }

    /// Co a kdy je zapsané na serveru (dům, účet, token), aby se totéž neposílalo při každé stránce.
    private struct Zapis: Codable { let klic: String; let kdy: Date }
    private static func klic(_ dum: Dum, _ ucet: Int, _ token: String) -> String { "\(dum.url.absoluteString)|\(ucet)|\(token)" }

    func jeZapsano(_ dum: Dum, ucet: Int, token: String, ted: Date = Date()) -> Bool {
        guard let data = d.data(forKey: "upozorneni.zapis"), let z = try? JSONDecoder().decode(Zapis.self, from: data) else { return false }
        return z.klic == Self.klic(dum, ucet, token) && ted.timeIntervalSince(z.kdy) < 86_400
    }
    func setZapsano(_ dum: Dum, ucet: Int, token: String, ted: Date = Date()) {
        d.set(try? JSONEncoder().encode(Zapis(klic: Self.klic(dum, ucet, token), kdy: ted)), forKey: "upozorneni.zapis")
    }
    func smazZapis() { d.removeObject(forKey: "upozorneni.zapis") }
}
