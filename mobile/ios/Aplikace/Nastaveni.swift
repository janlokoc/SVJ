import Foundation

/// Pevné údaje aplikace. Adresa služby se zadává při sestavení (SVJ_SLUZBA_HOST v project.yml).
enum Nastaveni {
    /// Doména, pod kterou běží weby domů i web služby.
    static let domena = "spolecnyweb.cz"
    /// Přípona User-Agentu: web podle ní pozná aplikaci (app_shell() v app/ext/app_shell_lib.php). Neměnit.
    static let userAgent = "SpolecnyWebApp/1.0 (ios)"
    /// Schéma návratu z přihlášení účtem Google nebo Apple.
    static let schema = "spolecnyweb"

    static let sluzba: URL = {
        let host = (Bundle.main.object(forInfoDictionaryKey: "SVJSluzbaHost") as? String) ?? ""
        return URL(string: "https://" + (host.isEmpty ? domena : host)) ?? URL(string: "https://spolecnyweb.cz")!
    }()

    static func sluzba(_ cesta: String) -> URL {
        URL(string: sluzba.absoluteString + cesta) ?? sluzba
    }

    /// Založení webu pro dům, který ho nemá. aplikace=1: stránky registrace bez ceníku a edic (signup_from_app() na webu).
    static var registrace: URL { proTest("nahradaRegistrace").flatMap(URL.init(string:)) ?? sluzba("/registrace?aplikace=1") }

    /// Hodnota pro testy z příkazové řádky (-klic hodnota). V ostrém sestavení vždy nil.
    static func proTest(_ klic: String) -> String? {
        #if DEBUG
        return UserDefaults.standard.string(forKey: klic)
        #else
        return nil
        #endif
    }
}
