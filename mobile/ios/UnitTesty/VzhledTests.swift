import UIKit
import XCTest
@testable import SpolecnyWeb

final class VzhledTests: XCTestCase {
    private func jas(_ c: UIColor) -> CGFloat {
        var (r, g, b, a) = (CGFloat(0), CGFloat(0), CGFloat(0), CGFloat(0))
        c.getRed(&r, green: &g, blue: &b, alpha: &a)
        XCTAssertEqual(a, 1, accuracy: 0.001, "průhledná barva by kontrast zkreslila")
        let l = [r, g, b].map { $0 <= 0.03928 ? $0 / 12.92 : pow(($0 + 0.055) / 1.055, 2.4) }
        return 0.2126 * l[0] + 0.7152 * l[1] + 0.0722 * l[2]
    }

    /// WCAG AA: text aspoň 4,5 : 1, světlý i tmavý režim.
    func testKontrast() {
        for styl in [UIUserInterfaceStyle.light, .dark] {
            let t = UITraitCollection(userInterfaceStyle: styl), pozadi = jas(UIColor.pozadi.resolvedColor(with: t))
            for (jmeno, barva) in [("text", UIColor.label), ("tlumený", .tlumeny), ("chyba", .chybova), ("hlavní tlačítko", .hlavni)] {
                let b = jas(barva.resolvedColor(with: t))
                let k = (max(b, pozadi) + 0.05) / (min(b, pozadi) + 0.05)
                XCTAssertGreaterThanOrEqual(k, 4.5, "\(jmeno), \(styl == .dark ? "tmavý" : "světlý") režim")
            }
        }
    }

    /// Dům při čekání: 28 bytů, okna se rozsvěcují jen během čekání.
    @MainActor func testCekani() {
        let v = CekaniView()
        XCTAssertTrue(v.isHidden)
        XCTAssertEqual(v.svetla.count, 28)
        v.startAnimating()
        XCTAssertFalse(v.isHidden)
        if !UIAccessibility.isReduceMotionEnabled { XCTAssertNotNil(v.svetla[0].animation(forKey: "sviti")) }
        v.stopAnimating()
        XCTAssertTrue(v.isHidden)
        XCTAssertNil(v.svetla[0].animation(forKey: "sviti"))
    }
}
