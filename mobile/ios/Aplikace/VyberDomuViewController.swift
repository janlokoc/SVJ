import UIKit

/// Úvodní obrazovka: adresa webu domu, čtečka QR kódu, přihlášení e-mailem na webu služby, nebo založení webu v prohlížeči. Při změně domu je nahoře seznam uložených domů.
final class VyberDomuViewController: UIViewController, UITextFieldDelegate {
    private let zpet: Bool
    private let pole = UITextField()
    private let chyba = Prvky.text("", .callout, barva: .chybova)
    private lazy var pokracovat = Prvky.tlacitko("Pokračovat", hlavni: true) { [weak self] in self?.odesli() }
    private var hledani: Task<Void, Never>?
    private let seznam = UIStackView()

    init(zpet: Bool) {
        self.zpet = zpet
        super.init(nibName: nil, bundle: nil)
    }
    @available(*, unavailable) required init?(coder: NSCoder) { fatalError("Jen z kódu") }

    override func viewDidLoad() {
        super.viewDidLoad()
        view.backgroundColor = .pozadi
        navigationItem.backButtonTitle = "Zpět"
        if zpet {
            navigationItem.rightBarButtonItem = UIBarButtonItem(title: "Zavřít", primaryAction: UIAction { [weak self] _ in self?.dismiss(animated: true) })
        }

        let nadpis = Prvky.text(zpet ? "Vaše domy" : "Vítejte doma", .largeTitle, tucne: true)
        nadpis.accessibilityTraits = .header
        let popis = Prvky.text(zpet ? "Klepnutím dům otevřete." : "Otevřete si web svého domu. Adresu najdete na plakátu ve vchodu nebo v pozvánce od výboru.",
                               .body, barva: .tlumeny)
        let stitek = Prvky.text("Adresa webu domu", .subheadline, tucne: true)
        let dalsi = Prvky.text("Přidat další dům", .title2, tucne: true)
        dalsi.accessibilityTraits = .header
        seznam.axis = .vertical
        seznam.spacing = 8
        ukazDomy()

        pole.placeholder = "vas-dum." + Nastaveni.domena
        pole.accessibilityLabel = "Adresa webu domu"
        pole.accessibilityIdentifier = "adresa"
        pole.font = .preferredFont(forTextStyle: .body)
        pole.adjustsFontForContentSizeCategory = true
        pole.backgroundColor = .secondarySystemGroupedBackground
        pole.layer.cornerRadius = 12
        pole.layer.borderWidth = 1
        pole.keyboardType = .URL
        pole.textContentType = .URL
        pole.autocapitalizationType = .none
        pole.autocorrectionType = .no
        pole.spellCheckingType = .no
        pole.returnKeyType = .go
        pole.clearButtonMode = .whileEditing
        pole.delegate = self
        pole.leftView = UIView(frame: CGRect(x: 0, y: 0, width: 14, height: 1))
        pole.leftViewMode = .always
        pole.setContentHuggingPriority(.required, for: .vertical)
        pole.heightAnchor.constraint(greaterThanOrEqualToConstant: 52).isActive = true

        chyba.isHidden = true
        chyba.accessibilityIdentifier = "chyba"
        let nebo = Prvky.text("nebo", .subheadline, barva: .tlumeny)
        nebo.textAlignment = .center
        let qr = Prvky.tlacitko("Naskenovat QR kód", ikona: "qrcode.viewfinder", hlavni: false) { [weak self] in self?.ctecka() }
        let kde = Prvky.text("QR kód je na plakátu ve vchodu a v patičce webu domu.", .footnote, barva: .tlumeny)
        let nevim = Prvky.tlacitko("Neznám adresu", ikona: "envelope", hlavni: false) { [weak self] in
            self?.navigationController?.pushViewController(WebViewController(dum: nil, zacatek: Nastaveni.sluzba("/prihlaseni")), animated: true)
        }
        let vysvetleni = Prvky.text("Bez adresy se přihlásíte e-mailem a heslem a web Vašeho domu se otevře sám.", .footnote, barva: .tlumeny)

        // V Safari, ne v aplikaci: založení webu patří do prohlížeče a z e-mailu po něm vede odkaz zpátky do aplikace.
        let nema = Prvky.tlacitko("Můj dům web nemá", ikona: "house", hlavni: false) { UIApplication.shared.open(Nastaveni.registrace) }
        let zalozeni = Prvky.text("Výbor ho může založit zdarma. Otevře se v prohlížeči.", .footnote, barva: .tlumeny)

        let s = Prvky.rolovaci([nadpis, popis] + (zpet ? [seznam, dalsi] : []) + [stitek, pole, chyba, pokracovat, nebo, qr, kde, nevim, vysvetleni, nema, zalozeni], v: view, naStred: false)
        s.setCustomSpacing(zpet ? 16 : 28, after: popis)
        s.setCustomSpacing(32, after: seznam)
        s.setCustomSpacing(8, after: stitek)
        s.setCustomSpacing(8, after: qr)
        s.setCustomSpacing(20, after: kde)
        s.setCustomSpacing(8, after: nevim)
        s.setCustomSpacing(20, after: vysvetleni)
        s.setCustomSpacing(8, after: nema)
        okraj()
        registerForTraitChanges([UITraitUserInterfaceStyle.self]) { (v: VyberDomuViewController, _: UITraitCollection) in v.okraj() }
    }

    // MARK: Uložené domy

    private func ukazDomy() {
        seznam.arrangedSubviews.forEach { $0.removeFromSuperview() }
        let vybrany = Ulozeno.shared.dum?.url
        Ulozeno.shared.domy.forEach { seznam.addArrangedSubview(radek($0, vybrany: $0.url == vybrany)) }
    }

    private func radek(_ dum: Dum, vybrany: Bool) -> UIView {
        let otevrit = Prvky.radek(dum.nazev, vybrany ? "Vybraný dům · " + dum.popis : dum.popis) { [weak self] in
            if vybrany { self?.dismiss(animated: true) } else { Rozcestnik.shared.vybrano(dum, url: nil) }
        }
        if vybrany { otevrit.accessibilityTraits.insert(.selected) }
        let r = UIStackView(arrangedSubviews: [otevrit])
        r.spacing = 4
        guard !vybrany else { return r }
        let pryc = UIButton(configuration: .plain(), primaryAction: UIAction { [weak self] _ in self?.zeptejSe(dum) })
        pryc.configuration?.image = UIImage(systemName: "xmark")
        pryc.configuration?.baseForegroundColor = .tlumeny
        pryc.accessibilityLabel = "Odebrat \(dum.nazev)"
        pryc.widthAnchor.constraint(equalToConstant: 48).isActive = true
        pryc.heightAnchor.constraint(greaterThanOrEqualToConstant: 48).isActive = true
        r.addArrangedSubview(pryc)
        return r
    }

    private func zeptejSe(_ dum: Dum) {
        let a = UIAlertController(title: "Odebrat \(dum.nazev) ze seznamu?", message: "Váš účet na webu domu zůstane. Upozornění z něj do tohoto telefonu přestanou chodit.", preferredStyle: .alert)
        a.addAction(UIAlertAction(title: "Ponechat", style: .cancel))
        a.addAction(UIAlertAction(title: "Odebrat", style: .destructive) { [weak self] _ in
            Task {
                guard await Upozorneni.shared.odeberTelefon(dum) else {
                    let e = UIAlertController(title: "Dům se nepodařilo odebrat", message: "Zkontrolujte připojení k internetu a zkuste to znovu.", preferredStyle: .alert)
                    e.addAction(UIAlertAction(title: "Rozumím", style: .default))
                    self?.present(e, animated: true)
                    return
                }
                Ulozeno.shared.odeber(dum)
                self?.ukazDomy()
            }
        })
        present(a, animated: true)
    }

    private func okraj() {
        pole.layer.borderColor = UIColor.systemGray.resolvedColor(with: traitCollection).cgColor
    }

    /// Kdo výběr zavře nebo jde jinam, toho už pozdní odpověď nepřepne.
    override func viewWillDisappear(_ animated: Bool) {
        super.viewWillDisappear(animated)
        hledani?.cancel()
    }

    func textFieldShouldReturn(_ textField: UITextField) -> Bool {
        odesli()
        return false
    }

    private func ukazChybu(_ t: String?) {
        chyba.text = t
        chyba.isHidden = t == nil
        if let t { UIAccessibility.post(notification: .announcement, argument: t) }
    }

    private func odesli() {
        let q = (pole.text ?? "").trimmingCharacters(in: .whitespacesAndNewlines)
        guard !q.isEmpty else { ukazChybu("Napište adresu webu domu, třeba vas-dum.\(Nastaveni.domena)."); return }
        najdi(q, odkaz: nil)
    }

    private func najdi(_ q: String, odkaz: URL?) {
        guard hledani == nil else { return }
        ukazChybu(nil)
        pole.resignFirstResponder()
        pokracovat.configuration?.showsActivityIndicator = true
        hledani = Task {
            let r = await HledaniDomu().najdi(q)
            hledani = nil
            pokracovat.configuration?.showsActivityIndicator = false
            guard !Task.isCancelled else { return }
            switch r {
            case .success(let dum): Rozcestnik.shared.vybrano(dum, url: odkaz.map { Navigace.prenes($0, na: dum) })
            case .failure(let e): ukazChybu(e.text)
            }
        }
    }

    private func ctecka() {
        let c = CteckaQRViewController { [weak self] url in
            self?.navigationController?.popViewController(animated: true)
            self?.najdi(Navigace.dotaz(url), odkaz: url)
        }
        navigationController?.pushViewController(c, animated: true)
    }
}
