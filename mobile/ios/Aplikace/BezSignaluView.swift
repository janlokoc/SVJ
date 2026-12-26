import UIKit

/// Stránka se nenačetla: „Zkusit znovu“, případně zpět na stránku, která zůstala otevřená, nebo změna domu.
final class BezSignaluView: UIView {
    init(zpet: (() -> Void)?, zmenit: (() -> Void)?, znovu: (() -> Void)?) {
        super.init(frame: .zero)
        backgroundColor = .pozadi
        accessibilityIdentifier = "bez-signalu"
        accessibilityViewIsModal = true
        let ikona = UIImageView(image: UIImage(systemName: "wifi.slash", withConfiguration: UIImage.SymbolConfiguration(textStyle: .largeTitle)))
        ikona.tintColor = .hlavni
        ikona.contentMode = .center
        let nadpis = Prvky.text("Stránku se nepodařilo načíst", .title2, tucne: true)
        nadpis.textAlignment = .center
        nadpis.accessibilityTraits = .header
        let popis = Prvky.text(znovu == nil ? "Formulář se neodeslal. Zkontrolujte připojení k internetu, vraťte se na stránku a odešlete ho znovu."
                                            : "Zkontrolujte připojení k internetu. Jakmile bude zpátky, stránka se načte sama.", .body, barva: .secondaryLabel)
        popis.textAlignment = .center
        var prvky: [UIView] = [ikona, nadpis, popis]
        if let znovu { prvky.append(Prvky.tlacitko("Zkusit znovu", hlavni: true, akce: znovu)) }
        if let zpet { prvky.append(Prvky.tlacitko("Zpět na stránku", hlavni: znovu == nil, akce: zpet)) }
        if let zmenit { prvky.append(Prvky.tlacitko("Změnit dům", hlavni: false, akce: zmenit)) }
        let s = Prvky.rolovaci(prvky, v: self, naStred: true)
        s.setCustomSpacing(24, after: popis)
    }
    @available(*, unavailable) required init?(coder: NSCoder) { fatalError("Jen z kódu") }
}
