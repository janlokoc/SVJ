import UIKit

/// Čekání na první stránku: naše logo jako dům, ve kterém se rozsvěcují a zhasínají byty. Tatáž animace jako na webu (assets/app.js, cekani).
final class CekaniView: UIView {
    /// x, y, výška, pater – rozměry z assets/favicon.svg
    private static let bloky: [(x: CGFloat, y: CGFloat, vyska: CGFloat, pater: Int)] = [(5, 17, 24, 3), (15, 9, 32, 4), (25, 17, 24, 3), (35, 9, 32, 4)]
    private static let meritko: CGFloat = 3.3
    private var steny: [CAShapeLayer] = []
    private(set) var svetla: [CAShapeLayer] = []
    private(set) var isAnimating = false

    init() {
        super.init(frame: .zero)
        isUserInteractionEnabled = false
        isHidden = true
        isAccessibilityElement = true
        accessibilityLabel = "Načítám"
        accessibilityTraits = .updatesFrequently
        for b in Self.bloky {
            steny.append(pridej(CGRect(x: b.x, y: b.y, width: 8, height: b.vyska), 1.5, nil))
            for p in 0..<b.pater {
                for o in 0..<2 {
                    let okno = CGRect(x: b.x + 1.4 + CGFloat(o) * 3.1, y: b.y + 2.6 + CGFloat(p) * 8, width: 2.1, height: 3.6)
                    _ = pridej(okno, 0.4, UIColor.black.withAlphaComponent(0.3))
                    svetla.append(pridej(okno, 0.4, UIColor(red: 1, green: 0.85, blue: 0.47, alpha: 1)))
                }
            }
        }
        obarvi()
        registerForTraitChanges([UITraitUserInterfaceStyle.self]) { (v: CekaniView, _: UITraitCollection) in v.obarvi() }
        // Po návratu z pozadí systém animace vrstev zahodí.
        NotificationCenter.default.addObserver(self, selector: #selector(obnov), name: UIApplication.willEnterForegroundNotification, object: nil)
    }

    @available(*, unavailable) required init?(coder: NSCoder) { fatalError("Jen z kódu") }

    override var intrinsicContentSize: CGSize { CGSize(width: 40 * Self.meritko, height: 34 * Self.meritko) }

    func startAnimating() {
        isAnimating = true
        isHidden = false
        obnov()
    }

    func stopAnimating() {
        isAnimating = false
        isHidden = true
        svetla.forEach { $0.removeAllAnimations() }
    }

    @objc private func obnov() {
        guard isAnimating else { return }
        for (i, s) in svetla.enumerated() {
            s.removeAllAnimations()
            s.opacity = i % 3 == 0 ? 0 : 1   // omezený pohyb: dům jen svítí
            guard !UIAccessibility.isReduceMotionEnabled else { continue }
            let a = CAKeyframeAnimation(keyPath: "opacity")
            a.values = [1, 1, 0, 0, 1]
            a.keyTimes = [0, 0.46, 0.52, 0.94, 1]
            a.duration = 2.7 + Double(i * 7 % 5) * 0.45
            a.timeOffset = Double(i * 13 % 11) * 0.37
            a.repeatCount = .infinity
            s.add(a, forKey: "sviti")
        }
    }

    private func pridej(_ r: CGRect, _ roh: CGFloat, _ barva: UIColor?) -> CAShapeLayer {
        let m = Self.meritko
        let l = CAShapeLayer()
        l.path = UIBezierPath(roundedRect: CGRect(x: (r.minX - 4) * m, y: (r.minY - 8) * m, width: r.width * m, height: r.height * m), cornerRadius: roh * m).cgPath
        l.fillColor = barva?.cgColor
        layer.addSublayer(l)
        return l
    }

    private func obarvi() {
        // V tmavém režimu je hlavní barva světlá a rozsvícená okna by na ní zanikla: dům je tmavší.
        let c = traitCollection.userInterfaceStyle == .dark ? UIColor(red: 0.27, green: 0.41, blue: 0.36, alpha: 1).cgColor : UIColor.hlavni.resolvedColor(with: traitCollection).cgColor
        steny.forEach { $0.fillColor = c }
    }
}
