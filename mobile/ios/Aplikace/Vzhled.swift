import UIKit

extension UIColor {
    static let pozadi = UIColor(named: "Pozadi") ?? .systemBackground
    static let hlavni = UIColor(named: "Hlavni") ?? .tintColor

    /// Vedlejší text a chyby: systémové odstíny mají na tomto pozadí malý kontrast (hlídá VzhledTests).
    static let tlumeny = dvojice(0x4A5550, 0xB5C2BC)
    static let chybova = dvojice(0xB3261E, 0xFF8A80)

    private static func dvojice(_ svetla: Int, _ tmava: Int) -> UIColor {
        UIColor { t in
            let h = t.userInterfaceStyle == .dark ? tmava : svetla
            return UIColor(red: CGFloat(h >> 16 & 255) / 255, green: CGFloat(h >> 8 & 255) / 255, blue: CGFloat(h & 255) / 255, alpha: 1)
        }
    }

    /// Je barva tmavá? (podle ní mají hodiny a baterie nahoře světlé, nebo tmavé písmo)
    var jeTmava: Bool {
        var r: CGFloat = 0, g: CGFloat = 0, b: CGFloat = 0, a: CGFloat = 0
        getRed(&r, green: &g, blue: &b, alpha: &a)
        return 0.299 * r + 0.587 * g + 0.114 * b < 0.55
    }
}

enum Prvky {
    static func text(_ t: String, _ styl: UIFont.TextStyle, tucne: Bool = false, barva: UIColor = .label) -> UILabel {
        let l = UILabel()
        l.text = t
        l.numberOfLines = 0
        l.textColor = barva
        l.adjustsFontForContentSizeCategory = true
        let f = UIFont.preferredFont(forTextStyle: styl)
        l.font = tucne ? UIFontMetrics(forTextStyle: styl).scaledFont(for: .systemFont(ofSize: UIFontDescriptor.preferredFontDescriptor(withTextStyle: styl,
            compatibleWith: UITraitCollection(preferredContentSizeCategory: .large)).pointSize, weight: .bold)) : f
        return l
    }

    static func tlacitko(_ t: String, ikona: String? = nil, hlavni: Bool, akce: @escaping () -> Void) -> UIButton {
        var k: UIButton.Configuration = hlavni ? .filled() : .gray()
        k.title = t
        k.image = ikona.flatMap { UIImage(systemName: $0) }
        k.imagePadding = 8
        k.cornerStyle = .large
        k.contentInsets = NSDirectionalEdgeInsets(top: 14, leading: 16, bottom: 14, trailing: 16)
        k.titleAlignment = .center
        if hlavni { k.baseForegroundColor = .pozadi } else { k.baseForegroundColor = .label }
        k.titleTextAttributesTransformer = UIConfigurationTextAttributesTransformer { a in
            var b = a
            b.font = UIFont.preferredFont(forTextStyle: .headline)
            return b
        }
        let b = UIButton(configuration: k, primaryAction: UIAction { _ in akce() })
        b.titleLabel?.adjustsFontForContentSizeCategory = true
        return b
    }

    /// Řádek seznamu: název a pod ním menší popis, zarovnané vlevo.
    static func radek(_ nazev: String, _ popis: String, akce: @escaping () -> Void) -> UIButton {
        var k = UIButton.Configuration.gray()
        k.title = nazev
        k.subtitle = popis
        k.titlePadding = 2
        k.titleAlignment = .leading
        k.cornerStyle = .large
        k.baseForegroundColor = .label
        k.background.backgroundColor = .secondarySystemGroupedBackground
        k.contentInsets = NSDirectionalEdgeInsets(top: 12, leading: 16, bottom: 12, trailing: 16)
        k.titleTextAttributesTransformer = UIConfigurationTextAttributesTransformer { a in
            var b = a
            b.font = UIFont.preferredFont(forTextStyle: .headline)
            return b
        }
        k.subtitleTextAttributesTransformer = UIConfigurationTextAttributesTransformer { a in
            var b = a
            b.font = UIFont.preferredFont(forTextStyle: .subheadline)
            b.foregroundColor = .tlumeny
            return b
        }
        let b = UIButton(configuration: k, primaryAction: UIAction { _ in akce() })
        b.contentHorizontalAlignment = .leading
        b.titleLabel?.adjustsFontForContentSizeCategory = true
        b.subtitleLabel?.adjustsFontForContentSizeCategory = true
        return b
    }

    /// Obsah uprostřed, nejvýš 480 bodů široký, při velkém písmu nebo na šířku se posouvá.
    static func rolovaci(_ prvky: [UIView], v view: UIView, naStred: Bool) -> UIStackView {
        let s = UIStackView(arrangedSubviews: prvky)
        s.axis = .vertical
        s.spacing = 12
        s.translatesAutoresizingMaskIntoConstraints = false
        let r = UIScrollView()
        r.translatesAutoresizingMaskIntoConstraints = false
        r.keyboardDismissMode = .interactive
        r.addSubview(s)
        view.addSubview(r)
        let sirka = s.widthAnchor.constraint(equalTo: r.frameLayoutGuide.widthAnchor, constant: -48)
        sirka.priority = UILayoutPriority(999)   // víc než odpor popisků proti zúžení, jinak se dlouhý text uřízne
        var c = [
            r.topAnchor.constraint(equalTo: view.safeAreaLayoutGuide.topAnchor), r.bottomAnchor.constraint(equalTo: view.keyboardLayoutGuide.topAnchor),
            r.leadingAnchor.constraint(equalTo: view.safeAreaLayoutGuide.leadingAnchor), r.trailingAnchor.constraint(equalTo: view.safeAreaLayoutGuide.trailingAnchor),
            s.centerXAnchor.constraint(equalTo: r.frameLayoutGuide.centerXAnchor), s.widthAnchor.constraint(lessThanOrEqualToConstant: 480), sirka,
            s.leadingAnchor.constraint(greaterThanOrEqualTo: r.contentLayoutGuide.leadingAnchor),
            s.topAnchor.constraint(greaterThanOrEqualTo: r.contentLayoutGuide.topAnchor, constant: 24),
            s.bottomAnchor.constraint(lessThanOrEqualTo: r.contentLayoutGuide.bottomAnchor, constant: -24),
            r.contentLayoutGuide.widthAnchor.constraint(equalTo: r.frameLayoutGuide.widthAnchor),
            r.contentLayoutGuide.heightAnchor.constraint(greaterThanOrEqualTo: r.frameLayoutGuide.heightAnchor)
        ]
        let vyska = r.contentLayoutGuide.heightAnchor.constraint(equalTo: s.heightAnchor, constant: 48)
        vyska.priority = .fittingSizeLevel   // obsah se nesmí roztáhnout na výšku displeje
        c.append(vyska)
        c.append(naStred ? s.centerYAnchor.constraint(equalTo: r.contentLayoutGuide.centerYAnchor) : s.topAnchor.constraint(equalTo: r.contentLayoutGuide.topAnchor, constant: 24))
        NSLayoutConstraint.activate(c)
        return s
    }
}
