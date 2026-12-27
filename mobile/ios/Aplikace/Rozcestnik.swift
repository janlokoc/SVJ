import SafariServices
import UIKit

/// Co je na obrazovce: výběr domu, nebo web domu. Sem vedou i odkazy z e-mailů, klepnutí na upozornění a zástupce na ikoně.
@MainActor
final class Rozcestnik {
    static let shared = Rozcestnik()
    private weak var okno: UIWindow?
    private var cekajici: (URL, Bool)?
    private(set) var web: WebViewController?

    func pripoj(_ w: UIWindow) {
        okno = w
        if let dum = Ulozeno.shared.dum {
            let url = cekajici.map(\.0).flatMap { dum.obsahuje($0) && Navigace.smiZvenci($0) ? $0 : nil }
            if url != nil { cekajici = nil }
            ukaz(dum, url: url)
        } else {
            ukazVyber()
        }
        if let (url, u) = cekajici {
            cekajici = nil
            otevri(url, zUpozorneni: u)
        }
    }

    func ukaz(_ dum: Dum, url: URL? = nil) {
        Ulozeno.shared.dum = dum
        let v = WebViewController(dum: dum, zacatek: url ?? dum.adresa("/"))
        web = v
        zmenKoren(v)
    }

    /// Přihlášení na webu služby předalo člověka na jeho dům: rozdělaná obrazovka pokračuje jako web domu.
    func prevezmi(_ v: WebViewController, dum: Dum) {
        opust(novy: dum)
        Ulozeno.shared.dum = dum
        web = v
        v.navigationController?.setViewControllers([], animated: false)
        zmenKoren(v)
    }

    private func ukazVyber() {
        web = nil
        zmenKoren(UINavigationController(rootViewController: VyberDomuViewController(zpet: false)))
    }

    private func zmenKoren(_ v: UIViewController) {
        guard let w = okno else { return }
        w.rootViewController?.dismiss(animated: false)
        w.rootViewController = v
    }

    func zastupce(_ z: UIApplicationShortcutItem) {
        if z.type == "cz.spolecnyweb.app.zmenit-dum" { zmenitDum() }
    }

    /// Výběr se otevře nad webem domu: zavřením se člověk vrátí tam, kde byl.
    func zmenitDum() {
        guard let web else { return }
        let n = UINavigationController(rootViewController: VyberDomuViewController(zpet: true))
        n.modalPresentationStyle = .fullScreen
        if web.presentedViewController != nil {
            web.dismiss(animated: false) { web.present(n, animated: true) }
        } else {
            web.present(n, animated: true)
        }
    }

    func vybrano(_ dum: Dum, url: URL?) {
        let url = url.flatMap { Navigace.smiZvenci($0) ? $0 : nil }
        opust(novy: dum)
        ukaz(dum, url: url)
    }

    /// Předchozí dům zůstává uložený, přihlášený a dál posílá upozornění; jen už není na obrazovce.
    private func opust(novy: Dum) {
        if let stary = Ulozeno.shared.dum, stary.url != novy.url { Upozorneni.shared.zmenaDomu() }
    }

    func otevri(_ url: URL, zUpozorneni: Bool) {
        guard okno != nil else { cekajici = (url, zUpozorneni); return }
        guard url.scheme?.lowercased() == "https", Navigace.smiZvenci(url) else { return }
        let dum = Ulozeno.shared.dum
        if let dum, dum.obsahuje(url) { naStranku(dum, url); return }
        // Upozornění a odkazy z ostatních uložených domů: rovnou se přepne, člověk na ně klepl sám.
        if let jiny = Ulozeno.shared.domy.first(where: { $0.obsahuje(url) }) { vybrano(jiny, url: url); return }
        Task {
            // Dům mohl mezitím dostat vlastní doménu: služba řekne, na jaké adrese je teď.
            for stary in Ulozeno.shared.domy {
                guard case .success(let ted) = await HledaniDomu().najdi(stary.url.absoluteString), ted.url != stary.url, ted.obsahuje(url) else { continue }
                let vybrany = stary.url == Ulozeno.shared.dum?.url
                Ulozeno.shared.presun(stary, na: ted)
                if vybrany { self.naStranku(ted, url) } else { self.vybrano(ted, url: url) }
                return
            }
            guard Navigace.duveryhodna(url, dum: dum) else { return }
            guard case .success(let novy) = await HledaniDomu().najdi(Navigace.dotaz(url)) else {
                if !zUpozorneni { self.nahore?.present(SFSafariViewController(url: url), animated: true) }
                return
            }
            let cil = Navigace.prenes(url, na: novy)
            guard let dum, dum.url != novy.url else { self.naStranku(novy, cil); return }
            if Ulozeno.shared.domy.contains(where: { $0.url == novy.url }) { self.vybrano(novy, url: cil); return }
            let a = UIAlertController(title: "Odkaz patří jinému domu", message: "Teď máte v aplikaci \(dum.nazev). Přejít na web \(novy.nazev)?", preferredStyle: .alert)
            a.addAction(UIAlertAction(title: "Přejít", style: .default) { _ in self.vybrano(novy, url: cil) })
            a.addAction(UIAlertAction(title: "Zůstat", style: .cancel))
            self.nahore?.present(a, animated: true)
        }
    }

    /// Otevře stránku a zavře, co je nad webem (náhled souboru, okno Safari, výběr domu), aby byla vidět.
    private func naStranku(_ dum: Dum, _ url: URL) {
        guard let web, web.dum?.url == dum.url else { ukaz(dum, url: url); return }
        web.dismiss(animated: false)
        web.nacti(url)
    }

    private var nahore: UIViewController? {
        var v = okno?.rootViewController
        while let p = v?.presentedViewController { v = p }
        return v
    }
}
