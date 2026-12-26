import UIKit
import UserNotifications

/// Upozornění do telefonu: souhlas, token od Applu a jeho zápis na web domu (POST {dům}/push/aplikace, odhlášení /push/aplikace/odhlasit).
@MainActor
final class Upozorneni {
    static let shared = Upozorneni()
    enum Stav: String { case zapnuto, vypnuto, zakaz, chyba }

    private(set) var token: String?
    private var ulozeno: Ulozeno { .shared }
    /// Stránka domu, na které je člověk přihlášený; po příchodu tokenu se do ní zapíše.
    private weak var web: WebViewController?
    private var ucet = 0
    private var zapisuji = false

    nonisolated static func hex(_ d: Data) -> String { d.map { String(format: "%02x", $0) }.joined() }

    nonisolated static func adresa(_ obsah: [AnyHashable: Any]) -> URL? {
        (obsah["url"] as? String).flatMap { URL(string: $0) }
    }

    func pole(_ token: String) -> [String: String] {
        ["platform": "ios", "token": token, "device": ulozeno.zarizeni]
    }

    // MARK: Stránka webu

    func stranka(_ web: WebViewController, dum: Dum, ucet: Int, umi: Bool) async {
        guard ucet > 0, umi else {
            if ucet == 0 { self.web = nil; self.ucet = 0 }
            return
        }
        self.web = web
        self.ucet = ucet
        switch await UNUserNotificationCenter.current().notificationSettings().authorizationStatus {
        case .denied: await web.stavUpozorneni(.zakaz)
        case .notDetermined:
            await web.stavUpozorneni(.vypnuto)
            if !ulozeno.bylDotaz(dum) { dotaz(web, dum) }
        default:
            if ulozeno.vypnuto(dum) { await web.stavUpozorneni(.vypnuto) } else { await zapis() }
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
        ulozeno.setVypnuto(dum, true)
        ulozeno.smazZapis()
        await web.zapsano(nil)
        await web.stavUpozorneni(.vypnuto)
    }

    private func zapni(_ web: WebViewController) async {
        guard let dum = web.dum else { return }
        let c = UNUserNotificationCenter.current()
        if await c.notificationSettings().authorizationStatus == .denied {
            if let u = URL(string: UIApplication.openNotificationSettingsURLString) { await UIApplication.shared.open(u) }
            return
        }
        guard (try? await c.requestAuthorization(options: [.alert, .badge, .sound])) == true else { await web.stavUpozorneni(.zakaz); return }
        ulozeno.setVypnuto(dum, false)
        self.web = web
        await zapis()
    }

    // MARK: Token

    func prisel(token d: Data) {
        token = Self.hex(d)
        Task { await zapis() }
    }

    func selhalo() {
        Task { await web?.stavUpozorneni(.chyba) }
    }

    private func zapis() async {
        guard let web, let dum = web.dum, ucet > 0 else { return }
        guard let token else { UIApplication.shared.registerForRemoteNotifications(); return }
        let kdo = ucet
        if !ulozeno.jeZapsano(dum, ucet: kdo, token: token) {
            guard !zapisuji else { return }
            zapisuji = true
            let stav = await web.posli(dum.adresa("/push/aplikace"), pole(token))
            zapisuji = false
            guard stav == 200 else { await web.stavUpozorneni(.chyba); return }
            ulozeno.setZapsano(dum, ucet: kdo, token: token)
        }
        await web.zapsano((dum.adresa("/push/aplikace/odhlasit"), pole(token)))
        await web.stavUpozorneni(.zapnuto)
    }

    func odhlaseno() {
        ulozeno.smazZapis()
        ucet = 0
        web = nil
        cislo(0)
    }

    /// Změna domu: starý dům se odebere ještě v jeho stránce, pokud je tam člověk přihlášený.
    func odeberZ(_ web: WebViewController, dum: Dum) async {
        let prihlaseny = ucet > 0
        odhlaseno()
        guard let token, prihlaseny else { return }
        _ = await web.posli(dum.adresa("/push/aplikace/odhlasit"), pole(token))
    }

    func cislo(_ n: Int) {
        UNUserNotificationCenter.current().setBadgeCount(max(0, n))
    }
}
