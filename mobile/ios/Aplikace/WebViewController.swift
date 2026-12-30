import Network
import QuickLook
import SafariServices
import UIKit
import WebKit

/// Web domu. Tatáž obrazovka slouží i pro přihlášení na webu služby (dum == nil) a pro nové okno otevřené webem (jeOkno).
final class WebViewController: UIViewController {
    private(set) var dum: Dum?
    private(set) var web: WKWebView!
    private let jeOkno: Bool
    private let zacatek: URL?
    private let ucet = PrihlaseniUctem()
    private var stahovani: [ObjectIdentifier: URL] = [:]
    private var nahledy: [URL] = []
    private var bezSignalu: BezSignaluView?
    private var posledni: URLRequest?
    private var sit: NWPathMonitor?
    private var byloBezSite = false
    private var sledovani: NSKeyValueObservation?
    private let cekani = CekaniView()

    init(dum: Dum?, zacatek: URL) {
        self.dum = dum
        self.zacatek = zacatek
        jeOkno = false
        super.init(nibName: nil, bundle: nil)
        web = WKWebView(frame: .zero, configuration: Skripty.konfigurace(self))
    }

    /// Nové okno (window.open, target=_blank). Nastavení dodá WebKit, skripty jsou v něm už vložené.
    init(okno k: WKWebViewConfiguration, dum: Dum?) {
        self.dum = dum
        zacatek = nil
        jeOkno = true
        super.init(nibName: nil, bundle: nil)
        web = WKWebView(frame: .zero, configuration: k)
    }

    @available(*, unavailable) required init?(coder: NSCoder) { fatalError("Jen z kódu") }

    deinit { sit?.cancel() }

    override func viewDidLoad() {
        super.viewDidLoad()
        view.backgroundColor = .pozadi
        web.navigationDelegate = self
        web.uiDelegate = self
        web.allowsBackForwardNavigationGestures = true
        web.isOpaque = false
        web.backgroundColor = .pozadi
        #if DEBUG
        web.isInspectable = true
        #endif
        web.translatesAutoresizingMaskIntoConstraints = false
        cekani.translatesAutoresizingMaskIntoConstraints = false
        view.addSubview(web)
        view.addSubview(cekani)
        // Pod lištou s názvem (výběr domu, nové okno) začíná web až pod ní, jinak přes celou obrazovku; bezpečné okraje řeší web.
        NSLayoutConstraint.activate([
            web.topAnchor.constraint(equalTo: view.topAnchor), web.bottomAnchor.constraint(equalTo: view.bottomAnchor),
            web.leadingAnchor.constraint(equalTo: view.leadingAnchor), web.trailingAnchor.constraint(equalTo: view.trailingAnchor),
            cekani.centerXAnchor.constraint(equalTo: view.centerXAnchor), cekani.centerYAnchor.constraint(equalTo: view.centerYAnchor)
        ])
        sledovani = web.observe(\.themeColor) { [weak self] _, _ in
            Task { @MainActor in self?.setNeedsStatusBarAppearanceUpdate() }
        }
        if jeOkno {
            navigationItem.leftBarButtonItem = UIBarButtonItem(title: "Zavřít", primaryAction: UIAction { [weak self] _ in self?.dismiss(animated: true) })
        } else {
            let g = UILongPressGestureRecognizer(target: self, action: #selector(podrzeno))
            g.numberOfTouchesRequired = 2
            g.delegate = self
            web.addGestureRecognizer(g)
            if dum == nil { title = "Přihlášení" }
        }
        if let zacatek { cekani.startAnimating(); nacti(zacatek) }
    }

    override var preferredStatusBarStyle: UIStatusBarStyle {
        guard bezSignalu == nil, let c = web.themeColor else { return .default }
        return c.jeTmava ? .lightContent : .darkContent
    }

    func nacti(_ url: URL) {
        guard Navigace.duveryhodna(url, dum: dum) else { return }
        zavriBezSignalu()
        web.load(URLRequest(url: url))
    }

    // MARK: Změna domu

    @objc private func podrzeno(_ g: UIGestureRecognizer) {
        if g.state == .began { nabidka() }
    }

    func nabidka() {
        guard presentedViewController == nil else { return }
        let a = UIAlertController(title: dum?.nazev, message: nil, preferredStyle: .actionSheet)
        if let dum {
            a.addAction(UIAlertAction(title: "Úvodní stránka domu", style: .default) { [weak self] _ in self?.nacti(dum.adresa("/")) })
            a.addAction(UIAlertAction(title: "Změnit dům", style: .default) { _ in Rozcestnik.shared.zmenitDum() })
        } else {
            a.addAction(UIAlertAction(title: "Zpět na výběr domu", style: .default) { [weak self] _ in self?.navigationController?.popViewController(animated: true) })
        }
        a.addAction(UIAlertAction(title: "Zrušit", style: .cancel))
        a.popoverPresentationController?.sourceView = view
        a.popoverPresentationController?.sourceRect = CGRect(x: view.bounds.midX, y: view.bounds.midY, width: 1, height: 1)
        a.popoverPresentationController?.permittedArrowDirections = []
        present(a, animated: true)
    }

    // MARK: Volání do stránky

    /// Odešle formulář z otevřené stránky (platí její přihlášení i token _csrf). Vrací 200, jiný stav HTTP, nebo 0.
    func posli(_ adresa: URL, _ pole: [String: String]) async -> Int {
        guard let dum, let u = web.url, dum.obsahuje(u), dum.obsahuje(adresa) else { return 0 }
        let v = try? await web.callAsyncJavaScript("return window.svjPosli ? await window.svjPosli(adresa, pole) : 0;",
                                                   arguments: ["adresa": adresa.absoluteString, "pole": pole], in: nil, contentWorld: Skripty.svet)
        return (v as? NSNumber)?.intValue ?? 0
    }

    /// Přepínač na webu čeká na výsledek v události „upozorneni“ (assets/app.js).
    func stavUpozorneni(_ s: Upozorneni.Stav) async {
        guard let dum, let u = web.url, dum.obsahuje(u) else { return }
        _ = try? await web.callAsyncJavaScript("window.dispatchEvent(new CustomEvent('upozorneni', { detail: stav })); return true;", arguments: ["stav": s.rawValue], in: nil, contentWorld: .page)
    }

    /// Stránka si pamatuje, co odeslat před odhlášením.
    func zapsano(_ z: (URL, [String: String])?) async {
        let a: [String: Any] = ["z": z.map { ["adresa": $0.0.absoluteString, "pole": $0.1] as [String: Any] } ?? NSNull()]
        _ = try? await web.callAsyncJavaScript("window.svjZapsano = z; return true;", arguments: a, in: nil, contentWorld: Skripty.svet)
    }

    // MARK: Bez signálu

    private func ukazBezSignalu(_ url: URL?) {
        zavriBezSignalu()
        cekani.stopAnimating()
        let jeCoUkazat = web.backForwardList.currentItem != nil
        let odeslani = posledni.map { ($0.httpMethod ?? "GET") != "GET" } ?? false   // formulář znovu odešle jen člověk
        let cil = posledni?.url ?? url ?? zacatek
        let znovu: (() -> Void)? = odeslani && jeCoUkazat ? nil : { [weak self] in
            guard let self else { return }
            self.cekani.startAnimating()
            if let cil { self.nacti(cil) } else { self.web.reload() }
        }
        let b = BezSignaluView(zpet: jeCoUkazat ? { [weak self] in self?.zavriBezSignalu() } : nil,
                               zmenit: jeOkno || dum == nil ? nil : { Rozcestnik.shared.zmenitDum() }, znovu: znovu)
        b.translatesAutoresizingMaskIntoConstraints = false
        view.insertSubview(b, belowSubview: cekani)
        NSLayoutConstraint.activate([b.topAnchor.constraint(equalTo: view.topAnchor), b.bottomAnchor.constraint(equalTo: view.bottomAnchor),
                                     b.leadingAnchor.constraint(equalTo: view.leadingAnchor), b.trailingAnchor.constraint(equalTo: view.trailingAnchor)])
        bezSignalu = b
        web.accessibilityElementsHidden = true
        setNeedsStatusBarAppearanceUpdate()
        UIAccessibility.post(notification: .screenChanged, argument: b)
        guard let znovu else { return }
        // Až se připojení vrátí, zkusí se to samo. Když telefon připojený je a neodpovídá web, čeká se na tlačítko.
        let m = NWPathMonitor()
        byloBezSite = false
        m.pathUpdateHandler = { [weak self] p in
            let ok = p.status == .satisfied
            Task { @MainActor in
                guard let self, self.bezSignalu != nil else { return }
                if !ok { self.byloBezSite = true } else if self.byloBezSite { self.byloBezSite = false; znovu() }
            }
        }
        m.start(queue: .main)
        sit = m
    }

    private func zavriBezSignalu() {
        sit?.cancel()
        sit = nil
        bezSignalu?.removeFromSuperview()
        bezSignalu = nil
        web.accessibilityElementsHidden = false
        setNeedsStatusBarAppearanceUpdate()
    }

    private func selhalo(_ error: Error) {
        cekani.stopAnimating()
        let e = error as NSError
        // Zrušené načtení a předání stránky jinam (stažení, Safari) nejsou chyba.
        if e.domain == NSURLErrorDomain ? e.code == NSURLErrorCancelled : e.domain == "WebKitErrorDomain" && [102, 204].contains(e.code) { return }
        ukazBezSignalu(e.userInfo[NSURLErrorFailingURLErrorKey] as? URL)
    }

    // MARK: Pomocné

    func hlaska(_ titulek: String, _ text: String?) {
        let a = UIAlertController(title: titulek, message: text, preferredStyle: .alert)
        a.addAction(UIAlertAction(title: "Rozumím", style: .default))
        ukaz(a)
    }

    private func ukaz(_ v: UIViewController) {
        var n: UIViewController = self
        while let p = n.presentedViewController, !p.isBeingDismissed { n = p }
        n.present(v, animated: true)
    }

    private func prihlas(_ p: Poskytovatel) {
        guard let dum else { return }
        ucet.spust(dum, p, okno: view.window) { [weak self] r in
            switch r {
            case .success(let url?): self?.nacti(url)
            case .success(nil): break
            case .failure(let e): self?.hlaska("Přihlášení přes \(p.nazev)", e.text)
            }
        }
    }

    private func tisk() {
        let t = UIPrintInteractionController.shared
        let i = UIPrintInfo(dictionary: nil)
        i.outputType = .general
        i.jobName = web.title ?? "Společný WEB"
        t.printInfo = i
        t.printFormatter = web.viewPrintFormatter()
        if traitCollection.userInterfaceIdiom == .pad {
            t.present(from: CGRect(x: view.bounds.midX, y: view.bounds.midY, width: 1, height: 1), in: view, animated: true)
        } else {
            t.present(animated: true)
        }
    }
}

extension WebViewController: UIGestureRecognizerDelegate {
    func gestureRecognizer(_ g: UIGestureRecognizer, shouldRecognizeSimultaneouslyWith other: UIGestureRecognizer) -> Bool { true }
}

// MARK: - Zprávy ze stránky

extension WebViewController: WKScriptMessageHandler {
    func userContentController(_ c: WKUserContentController, didReceive message: WKScriptMessage) {
        guard message.frameInfo.isMainFrame, let u = message.webView?.url, Navigace.duveryhodna(u, dum: dum) else { return }
        let hlavni = message.webView === web
        if message.name == Skripty.prepinac {
            guard hlavni, let dum, dum.obsahuje(u), let co = message.body as? String, ["zapnout", "vypnout"].contains(co) else { return }
            Task { await Upozorneni.shared.prepni(self, zapnout: co == "zapnout") }
            return
        }
        guard let o = message.body as? [String: Any], let typ = o["typ"] as? String else { return }
        if typ == "tisk" {
            if hlavni { tisk() } else { ((presentedViewController as? UINavigationController)?.topViewController as? WebViewController)?.tisk() }
            return
        }
        guard hlavni else { return }
        guard let dum, dum.obsahuje(u) else { return }
        switch typ {
        case "stranka":
            if let n = o["ceka"] as? NSNumber { Upozorneni.shared.cislo(n.intValue) }
            let ucet = (o["ucet"] as? NSNumber)?.intValue ?? 0, umi = (o["upozorneni"] as? NSNumber)?.boolValue ?? false
            Task { await Upozorneni.shared.stranka(self, dum: dum, ucet: ucet, umi: umi) }
        case "odhlaseno": Upozorneni.shared.odhlaseno()
        default: break
        }
    }
}

// MARK: - Navigace

extension WebViewController: WKNavigationDelegate {
    func webView(_ webView: WKWebView, decidePolicyFor a: WKNavigationAction, decisionHandler: @escaping @MainActor @Sendable (WKNavigationActionPolicy) -> Void) {
        guard let url = a.request.url else { decisionHandler(.cancel); return }
        let hlavniRam = a.targetFrame?.isMainFrame ?? true
        if a.shouldPerformDownload, Navigace.duveryhodna(url, dum: dum) || ["blob", "data"].contains(url.scheme?.lowercased() ?? "") {
            decisionHandler(.download)
            return
        }
        // Přihlášení na webu služby předává člověka na web jeho domu; tím aplikace dům pozná.
        if dum == nil, hlavniRam, let zaklad = Navigace.domZPredani(url) {
            prevezmi(zaklad, decisionHandler)
            return
        }
        var r = Navigace.rozhodni(url, hlavniRam: hlavniRam, dum: dum)
        // Napojení banky: web po odeslání formuláře sám přechází do banky a ta se vrací na web, kde by v okně Safari chybělo přihlášení.
        if case .prohlizec = r, a.navigationType == .other, let u = webView.url, dum?.cesta(u) == "/admin/banka" { r = .neniVAplikaci }
        if r == .web, hlavniRam, a.targetFrame != nil { posledni = a.request }
        decisionHandler(r == .web ? .allow : .cancel)
        proved(r)
    }

    /// Adresa, která se neotevře přímo ve webu.
    private func proved(_ r: Navigace.Rozhodnuti) {
        switch r {
        case .web, .zakaz: break
        case .opravit(let u): nacti(u)
        case .prohlizec(let u): zavriPrazdneOkno { $0.ukaz(SFSafariViewController(url: u)) }
        case .system(let u): UIApplication.shared.open(u)
        case .prihlaseni(let p): prihlas(p)
        case .neniVAplikaci:
            hlaska("V aplikaci to zatím nejde", "Tento krok udělejte na webu domu v prohlížeči. V aplikaci se přihlásíte e-mailem a heslem, odkazem z e-mailu nebo účtem, který nabízí přihlašovací stránka.")
        case .zmenitDum: Rozcestnik.shared.zmenitDum()
        }
    }

    private func prevezmi(_ zaklad: URL, _ rozhodnuti: @escaping @MainActor @Sendable (WKNavigationActionPolicy) -> Void) {
        Task {
            let r = await HledaniDomu().najdi(zaklad.absoluteString)
            var novy: Dum?
            if case .success(let d) = r, d.url == Dum(nazev: "", adresa: zaklad.absoluteString)?.url { novy = d }
            // Web pod naší doménou je důvěryhodný i bez ověření názvu; cizí doménu musí potvrdit služba.
            if novy == nil, Navigace.duveryhodna(zaklad, dum: nil) { novy = Dum(nazev: "", adresa: zaklad.absoluteString) }
            guard let novy else {
                rozhodnuti(.cancel)
                hlaska("Web domu se nepodařilo ověřit", "Vraťte se zpět a zadejte jeho adresu.")
                return
            }
            dum = novy
            Rozcestnik.shared.prevezmi(self, dum: novy)
            rozhodnuti(.allow)
        }
    }

    func webView(_ webView: WKWebView, decidePolicyFor r: WKNavigationResponse, decisionHandler: @escaping @MainActor @Sendable (WKNavigationResponsePolicy) -> Void) {
        let http = r.response as? HTTPURLResponse
        let priloha = http?.value(forHTTPHeaderField: "Content-Disposition")?.lowercased().hasPrefix("attachment") ?? false
        let html = ["text/html", "application/xhtml+xml"].contains(r.response.mimeType?.lowercased() ?? "text/html")
        // Soubor přes celé okno by neměl cestu zpět: ukáže se v náhledu s tlačítky Hotovo a Sdílet.
        decisionHandler(priloha || !r.canShowMIMEType || (r.isForMainFrame && !html) ? .download : .allow)
    }

    func webView(_ webView: WKWebView, navigationAction: WKNavigationAction, didBecome download: WKDownload) { download.delegate = self }
    func webView(_ webView: WKWebView, navigationResponse: WKNavigationResponse, didBecome download: WKDownload) {
        download.delegate = self
        cekani.stopAnimating()
        webView.evaluateJavaScript("window.dispatchEvent(new Event('stazeno')); null")   // stránka zůstává: animace čekání na webu zhasne
    }

    func webView(_ webView: WKWebView, didCommit navigation: WKNavigation!) {
        cekani.stopAnimating()
        zavriBezSignalu()
        if jeOkno { title = webView.url?.host }
    }
    func webView(_ webView: WKWebView, didFinish navigation: WKNavigation!) {
        if jeOkno, let t = webView.title, !t.isEmpty { title = t }
    }
    func webView(_ webView: WKWebView, didFailProvisionalNavigation navigation: WKNavigation!, withError error: Error) { selhalo(error) }
    func webView(_ webView: WKWebView, didFail navigation: WKNavigation!, withError error: Error) { cekani.stopAnimating() }
    func webViewWebContentProcessDidTerminate(_ webView: WKWebView) { webView.reload() }

    /// Nové okno, které skončilo cizím webem nebo souborem, zůstalo prázdné: zavře se a pokračuje obrazovka pod ním.
    private func zavriPrazdneOkno(_ pak: @escaping (WebViewController) -> Void) {
        guard jeOkno, web.backForwardList.currentItem == nil, let pod = presentingViewController else { pak(self); return }
        let cil = (pod as? WebViewController) ?? ((pod as? UINavigationController)?.topViewController as? WebViewController)
        pod.dismiss(animated: false) { pak(cil ?? self) }
    }
}

// MARK: - Okna a dialogy

extension WebViewController: WKUIDelegate {
    func webView(_ webView: WKWebView, createWebViewWith k: WKWebViewConfiguration, for a: WKNavigationAction, windowFeatures: WKWindowFeatures) -> WKWebView? {
        // Odkaz s target=_blank už prošel přes decidePolicyFor (a cizí se sem nedostane), window.open jde rovnou sem.
        guard let url = a.request.url else { return nil }
        let r = Navigace.rozhodni(url, hlavniRam: true, dum: dum)
        guard r == .web, url.scheme?.lowercased() == "https" else { proved(r); return nil }
        let v = WebViewController(okno: k, dum: dum)
        let n = UINavigationController(rootViewController: v)
        ukaz(n)
        v.loadViewIfNeeded()
        return v.web
    }

    func webViewDidClose(_ webView: WKWebView) {
        if jeOkno { dismiss(animated: true) }
    }

    func webView(_ webView: WKWebView, runJavaScriptAlertPanelWithMessage message: String, initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping @MainActor @Sendable () -> Void) {
        let o = OdpovedDialogu<Void>(jinak: ()) { completionHandler() }
        let a = UIAlertController(title: nil, message: message, preferredStyle: .alert)
        a.addAction(UIAlertAction(title: "Rozumím", style: .default) { _ in o.odpovez(()) })
        dialog(a)
    }

    func webView(_ webView: WKWebView, runJavaScriptConfirmPanelWithMessage message: String, initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping @MainActor @Sendable (Bool) -> Void) {
        let o = OdpovedDialogu<Bool>(jinak: false) { completionHandler($0) }
        let a = UIAlertController(title: nil, message: message, preferredStyle: .alert)
        a.addAction(UIAlertAction(title: "Zrušit", style: .cancel) { _ in o.odpovez(false) })
        a.addAction(UIAlertAction(title: "Pokračovat", style: .default) { _ in o.odpovez(true) })
        dialog(a)
    }

    func webView(_ webView: WKWebView, runJavaScriptTextInputPanelWithPrompt prompt: String, defaultText: String?, initiatedByFrame frame: WKFrameInfo,
                 completionHandler: @escaping @MainActor @Sendable (String?) -> Void) {
        let o = OdpovedDialogu<String?>(jinak: nil) { completionHandler($0) }
        let a = UIAlertController(title: nil, message: prompt, preferredStyle: .alert)
        a.addTextField { $0.text = defaultText }
        a.addAction(UIAlertAction(title: "Zrušit", style: .cancel) { _ in o.odpovez(nil) })
        a.addAction(UIAlertAction(title: "Pokračovat", style: .default) { [weak a] _ in o.odpovez(a?.textFields?.first?.text) })
        dialog(a)
    }

    private func dialog(_ a: UIAlertController) {
        guard viewIfLoaded?.window != nil, !(presentedViewController is UIAlertController) else { return }   // odpoví OdpovedDialogu
        ukaz(a)
    }

    func webView(_ webView: WKWebView, requestMediaCapturePermissionFor origin: WKSecurityOrigin, initiatedByFrame frame: WKFrameInfo, type: WKMediaCaptureType,
                 decisionHandler: @escaping @MainActor @Sendable (WKPermissionDecision) -> Void) {
        decisionHandler(.deny)   // web živý obraz ani zvuk nepoužívá; fotky se nahrávají přes výběr souboru
    }
}

/// Na každý dialog stránky musí WebKit dostat odpověď, jinak aplikaci ukončí. Když dialog zmizí bez klepnutí
/// (změna domu, klepnutí na upozornění) nebo ho nejde ukázat, odpoví se při uvolnění výchozí hodnotou.
final class OdpovedDialogu<T> {
    private var hotovo: (@MainActor (T) -> Void)?
    private let jinak: T
    init(jinak: T, _ hotovo: @escaping @MainActor (T) -> Void) {
        self.jinak = jinak
        self.hotovo = hotovo
    }
    @MainActor func odpovez(_ v: T) {
        hotovo?(v)
        hotovo = nil
    }
    deinit {
        guard let hotovo else { return }
        let jinak = self.jinak
        DispatchQueue.main.async { hotovo(jinak) }
    }
}

// MARK: - Stahování a náhled souboru

extension WebViewController: WKDownloadDelegate, QLPreviewControllerDataSource, QLPreviewControllerDelegate {
    static func nazevSouboru(_ n: String) -> String {
        let cisty = n.components(separatedBy: CharacterSet(charactersIn: "/\\:").union(.controlCharacters)).joined(separator: "-").trimmingCharacters(in: CharacterSet(charactersIn: ". "))
        return cisty.isEmpty ? "soubor" : String(cisty.suffix(120))
    }

    func download(_ download: WKDownload, decideDestinationUsing response: URLResponse, suggestedFilename: String, completionHandler: @escaping @MainActor @Sendable (URL?) -> Void) {
        let slozka = FileManager.default.temporaryDirectory.appendingPathComponent("stazene/" + UUID().uuidString, isDirectory: true)
        do {
            try FileManager.default.createDirectory(at: slozka, withIntermediateDirectories: true, attributes: [.protectionKey: FileProtectionType.complete])
        } catch {
            completionHandler(nil)
            return
        }
        let cil = slozka.appendingPathComponent(Self.nazevSouboru(suggestedFilename))
        stahovani[ObjectIdentifier(download)] = cil
        completionHandler(cil)
    }

    func downloadDidFinish(_ download: WKDownload) {
        guard let u = stahovani.removeValue(forKey: ObjectIdentifier(download)) else { return }
        zavriPrazdneOkno { $0.ukazSoubor(u) }
    }

    func download(_ download: WKDownload, didFailWithError error: Error, resumeData: Data?) {
        if let u = stahovani.removeValue(forKey: ObjectIdentifier(download)) { Self.uklid(u) }
        zavriPrazdneOkno { $0.hlaska("Soubor se nepodařilo stáhnout", "Zkontrolujte připojení k internetu a zkuste to znovu.") }
    }

    private func ukazSoubor(_ u: URL) {
        if QLPreviewController.canPreview(u as NSURL) {
            nahledy = [u]
            let q = QLPreviewController()
            q.dataSource = self
            q.delegate = self
            ukaz(q)
            return
        }
        let s = UIActivityViewController(activityItems: [u], applicationActivities: nil)
        s.completionWithItemsHandler = { _, _, _, _ in Self.uklid(u) }
        s.popoverPresentationController?.sourceView = view
        s.popoverPresentationController?.sourceRect = CGRect(x: view.bounds.midX, y: view.bounds.midY, width: 1, height: 1)
        ukaz(s)
    }

    /// Stažené soubory mohou obsahovat osobní údaje: po zavření náhledu se z aplikace smažou.
    private static func uklid(_ u: URL) { try? FileManager.default.removeItem(at: u.deletingLastPathComponent()) }

    func numberOfPreviewItems(in controller: QLPreviewController) -> Int { nahledy.count }
    func previewController(_ controller: QLPreviewController, previewItemAt index: Int) -> QLPreviewItem { nahledy[index] as NSURL }
    func previewControllerDidDismiss(_ controller: QLPreviewController) {
        nahledy.forEach(Self.uklid)
        nahledy = []
    }
}
