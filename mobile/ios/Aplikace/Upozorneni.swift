import UIKit
import UserNotifications

/// Upozornění do telefonu: souhlas, token od Applu a jeho zápis na web domu (POST {dům}/push/aplikace, odhlášení /push/aplikace/odhlasit).
/// Zapsaný může být telefon u více domů najednou; stav na obrazovce patří vždy tomu, který je otevřený.
@MainActor
final class Upozorneni {
    static let shared = Upozorneni()
    enum Stav: String { case zapnuto, vypnuto, zakazano }

    private(set) var token: String?
    private var ulozeno: Ulozeno { .shared }
    /// Stránka domu, na které je člověk přihlášený; po příchodu tokenu se do ní zapíše.
    private weak var web: WebViewController?
    private var ucet = 0
    private var zapisuji = false
    private var znovu = false
    private var vyzadano = false
    /// Co je zapsané na serveru (dům, účet, token). Jen do ukončení aplikace a do odhlášení: server si zařízení drží u přihlášení.
    private var zapsanoJako: String?

    nonisolated static func hex(_ d: Data) -> String { d.map { String(format: "%02x", $0) }.joined() }

    nonisolated static func adresa(_ obsah: [AnyHashable: Any]) -> URL? {
        (obsah["url"] as? String).flatMap { URL(string: $0) }
    }

    /// Název zařízení pro seznam v části Můj účet (jen druh, ne jméno, které si člověk telefonu dal).
    func pole(_ token: String) -> [String: String] {
        ["platform": "ios", "token": token, "device": UIDevice.current.model + " · aplikace"]
    }

    // MARK: Stránka webu

    func stranka(_ web: WebViewController, dum: Dum, ucet: Int, umi: Bool) async {
        guard ucet > 0, umi else {
            if ucet == 0 { self.web = nil; self.ucet = 0; zapsanoJako = nil }
            return
        }
        self.web = web
        self.ucet = ucet
        switch await UNUserNotificationCenter.current().notificationSettings().authorizationStatus {
        case .denied: await web.stavUpozorneni(.zakazano)
        case .notDetermined:
            await web.stavUpozorneni(.vypnuto)
            if !ulozeno.bylDotaz(dum) { dotaz(web, dum) }
        default:
            await zapis()
        }
    }

    /// Vlastní otázka před systémovou: vysvětlí, co bude chodit. Ptá se jednou za dům.
    private func dotaz(_ web: WebViewController, _ dum: Dum) {
        guard web.presentedViewController == nil, web.viewIfLoaded?.window != nil else { return }
        ulozeno.setBylDotaz(dum)
        let a = UIAlertController(title: "Dávat Vám vědět, co je v domě nového?",
                                  message: "Na displej přijdou zprávy od výboru, třeba odstávka vody nebo nové hlasování. Vypnout je můžete kdykoli v Nastavení na webu domu.", preferredStyle: .alert)
        a.addAction(UIAlertAction(title: "Teď ne", style: .cancel))
        let ano = UIAlertAction(title: "Zapnout", style: .default) { _ in Task { await self.zapni(web) } }
        a.addAction(ano)
        a.preferredAction = ano
        web.present(a, animated: true)
    }

    /// Přepínač na webu.
    func prepni(_ web: WebViewController, zapnout: Bool) async {
        guard let dum = web.dum else { return }
        if zapnout { await zapni(web); return }
        if let token {
            guard await web.posli(dum.adresa("/push/aplikace/odhlasit"), pole(token)) == 200 else { await web.stavUpozorneni(.zapnuto); return }
        }
        ulozeno.setZbyvaOdebrat(dum, token == nil)
        ulozeno.setVypnuto(dum, true)
        zapsanoJako = nil
        await web.zapsano(nil)
        await web.stavUpozorneni(.vypnuto)
    }

    private func zapni(_ web: WebViewController) async {
        guard let dum = web.dum else { return }
        let c = UNUserNotificationCenter.current()
        if await c.notificationSettings().authorizationStatus == .denied {
            await web.stavUpozorneni(.zakazano)
            if let u = URL(string: UIApplication.openNotificationSettingsURLString) { await UIApplication.shared.open(u) }
            return
        }
        guard (try? await c.requestAuthorization(options: [.alert, .badge, .sound])) == true else { await web.stavUpozorneni(.zakazano); return }
        ulozeno.setVypnuto(dum, false)
        ulozeno.setZbyvaOdebrat(dum, false)
        self.web = web
        vyzadano = true
        await zapis()
    }

    // MARK: Token

    func prisel(token d: Data) {
        token = Self.hex(d)
        ulozeno.token = token
        Task { await zapis() }
    }

    func selhalo() {
        Task { await neslo() }
    }

    /// Zapnutí selhalo. Hlásí se jen tomu, kdo si o ně právě řekl; tichý zápis při otevření aplikace se zkusí příště.
    private func neslo() async {
        guard vyzadano else { return }
        await web?.stavUpozorneni(.vypnuto)
        web?.hlaska("Upozornění se nepodařilo zapnout", "Zkontrolujte připojení k internetu a zkuste to prosím znovu.")
        vyzadano = false
    }

    private func zapis() async {
        guard let web, let dum = web.dum, ucet > 0 else { return }
        let vypnuto = ulozeno.vypnuto(dum)
        if vypnuto, !ulozeno.zbyvaOdebrat(dum) { await web.stavUpozorneni(.vypnuto); return }
        guard let token else { UIApplication.shared.registerForRemoteNotifications(); return }
        guard !zapisuji else { znovu = true; return }
        let klic = "\(dum.url.absoluteString)|\(ucet)|\(token)"
        if vypnuto || zapsanoJako != klic {
            zapisuji = true
            let stav = await web.posli(dum.adresa(vypnuto ? "/push/aplikace/odhlasit" : "/push/aplikace"), pole(token))
            zapisuji = false
            if stav == 200 { if vypnuto { ulozeno.setZbyvaOdebrat(dum, false) } else { zapsanoJako = klic } }
            // Během zápisu se otevřela jiná stránka nebo se přepínač změnil: rozhoduje nový stav.
            if znovu { znovu = false; await zapis(); return }
            guard stav == 200 else { await neslo(); return }
        }
        if vypnuto { await web.stavUpozorneni(.vypnuto); return }
        await web.zapsano((dum.adresa("/push/aplikace/odhlasit"), pole(token)))
        await web.stavUpozorneni(.zapnuto)
        vyzadano = false
    }

    func odhlaseno() {
        zapsanoJako = nil
        ucet = 0
        web = nil
        cislo(0)
    }

    /// Přepnutí na jiný dům: zápis u předchozího zůstává, číslo na ikoně srovná nová stránka.
    func zmenaDomu() {
        zapsanoJako = nil
        ucet = 0
        web = nil
    }

    /// Dům odebraný ze seznamu přestane do telefonu posílat. Přihlášení k němu není potřeba, stačí token. Vrací false, když web neodpověděl.
    func odeberTelefon(_ dum: Dum) async -> Bool {
        guard let token = token ?? ulozeno.token else { return true }
        let r = Self.odebrani(dum, token: token)
        guard let (_, o) = try? await URLSession(configuration: .ephemeral).data(for: r), let stav = (o as? HTTPURLResponse)?.statusCode else { return false }
        return stav == 200 || stav == 404 || stav == 410   // web domu už neexistuje
    }

    nonisolated static func odebrani(_ dum: Dum, token: String) -> URLRequest {
        var r = URLRequest(url: dum.adresa("/push/aplikace/odebrat"), timeoutInterval: 15)
        r.httpMethod = "POST"
        r.setValue("application/x-www-form-urlencoded; charset=utf-8", forHTTPHeaderField: "Content-Type")
        r.setValue(Nastaveni.userAgent, forHTTPHeaderField: "User-Agent")
        r.httpBody = Data("token=\(token)".utf8)
        return r
    }

    func cislo(_ n: Int) {
        UNUserNotificationCenter.current().setBadgeCount(max(0, n))
    }
}
