import Foundation

/// Ověření adresy webu u služby: POST {služba}/aplikace/najit, pole q → {name, url}, nebo 404.
struct HledaniDomu {
    enum Chyba: Error, Equatable {
        case nenalezen(String?), mnohoPokusu(String?), spojeni, odpoved

        /// Text posílá web ({"error": …}); vlastní znění je jen pro případ, že chybí.
        var text: String {
            switch self {
            case .nenalezen(let t): return t ?? "Web s touto adresou jsme nenašli. Zkontrolujte ji na plakátu ve vchodu nebo v pozvánce od výboru."
            case .mnohoPokusu(let t): return t ?? "Příliš mnoho pokusů. Zkuste to prosím znovu za 15 minut."
            case .spojeni: return "Nepodařilo se připojit. Zkontrolujte připojení k internetu a zkuste to znovu."
            case .odpoved: return "Ověření adresy teď nefunguje. Zkuste to prosím později."
            }
        }
    }

    var sluzba: URL = Nastaveni.sluzba
    var session: URLSession = HledaniDomu.vychoziSession

    private static let vychoziSession: URLSession = {
        let c = URLSessionConfiguration.ephemeral
        c.timeoutIntervalForRequest = 15
        return URLSession(configuration: c, delegate: BezPresmerovani(), delegateQueue: nil)
    }()

    func pozadavek(_ q: String) -> URLRequest {
        var r = URLRequest(url: URL(string: sluzba.absoluteString + "/aplikace/najit") ?? sluzba)
        r.httpMethod = "POST"
        r.setValue("application/x-www-form-urlencoded; charset=utf-8", forHTTPHeaderField: "Content-Type")
        r.setValue("application/json", forHTTPHeaderField: "Accept")
        r.setValue(Nastaveni.userAgent, forHTTPHeaderField: "User-Agent")
        r.httpBody = Data(("q=" + Self.zakoduj(q)).utf8)
        return r
    }

    func najdi(_ q: String) async -> Result<Dum, Chyba> {
        if let nahrada = Nastaveni.proTest("nahradaNajit") {   // testy obrazovky bez sítě: „nazev|adresa“, nebo „404“
            let p = nahrada.split(separator: "|").map(String.init)
            guard p.count == 2, let d = Dum(nazev: p[0], adresa: p[1]) else { return .failure(.nenalezen(nil)) }
            return .success(d)
        }
        do {
            let (data, odpoved) = try await session.data(for: pozadavek(q))
            return Self.vyhodnot((odpoved as? HTTPURLResponse)?.statusCode ?? 0, data)
        } catch {
            return .failure(.spojeni)
        }
    }

    static func vyhodnot(_ stav: Int, _ data: Data) -> Result<Dum, Chyba> {
        struct Odpoved: Decodable { let name: String; let url: String }
        switch stav {
        case 200:
            guard let o = try? JSONDecoder().decode(Odpoved.self, from: data), let d = Dum(nazev: o.name, adresa: o.url) else { return .failure(.odpoved) }
            return .success(d)
        case 404: return .failure(.nenalezen(chyba(data)))
        case 429: return .failure(.mnohoPokusu(chyba(data)))
        default: return .failure(.odpoved)
        }
    }

    private static func chyba(_ data: Data) -> String? {
        struct Odpoved: Decodable { let error: String }
        guard let t = try? JSONDecoder().decode(Odpoved.self, from: data).error, !t.isEmpty, t.count <= 300 else { return nil }
        return t
    }

    static func zakoduj(_ s: String) -> String {
        s.addingPercentEncoding(withAllowedCharacters: CharacterSet(charactersIn: "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-._~")) ?? ""
    }
}

/// Odpověď smí přijít jen přímo od služby.
private final class BezPresmerovani: NSObject, URLSessionTaskDelegate {
    func urlSession(_ session: URLSession, task: URLSessionTask, willPerformHTTPRedirection response: HTTPURLResponse, newRequest request: URLRequest,
                    completionHandler: @escaping (URLRequest?) -> Void) {
        completionHandler(nil)
    }
}
