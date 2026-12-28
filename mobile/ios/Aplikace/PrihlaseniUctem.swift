import AuthenticationServices
import CryptoKit
import UIKit

/// Přihlášení přes cizí účet, které aplikace umí. Který z nich dům nabízí, rozhoduje web (sso_available).
enum Poskytovatel: String, CaseIterable, Equatable {
    case google, apple
    var nazev: String { self == .google ? "Google" : "Apple" }
}

/// Google přihlášení uvnitř WebView odmítá a Apple se z něj vrací na cizí adresu, proto obě proběhnou v systémovém okně
/// (ASWebAuthenticationSession). Zpět se vrátí jednorázový
/// token, který platí jen s verifierem uloženým v této aplikaci (S256) – token zachycený někým jiným tak nestačí.
enum PredaniPrihlaseni {
    static func b64url(_ d: Data) -> String {
        d.base64EncodedString().replacingOccurrences(of: "+", with: "-").replacingOccurrences(of: "/", with: "_").replacingOccurrences(of: "=", with: "")
    }

    static func novyVerifier() -> String? {
        var b = [UInt8](repeating: 0, count: 32)
        return SecRandomCopyBytes(kSecRandomDefault, b.count, &b) == errSecSuccess ? b64url(Data(b)) : nil
    }

    static func challenge(_ verifier: String) -> String {
        b64url(Data(SHA256.hash(data: Data(verifier.utf8))))
    }

    /// {dům}/prihlaseni/sso/{poskytovatel}?aplikace=ios&challenge=…
    static func zacatek(_ dum: Dum, _ p: Poskytovatel, verifier: String) -> URL {
        dum.adresa("/prihlaseni/sso/" + p.rawValue + "?aplikace=ios&challenge=" + challenge(verifier))
    }

    /// spolecnyweb://prihlaseni?dum=…&token=… → token. Dům musí být ten, na kterém přihlášení začalo.
    static func token(_ navrat: URL, dum: Dum) -> String? {
        guard navrat.scheme?.lowercased() == Nastaveni.schema, navrat.host == "prihlaseni",
              let p = URLComponents(url: navrat, resolvingAgainstBaseURL: false)?.queryItems,
              let d = p.first(where: { $0.name == "dum" })?.value, Dum(nazev: "", adresa: d)?.url == dum.url,
              let t = p.first(where: { $0.name == "token" })?.value, t.range(of: "^[a-f0-9]{64}$", options: .regularExpression) != nil else { return nil }
        return t
    }

    /// {dům}/prihlaseni/sso/vstup/{token}?verifier=…
    static func vstup(_ dum: Dum, token: String, verifier: String) -> URL {
        dum.adresa("/prihlaseni/sso/vstup/" + token + "?verifier=" + verifier)
    }
}

@MainActor
final class PrihlaseniUctem: NSObject, ASWebAuthenticationPresentationContextProviding {
    private var session: ASWebAuthenticationSession?
    private weak var okno: UIWindow?

    /// Výsledek: adresa vstupu na web domu, nil = uživatel okno zavřel. Chyba = text pro uživatele.
    func spust(_ dum: Dum, _ p: Poskytovatel, okno: UIWindow?, hotovo: @escaping @MainActor (Result<URL?, HlaskaChyba>) -> Void) {
        guard session == nil else { return }
        guard let verifier = PredaniPrihlaseni.novyVerifier() else {
            hotovo(.failure(HlaskaChyba("Přihlášení se nepodařilo připravit. Zkuste to prosím znovu.")))
            return
        }
        self.okno = okno
        let s = ASWebAuthenticationSession(url: PredaniPrihlaseni.zacatek(dum, p, verifier: verifier), callbackURLScheme: Nastaveni.schema) { [weak self] navrat, chyba in
            Task { @MainActor in
                self?.session = nil
                if let navrat, let token = PredaniPrihlaseni.token(navrat, dum: dum) {
                    hotovo(.success(PredaniPrihlaseni.vstup(dum, token: token, verifier: verifier)))
                } else if (chyba as? ASWebAuthenticationSessionError)?.code == .canceledLogin {
                    hotovo(.success(nil))
                } else {
                    hotovo(.failure(HlaskaChyba("Přihlášení přes \(p.nazev) se nepodařilo. Zkuste to znovu, nebo se přihlaste e-mailem a heslem.")))
                }
            }
        }
        s.presentationContextProvider = self
        session = s
        if !s.start() {
            session = nil
            hotovo(.failure(HlaskaChyba("Okno pro přihlášení se nepodařilo otevřít.")))
        }
    }

    func presentationAnchor(for session: ASWebAuthenticationSession) -> ASPresentationAnchor {
        okno ?? ASPresentationAnchor()
    }
}

struct HlaskaChyba: Error {
    let text: String
    init(_ text: String) { self.text = text }
}
